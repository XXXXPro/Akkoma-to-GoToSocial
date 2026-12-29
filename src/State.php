<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Everything we accumulate while walking the Akkoma database before writing to
 * GoToSocial. Accounts & statuses have to be inserted first (statuses reference
 * accounts and other statuses), so we keep the mapped rows here and then flush
 * them in dependency order.
 */
final class State
{
    /** @var array<string,array> gts account id => account row */
    public array $accounts = [];

    /** @var array<string,array> gts account id => account_settings row */
    public array $accountSettings = [];

    /** @var array<string,array> gts account id => account_stats row */
    public array $accountStats = [];

    /** @var array<string,array> gts status id => status row */
    public array $statuses = [];

    /** @var array<string,array> gts status id => poll row */
    public array $polls = [];

    /** @var array<string,list<array>> gts status id => media_attachments rows */
    public array $mediaByStatus = [];

    /** @var array<string,list<array>> gts account id => avatar/header media_attachments rows */
    public array $mediaByAccount = [];

    /** @var array<string,list<array>> gts status id => mentions rows */
    public array $mentionsByStatus = [];

    /** @var array<string,array{name:string,created:?string}> hashtag name => tag info */
    public array $tags = [];

    /** @var array<string,list<string>> gts status id => tag names */
    public array $statusTags = [];

    /** @var array<string,string> tag name => tag ULID, assigned when tags are written */
    public array $tagIds = [];

    /** @var array<string,array> emoji shortcode => emoji row */
    public array $emojis = [];

    /** @var list<array> follows rows */
    public array $follows = [];

    /** @var list<array> follow_requests rows */
    public array $followRequests = [];

    /** @var list<array> blocks rows */
    public array $blocks = [];

    /** @var list<array> status_faves rows */
    public array $faves = [];

    /** @var list<array> status_bookmarks rows */
    public array $bookmarks = [];

    /** @var list<array> status_pins rows */
    public array $pins = [];

    /** @var array<string,array> account id => marker row */
    public array $markers = [];

    /** @var list<array> hashed passwords / user rows: gts user id => user row */
    public array $users = [];

    /** @var array<string,string> gts user id => reset token (plain) */
    public array $resetTokens = [];

    /** @var array<string,int> akkoma user id => gts account id */
    public array $accountIdByAkkomaId = [];

    /** @var array<string,string> akkoma ap_id => gts account id */
    public array $accountIdByApId = [];

    /** @var array<string,string> akkoma ap_id => gts status id */
    public array $statusIdByApId = [];

    /** @var array<string,string> akkoma object ap_id => akkoma actor ap_id (for boost lookups) */
    public array $actorByObjectApId = [];

    /** @var array<string,object> bookkeeping for skip reasons used in the final report */
    public array $skipped = [];

    /** @var array<string,int> */
    public array $counters = [];

    /**
     * Track mapping of the *original* akkoma ids to the data we generate, so the
     * converter stays idempotent and the report is complete.
     */
    public array $warnings = [];

    public function bump(string $key): void
    {
        $this->counters[$key] = ($this->counters[$key] ?? 0) + 1;
    }

    public function skip(string $reason): void
    {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;
    }

    public function statusCountForAccount(string $gtsAccountId): int
    {
        $count = 0;
        foreach ($this->statuses as $row) {
            if (($row['account_id'] ?? null) === $gtsAccountId) {
                $count++;
            }
        }

        return $count;
    }

    /** @var array<string,array> gts account id => akkoma notification marker row */
    public array $markerNotifications = [];

    public function accountIdByAkomaId_or_null(string $akkomaUserId): ?string
    {
        return $this->accountIdByAkkomaId[$akkomaUserId] ?? null;
    }
}
