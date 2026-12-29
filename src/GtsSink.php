<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Write-side: everything that talks to the GoToSocial database.
 *
 * GoToSocial is a normal bun/PostgreSQL (or SQLite) schema; we write the rows the
 * server itself would write. The only non-obvious stores are:
 *
 *  - accounts.private_key / public_key: Go's JSON marshalling of crypto/rsa.PrivateKey/key
 *    → `{"N":..,"E":..,"D":..,"Primes":[p,q],"Precomputed":{..}}` (see RsaKey)
 *  - statuses.visibility / statuses.flags / follows.flags: numeric enums/bitfields
 *    documented in Mapping
 *  - text[] columns: PostgreSQL array literals
 */
final class GtsSink
{
    private const INSERT_CHUNK = 400;

    public function __construct(
        private Database $db,
        private Config $config,
        private Logger $log,
    ) {
    }

    public function db(): Database
    {
        return $this->db;
    }

    public function ensureSchema(): void
    {
        if ($this->db->tableExists('accounts') && $this->db->tableExists('statuses') && $this->db->tableExists('users')) {
            $this->log->info('GoToSocial schema already present, reusing it', 'gts');

            return;
        }
        $schemaFile = __DIR__ . '/../gtsschema.sql';
        if (!is_readable($schemaFile)) {
            throw new \RuntimeException("GoToSocial table 'accounts' missing and schema file '$schemaFile' not found. Run GoToSocial once (`gotosocial admin account create ...`) so it creates its schema.");
        }
        $this->log->info('GoToSocial schema missing — creating it from gtsschema.sql', 'gts');
        $sql = (string)file_get_contents($schemaFile);
        // The dump is produced by pg_dump, which starts with
        //     SELECT pg_catalog.set_config('search_path', '', false);
        // so every object would be created in namespace '' unless we pin the path.
        $this->db->pdo->exec("SET search_path TO public");
        $this->db->pdo->exec($sql);
        // pg_dump's `set_config('search_path', '', false)` persists for the session,
        // so restore it or every subsequent unqualified query fails.
        $this->db->pdo->exec("SET search_path TO public");
        // Cached column/table information must not survive the DDL we just ran.
        $this->db->forgetSchema();
    }

    /** @return array{users:int,accounts:int,statuses:int} */
    public function existingData(): array
    {
        return [
            'users' => $this->db->count('SELECT COUNT(*) FROM users'),
            'accounts' => $this->db->count('SELECT COUNT(*) FROM accounts'),
            'statuses' => $this->db->count('SELECT COUNT(*) FROM statuses'),
        ];
    }

    /** The "instance application" GoToSocial needs for users.created_by_application_id. */
    public function ensureInstanceApplication(): string
    {
        $row = $this->db->fetch('SELECT id FROM applications LIMIT 1');
        if ($row !== null) {
            return (string)$row['id'];
        }
        $id = Support::ulid();
        $this->db->insert('applications', [
            'id' => $id,
            'name' => $this->config->domain . ' instance application',
            'website' => null,
            'redirect_uris' => ['http://localhost'],
            'client_id' => Support::ulid(),
            'client_secret' => Support::randomToken(16),
            'scopes' => 'write:accounts',
            'managed_by_user_id' => null,
        ]);

        return $id;
    }

    /** Make sure the instance-level Account exists (used as the instance actor). */
    public function ensureInstanceAccount(string $instanceAppId): string
    {
        $existing = $this->db->fetch('SELECT id FROM accounts WHERE username = ? AND domain IS NULL', [$this->config->domain]);
        if ($existing !== null) {
            return (string)$existing['id'];
        }

        $id = Support::ulid();
        $keyPem = RsaKey::generatePem();
        $key = RsaKey::fromPem($keyPem);
        $uris = GtsUris::forActor($this->config->hostUrl(), 'users', $this->config->domain);
        $this->db->insert('accounts', [
            'id' => $id,
            'username' => $this->config->domain,
            'domain' => null,
            'display_name' => $this->config->domain,
            'note' => 'An internal instance actor for this GoToSocial instance. No user-serviceable parts inside.',
            'uri' => $uris['actor_uri'],
            'url' => $uris['actor_url'],
            'inbox_uri' => $uris['inbox_uri'],
            'outbox_uri' => $uris['outbox_uri'],
            'following_uri' => $uris['following_uri'],
            'followers_uri' => $uris['followers_uri'],
            'featured_collection_uri' => $uris['featured_uri'],
            'public_key_uri' => $uris['public_key_uri'],
            'actor_type' => Mapping::ACTOR_APPLICATION,
            'private_key' => $key->privateKeyGoJson(),
            'public_key' => $key->publicKeyGoJson(),
            'locked' => false,
            'discoverable' => false,
            'indexable' => false,
        ]);

        return $id;
    }

