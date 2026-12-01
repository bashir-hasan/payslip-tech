<?php
declare(strict_types=1);

/**
 * Tests for the verification core. No Composer, no database.
 * Run: php tests/run.php   (exit code 1 on any failure)
 */

$root = dirname(__DIR__);
// Load only the pure functions: no config file, no database, no web request.
define('ROOT', $root);
define('APP', $root . '/core');
define('APP_VERSION', 'test');
$CONFIG = ['app_url' => 'https://example.test', 'app_key' => str_repeat('ab', 32), 'timezone' => 'UTC'];
$_SERVER['HTTP_HOST'] = 'example.test';
$_SERVER['REQUEST_URI'] = '/';
date_default_timezone_set('UTC');
foreach (['helpers', 'i18n', 'locale', 'payroll', 'security', 'verifytools', 'blog', 'extras', 'integrations', 'api2', 'ai2', 'audit', 'msg'] as $f) require APP . '/' . $f . '.php';

$pass = 0;
$fail = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name" . ($detail ? " ($detail)" : '') . "\n"; }
}

echo "Codes\n";
check('extract_codes finds payslip and document codes', extract_codes('see ps-ab12-cd34 and DC-ZZ99-0001, also PS-AB12-CD34') === ['PS-AB12-CD34', 'DC-ZZ99-0001']);
check('extract_codes ignores junk', extract_codes('PS-12-34 hello PX-ABCD-1234') === []);
check('extract_codes respects the max', count(extract_codes(implode(' ', array_map(fn($i) => sprintf('PS-%04d-AAAA', $i), range(1, 40))), 10)) === 10);

echo "Canonical JSON and signatures\n";
$a = ['b' => 1, 'a' => ['y' => 'é/ü', 'x' => [3, 2, 1]]];
$b = ['a' => ['x' => [3, 2, 1], 'y' => 'é/ü'], 'b' => 1];
check('canonical_json ignores key order', canonical_json($a) === canonical_json($b));
check('canonical_json has no whitespace and keeps unicode and slashes', canonical_json($a) === '{"a":{"x":[3,2,1],"y":"é/ü"},"b":1}', canonical_json($a));
$payload = ['spec' => 'payslip.tech/bundle/1', 'code' => 'PS-TEST-0001', 'net' => '1234.50'];
$kp = sign_keypair();
$sig = sodium_crypto_sign_detached(canonical_json($payload), sodium_crypto_sign_secretkey($kp));
check('signature verifies', sodium_crypto_sign_verify_detached($sig, canonical_json($payload), sodium_crypto_sign_publickey($kp)));
$tampered = $payload; $tampered['net'] = '9234.50';
check('tampered payload fails', !sodium_crypto_sign_verify_detached($sig, canonical_json($tampered), sodium_crypto_sign_publickey($kp)));
check('key id is stable', sign_kid() === sign_kid() && strlen(sign_kid()) === 8);
check('base64url has no padding or unsafe characters', !preg_match('/[+\/=]/', b64u(random_bytes(33))));

echo "Payslip fingerprint\n";
$p = ['code' => 'PS-TEST-0001', 'company_id' => 1, 'issued_at' => '2026-10-31 10:00:00', 'gross' => 5000.0, 'total_deductions' => 500.0, 'net' => 4500.0, 'snapshot' => ['employee' => ['emp_code' => 'E1', 'name' => 'Test'], 'company' => ['name' => 'Co', 'currency' => 'USD']], 'breakdown' => ['earnings' => ['basic' => 5000], 'deductions' => ['tax' => 500]]];
$h1 = payslip_hash($p, '2026-10');
$p2 = $p; $p2['net'] = 4900.0;
check('same payslip gives the same hash', $h1 === payslip_hash($p, '2026-10'));
check('changing the net pay changes the hash', $h1 !== payslip_hash($p2, '2026-10'));
check('changing the period changes the hash', $h1 !== payslip_hash($p, '2026-11'));

echo "Webhooks\n";
check('webhook signature is HMAC of timestamp.body', webhook_sign('s3cret', 1700000000, '{"a":1}') === hash_hmac('sha256', '1700000000.{"a":1}', 's3cret'));
check('different secret, different signature', webhook_sign('one', 1, 'x') !== webhook_sign('two', 1, 'x'));
putenv('PST_ALLOW_LOCAL_WEBHOOKS');
check('http URLs are refused', !webhook_url_ok('http://example.com/hook'));
check('private addresses are refused', !webhook_url_ok('https://10.0.0.5/hook'));
check('loopback is refused', !webhook_url_ok('https://127.0.0.1/hook'));
check('cloud metadata address is refused', !webhook_url_ok('https://169.254.169.254/latest'));
check('credentials in the URL are refused', !webhook_url_ok('https://user:pw@8.8.8.8/hook'));
check('public IP over https is accepted', webhook_url_ok('https://8.8.8.8/hook'));

echo "Money and text\n";
check('international grouping', money_fmt(1234567.5, true, null, 'USD') === '1,234,567.50');
check('South Asian grouping', money_fmt(1234567.5, true, null, 'INR') === '12,34,567.50');
check('rounding carries into the integer part', money_fmt(9.999, true, null, 'USD') === '10.00');
check('negative amounts keep the sign', money_fmt(-1500, false, null, 'USD') === '-1,500');
check('wallet numbers keep digits only', mobile_wallet_number('+1 (415) 555-0100') === '14155550100');
check('AI answers get real names back and stay escaped', ask_render('**E2** is <b>high</b>', ['E2' => 'Ana']) === '<p><b>Ana</b> is &lt;b&gt;high&lt;/b&gt;</p>');
check('slugify makes ASCII slugs', slugify('Hello, World! Ünïcode') === 'hello-world-unicode', slugify('Hello, World! Ünïcode'));

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
