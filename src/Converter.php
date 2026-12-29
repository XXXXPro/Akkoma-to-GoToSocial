<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * The actual Akkoma -> GoToSocial conversion pipeline.
 *
 * Phases (each phase only depends on the previous ones):
 *
 *  1. accounts        — local users + the accounts they touch (follows/mentions)
 *  2. emoji           — Akkoma emoji packs -> local GoToSocial emojis
 *  3. statuses        — Create activities (posts) with media, polls, mentions, tags
 *  4. boosts          — Announce activities -> statuses with boost_of_id
 *  5. relationships   — follows / follow requests / blocks
 *  6. interactions    — faves, bookmarks, pins, notification markers
 *  7. users           — GoToSocial user rows (passwords + reset tokens)
 *
 * Everything is written to the State object first; write() flushes in a single
 * transaction so a failed run leaves the target database untouched.
 */
final class Converter
{
    use ConverterPhases;

    private State $s;

    /** @var array<string,int> ap_id => akkoma user row id, for resolving mentions fast */
    private array $akkomaUserIdByApId = [];

    /** @var array<string,array> akkoma user id => row */
    private array $akkomaUsers = [];

    /** @var array<string,int> akkoma user id => 1 if local */
    private array $localAkkomaUsers = [];

    /** @var array<string,string> akkoma user id => key pem, from signing_keys */
    private array $signingKeys = [];

    /** @var array{users:array,activities:array,signing_keys:bool} */
    private array $caps = ['users' => [], 'activities' => [], 'signing_keys' => false];

    /** @var list<array> activities loaded lazily for bookmark resolution: akkoma activity id => data */
    private array $bookmarkActivities = [];

    /** @var array<string,string> ap_id => gts status id, for every object we've seen (local or remote) */
    private array $objectStatusIds = [];

    public function __construct(
        private Config $config,
        private AkkomaSource $akkoma,
        private GtsSink $gts,
        private Logger $log,
    ) {
        $this->s = new State();
    }

    public function state(): State
    {
        return $this->s;
    }

    /* ================================================================== */
    /* 0. Bootstrapping                                                    */
    /* ================================================================== */

    public function loadAkkomaUsers(): void
    {
        $this->log->info('Loading Akkoma accounts…', 'accounts');
        $rows = $this->akkoma->allUsers();
        foreach ($rows as $row) {
            $row['nickname']=strtolower($row['nickname']);
            $this->akkomaUsers[(string)$row['id']] = $row;
            $this->akkomaUserIdByApId[(string)$row['ap_id']] = (string)$row['id'];
            if (!empty($row['local'])) {
                $this->localAkkomaUsers[(string)$row['id']] = 1;
            }
            if (!empty($row['keys'])) $this->signingKeys[(string)$row['id']] = $row['keys'];
        }
        $this->log->info(sprintf(
            '  %d accounts total, %d local',
            count($this->akkomaUsers),
            count($this->localAkkomaUsers)
        ));

/*        foreach ($this->akkoma->signingKeys() as $userId => $key) {
            $pem = (string)($key['private_key'] ?? '');
            if ($pem !== '') {
                print $pem 
                $this->signingKeys[(string)$userId] = $pem;
            }             
        }*/
    }

    /* ================================================================== */
    /* 1. Accounts                                                         */
    /* ================================================================== */

    public function convertAccounts(): void
    {
        $this->log->info('Converting accounts…', 'accounts');
        $this->caps = $this->akkoma->capabilities();
        $localIds = array_keys($this->localAkkomaUsers);
        $imported = 0;

        foreach ($localIds as $id) {
            $this->convertAccount($this->akkomaUsers[$id], true);
            $imported++;
        }
        $this->log->info("  local accounts: $imported");

        if ($this->config->importRemoteAccounts) {
            $referred = $this->referredAkkomaUserIds();
            $remote = 0;
            while ($referred !== []) {
                $batch = array_slice($referred, 0, 1);
                $referred = array_slice($referred, 1);
                $userRow = $this->akkomaUsers[$batch[0]] ?? null;
                if ($userRow === null || isset($this->s->accountIdByApId[(string)$userRow['ap_id']])) {
                    continue;
                }
                $this->convertAccount($userRow, false);
                $remote++;
            }
            $this->log->info("  remote accounts referenced by local activity: $remote");
        }
    }

