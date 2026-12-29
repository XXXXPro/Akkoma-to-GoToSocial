<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Runtime configuration. Everything is settable via CLI flags and may also come
 * from a simple KEY=VALUE config file (see convert.php --help).
 */
final class Config
{
    /** Source: Akkoma PostgreSQL connection */
    public string $akkomaDsn = '';

    /** Target: GoToSocial PostgreSQL connection */
    public string $gtsDsn = '';

    /** Instance domain as used by Akkoma (host only, no scheme). GoToSocial will use the same. */
    public string $domain = '';

    /** Scheme to use when rebuilding local URIs (http/https). */
    public string $scheme = 'https';

    /** Path to the Akkoma STATIC-DIR/emoji directory (emoji packs). Optional. */
    public ?string $akkomaEmojiDir = null;

    /** Path to Akkoma uploads directory (STATIC-DIR/media). Used to copy avatars/banners/attachments. */
    public ?string $akkomaUploadsDir = null;

    /** Path the GoToSocial instance stores media in (storage-local-base-path). */
    public ?string $gtsStorageDir = null;

    /** Directory to write the report + generated passwords to. */
    public string $outputDir = __DIR__ . '/../output';

    /** Default visibility assumed for Akkoma posts without explicit to/cc (Akkoma's default is public). */
    public string $defaultVisibility = 'public';

    /** Import remote (non-local) accounts referenced by local users' posts/follows. */
    public bool $importRemoteAccounts = true;

    /** Import posts authored by *remote* accounts (e.g. to keep reply context complete). */
    public bool $importRemoteStatuses = false;

    /** Import local users' likes/bookmarks/pins. */
    public bool $importInteractions = true;

    /** Import emoji packs from the Akkoma static dir, if given. */
    public bool $importEmoji = true;

    /** Preserve Akkoma account ids. */
    public bool $importAccountNotes = true;

    /** Preserve dm permission as GoToSocial interaction policies. */
    public bool $importInteractionPolicies = true;

    /** Generate and write a "password reset" token for every user (so admins can trigger reset links). */
    public bool $writePasswordResetTokens = true;

    /** Perform a dry run: do all conversions, write the report, but roll back. */
    public bool $dryRun = false;

    /** Truncate/delete any pre-existing GoToSocial user data before importing (DANGEROUS). */
    public bool $allowWipe = false;

    /** Verbose logging. */
    public bool $verbose = false;

    /** Log level for Akkoma2Gts\Logger */
    public int $logLevel = Logger::INFO;

    /** @var array<string,string> extra Akkoma "source data" overrides, e.g. when columns are missing */
    public array $sourceOverrides = [];

    public function hostUrl(): string
    {
        return $this->scheme . '://' . $this->domain;
    }

    /** Load key=value pairs from a simple config file (KEY=VALUE, # comments). */
    public function loadFile(string $path): void
    {
        if (!is_readable($path)) {
            throw new \RuntimeException("Config file '$path' is not readable");
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (!str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && $v[-1] === $v[0]) {
                $v = substr($v, 1, -1);
            }
            $this->apply($k, $v);
        }
    }

