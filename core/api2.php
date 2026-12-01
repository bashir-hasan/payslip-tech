<?php
declare(strict_types=1);

/**
 * v2.3 — write API (scoped keys), Zapier-style REST hooks, signed offline verification bundles (Ed25519),
 * lender watch alerts and the live status badge.
 */

const KEY_SCOPES = ['read' => 1, 'write' => 2, 'payroll' => 3];

function api_json_body(): array
{
    $b = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($b)) problem_out(400, 'Invalid JSON', 'Send a JSON object with Content-Type: application/json.');
    return $b;
}

function api_need(string $scope, array $c): void
{
    if ((KEY_SCOPES[$GLOBALS['_api_scope'] ?? 'read'] ?? 1) < KEY_SCOPES[$scope]) {
        problem_out(403, 'Forbidden', 'This API key has "' . ($GLOBALS['_api_scope'] ?? 'read') . '" access. This call needs "' . $scope . '". Create a key with more access under Developers.');
    }
}

/* ---------------- Write API ---------------- */

function api_employee_fields(array $b, array $c, ?array $existing): array
{
    $pm = payment_methods_for($c['country'] ?? 'US');
    $s = fn($k, $max) => mb_substr(trim((string)($b[$k] ?? ($existing[$k] ?? ''))), 0, $max);
    $d = [
        'emp_code' => $s('emp_code', 60), 'name' => $s('name', 190), 'designation' => $s('designation', 190), 'department' => $s('department', 190),
        'email' => mb_strtolower($s('email', 190)) ?: null, 'phone' => $s('phone', 60) ?: null,
        'join_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s('join_date', 10)) ? $s('join_date', 10) : null,
        'payment_method' => array_key_exists($s('payment_method', 20), $pm) ? $s('payment_method', 20) : ($existing['payment_method'] ?? 'bank'),
        'bank_name' => $s('bank_name', 190) ?: null, 'account_no' => $s('account_no', 80) ?: null,
    ];
    foreach (['basic', 'house_rent', 'medical', 'conveyance', 'other_allowance', 'tax', 'pf', 'other_deduction'] as $k) {
        $v = $b[$k] ?? ($existing[$k] ?? 0);
        $d[$k] = is_numeric($v) ? round(max(0, (float)$v), 2) : 0.0;
    }
    return $d;
}

function api_employee_errors(array $d, array $c, int $selfId): array
{
    $e = [];
    if ($d['emp_code'] === '') $e[] = 'emp_code is required.';
    if (mb_strlen($d['name']) < 2) $e[] = 'name is required.';
    if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $e[] = 'email is not valid.';
    if ($d['basic'] <= 0) $e[] = 'basic must be greater than zero.';
    if (db_val('SELECT id FROM employees WHERE company_id = ? AND emp_code = ? AND id <> ?', [$c['id'], $d['emp_code'], $selfId])) $e[] = 'emp_code is already used by another employee.';
    return $e;
}

function api_employee_out(int $id): array
{
    return db_one('SELECT id, emp_code, name, designation, department, email, phone, join_date, status FROM employees WHERE id = ?', [$id]) ?: [];
}

function api_employee_create(): void
{
    $c = api_company_auth('write');
    $d = api_employee_fields(api_json_body(), $c, null);
    $err = api_employee_errors($d, $c, 0);
    if ($err) problem_out(422, 'Validation failed', implode(' ', $err), ['errors' => $err]);
    if (!within_employee_limit($c)) problem_out(402, 'Plan limit reached', 'Your plan has no room for more active employees. Upgrade in the app.');
    $id = db_insert('employees', $d + ['company_id' => $c['id'], 'status' => 'active', 'created_at' => now()]);
    log_activity((int)$c['id'], 'API: added employee ' . $d['emp_code']);
    http_response_code(201);
    json_out(['ok' => true, 'data' => api_employee_out($id)], 201);
}

function api_employee_update(string $code): void
{
    $c = api_company_auth('write');
    $e = db_one('SELECT * FROM employees WHERE company_id = ? AND emp_code = ?', [$c['id'], urldecode($code)]);
    if (!$e) problem_out(404, 'Not found', 'No employee with this emp_code.');
    $b = api_json_body();
    $d = api_employee_fields($b, $c, $e);
    $d['emp_code'] = $e['emp_code'];
    $status = $b['status'] ?? $e['status'];
    $d['status'] = in_array($status, ['active', 'inactive'], true) ? $status : $e['status'];
    $err = api_employee_errors($d, $c, (int)$e['id']);
    if ($err) problem_out(422, 'Validation failed', implode(' ', $err), ['errors' => $err]);
    if ($d['status'] === 'active' && $e['status'] !== 'active' && !within_employee_limit($c)) problem_out(402, 'Plan limit reached', 'Your plan has no room for more active employees.');
    db_update('employees', $d, 'id = ?', [$e['id']]);
    log_activity((int)$c['id'], 'API: updated employee ' . $e['emp_code']);
    json_out(['ok' => true, 'data' => api_employee_out((int)$e['id'])]);
}

