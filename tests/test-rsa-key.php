<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/RsaKey.php';

use Akkoma2Gts\RsaKey;

$key = RsaKey::fromPem(RsaKey::generatePem(2048));
$publicJson = $key->publicKeyGoJson();
if (str_contains($publicJson, '"N":"') || str_contains($publicJson, '"E":"')) {
    throw new RuntimeException('Go big.Int fields must be emitted as raw JSON numerals');
}
$publicPem = RsaKey::publicFromGoJson($publicJson);
if ($publicPem === null) {
    throw new RuntimeException('Could not parse generated GoToSocial public-key JSON');
}

$private = openssl_pkey_get_private($key->privateKeyPem());
$public = openssl_pkey_get_public($publicPem);
if ($private === false || $public === false) {
    throw new RuntimeException('Could not parse round-tripped RSA PEM');
}
$message = 'akkoma2gotosocial RSA round-trip';
if (!openssl_sign($message, $signature, $private, OPENSSL_ALGO_SHA256)) {
    throw new RuntimeException('Could not sign test message');
}
if (openssl_verify($message, $signature, $public, OPENSSL_ALGO_SHA256) !== 1) {
    throw new RuntimeException('GoToSocial public-key JSON did not match its private key');
}

echo "RSA key JSON/PEM round-trip passed.\n";
