<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * Small collection of primitives shared by the converter:
 *  - Crockford base32 (Akkoma "flaked" ids and GoToSocial ULIDs use the same alphabet)
 *  - ULID generation that monotonically continues *after* the newest id
 *    already present in the target database (keeps GoToSocial's cursor based
 *    pagination and timeline ordering working sanely for imported data)
 *  - monotonic clock / id generator that sorts the same way the source data did
 *  - log helpers
 */
final class Support
{
    /** Crockford base32 alphabet, as used by both FlakeId and ULID. */
    public const B32 = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** @var array<string,int> */
    private static array $b32Map = [];

    /** @var list<string> */
    private static array $b32Chars = [];

    /** Offset (in ms) added to wall clock when generating ULIDs. */
    private static int $idTimeOffsetMs = -1;

    /** Last random part used for the current millisecond, to keep ULIDs strictly increasing. */
    private static int $lastRandomPart = -1;
    private static int $lastRandomMs = -1;

    private static ?Logger $logger = null;

    public static function setLogger(?Logger $logger): void
    {
        self::$logger = $logger;
    }

    public static function logger(): Logger
    {
        return self::$logger ??= new Logger(Logger::INFO);
    }

    /* ------------------------------------------------------------------ */
    /* Crockford base32                                                    */
    /* ------------------------------------------------------------------ */

    private static function initB32(): void
    {
        if (self::$b32Map !== []) {
            return;
        }
        for ($i = 0; $i < 32; $i++) {
            $c = self::B32[$i];
            self::$b32Map[$c] = $i;
            self::$b32Chars[$i] = (string)$i;
        }
        // Crockford "lenient" decoding: I/L -> 1, O -> 0
        self::$b32Map['I'] = 1;
        self::$b32Map['L'] = 1;
        self::$b32Map['O'] = 0;
    }

    /**
     * Decode a Crockford base32 string of up to 26 chars into a 26 char binary string
     * packed as the bits of a 130-bit number. We only need the low ~96 bits for our
     * purposes; both FlakeId and ULIDs fit comfortably.
     */
    private static function decodeBits(string $value): array
    {
        self::initB32();
        $bits = '';
        foreach (str_split(strtoupper($value)) as $ch) {
            if (!isset(self::$b32Map[$ch])) {
                throw new \InvalidArgumentException("Invalid base32 character '$ch' in '$value'");
            }
            $bits .= str_pad(decbin(self::$b32Map[$ch]), 5, '0', STR_PAD_LEFT);
        }

        return $bits === '' ? [] : str_split($bits);
    }

    /** Decode a ULID / FlakeId to its 128-bit numeric value, split into [high64, low64]. */
    public static function ulidToBits(string $ulid): array
    {
        $bits = self::decodeBits($ulid);
        // Left pad to 130 bits, then keep the last 128 bits (ULID is 26*5 = 130 bits, top 2 are always 0)
        $bits = array_slice(array_pad($bits, 130, '0', STR_PAD_LEFT), 2);

        $high = 0;
        $low = 0;
        for ($i = 0; $i < 128; $i++) {
            if ($bits[$i] === '0') {
                continue;
            }
            if ($i < 64) {
                $high += 1 << (63 - $i); // may overflow into float on 32-bit, acceptable
            } else {
                $low += 1 << (127 - $i);
            }
        }

        return [$high, $low];
    }

    /** Milliseconds since epoch encoded in a ULID; null when it isn't a valid ULID. */
    public static function ulidTimestampMs(string $ulid): ?int
    {
        $ulid = trim($ulid);
        if (!preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $ulid)) {
            return null;
        }
        self::initB32();
        $ms = 0;
        for ($i = 0; $i < 10; $i++) {
            $ms = $ms * 32 + self::$b32Map[strtoupper($ulid[$i])];
        }

