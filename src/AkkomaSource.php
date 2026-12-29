<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Read-side: introspects an Akkoma (Pleroma) database and streams rows to the importer.
 *
 * Akkoma's schema is itself only loosely typed: nearly all ActivityPub data lives in
 * jsonb columns:
 *
 *   users.data                -> mostly unused (kept for compatibility, do not rely on it)
 *   users.*                   -> flat columns for local AND remote accounts (see below)
 *   objects.data              -> the full AP object (Note, Question, ...)
 *   activities.data           -> the full AP activity (Create, Announce, Like, Follow ...)
 *   activities.actor          -> actor URI duplicated out of data for indexing
 *   activities.recipients     -> to/cc/bto/bcc flattened, for indexing
 *   following_relationships   -> (follower_id, following_id, state)
 *   signing_keys              -> (user_id, key_id, public_key, private_key) — local users only
 *   user_relationships        -> blocks, mutes, reblogs mutes, notification mutes
 *   bookmarks                 -> per-user bookmarks pointing at activities
 *   markers                   -> per-user notification read markers
 *   hashtags, hashtags_objects, user_followed_hashtags
 *   conversations             -> DM "conversations" (Akkoma calls them participations)
 *   lists, list_relationships, thread_mutes
 *
 * Users are always present as rows even for remote accounts (with local=false), so we can
 * resolve `following_relationships` and reply/boost targets without extra dereferencing.
 */
final class AkkomaSource
{
    private const ACTIVITY_PAGE = 1000;

    public function __construct(private Database $db, private Config $config, private Logger $log)
    {
    }

    public function db(): Database
    {
        return $this->db;
    }

    /** Sanity-check that this really is an Akkoma/Pleroma database. */
    public function assertAkkoma(): void
    {
        foreach (['users', 'activities', 'objects', 'following_relationships'] as $table) {
            if (!$this->db->tableExists($table)) {
                throw new \RuntimeException("Akkoma table '$table' not found — is this really an Akkoma database?");
            }
        }
    }

    /** Discover which optional columns exist, so converter works against old & new Akkoma alike. */
    public function capabilities(): array
    {
        $users = [];
        foreach (['is_admin', 'is_moderator', 'is_locked', 'is_discoverable', 'is_confirmed', 'is_approved',
                     'is_active', 'actor_type', 'bio', 'raw_bio', 'name', 'nickname', 'email', 'ap_id',
                     'avatar', 'banner', 'background', 'fields', 'raw_fields', 'note_count', 'follower_count',
                     'following_count', 'hide_followers', 'hide_follows', 'hide_favorites', 'hide_followers_count',
                     'hide_follows_count', 'also_known_as', 'last_status_at', 'language', 'default_scope',
                     'uri', 'outbox', 'accepts_direct_messages_from', 'invisible', 'is_suggested',
                     'no_rich_text', 'pleroma_settings_store', 'mastofe_settings', 'email_notifications'] as $col) {
            $users[$col] = $this->db->columnExists('users', $col);
        }
        $activities = [];
        foreach (['actor', 'recipients', 'local', 'context_id', 'type'] as $col) {
            $activities[$col] = $this->db->columnExists('activities', $col);
        }
        $signingKeys = $this->db->tableExists('signing_keys');

        return ['users' => $users, 'activities' => $activities, 'signing_keys' => $signingKeys];
    }

    /** @return list<array> all local users (accounts) */
    public function localUsers(int $limit = 0, int $offset = 0): array
    {
        $sql = 'SELECT * FROM users WHERE local = true ORDER BY id';
        if ($limit > 0) {
            $sql .= ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        }

        return $this->db->fetchAll($sql);
    }

    /** All rows from users, local or remote. */
    public function allUsers(): array
    {
        return $this->db->fetchAll('SELECT * FROM users ORDER BY id');
    }

