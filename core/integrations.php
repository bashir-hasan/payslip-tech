<?php
declare(strict_types=1);

/**
 * Company API keys, read-only company API, signed outgoing webhooks and the consent-based income API.
 * Keys are shown once and stored as SHA-256 hashes. Webhook secrets are stored encrypted.
 */

const WEBHOOK_EVENTS = ['payroll.finalized', 'payslip.issued', 'payslip.revoked', 'payslip.verified'];

/* ---------------- API keys ---------------- */

function api_key_create(int $companyId, string $name, ?int $userId, string $scope = 'read'): string
{
    $key = 'psk_' . bin2hex(random_bytes(20));
    db_insert('api_keys', [
        'company_id' => $companyId, 'name' => mb_substr(trim($name) ?: 'API key', 0, 80), 'prefix' => substr($key, 0, 12),
        'key_hash' => hash('sha256', $key), 'scope' => isset(KEY_SCOPES[$scope]) ? $scope : 'read', 'created_by' => $userId, 'created_at' => now(),
    ]);
    return $key;
}

function api_company_auth(string $need = 'read'): array
{
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $key = preg_match('/^Bearer\s+(psk_[a-f0-9]{40})$/i', $h, $m) ? $m[1] : (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
    if (!preg_match('/^psk_[a-f0-9]{40}$/', $key)) {
        header('WWW-Authenticate: Bearer realm="PaySlip.tech"');
        problem_out(401, 'Unauthorized', 'Send your API key as "Authorization: Bearer psk_...". Create one in the app under Developers.');
    }
    $k = db_one('SELECT * FROM api_keys WHERE key_hash = ? AND revoked_at IS NULL', [hash('sha256', $key)]);
    $c = $k ? db_one("SELECT * FROM companies WHERE id = ? AND status = 'active'", [$k['company_id']]) : null;
    if (!$k || !$c) problem_out(401, 'Unauthorized', 'This API key is not valid or was revoked.');
    $have = isset(KEY_SCOPES[$k['scope'] ?? 'read']) ? $k['scope'] : 'read';
    $GLOBALS['_api_scope'] = $have;
    if (KEY_SCOPES[$have] < KEY_SCOPES[$need]) problem_out(403, 'Forbidden', 'This API key has "' . $have . '" access, and this call needs "' . $need . '". Create a key with more access under Developers.');
    if (!rate_limit('apikey:' . $k['id'], 600, 3600)) {
        header('Retry-After: 3600');
        problem_out(429, 'Too many requests', 'The limit is 600 requests per hour per API key.');
    }
    db_update('api_keys', ['last_used_at' => now()], 'id = ?', [$k['id']]);
    return $c;
}

function api_page(): array
{
    $page = max(1, (int)input('page', '1'));
    $per = max(1, min(200, (int)input('per_page', '50')));
    return [$per, ($page - 1) * $per, $page];
}

function api_company_employees(): void
{
    $c = api_company_auth();
    [$per, $off, $page] = api_page();
    $rows = db_all('SELECT id, emp_code, name, designation, department, email, phone, join_date, status FROM employees WHERE company_id = ? ORDER BY id LIMIT ' . $per . ' OFFSET ' . $off, [$c['id']]);
    json_out(['ok' => true, 'page' => $page, 'per_page' => $per, 'data' => $rows]);
}

function api_company_runs(): void
{
    $c = api_company_auth();
    $rows = db_all('SELECT r.id, r.period, r.pay_date, r.status, r.finalized_at, (SELECT COUNT(*) FROM payslips p WHERE p.run_id = r.id) AS payslips FROM payroll_runs r WHERE r.company_id = ? ORDER BY r.period DESC LIMIT 60', [$c['id']]);
    json_out(['ok' => true, 'data' => $rows]);
}

function api_company_payslips(): void
{
    $c = api_company_auth();
    [$per, $off, $page] = api_page();
    $where = "p.company_id = ? AND p.status IN ('issued','revoked')";
    $args = [$c['id']];
    if (preg_match('/^\d{4}-\d{2}$/', (string)input('period'))) { $where .= ' AND r.period = ?'; $args[] = (string)input('period'); }
    if (in_array(input('status'), ['issued', 'revoked'], true)) { $where .= ' AND p.status = ?'; $args[] = (string)input('status'); }
    $rows = db_all("SELECT p.code, p.status, p.gross, p.net, p.issued_at, r.period, e.id AS employee_id, e.emp_code, e.name FROM payslips p JOIN payroll_runs r ON r.id = p.run_id JOIN employees e ON e.id = p.employee_id WHERE $where ORDER BY p.id DESC LIMIT $per OFFSET $off", $args);
    foreach ($rows as &$r) { $r['gross'] = (float)$r['gross']; $r['net'] = (float)$r['net']; $r['currency'] = $c['currency']; $r['verify_url'] = verify_url($r['code']); }
    json_out(['ok' => true, 'page' => $page, 'per_page' => $per, 'data' => $rows]);
}

/* ---------------- Consent-based income API (employee's proof-of-income link) ---------------- */

function api_income(string $token): void
{
    if (!rate_limit('income:' . client_ip(), 120, 3600)) {
        header('Retry-After: 3600');
        problem_out(429, 'Too many requests', 'The limit is 120 requests per hour per IP address.');
    }
    $s = share_by_token($token);
    $state = $s ? share_state($s) : 'missing';
    if ($state !== 'active') problem_out($state === 'missing' ? 404 : 410, $state === 'missing' ? 'Link not found' : 'Link no longer active', 'The employee created this link and can switch it off at any time. State: ' . $state . '.', ['ok' => false, 'state' => $state]);
    $e = db_one('SELECT e.name, e.emp_code, e.designation, e.join_date, e.status, c.name AS company_name, c.id AS cid, c.currency FROM employees e JOIN companies c ON c.id = e.company_id WHERE e.id = ?', [$s['employee_id']]);
    $mode = $s['items']['mode'] ?? 'full';
    $months = [];
    $nets = [];
    foreach ($s['items']['payslips'] ?? [] as $pid) {
        $code = db_val('SELECT code FROM payslips WHERE id = ? AND employee_id = ?', [(int)$pid, $s['employee_id']]);
        if (!$code) continue;
        $r = verify_lookup((string)$code);
        log_verification($r, 'income_api', 'income_api');
        $m = ['code' => $r['code'], 'result' => $r['result'], 'period' => $r['payslip']['period'] ?? null];
        if ($r['result'] === 'valid') { $nets[] = (float)$r['payslip']['net']; if ($mode === 'full') $m['net'] = (float)$r['payslip']['net']; }
        $months[] = $m;
    }
    $tr = company_trust((int)$e['cid']);
    $out = [
        'ok' => true, 'checked_at' => date('c'), 'consent' => ['mode' => $mode, 'expires_at' => date('c', strtotime($s['expires_at'])), 'prepared_for' => $s['label'] ?: null],
        'employer' => $e['company_name'], 'employee' => ['name' => $e['name'], 'employee_id' => $e['emp_code'], 'designation' => $e['designation'], 'currently_employed' => $e['status'] === 'active'],
        'employer_trust' => ['level' => $tr['level'], 'domain' => $tr['domain'], 'business_checked' => $tr['checks']['business'], 'payroll_months' => $tr['runs']],
        'months_checked' => count($months), 'months_valid' => count($nets), 'all_valid' => count($months) > 0 && count($nets) === count($months), 'months' => $months,
    ];
    if ($mode === 'full' && $nets) $out['income'] = ['currency' => $e['currency'], 'average_net' => round(array_sum($nets) / count($nets), 2), 'lowest_net' => min($nets)];
    if ($mode === 'threshold') { $thr = (float)($s['items']['threshold'] ?? 0); $out['income'] = ['currency' => $e['currency'], 'threshold' => $thr, 'meets_threshold' => $nets && min($nets) >= $thr]; }
    json_out($out);
}

/* ---------------- Webhooks ---------------- */

function webhook_url_ok(string $url, ?string &$ip = null): bool
{
    $p = parse_url($url);
    if (!$p || empty($p['host']) || !in_array($p['scheme'] ?? '', ['https', 'http'], true) || isset($p['user'])) return false;
    $local = getenv('PST_ALLOW_LOCAL_WEBHOOKS') === '1';
    if (($p['scheme'] ?? '') !== 'https' && !$local) return false;
    $ips = filter_var($p['host'], FILTER_VALIDATE_IP) ? [$p['host']] : (gethostbynamel($p['host']) ?: []);
    if (!$ips) return false;
    foreach ($ips as $i) {
        if (!$local && !filter_var($i, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
    }
    $ip = $ips[0];
    return true;
}

function webhook_emit(int $companyId, string $event, array $data): void
{
    if (!in_array($event, WEBHOOK_EVENTS, true)) return;
    $hooks = db_all('SELECT * FROM webhooks WHERE company_id = ? AND active = 1', [$companyId]);
    if (!$hooks) return;
    foreach ($hooks as $h) {
        if (!in_array($event, explode(',', (string)$h['events']), true)) continue;
        $id = bin2hex(random_bytes(12));
        $payload = json_encode(['id' => 'evt_' . $id, 'type' => $event, 'created_at' => date('c'), 'data' => $data], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        db_insert('webhook_deliveries', ['webhook_id' => $h['id'], 'company_id' => $companyId, 'event' => $event, 'event_id' => 'evt_' . $id, 'payload' => $payload, 'attempts' => 0, 'status' => 'pending', 'next_attempt_at' => now(), 'created_at' => now()]);
    }
    static $registered = false;
    if (!$registered) { $registered = true; register_shutdown_function(fn() => webhook_flush(15)); }
}

function webhook_sign(string $secret, int $ts, string $body): string
{
    return hash_hmac('sha256', $ts . '.' . $body, $secret);
}

/** Attempts delivery of pending events. Returns [delivered, failed]. */
function webhook_flush(int $limit = 20): array
{
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    $rows = db_all("SELECT d.*, w.url, w.secret_enc FROM webhook_deliveries d JOIN webhooks w ON w.id = d.webhook_id WHERE d.webhook_id > 0 AND d.status = 'pending' AND d.next_attempt_at <= ? AND w.active = 1 ORDER BY d.id LIMIT " . (int)$limit, [now()]);
    $rows = array_merge($rows, db_all("SELECT d.*, w.url, w.secret_enc FROM webhook_deliveries d JOIN watches w ON w.id = -d.webhook_id WHERE d.webhook_id < 0 AND d.status = 'pending' AND d.next_attempt_at <= ? ORDER BY d.id LIMIT " . (int)$limit, [now()]));
    $ok = $bad = 0;
    foreach ($rows as $d) webhook_deliver($d) ? $ok++ : $bad++;
    return [$ok, $bad];
}

function webhook_deliver(array $d): bool
{
    $secret = decrypt_str($d['secret_enc']) ?? '';
    $ip = null;
    $code = 0;
    $err = '';
    if (!webhook_url_ok($d['url'], $ip)) {
        $err = 'URL is not allowed (must be public https).';
    } elseif (!function_exists('curl_init')) {
        $err = 'curl is not available on this server.';
    } else {
        $ts = time();
        $host = parse_url($d['url'], PHP_URL_HOST);
        $port = parse_url($d['url'], PHP_URL_PORT) ?: (parse_url($d['url'], PHP_URL_SCHEME) === 'https' ? 443 : 80);
        $ch = curl_init($d['url']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $d['payload'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ip],
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | (getenv('PST_ALLOW_LOCAL_WEBHOOKS') === '1' ? CURLPROTO_HTTP : 0),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'User-Agent: PaySlip.tech-Webhooks/1', 'X-PaySlip-Event: ' . $d['event'], 'X-PaySlip-Delivery: ' . $d['event_id'], 'X-PaySlip-Signature: t=' . $ts . ',v1=' . webhook_sign($secret, $ts, $d['payload'])],
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($body === false) $err = substr(curl_error($ch), 0, 200);
        curl_close($ch);
    }
    $success = $code >= 200 && $code < 300;
    $attempts = (int)$d['attempts'] + 1;
    $upd = ['attempts' => $attempts, 'last_code' => $code ?: null, 'last_error' => $success ? null : ($err ?: 'HTTP ' . $code)];
    if ($success) { $upd += ['status' => 'delivered', 'delivered_at' => now()]; }
    elseif ($attempts >= 6) { $upd['status'] = 'failed'; }
    else { $upd['next_attempt_at'] = date('Y-m-d H:i:s', time() + (int)(300 * (4 ** ($attempts - 1)))); }
    db_update('webhook_deliveries', $upd, 'id = ?', [$d['id']]);
    return $success;
}

/** Cron: retry due deliveries, trim old rows. */
function run_webhooks(): array
{
    [$ok, $bad] = webhook_flush(100);
    db_exec('DELETE FROM webhook_deliveries WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-30 days'))]);
    return $ok + $bad ? ["Webhooks: $ok delivered, $bad failed/retrying"] : [];
}

/* ---------------- Employer page (owner) ---------------- */

function emp_developers(): void
{
    $c = my_company();
    $new = $_SESSION['_new_secret'] ?? null;
    unset($_SESSION['_new_secret']);
    render('app/developers', [
        'title' => t('Developers'), 'nav' => 'developers', 'c' => $c,
        'keys' => db_all('SELECT * FROM api_keys WHERE company_id = ? ORDER BY id DESC', [$c['id']]),
        'hooks' => db_all('SELECT * FROM webhooks WHERE company_id = ? ORDER BY id DESC', [$c['id']]),
        'deliveries' => db_all('SELECT d.*, w.url FROM webhook_deliveries d JOIN webhooks w ON w.id = d.webhook_id WHERE d.company_id = ? ORDER BY d.id DESC LIMIT 15', [$c['id']]),
        'new' => $new, 'demo' => is_demo_company($c),
    ], 'app');
}

function emp_key_create(): void
{
    $c = my_company();
    if (is_demo_company($c)) { flash('info', t('Not available in the demo account.')); redirect('/app/developers'); }
    if ((int)db_val('SELECT COUNT(*) FROM api_keys WHERE company_id = ? AND revoked_at IS NULL', [$c['id']]) >= 5) { flash('error', t('You can have up to 5 active API keys.')); redirect('/app/developers'); }
    $key = api_key_create((int)$c['id'], (string)input('name'), current_user()['id'] ?? null, (string)input('scope', 'read'));
    log_activity((int)$c['id'], 'Created an API key');
    $_SESSION['_new_secret'] = ['type' => 'key', 'value' => $key];
    redirect('/app/developers');
}

function emp_key_revoke(string $id): void
{
    $c = my_company();
    db_update('api_keys', ['revoked_at' => now()], 'id = ? AND company_id = ?', [(int)$id, $c['id']]);
    log_activity((int)$c['id'], 'Revoked an API key');
    flash('success', t('API key revoked.'));
    redirect('/app/developers');
}

function emp_hook_create(): void
{
    $c = my_company();
    if (is_demo_company($c)) { flash('info', t('Not available in the demo account.')); redirect('/app/developers'); }
    $url = trim((string)input('url'));
    if (!webhook_url_ok($url)) { flash('error', t('Enter a public https:// address that our servers can reach.')); redirect('/app/developers'); }
    if ((int)db_val('SELECT COUNT(*) FROM webhooks WHERE company_id = ?', [$c['id']]) >= 5) { flash('error', t('You can have up to 5 webhooks.')); redirect('/app/developers'); }
    $ev = array_values(array_intersect(WEBHOOK_EVENTS, (array)($_POST['events'] ?? [])));
    if (!$ev) $ev = WEBHOOK_EVENTS;
    $secret = 'whsec_' . bin2hex(random_bytes(24));
    db_insert('webhooks', ['company_id' => $c['id'], 'url' => mb_substr($url, 0, 500), 'secret_enc' => encrypt_str($secret), 'events' => implode(',', $ev), 'active' => 1, 'created_at' => now()]);
    log_activity((int)$c['id'], 'Added a webhook');
    $_SESSION['_new_secret'] = ['type' => 'hook', 'value' => $secret];
    redirect('/app/developers');
}

function emp_hook_delete(string $id): void
{
    $c = my_company();
    db_exec('DELETE FROM webhook_deliveries WHERE webhook_id = ? AND company_id = ?', [(int)$id, $c['id']]);
    db_exec('DELETE FROM webhooks WHERE id = ? AND company_id = ?', [(int)$id, $c['id']]);
    flash('success', t('Webhook deleted.'));
    redirect('/app/developers');
}

function emp_hook_test(string $id): void
{
    $c = my_company();
    $h = db_one('SELECT * FROM webhooks WHERE id = ? AND company_id = ?', [(int)$id, $c['id']]);
    if (!$h) abort(404);
    $evId = 'evt_' . bin2hex(random_bytes(12));
    $payload = json_encode(['id' => $evId, 'type' => 'ping', 'created_at' => date('c'), 'data' => ['message' => 'Test event from PaySlip.tech']], JSON_UNESCAPED_SLASHES);
    $did = db_insert('webhook_deliveries', ['webhook_id' => $h['id'], 'company_id' => $c['id'], 'event' => 'ping', 'event_id' => $evId, 'payload' => $payload, 'attempts' => 0, 'status' => 'pending', 'next_attempt_at' => now(), 'created_at' => now()]);
    $d = db_one('SELECT d.*, w.url, w.secret_enc FROM webhook_deliveries d JOIN webhooks w ON w.id = d.webhook_id WHERE d.id = ?', [$did]);
    $ok = webhook_deliver($d);
    flash($ok ? 'success' : 'error', $ok ? t('Test event delivered.') : t('Test event failed. See the delivery list below.'));
    redirect('/app/developers');
}