function api_run_create(): void
{
    $c = api_company_auth('write');
    $b = api_json_body();
    $res = payroll_create_run($c, (string)($b['period'] ?? ''), (int)($b['working_days'] ?? 30), isset($b['pay_date']) ? (string)$b['pay_date'] : null, null);
    if (!is_int($res)) problem_out(422, 'Could not create the payroll', (string)$res);
    log_activity((int)$c['id'], 'API: created draft payroll ' . $b['period']);
    json_out(['ok' => true, 'data' => ['id' => $res, 'period' => $b['period'], 'status' => 'draft']], 201);
}

function api_run_finalize(string $id): void
{
    $c = api_company_auth('payroll');
    $run = db_one('SELECT * FROM payroll_runs WHERE id = ? AND company_id = ?', [(int)$id, $c['id']]);
    if (!$run) problem_out(404, 'Not found', 'No payroll run with this id.');
    if ($run['status'] !== 'draft') problem_out(409, 'Already finalised', 'This payroll is not a draft.');
    $n = payroll_finalize_run($c, $run);
    log_activity((int)$c['id'], 'API: finalised payroll ' . $run['period']);
    $sent = null;
    if (!empty($_GET['email'])) { $run = db_one('SELECT * FROM payroll_runs WHERE id = ?', [$run['id']]); [$sent] = payroll_email_run($c, $run); }
    json_out(['ok' => true, 'data' => ['id' => (int)$run['id'], 'period' => $run['period'], 'status' => 'finalized', 'payslips_issued' => $n] + ($sent !== null ? ['emails_sent' => $sent] : [])]);
}

/* ---------------- Zapier-style REST hooks ---------------- */

function api_hooks_list(): void
{
    $c = api_company_auth('read');
    $rows = db_all('SELECT id, url, events, active, created_at FROM webhooks WHERE company_id = ? ORDER BY id', [$c['id']]);
    foreach ($rows as &$r) $r['events'] = explode(',', $r['events']);
    json_out(['ok' => true, 'data' => $rows]);
}

function api_hooks_create(): void
{
    $c = api_company_auth('write');
    $b = api_json_body();
    $url = trim((string)($b['url'] ?? $b['target_url'] ?? ''));
    if (!webhook_url_ok($url)) problem_out(422, 'Invalid URL', 'url must be a public https address.');
    if ((int)db_val('SELECT COUNT(*) FROM webhooks WHERE company_id = ?', [$c['id']]) >= 20) problem_out(409, 'Too many webhooks', 'The limit is 20.');
    $ev = array_values(array_intersect(WEBHOOK_EVENTS, (array)($b['events'] ?? (isset($b['event']) ? [$b['event']] : []))));
    if (!$ev) $ev = WEBHOOK_EVENTS;
    $secret = 'whsec_' . bin2hex(random_bytes(24));
    $id = db_insert('webhooks', ['company_id' => $c['id'], 'url' => mb_substr($url, 0, 500), 'secret_enc' => encrypt_str($secret), 'events' => implode(',', $ev), 'active' => 1, 'created_at' => now()]);
    json_out(['ok' => true, 'data' => ['id' => $id, 'url' => $url, 'events' => $ev, 'secret' => $secret]], 201);
}

function api_hooks_delete(string $id): void
{
    $c = api_company_auth('write');
    $n = db_exec('DELETE FROM webhooks WHERE id = ? AND company_id = ?', [(int)$id, $c['id']]);
    db_exec('DELETE FROM webhook_deliveries WHERE webhook_id = ? AND company_id = ?', [(int)$id, $c['id']]);
    json_out(['ok' => true, 'deleted' => (int)$id]);
}

