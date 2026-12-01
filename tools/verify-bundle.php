#!/usr/bin/env php
<?php
/**
 * Verify a PaySlip.tech signed bundle offline. No database, no network needed if you pass the public key.
 *
 *   php tools/verify-bundle.php bundle.json PUBLIC_KEY_BASE64URL
 *   php tools/verify-bundle.php bundle.json https://payslip.tech/.well-known/payslip-keys.json
 *
 * Spec: payload is canonical JSON (keys sorted, no whitespace, unescaped slashes and unicode), signed with Ed25519.
 */
function b64u_decode(string $s): string { return base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true) ?: ''; }
function canon($v): string {
    $sort = function ($x) use (&$sort) {
        if (!is_array($x)) return $x;
        if (array_is_list($x)) return array_map($sort, $x);
        ksort($x, SORT_STRING);
        return array_map($sort, $x);
    };
    return json_encode($sort($v), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
}
if ($argc < 3) { fwrite(STDERR, "usage: verify-bundle.php bundle.json PUBLIC_KEY|KEYS_URL_OR_FILE\n"); exit(2); }
$b = json_decode((string)file_get_contents($argv[1]), true);
if (!is_array($b) || empty($b['payload']) || empty($b['signature'])) { fwrite(STDERR, "Not a bundle.\n"); exit(2); }
$pub = $argv[2];
if (preg_match('#^https?://#', $pub) || is_file($pub)) {
    $keys = json_decode((string)file_get_contents($pub), true)['keys'] ?? [];
    $pub = '';
    foreach ($keys as $k) if (($k['kid'] ?? '') === ($b['kid'] ?? '')) $pub = $k['public_key'];
    if ($pub === '') { fwrite(STDERR, "Key " . ($b['kid'] ?? '?') . " not found.\n"); exit(2); }
}
$ok = sodium_crypto_sign_verify_detached(b64u_decode($b['signature']), canon($b['payload']), b64u_decode($pub));
echo $ok ? "VALID signature for " . ($b['payload']['code'] ?? '?') . "\n" : "INVALID signature\n";
exit($ok ? 0 : 1);