    /* ------------------------------------------------------------------ */
    /* Wipe / reset helpers                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Delete every row that is user data (not instance config), so an import can be
     * repeated from scratch. A non-dry-run requires --allow-wipe; dry-runs execute
     * the deletes inside a transaction that is guaranteed to be rolled back.
     */
    public function wipeUserData(): void
    {
        if (!$this->config->allowWipe && !$this->config->dryRun) {
            throw new \RuntimeException('Refusing to wipe the target DB without --allow-wipe=1');
        }
        if (!$this->config->dryRun) {
            $this->log->warn('Wiping all user data from the GoToSocial database (--allow-wipe)', 'gts');
        }
        $tables = [
            'status_to_emojis', 'status_to_tags', 'account_to_emojis', 'followed_tags',
            'mentions', 'status_pins', 'status_faves', 'status_bookmarks', 'status_mutes',
            'status_edits', 'poll_votes', 'polls', 'notifications', 'markers',
            'media_attachments', 'follows', 'follow_requests', 'blocks', 'mutes', 'user_mutes',
            'conversation_to_statuses', 'conversations', 'account_notes', 'account_stats',
            'account_settings', 'statuses', 'emojis', 'emoji_categories', 'tags',
            'users', 'accounts', 'applications',
        ];
        foreach ($tables as $t) {
            if ($this->db->tableExists($t)) {
                $this->db->pdo->exec('DELETE FROM "' . $t . '"');
            }
        }
        // user_mutes is gts's mute table name; older versions used "mutes"
        if ($this->db->tableExists('user_mutes')) {
            $this->db->pdo->exec('DELETE FROM user_mutes');
        }
        $this->db->pdo->exec('DELETE FROM instances WHERE 1=1 AND domain <> ' . $this->db->pdo->quote($this->config->domain));
    }

    /* ------------------------------------------------------------------ */
    /* Writers                                                            */
    /* ------------------------------------------------------------------ */

    /** @param list<array> $rows */
    public function insertMany(string $table, array $rows): int
    {
        $n = 0;
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            foreach ($chunk as $row) {
                $n += $this->db->insert($table, $row);
            }
        }

        return $n;
    }

    public function insertAccount(array $row): void
    {
        $this->db->insert('accounts', $row);
    }

    public function insertStatus(array $row): void
    {
        $this->db->insert('statuses', $row);
    }

    public function insertEmoji(array $row): void
    {
        $this->db->insert('emojis', $row);
    }

    public function stats(): array
    {
        return [
            'accounts' => $this->db->count('SELECT COUNT(*) FROM accounts'),
            'users' => $this->db->count('SELECT COUNT(*) FROM users'),
            'statuses' => $this->db->count('SELECT COUNT(*) FROM statuses'),
            'statuses_local' => $this->db->count('SELECT COUNT(*) FROM statuses WHERE (flags::int & 8) <> 0'),
            'follows' => $this->db->count('SELECT COUNT(*) FROM follows'),
            'follow_requests' => $this->db->count('SELECT COUNT(*) FROM follow_requests'),
            'media_attachments' => $this->db->count('SELECT COUNT(*) FROM media_attachments'),
            'mentions' => $this->db->count('SELECT COUNT(*) FROM mentions'),
            'tags' => $this->db->count('SELECT COUNT(*) FROM tags'),
            'faves' => $this->db->count('SELECT COUNT(*) FROM status_faves'),
            'bookmarks' => $this->db->count('SELECT COUNT(*) FROM status_bookmarks'),
            'pins' => $this->db->count('SELECT COUNT(*) FROM status_pins'),
            'emojis' => $this->db->count('SELECT COUNT(*) FROM emojis'),
            'polls' => $this->db->count('SELECT COUNT(*) FROM polls'),
            'blocks' => $this->db->count('SELECT COUNT(*) FROM blocks'),
            'account_notes' => $this->db->count('SELECT COUNT(*) FROM account_notes'),
        ];
    }
}

/**
 * The URI shapes GoToSocial uses for local actors. Keeping these in exactly one
 * place means the ActivityPub ids we write match what GoToSocial itself serves,
 * which matters for federation.
 */
final class GtsUris
{
    /** @return array<string,string> */
    public static function forActor(string $hostUrl, string $pathPrefix, string $username): array
    {
        $actorUri = $hostUrl . '/' . $pathPrefix . '/' . rawurlencode($username);
        $actorUrl = $hostUrl . '/@' . rawurlencode($username);

        return [
            'actor_uri' => $actorUri,
            'actor_url' => $actorUrl,
            'statuses_uri' => $actorUri . '/statuses',
            'statuses_url' => $actorUrl . '/statuses',
            'inbox_uri' => $actorUri . '/inbox',
            'outbox_uri' => $actorUri . '/outbox',
            'following_uri' => $actorUri . '/following',
            'followers_uri' => $actorUri . '/followers',
            'liked_uri' => $actorUri . '/liked',
            'featured_uri' => $actorUri . '/collections/featured',
            'public_key_uri' => $actorUri . '/main-key',
        ];
    }

    public static function statusUri(string $hostUrl, string $username, string $statusId): string
    {
        return $hostUrl . '/users/' . rawurlencode($username) . '/statuses/' . $statusId;
    }

    public static function statusUrl(string $hostUrl, string $username, string $statusId): string
    {
        return $hostUrl . '/@' . rawurlencode($username) . '/statuses/' . $statusId;
    }

    public static function tagUrl(string $hostUrl, string $name): string
    {
        return $hostUrl . '/tags/' . rawurlencode($name);
    }
}