    /**
     * Every non-local Akkoma user that a local user follows, is followed by, mentions,
     * boosts, or replies to. Loaded lazily because a large instance can have a huge
     * users table but only a fraction of it is relevant.
     *
     * @return list<string> akkoma user ids
     */
    private function referredAkkomaUserIds(): array
    {
        $wanted = [];

        // follows (both directions)
        foreach ($this->akkoma->followingRelationships() as $rel) {
            $f = (string)$rel['follower_id'];
            $t = (string)$rel['following_id'];
            if (isset($this->localAkkomaUsers[$f]) && !isset($this->localAkkomaUsers[$t])) {
                $wanted[$t] = true;
            }
            if (isset($this->localAkkomaUsers[$t]) && !isset($this->localAkkomaUsers[$f])) {
                $wanted[$f] = true;
            }
        }

        // mentions / boost targets found in local objects & activities
        foreach ($this->akkoma->fetchMentionAndBoostApIds() as $apId) {
            $userId = $this->akkomaUserIdByApId[$apId] ?? null;
            if ($userId !== null && !isset($this->localAkkomaUsers[$userId])) {
                $wanted[$userId] = true;
            }
        }

        $this->log->info(sprintf('  %d distinct remote accounts referenced', count($wanted)));

        return array_keys($wanted);
    }

