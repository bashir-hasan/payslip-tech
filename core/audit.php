<?php
declare(strict_types=1);

/**
 * AI payroll review with the company's OWN key (OpenAI, Anthropic or Google Gemini), and accounting journal export.
 * Only employee codes and amounts are sent to the AI provider. Names, bank and contact details never leave the server.
 */

function ai_providers(): array
{
    return [
        'openai' => ['name' => 'OpenAI', 'model' => 'gpt-4o-mini', 'host' => 'https://api.openai.com'],
        'anthropic' => ['name' => 'Anthropic (Claude)', 'model' => 'claude-3-5-haiku-latest', 'host' => 'https://api.anthropic.com'],
        'gemini' => ['name' => 'Google Gemini', 'model' => 'gemini-1.5-flash', 'host' => 'https://generativelanguage.googleapis.com'],
    ];
}

function ai_settings(array $c): ?array
{
    $a = json_decode((string)($c['audit_ai'] ?? ''), true);
    if (!is_array($a) || empty($a['key_enc']) || !isset(ai_providers()[$a['provider'] ?? ''])) return null;
    $a['key'] = decrypt_str($a['key_enc']);
    return $a['key'] ? $a : null;
}

/** Calls the chosen provider. Returns [text, error]. */
function ai_complete(array $cfg, string $system, string $user): array
{
    if (!function_exists('curl_init')) return ['', 'curl is not available on this server.'];
    $prov = ai_providers()[$cfg['provider']];
    $host = getenv('PST_AI_BASE') ?: $prov['host'];
    $model = $cfg['model'] ?: $prov['model'];
    $key = $cfg['key'];
    $headers = ['Content-Type: application/json'];
    if ($cfg['provider'] === 'openai') {
        $url = $host . '/v1/chat/completions';
        $headers[] = 'Authorization: Bearer ' . $key;
        $body = ['model' => $model, 'temperature' => 0.2, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]]];
    } elseif ($cfg['provider'] === 'anthropic') {
        $url = $host . '/v1/messages';
        $headers[] = 'x-api-key: ' . $key;
        $headers[] = 'anthropic-version: 2023-06-01';
        $body = ['model' => $model, 'max_tokens' => 700, 'temperature' => 0.2, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $user]]];
    } else {
        $url = $host . '/v1beta/models/' . rawurlencode($model) . ':generateContent';
        $headers[] = 'x-goog-api-key: ' . $key;
        $body = ['systemInstruction' => ['parts' => [['text' => $system]]], 'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]], 'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 700]];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body), CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($raw === false) return ['', 'Could not reach ' . $prov['name'] . ': ' . substr($cerr, 0, 120)];
    $j = json_decode((string)$raw, true);
    if ($code < 200 || $code >= 300) {
        $m = $j['error']['message'] ?? ($j['error'] ?? '');
        return ['', $prov['name'] . ' answered ' . $code . ': ' . substr(is_string($m) ? $m : 'request failed', 0, 200)];
    }
    $text = $cfg['provider'] === 'openai' ? ($j['choices'][0]['message']['content'] ?? '')
        : ($cfg['provider'] === 'anthropic' ? ($j['content'][0]['text'] ?? '') : ($j['candidates'][0]['content']['parts'][0]['text'] ?? ''));
    return trim((string)$text) === '' ? ['', 'The AI returned an empty answer.'] : [trim((string)$text), ''];
}

