#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * akkoma2gotosocial — migrate an Akkoma (Pleroma) database into GoToSocial.
 *
 * Usage:
 *   php convert.php --akkoma-dsn=postgres://akkoma:pw@127.0.0.1/akkoma \
 *                   --gts-dsn=postgres://gotosocial:pw@127.0.0.1/gotosocial \
 *                   --domain=example.org [options]
 *
 * See --help for the full option list.
 */

namespace Akkoma2Gts;

require __DIR__ . '/src/Support.php';
require __DIR__ . '/src/Config.php';
require __DIR__ . '/src/Database.php';
require __DIR__ . '/src/AkkomaSource.php';
require __DIR__ . '/src/Mapping.php';
require __DIR__ . '/src/RsaKey.php';
require __DIR__ . '/src/State.php';
require __DIR__ . '/src/GtsSink.php';
require __DIR__ . '/src/ConverterPhases.php';
require __DIR__ . '/src/Converter.php';
require __DIR__ . '/src/StatusConverter.php';
require __DIR__ . '/src/MediaImporter.php';

const VERSION = '1.0.0';

function usage(): void
{
    $script = basename($_SERVER['SCRIPT_NAME'] ?? 'convert.php');
    $version = VERSION;
    echo <<<TXT
akkoma2gotosocial v$version — convert an Akkoma database into a GoToSocial database.

USAGE
  php $script --akkoma-dsn=... --gts-dsn=... --domain=EXAMPLE.ORG [OPTIONS]

REQUIRED
  --akkoma-dsn=DSN        Source Akkoma PostgreSQL, e.g. postgres://akkoma:secret@127.0.0.1:5432/akkoma
                          (also accepted: host=...;port=...;dbname=...;user=...;password=...)
  --gts-dsn=DSN           Target GoToSocial PostgreSQL (initialize by starting GoToSocial once)
  --domain=example.org    Domain Akkoma serves on. GoToSocial will use the same, so
                          local actor URIs are rewritten to GoToSocial's canonical shapes.

OPTIONS
  --scheme=https            http|https (default https)
  --config=FILE             Read options from a KEY=VALUE file (CLI options win)
  --emoji-dir=DIR           Akkoma STATIC-DIR/emoji (copies emoji packs to GoToSocial)
  --uploads-dir=DIR         Akkoma STATIC-DIR/media (lets media be copied without HTTP)
  --storage-dir=DIR         GoToSocial storage-local-base-path (copies media files)
  --output-dir=DIR          Where the report/passwords are written (default ./output)
  --default-visibility=V    Public/unlisted/private/direct for posts with no addressing
                            (default: public, matching Akkoma's default scope)
  --import-remote-accounts=0|1   Import accounts local users follow / mention (default 1)
  --import-remote-statuses=0|1   Also import remote statuses (default 0)
  --import-interactions=0|1      Import likes, bookmarks, pins, markers (default 1)
  --import-emoji=0|1             Import emoji from --emoji-dir (default 1)
  --import-interaction-policies=0|1  Map Akkoma direct-message settings (default 1)
  --password-reset-tokens=0|1    Persist/export reset tokens (requires a GTS-supported reset flow; default 1)
  --allow-wipe=0|1               Delete existing GoToSocial user data first (default 0)
  --dry-run=0|1                  Preview changes, then roll back; no media is copied (default 0)
  --verbose=0|1                  Debug logging

WHAT GETS CONVERTED
  accounts (local + optionally remote), posts (Create/Note/Question), polls,
  media attachments (copied when --storage-dir given), mentions, hashtags, custom
  emoji, boosts (Announce), follows + follow requests, blocks, likes, bookmarks,
  pinned posts, notification markers, and GoToSocial user rows.

  Akkoma signing keys (signing_keys.private_key) are preserved: the RSA key material
  is converted to GoToSocial's JSON representation, so this instance keeps its
  existing federated identity. Password hashes are NOT reusable; each user gets a
  random password and (by default) a reset token. Reset-token usability depends on
  the GoToSocial version; see README.md and output/password-reset-tokens.tsv.

NOTE
  Run it against a *fresh* GoToSocial instance that has been started at least once
  (`gotosocial admin account create` or `gotosocial server start`), then stop
  GoToSocial before importing. After the import, profiles and media warm up as they
  are first requested.

TXT;
}

/** @return array{config:Config, args:array<string,string>} */
function parseArgs(array $argv): Config
{
    $config = new Config();
    $args = [];
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg === '--help' || $arg === '-h') {
            usage();
            exit(0);
        }
        if ($arg === '--version' || $arg === '-V') {
            echo 'akkoma2gotosocial v' . VERSION . PHP_EOL;
            exit(0);
        }
        if (!str_starts_with($arg, '--')) {
            throw new \InvalidArgumentException("Unexpected argument '$arg' (see --help)");
        }
        $arg = substr($arg, 2);
        $value = '1';
        if (str_contains($arg, '=')) {
            [$arg, $value] = explode('=', $arg, 2);
        }
        $args[$arg] = $value;
    }
    if (isset($args['config'])) {
        $config->loadFile($args['config']);
    }
    // alias: --akkoma / --gts / --akkoma-db / --gts-db
    foreach ($args as $key => $value) {
        switch ($key) {
            case 'config':
                continue 2;
            case 'akkoma':
            case 'akkoma-db':
            case 'source':
                $config->apply('akkoma-dsn', $value);
                continue 2;
            case 'gts':
            case 'gts-db':
            case 'gotosocial':
            case 'target':
                $config->apply('gts-dsn', $value);
                continue 2;
            case 'h':
                continue 2;
        }
        $config->apply($key, $value);
    }
    if ($config->verbose) {
        $config->logLevel = Logger::DEBUG;
    }

    return $config;
}