    public function convertAccount(array $row, bool $isLocal): string
    {
        $apId = (string)$row['ap_id'];
        if (isset($this->s->accountIdByApId[$apId])) {
            return $this->s->accountIdByApId[$apId];
        }

        $akkomaUserId = (string)$row['id'];
        $createdMs = Support::timestampToMs($row['inserted_at']) ?? Support::nowMs();
        $createdAt = Support::normalizeTimestamp($row['inserted_at']) ?? gmdate('Y-m-d H:i:s.uP');
        $updatedAt = Support::normalizeTimestamp($row['updated_at'] ?? null) ?? $createdAt;
        $accountId = Support::ulid($createdMs);

        $username = Mapping::username((string)$row['nickname']);
        $domain = $isLocal ? null : $this->domainOf((string)$row['ap_id']);
        $hostUrl = $this->config->hostUrl();

        // URIs: for local accounts we deliberately use GoToSocial's canonical shapes.
        // For remote accounts we keep the original AP ids.
        if ($isLocal) {
            $uris = GtsUris::forActor($hostUrl, 'users', $username);
            $uri = $uris['actor_uri'];
            $url = $uris['actor_url'];
            $inbox = $uris['inbox_uri'];
            $outbox = $uris['outbox_uri'];
            $following = $uris['following_uri'];
            $followers = $uris['followers_uri'];
            $featured = $uris['featured_uri'];
            $publicKeyUri = $uris['public_key_uri'];
        } else {
            $uri = $apId;
            $url = isset($row['uri']) && $row['uri'] !== null && $row['uri'] !== '' ? (string)$row['uri'] : $apId;
            $inbox = (string)($row['inbox'] ?? '') ?: null;
            $outbox = (string)($row['outbox'] ?? '') ?: null;
            $following = (string)($row['following_address'] ?? '') ?: null;
            $followers = (string)($row['follower_address'] ?? '') ?: null;
            $featured = (string)($row['featured_address'] ?? '') ?: null;
            $publicKeyUri = $apId . '#main-key';
        }

        [$privateKeyJson, $publicKeyJson] = $this->keysFor($row, $isLocal, $publicKeyUri);

        $fieldsRaw = $this->profileFields($row);
        $fields = $this->htmlFields($fieldsRaw);

        $emojiIds = []; // populated after emojis are created; see attachAccountEmojis()

        $account = [
            'id' => $accountId,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
            'fetched_at' => $isLocal ? null : $updatedAt,
            'username' => $username,
            'domain' => $domain,
            'avatar_media_attachment_id' => null,
            'avatar_remote_url' => null,
            'header_media_attachment_id' => null,
            'header_remote_url' => null,
            'display_name' => Support::nullify($this->stringOrNull($row['name'] ?? null)),
            'emojis' => null,
            'fields' => $fields === [] ? null : json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'fields_raw' => $fieldsRaw === [] ? null : json_encode($fieldsRaw, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'note' => Support::nullify((string)($row['bio'] ?? '')),
            'note_raw' => $isLocal ? Support::nullify((string)($row['raw_bio'] ?? ($row['bio'] ?? ''))) : null,
            'memorialized_at' => $this->memorializedAt($row),
            'also_known_as_uris' => $this->alsoKnownAs($row),
            'moved_to_uri' => null,
            'move_id' => null,
            'locked' => (bool)($row['is_locked'] ?? false),
            'discoverable' => (bool)($row['is_discoverable'] ?? false),
            'uri' => $uri,
            'url' => $url,
            'inbox_uri' => $inbox,
            'shared_inbox_uri' => null,
            'outbox_uri' => $outbox,
            'following_uri' => $following,
            'followers_uri' => $followers,
            'featured_collection_uri' => $featured,
            'actor_type' => Mapping::actorType($row['actor_type'] ?? null),
            'private_key' => $privateKeyJson,
            'public_key' => $publicKeyJson,
            'public_key_uri' => $publicKeyUri,
            'public_key_expires_at' => null,
            'sensitized_at' => null,
            'silenced_at' => null,
            'suspended_at' => $this->suspendedAt($row),
            'suspension_origin' => null,
            'hides_to_public_from_unauthed_web' => false,
            'hides_cc_public_from_unauthed_web' => true,
            'indexable' => false,
        ];

        // Keep avatar/header urls around so media phase can create server-local copies.
        $this->s->accounts[$accountId] = $account;
        $this->s->accountIdByAkkomaId[$akkomaUserId] = $accountId;
        $this->s->accountIdByApId[$apId] = $accountId;

        // Account settings: GoToSocial requires a row for local users.
        $this->s->accountSettings[$accountId] = $this->accountSettingsRow($accountId, $row, $createdAt, $updatedAt);

        // Stats are recomputed at the end but need a row for every account.
        $this->s->accountStats[$accountId] = [
            'account_id' => $accountId,
            'regenerated_at' => null,
            'followers_count' => 0,
            'following_count' => 0,
            'follow_requests_count' => 0,
            'statuses_count' => 0,
            'statuses_pinned_count' => 0,
            'last_status_at' => null,
        ];

        if ($isLocal) {
            $password = Support::randomPassword();
            $now = gmdate('Y-m-d H:i:s.uP');
            $userId = Support::ulid($createdMs + 1);
            $resetToken = Support::randomToken();
            $this->s->users[$userId] = [
                'id' => $userId,
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'email' => Support::nullify((string)($row['email'] ?? '')),
                'account_id' => $accountId,
                'encrypted_password' => password_hash($password, PASSWORD_BCRYPT, ['cost' => Support::bcryptCost()]),
                'sign_up_ip' => null,
                'invite_id' => null,
                'locale' => Support::nullify($this->localeFor($row)),
                'created_by_application_id' => null, // filled in at write time
                'last_emailed_at' => null,
                'confirmation_token' => null,
                'confirmation_sent_at' => null,
                'confirmed_at' => $this->confirmedAt($row, $createdAt),
                'unconfirmed_email' => $this->unconfirmedEmail($row),
                'moderator' => (bool)($row['is_moderator'] ?? false),
                'admin' => (bool)($row['is_admin'] ?? false),
                'disabled' => !($row['is_active'] ?? true),
                'approved' => (bool)($row['is_approved'] ?? true),
                'reset_password_token' => $this->config->writePasswordResetTokens ? $resetToken : null,
                'reset_password_sent_at' => null,
                'external_id' => null,
                'reason' => null,
                'two_factor_secret' => null,
                'two_factor_backups' => null,
                'two_factor_enabled_at' => null,
            ];
            if ($this->config->writePasswordResetTokens) {
                $this->s->resetTokens[$userId] = $resetToken;
            }
            // 2FA (OTP) does not carry over: GoToSocial's TOTP secret store differs,
            // and keeping the old secret would let an attacker with the old secret in.
            if (!empty($row['mfa_totp_token']) || !empty($row['mfa_totp_secret'])) {
                $this->s->warnings[] = "2FA is enabled on Akkoma user '{$username}' but was NOT migrated; the user must set it up again.";
            }
        }

        // profile pictures: remember the source URLs for the media phase.
        $this->queueProfileMedia($accountId, $row, $isLocal);

        return $accountId;
    }

    /**
     * @return array{0:?string,1:string} [privateKey json|null, publicKey json]
     */
    private function keysFor(array $row, bool $isLocal, string $publicKeyUri): array
    {
        $apId = (string)$row['ap_id'];
        $userId = (string)$row['id'];
        $pem = $this->signingKeys[$userId] ?? null;

        // Older Akkoma/Pleroma kept the private key in users.data["keys"]; some
        // deployments. Fall back to that when the signing_keys table is missing.
        if ($pem === null && !$this->caps['signing_keys']) {
            $data = AkkomaSource::decodeJson($row['data'] ?? null) ?? [];
            $pem = isset($data['keys']) && is_string($data['keys']) ? $data['keys'] : null;
        }

        if ($pem !== null && $pem !== '') {
            try {
                $key = RsaKey::fromPem($pem);

                return [$key->privateKeyGoJson(), $key->publicKeyGoJson()];
            } catch (\Throwable $e) {
                $this->log->warn("Could not parse the private key for $apId: " . $e->getMessage(), 'keys');
            }
        }

        if ($isLocal) {
            $this->log->warn("Local account $apId has no usable signing key — generated a new one. Its old federated identity can no longer sign requests.", 'keys');
            $key = RsaKey::fromPem(RsaKey::generatePem());

            return [$key->privateKeyGoJson(), $key->publicKeyGoJson()];
        }

        // Remote accounts: we only have the public key, if anything.
        $this->s->warnings[] = "No public key available for remote account $apId; generated placeholder key (signature validation of their posts will fail until refreshed).";
        $key = RsaKey::fromPem(RsaKey::generatePem());

        return [null, $key->publicKeyGoJson()];
    }

    private function accountSettingsRow(string $accountId, array $row, string $createdAt, string $updatedAt): array
    {
        $settings = AkkomaSource::decodeJson($row['pleroma_settings_store'] ?? null) ?? [];
        $scope = (string)($row['default_scope'] ?? 'public');
        $privacy = Mapping::userDefaultScopeToVisibility($scope, Mapping::VIS_PUBLIC);
        if ($privacy === Mapping::VIS_DIRECT) {
            // GoToSocial refuses direct as a default, downgrade to followers-only,
            // which is what a direct-by-default Akkoma user effectively wants.
            $privacy = Mapping::VIS_FOLLOWERS;
        }
        $contentType = null;
        if (!empty($row['no_rich_text'])) {
            $contentType = 'text/plain';
        }

        $rowSettings = [
            'account_id' => $accountId,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
            'sensitive' => false,
            'language' => $this->localeFor($row) ?? 'en',
            'status_content_type' => $contentType,
            'theme' => null,
            'custom_css' => null,
            'enable_rss' => false,
            'hide_collections' => (bool)($row['hide_follows'] ?? false),
            'interaction_policy_direct' => null,
            'interaction_policy_mutuals_only' => null,
            'interaction_policy_followers_only' => null,
            'interaction_policy_unlocked' => null,
            'interaction_policy_public' => null,
            'privacy' => $privacy,
            'web_layout' => 1,
            'web_include_boosts' => false,
        ];

        if ($this->config->importInteractionPolicies) {
            $this->applyDmPolicy($rowSettings, (string)($row['accepts_direct_messages_from'] ?? 'everybody'));
        }

        return $rowSettings;
    }

    /**
     * Akkoma's `accepts_direct_messages_from` (everybody | people_i_follow | nobody)
     * maps onto GoToSocial's *interaction policies* — that's the only mechanism
     * GoToSocial has for restricting who may DM / reply.
     */
    private function applyDmPolicy(array &$settings, string $policy): void
    {
        $default = self::defaultInteractionPolicy(Mapping::VIS_DIRECT);
        switch ($policy) {
            case 'people_i_follow':
                $default['CanReply'] = ['Automatic' => ['author', 'followers'], 'ManualApproval' => ['mentioned']];
                $default['CanLike'] = ['Automatic' => ['author', 'followers'], 'ManualApproval' => ['mentioned']];
                $default['CanAnnounce'] = ['Automatic' => ['author'], 'ManualApproval' => []];
                break;
            case 'nobody':
                $default['CanReply'] = ['Automatic' => ['author'], 'ManualApproval' => []];
                $default['CanLike'] = ['Automatic' => ['author', 'mentioned'], 'ManualApproval' => []];
                $default['CanAnnounce'] = ['Automatic' => ['author'], 'ManualApproval' => []];
                break;
            case 'everybody':
            default:
                break;
        }
        $settings['interaction_policy_direct'] = json_encode($default, JSON_UNESCAPED_SLASHES);
    }

    /** GoToSocial's default interaction policy JSON for a visibility. */
    public static function defaultInteractionPolicy(int $visibility): array
    {
        return match ($visibility) {
            Mapping::VIS_DIRECT => [
                'CanLike' => ['Automatic' => ['author', 'mentioned'], 'ManualApproval' => []],
                'CanReply' => ['Automatic' => ['author', 'mentioned'], 'ManualApproval' => []],
                'CanAnnounce' => ['Automatic' => ['author', 'mentioned'], 'ManualApproval' => []],
            ],
            Mapping::VIS_FOLLOWERS, Mapping::VIS_MUTUALS => [
                'CanLike' => ['Automatic' => ['author', 'followers', 'mentioned'], 'ManualApproval' => []],
                'CanReply' => ['Automatic' => ['author', 'followers', 'mentioned'], 'ManualApproval' => []],
                'CanAnnounce' => ['Automatic' => ['author', 'followers', 'mentioned'], 'ManualApproval' => []],
            ],
            default => [
                'CanLike' => ['Automatic' => ['public', 'author', 'followers', 'mentioned'], 'ManualApproval' => []],
                'CanReply' => ['Automatic' => ['public', 'author', 'followers', 'mentioned'], 'ManualApproval' => []],
                'CanAnnounce' => ['Automatic' => ['public', 'author', 'followers', 'mentioned'], 'ManualApproval' => []],
            ],
        };
    }

    /** Akkoma `fields` is [{name, value}] where value is plain text. */
    private function profileFields(array $row): array
    {
        $raw = $row['raw_fields'] ?? null;
        $parsed = AkkomaSource::jsonb($raw);
        if (!is_array($parsed) || $parsed === []) {
            $parsed = AkkomaSource::jsonb($row['fields'] ?? null);
        }
        if (!is_array($parsed)) {
            return [];
        }
        $out = [];
        foreach ($parsed as $field) {
            if (!is_array($field)) {
                continue;
            }
            $name = trim((string)($field['name'] ?? ''));
            $value = trim((string)($field['value'] ?? ''));
            if ($name === '' || $value === '') {
                continue;
            }
            $out[] = ['name' => $name, 'value' => $value];
        }

        return $out;
    }

    /** GoToSocial stores HTML-ish fields in `fields`, plain in `fields_raw`. */
    private function htmlFields(array $fieldsRaw): array
    {
        $out = [];
        foreach ($fieldsRaw as $f) {
            $out[] = ['name' => htmlspecialchars($f['name'], ENT_QUOTES), 'value' => htmlspecialchars($f['value'], ENT_QUOTES)];
        }

        return $out;
    }

    private function localeFor(array $row): ?string
    {
        $lang = trim((string)($row['language'] ?? ''));
        if ($lang === '') {
            return null;
        }
        // Akkoma may store "en_US"-ish values; GoToSocial wants BCP47.
        $lang = str_replace('_', '-', $lang);

        return $lang;
    }

    private function alsoKnownAs(array $row): ?array
    {
        $aka = AkkomaSource::jsonb($row['also_known_as'] ?? null);
        if (!is_array($aka) || $aka === []) {
            return null;
        }
        $out = [];
        foreach ($aka as $uri) {
            if (is_string($uri) && $uri !== '') {
                $out[] = $uri;
            }
        }

        return $out === [] ? null : $out;
    }

    private function memorializedAt(array $row): ?string
    {
        $data = AkkomaSource::decodeJson($row['data'] ?? null) ?? [];
        if (!empty($data['memorialized']) || !empty($row['memorialized'])) {
            return Support::normalizeTimestamp($row['updated_at'] ?? null);
        }

        return null;
    }

    private function suspendedAt(array $row): ?string
    {
        // Akkoma's preferred term is deactivation; `is_active = false` covers
        // admin-forced deactivation. We keep accounts active in GoToSocial but
        // disabled (see users.disabled), because a suspension also hides posts.
        return null;
    }

    private function confirmedAt(array $row, string $createdAt): ?string
    {
        return !empty($row['is_confirmed']) ? $createdAt : null;
    }

    private function unconfirmedEmail(array $row): ?string
    {
        // User never confirmed their address: GoToSocial puts it in unconfirmed_email
        // (and leaves `email` NULL) so the confirmation flow still works.
        if (empty($row['is_confirmed'])) {
            return Support::nullify((string)($row['email'] ?? ''));
        }

        return null;
    }

    private function domainOf(string $apId): ?string
    {
        $host = parse_url($apId, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : null;
    }

    private function stringOrNull(mixed $v): ?string
    {
        return is_string($v) ? $v : null;
    }
}