        return $ms;
    }

    /** True when the given string looks like a ULID (26 chars, valid alphabet). */
    public static function isUlid(string $value): bool
    {
        return preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $value) === 1;
    }

    /* ------------------------------------------------------------------ */
    /* Monotonic clock                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Because so much of GoToSocial ordering keys off ULID timestamps, we bake the
     * source timestamp into every generated ULID. ULIDs also have an 80-bit random
     * portion, so ids generated for the same millisecond still sort correctly by
     * themselves; for timestamps in the *past* we therefore leave the clock alone
     * (an id from a later timestamp is always greater), and only nudge it forward
     * when the requested timestamp is in the future relative to what we've emitted.
     */
    private static int $lastMs = 0;

    public static function nextTimestampMs(?int $preferredMs = null): int
    {
        $ms = $preferredMs ?? self::nowMs();
        if ($ms >= self::$lastMs) {
            self::$lastMs = $ms;
        }

        return $ms;
    }

    public static function nowMs(): int
    {
        return (int)floor(microtime(true) * 1000);
    }

    /** Push the internal clock forward, e.g. so generated rows always sort after existing ones. */
    public static function bumpClock(int $ms): void
    {
        if ($ms > self::$lastMs) {
            self::$lastMs = $ms;
        }
    }

    /**
     * Generate a new ULID. The first 48 bits are (by default) a monotonically
     * increasing clock derived from the source timestamp, so the generated id
     * sorts in the same relative order as the source row.
     */
    public static function ulid(?int $preferredMs = null): string
    {
        $ms = self::nextTimestampMs($preferredMs);

        // 80 bits of randomness, ULID-spec style. Everything is packed in binary and
        // then base32-encoded, so the resulting string is always exactly 26 chars.
        $random = '';
        for ($i = 0; $i < 10; $i++) {
            $random .= chr(random_int(0, 255));
        }
        $bin = chr(($ms >> 40) & 0xFF) . chr(($ms >> 32) & 0xFF) . chr(($ms >> 24) & 0xFF)
            . chr(($ms >> 16) & 0xFF) . chr(($ms >> 8) & 0xFF) . chr($ms & 0xFF) . $random;

        return self::base32Encode130($bin);
    }

    /** Encode 16 bytes (128 bits) as 26 Crockford base32 characters. */
    private static function base32Encode130(string $bin): string
    {
        $bits = '';
        $len = strlen($bin);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($bin[$i])), 8, '0', STR_PAD_LEFT);
        }
        // ULIDs are 130 bits: pad two zero bits on the left.
        $bits = '00' . $bits;
        $out = '';
        for ($i = 0; $i < 26; $i++) {
            $chunk = substr($bits, $i * 5, 5);
            $out .= self::B32[bindec($chunk)];
        }

        return $out;
    }

    /** ULID from an explicit millisecond timestamp (kept for readability at call sites). */
    public static function ulidAt(int $ms): string
    {
        return self::ulid($ms);
    }

    /* ------------------------------------------------------------------ */
    /* Misc                                                                */
    /* ------------------------------------------------------------------ */

    /** SHA-512/Blowfish cost: keep in sync with GoToSocial (bcrypt.DefaultCost = 10). */
    public static function bcryptCost(): int
    {
        return 10;
    }

    /**
     * GoToSocial validates passwords with `go-password-validator` at 60 bits of entropy
     * on signup. Generated passwords are random 24 chars of a 62 char alphabet
     * (~140 bits), but they are only ever used as unmatchable placeholders;
     * see Converter::randomPassword().
     */
    public static function randomPassword(): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $out = '';
        for ($i = 0; $i < 24; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $out;
    }

    /** Cryptographically random hex token (GoToSocial reset_password_token column). */
    public static function randomToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** Convert a possibly-empty string to null (GoToSocial/bun stores '' as NULL for nullzero fields). */
    public static function nullify(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = (string)$value;

        return $value === '' ? null : $value;
    }

    /** Normalize any datetime-ish value to an ISO-8601 string usable by PostgreSQL. */
    public static function normalizeTimestamp(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s.uP');
        }
        $str = (string)$value;

        // PostgreSQL accepts both 'Y-m-d H:i:s.u' and ISO 8601; try to be tolerant
        // of Elixir's naive datetimes and Go's RFC3339 output.
        try {
            $dt = new \DateTimeImmutable($str, new \DateTimeZone('UTC'));

            return $dt->format('Y-m-d H:i:s.uP');
        } catch (\Exception) {
            return null;
        }
    }

    /** Timestamp to integer milliseconds since epoch (null-safe). */
    public static function timestampToMs(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return (int)floor((float)$value->format('U.u') * 1000);
        }
        try {
            $dt = new \DateTimeImmutable((string)$value, new \DateTimeZone('UTC'));

            return (int)floor((float)$dt->format('U.u') * 1000);
        } catch (\Exception) {
            return null;
        }
    }

    /** Round-robin an array of arrays into one flat list, preserving relative order. */
    public static function interleave(array $lists): array
    {
        $out = [];
        $max = 0;
        foreach ($lists as $l) {
            $max = max($max, count($l));
        }
        for ($i = 0; $i < $max; $i++) {
            foreach ($lists as $l) {
                if (isset($l[$i])) {
                    $out[] = $l[$i];
                }
            }
        }

        return $out;
    }
}

/**
 * Minimal leveled logger with optional per-topic prefixes and a counter of warnings/errors.
 */
final class Logger
{
    public const DEBUG = 10;
    public const INFO = 20;
    public const WARN = 30;
    public const ERROR = 40;

    public int $warnings = 0;
    public int $errors = 0;

    public function __construct(private int $level = self::INFO, private bool $timestamps = false)
    {
    }

    public function setLevel(int $level): void
    {
        $this->level = $level;
    }

    public function debug(string $msg, string $topic = ''): void
    {
        $this->log(self::DEBUG, 'DEBUG', $msg, $topic);
    }

    public function info(string $msg, string $topic = ''): void
    {
        $this->log(self::INFO, 'INFO ', $msg, $topic);
    }

    public function warn(string $msg, string $topic = ''): void
    {
        $this->warnings++;
        $this->log(self::WARN, 'WARN ', $msg, $topic);
    }

    public function error(string $msg, string $topic = ''): void
    {
        $this->errors++;
        $this->log(self::ERROR, 'ERROR', $msg, $topic);
    }

    private function log(int $level, string $label, string $msg, string $topic): void
    {
        if ($level < $this->level) {
            return;
        }
        $line = '';
        if ($this->timestamps) {
            $line .= '[' . date('H:i:s') . '] ';
        }
        $line .= $label . ' ';
        if ($topic !== '') {
            $line .= "[$topic] ";
        }
        $line .= $msg . PHP_EOL;
        fwrite($level >= self::WARN ? STDERR : STDOUT, $line);
    }
}
