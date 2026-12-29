<?php

declare(strict_types=1);

/**
 * Builds a small but realistic Akkoma (Pleroma) database for testing the converter.
 *
 * The schema mirrors Akkoma's migrations (the parts the converter reads):
 *   users, users_ap_id_index, signing_keys, activities, objects,
 *   following_relationships, user_relationships, bookmarks, markers,
 *   hashtags, hashtags_objects, user_followed_hashtags, object_tombstones.
 *
 * Data covers the interesting branches:
 *   - two local users (`alice` admin, `bob` with locked account)
 *   - one remote user followed by alice
 *   - a public post with media + mentions + hashtag + emoji
 *   - a followers-only post with CW
 *   - an unlisted post
 *   - a direct message between alice and bob
 *   - a reply chain (bob replies to alice)
 *   - a poll (Question) post
 *   - a boost of a remote post by alice
 *   - a pending follow request from bob to remote (locked remote)
 *   - a like and a bookmark by alice
 *   - a block by bob
 *   - Akkoma-style RSA keys in signing_keys (PEM, they must be preserved)
 */


use Akkoma2Gts\RsaKey;
use Akkoma2Gts\Mapping;
use Akkoma2Gts\Support;


require_once __DIR__ . '/../src/RsaKey.php';
require_once __DIR__ . '/../src/Mapping.php';
require_once __DIR__ . '/../src/Support.php';

$dsn = $argv[1] ?? getenv('AKKOMA_TEST_DSN');
if (!$dsn) {
    fwrite(STDERR, "Usage: php build-akkoma-fixture.php 'pgsql:host=127.0.0.1;dbname=akkoma_test' [DB_USER [DB_PASSWORD [EMOJI_DIR]]]\n");
    exit(2);
}