function humanDuration(float $seconds): string
{
    if ($seconds < 60) {
        return sprintf('%.1fs', $seconds);
    }
    $min = floor($seconds / 60);

    return sprintf('%dm %02ds', $min, (int)($seconds - $min * 60));
}

function main(array $argv): int
{
    try {
        $config = parseArgs($argv);
        $config->validate();
    } catch (\Throwable $e) {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
        usage();

        return 2;
    }

    $logger = new Logger($config->logLevel, true);
    Support::setLogger($logger);
    $t0 = microtime(true);

    $logger->info('akkoma2gotosocial v' . VERSION);
    // Never echo DSNs: production connection strings commonly embed passwords.
    $logger->info('source: Akkoma PostgreSQL');
    $logger->info('target: GoToSocial PostgreSQL');
    $logger->info("domain: {$config->domain} ({$config->scheme})");

    try {
        $akkomaDb = new Database($config->akkomaDsn, 'akkoma');
        $akkoma = new AkkomaSource($akkomaDb, $config, $logger);
        $akkoma->assertAkkoma();
        $sourceStats = $akkoma->stats();
        $logger->info(sprintf(
            'source: %d local accounts, %d remote accounts, %d activities (%d creates, %d boosts, %d likes)',
            $sourceStats['users_local'],
            $sourceStats['users_remote'],
            $sourceStats['activities'],
            $sourceStats['creates'],
            $sourceStats['announces'],
            $sourceStats['likes']
        ));

        $gtsDb = new Database($config->gtsDsn, 'gotosocial');
        $gts = new GtsSink($gtsDb, $config, $logger);
        $gts->ensureSchema();
        $existing = $gts->existingData();
        $hasExistingUsers = $existing['users'] > 0 || $existing['accounts'] > 1;
        if ($hasExistingUsers && !$config->allowWipe) {
            $detail = sprintf('%d accounts, %d users, %d statuses', $existing['accounts'], $existing['users'], $existing['statuses']);
            if ($config->dryRun) {
                // A dry run always rolls back, so previewing against a populated
                // database is harmless (and useful for checking a previous import).
                $logger->warn("Target database is not empty ($detail); continuing because --dry-run rolls everything back.", 'gts');
            } else {
                throw new \RuntimeException(
                    'The target GoToSocial database already contains data '
                    . "($detail). "
                    . 'Import into a fresh instance, or pass --allow-wipe=1 to delete existing user data first.'
                );
            }
        }
    } catch (\Throwable $e) {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);

        return 2;
    }

    $converter = new Converter($config, $akkoma, $gts, $logger);
    $statusConverter = new StatusConverter($config, $akkoma, $converter, $logger);
    $mediaImporter = new MediaImporter($config, $converter, $gts, $logger);

    try {
        $gtsDb->begin();
        if ($hasExistingUsers) {
            $gts->wipeUserData();
        }

        $converter->loadAkkomaUsers();
        $converter->convertAccounts();
        $converter->convertEmoji();
        $statusConverter->convertPosts();
        $statusConverter->convertBoosts();
        $converter->convertRelationships();
        $converter->convertInteractions();
        $converter->finalizeStats();
        $converter->write();
        $config->instanceAccountId = (string)($gtsDb->fetch(
            'SELECT id FROM accounts WHERE username = ? AND domain IS NULL',
            [$config->domain]
        )['id'] ?? '00000000000000000000000000');

        $report = buildReport($config, $converter, $akkoma, $sourceStats, $gts);

        if ($config->dryRun) {
            $gtsDb->rollBack();
            $logger->warn('DRY RUN: all changes rolled back');
        } else {
            $gtsDb->commit();
        }

        // Media copies happen after commit: they touch the filesystem, not the DB.
        // A dry-run must not create files or patch media rows outside its rolled-back transaction.
        if (!$config->dryRun) {
            $mediaImporter->run();
        } else {
            $logger->info('DRY RUN: media files were not copied');
        }
        if (!$config->dryRun) {
            // stats() reads through to the DB; do it after media for the report
            $report['target'] = $gts->stats();
        }

        writeOutputs($config, $report, $converter, $logger);
        $logger->info(sprintf(
            'Done in %s — %d warnings, %d errors. Report: %s',
            humanDuration(microtime(true) - $t0),
            $logger->warnings,
            $logger->errors,
            rtrim($config->outputDir, '/') . '/report.txt'
        ));

        return $logger->errors > 0 ? 1 : 0;
    } catch (\Throwable $e) {
        $gtsDb->rollBack();
        fwrite(STDERR, 'FATAL: ' . $e->getMessage() . PHP_EOL);
        fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . PHP_EOL);
        if ($config->verbose) {
            fwrite(STDERR, $e->getTraceAsString() . PHP_EOL);
        }

        return 1;
    }
}

