<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Copies media files into the GoToSocial storage directory and patches the
 * media_attachments rows afterwards.
 *
 * Why this is not "just" a file copy:
 *  - GoToSocial's fileserver serves an attachment purely from the *database row*
 *    (File.Path / Thumbnail.Path). If those are empty the server falls back to
 *    redirecting to RemoteURL, so any media we do NOT copy still works on the
 *    instance the data came from as long as that instance is still up.
 *  - GoToSocial also needs width/height/aspect for rendering. We probe the files
 *    with getimagesize (images) / ffprobe (video/audio) when those tools exist.
 *
 * Two source kinds:
 *  - Akkoma uploads directory (fast path, `--uploads-dir`): files are mapped by
 *    their URL path (uploads/<hash-prefix>/<file>).
 *  - Remote URLs pointing at the *old* domain, when we have no uploads dir: we
 *    download them over HTTP while the old instance is still running.
 */
final class MediaImporter
{
    public function __construct(
        private Config $config,
        private Converter $converter,
        private GtsSink $gts,
        private Logger $log,
    ) {
    }

    public function run(): void
    {
        $copies = $this->converter->mediaCopies();
        if ($copies === []) {
            return;
        }
        $storageDir = $this->config->gtsStorageDir;
        if ($storageDir === null || $storageDir === '') {
            $this->log->warn(
                sprintf(
                    '%d media files were NOT copied because --storage-dir is not set. Run this tool again with '
                    . '--storage-dir=<gotosocial storage-local-base-path> to copy them, or set up an HTTP proxy so GoToSocial can '
                    . 're-fetch the originals from RemoteURL/RemoteURL of avatars.',
                    count($copies)
                ),
                'media'
            );
            $this->log->warn('Media sent to the GoToSocial fileserver will be served by redirecting to the source URLs.', 'media');

            return;
        }
        if (!is_dir($storageDir) && !mkdir($storageDir, 0755, true) && !is_dir($storageDir)) {
            throw new \RuntimeException("Cannot create storage directory '$storageDir'");
        }

        $this->log->info(sprintf('Copying %d media files into %s…', count($copies), $storageDir), 'media');
        $done = 0;
        $failed = 0;
        $bytes = 0;

        $db = $this->gts->db();
        foreach ($copies as $mediaId => $copy) {
            try {
                $kind = $copy['kind'];
                // Emoji rows live in `emojis`, attachments in `media_attachments`.
                $table = $kind === 'emoji' ? 'emojis' : 'media_attachments';
                $row = $db->fetch('SELECT * FROM ' . $table . ' WHERE id = ?', [$mediaId]);
                if ($row === null) {
                    continue;
                }
                $accountId = (string)($row['account_id'] ?? '');
                $source = $this->resolveSource($copy['url']);
                if ($source === null) {
                    $this->log->debug("No local file for {$copy['url']}, leaving it remote");
                    continue;
                }

                $contentType = Mapping::guessMimeType($copy['url'])
                    ?? (string)(($row['file_content_type'] ?? '') ?: ($row['image_content_type'] ?? '') ?: 'application/octet-stream');
                $ext = self::extensionFor($contentType, $copy['url']);

                $staticRelative = null;
                if ($kind === 'emoji') {
                    $relative = $this->config->storagePathForEmoji($mediaId, $ext);
                    $staticRelative = $this->config->storagePathForEmojiStatic($mediaId);
                } else {
                    $relative = $this->config->storagePathForAttachment($accountId, $kind, 'original', $mediaId, $ext);
                }
                $abs = rtrim($storageDir, '/') . '/' . $relative;
                $parent = dirname($abs);
                if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
                    throw new \RuntimeException("Cannot create media directory $parent");
                }
                if (!copy($source, $abs)) {
                    throw new \RuntimeException('copy failed');
                }
                $size = (int)filesize($abs);

                if ($staticRelative !== null) {
                    // The "static" variant is what GoToSocial actually serves; we don't
                    // run the resizer, so the original doubles as its own static copy.
                    $staticAbs = rtrim($storageDir, '/') . '/' . $staticRelative;
                    $staticDir = dirname($staticAbs);
                    if (!is_dir($staticDir) && !mkdir($staticDir, 0755, true) && !is_dir($staticDir)) {
                        throw new \RuntimeException("Cannot create media directory $staticDir");
                    }
                    if (!copy($abs, $staticAbs)) {
                        throw new \RuntimeException('copy failed (static variant)');
                    }
                }
                $bytes += $size;

                $meta = self::probe($abs, $contentType);
                $patch = $this->patchFor($kind, $relative, $contentType, $size, $meta, $mediaId, $ext, $staticRelative);
                $this->updateMedia($mediaId, $patch);
                $done++;
            } catch (\Throwable $e) {
                $failed++;
                $this->log->warn("Could not import media $mediaId ({$copy['url']}): " . $e->getMessage(), 'media');
            }
        }