    /**
     * Fetch specific users by ids (as a map id => row). Used to pull in the accounts
     * that local users interact with (follows, mentions, boost targets ...).
     *
     * @param list<string> $ids
     * @return array<string,array>
     */
    public function usersByIds(array $ids): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            foreach ($this->db->fetchAll("SELECT * FROM users WHERE id IN ($placeholders)", $chunk) as $row) {
                $out[$row['id']] = $row;
            }
        }

        return $out;
    }

    /**
     * Ids of every non-local user that a local user follows (or is followed by),
     * with pending/accepted states distinguished by the caller.
     *
     * @return list<array{follower_id:string, following_id:string, state:int, inserted_at:?string, updated_at:?string}>
     */
    public function followingRelationships(): array
    {
        return $this->db->fetchAll(
            'SELECT follower_id, following_id, state, inserted_at, updated_at FROM following_relationships ORDER BY inserted_at, follower_id, following_id'
        );
    }

    /** @return array<string,array> signing key by user id (local users only in practice) */
    public function signingKeys(): array
    {
        if (!$this->db->tableExists('signing_keys')) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll('SELECT * FROM signing_keys') as $row) {
            $out[(string)$row['user_id']] = $row;
        }

        return $out;
    }

    /** @return array<string,list<array>> user_relationships grouped by source user id */
    public function userRelationships(): array
    {
        if (!$this->db->tableExists('user_relationships')) {
            return [];
        }
        $out = [];
        foreach ($this->db->fetchAll('SELECT * FROM user_relationships ORDER BY inserted_at, source_id, target_id') as $row) {
            $out[(string)$row['source_id']][] = $row;
        }

        return $out;
    }

    /** @return array<string,int> object count per (local) user, keyed by user id */
    public function localObjectCounts(): array
    {
        $out = [];
        foreach ($this->db->fetchAll(
            "SELECT u.id, COUNT(o.id) AS c
               FROM users u
               JOIN objects o ON o.data->>'actor' = u.ap_id AND u.local = true
              GROUP BY u.id"
        ) as $row) {
            $out[(string)$row['id']] = (int)$row['c'];
        }

        return $out;
    }

    /**
     * Stream all (object, activity) pairs of Create activities, ordered chronologically.
     * This is the primary feed of "posts" (Note, Question, etc.) that we convert.
     *
     * @return \Generator<array{activity:array, object:array}>
     */
    public function createActivities(): \Generator
    {
        $lastId = '00000000-0000-0000-0000-000000000000';
        while (true) {
            $rows = $this->db->fetchAll(
                "SELECT a.id AS activity_id, a.data AS activity_data, a.actor, a.recipients, a.inserted_at,
                        o.id AS object_id, o.data AS object_data, o.inserted_at AS object_inserted_at
                   FROM activities a
                   JOIN objects o ON COALESCE(a.data->'object'->>'id', a.data->>'object') = o.data->>'id'
                  WHERE a.data->>'type' = 'Create' AND a.id > ?
                  ORDER BY a.id
                  LIMIT " . self::ACTIVITY_PAGE,
                [$lastId]
            );
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $lastId = (string)$row['activity_id'];
                $activity = self::decodeJson($row['activity_data']);
                $object = self::decodeJson($row['object_data']);
                if ($activity === null || $object === null) {
                    $this->log->warn("Skipping un-decodable Create activity {$row['activity_id']}", 'akkoma');
                    continue;
                }
                $activity['_akkoma_id'] = (string)$row['activity_id'];
                $activity['_inserted_at'] = $row['inserted_at'];
                $object['_akkoma_id'] = (string)$row['object_id'];
                $object['_inserted_at'] = $row['object_inserted_at'];
                yield ['activity' => $activity, 'object' => $object];
            }
        }
    }

    /** Stream all Announce activities (boosts). */
    public function announceActivities(): \Generator
    {
        $lastId = '00000000-0000-0000-0000-000000000000';
        while (true) {
            $rows = $this->db->fetchAll(
                "SELECT id, data, actor, inserted_at
                   FROM activities
                  WHERE data->>'type' = 'Announce' AND id > ?
                  ORDER BY id
                  LIMIT " . self::ACTIVITY_PAGE,
                [$lastId]
            );
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $lastId = (string)$row['id'];
                $activity = self::decodeJson($row['data']);
                if ($activity === null) {
                    $this->log->warn("Skipping un-decodable Announce {$row['id']}", 'akkoma');
                    continue;
                }
                $activity['_akkoma_id'] = (string)$row['id'];
                $activity['_inserted_at'] = $row['inserted_at'];
                yield $activity;
            }
        }
    }

    /** Stream Like activities (favourites). */
    public function likeActivities(): \Generator
    {
        return $this->streamActivitiesOfType('Like');
    }

    /** Object tombstones (deleted posts), used to skip them if still present. */
    public function tombstonedApIds(): array
    {
        if (!$this->db->tableExists('object_tombstones')) {
            return [];
        }

        return $this->db->fetchCol('SELECT object_ap_id FROM object_tombstones');
    }

    /** @return \Generator<array> */
    private function streamActivitiesOfType(string $type): \Generator
    {
        $lastId = '00000000-0000-0000-0000-000000000000';
        while (true) {
            $rows = $this->db->fetchAll(
                "SELECT id, data, actor, inserted_at
                   FROM activities
                  WHERE data->>'type' = ? AND id > ?
                  ORDER BY id
                  LIMIT " . self::ACTIVITY_PAGE,
                [$type, $lastId]
            );
            if ($rows === []) {
                break;
            }
            foreach ($rows as $row) {
                $lastId = (string)$row['id'];
                $activity = self::decodeJson($row['data']);
                if ($activity === null) {
                    continue;
                }
                $activity['_akkoma_id'] = (string)$row['id'];
                $activity['_inserted_at'] = $row['inserted_at'];
                yield $activity;
            }
        }
    }

    /** @return array<string,array> akkoma activity id => row, for bookmarks */
    public function bookmarks(): array
    {
        if (!$this->db->tableExists('bookmarks')) {
            return [];
        }

        return $this->db->fetchAll(
            'SELECT b.user_id, b.activity_id, b.inserted_at, a.data AS activity_data
               FROM bookmarks b
               JOIN activities a ON a.id = b.activity_id
              ORDER BY b.inserted_at'
        );
    }

    /** @return list<array> akkoma markers per user */
    public function markers(): array
    {
        if (!$this->db->tableExists('markers')) {
            return [];
        }

        return $this->db->fetchAll('SELECT * FROM markers');
    }

    /** @return list<array> hashtag follow rows */
    public function followedHashtags(): array
    {
        if (!$this->db->tableExists('user_followed_hashtags')) {
            return [];
        }

        return $this->db->fetchAll('SELECT * FROM user_followed_hashtags');
    }

    /** Pinned objects (stored as map of ap_id => object data on the user row). */
    public function pinnedApIds(array $userRow): array
    {
        $pinned = $userRow['pinned_objects'] ?? null;
        if (!is_string($pinned) || $pinned === '') {
            return [];
        }
        $decoded = self::decodeJson($pinned);
        if (!is_array($decoded)) {
            return [];
        }

        return array_keys($decoded);
    }

    /** Object (by AP id) lookup, for boost targets and thread context. */
    public function objectsByApId(array $apIds): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($apIds)), 300) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            foreach ($this->db->fetchAll(
                "SELECT id, data, inserted_at FROM objects WHERE data->>'id' IN ($placeholders)",
                $chunk
            ) as $row) {
                $data = self::decodeJson($row['data']);
                if ($data === null) {
                    continue;
                }
                $data['_akkoma_id'] = (string)$row['id'];
                $data['_inserted_at'] = $row['inserted_at'];
                $out[(string)$data['id']] = $data;
            }
        }

        return $out;
    }

    public static function decodeJson(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    /** Convert a PostgreSQL jsonb value (already decoded by PDO) to a PHP value safely. */
    public static function jsonb(mixed $value): mixed
    {
        return is_string($value) ? json_decode($value, true) : $value;
    }

    /* ------------------------------------------------------------------ */
    /* Source "stats" used in the migration report.                        */
    /* ------------------------------------------------------------------ */

    public function stats(): array
    {
        $s = [];
        $s['users_local'] = $this->db->count('SELECT COUNT(*) FROM users WHERE local = true');
        $s['users_remote'] = $this->db->count('SELECT COUNT(*) FROM users WHERE local = false');
        $s['users_active'] = $this->db->count('SELECT COUNT(*) FROM users WHERE local = true AND (NOT is_active IS FALSE OR is_active IS NULL)');
        $s['activities'] = $this->db->count('SELECT COUNT(*) FROM activities');
        $s['objects'] = $this->db->count('SELECT COUNT(*) FROM objects');
        $s['creates'] = $this->db->count("SELECT COUNT(*) FROM activities WHERE data->>'type' = 'Create'");
        $s['announces'] = $this->db->count("SELECT COUNT(*) FROM activities WHERE data->>'type' = 'Announce'");
        $s['likes'] = $this->db->count("SELECT COUNT(*) FROM activities WHERE data->>'type' = 'Like'");
        $s['follows'] = $this->db->count('SELECT COUNT(*) FROM following_relationships');
        $s['follows_accepted'] = $this->db->count('SELECT COUNT(*) FROM following_relationships WHERE state = 2');
        $s['follows_pending'] = $this->db->count('SELECT COUNT(*) FROM following_relationships WHERE state = 1');
        if ($this->db->tableExists('bookmarks')) {
            $s['bookmarks'] = $this->db->count('SELECT COUNT(*) FROM bookmarks');
        }
        if ($this->db->tableExists('signing_keys')) {
            $s['signing_keys'] = $this->db->count('SELECT COUNT(*) FROM signing_keys');
        }
        if ($this->db->tableExists('user_relationships')) {
            $s['blocks'] = $this->db->count('SELECT COUNT(*) FROM user_relationships WHERE relationship_type = 1');
            $s['mutes'] = $this->db->count('SELECT COUNT(*) FROM user_relationships WHERE relationship_type = 2');
        }
        if ($this->db->tableExists('markers')) {
            $s['markers'] = $this->db->count('SELECT COUNT(*) FROM markers');
        }
        if ($this->db->tableExists('lists')) {
            $s['lists'] = $this->db->count('SELECT COUNT(*) FROM lists');
        }
        if ($this->db->tableExists('conversations')) {
            $s['conversations'] = $this->db->count('SELECT COUNT(*) FROM conversations');
        }

        return $s;
    }

    /**
     * Every AP id referenced as a Mention tag or Announce object by local objects/activities.
     * Used to decide which remote accounts must be imported.
     *
     * @return list<string>
     */
    public function fetchMentionAndBoostApIds(): array
    {
        $ids = [];

        // mentions in local objects
        $rows = $this->db->fetchCol(
            "SELECT DISTINCT tag->>'href'
               FROM objects o
               JOIN users u ON u.ap_id = o.data->>'actor' AND u.local = true,
                    jsonb_array_elements(COALESCE(o.data->'tag', '[]'::jsonb)) AS tag
              WHERE tag->>'type' = 'Mention' AND tag->>'href' IS NOT NULL"
        );
        foreach ($rows as $id) {
            if (is_string($id) && $id !== '') {
                $ids[$id] = true;
            }
        }

        // boost targets (Announce actor + object id) by local users
        $rows = $this->db->fetchAll(
            "SELECT DISTINCT a.data->>'object' AS object_id
               FROM activities a
               JOIN users u ON u.ap_id = a.actor AND u.local = true
              WHERE a.data->>'type' = 'Announce'"
        );
        foreach ($rows as $row) {
            $oid = (string)($row['object_id'] ?? '');
            if ($oid === '') {
                continue;
            }
            // object may live in objects table; resolve its author
            $author = $this->db->fetchCol(
                "SELECT data->>'actor' FROM objects WHERE data->>'id' = ? LIMIT 1",
                [$oid]
            );
            if (isset($author[0]) && is_string($author[0]) && $author[0] !== '') {
                $ids[$author[0]] = true;
            }
        }

        return array_keys($ids);
    }

    /** @return list<array> user_mutes rows (if the table exists) */
    public function userMutes(): array
    {
        if (!$this->db->tableExists('user_relationships')) {
            return [];
        }

        return $this->db->fetchAll(
            'SELECT * FROM user_relationships WHERE relationship_type IN (2, 4)'
        );
    }
}
