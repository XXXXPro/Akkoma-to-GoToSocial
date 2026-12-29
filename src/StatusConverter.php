<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Conversion of Akkoma "Create" activities (posts) and Announce activities (boosts)
 * into GoToSocial Status rows — plus all their satellites: media attachments,
 * mentions, tags, polls and emoji references.
 *
 * Akkoma stores the whole ActivityPub object in objects.data, so the mapping is
 * largely:
 *
 *   object.id                 -> statuses.uri
 *   object.content            -> statuses.content   (already HTML in Akkoma)
 *   object.summary (or the
 *     object's sensitives?)   -> statuses.content_warning
 *   object.sensitive          -> statuses.flags |= StatusFlagSensitive
 *   object.inReplyTo          -> statuses.in_reply_to_uri (+ id when we know it)
 *   object.attachment[]       -> media_attachments (+ statuses.attachments[])
 *   object.tag[]              -> mentions / hashtags / emoji
 *   object.to / object.cc     -> statuses.visibility (+ boost/reply rules)
 *   object.oneOf / anyOf      -> polls (+ statuses.poll_id)
 *   object.published/epoch    -> statuses.created_at
 *
 * Boost (Announce) activities become "wrapper" Statuses with boost_of_id set.
 */
final class StatusConverter
{
    public function __construct(
        private Config $config,
        private AkkomaSource $akkoma,
        private Converter $converter,
        private Logger $log,
    ) {
    }

    private function s(): State
    {
        return $this->converter->state();
    }

    /** All local accounts, by AP id => gts account id. */
    private function localAccountApIds(): array
    {
        return $this->converter->localApIdToAccountId();
    }

    /* ================================================================== */
    /* Pass 1: objects (posts)                                             */
    /* ================================================================== */

    public function convertPosts(): void
    {
        $this->log->info('Converting posts (Create activities)…', 'statuses');
        $tombstoned = array_flip($this->akkoma->tombstonedApIds());
        $localApIds = $this->localAccountApIds();
        $count = 0;
        $skipped = 0;

        foreach ($this->akkoma->createActivities() as $pair) {
            $object = $pair['object'];
            $activity = $pair['activity'];
            $actor = (string)($object['actor'] ?? $object['attributedTo'] ?? ($activity['actor'] ?? ''));
            if (is_array($object['attributedTo'] ?? null)) {
                $first = $object['attributedTo'][0] ?? null;
                $actor = is_string($first) ? $first : $actor;
            }

            $statusId = $this->convertObjectToStatus($object, $activity, $actor, $localApIds, $tombstoned);
            if ($statusId === null) {
                $skipped++;
                continue;
            }
            $count++;
            // remember author for boost/reply relation building
            $this->s()->actorByObjectApId[(string)$object['id']] = $actor;
        }

        $this->log->info("  posts created: $count" . ($skipped > 0 ? ", skipped: $skipped" : ''));
    }

    /**
     * Convert one AP object (Note, Question, Article, Page, Event...) into a gts status row.
     * Returns the gts status id, or null when the object is unusable / not wanted.
     */
    public function convertObjectToStatus(
        array $object,
        array $activity,
        string $actorApId,
        array $localApIds,
        array $tombstoned,
        ?array $boostOf = null
    ): ?string {
        $uri = isset($object['id']) ? (string)$object['id'] : '';
        if ($uri === '') {
            $this->s()->skip('object without id');
            return null;
        }
        if (isset($tombstoned[$uri])) {
            $this->s()->skip('tombstoned (deleted) post');
            return null;
        }
        if (isset($this->s()->statusIdByApId[$uri])) {
            return $this->s()->statusIdByApId[$uri];
        }

        $authorAccountId = $this->s()->accountIdByApId[$actorApId] ?? null;
        $isLocalAuthor = $authorAccountId !== null && isset($localApIds[$actorApId]);

        if ($authorAccountId === null) {
            $this->s()->skip('post by account that was not imported');
            return null;
        }
        if (!$isLocalAuthor && !$this->config->importRemoteStatuses) {
            $this->s()->skip('remote post (import-remote-statuses disabled)');
            return null;
        }

        $type = (string)($object['type'] ?? 'Note');
        if ($type === 'Question') {
            $type = 'Question';
        } elseif (!in_array($type, ['Note', 'Article', 'Page', 'Event', 'Video', 'Image', 'Audio'], true)) {
            $this->s()->skip('unsupported object type: ' . $type);
            return null;
        }

        $createdMs = $this->objectTimestampMs($object);
        $createdAt = Support::normalizeTimestamp($object['published'] ?? null)
            ?? Support::normalizeTimestamp($object['_inserted_at'] ?? null)
            ?? gmdate('Y-m-d H:i:s.uP', intdiv($createdMs, 1000));
        $statusId = Support::ulid($createdMs);

        $visibility = Mapping::visibility($object, $activity, $this->config->defaultVisibility);
        // A remote status cannot be "more visible" than what its addressing allows;
        // GoToSocial would serve it, so stick with the computed visibility.

        $content = (string)($object['content'] ?? $object['contentMap'][array_key_first($object['contentMap'] ?? [])] ?? '');
        $summary = (string)($object['summary'] ?? '');
        $sensitive = !empty($object['sensitive']);

        // Akkoma stores CW in `summary`; if `summary` is just a duplicate of `content`
        // (some cross-posters do that), don't treat it as a CW.
        $cw = '';
        if ($summary !== '' && !$this->summaryEqualsContent($summary, $content)) {
            $cw = $summary;
        }
        if ($cw !== '' || Mapping::htmlHasText($content) || $object['attachment'] ?? null) {
            // keep going; below we skip empty statuses the same way GoToSocial would
        }

        $flags = 0;
        if ($isLocalAuthor) {
            $flags |= Mapping::FLAG_LOCAL;
        }
        if ($visibility !== Mapping::VIS_DIRECT) {
            // "Federated" = was sent to more than just locally-named recipients.
            $flags |= Mapping::FLAG_FEDERATED;
        }
        if ($sensitive) {
            $flags |= Mapping::FLAG_SENSITIVE;
        }

        $language = $this->detectLanguage($object);
        $attachmentRows = $this->buildAttachments($object, $statusId, $authorAccountId, $createdAt);
        $pollRow = null;
        $pollId = null;
        if ($type === 'Question') {
            $pollRow = $this->buildPoll($object, $statusId);
            if ($pollRow !== null) {
                $pollId = $pollRow['id'];
            }
        }

        $inReplyToUri = isset($object['inReplyTo']) && is_string($object['inReplyTo']) ? $object['inReplyTo'] : null;
        $inReplyToId = null;
        $inReplyToAccountId = null;
        if ($inReplyToUri !== null && $inReplyToUri !== '') {
            $inReplyToId = $this->s()->statusIdByApId[$inReplyToUri] ?? null;
            $inReplyToAccountId = $this->replyTargetAccount($inReplyToUri);
        }

        $attachmentIds = array_map(static fn (array $a): string => (string)$a['id'], $attachmentRows);
        $mentionRows = $this->buildMentions($object, $statusId, $authorAccountId, $actorApId, $createdAt);
        $tagNames = $this->buildTags($object, $statusId, $createdAt);
        if ($tagNames !== [] && $content !== '') {
            // GoToSocial stores hashtags as anchors *inside* the status HTML (this is
            // what its own formatter produces); it does not linkify on render. Without
            // this the tags exist in the DB but never become clickable.
            $content = $this->linkifyHashtags($content, $tagNames, $isLocalAuthor);
        }
        $emojiIds = $this->resolveEmojiIds($object, $isLocalAuthor);

        $account = $this->s()->accounts[$authorAccountId];
        $accountUri = (string)$account['uri'];
        $accountUsername = (string)$account['username'];
        $accountDomain = $account['domain'];

        $statusUri = $isLocalAuthor
            ? GtsUris::statusUri($this->config->hostUrl(), $accountUsername, $statusId)
            : $uri;
        $statusUrl = $isLocalAuthor
            ? GtsUris::statusUrl($this->config->hostUrl(), $accountUsername, $statusId)
            : (isset($object['url']) && is_string($object['url']) && $object['url'] !== '' ? $object['url'] : $uri);

        // GoToSocial stores the CW *text* in content_warning_text, HTML in content_warning
        $cwText = Mapping::htmlToText($cw);

        $row = [
            'id' => $statusId,
            'created_at' => $createdAt,
            'edited_at' => null,
            'fetched_at' => $isLocalAuthor ? null : $createdAt,
            'uri' => $statusUri,
            'url' => $statusUrl,
            'content' => Support::nullify($content),
            'attachments' => $attachmentIds === [] ? null : $attachmentIds,
            'tags' => $tagNames === [] ? null : $tagNames,
            'mentions' => $mentionRows === [] ? null : array_map(static fn (array $m): string => (string)$m['id'], $mentionRows),
            'emojis' => $emojiIds === [] ? null : $emojiIds,
            'account_id' => $authorAccountId,
            'account_uri' => $accountUri,
            'in_reply_to_id' => $inReplyToId,
            'in_reply_to_uri' => Support::nullify($inReplyToUri),
            'in_reply_to_account_id' => $inReplyToAccountId,
            'boost_of_id' => $boostOf['status_id'] ?? null,
            'boost_of_account_id' => $boostOf['account_id'] ?? null,
            'content_warning' => Support::nullify($cw),
            'language' => $language,
            'created_with_application_id' => null,
            'activity_streams_type' => $type,
            'text' => Support::nullify(Mapping::htmlToText($content)),
            'poll_id' => $pollId,
            'interaction_policy' => null,
            'approved_by_uri' => null,
            'edits' => null,
            'visibility' => $visibility,
            'content_type' => Mapping::CONTENT_PLAIN,
            'content_warning_text' => Support::nullify($cwText),
            'thread_id' => '00000000000000000000000000',
            'flags' => $flags,
        ];

        // A status with no text, no media, no poll is empty — skip it (GoToSocial rejects those).
        if (($row['content'] === null) && $attachmentRows === [] && $pollRow === null && $row['content_warning'] === null) {
            $this->s()->skip('empty post (no content, media or poll)');
            return null;
        }

        // Apply interaction policies for local statuses, mirroring the account defaults.
        if ($isLocalAuthor && $this->config->importInteractionPolicies) {
            $row['interaction_policy'] = null; // null means "use default for visibility"
        }

        $this->s()->statuses[$statusId] = $row;
        $this->s()->statusIdByApId[$uri] = $statusId;
        $this->objectStatusIds[$uri] = $statusId;
        if ($attachmentRows !== []) {
            $this->s()->mediaByStatus[$statusId] = $attachmentRows;
        }
        if ($mentionRows !== []) {
            $this->s()->mentionsByStatus[$statusId] = $mentionRows;
        }
        if ($pollRow !== null) {
            $this->s()->polls[$pollId] = $pollRow;
        }

        return $statusId;
    }

    private function summaryEqualsContent(string $summary, string $content): bool
    {
        $norm = static fn (string $s): string => trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');

        return $norm($summary) !== '' && $norm($summary) === $norm($content);
    }

    private function objectTimestampMs(array $object): int
    {
        foreach (['published', 'updated', '_inserted_at'] as $key) {
            $ms = Support::timestampToMs($object[$key] ?? null);
            if ($ms !== null) {
                return $ms;
            }
        }

        return Support::nowMs();
    }

    private function detectLanguage(array $object): ?string
    {
        $map = $object['contentMap'] ?? null;
        if (is_array($map) && $map !== []) {
            $first = array_key_first($map);
            if (is_string($first) && $first !== '') {
                return str_replace('_', '-', $first);
            }
        }
        if (isset($object['language']) && is_string($object['language']) && $object['language'] !== '') {
            return str_replace('_', '-', $object['language']);
        }

        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Attachments                                                         */
    /* ------------------------------------------------------------------ */

    /** @return list<array> media_attachments rows for a status */
    private function buildAttachments(array $object, string $statusId, string $accountId, string $createdAt): array
    {
        $out = [];
        $items = Mapping::attachments($object);
        if ($items === []) {
            return $out;
        }
        $attachUrl = $object['attachment_url'] ?? null;

        foreach ($items as $i => $item) {
            $url = $item['url'];
            // Akkoma stores local uploads on the *same host*. If they are local, we
            // can hand GoToSocial the file directly (see MediaImporter) — otherwise
            // GoToSocial will fetch the remote URL when it first needs to serve it.
            $isOwnHost = $this->isOwnHost($url);
            $id = Support::ulid(Support::timestampToMs($createdAt) ?? null);
            $mime = $item['mediaType'] ?? Mapping::guessMimeType($url);
            $fileType = Mapping::fileType($mime, $item['type']);

            $row = [
                'id' => $id,
                'created_at' => $createdAt,
                'status_id' => $statusId,
                'url' => $url,
                'remote_url' => $isOwnHost ? null : $url,
                'original_width' => $item['width'] ?? 0,
                'original_height' => $item['height'] ?? 0,
                'original_size' => 0,
                'original_aspect' => $this->aspect($item['width'] ?? null, $item['height'] ?? null),
                'small_width' => 0,
                'small_height' => 0,
                'small_size' => 0,
                'small_aspect' => 0,
                'focus_x' => 0,
                'focus_y' => 0,
                'account_id' => $accountId,
                'description' => Support::nullify($item['name']),
                'scheduled_status_id' => null,
                'blurhash' => Support::nullify($item['blurhash']),
                'file_path' => '',
                'file_content_type' => (string)$mime,
                'file_file_size' => 0,
                'thumbnail_path' => '',
                'thumbnail_content_type' => '',
                'thumbnail_file_size' => 0,
                'thumbnail_url' => null,
                'thumbnail_remote_url' => $isOwnHost ? null : $url,
                'avatar' => false,
                'header' => false,
                'original_duration' => null,
                'original_framerate' => null,
                'original_bitrate' => null,
                'type' => $fileType,
                'error' => 0,
            ];
            $this->converter->registerMediaCopy($id, $url, 'attachment');
            $out[] = $row;
        }

        // Some Akkoma posts keep the "link preview" image in attachment_url
        if ($attachUrl !== null && is_string($attachUrl) && $attachUrl !== '') {
            // GoToSocial has no separate link-preview media; skip it, status.text keeps the link.
        }

        return $out;
    }

    private function aspect(?int $w, ?int $h): float
    {
        if ($w === null || $h === null || $w <= 0 || $h <= 0) {
            return 0.0;
        }

        return round($w / $h, 3);
    }

    private function isOwnHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && strcasecmp($host, $this->config->domain) === 0;
    }

    /* ------------------------------------------------------------------ */
    /* Polls                                                              */
    /* ------------------------------------------------------------------ */

    private function buildPoll(array $object, string $statusId): ?array
    {
        $multiple = false;
        $options = [];
        $votes = [];
        if (isset($object['anyOf']) && is_array($object['anyOf'])) {
            $multiple = true;
            $optionsRaw = $object['anyOf'];
        } elseif (isset($object['oneOf']) && is_array($object['oneOf'])) {
            $optionsRaw = $object['oneOf'];
        } else {
            return null;
        }
        foreach ($optionsRaw as $opt) {
            $name = is_array($opt) ? (string)($opt['name'] ?? '') : (string)$opt;
            if ($name === '') {
                continue;
            }
            $options[] = $name;
            $replies = is_array($opt) ? (int)($opt['replies']['totalItems'] ?? 0) : 0;
            $votes[] = $replies;
        }
        if ($options === []) {
            return null;
        }
        $voters = (int)($object['votersCount'] ?? (is_array($object['voters'] ?? null) ? count($object['voters']) : array_sum($votes)));

        return [
            'id' => Support::ulid(Support::timestampToMs($object['published'] ?? null)),
            'multiple' => $multiple,
            'hide_counts' => false,
            'options' => json_encode($options, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'votes' => json_encode($votes),
            'voters' => $voters,
            'status_id' => $statusId,
            'closed_at' => Support::normalizeTimestamp($object['closed'] ?? null),
            'expires_at' => Support::normalizeTimestamp($object['endTime'] ?? null),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Mentions                                                           */
    /* ------------------------------------------------------------------ */

    /** @return list<array> mentions rows */
    private function buildMentions(array $object, string $statusId, string $authorAccountId, string $authorApId, string $createdAt): array
    {
        $out = [];
        $seen = [];
        foreach (Mapping::mentions($object) as $mention) {
            $href = $mention['href'];
            if (isset($seen[$href])) {
                continue;
            }
            $seen[$href] = true;
            $targetAccountId = $this->s()->accountIdByApId[$href] ?? null;
            if ($targetAccountId === null) {
                // Mention points at an account we have not imported (usually a remote
                // account only referenced in passing). That's fine — GoToSocial keeps
                // mentions only for known accounts.
                $this->s()->skip('mention of account not imported');
                continue;
            }
            $target = $this->s()->accounts[$targetAccountId];
            $uri = $href;
            if ($target['domain'] === null) {
                $uri = GtsUris::forActor($this->config->hostUrl(), 'users', (string)$target['username'])['actor_uri'];
            }
            $out[] = [
                'id' => Support::ulid(Support::timestampToMs($createdAt)),
                'created_at' => $createdAt,
                'status_id' => $statusId,
                'origin_account_id' => $authorAccountId,
                'origin_account_uri' => $authorApId,
                'target_account_id' => $targetAccountId,
                'silent' => false,
            ];
        }

        return $out;
    }

    /** Best-effort: who does this reply target? */
    private function replyTargetAccount(string $inReplyToUri): ?string
    {
        $known = $this->s()->statusIdByApId[$inReplyToUri] ?? null;
        if ($known !== null) {
            return $this->s()->statuses[$known]['account_id'] ?? null;
        }
        // The replied-to object may be stored in Akkoma without being imported yet.
        $cached = $this->s()->actorByObjectApId[$inReplyToUri] ?? null;
        if ($cached !== null) {
            return $this->s()->accountIdByApId[$cached] ?? null;
        }

        return null;
    }

    /* ------------------------------------------------------------------ */
    /* Tags (hashtags)                                                     */
    /* ------------------------------------------------------------------ */

    /** @return list<string> tag names used by the status */
    private function buildTags(array $object, string $statusId, string $createdAt): array
    {
        $names = [];
        foreach (Mapping::hashtags($object) as $tag) {
            $name = mb_strtolower($tag['name']);
            if ($name === '') {
                continue;
            }
            $names[] = $name;
            if (!isset($this->s()->tags[$name])) {
                $this->s()->tags[$name] = ['name' => $name, 'created' => $createdAt];
            }
        }
        $names = array_values(array_unique($names));
        if ($names !== []) {
            $this->s()->statusTags[$statusId] = $names;
        }

        return $names;
    }

    /**
     * Turn bare hashtags in already-sanitised HTML into the exact anchors that
     * GoToSocial's own formatter emits:
     *
     *   <a href="https://host/tags/name" class="mention hashtag" rel="tag nofollow
     *      noreferrer noopener" target="_blank">#<span>name</span></a>
     *
     * Only text outside existing tags/anchors is touched.
     *
     * @param list<string> $tagNames
     */
    private function linkifyHashtags(string $html, array $tagNames, bool $isLocal): string
    {
        if ($tagNames === []) {
            return $html;
        }
        $host = rtrim($this->config->hostUrl(), '/');
        $parts = preg_split('~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        $insideAnchor = false;
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) { // a tag
                if (preg_match('~^<(/?)a\b~i', $part, $m) === 1) {
                    $insideAnchor = $m[1] === '';
                }
                continue;
            }
            if ($insideAnchor || $part === '') {
                continue;
            }
            $parts[$i] = preg_replace_callback(
                '~(?<!<span>)#([\p{L}\p{N}_]+)~u',
                function (array $m) use ($tagNames, $host, $isLocal): string {
                    $name = mb_strtolower($m[1]);
                    if (!in_array($name, $tagNames, true)) {
                        return $m[0];
                    }
                    // Local tags live under our own host; remote tags keep the old instance
                    // URL, which still resolves as long as the source instance is around.
                    $href = $host . '/tags/' . rawurlencode($name);

                    return '<a href="' . $href . '" class="mention hashtag" rel="tag nofollow noreferrer noopener"'
                        . ' target="_blank">#<span>' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span></a>';
                },
                $part
            ) ?? $part;
        }

        return implode('', $parts);
    }

    /* ------------------------------------------------------------------ */
    /* Emoji                                                              */
    /* ------------------------------------------------------------------ */

    /** @return list<string> gts emoji ids referenced by this status */
    private function resolveEmojiIds(array $object, bool $isLocal): array
    {
        $ids = [];
        foreach (Mapping::emojiShortcodes($object) as $code) {
            $norm = Mapping::emojiShortcode($code);
            if (isset($this->s()->emojis[$norm])) {
                $ids[] = (string)$this->s()->emojis[$norm]['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /* ================================================================== */
    /* Pass 2: boosts (Announce)                                          */
    /* ================================================================== */

    public function convertBoosts(): void
    {
        $this->log->info('Converting boosts (Announce activities)…', 'statuses');
        $localApIds = $this->localAccountApIds();
        $count = 0;
        $skipped = 0;

        foreach ($this->akkoma->announceActivities() as $activity) {
            $actor = (string)($activity['actor'] ?? '');
            $boostedUri = is_array($activity['object'] ?? null)
                ? (string)($activity['object']['id'] ?? '')
                : (string)($activity['object'] ?? '');
            if ($actor === '' || $boostedUri === '') {
                $skipped++;
                continue;
            }
            $boosterAccountId = $this->s()->accountIdByApId[$actor] ?? null;
            if ($boosterAccountId === null) {
                $skipped++;
                continue;
            }
            $isLocalBooster = isset($localApIds[$actor]);
            if (!$isLocalBooster && !$this->config->importRemoteStatuses) {
                $skipped++;
                continue;
            }

            // Ensure the boosted object itself exists.
            $boostedStatusId = $this->s()->statusIdByApId[$boostedUri] ?? null;
            if ($boostedStatusId === null) {
                $object = $this->akkoma->objectsByApId([$boostedUri])[$boostedUri] ?? null;
                if ($object === null) {
                    $this->s()->skip('boost of unknown object');
                    $skipped++;
                    continue;
                }
                $targetActor = (string)($object['actor'] ?? $object['attributedTo'] ?? '');
                if (is_array($object['attributedTo'] ?? null)) {
                    $targetActor = (string)($object['attributedTo'][0] ?? $targetActor);
                }
                $boostedStatusId = $this->convertObjectToStatus(
                    $object,
                    [],
                    $targetActor,
                    $localApIds,
                    []
                );
                if ($boostedStatusId === null) {
                    $skipped++;
                    continue;
                }
            }

            // If the boost target ended up not imported, the wrapper means nothing.
            $boostedRow = $this->s()->statuses[$boostedStatusId] ?? null;
            if ($boostedRow === null) {
                $skipped++;
                continue;
            }

            $createdMs = Support::timestampToMs($activity['published'] ?? null)
                ?? Support::timestampToMs($activity['_inserted_at'] ?? null)
                ?? Support::nowMs();
            $createdAt = Support::normalizeTimestamp($activity['published'] ?? null)
                ?? Support::normalizeTimestamp($activity['_inserted_at'] ?? null)
                ?? gmdate('Y-m-d H:i:s.uP', intdiv($createdMs, 1000));
            $statusId = Support::ulid($createdMs);

            $account = $this->s()->accounts[$boosterAccountId];
            $isLocal = $account['domain'] === null;
            $flags = 0;
            if ($isLocal) {
                $flags |= Mapping::FLAG_LOCAL;
            }
            $flags |= Mapping::FLAG_FEDERATED;

            $statusUri = $isLocal
                ? GtsUris::statusUri($this->config->hostUrl(), (string)$account['username'], $statusId)
                : (string)$boostedUri . '#announce/' . $statusId;
            $statusUrl = $isLocal
                ? GtsUris::statusUrl($this->config->hostUrl(), (string)$account['username'], $statusId)
                : null;

            $this->s()->statuses[$statusId] = [
                'id' => $statusId,
                'created_at' => $createdAt,
                'edited_at' => null,
                'fetched_at' => $isLocal ? null : $createdAt,
                'uri' => $statusUri,
                'url' => $statusUrl,
                'content' => null,
                'attachments' => null,
                'tags' => null,
                'mentions' => null,
                'emojis' => null,
                'account_id' => $boosterAccountId,
                'account_uri' => (string)$account['uri'],
                'in_reply_to_id' => null,
                'in_reply_to_uri' => null,
                'in_reply_to_account_id' => null,
                'boost_of_id' => $boostedStatusId,
                'boost_of_account_id' => $boostedRow['account_id'],
                'content_warning' => null,
                'language' => null,
                'created_with_application_id' => null,
                'activity_streams_type' => 'Note',
                'text' => null,
                'poll_id' => null,
                'interaction_policy' => null,
                'approved_by_uri' => null,
                'edits' => null,
                'visibility' => $boostedRow['visibility'],
                'content_type' => null,
                'content_warning_text' => null,
                'thread_id' => '00000000000000000000000000',
                'flags' => $flags,
            ];
            // Boost wrappers are addressable only through their own URI, which for a
            // remote booster is derived from the original announce id.
            if (!$isLocal && isset($activity['id'])) {
                $this->s()->statusIdByApId[(string)$activity['id']] = $statusId;
            }
            $count++;
        }
        $this->log->info("  boosts created: $count" . ($skipped > 0 ? ", skipped: $skipped" : ''));
    }
}