function api_sample(string $event): void
{
    $c = api_company_auth('read');
    $samples = [
        'payroll.finalized' => ['run_id' => 12, 'period' => '2026-12', 'payslips' => 24],
        'payslip.issued' => ['code' => 'PS-ABCD-1234', 'period' => '2026-12', 'employee' => ['id' => 7, 'employee_id' => 'E-7', 'name' => 'Sample Employee'], 'gross' => 50000.0, 'net' => 46500.0, 'currency' => $c['currency'], 'verify_url' => abs_url('/v/PS-ABCD-1234')],
        'payslip.revoked' => ['code' => 'PS-ABCD-1234', 'reason' => 'Corrected figures'],
        'payslip.verified' => ['code' => 'PS-ABCD-1234', 'result' => 'valid', 'channel' => 'web', 'verifier_type' => 'bank', 'country' => 'US'],
    ];
    if (!isset($samples[$event])) problem_out(404, 'Unknown event', 'Events: ' . implode(', ', WEBHOOK_EVENTS));
    json_out(['ok' => true, 'data' => [['id' => 'evt_sample', 'type' => $event, 'created_at' => date('c'), 'data' => $samples[$event]]]]);
}

/* ---------------- Signed offline verification (Ed25519) ---------------- */

function sign_keypair(): string
{
    return sodium_crypto_sign_seed_keypair(hash_hmac('sha256', 'payslip-ed25519-v1', (string)cfg('app_key'), true));
}

function b64u(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function sign_kid(): string
{
    return substr(hash('sha256', sodium_crypto_sign_publickey(sign_keypair())), 0, 8);
}

/** Canonical JSON: keys sorted recursively, no whitespace, unescaped slashes and unicode. */
function canonical_json($v): string
{
    $sort = function ($x) use (&$sort) {
        if (!is_array($x)) return $x;
        if (array_is_list($x)) return array_map($sort, $x);
        ksort($x, SORT_STRING);
        return array_map($sort, $x);
    };
    return json_encode($sort($v), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);
}

function bundle_payload(array $res): ?array
{
    $iss = abs_url('/');
    if (($res['kind'] ?? '') === 'document') {
        $d = $res['document'];
        $s = $d['snapshot'];
        return ['spec' => 'payslip.tech/bundle/1', 'type' => 'document', 'code' => $res['code'], 'document_type' => $d['type'], 'employer' => $s['company']['name'] ?? null, 'employee' => ['name' => $s['employee']['name'] ?? null, 'employee_id' => $s['employee']['emp_code'] ?? null], 'issued_at' => date('c', strtotime($d['issued_at'])), 'fingerprint' => substr((string)$d['hash'], 0, 32), 'issuer' => $iss];
    }
    $p = $res['payslip'];
    $s = $p['snapshot'];
    $out = ['spec' => 'payslip.tech/bundle/1', 'type' => 'payslip', 'code' => $res['code'], 'employer' => $s['company']['name'] ?? null, 'employee' => ['name' => $s['employee']['name'] ?? null, 'employee_id' => $s['employee']['emp_code'] ?? null], 'period' => $p['period'], 'issued_at' => date('c', strtotime($p['issued_at'])), 'fingerprint' => substr((string)$p['hash'], 0, 32), 'issuer' => $iss];
    $m = fn($v) => number_format((float)$v, 2, '.', '');
    if ((int)$p['show_amounts'] === 1) $out += ['currency' => snapshot_currency($s), 'gross' => $m($p['gross']), 'total_deductions' => $m($p['total_deductions']), 'net' => $m($p['net'])];
    return $out;
}

function public_bundle(string $code): void
{
    if (!rate_limit('bundle:' . client_ip(), 120, 3600)) problem_out(429, 'Too many requests', 'The limit is 120 bundles per hour per IP address.');
    $res = verify_lookup($code);
    if ($res['result'] !== 'valid') problem_out($res['result'] === 'not_found' ? 404 : 409, 'No signed bundle', 'Bundles are only issued for genuine, unrevoked payslips and documents. Result: ' . $res['result'] . '.');
    log_verification($res, 'bundle', null);
    $payload = bundle_payload($res);
    $sig = sodium_crypto_sign_detached(canonical_json($payload), sodium_crypto_sign_secretkey(sign_keypair()));
    header('Content-Disposition: inline; filename="' . $res['code'] . '.bundle.json"');
    json_out(['payload' => $payload, 'alg' => 'Ed25519', 'kid' => sign_kid(), 'signature' => b64u($sig), 'note' => 'Valid at the time of signing. Revocation can only be checked online at ' . verify_url($res['code']) . '. Spec: ' . abs_url('/developers#offline')]);
}

function public_keys(): void
{
    header('Cache-Control: public, max-age=3600');
    json_out(['issuer' => abs_url('/'), 'keys' => [['kid' => sign_kid(), 'alg' => 'Ed25519', 'public_key' => b64u(sodium_crypto_sign_publickey(sign_keypair()))]]]);
}

function public_offline_verify(): void
{
    render('public/offline', ['title' => t('Verify a signed bundle'), 'seo_page' => 'offline', 'description' => t('Check a PaySlip.tech signed bundle in your browser. Nothing is uploaded.')]);
}

/* ---------------- Lender watch alerts ---------------- */

function api_watch_create(): void
{
    if (!rate_limit('watch:' . client_ip(), 20, 3600)) problem_out(429, 'Too many requests', 'The limit is 20 watches per hour per IP address.');
    $b = api_json_body();
    $code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)($b['code'] ?? '')));
    $url = trim((string)($b['callback_url'] ?? ''));
    $res = verify_lookup($code);
    if (!in_array($res['result'], ['valid', 'revoked'], true)) problem_out(404, 'Code not found', 'Only genuine payslips and documents can be watched.');
    if (!webhook_url_ok($url)) problem_out(422, 'Invalid callback_url', 'callback_url must be a public https address.');
    if ((int)db_val('SELECT COUNT(*) FROM watches WHERE code = ?', [$code]) >= 10) problem_out(409, 'Too many watchers', 'This code already has the maximum number of watchers.');
    $secret = 'whsec_' . bin2hex(random_bytes(24));
    $id = db_insert('watches', ['code' => $code, 'url' => mb_substr($url, 0, 500), 'secret_enc' => encrypt_str($secret), 'created_at' => now()]);
    json_out(['ok' => true, 'data' => ['watch_id' => $id, 'code' => $code, 'event' => 'payslip.revoked', 'secret' => $secret, 'current_result' => $res['result']]], 201);
}