function buildReport(Config $config, Converter $converter, AkkomaSource $akkoma, array $sourceStats, GtsSink $gts): array
{
    $state = $converter->state();
    $s = $state->counters;

    return [
        'generated_at' => gmdate('c'),
        'domain' => $config->domain,
        'source' => $sourceStats,
        'source_stats' => $akkoma->stats(),
        'converted' => [
            'accounts' => count($state->accounts),
            'local_users' => count($state->users),
            'statuses' => count($state->statuses),
            'polls' => count($state->polls),
            'media_attachments' => array_sum(array_map('count', $state->mediaByStatus)) + array_sum(array_map('count', $state->mediaByAccount)),
            'mentions' => array_sum(array_map('count', $state->mentionsByStatus)),
            'tags' => count($state->tags),
            'emojis' => count($state->emojis),
            'follows' => count($state->follows),
            'follow_requests' => count($state->followRequests),
            'blocks' => count($state->blocks),
            'likes' => count($state->faves),
            'bookmarks' => count($state->bookmarks),
            'pins' => count($state->pins),
            'notification_markers' => count($state->markerNotifications),
        ],
        'skipped' => $state->skipped,
        'warnings' => $state->warnings,
        'media_files_queued' => count($converter->mediaCopies()),
        'target' => $gts->stats(),
    ];
}

