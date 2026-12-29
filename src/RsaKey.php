<?php

declare(strict_types=1);

namespace Akkoma2Gts;

/**
 * A parsed PEM (or JWK) RSA private key, able to emit:
 *   - GoToSocial's JSON (Go encoding/json representation of crypto/rsa.PrivateKey)
 *   - GoToSocial's JSON of the matching crypto/rsa.PublicKey
 *   - PEM any caller may still want.
 *
 * Go's json encoding of *rsa.PrivateKey is the PKCS#1 structure with the
 * precomputed CRT "extra" fields:
 *
 *   {"N":n,"E":e,"D":d,"Primes":[p,q],"Precomputed":{"Dp":..,"Dq":..,"Qinv":..}}
 *
 * crypto/rsa.Precompute() skips producing values when p==q, and decoding a
 * Precomputed {} is fine — so for well-formed keys all seven numbers are emitted.
 */
final class RsaKey
{
    public function __construct(
        public readonly string $n,
        public readonly string $e,
        public readonly string $d,
        public readonly string $p,
        public readonly string $q,
        public readonly ?string $dp = null,
        public readonly ?string $dq = null,
        public readonly ?string $qinv = null,
    ) {
    }

    /** Parse a PEM private key (PKCS#1 "RSA PRIVATE KEY" or PKCS#8 "PRIVATE KEY"). */
    public static function fromPem(string $pem): self
    {
        $pem = trim($pem);
        if (!str_contains($pem, '-----BEGIN')) {
            throw new \InvalidArgumentException('not a PEM string');
        }
        $key = openssl_pkey_get_private($pem);
        if ($key === false) {
            // Some Akkoma keys are missing trailing newlines / have CRLF; try to fix up.
            $fixed = preg_replace("/\r\n/", "\n", $pem);
            $fixed = preg_replace('/-----END([A-Z ]+)-----$/', "-----END$1-----\n", (string)$fixed);
            $key = openssl_pkey_get_private((string)$fixed);
        }
        if ($key === false) {
            throw new \InvalidArgumentException('OpenSSL could not parse the private key');
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false || ($details['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            throw new \InvalidArgumentException('key is not an RSA key');
        }
        $rsa = $details['rsa'];

        return self::fromComponents(
            self::binToDec($rsa['n']),
            self::binToDec($rsa['e']),
            self::binToDec($rsa['d']),
            self::binToDec($rsa['p']),
            self::binToDec($rsa['q']),
            isset($rsa['dmp1']) ? self::binToDec($rsa['dmp1']) : null,
            isset($rsa['dmq1']) ? self::binToDec($rsa['dmq1']) : null,
            isset($rsa['iqmp']) ? self::binToDec($rsa['iqmp']) : null,
        );
    }

    private static function fromComponents(
        string $n,
        string $e,
        string $d,
        string $p,
        string $q,
        ?string $dp,
        ?string $dq,
        ?string $qinv,
    ): self {
        // Fill in CRT values ourselves if OpenSSL didn't give them (rare).
        if ($dp === null) {
            $dp = bcmod($d, bcsub_p($p));
        }
        if ($dq === null) {
            $dq = bcmod($d, bcsub_p($q));
        }
        if ($qinv === null) {
            $qinv = self::modInverse($q, $p);
        }

        return new self($n, $e, $d, $p, $q, $dp, $dq, $qinv);
    }

    /** Parse the GoToSocial "public_key" JSON representation ({N,E}) */
    public static function publicFromGoJson(string $json): ?string
    {
        // Go encodes big.Int key components as raw JSON numerals. Preserve them
        // as decimal strings instead of lossy PHP floats.
        $data = json_decode($json, true, 512, JSON_BIGINT_AS_STRING);
        if (!is_array($data) || !isset($data['N'], $data['E'])) {
            return null;
        }

        return self::pemFromModulusExponent((string)$data['N'], (string)$data['E']);
    }

    /**
     * GoToSocial account public_key column: {"N": ..., "E": ...}
     *
     * The numbers MUST be emitted as raw JSON numerals: Go's math/big.Int
     * (json.Unmarshaler) refuses quoted strings, which is exactly the kind of thing
     * a real GoToSocial instance will explode on at startup.
     */
    public function publicKeyGoJson(): string
    {
        return '{"E":' . $this->e . ',"N":' . $this->n . '}';
    }

    /**
     * GoToSocial account private_key column: Go's json marshalling of
     * crypto/rsa.PrivateKey, i.e. the PKCS#1 fields plus precomputed CRT values:
     *
     *   {"N":n,"E":e,"D":d,"Primes":[p,q],"Precomputed":{"Dp":..,"Dq":..,"Qinv":..}}
     *
     * Again: raw numerals only.
     */
    public function privateKeyGoJson(): string
    {
        $json = '{'
            . '"D":' . $this->d
            . ',"E":' . $this->e
            . ',"N":' . $this->n
            . ',"Primes":[' . $this->p . ',' . $this->q . ']';
        if ($this->dp !== null && $this->dq !== null && $this->qinv !== null) {
            $json .= ',"Precomputed":{"Dp":' . $this->dp . ',"Dq":' . $this->dq . ',"Qinv":' . $this->qinv . '}';
        }

        return $json . '}';
    }

    /** Build a SubjectPublicKeyInfo PEM (the format Akkoma/ActivityPub serves). */
    public function publicKeyPem(): string
    {
        $n = self::decToBin($this->n);
        $e = self::decToBin($this->e);
        $rsaPublic = self::derSequence(self::derInteger($n) . self::derInteger($e));
        $algId = self::derSequence(self::derOid('1.2.840.113549.1.1.1') . "\x05\x00");
        $spki = self::derSequence($algId . self::derBitString($rsaPublic));

        return self::pemWrap('PUBLIC KEY', $spki);
    }

    public function privateKeyPem(): string
    {
        $body = self::derInteger("\x00")
            . self::derInteger(self::decToBin($this->n))
            . self::derInteger(self::decToBin($this->e))
            . self::derInteger(self::decToBin($this->d))
            . self::derInteger(self::decToBin($this->p))
            . self::derInteger(self::decToBin($this->q))
            . self::derInteger(self::decToBin((string)$this->dp))
            . self::derInteger(self::decToBin((string)$this->dq))
            . self::derInteger(self::decToBin((string)$this->qinv));
        $der = self::derSequence($body);

        return self::pemWrap('RSA PRIVATE KEY', $der);
    }

    public static function pemFromModulusExponent(string $nDec, string $eDec): string
    {
        $rsaPublic = self::derSequence(self::derInteger(self::decToBin($nDec)) . self::derInteger(self::decToBin($eDec)));
        $algId = self::derSequence(self::derOid('1.2.840.113549.1.1.1') . "\x05\x00");

        return self::pemWrap('PUBLIC KEY', self::derSequence($algId . self::derBitString($rsaPublic)));
    }

    /** Convert a big-endian binary string to a decimal string (bcmath). */
    public static function binToDec(string $bin): string
    {
        $bin = ltrim($bin, "\x00");
        if ($bin === '') {
            return '0';
        }
        $dec = '0';
        $len = strlen($bin);
        for ($i = 0; $i < $len; $i++) {
            $dec = bcadd(bcmul($dec, '256'), (string)ord($bin[$i]));
        }

        return $dec;
    }

    /** Convert a decimal string back to a minimal big-endian binary string. */
    public static function decToBin(string $dec): string
    {
        if ($dec === '' || $dec === '0') {
            return "\x00";
        }
        $out = '';
        while (bccomp($dec, '0') > 0) {
            $byte = (int)bcmod($dec, '256');
            $out = chr($byte) . $out;
            $dec = bcdiv($dec, '256', 0);
        }

        return $out === '' ? "\x00" : $out;
    }

    /* ------------------------------------------------------------------ */
    /* Minimal DER encoder                                                 */
    /* ------------------------------------------------------------------ */

    private static function derLength(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = '';
        while ($len > 0) {
            $bytes = chr($len & 0xFF) . $bytes;
            $len >>= 8;
        }

        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private static function derTag(int $tag, string $content): string
    {
        return chr($tag) . self::derLength(strlen($content)) . $content;
    }

    private static function derSequence(string $content): string
    {
        return self::derTag(0x30, $content);
    }

    private static function derInteger(string $bigEndian): string
    {
        $bigEndian = ltrim($bigEndian, "\x00");
        if ($bigEndian === '') {
            $bigEndian = "\x00";
        }
        if (ord($bigEndian[0]) & 0x80) {
            $bigEndian = "\x00" . $bigEndian;
        }

        return self::derTag(0x02, $bigEndian);
    }

    private static function derBitString(string $content): string
    {
        return self::derTag(0x03, "\x00" . $content);
    }

    private static function derOid(string $oid): string
    {
        $parts = array_map('intval', explode('.', $oid));
        $first = array_shift($parts);
        $second = array_shift($parts);
        $content = chr($first * 40 + $second);
        foreach ($parts as $part) {
            $bytes = '';
            do {
                $bytes = chr(($part & 0x7F) | ($bytes === '' ? 0 : 0x80)) . $bytes;
                $part >>= 7;
            } while ($part > 0);
            $content .= $bytes;
        }

        return self::derTag(0x06, $content);
    }

    private static function pemWrap(string $label, string $der): string
    {
        $b64 = chunk_split(base64_encode($der), 64, "\n");

        return "-----BEGIN {$label}-----\n" . $b64 . "-----END {$label}-----\n";
    }

    private static function modInverse(string $a, string $m): string
    {
        // Extended Euclid with bcmath.
        $m0 = $m;
        $x0 = '0';
        $x1 = '1';
        if (bccomp($m, '1') === 0) {
            return '0';
        }
        while (bccomp($a, '1') > 0) {
            $q = bcdiv($a, $m, 0);
            [$a, $m] = [$m, bcmod($a, $m)];
            [$x0, $x1] = [$x1, bcsub($x0, bcmul($q, $x1))];
        }
        if (bccomp($x0, '0') < 0) {
            $x0 = bcadd($x0, $m0);
        }

        return $x0;
    }

    public static function generatePem(int $bits = 2048): string
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => $bits,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        if ($resource === false || !openssl_pkey_export($resource, $pem)) {
            throw new \RuntimeException('Unable to generate a new RSA key');
        }

        return $pem;
    }
}

/** bcsub(dec, 1) — small helper so the CRT fallback reads cleanly. */
function bcsub_p(string $value): string
{
    return bcsub($value, '1');
}