function api_watch_delete(string $id): void
{
    $w = db_one('SELECT * FROM watches WHERE id = ?', [(int)$id]);
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    $given = preg_match('/^Bearer\s+(whsec_[a-f0-9]{48})$/i', $h, $m) ? $m[1] : '';
    if (!$w || $given === '' || !hash_equals((string)decrypt_str($w['secret_enc']), $given)) problem_out(404, 'Not found', 'No such watch, or the secret does not match.');
    db_exec('DELETE FROM watches WHERE id = ?', [$w['id']]);
    json_out(['ok' => true, 'deleted' => (int)$id]);
}

/** Queues an alert for everyone watching this code. */
function watch_notify(string $code, string $event, array $data): void
{
    foreach (db_all('SELECT * FROM watches WHERE code = ?', [$code]) as $w) {
        $id = 'evt_' . bin2hex(random_bytes(12));
        $payload = json_encode(['id' => $id, 'type' => $event, 'created_at' => date('c'), 'data' => $data + ['code' => $code, 'verify_url' => verify_url($code)]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        db_insert('webhook_deliveries', ['webhook_id' => -(int)$w['id'], 'company_id' => 0, 'event' => $event, 'event_id' => $id, 'payload' => $payload, 'attempts' => 0, 'status' => 'pending', 'next_attempt_at' => now(), 'created_at' => now()]);
    }
    static $reg = false;
    if (!$reg) { $reg = true; register_shutdown_function(fn() => webhook_flush(15)); }
}

/* ---------------- Status badge ---------------- */

function public_badge(string $code): void
{
    if (!rate_limit('badge:' . client_ip(), 600, 3600)) { http_response_code(429); exit; }
    $res = verify_lookup($code);
    [$label, $color] = ['valid' => ['Genuine', '#0b7a70'], 'revoked' => ['Revoked', '#b45309'], 'tampered' => ['Altered', '#b91c1c'], 'not_found' => ['Not found', '#6b7280']][$res['result']] ?? ['Unknown', '#6b7280'];
    $left = 'PaySlip.tech';
    $wl = 96; $wr = 18 + 7 * strlen($label);
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=60');
    header('Access-Control-Allow-Origin: *');
    $w = $wl + $wr;
    echo '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="22" role="img" aria-label="' . e($left . ': ' . $label) . '"><title>' . e($left . ': ' . $label) . '</title>'
        . '<rect width="' . $wl . '" height="22" rx="4" fill="#0b1f1c"/><rect x="' . ($wl - 4) . '" width="' . ($wr + 4) . '" height="22" rx="4" fill="' . $color . '"/><rect x="' . ($wl - 4) . '" width="8" height="22" fill="' . $color . '"/>'
        . '<g fill="#fff" font-family="Verdana,Geneva,sans-serif" font-size="11" text-anchor="middle"><text x="' . ($wl / 2) . '" y="15">' . e($left) . '</text><text x="' . ($wl + $wr / 2) . '" y="15" font-weight="bold">' . e($label) . '</text></g></svg>';
    exit;
}