$pdo = new PDO($dsn, $argv[2] ?? null, $argv[3] ?? null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

echo "Dropping existing tables…\n";
foreach ([
    'activities', 'objects', 'objects_fts', 'users', 'signing_keys', 'following_relationships',
    'user_relationships', 'bookmarks', 'markers', 'hashtags', 'hashtags_objects',
    'user_followed_hashtags', 'object_tombstones', 'lists', 'list_relationships',
    'conversations', 'conversation_participations', 'notifications', 'thread_mutes',
    'filters', 'emojis', 'deliveries', 'oauth_applications',
] as $t) {
    $pdo->exec("DROP TABLE IF EXISTS $t CASCADE");
}

echo "Creating Akkoma schema…\n";
$pdo->exec('CREATE EXTENSION IF NOT EXISTS pgcrypto');

$pdo->exec(<<<'SQL'
CREATE TABLE users (
    id bigint PRIMARY KEY,
    bio text,
    raw_bio text,
    email text,
    name text,
    nickname text,
    password_hash text,
    ap_id text,
    avatar jsonb DEFAULT '{}'::jsonb,
    local boolean DEFAULT true,
    follower_address text,
    following_address text,
    featured_address text,
    tags varchar(255)[] DEFAULT '{}',
    last_refreshed_at timestamp(0) without time zone,
    last_digest_emailed_at timestamp(0) without time zone,
    banner jsonb DEFAULT '{}'::jsonb,
    background jsonb DEFAULT '{}'::jsonb,
    note_count integer DEFAULT 0,
    follower_count integer DEFAULT 0,
    following_count integer DEFAULT 0,
    is_locked boolean DEFAULT false,
    is_confirmed boolean DEFAULT true,
    password_reset_pending boolean DEFAULT false,
    is_approved boolean DEFAULT true,
    registration_reason text,
    confirmation_token varchar(255),
    default_scope varchar(255) DEFAULT 'public',
    domain_blocks varchar(255)[] DEFAULT '{}',
    is_active boolean DEFAULT true,
    no_rich_text boolean DEFAULT false,
    is_moderator boolean DEFAULT false,
    is_admin boolean DEFAULT false,
    show_role boolean DEFAULT true,
    mastofe_settings jsonb,
    uri text,
    hide_followers_count boolean DEFAULT false,
    hide_follows_count boolean DEFAULT false,
    hide_followers boolean DEFAULT false,
    hide_follows boolean DEFAULT false,
    hide_favorites boolean DEFAULT true,
    email_notifications jsonb DEFAULT '{"digest": false}'::jsonb,
    mascot jsonb,
    emoji jsonb DEFAULT '{}'::jsonb,
    pleroma_settings_store jsonb DEFAULT '{}'::jsonb,
    fields jsonb DEFAULT '[]'::jsonb,
    raw_fields jsonb DEFAULT '[]'::jsonb,
    is_discoverable boolean DEFAULT false,
    invisible boolean DEFAULT false,
    allow_following_move boolean DEFAULT true,
    actor_type varchar(255) DEFAULT 'Person',
    also_known_as text[] DEFAULT '{}',
    outbox text,
    inbox text,
    shared_inbox text,
    last_active_at timestamp(0) without time zone,
    disclose_client boolean DEFAULT true,
    pinned_objects jsonb DEFAULT '{}'::jsonb,
    is_suggested boolean DEFAULT false,
    last_status_at timestamp(0) without time zone,
    language varchar(16),
    status_ttl_days integer,
    permit_followback boolean DEFAULT false,
    accepts_direct_messages_from integer DEFAULT 0,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL,
    UNIQUE (ap_id)
);

CREATE TABLE signing_keys (
    key_id varchar(255) PRIMARY KEY,
    user_id bigint REFERENCES users(id) ON DELETE CASCADE,
    public_key text,
    private_key text,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE activities (
    id bigint PRIMARY KEY,
    data jsonb NOT NULL,
    local boolean DEFAULT true,
    actor text,
    recipients text[] DEFAULT '{}',
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE objects (
    id bigint PRIMARY KEY,
    data jsonb NOT NULL,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE following_relationships (
    id bigint PRIMARY KEY,
    follower_id bigint REFERENCES users(id) ON DELETE CASCADE,
    following_id bigint REFERENCES users(id) ON DELETE CASCADE,
    state integer NOT NULL DEFAULT 1,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE user_relationships (
    id bigint PRIMARY KEY,
    source_id bigint REFERENCES users(id) ON DELETE CASCADE,
    target_id bigint REFERENCES users(id) ON DELETE CASCADE,
    relationship_type integer NOT NULL,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE bookmarks (
    id bigint PRIMARY KEY,
    user_id bigint REFERENCES users(id) ON DELETE CASCADE,
    activity_id bigint REFERENCES activities(id) ON DELETE CASCADE,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE markers (
    id bigint PRIMARY KEY,
    user_id bigint REFERENCES users(id) ON DELETE CASCADE,
    timeline varchar(255) DEFAULT '',
    last_read_id varchar(255) DEFAULT '',
    lock_version integer DEFAULT 0,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE hashtags (
    id bigint PRIMARY KEY,
    name varchar(255),
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE hashtags_objects (
    hashtag_id bigint REFERENCES hashtags(id) ON DELETE CASCADE,
    object_id bigint REFERENCES objects(id) ON DELETE CASCADE,
    PRIMARY KEY (hashtag_id, object_id)
);

CREATE TABLE user_followed_hashtags (
    id bigint PRIMARY KEY,
    user_id bigint REFERENCES users(id) ON DELETE CASCADE,
    hashtag_id bigint REFERENCES hashtags(id) ON DELETE CASCADE,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);

CREATE TABLE object_tombstones (
    id bigint PRIMARY KEY,
    object_ap_id text,
    inserted_at timestamp(0) without time zone NOT NULL,
    updated_at timestamp(0) without time zone NOT NULL
);
SQL);

echo "Generating keys…\n";
$aliceKeyPem = \Akkoma2Gts\RsaKey::generatePem(2048);
$bobKeyPem = \Akkoma2Gts\RsaKey::generatePem(2048);
$aliceKey = \Akkoma2Gts\RsaKey::fromPem($aliceKeyPem);
$bobKey = \Akkoma2Gts\RsaKey::fromPem($bobKeyPem);

$host = 'https://akkoma.test';
$now = new \DateTimeImmutable('2024-03-01 12:00:00', new \DateTimeZone('UTC'));

function ts(\DateTimeImmutable $dt, int $offsetSeconds = 0): string
{
    return $dt->modify("+$offsetSeconds seconds")->format('Y-m-d H:i:s');
}

$users = [];
$activities = [];
$objects = [];
$activityId = 730000000000000000;
$objectId = 730000000000000000;

$baseAkkomaUser = [
    'bio' => '', 'raw_bio' => null, 'email' => null, 'name' => null, 'nickname' => null,
    'password_hash' => null, 'avatar' => '{}', 'local' => true, 'tags' => [],
    'last_refreshed_at' => null, 'last_digest_emailed_at' => null, 'banner' => '{}',
    'background' => '{}', 'note_count' => 0, 'follower_count' => 0, 'following_count' => 0,
    'is_locked' => false, 'is_confirmed' => true, 'password_reset_pending' => false,
    'is_approved' => true, 'registration_reason' => null, 'confirmation_token' => null,
    'default_scope' => 'public', 'domain_blocks' => [], 'is_active' => true,
    'no_rich_text' => false, 'is_moderator' => false, 'is_admin' => false, 'show_role' => true,
    'mastofe_settings' => null, 'uri' => null, 'hide_followers_count' => false,
    'hide_follows_count' => false, 'hide_followers' => false, 'hide_follows' => false,
    'hide_favorites' => true, 'email_notifications' => '{"digest": false}', 'mascot' => null,
    'emoji' => '{}', 'pleroma_settings_store' => '{}', 'fields' => '[]', 'raw_fields' => '[]',
    'is_discoverable' => false, 'invisible' => false, 'allow_following_move' => true,
    'actor_type' => 'Person', 'also_known_as' => [], 'outbox' => null, 'inbox' => null,
    'shared_inbox' => null, 'last_active_at' => null, 'disclose_client' => true,
    'pinned_objects' => '{}', 'is_suggested' => false, 'last_status_at' => null,
    'language' => null, 'status_ttl_days' => null, 'permit_followback' => false,
    'accepts_direct_messages_from' => 0,
];
function user(int $id, string $nickname, bool $local, array $overrides = []): array
{
    global $baseAkkomaUser, $host, $now;
    $row = $baseAkkomaUser;
    $row['id'] = $id;
    $row['nickname'] = $nickname;
    $row['local'] = $local;
    $row['ap_id'] = $local ? "$host/users/$nickname" : "https://remote.test/users/$nickname";
    $row['uri'] = $row['ap_id'];
    $row['follower_address'] = $row['ap_id'] . '/followers';
    $row['following_address'] = $row['ap_id'] . '/following';
    $row['featured_address'] = $row['ap_id'] . '/collections/featured';
    $row['inbox'] = $row['ap_id'] . '/inbox';
    $row['outbox'] = $row['ap_id'] . '/outbox';
    $row['inserted_at'] = ts($now, $id % 1000);
    $row['updated_at'] = ts($now, $id % 1000 + 10);

    return array_merge($row, $overrides);
}

$users[] = user(1, 'alice', true, [
    'email' => 'alice@akkoma.test',
    'name' => 'Alice Example',
    'bio' => '<p>Hi, I am <strong>Alice</strong>. I run this instance.</p>',
    'raw_bio' => 'Hi, I am **Alice**. I run this instance.',
    'is_admin' => true,
    'is_moderator' => true,
    'is_discoverable' => true,
    'language' => 'en',
    'fields' => json_encode([
        ['name' => 'Website', 'value' => 'https://alice.example'],
        ['name' => 'Pronouns', 'value' => 'she/her'],
    ]),
    'raw_fields' => json_encode([
        ['name' => 'Website', 'value' => 'https://alice.example'],
        ['name' => 'Pronouns', 'value' => 'she/her'],
    ]),
    'pinned_objects' => '{}',
    'accepts_direct_messages_from' => 1, // people_i_follow
    'last_status_at' => ts($now, 5000),
    'avatar' => json_encode([
        'type' => 'Image',
        'url' => "$host/media/av/at/avatar-alice.png",
        'mediaType' => 'image/png',
        'name' => 'Alice avatar',
    ]),
    'banner' => json_encode([
        'type' => 'Image',
        'url' => "$host/media/he/ad/header-alice.jpg",
        'mediaType' => 'image/jpeg',
    ]),
]);

$users[] = user(2, 'bob', true, [
    'email' => 'bob@akkoma.test',
    'name' => 'Bob',
    'bio' => '<p>I like <em>cats</em>.</p>',
    'raw_bio' => 'I like *cats*.',
    'is_locked' => true,
    'is_confirmed' => true,
    'language' => 'en',
    'default_scope' => 'unlisted',
    'avatar' => json_encode([
        // Pleroma/Akkoma sometimes store the url as a list of link objects
        'url' => [['type' => 'Link', 'href' => "$host/media/av/at/avatar-bob.png"]],
    ]),
]);

$users[] = user(3, 'carol', false, [
    'name' => 'Carol Remote',
    'bio' => '<p>Over on remote.test</p>',
    'is_discoverable' => true,
]);

$users[] = user(4, 'dave', true, [
    'email' => 'dave@akkoma.test',
    'name' => 'Dave Inactive',
    'is_active' => false,
    'is_confirmed' => false,
]);

$users[] = user(5, 'erin', false, [
    'name' => 'Erin Locked',
    'is_locked' => true,
]);


// Simple generic insert helper
function insert(PDO $pdo, string $table, array $row): void
{
    $cols = array_keys($row);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(',', array_map(fn ($c) => '"' . $c . '"', $cols)) . ') VALUES ('
        . implode(',', array_fill(0, count($cols), '?')) . ')';
    $values = [];
    foreach ($row as $v) {
        if (is_bool($v)) {
            $values[] = $v ? 'true' : 'false';
        } elseif (is_array($v)) {
            $parts = [];
            foreach ($v as $item) {
                $parts[] = '"' . str_replace('"', '\\"', (string)$item) . '"';
            }
            $values[] = '{' . implode(',', $parts) . '}';
        } else {
            $values[] = $v;
        }
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
}

foreach ($users as $u) {
    insert($pdo, 'users', $u);
}

insert($pdo, 'signing_keys', [
    'key_id' => "$host/users/alice#main-key",
    'user_id' => 1,
    'public_key' => $aliceKey->publicKeyPem(),
    'private_key' => $aliceKeyPem,
    'inserted_at' => ts($now),
    'updated_at' => ts($now),
]);
insert($pdo, 'signing_keys', [
    'key_id' => "$host/users/bob#main-key",
    'user_id' => 2,
    'public_key' => $bobKey->publicKeyPem(),
    'private_key' => $bobKeyPem,
    'inserted_at' => ts($now),
    'updated_at' => ts($now),
]);

$AS_PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

/** @return array{0:string,1:string} [activity id, object id] as decimal strings */
function addActivity(array &$activities, array &$objects, int &$activityId, int &$objectId, string $type, array $data, bool $local, string $actor, array $recipients, string $insertedAt, ?array $object = null): array
{
    $aid = (string)$activityId--;
    $oid = null;
    $activity = ['id' => "$GLOBALS[host]/activities/$aid", 'type' => $type];
    if ($type === 'Create' && $object !== null) {
        $oid = (string)$objectId--;
        $object['id'] = $object['id'] ?? "$GLOBALS[host]/objects/$oid";
        $GLOBALS['lastObjectIds'][(string)$oid] = $object['id'];
        $objects[] = [
            'id' => $oid,
            'data' => json_encode($object, JSON_UNESCAPED_SLASHES),
            'inserted_at' => $insertedAt,
            'updated_at' => $insertedAt,
        ];
        $activity['object'] = $object;
        $activity['actor'] = $actor;
        $activity['to'] = $object['to'] ?? [];
        $activity['cc'] = $object['cc'] ?? [];
        $activity['published'] = $object['published'] ?? $insertedAt . 'Z';
    } else {
        $activity = array_merge($activity, $data);
    }
    $activities[] = [
        'id' => $aid,
        'data' => json_encode($activity, JSON_UNESCAPED_SLASHES),
        'local' => $local,
        'actor' => $actor,
        'recipients' => $recipients,
        'inserted_at' => $insertedAt,
        'updated_at' => $insertedAt,
    ];

    return [$aid, (string)$oid];
}

$aliceFollowers = "$host/users/alice/followers";
$bobFollowers = "$host/users/bob/followers";

$GLOBALS['lastObjectIds'] = [];
function lastObjectData(array $objects, int $indexFromEnd = 1): array
{
    $row = $objects[count($objects) - $indexFromEnd];
    return json_decode($row['data'], true);
}

// 1. Alice: public post with media, mention, hashtag, emoji
$post1 = [
    'id' => 'pending-1',
    'type' => 'Note',
    'actor' => "$host/users/alice",
    'attributedTo' => "$host/users/alice",
    'content' => '<p>Hello world! This is my first post with <a href="https://remote.test/users/carol" class="u-url mention">@<span>carol</span></a> and #introduction :blobcat:</p>',
    'summary' => '',
    'sensitive' => false,
    'to' => [$AS_PUBLIC],
    'cc' => [$aliceFollowers],
    'published' => '2024-03-02T10:00:00Z',
    'tag' => [
        ['type' => 'Mention', 'href' => 'https://remote.test/users/carol', 'name' => '@carol@remote.test'],
        ['type' => 'Hashtag', 'href' => "$host/tags/introduction", 'name' => '#introduction'],
        ['type' => 'Emoji', 'name' => ':blobcat:', 'icon' => ['type' => 'Image', 'url' => "$host/emoji/blobcat/blobcat.png"]],
    ],
    'attachment' => [
        [
            'type' => 'Document',
            'mediaType' => 'image/png',
            'url' => [['type' => 'Link', 'href' => "$host/media/aa/bb/cc/aabbcc.png", 'mediaType' => 'image/png', 'width' => 800, 'height' => 600]],
            'name' => 'A cat picture',
            'blurhash' => 'LEHV6nWB2yk8pyo0adR*.7kCMdnj',
        ],
    ],
    'replies' => ['type' => 'Collection', 'totalItems' => 1],
];
[$a1, $o1] = addActivity($activities, $objects, $activityId, $objectId, 'Create', [], true, "$host/users/alice", [$AS_PUBLIC, $aliceFollowers], '2024-03-02 10:00:00', $post1);
$post1['id'] = $GLOBALS['lastObjectIds'][$o1];

// 2. Alice: followers-only post with CW
$post2 = [
    'type' => 'Note',
    'actor' => "$host/users/alice",
    'attributedTo' => "$host/users/alice",
    'content' => '<p>Sensitive content here</p>',
    'summary' => 'Content warning: test',
    'sensitive' => true,
    'to' => [$aliceFollowers],
    'cc' => [],
    'published' => '2024-03-03T09:30:00Z',
    'tag' => [],
    'attachment' => [],
];
addActivity($activities, $objects, $activityId, $objectId, 'Create', [], true, "$host/users/alice", [$aliceFollowers], '2024-03-03 09:30:00', $post2);

// 3. Alice: unlisted post (public in cc)
$post3 = [
    'type' => 'Note',
    'actor' => "$host/users/alice",
    'attributedTo' => "$host/users/alice",
    'content' => '<p>Unlisted thought with #meta</p>',
    'to' => [$aliceFollowers],
    'cc' => [$AS_PUBLIC],
    'published' => '2024-03-04T08:00:00Z',
    'tag' => [['type' => 'Hashtag', 'href' => "$host/tags/meta", 'name' => '#meta']],
];
addActivity($activities, $objects, $activityId, $objectId, 'Create', [], true, "$host/users/alice", [$aliceFollowers, $AS_PUBLIC], '2024-03-04 08:00:00', $post3);

// 4. Alice -> Bob direct message
$post4 = [
    'type' => 'Note',
    'actor' => "$host/users/alice",
    'attributedTo' => "$host/users/alice",
    'content' => '<p>Hey Bob, private message</p>',
    'to' => ["$host/users/bob"],
    'cc' => [],
    'published' => '2024-03-05T07:00:00Z',
    'tag' => [['type' => 'Mention', 'href' => "$host/users/bob", 'name' => '@bob']],
];
addActivity($activities, $objects, $activityId, $objectId, 'Create', [], true, "$host/users/alice", ["$host/users/bob"], '2024-03-05 07:00:00', $post4);

// 5. Bob replies to post 1
$post5 = [
    'id' => 'pending-5',
    'type' => 'Note',
    'actor' => "$host/users/bob",
    'attributedTo' => "$host/users/bob",
    'content' => '<p>Nice post!</p>',
    'inReplyTo' => $post1['id'],
    'to' => [$AS_PUBLIC],
    'cc' => [$aliceFollowers, $bobFollowers, "$host/users/alice"],
    'published' => '2024-03-06T11:00:00Z',
    'tag' => [['type' => 'Mention', 'href' => "$host/users/alice", 'name' => '@alice']],
];
[$a5, $o5] = addActivity($activities, $objects, $activityId, $objectId, 'Create', [], true, "$host/users/bob", [$AS_PUBLIC], '2024-03-06 11:00:00', $post5);
$post5['id'] = $GLOBALS['lastObjectIds'][$o5];

// 6. Alice: poll (Question)
$post6 = [
    'type' => 'Question',
    'actor' => "$host/users/alice",
    'attributedTo' => "$host/users/alice",
    'content' => '<p>What is your favourite pet? #poll</p>',
    'to' => [$AS_PUBLIC],
    'cc' => [$aliceFollowers],
    'published' => '2024-03-07T12:00:00Z',
    'oneOf' => [
        ['type' => 'Note', 'name' => 'Cats', 'replies' => ['type' => 'Collection', 'totalItems' => 5]],
        ['type' => 'Note', 'name' => 'Dogs', 'replies' => ['type' => 'Collection', 'totalItems' => 3]],
    ],
    'votersCount' => 8,
    'endTime' => '2024-03-14T12:00:00Z',
];
addActivity($activities, $objects, $activityId, $objectId, 'Create', [], true, "$host/users/alice", [$AS_PUBLIC], '2024-03-07 12:00:00', $post6);

// 7. Remote post by carol
$remotePost = [
    'id' => 'https://remote.test/objects/remote-1',
    'type' => 'Note',
    'actor' => 'https://remote.test/users/carol',
    'attributedTo' => 'https://remote.test/users/carol',
    'content' => '<p>Hello from a remote instance #fediverse</p>',
    'to' => [$AS_PUBLIC],
    'cc' => ['https://remote.test/users/carol/followers'],
    'published' => '2024-03-08T09:00:00Z',
    'tag' => [
        ['type' => 'Mention', 'href' => "$host/users/alice", 'name' => '@alice@akkoma.test'],
        ['type' => 'Hashtag', 'href' => 'https://remote.test/tags/fediverse', 'name' => '#fediverse'],
    ],
];
[$a7, $o7] = addActivity($activities, $objects, $activityId, $objectId, 'Create', [], false, 'https://remote.test/users/carol', [$AS_PUBLIC], '2024-03-08 09:00:00', $remotePost);

// 8. Alice boosts carol's post
$announce = [
    'id' => "$host/activities/announce-1",
    'type' => 'Announce',
    'actor' => "$host/users/alice",
    'object' => 'https://remote.test/objects/remote-1',
    'to' => [$AS_PUBLIC],
    'cc' => [$aliceFollowers],
    'published' => '2024-03-08T10:00:00Z',
];
[$a8] = addActivity($activities, $objects, $activityId, $objectId, 'Announce', $announce, true, "$host/users/alice", [$AS_PUBLIC], '2024-03-08 10:00:00');

// 9. Alice likes Bob's reply
$like = [
    'id' => "$host/activities/like-1",
    'type' => 'Like',
    'actor' => "$host/users/alice",
    'object' => $post5['id'],
    'to' => ["$host/users/bob"],
    'published' => '2024-03-06T12:00:00Z',
];
[$a9] = addActivity($activities, $objects, $activityId, $objectId, 'Like', $like, true, "$host/users/alice", ["$host/users/bob"], '2024-03-06 12:00:00');

foreach ($objects as $o) {
    insert($pdo, 'objects', $o);
}
foreach ($activities as $a) {
    insert($pdo, 'activities', $a);
}

// Relationships
$relId = 100;
foreach ([
    [1, 3, 2],    // alice -> carol : accepted
    [2, 1, 2],    // bob -> alice : accepted
    [1, 5, 2],    // alice -> erin : accepted
    [2, 3, 1],    // bob -> carol : pending (carol's instance hasn't accepted)
] as $i => [$follower, $following, $state]) {
    insert($pdo, 'following_relationships', [
        'id' => $relId++,
        'follower_id' => $follower,
        'following_id' => $following,
        'state' => $state,
        'inserted_at' => ts($now, 100 + $i),
        'updated_at' => ts($now, 100 + $i),
    ]);
}

insert($pdo, 'user_relationships', [
    'id' => 900,
    'source_id' => 2,
    'target_id' => 3,
    'relationship_type' => 1, // block
    'inserted_at' => ts($now, 200),
    'updated_at' => ts($now, 200),
]);

// Bookmarks: alice bookmarks her own post 2
$activityRows = $pdo->query("SELECT id::text FROM activities WHERE data->>'type' = 'Create' ORDER BY id DESC")->fetchAll();
insert($pdo, 'bookmarks', [
    'id' => 1000,
    'user_id' => 1,
    'activity_id' => (int)$activityRows[1]['id'] ?? (int)$activityRows[0]['id'],
    'inserted_at' => ts($now, 300),
    'updated_at' => ts($now, 300),
]);

insert($pdo, 'markers', [
    'id' => 1100,
    'user_id' => 1,
    'timeline' => 'notifications',
    'last_read_id' => '999999',
    'inserted_at' => ts($now, 400),
    'updated_at' => ts($now, 400),
]);

insert($pdo, 'hashtags', [
    'id' => 2000,
    'name' => 'introduction',
    'inserted_at' => ts($now),
    'updated_at' => ts($now),
]);
insert($pdo, 'user_followed_hashtags', [
    'id' => 2100,
    'user_id' => 1,
    'hashtag_id' => 2000,
    'inserted_at' => ts($now),
    'updated_at' => ts($now),
]);

// Pinned post for alice: pin post 1
$alicePinned = json_encode([$post1['id'] => $post1], JSON_UNESCAPED_SLASHES);
$stmt = $pdo->prepare('UPDATE users SET pinned_objects = ? WHERE id = 1');
$stmt->execute([$alicePinned]);

// A tombstone, so we exercise "deleted post is skipped"
insert($pdo, 'object_tombstones', [
    'id' => 3000,
    'object_ap_id' => "$host/objects/deleted-static",
    'inserted_at' => ts($now),
    'updated_at' => ts($now),
]);

// A deleted post that is still in objects (Akkoma keeps rows around for a while)
addActivity($activities, $objects, $activityId, $objectId, 'Create', [], true, "$host/users/alice", [$AS_PUBLIC], '2024-03-09 00:00:00', [
    'id' => "$host/objects/deleted-static",
    'type' => 'Note',
    'actor' => "$host/users/alice",
    'content' => '<p>Deleted post</p>',
    'to' => [$AS_PUBLIC],
    'cc' => [],
    'published' => '2024-03-09T00:00:00Z',
]);
insert($pdo, 'objects', $objects[count($objects) - 1]);
insert($pdo, 'activities', $activities[count($activities) - 1]);

// ---------------------------------------------------------------------------
// Emoji pack on disk (Akkoma STATIC-DIR/emoji/<pack>/pack.txt + images)
// ---------------------------------------------------------------------------
$emojiDir = $argv[4] ?? '/tmp/akkoma-static/emoji';
@mkdir("$emojiDir/blobcat", 0777, true);
file_put_contents("$emojiDir/blobcat/pack.txt", "blobcat, blobcat.png\nblobcat_blob, blobcat_blob.png\n");
// 1x1 transparent PNGs are enough for the copy path
$tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
file_put_contents("$emojiDir/blobcat/blobcat.png", $tinyPng);
file_put_contents("$emojiDir/blobcat/blobcat_blob.png", $tinyPng);

echo "Fixture ready: " . count($users) . " users, " . (count($activities)) . " activities, " . (count($objects)) . " objects\n";
