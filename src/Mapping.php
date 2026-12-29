<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Stateless mapping helpers: Akkoma (Pleroma) values -> GoToSocial values.
 *
 * Everything GoToSocial stores numerically is documented here so the reader can
 * check the mapping against the GoToSocial source (internal/gtsmodel/*).
 */
final class Mapping
{
    /* ------------------------------------------------------------------ */
    /* GoToSocial enum values (internal/gtsmodel)                          */
    /* ------------------------------------------------------------------ */

    /** gtsmodel.Visibility */
    public const VIS_NONE = 1;
    public const VIS_PUBLIC = 2;          // "public"      — to: public, cc: followers
    public const VIS_UNLOCKED = 3;        // "unlocked"    — Mastodon "unlisted": to: followers, cc: public
    public const VIS_FOLLOWERS = 4;       // "followers_only"
    public const VIS_MUTUALS = 5;         // "mutuals_only"
    public const VIS_DIRECT = 6;          // "direct"

    /** gtsmodel.StatusFlags (bitfield, smallint) */
    public const FLAG_DELETED = 1 << 1;    // 2
    public const FLAG_SENSITIVE = 1 << 2;  // 4
    public const FLAG_LOCAL = 1 << 3;      // 8
    public const FLAG_FEDERATED = 1 << 4;  // 16
    public const FLAG_PENDING = 1 << 5;    // 32

    /** gtsmodel.FollowFlags (bitfield, smallint) */
    public const FOLLOW_SHOW_REBLOGS = 1 << 1; // 2
    public const FOLLOW_NOTIFY = 1 << 2;       // 4

    /** gtsmodel.StatusContentType */
    public const CONTENT_PLAIN = 1;
    public const CONTENT_MARKDOWN = 2;

    /** gtsmodel.FileType */
    public const FILE_UNKNOWN = 0;
    public const FILE_IMAGE = 1;
    public const FILE_AUDIO = 2;
    public const FILE_VIDEO = 3;
    public const FILE_GIFV = 4;

    /** gtsmodel.AccountActorType */
    public const ACTOR_APPLICATION = 1;
    public const ACTOR_GROUP = 2;
    public const ACTOR_ORGANIZATION = 3;
    public const ACTOR_PERSON = 4;
    public const ACTOR_SERVICE = 5;

    /** gtsmodel.NotificationType */
    public const NOTIF_MENTION = 1;
    public const NOTIF_STATUS = 2;
    public const NOTIF_REBLOG = 3;
    public const NOTIF_FOLLOW = 4;
    public const NOTIF_FOLLOW_REQUEST = 5;
    public const NOTIF_FAVE = 6;

    /** Akkoma's "as_public" magic collection. */
    public const AS_PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    /** Akkoma UserRelationship.type values (lib/pleroma/ecto_enums.ex) */
    public const AKKOMA_REL_BLOCK = 1;
    public const AKKOMA_REL_MUTE = 2;
    public const AKKOMA_REL_REBLOG_MUTE = 3;
    public const AKKOMA_REL_NOTIFICATION_MUTE = 4;

    /** Akkoma FollowingRelationship.state values */
    public const AKKOMA_FOLLOW_PENDING = 1;
    public const AKKOMA_FOLLOW_ACCEPT = 2;
    public const AKKOMA_FOLLOW_REJECT = 3;

    /* ------------------------------------------------------------------ */
    /* Visibility                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Work out GoToSocial visibility for an ActivityPub object the same way Pleroma
     * does in Pleroma.Web.ActivityPub.Visibility:
     *
     *   - "direct"  : no followers collection in to/cc and no public in to/cc
     *   - "private" : followers collection in to/cc, public not
     *   - "unlisted": public in cc
     *   - "public"  : public in to
     *
     * Fallback when the object carries no addressing at all: the activity recipients
     * are used, and when those are missing too we assume public (Akkoma's default
     * post scope is "public").
     */
    public static function visibility(array $object, array $activity = [], string $default = 'public'): int
    {
        $to = self::recipientList($object['to'] ?? []);
        $cc = self::recipientList($object['cc'] ?? []);
        if ($to === [] && $cc === []) {
            // Fall back to the wrapping activity's addressing (old Pleroma data).
            $to = self::recipientList($activity['to'] ?? ($activity['_recipients'] ?? []));
            $cc = self::recipientList($activity['cc'] ?? []);
        }
        if ($to === [] && $cc === []) {
            return match ($default) {
                'public', 'pub' => self::VIS_PUBLIC,
                'unlisted' => self::VIS_UNLOCKED,
                'private', 'followers_only' => self::VIS_FOLLOWERS,
                'direct' => self::VIS_DIRECT,
                default => self::VIS_PUBLIC,
            };
        }

        $toPublic = in_array(self::AS_PUBLIC, $to, true);
        $ccPublic = in_array(self::AS_PUBLIC, $cc, true);

        if ($ty = $object['type'] ?? null) {
            // Group-authored objects don't get special handling here (Akkoma folds groups into users).
        }

        if ($toPublic) {
            return self::VIS_PUBLIC;
        }
        if ($ccPublic) {
            return self::VIS_UNLOCKED;
        }

        $followersUris = (array)($object['_followers_uris'] ?? []);
        $toFollowers = $ccFollowers = false;
        foreach ([$to, $cc] as $idx => $list) {
            foreach ($list as $recipient) {
                if (self::looksLikeFollowersCollection((string)$recipient, $followersUris)) {
                    if ($idx === 0) {
                        $toFollowers = true;
                    } else {
                        $ccFollowers = true;
                    }
                }
            }
        }

        if ($toFollowers || $ccFollowers) {
            return self::VIS_FOLLOWERS;
        }

        return self::VIS_DIRECT;
    }

    private static function looksLikeFollowersCollection(string $uri, array $followersUris): bool
    {
        // Pleroma followers collections are <ap_id>/followers; that is enough for the
        // overwhelming majority of data, and the extra hint list covers custom ones.
        if (str_ends_with($uri, '/followers')) {
            return true;
        }

        return in_array($uri, $followersUris, true);
    }

    /**
     * Akkoma user default scope -> GoToSocial visibility.
     * Akkoma: "public" | "unlisted" | "private" | "direct"
     */
    public static function userDefaultScopeToVisibility(?string $scope, int $fallback = self::VIS_UNLOCKED): int
    {
        return match ($scope) {
            'public' => self::VIS_PUBLIC,
            'unlisted' => self::VIS_UNLOCKED,
            'private' => self::VIS_FOLLOWERS,
            'direct' => self::VIS_DIRECT,
            default => $fallback,
        };
    }

    public static function visibilityName(int $v): string
    {
        return match ($v) {
            self::VIS_PUBLIC => 'public',
            self::VIS_UNLOCKED => 'unlocked',
            self::VIS_FOLLOWERS => 'followers_only',
            self::VIS_MUTUALS => 'mutuals_only',
            self::VIS_DIRECT => 'direct',
            default => 'none',
        };
    }

    /* ------------------------------------------------------------------ */
    /* Addressing helpers                                                  */
    /* ------------------------------------------------------------------ */

    /** @return list<string> */
    public static function recipientList(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (is_string($value)) {
            return $value === '' ? [] : [$value];
        }
        if (!is_array($value)) {
            return [];
        }
        $out = [];
        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $out[] = $item;
            }
        }

        return $out;
    }

    /* ------------------------------------------------------------------ */
    /* Tags / mentions / emoji                                             */
    /* ------------------------------------------------------------------ */

    /** @return list<array> normalised Mention/ Hashtag/ Emoji tag entries from object["tag"] */
    public static function tags(array $object): array
    {
        $tags = $object['tag'] ?? [];
        if (!is_array($tags)) {
            return [];
        }
        $out = [];
        foreach ($tags as $tag) {
            if (is_array($tag)) {
                $out[] = $tag;
            }
        }

        return $out;
    }

    /**
     * Extract mentions. Each entry: ['href' => ??string, 'account' => ??ap_id, 'name' => ??string]
     * Akkoma stores mentions as {"type":"Mention","href":ap_id,"name":"@user@host"}.
     */
    public static function mentions(array $object): array
    {
        $out = [];
        foreach (self::tags($object) as $tag) {
            if (($tag['type'] ?? null) !== 'Mention') {
                continue;
            }
            $href = (string)($tag['href'] ?? '');
            if ($href === '') {
                continue;
            }
            $name = isset($tag['name']) ? (string)$tag['name'] : '';
            $out[] = ['href' => $href, 'name' => ltrim($name, '@'), 'account' => $tag['account'] ?? null];
        }

        return $out;
    }

    /** @return list<array{name:string,href:?string}> hashtags on the object */
    public static function hashtags(array $object): array
    {
        $out = [];
        foreach (self::tags($object) as $tag) {
            if (($tag['type'] ?? null) !== 'Hashtag') {
                continue;
            }
            $name = (string)($tag['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $href = isset($tag['href']) ? (string)$tag['href'] : null;
            $out[mb_strtolower(ltrim($name, '#'))] = ['name' => ltrim($name, '#'), 'href' => $href];
        }
        if ($out === []) {
            // Older data has no explicit Hashtag tags; parse content instead.
            foreach (self::parseHashtagsFromHtml((string)($object['content'] ?? '')) as $name) {
                $out[mb_strtolower($name)] = ['name' => $name, 'href' => null];
            }
        }

        return array_values($out);
    }

    /** @return list<string> hashtag names found in HTML content */
    public static function parseHashtagsFromHtml(string $html): array
    {
        $names = [];
        // <a href=".../tags/foo">#foo</a> style links (Pleroma/Akkoma/Mastodon)
        if (preg_match_all('~<a [^>]*class="[^"]*hashtag[^"]*"[^>]*>(?:<span>)?#([^<\s]+)~i', $html, $m)) {
            foreach ($m[1] as $n) {
                $names[] = $n;
            }
        }
        if (preg_match_all('~<a [^>]*href="[^"]*/tags/([^"/]+)"[^>]*>#([^<\s]+)<~i', $html, $m)) {
            foreach ($m[2] as $n) {
                $names[] = $n;
            }
        }
        if ($names === []) {
            if (preg_match_all('/(?<![\w&])#([\p{L}\p{N}_]+)/u', strip_tags($html), $m)) {
                foreach ($m[1] as $n) {
                    $names[] = $n;
                }
            }
        }

        return array_values(array_unique($names));
    }

    /** Emoji shortcodes used by the object, e.g. from {"type":"Emoji","name":":blob:"} tags. */
    public static function emojiShortcodes(array $object): array
    {
        $codes = [];
        foreach (self::tags($object) as $tag) {
            if (($tag['type'] ?? null) !== 'Emoji') {
                continue;
            }
            $name = (string)($tag['name'] ?? '');
            if ($name !== '') {
                $codes[] = trim($name, ':');
            }
        }
        // Custom emoji in the content that were never tagged explicitly.
        $content = (string)($object['content'] ?? '');
        if (preg_match_all('/(?<![\w:\/]):([a-zA-Z0-9_\-]+):(?![\w:])/', $content, $m)) {
            foreach ($m[1] as $code) {
                $codes[] = $code;
            }
        }

        return array_values(array_unique(array_map('strval', $codes)));
    }

    /** Extract @user@host handles appearing in raw HTML content. */
    public static function mentionNamestringsInContent(string $html): array
    {
        $out = [];
        if (preg_match_all('~<span class="h-card">.*?<a[^>]*class="[^"]*u-url[^"]*"[^>]*>([^<]+)</a>~si', $html, $m)) {
            foreach ($m[1] as $s) {
                $out[] = trim($s);
            }
        }
        if (preg_match_all('~@[A-Za-z0-9_.\-]+(@[A-Za-z0-9_.\-]+\.[A-Za-z]{2,})?~', $html, $m)) {
            foreach ($m[0] as $s) {
                $out[] = $s;
            }
        }

        return array_values(array_unique($out));
    }

    /* ------------------------------------------------------------------ */
    /* Attachments                                                         */
    /* ------------------------------------------------------------------ */

    /**
     * Normalise AP attachment entries (Akkoma/Mastodon shapes) to:
     * ['url'=>string,'mediaType'=>?string,'name'=>?string,'blurhash'=>?string,'width'=>?int,'height'=>?int]
     *
     * Handles:
     *   "url": [{"type":"Link","href":...,"mediaType":...,"width":...}]
     *   "url": {"href":...}
     *   "url": "https://..." (with mediaType/mimeType on the attachment itself)
     *   "attachment" being a single object instead of a list
     */
    public static function attachments(array $object): array
    {
        $raw = $object['attachment'] ?? $object['attachments'] ?? [];
        if (is_array($raw) && isset($raw['type'])) {
            $raw = [$raw];
        }
        if (!is_array($raw)) {
            return [];
        }
        $attachUrl = $object['attachment_url'] ?? ($object['attachmentUrl'] ?? null);

        $out = [];
        foreach ($raw as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = strtolower((string)($item['type'] ?? ''));
            if ($type === '' || $type === 'attachment') {
                // Akkoma sometimes stores simple {"url": "...", "description": "..."}
                $type = 'document';
            }
            if (!in_array($type, ['image', 'video', 'audio', 'document', 'link', 'unknown'], true)) {
                // e.g. "PropertyValue" or other non-media entries: skip
                continue;
            }
            $url = $item['url'] ?? $item['href'] ?? null;
            $mediaType = null;
            $width = null;
            $height = null;
            if (is_array($url)) {
                if (array_is_list($url)) {
                    $first = $url[0] ?? null;
                    if (is_array($first)) {
                        $mediaType = $first['mediaType'] ?? null;
                        $width = isset($first['width']) ? (int)$first['width'] : null;
                        $height = isset($first['height']) ? (int)$first['height'] : null;
                        $url = $first['href'] ?? null;
                    } elseif (is_string($first)) {
                        $url = $first;
                    } else {
                        $url = null;
                    }
                } elseif (is_string($url['href'] ?? null)) {
                    $mediaType = $url['mediaType'] ?? null;
                    $width = isset($url['width']) ? (int)$url['width'] : null;
                    $height = isset($url['height']) ? (int)$url['height'] : null;
                    $url = $url['href'];
                } else {
                    $url = null;
                }
            }
            if (!is_string($url) || $url === '') {
                continue;
            }
            $mediaType ??= $item['mediaType'] ?? $item['mimeType'] ?? self::guessMimeType($url);
            $name = $item['name'] ?? $item['summary'] ?? null;
            $out[] = [
                'type' => $type,
                'url' => $url,
                'mediaType' => is_string($mediaType) ? $mediaType : null,
                'name' => is_string($name) && $name !== '' ? $name : null,
                'blurhash' => isset($item['blurhash']) && is_string($item['blurhash']) ? $item['blurhash'] : null,
                'width' => $width,
                'height' => $height,
            ];
        }

        return $out;
    }

    public static function guessMimeType(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'avif' => 'image/avif',
            'mp4', 'm4v' => 'video/mp4',
            'webm' => 'video/webm',
            'mov' => 'video/quicktime',
            'mp3' => 'audio/mpeg',
            'ogg', 'oga' => 'audio/ogg',
            'wav' => 'audio/wav',
            'flac' => 'audio/flac',
            'm4a' => 'audio/mp4',
            default => null,
        };
    }

    /** Map a MIME type to gtsmodel.FileType. */
    public static function fileType(?string $mimeType, ?string $apType = null): int
    {
        $mimeType = strtolower((string)$mimeType);
        if (str_starts_with($mimeType, 'image/gif')) {
            return self::FILE_IMAGE; // GoToSocial treats gifs as images (or gifv if converted)
        }
        if (str_starts_with($mimeType, 'image/')) {
            return self::FILE_IMAGE;
        }
        if (str_starts_with($mimeType, 'audio/')) {
            return self::FILE_AUDIO;
        }
        if (str_starts_with($mimeType, 'video/')) {
            return self::FILE_VIDEO;
        }

        return match ($apType) {
            'image' => self::FILE_IMAGE,
            'audio' => self::FILE_AUDIO,
            'video' => self::FILE_VIDEO,
            default => self::FILE_UNKNOWN,
        };
    }

    /* ------------------------------------------------------------------ */
    /* Actor types                                                         */
    /* ------------------------------------------------------------------ */

    public static function actorType(?string $akkomaActorType): int
    {
        return match ($akkomaActorType) {
            'Application' => self::ACTOR_APPLICATION,
            'Group' => self::ACTOR_GROUP,
            'Organization' => self::ACTOR_ORGANIZATION,
            'Service' => self::ACTOR_SERVICE,
            'Person', null, '' => self::ACTOR_PERSON,
            default => self::ACTOR_PERSON,
        };
    }

    /* ------------------------------------------------------------------ */
    /* Emoji                                                               */
    /* ------------------------------------------------------------------ */

    /**
     * Akkoma emoji shortcode -> GoToSocial shortcode.
     * GoToSocial allows: a-zA-Z0-9_ and requires unique (shortcode, domain).
     * Akkoma allows "-" too, so we normalise those to "_".
     */
    public static function emojiShortcode(string $code): string
    {
        $code = preg_replace('/[^a-zA-Z0-9_\-]/', '', $code) ?? '';
        $code = str_replace('-', '_', $code);

        return $code === '' ? 'emoji' : $code;
    }

    /* ------------------------------------------------------------------ */
    /* Misc                                                                */
    /* ------------------------------------------------------------------ */

    /** Does this HTML fragment contain meaningful text (beyond whitespace / tags / mentions)? */
    public static function htmlHasText(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\s\x{00A0}]+/u', '', $text) ?? '';

        return $text !== '';
    }

    /** Return HTML as plain text (GoToSocial stores `text` alongside `content`). */
    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<br\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace('#</p>#i', "\n\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }

    /** Extract the first <a href> that isn't a mention/hashtag: GoToSocial link previews. */
    public static function firstExternalLink(string $html): ?string
    {
        if (!preg_match_all('~<a [^>]*href="([^"]+)"~i', $html, $m)) {
            return null;
        }
        foreach ($m[1] as $href) {
            $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (str_contains($href, '/tags/') || str_contains($href, '/users/') || str_contains($href, '/@')) {
                continue;
            }
            if (preg_match('#^https?://#i', $href)) {
                return $href;
            }
        }

        return null;
    }

    /** Derive a scalar-safe username from Akkoma nickname. */
    public static function username(string $nickname): string
    {
        $nickname = trim($nickname);
        // GoToSocial usernames: [a-zA-Z0-9_], we leave everything else unchanged and let
        // the CLI validate, since usernames must remain stable for federation anyway.
        return $nickname;
    }

    /** "user@host" style acct for a local user, used by mentions in text. */
    public static function acct(string $username, ?string $domain): string
    {
        return $domain === null || $domain === '' ? $username : $username . '@' . $domain;
    }
}