/** Extra rule checks that need no AI: shared bank accounts and a large swing in the run total. */
function audit_extra(array $c, array $run): array
{
    $out = [];
    $dups = db_all("SELECT e.account_no, GROUP_CONCAT(e.emp_code SEPARATOR ', ') AS codes, COUNT(*) AS n FROM payslips p JOIN employees e ON e.id = p.employee_id WHERE p.run_id = ? AND TRIM(COALESCE(e.account_no, '')) <> '' GROUP BY e.account_no HAVING n > 1", [$run['id']]);
    foreach ($dups as $d) $out[] = ['level' => 'warn', 'slip' => null, 'text' => sprintf(t('Employees %s share the same account number. Check this is not a duplicate or a payment diversion.'), $d['codes'])];
    $prev = db_one("SELECT id FROM payroll_runs WHERE company_id = ? AND status = 'finalized' AND period < ? ORDER BY period DESC LIMIT 1", [$c['id'], $run['period']]);
    if ($prev) {
        $a = (float)db_val('SELECT COALESCE(SUM(net), 0) FROM payslips WHERE run_id = ?', [$run['id']]);
        $b = (float)db_val('SELECT COALESCE(SUM(net), 0) FROM payslips WHERE run_id = ?', [$prev['id']]);
        if ($b > 0 && abs($a - $b) / $b >= 0.2) $out[] = ['level' => 'info', 'slip' => null, 'text' => sprintf(t('Total net pay is %s%% %s than last month (%s → %s).'), num(round(abs($a - $b) / $b * 100)), $a > $b ? t('higher') : t('lower'), money($b), money($a))];
    }
    return $out;
}

function payroll_ai_data(array $c, array $run): array
{
    $prevRun = db_one("SELECT id, period FROM payroll_runs WHERE company_id = ? AND status = 'finalized' AND period < ? ORDER BY period DESC LIMIT 1", [$c['id'], $run['period']]);
    $prev = [];
    if ($prevRun) foreach (db_all('SELECT employee_id, net FROM payslips WHERE run_id = ?', [$prevRun['id']]) as $p) $prev[(int)$p['employee_id']] = (float)$p['net'];
    $rows = [];
    foreach (db_all('SELECT p.net, p.gross, p.adjustments, e.id AS eid, e.emp_code, e.join_date, e.payment_method FROM payslips p JOIN employees e ON e.id = p.employee_id WHERE p.run_id = ? ORDER BY e.emp_code LIMIT 300', [$run['id']]) as $s) {
        $adj = json_decode((string)$s['adjustments'], true) ?: [];
        $rows[] = ['code' => $s['emp_code'], 'net' => (float)$s['net'], 'gross' => (float)$s['gross'], 'previous_net' => $prev[(int)$s['eid']] ?? null, 'bonus' => (float)($adj['bonus'] ?? 0), 'overtime' => (float)($adj['overtime'] ?? 0), 'unpaid_days' => (float)($adj['unpaid_days'] ?? 0), 'joined' => $s['join_date'], 'pay_method' => $s['payment_method']];
    }
    return ['period' => $run['period'], 'currency' => $c['currency'], 'previous_period' => $prevRun['period'] ?? null, 'employees' => $rows];
}

function payroll_ai_review(array $c, array $run, array $cfg): array
{
    $data = payroll_ai_data($c, $run);
    $system = 'You are a careful payroll reviewer for a small business. You get a draft monthly payroll as JSON with employee codes only. Find problems a human should check before payslips are issued: unusual jumps or drops versus previous_net, unusually large bonus or overtime, many unpaid days, new joiners with full pay, people missing, odd round numbers, and outliers in the group. Do not invent facts. Refer to employees only by their code. Answer in at most 8 short bullet points, most important first. If nothing looks wrong, say so in one sentence.';
    return ai_complete($cfg, $system, json_encode($data, JSON_UNESCAPED_UNICODE));
}

/* ---------------- Pages ---------------- */

function emp_ai_save(): void
{
    $c = my_company();
    if (is_demo_company($c)) { flash('info', t('Not available in the demo account.')); redirect('/app/developers'); }
    if (input('action') === 'remove') {
        db_update('companies', ['audit_ai' => null], 'id = ?', [$c['id']]);
        log_activity((int)$c['id'], 'Removed AI review key');
        flash('success', t('AI key removed.'));
        redirect('/app/developers#ai');
    }
    $prov = (string)input('provider');
    if (!isset(ai_providers()[$prov])) { flash('error', t('Choose a provider.')); redirect('/app/developers#ai'); }
    $old = json_decode((string)($c['audit_ai'] ?? ''), true) ?: [];
    $key = trim((string)input('api_key'));
    $enc = $key !== '' ? encrypt_str($key) : ($old['key_enc'] ?? '');
    if ($enc === '') { flash('error', t('Paste your API key.')); redirect('/app/developers#ai'); }
    $last4 = $key !== '' ? substr($key, -4) : ($old['last4'] ?? '');
    db_update('companies', ['audit_ai' => json_encode(['provider' => $prov, 'model' => mb_substr(trim((string)input('model')), 0, 60), 'key_enc' => $enc, 'last4' => $last4])], 'id = ?', [$c['id']]);
    log_activity((int)$c['id'], 'Saved AI review settings');
    flash('success', t('AI review is ready. Open a draft payroll and click "AI review".'));
    redirect('/app/developers#ai');
}