function writeOutputs(Config $config, array $report, Converter $converter, Logger $logger): void
{
    $dir = rtrim($config->outputDir, '/');
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        $logger->warn("Could not create output dir '$dir'", 'report');

        return;
    }

    // Password reset tokens are credentials; never emit apparently valid tokens
    // from a dry-run because their database rows will be rolled back.
    $lines = [];
    $state = $converter->state();
    if (!$config->dryRun) {
        $domain = $config->domain;
        foreach ($state->users as $userId => $user) {
            $account = $state->accounts[$user['account_id']] ?? null;
            $username = $account['username'] ?? '?';
            $email = $user['email'] ?? ($user['unconfirmed_email'] ?? '');
            $token = $state->resetTokens[$userId] ?? '';
            $accounts = $account ? '@' . $username . '@' . $domain : $username;
            $lines[] = implode("\t", [$accounts, (string)$email, $token]);
        }
    }
    $passwordsFile = $dir . '/password-reset-tokens.tsv';
    $passwordOutput = "# akkoma2gotosocial — generated GoToSocial password reset tokens\n";
    if ($config->dryRun) {
        $passwordOutput .= "# DRY RUN: database changes were rolled back; no valid reset tokens are included.\n";
    } else {
        $passwordOutput .= "# Format: account<TAB>email<TAB>reset_password_token\n"
            . "# Reset-flow availability depends on GoToSocial version; see README.md before using these tokens.\n"
            . implode("\n", $lines) . "\n";
    }
    file_put_contents($passwordsFile, $passwordOutput);
    @chmod($passwordsFile, 0600);

    $r = $report;
    $summary = [];
    $summary[] = 'akkoma2gotosocial migration report';
    $summary[] = '=====================================';
    $summary[] = 'Generated: ' . $r['generated_at'];
    $summary[] = 'Domain:    ' . $r['domain'];
    $summary[] = '';
    $summary[] = 'SOURCE (Akkoma)';
    foreach ($r['source'] as $k => $v) {
        $summary[] = sprintf('  %-22s %s', $k, is_scalar($v) ? (string)$v : json_encode($v));
    }
    $summary[] = '';
    $summary[] = 'CONVERTED';
    foreach ($r['converted'] as $k => $v) {
        $summary[] = sprintf('  %-22s %d', $k, $v);
    }
    $summary[] = '';
    $summary[] = $config->dryRun
        ? 'PROJECTED TARGET (dry-run; database changes rolled back)'
        : 'TARGET (GoToSocial, after import)';
    foreach ($r['target'] as $k => $v) {
        $summary[] = sprintf('  %-22s %s', $k, (string)$v);
    }
    if ($r['skipped'] !== []) {
        $summary[] = '';
        $summary[] = 'SKIPPED';
        foreach ($r['skipped'] as $reason => $n) {
            $summary[] = sprintf('  %-50s %d', $reason, $n);
        }
    }
    if ($r['warnings'] !== []) {
        $summary[] = '';
        $summary[] = 'WARNINGS';
        foreach (array_slice($r['warnings'], 0, 200) as $w) {
            $summary[] = '  - ' . $w;
        }
        if (count($r['warnings']) > 200) {
            $summary[] = sprintf('  … and %d more', count($r['warnings']) - 200);
        }
    }
    $summary[] = '';
    $summary[] = 'NEXT STEPS';
    if ($config->dryRun) {
        $summary[] = '  1. Dry run only: database changes were rolled back and media files were not copied.';
        $summary[] = $config->writePasswordResetTokens
            ? '  2. No usable reset tokens were emitted; a real import will create them.'
            : '  2. Reset-token generation/export is disabled by configuration.';
        $summary[] = '  3. Back up both databases, review this projected report, then re-run without --dry-run.';
        $summary[] = '     Use --allow-wipe=1 only when you intend to replace target user data.';
        $summary[] = '  4. Keep the old Akkoma instance running until followers\' servers re-fetch profiles.';
    } else {
        $summary[] = '  1. Start GoToSocial. Accounts are approved, but users need a new password.';
        if ($config->writePasswordResetTokens) {
            $summary[] = '  2. Reset tokens: ' . $passwordsFile;
            $summary[] = '     Their usability depends on GoToSocial version; see README.md for the v0.22.3 caveat.';
        } else {
            $summary[] = '  2. Reset-token generation/export is disabled; arrange password setup with an admin.';
        }
        $summary[] = '  3. Keep the old Akkoma instance running until followers\' servers re-fetch profiles.';
        $summary[] = '     Private signing keys were preserved, so the federated identity is intact.';
    }
    $summary[] = '';

    file_put_contents($dir . '/report.txt', implode("\n", $summary));
    @chmod($dir . '/report.txt', 0640);
    if ($logger->errors === 0) {
        echo implode("\n", $summary) . "\n";
    }
}

exit(main($argv));
