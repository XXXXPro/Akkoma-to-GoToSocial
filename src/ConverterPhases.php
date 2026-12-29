<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Extension of the Converter with the remaining phases: emoji, profile media,
 * relationships (follows/blocks), interactions (likes/bookmarks/pins/markers)
 * and the final write-out. Split out purely for readability.
 */
trait ConverterPhases
{
    /** @var array<string,array{url:string,kind:string}> gts media id => source url + kind */
    private array $mediaCopies = [];

    /** @var array<int,string> 0 => own, 1 => remote */
    private array $profileMediaQueue = [];

    public function registerMediaCopy(string $mediaId, string $sourceUrl, string $kind): void
    {
        $this->mediaCopies[$mediaId] = ['url' => $sourceUrl, 'kind' => $kind];
    }

    public function mediaCopies(): array
    {
        return $this->mediaCopies;
    }

    /** @return array<string,string> ap_id of local accounts => gts account id */
    public function localApIdToAccountId(): array
    {
        $out = [];
        foreach ($this->s->accountIdByApId as $apId => $accountId) {
            if ($this->s->accounts[$accountId]['domain'] === null) {
                $out[$apId] = $accountId;
            }
        }

        return $out;
    }

    /** Called by Converter::convertAccount to remember avatar/banner sources. */
    public function queueProfileMedia(string $accountId, array $row, bool $isLocal): void
    {
        $hostUrl = $this->config->hostUrl();

        foreach (['avatar', 'banner', 'background'] as $field) {
            $data = AkkomaSource::jsonb($row[$field] ?? null);
            if (!is_array($data) || $data === []) {
                continue;
            }
            $url = null;
            foreach (['url', 'href'] as $k) {
                if (isset($data[$k]) && is_string($data[$k]) && $data[$k] !== '') {
                    $url = $data[$k];
                    break;
                }
            }
            if ($url === null) {
                // Akkoma sometimes stores {"url": [{"href": "..."}]}
                foreach ($data as $v) {
                    if (is_array($v) && isset($v[0]) && is_array($v[0]) && isset($v[0]['href'])) {
                        $url = (string)$v[0]['href'];
                        break;
                    }
                }
            }
            if ($url === null || $url === '') {
                continue;
            }
            $isMediaAvatar = $field === 'avatar';
            $isMediaHeader = $field !== 'avatar';
            $mediaId = Support::ulid(Support::timestampToMs($row['inserted_at']) ?? null);
            $contentType = Mapping::guessMimeType($url) ?? 'image/png';
            $media = [
                'id' => $mediaId,
                'created_at' => Support::normalizeTimestamp($row['inserted_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP'),
                'status_id' => null,
                'url' => $url,
                'remote_url' => null,
                'original_width' => 0,
                'original_height' => 0,
                'original_size' => 0,
                'original_aspect' => 0,
                'small_width' => 0,
                'small_height' => 0,
                'small_size' => 0,
                'small_aspect' => 0,
                'focus_x' => 0,
                'focus_y' => 0,
                'account_id' => $accountId,
                'description' => Support::nullify((string)($data['description'] ?? $data['name'] ?? '')),
                'scheduled_status_id' => null,
                'blurhash' => null,
                'file_path' => '',
                'file_content_type' => $contentType,
                'file_file_size' => 0,
                'thumbnail_path' => '',
                'thumbnail_content_type' => '',
                'thumbnail_file_size' => 0,
                'thumbnail_url' => null,
                'thumbnail_remote_url' => null,
                'avatar' => $isMediaAvatar,
                'header' => $isMediaHeader,
                'original_duration' => null,
                'original_framerate' => null,
                'original_bitrate' => null,
                'type' => Mapping::FILE_IMAGE,
                'error' => 0,
            ];
            $this->s->mediaByAccount[$accountId][] = $media;
            $this->registerMediaCopy($mediaId, $url, $isMediaAvatar ? 'avatar' : 'header');
            if ($isMediaAvatar) {
                $this->s->accounts[$accountId]['avatar_media_attachment_id'] = $mediaId;
            } elseif ($field === 'banner') {
                $this->s->accounts[$accountId]['header_media_attachment_id'] = $mediaId;
            }
        }
    }

    /* ================================================================== */
    /* Emoji packs                                                        */
    /* ================================================================== */

    public function convertEmoji(): void
    {
        if (!$this->config->importEmoji || $this->config->akkomaEmojiDir === null) {
            return;
        }
        $dir = rtrim($this->config->akkomaEmojiDir, '/');
        if (!is_dir($dir)) {
            $this->log->warn("Emoji dir '$dir' does not exist, skipping emoji import", 'emoji');
            return;
        }
        $this->log->info('Converting emoji packs from ' . $dir . '…', 'emoji');
        $found = 0;
        foreach (scandir($dir) ?: [] as $pack) {
            if ($pack === '.' || $pack === '..') {
                continue;
            }
            $packPath = "$dir/$pack";
            if (!is_dir($packPath)) {
                continue;
            }
            // Akkoma packs: pack.txt lines like "code, file.png" (older also "code, /emoji/pack/file.png")
            $index = "$packPath/pack.txt";
            if (is_readable($index)) {
                foreach (file($index, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                    $line = trim($line);
                    if ($line === '' || $line[0] === '#') {
                        continue;
                    }
                    $parts = array_map('trim', explode(',', $line, 2));
                    if (count($parts) < 2) {
                        continue;
                    }
                    [$code, $file] = $parts;
                    $file = basename($file);
                    $abs = "$packPath/$file";
                    if (!is_readable($abs)) {
                        continue;
                    }
                    $this->addEmoji($code, $abs, $pack);
                    $found++;
                }
                continue;
            }
            // Pack without pack.txt: file name is the shortcode.
            foreach (scandir($packPath) ?: [] as $file) {
                if ($file === '.' || $file === '..' || $file === 'pack.txt') {
                    continue;
                }
                $abs = "$packPath/$file";
                if (!is_file($abs)) {
                    continue;
                }
                $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (!in_array($ext, ['png', 'gif', 'webp', 'jpg', 'jpeg', 'svg', 'avif'], true)) {
                    continue;
                }
                $code = pathinfo($file, PATHINFO_FILENAME);
                $this->addEmoji($code, $abs, $pack);
                $found++;
            }
        }
        $this->log->info("  emoji imported: " . count($this->s->emojis) . " (from $found pack entries)");
    }

    private function addEmoji(string $code, string $path, string $category): void
    {
        $norm = Mapping::emojiShortcode($code);
        if ($norm === '' || isset($this->s->emojis[$norm])) {
            // First one wins; duplicates would violate GoToSocial's unique(shortcode, domain).
            return;
        }
        $contentType = Mapping::guessMimeType($path) ?? 'image/png';
        $id = Support::ulid();
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: 'png');
        $this->s->emojis[$norm] = [
            'id' => $id,
            'created_at' => gmdate('Y-m-d H:i:s.uP'),
            'updated_at' => gmdate('Y-m-d H:i:s.uP'),
            'shortcode' => $norm,
            'domain' => null,
            'image_remote_url' => null,
            'image_static_remote_url' => null,
            'image_url' => null,
            'image_static_url' => null,
            'image_path' => '',
            'image_static_path' => '',
            'image_content_type' => $contentType,
            'image_static_content_type' => '',
            'image_file_size' => 0,
            'image_static_file_size' => 0,
            'disabled' => false,
            'uri' => $this->config->hostUrl() . '/emoji/' . rawurlencode($norm),
            'visible_in_picker' => true,
            'category_id' => null,
            'error' => 0,
        ];
        $this->registerMediaCopy($id, $path, 'emoji');
        $this->s->counters['emoji_categories'][$category] = ($this->s->counters['emoji_categories'][$category] ?? 0) + 1;
    }

    /* ================================================================== */
    /* Follows / blocks                                                   */
    /* ================================================================== */

    public function convertRelationships(): void
    {
        $this->log->info('Converting follows…', 'relations');
        $hostUrl = $this->config->hostUrl();
        $follows = 0;
        $requests = 0;

        foreach ($this->akkoma->followingRelationships() as $rel) {
            $followerAp = $this->akkomaApIdForUser((string)$rel['follower_id']);
            $followingAp = $this->akkomaApIdForUser((string)$rel['following_id']);
            if ($followerAp === null || $followingAp === null) {
                continue;
            }
            $followerId = $this->s->accountIdByApId[$followerAp] ?? null;
            $followingId = $this->s->accountIdByApId[$followingAp] ?? null;
            if ($followerId === null || $followingId === null || $followerId === $followingId) {
                continue;
            }
            $follower = $this->s->accounts[$followerId];
            $isLocalFollower = $follower['domain'] === null;
            if (!$isLocalFollower && !$this->config->importRemoteStatuses) {
                // Remote-to-any relationships are irrelevant for our own instance.
                continue;
            }

            $state = (int)($rel['state'] ?? 0);
            if ($state === Mapping::AKKOMA_FOLLOW_REJECT) {
                continue; // rejected follows are not relationships at all
            }
            $createdMs = Support::timestampToMs($rel['inserted_at'] ?? null) ?? Support::nowMs();
            $createdAt = Support::normalizeTimestamp($rel['inserted_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP', intdiv($createdMs, 1000));
            $id = Support::ulid($createdMs);
            $uri = $this->followUri($follower, $followingAp, $id);
            $flags = Mapping::FOLLOW_SHOW_REBLOGS; // Akkoma has no per-follow reblog toggle; default = show

            $row = [
                'id' => $id,
                'created_at' => $createdAt,
                'uri' => $uri,
                'account_id' => $followerId,
                'target_account_id' => $followingId,
                'flags' => $flags,
            ];
            $this->fillFollowFlagsColumns($row);

            if ($state === Mapping::AKKOMA_FOLLOW_PENDING) {
                $this->s->followRequests[] = $row;
                $requests++;
            } else {
                $this->s->follows[] = $row;
                $follows++;
            }
        }
        $this->log->info("  follows: $follows, pending follow requests: $requests");

        // Blocks live in user_relationships (relationship_type = 1)
        $blocks = 0;
        foreach ($this->akkoma->userRelationships() as $sourceAkkomaId => $rows) {
            $sourceAp = $this->akkomaApIdForUser((string)$sourceAkkomaId);
            $sourceId = $sourceAp !== null ? ($this->s->accountIdByApId[$sourceAp] ?? null) : null;
            if ($sourceId === null || $this->s->accounts[$sourceId]['domain'] !== null) {
                continue;
            }
            foreach ($rows as $row) {
                if ((int)$row['relationship_type'] !== Mapping::AKKOMA_REL_BLOCK) {
                    continue;
                }
                $targetAp = $this->akkomaApIdForUser((string)$row['target_id']);
                $targetId = $targetAp !== null ? ($this->s->accountIdByApId[$targetAp] ?? null) : null;
                if ($targetId === null) {
                    continue;
                }
                $createdMs = Support::timestampToMs($row['inserted_at'] ?? null) ?? Support::nowMs();
                $id = Support::ulid($createdMs);
                $blockUri = $hostUrl . '/users/' . rawurlencode((string)$this->s->accounts[$sourceId]['username']) . '/blocks/' . $id;
                $this->s->blocks[] = [
                    'id' => $id,
                    'created_at' => Support::normalizeTimestamp($row['inserted_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP'),
                    'updated_at' => Support::normalizeTimestamp($row['updated_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP'),
                    'uri' => $blockUri,
                    'account_id' => $sourceId,
                    'target_account_id' => $targetId,
                ];
                $blocks++;
            }
        }
        $this->log->info("  blocks: $blocks");
    }

    /**
     * GoToSocial 0.22.x moved Follow(reply) state into a `flags` bitfield, replacing
     * the old show_reblogs/notify columns which were removed. Detect which schema the
     * target actually has and fill both so this works on old *and* new GTS versions.
     */
    private function fillFollowFlagsColumns(array &$row): void
    {
        static $hasOld = null;
        if ($hasOld === null) {
            $hasOld = $this->gts->db()->columnExists('follows', 'show_reblogs');
        }
        if ($hasOld) {
            $row['show_reblogs'] = true;
            $row['notify'] = false;
        }
    }

    private function followUri(array $follower, string $targetApId, string $id): string
    {
        if ($follower['domain'] === null) {
            return $this->config->hostUrl()
                . '/users/' . rawurlencode((string)$follower['username']) . '/follow/' . $id;
        }

        return (string)$follower['uri'] . '#follow/' . $id;
    }

    private function akkomaApIdForUser(string $akkomaUserId): ?string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach ($this->akkomaUsers as $id => $row) {
                $map[$id] = (string)$row['ap_id'];
            }
        }

        return $map[$akkomaUserId] ?? null;
    }

    /* ================================================================== */
    /* Interactions: likes, bookmarks, pins, read markers                 */
    /* ================================================================== */

    public function convertInteractions(): void
    {
        if (!$this->config->importInteractions) {
            return;
        }
        $this->log->info('Converting likes, bookmarks and pins…', 'interactions');
        $this->convertFaves();
        $this->convertBookmarks();
        $this->convertPins();
        $this->convertMarkers();
    }

    private function convertFaves(): void
    {
        $count = 0;
        foreach ($this->akkoma->likeActivities() as $activity) {
            $actor = (string)($activity['actor'] ?? '');
            $objectUri = is_array($activity['object'] ?? null)
                ? (string)($activity['object']['id'] ?? '')
                : (string)($activity['object'] ?? '');
            if ($actor === '' || $objectUri === '') {
                continue;
            }
            $accountId = $this->s->accountIdByApId[$actor] ?? null;
            $statusId = $this->s->statusIdByApId[$objectUri] ?? null;
            if ($accountId === null || $statusId === null) {
                continue;
            }
            if ($this->s->accounts[$accountId]['domain'] !== null) {
                continue; // only local users' likes matter
            }
            $status = $this->s->statuses[$statusId];
            $createdMs = Support::timestampToMs($activity['published'] ?? null)
                ?? Support::timestampToMs($activity['_inserted_at'] ?? null)
                ?? Support::nowMs();
            $id = Support::ulid($createdMs);
            $this->s->faves[] = [
                'id' => $id,
                'created_at' => Support::normalizeTimestamp($activity['published'] ?? null)
                    ?? Support::normalizeTimestamp($activity['_inserted_at'] ?? null)
                    ?? gmdate('Y-m-d H:i:s.uP', intdiv($createdMs, 1000)),
                'updated_at' => Support::normalizeTimestamp($activity['_inserted_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP'),
                'account_id' => $accountId,
                'target_account_id' => $status['account_id'],
                'status_id' => $statusId,
                'uri' => $this->faveUri($this->s->accounts[$accountId], $id),
                'pending_approval' => false,
                'approved_by_uri' => null,
            ];
            $count++;
        }
        $this->log->info("  likes: $count");
    }

    private function faveUri(array $account, string $id): string
    {
        if ($account['domain'] === null) {
            return $this->config->hostUrl() . '/users/' . rawurlencode((string)$account['username']) . '/liked/' . $id;
        }

        return (string)$account['uri'] . '#likes/' . $id;
    }

    private function convertBookmarks(): void
    {
        $count = 0;
        foreach ($this->akkoma->bookmarks() as $bookmark) {
            $userId = (string)$bookmark['user_id'];
            $accountId = $this->s->accountIdByAkomaId_or_null($userId);
            if ($accountId === null || $this->s->accounts[$accountId]['domain'] !== null) {
                continue;
            }
            $activity = AkkomaSource::decodeJson($bookmark['activity_data'] ?? null);
            if ($activity === null) {
                continue;
            }
            $objectUri = is_array($activity['object'] ?? null) ? (string)($activity['object']['id'] ?? '') : (string)($activity['object'] ?? '');
            $statusId = $this->s->statusIdByApId[$objectUri] ?? null;
            if ($statusId === null) {
                continue;
            }
            $createdMs = Support::timestampToMs($bookmark['inserted_at'] ?? null) ?? Support::nowMs();
            $this->s->bookmarks[] = [
                'id' => Support::ulid($createdMs),
                'created_at' => Support::normalizeTimestamp($bookmark['inserted_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP'),
                'updated_at' => Support::normalizeTimestamp($bookmark['inserted_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP'),
                'account_id' => $accountId,
                'target_account_id' => $this->s->statuses[$statusId]['account_id'],
                'status_id' => $statusId,
            ];
            $count++;
        }
        $this->log->info("  bookmarks: $count");
    }

    private function convertPins(): void
    {
        $count = 0;
        foreach ($this->akkomaUsers as $akkomaId => $row) {
            $accountId = $this->s->accountIdByAkkomaId[(string)$akkomaId] ?? null;
            if ($accountId === null || $this->s->accounts[$accountId]['domain'] !== null) {
                continue;
            }
            foreach ($this->akkoma->pinnedApIds($row) as $apId) {
                $statusId = $this->s->statusIdByApId[(string)$apId] ?? null;
                if ($statusId === null) {
                    $this->s->skip('pin of status that was not imported');
                    continue;
                }
                $this->s->pins[] = [
                    'status_id' => $statusId,
                    'account_id' => $accountId,
                    'created_at' => Support::normalizeTimestamp($row['updated_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP'),
                ];
                $count++;
            }
        }
        $this->log->info("  pinned posts: $count");
    }

    private function convertMarkers(): void
    {
        $count = 0;
        foreach ($this->akkoma->markers() as $marker) {
            $userId = (string)$marker['user_id'];
            $accountId = $this->s->accountIdByAkkomaId[$userId] ?? null;
            if ($accountId === null || $this->s->accounts[$accountId]['domain'] !== null) {
                continue;
            }
            if ((string)($marker['timeline'] ?? '') !== 'notifications') {
                continue;
            }
            // Akkoma's last_read_id is an Akkoma notification id; GoToSocial markers
            // reference a *status* id, so only migrate when we can map it. Otherwise
            // mark as "read up to now" using the newest imported notification-ish status.
            $this->s->markerNotifications[$accountId] = $marker;
            $count++;
        }
        $this->log->info("  notification markers: $count");
    }

    /* ================================================================== */
    /* Final stats + write                                                */
    /* ================================================================== */

    public function finalizeStats(): void
    {
        // followers / following / statuses counts are not stored by GoToSocial as
        // authoritative data (they are recomputed), but AccountStats rows must exist
        // and are shown in the API until regenerated.
        $followers = [];
        foreach ($this->s->follows as $f) {
            $followers[$f['target_account_id']] = ($followers[$f['target_account_id']] ?? 0) + 1;
        }
        $following = [];
        foreach ($this->s->follows as $f) {
            $following[$f['account_id']] = ($following[$f['account_id']] ?? 0) + 1;
        }
        $statuses = [];
        $lastStatus = [];
        foreach ($this->s->statuses as $status) {
            $acc = $status['account_id'];
            if ($status['boost_of_id'] === null) {
                $statuses[$acc] = ($statuses[$acc] ?? 0) + 1;
            }
            if (!isset($lastStatus[$acc]) || $status['created_at'] > $lastStatus[$acc]) {
                $lastStatus[$acc] = $status['created_at'];
            }
        }
        $pins = [];
        foreach ($this->s->pins as $pin) {
            $pins[$pin['account_id']] = ($pins[$pin['account_id']] ?? 0) + 1;
        }
        $requests = [];
        foreach ($this->s->followRequests as $r) {
            $requests[$r['target_account_id']] = ($requests[$r['target_account_id']] ?? 0) + 1;
        }

        foreach ($this->s->accountStats as $accountId => $_) {
            $this->s->accountStats[$accountId] = [
                'account_id' => $accountId,
                'regenerated_at' => gmdate('Y-m-d H:i:s.uP'),
                'followers_count' => $followers[$accountId] ?? 0,
                'following_count' => $following[$accountId] ?? 0,
                'follow_requests_count' => $requests[$accountId] ?? 0,
                'statuses_count' => $statuses[$accountId] ?? 0,
                'statuses_pinned_count' => $pins[$accountId] ?? 0,
                'last_status_at' => isset($lastStatus[$accountId]) ? Support::normalizeTimestamp($lastStatus[$accountId]) : null,
            ];
        }
    }

    /**
     * Write everything. Requires a clean target DB (either freshly initialised
     * GoToSocial schema, or one we've wiped with --allow-wipe).
     */
    public function write(): void
    {
        $this->log->info('Writing to the GoToSocial database…', 'write');
        $db = $this->gts->db();
        $appId = $this->gts->ensureInstanceApplication();
        $instanceAccountId = $this->gts->ensureInstanceAccount($appId);

        // Mark the local domain as a known instance so the web UI doesn't treat it as remote.
        $this->upsertInstance();

        foreach ($this->s->users as $userId => $user) {
            $this->s->users[$userId]['created_by_application_id'] = $appId;
        }

        // 1. Accounts (dependencies: none but the account id itself)
        foreach ($this->s->accounts as $account) {
            $this->gts->insertAccount($account);
        }
        $this->log->info('  accounts: ' . count($this->s->accounts));

        // 2. Emoji must exist before statuses reference them.
        foreach ($this->s->emojis as $emoji) {
            $this->gts->insertEmoji($emoji);
        }
        if ($this->s->emojis !== []) {
            $this->log->info('  emojis: ' . count($this->s->emojis));
        }

        // 3. Account avatar/header media, then settings + stats.
        $accountMedia = [];
        foreach ($this->s->mediaByAccount as $rows) {
            foreach ($rows as $row) {
                $accountMedia[] = $row;
            }
        }
        $this->gts->insertMany('media_attachments', $accountMedia);

        $this->gts->insertMany('account_settings', array_values($this->s->accountSettings));
        $this->gts->insertMany('account_stats', array_values($this->s->accountStats));

        // 4. Tags. GoToSocial denormalises the hashtag *ids* of a status into
        //    statuses.tags (text[]); the actual names live in `tags`. So tags must
        //    exist (and their ids be known) before the statuses that reference them.
        $this->s->tagIds = [];
        $now = gmdate('Y-m-d H:i:s.uP');
        foreach ($this->s->tags as $name => $info) {
            $tagId = Support::ulid(Support::timestampToMs($info['created'] ?? null));
            $this->s->tagIds[$name] = $tagId;
            $this->gts->db()->insert('tags', [
                'id' => $tagId,
                'created_at' => $info['created'] ?? $now,
                'updated_at' => $info['created'] ?? $now,
                'name' => $name,
                'useable' => true,
                'listable' => true,
            ]);
        }

        // 5. Statuses. Insert in ULID order so foreign key-ish reads (threads) behave.
        $statuses = $this->s->statuses;
        foreach ($statuses as $statusId => $status) {
            $names = $this->s->statusTags[$statusId] ?? [];
            if ($names === []) {
                continue;
            }
            $ids = [];
            foreach ($names as $name) {
                if (isset($this->s->tagIds[$name])) {
                    $ids[] = $this->s->tagIds[$name];
                }
            }
            $statuses[$statusId]['tags'] = $ids === [] ? null : $ids;
        }
        ksort($statuses);
        foreach ($statuses as $status) {
            $this->gts->insertStatus($status);
        }
        $this->log->info('  statuses: ' . count($statuses));

        // 6. Attachments of statuses. Their status_id is set, so they go straight in.
        $media = [];
        foreach ($this->s->mediaByStatus as $rows) {
            foreach ($rows as $row) {
                $media[] = $row;
            }
        }
        $this->gts->insertMany('media_attachments', $media);

        // 7. Polls, mentions, tag links.
        $this->gts->insertMany('polls', array_values($this->s->polls));
        $mentions = [];
        foreach ($this->s->mentionsByStatus as $rows) {
            foreach ($rows as $row) {
                $mentions[] = $row;
            }
        }
        $this->gts->insertMany('mentions', $mentions);

        $statusToTags = [];
        foreach ($this->s->statusTags as $statusId => $names) {
            foreach ($names as $name) {
                if (isset($this->s->tagIds[$name])) {
                    $statusToTags[] = ['status_id' => $statusId, 'tag_id' => $this->s->tagIds[$name]];
                }
            }
        }
        $this->gts->insertMany('status_to_tags', $statusToTags);
        if ($this->s->tags !== []) {
            $this->log->info('  tags: ' . count($this->s->tags) . ', tag links: ' . count($statusToTags));
        }

        // 8. Relationships, interactions.
        $this->gts->insertMany('follows', $this->s->follows);
        $this->gts->insertMany('follow_requests', $this->s->followRequests);
        $this->gts->insertMany('blocks', $this->s->blocks);
        $this->gts->insertMany('status_faves', $this->s->faves);
        $this->gts->insertMany('status_bookmarks', $this->s->bookmarks);
        $this->gts->insertMany('status_pins', $this->s->pins);
        $this->log->info(sprintf(
            '  follows: %d, follow requests: %d, blocks: %d, likes: %d, bookmarks: %d, pins: %d',
            count($this->s->follows),
            count($this->s->followRequests),
            count($this->s->blocks),
            count($this->s->faves),
            count($this->s->bookmarks),
            count($this->s->pins)
        ));

        // 8. Users last (they reference accounts + applications).
        foreach ($this->s->users as $user) {
            $this->gts->insertMany('users', [$user]);
        }
        $this->log->info('  users: ' . count($this->s->users));

        // 9. Markers
        foreach ($this->s->markerNotifications as $accountId => $marker) {
            $this->writeNotificationMarker($accountId, $marker);
        }

        unset($instanceAccountId); // instance account already written; silence unused-var linters
    }

    private function upsertInstance(): void
    {
        $db = $this->gts->db();
        $exists = $db->fetch('SELECT id FROM instances WHERE domain = ?', [$this->config->domain]);
        if ($exists !== null) {
            return;
        }
        $db->insert('instances', [
            'id' => Support::ulid(),
            'domain' => $this->config->domain,
            'software' => 'gotosocial',
            'latest_successful_delivery' => gmdate('Y-m-d H:i:s.uP'),
        ]);
    }

    private function writeNotificationMarker(string $accountId, array $marker): void
    {
        // GoToSocial markers.last_read_id must be a *status* id that exists (it is
        // rendered as "read up to"). Akkoma stored a notification id, so approximate:
        // the most recent status visible to the user at marker time.
        $lastReadId = '00000000000000000000000000';
        $updatedAt = Support::normalizeTimestamp($marker['updated_at'] ?? $marker['inserted_at'] ?? null) ?? gmdate('Y-m-d H:i:s.uP');
        $newest = null;
        foreach ($this->s->statuses as $statusId => $status) {
            if ($status['created_at'] <= $updatedAt && ($newest === null || $statusId > $newest)) {
                $newest = $statusId;
            }
        }
        if ($newest !== null) {
            $lastReadId = $newest;
        }
        $this->gts->db()->insert('markers', [
            'account_id' => $accountId,
            'name' => 'notifications',
            'updated_at' => $updatedAt,
            'version' => 0,
            'last_read_id' => $lastReadId,
        ]);
    }
}