    /** Apply one setting by its (lowercase, dash or underscore separated) name. */
    public function apply(string $key, string $value): void
    {
        $norm = str_replace(['-', '.'], '_', strtolower(trim($key)));
        switch ($norm) {
            case 'akkoma':
            case 'akkoma_dsn':
            case 'source_dsn':
            case 'akkoma_db':
            case 'dsn':
                $this->akkomaDsn = $value;
                break;
            case 'gts_dsn':
            case 'target_dsn':
            case 'gts':
            case 'gts_db':
            case 'gotosocial':
            case 'target':
            case 'gotosocial_dsn':
                $this->gtsDsn = $value;
                break;
            case 'domain':
            case 'host':
                $this->domain = self::domainOnly($value);
                break;
            case 'scheme':
            case 'protocol':
                $this->scheme = strtolower(rtrim($value, ':/'));
                break;
            case 'emoji_dir':
            case 'akkoma_emoji_dir':
                $this->akkomaEmojiDir = $value;
                break;
            case 'uploads_dir':
            case 'akkoma_uploads_dir':
                $this->akkomaUploadsDir = $value;
                break;
            case 'storage_dir':
            case 'gts_storage_dir':
                $this->gtsStorageDir = $value;
                break;
            case 'output_dir':
                $this->outputDir = $value;
                break;
            case 'default_visibility':
                $this->defaultVisibility = $value;
                break;
            case 'import_remote_accounts':
                $this->importRemoteAccounts = self::bool($value);
                break;
            case 'import_remote_statuses':
                $this->importRemoteStatuses = self::bool($value);
                break;
            case 'import_interactions':
                $this->importInteractions = self::bool($value);
                break;
            case 'import_emoji':
                $this->importEmoji = self::bool($value);
                break;
            case 'import_account_notes':
                $this->importAccountNotes = self::bool($value);
                break;
            case 'import_interaction_policies':
                $this->importInteractionPolicies = self::bool($value);
                break;
            case 'password_reset_tokens':
            case 'write_password_reset_tokens':
                $this->writePasswordResetTokens = self::bool($value);
                break;
            case 'dry_run':
                $this->dryRun = self::bool($value);
                break;
            case 'allow_wipe':
                $this->allowWipe = self::bool($value);
                break;
            case 'verbose':
                $this->verbose = self::bool($value);
                break;
            default:
                throw new \InvalidArgumentException("Unknown configuration option '$key'");
        }
    }

    public static function bool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on', 'y'], true);
    }

    public static function domainOnly(string $value): string
    {
        $value = trim($value);
        if (str_contains($value, '://')) {
            $parts = parse_url($value);
            $value = $parts['host'] ?? $value;
            if (isset($parts['port'])) {
                $value .= ':' . $parts['port'];
            }
        }

        return rtrim($value, '/');
    }

    public function validate(): void
    {
        $errors = [];
        if ($this->akkomaDsn === '') {
            $errors[] = 'akkoma DSN is required (--akkoma-dsn=postgres://user:pass@host:5432/akkoma)';
        }
        if ($this->gtsDsn === '') {
            $errors[] = 'gotosocial DSN is required (--gts-dsn=postgres://user:pass@host:5432/gotosocial)';
        }
        if ($this->domain === '') {
            $errors[] = 'domain is required (--domain=example.org)';
        }
        if (!in_array($this->scheme, ['http', 'https'], true)) {
            $errors[] = "scheme must be http or https (got '{$this->scheme}')";
        }
        if (!in_array($this->defaultVisibility, ['public', 'unlisted', 'private', 'direct'], true)) {
            $errors[] = "default-visibility must be one of public, unlisted, private, direct";
        }
        if ($errors !== []) {
            throw new \RuntimeException("Configuration errors:\n  - " . implode("\n  - ", $errors));
        }
    }

    /**
     * Storage path for an attachment inside the GoToSocial storage backend.
     * Must match internal/uris.StoragePathForAttachment:
     *   <accountID>/<mediaType>/<mediaSize>/<mediaID>.<ext>
     */
    public function storagePathForAttachment(string $accountId, string $mediaType, string $mediaSize, string $mediaId, string $ext): string
    {
        return $accountId . '/' . $mediaType . '/' . $mediaSize . '/' . $mediaId . '.' . $ext;
    }

    /**
     * Emoji files are served from the fileserver under the *instance account* id,
     * mirroring internal/media.ProcessingEmoji: <instanceAccountID>/emoji/<size>/<id>.<ext>
     */
    public function storagePathForEmoji(string $emojiId, string $ext): string
    {
        return $this->instanceAccountId . '/emoji/original/' . $emojiId . '.' . $ext;
    }

    /**
     * GoToSocial addresses emoji by their *static* URL: the fileserver handler
     * reconstructs `.../emoji/static/<id>.png` and looks the emoji up by
     * image_static_url. So a migrated emoji MUST have a static path ending in .png
     * (GoToSocial always stores the static variant as PNG), otherwise every request
     * for it 404s with "emoji not found" and it silently vanishes from timelines.
     */
    public function storagePathForEmojiStatic(string $emojiId): string
    {
        return $this->instanceAccountId . '/emoji/static/' . $emojiId . '.png';
    }

    /** Set by the sink once the GoToSocial instance account exists. */
    public string $instanceAccountId = '00000000000000000000000000';
}