function emp_run_ai_review(string $id): void
{
    $c = my_company();
    $run = db_one('SELECT * FROM payroll_runs WHERE id = ? AND company_id = ?', [(int)$id, $c['id']]);
    if (!$run) abort(404);
    $cfg = ai_settings($c);
    if (!$cfg) { flash('error', t('Add your own AI key first, under Developers.')); redirect('/app/payroll/' . $run['id']); }
    if (!rate_limit('airev:' . $c['id'], 20, 3600)) { flash('error', t('Too many AI reviews this hour. Try again later.')); redirect('/app/payroll/' . $run['id']); }
    [$text, $err] = payroll_ai_review($c, $run, $cfg);
    $_SESSION['_ai_review'] = ['run' => (int)$run['id'], 'text' => $text, 'error' => $err];
    redirect('/app/payroll/' . $run['id']);
}

/** Double-entry journal for a finalised run, as CSV for QuickBooks, Xero, Zoho Books or a spreadsheet. */
function emp_run_journal(string $id): void
{
    $c = my_company();
    $run = db_one("SELECT * FROM payroll_runs WHERE id = ? AND company_id = ? AND status = 'finalized'", [(int)$id, $c['id']]);
    if (!$run) abort(404);
    $lbl = company_labels($c);
    $earn = [];
    $ded = [];
    $net = 0.0;
    foreach (db_all("SELECT breakdown, net FROM payslips WHERE run_id = ? AND status IN ('issued','revoked')", [$run['id']]) as $p) {
        $b = json_decode((string)$p['breakdown'], true) ?: [];
        foreach ($b['earnings'] ?? [] as $k => $v) $earn[$k] = ($earn[$k] ?? 0) + (float)$v;
        foreach ($b['deductions'] ?? [] as $k => $v) $ded[$k] = ($ded[$k] ?? 0) + (float)$v;
        $net += (float)$p['net'];
    }
    $name = fn($k) => (string)($lbl[$k] ?? ucfirst(str_replace('_', ' ', (string)$k)));
    $date = $run['pay_date'] ?: date('Y-m-t', strtotime($run['period'] . '-01'));
    $desc = 'Payroll ' . $run['period'] . ' ' . $c['name'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="journal-' . $run['period'] . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Reference', 'Account', 'Debit', 'Credit', 'Description', 'Currency']);
    $f = fn($v) => number_format(round($v, 2), 2, '.', '');
    $dr = 0.0; $cr = 0.0;
    foreach ($earn as $k => $v) { if ($v == 0) continue; fputcsv($out, [$date, 'PAY-' . $run['period'], 'Salary expense: ' . $name($k), $f($v), '', $desc, $c['currency']]); $dr += round($v, 2); }
    foreach ($ded as $k => $v) { if ($v == 0) continue; fputcsv($out, [$date, 'PAY-' . $run['period'], 'Payable: ' . $name($k), '', $f($v), $desc, $c['currency']]); $cr += round($v, 2); }
    fputcsv($out, [$date, 'PAY-' . $run['period'], 'Net salaries payable', '', $f($net), $desc, $c['currency']]); $cr += round($net, 2);
    if (abs($dr - $cr) >= 0.01) fputcsv($out, [$date, 'PAY-' . $run['period'], 'Rounding', $dr < $cr ? $f($cr - $dr) : '', $dr > $cr ? $f($dr - $cr) : '', $desc, $c['currency']]);
    fclose($out);
    exit;
}