        $this->log->info(sprintf(
            '  media copied: %d (%s), failed: %d',
            $done,
            self::humanBytes($bytes),
            $failed
        ), 'media');
    }

    /**
     * Build the UPDATE for one copied file.
     *
     * Note on `thumbnail_path`: GoToSocial *requires* a thumbnail for images when
     * the instance runs in "wasm" (default) media-processing mode; we deliberately
     * point the thumbnail at the original file for images, which the fileserver is
     * happy to serve, and leave audio/video thumbnails empty (HasThumbnail() is
     * false then, which GoToSocial treats as "no thumbnail available").
     */
    private function patchFor(
        string $kind,
        string $relative,
        string $contentType,
        int $size,
        array $meta,
        string $mediaId,
        string $ext,
        ?string $staticRelative = null,
    ): array {
        $url = $this->config->hostUrl() . '/fileserver/' . ltrim($relative, '/');
        $patch = [
            'url' => $url,
            'remote_url' => null,
            'file_path' => $relative,
            'file_content_type' => $contentType,
            'file_file_size' => $size,
        ];

        if ($kind === 'emoji') {
            // Emojis serve from ImagePath / ImageStaticPath and get their URLs from
            // ImageURL / ImageStaticURL. We don't generate static variants, so point
            // the static URL at the same file (GoToSocial serves it as-is).
            $staticRelative = $staticRelative ?? $relative;
            $staticUrl = $this->config->hostUrl() . '/fileserver/' . ltrim($staticRelative, '/');

            // GoToSocial finds emoji by the static URL it would generate itself:
            // <host>/fileserver/<instanceAccountID>/emoji/static/<emojiID>.png
            $patch = [
                'image_url' => $url,
                'image_remote_url' => null,
                'image_static_url' => $staticUrl,
                'image_static_remote_url' => null,
                'image_path' => $relative,
                'image_static_path' => $staticRelative,
                'image_content_type' => $contentType,
                'image_static_content_type' => 'image/png',
                'image_file_size' => $size,
                'image_static_file_size' => $size,
                'image_updated_at' => gmdate('Y-m-d H:i:s.uP'),
            ];

            return $patch;
        }

        if ($meta !== []) {
            $patch['original_width'] = $meta['width'] ?? 0;
            $patch['original_height'] = $meta['height'] ?? 0;
            $patch['original_aspect'] = ($meta['height'] ?? 0) > 0 ? round($meta['width'] / $meta['height'], 3) : 0;
            if (isset($meta['duration'])) {
                $patch['original_duration'] = $meta['duration'];
            }
            if (isset($meta['framerate'])) {
                $patch['original_framerate'] = $meta['framerate'];
            }
            if (isset($meta['bitrate'])) {
                $patch['original_bitrate'] = $meta['bitrate'];
            }
        }

        $fileType = (int)($this->gts->db()->value('media_attachments', 'type', 'id', $mediaId) ?? 0);
        $isImage = str_starts_with($contentType, 'image/');

        if ($isImage) {
            // Reuse the original as the "thumbnail" so no processing is required.
            $patch['thumbnail_path'] = $relative;
            $patch['thumbnail_content_type'] = $contentType;
            $patch['thumbnail_file_size'] = $size;
            $patch['thumbnail_url'] = $url;
            $patch['thumbnail_remote_url'] = null;
            if ($meta !== []) {
                $patch['small_width'] = $meta['width'] ?? 0;
                $patch['small_height'] = $meta['height'] ?? 0;
                $patch['small_aspect'] = ($meta['height'] ?? 0) > 0 ? round($meta['width'] / $meta['height'], 3) : 0;
                $patch['small_size'] = $size;
            }
        } else {
            $poster = $this->copyVideoPoster($relative, $ext, $contentType);
            if ($poster !== null) {
                [$posterRel, $posterSize, $posterMeta] = $poster;
                $patch['thumbnail_path'] = $posterRel;
                $patch['thumbnail_content_type'] = 'image/png';
                $patch['thumbnail_file_size'] = $posterSize;
                $patch['thumbnail_url'] = $this->config->hostUrl() . '/fileserver/' . ltrim($posterRel, '/');
                $patch['small_width'] = $posterMeta['width'] ?? 0;
                $patch['small_height'] = $posterMeta['height'] ?? 0;
                $patch['small_aspect'] = ($posterMeta['height'] ?? 0) > 0 ? round($posterMeta['width'] / $posterMeta['height'], 3) : 0;
                $patch['small_size'] = $posterSize;
            }
        }

        unset($fileType);

        return $patch;
    }

    /** ffmpeg poster frame, so videos/audio get a thumbnail (optional, best effort). */
    private function copyVideoPoster(string $relative, string $ext, string $contentType): ?array
    {
        $ffmpeg = self::which('ffmpeg');
        if ($ffmpeg === null) {
            return null;
        }
        $storageDir = rtrim((string)$this->config->gtsStorageDir, '/');
        $source = $storageDir . '/' . $relative;
        $posterRel = preg_replace('/\.[a-z0-9]+$/i', '_thumb.png', $relative) ?? ($relative . '_thumb.png');
        $posterAbs = $storageDir . '/' . $posterRel;
        $cmd = sprintf(
            '%s -hide_banner -loglevel error -y -i %s -frames:v 1 -vf "scale=486:-2" %s 2>/dev/null',
            escapeshellcmd($ffmpeg),
            escapeshellarg($source),
            escapeshellarg($posterAbs)
        );
        exec($cmd, $out, $code);
        if ($code !== 0 || !is_readable($posterAbs) || filesize($posterAbs) === 0) {
            if (is_file($posterAbs)) {
                @unlink($posterAbs);
            }

            return null;
        }
        $meta = self::probe($posterAbs, 'image/png');

        return [$posterRel, (int)filesize($posterAbs), $meta];
    }

    private function updateMedia(string $id, array $patch): void
    {
        if ($id === '' || $patch === []) {
            return;
        }
        // Emoji rows live in `emojis`, everything else in `media_attachments`.
        $table = isset($patch['image_path']) ? 'emojis' : 'media_attachments';
        $sets = [];
        $params = [];
        foreach ($patch as $col => $val) {
            $sets[] = '"' . $col . '" = ?';
            $params[] = $val;
        }
        $params[] = $id;
        $sql = 'UPDATE "' . $table . '" SET ' . implode(', ', $sets) . ' WHERE id = ?';
        $this->gts->db()->exec($sql, $params);
    }

    /** Find a local copy of a media URL: the Akkoma uploads dir, then HTTP download. */
    private function resolveSource(string $url): ?string
    {
        if (is_file($url)) {
            return $url; // emoji files are passed as absolute paths
        }
        $uploads = $this->config->akkomaUploadsDir;
        if ($uploads !== null && $uploads !== '') {
            $path = (string)parse_url($url, PHP_URL_PATH);
            // Akkoma URLs: https://host/media/<file> or https://host/uploads/<prefix>/<file>
            foreach (['/media/', '/uploads/'] as $marker) {
                $pos = strpos($path, $marker);
                if ($pos === false) {
                    continue;
                }
                $rel = substr($path, $pos + 1); // strip leading slash
                $candidate = rtrim($uploads, '/') . '/' . preg_replace('#^(media|uploads)/#', '', $rel);
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }
        // Last resort: download from the old instance (only for our own domain, to
        // avoid hotlinking arbitrary third-party servers).
        $host = parse_url($url, PHP_URL_HOST);
        if (is_string($host) && strcasecmp($host, $this->config->domain) === 0) {
            $tmp = tempnam(sys_get_temp_dir(), 'a2g');
            if ($tmp !== false) {
                $ctx = stream_context_create(['http' => ['timeout' => 30, 'follow_location' => 1]]);
                $data = @file_get_contents($url, false, $ctx);
                if (is_string($data) && $data !== '') {
                    file_put_contents($tmp, $data);

                    return $tmp;
                }
                @unlink($tmp);
            }
        }

        return null;
    }

    public static function probe(string $file, string $contentType): array
    {
        if (str_starts_with($contentType, 'image/') && $contentType !== 'image/svg+xml') {
            $info = @getimagesize($file);
            if (is_array($info)) {
                return ['width' => (int)$info[0], 'height' => (int)$info[1]];
            }

            return [];
        }
        $ffprobe = self::which('ffprobe');
        if ($ffprobe === null) {
            return [];
        }
        $cmd = sprintf(
            '%s -v error -select_streams v:0 -show_entries stream=width,height,avg_frame_rate,duration,bit_rate -of json %s 2>/dev/null',
            escapeshellcmd($ffprobe),
            escapeshellarg($file)
        );
        exec($cmd, $out, $code);
        if ($code !== 0) {
            return [];
        }
        $json = json_decode(implode('', $out), true);
        $stream = $json['streams'][0] ?? null;
        if (!is_array($stream)) {
            return [];
        }
        $meta = ['width' => (int)($stream['width'] ?? 0), 'height' => (int)($stream['height'] ?? 0)];
        if (isset($stream['duration']) && is_numeric($stream['duration'])) {
            $meta['duration'] = (float)$stream['duration'];
        }
        if (isset($stream['bit_rate']) && is_numeric($stream['bit_rate'])) {
            $meta['bitrate'] = (int)$stream['bit_rate'];
        }
        if (isset($stream['avg_frame_rate']) && str_contains((string)$stream['avg_frame_rate'], '/')) {
            [$num, $den] = explode('/', (string)$stream['avg_frame_rate']);
            if ((int)$den > 0) {
                $meta['framerate'] = round((int)$num / (int)$den, 2);
            }
        }

        return $meta;
    }

    public static function extensionFor(string $contentType, string $url): string
    {
        $ext = strtolower(pathinfo((string)parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'mp4', 'webm', 'mov', 'mp3', 'ogg', 'oga', 'wav', 'flac', 'm4a'], true)) {
            return $ext === 'jpeg' ? 'jpg' : $ext;
        }

        return match (true) {
            $contentType === 'image/png' => 'png',
            $contentType === 'image/gif' => 'gif',
            $contentType === 'image/webp' => 'webp',
            $contentType === 'image/svg+xml' => 'svg',
            $contentType === 'image/avif' => 'avif',
            str_starts_with($contentType, 'image/') => 'jpg',
            $contentType === 'video/webm' => 'webm',
            str_starts_with($contentType, 'video/') => 'mp4',
            $contentType === 'audio/ogg' => 'ogg',
            $contentType === 'audio/wav' => 'wav',
            $contentType === 'audio/flac' => 'flac',
            str_starts_with($contentType, 'audio/') => 'mp3',
            default => 'bin',
        };
    }

    public static function which(string $binary): ?string
    {
        $path = trim((string)shell_exec('command -v ' . escapeshellarg($binary) . ' 2>/dev/null'));

        return $path === '' ? null : $path;
    }

    public static function humanBytes(int $bytes): string
    {
        $units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
        $i = 0;
        $value = (float)$bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }

        return sprintf('%.1f %s', $value, $units[$i]);
    }
}
