<?php
declare(strict_types=1);

/**
 * Messaging with the company's OWN keys: Twilio (SMS / WhatsApp) payslip delivery, Telegram approval, Slack notifications.
 * Secrets are stored encrypted. Messages never contain amounts, only the payslip verification link.
 */

function msg_settings(array $c): array
{
    $m = json_decode((string)($c['messaging'] ?? ''), true);
    return is_array($m) ? $m : [];
}

function msg_save(int $companyId, array $m): void
{
    db_update('companies', ['messaging' => json_encode($m, JSON_UNESCAPED_UNICODE)], 'id = ?', [$companyId]);
}

/** POST helper. $auth = [user, pass] for basic auth. Returns [httpCode, decodedJson|null, error]. */
function msg_http(string $url, array $body, string $type = 'json', ?array $auth = null): array
{
    if (!function_exists('curl_init')) return [0, null, 'curl is not available on this server.'];
    $ch = curl_init($url);
    $opts = [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false];
    if ($type === 'json') { $opts[CURLOPT_POSTFIELDS] = json_encode($body); $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json']; }
    else $opts[CURLOPT_POSTFIELDS] = http_build_query($body);
    if ($auth) $opts[CURLOPT_USERPWD] = $auth[0] . ':' . $auth[1];
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, is_string($raw) ? json_decode($raw, true) : null, $raw === false ? substr($err, 0, 150) : ''];
}

function msg_base(string $name, string $default): string
{
    return getenv('PST_MSG_BASE') ?: $default;
}

/* ---------------- Twilio ---------------- */

function twilio_send(array $tw, string $toDigits, string $text, bool $whatsapp): array
{
    $sid = (string)($tw['sid'] ?? '');
    $token = decrypt_str((string)($tw['token_enc'] ?? '')) ?? '';
    $from = $whatsapp ? (string)($tw['from_wa'] ?? '') : (string)($tw['from_sms'] ?? '');
    if ($sid === '' || $token === '' || $from === '') return [false, 'Twilio is not fully set up.'];
    $pre = $whatsapp ? 'whatsapp:' : '';
    [$code, $j, $err] = msg_http(msg_base('twilio', 'https://api.twilio.com') . '/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json', ['To' => $pre . '+' . $toDigits, 'From' => $pre . $from, 'Body' => $text], 'form', [$sid, $token]);
    if ($code >= 200 && $code < 300) return [true, ''];
    return [false, $err ?: ('Twilio answered ' . $code . ': ' . substr((string)($j['message'] ?? 'request failed'), 0, 120))];
}

/** Sends each employee their payslip link after payroll is finalised. Returns [sent, failed]. */
function msg_send_payslips(array $c, array $run): array
{
    $m = msg_settings($c);
    $tw = $m['twilio'] ?? null;
    if (!$tw || empty($m['auto_send'])) return [0, 0];
    $channel = $m['channel'] ?? 'whatsapp';
    $rows = db_all("SELECT p.code, e.name, e.phone FROM payslips p JOIN employees e ON e.id = p.employee_id WHERE p.run_id = ? AND p.status = 'issued' AND e.phone IS NOT NULL AND e.phone <> '' LIMIT 300", [$run['id']]);
    $sent = $failed = 0;
    $label = period_label($run['period'], 'en');
    foreach ($rows as $r) {
        $num = wa_number($r['phone'], (string)($c['country'] ?? 'US'));
        if ($num === '') { $failed++; continue; }
        $text = sprintf('Hi %s, your %s payslip from %s is ready. View, download and share it: %s', $r['name'], $label, $c['name'], verify_url($r['code']));
        $ok = false;
        foreach ($channel === 'both' ? [true, false] : [$channel === 'whatsapp'] as $wa) { [$ok2] = twilio_send($tw, $num, $text, $wa); $ok = $ok || $ok2; }
        $ok ? $sent++ : $failed++;
    }
    return [$sent, $failed];
}

/* ---------------- Slack and Telegram ---------------- */

function slack_post(array $c, string $text): void
{
    $url = decrypt_str((string)((msg_settings($c)['slack']['url_enc'] ?? ''))) ?? '';
    if ($url === '' || !webhook_url_ok($url)) return;
    msg_http($url, ['text' => $text]);
}

function telegram_api(string $token, string $method, array $body): array
{
    return msg_http(msg_base('telegram', 'https://api.telegram.org') . '/bot' . $token . '/' . $method, $body);
}

function telegram_cfg(array $c): ?array
{
    $t = msg_settings($c)['telegram'] ?? null;
    if (!$t || empty($t['token_enc']) || empty($t['chat_id'])) return null;
    $t['token'] = decrypt_str($t['token_enc']);
    return $t['token'] ? $t : null;
}

function telegram_sign(array $c, int $runId, string $action): string
{
    $t = msg_settings($c)['telegram'] ?? [];
    return substr(hash_hmac('sha256', $runId . ':' . $action . ':' . ($t['secret'] ?? ''), (string)cfg('app_key')), 0, 16);
}

/** Plain notification to the company's chat channels. */
function chat_notify(array $c, string $text, ?string $link = null): void
{
    $msg = $text . ($link ? "\n" . $link : '');
    slack_post($c, $msg);
    if ($t = telegram_cfg($c)) telegram_api($t['token'], 'sendMessage', ['chat_id' => $t['chat_id'], 'text' => $msg, 'disable_web_page_preview' => true]);
}

/** A payroll was sent for approval: ping chat, with Approve button on Telegram. */
function msg_request_approval(array $c, array $run): void
{
    $total = (float)db_val('SELECT COALESCE(SUM(net), 0) FROM payslips WHERE run_id = ?', [$run['id']]);
    $n = (int)db_val('SELECT COUNT(*) FROM payslips WHERE run_id = ?', [$run['id']]);
    $text = sprintf('%s payroll for %s is waiting for approval: %d payslips, total net pay %s.', period_label($run['period'], 'en'), $c['name'], $n, money($total, 'en'));
    $link = abs_url('/app/payroll/' . $run['id']);
    slack_post($c, $text . "\n" . $link);
    if ($t = telegram_cfg($c)) {
        telegram_api($t['token'], 'sendMessage', ['chat_id' => $t['chat_id'], 'text' => $text . "\nReview it first if you have not: " . $link, 'disable_web_page_preview' => true,
            'reply_markup' => ['inline_keyboard' => [[['text' => 'Approve and issue payslips', 'callback_data' => 'ap:' . $run['id'] . ':' . telegram_sign($c, (int)$run['id'], 'ap')], ['text' => 'Open in app', 'url' => $link]]]]]);
    }
}

/** After finalising: deliver payslips and tell the chat. Runs after the response is sent. */
function msg_after_finalize(array $c, array $run): void
{
    $m = msg_settings($c);
    if (!$m) return;
    register_shutdown_function(function () use ($c, $run) {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        [$sent, $failed] = msg_send_payslips($c, $run);
        if ($sent || $failed) log_activity((int)$c['id'], "Payslip messages: $sent sent, $failed failed");
        chat_notify($c, sprintf('%s payslips for %s are issued.', period_label($run['period'], 'en'), $c['name']) . ($sent ? " $sent sent by message." : ''));
    });
}

/** Telegram → us. Verified by secret header + configured chat. */
function telegram_webhook(string $companyId): void
{
    $c = db_one("SELECT * FROM companies WHERE id = ? AND status = 'active'", [(int)$companyId]);
    $t = $c ? telegram_cfg($c) : null;
    $hdr = (string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
    if (!$c || !$t || $hdr === '' || !hash_equals((string)($t['secret'] ?? ''), $hdr)) { http_response_code(403); exit; }
    $u = json_decode((string)file_get_contents('php://input'), true);
    $cb = $u['callback_query'] ?? null;
    if (!$cb) { http_response_code(200); exit; }
    $answer = fn(string $txt) => telegram_api($t['token'], 'answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => $txt, 'show_alert' => true]);
    if ((string)($cb['message']['chat']['id'] ?? '') !== (string)$t['chat_id']) { $answer('Not allowed from this chat.'); http_response_code(200); exit; }
    if (!preg_match('/^ap:(\d+):([a-f0-9]{16})$/', (string)($cb['data'] ?? ''), $m) || !hash_equals(telegram_sign($c, (int)$m[1], 'ap'), $m[2])) { $answer('This button is not valid.'); http_response_code(200); exit; }
    $run = db_one('SELECT * FROM payroll_runs WHERE id = ? AND company_id = ?', [(int)$m[1], $c['id']]);
    if (!$run || $run['status'] !== 'draft') { $answer('This payroll is already done.'); http_response_code(200); exit; }
    if (empty($run['submitted_at'])) { $answer('This payroll was pulled back from approval. Open it in the app.'); http_response_code(200); exit; }
    $n = payroll_finalize_run($c, $run);
    log_activity((int)$c['id'], 'Payroll ' . $run['period'] . ' approved from Telegram by ' . substr((string)($cb['from']['username'] ?? $cb['from']['id'] ?? '?'), 0, 40));
    $answer("Approved. $n payslips issued.");
    telegram_api($t['token'], 'editMessageReplyMarkup', ['chat_id' => $t['chat_id'], 'message_id' => $cb['message']['message_id'], 'reply_markup' => ['inline_keyboard' => []]]);
    http_response_code(200);
    exit;
}

/* ---------------- Settings page actions ---------------- */

function emp_msg_save(): void
{
    $c = my_company();
    if (is_demo_company($c)) { flash('info', t('Not available in the demo account.')); redirect('/app/developers#messaging'); }
    $m = msg_settings($c);
    $kind = (string)input('kind');
    if ($kind === 'twilio') {
        if (input('action') === 'remove') { unset($m['twilio']); $m['auto_send'] = false; }
        else {
            $old = $m['twilio'] ?? [];
            $tok = trim((string)input('token'));
            $m['twilio'] = ['sid' => mb_substr(trim((string)input('sid')), 0, 60), 'token_enc' => $tok !== '' ? encrypt_str($tok) : ($old['token_enc'] ?? ''), 'from_sms' => mb_substr(trim((string)input('from_sms')), 0, 30), 'from_wa' => mb_substr(trim((string)input('from_wa')), 0, 30)];
            $m['channel'] = in_array(input('channel'), ['sms', 'whatsapp', 'both'], true) ? (string)input('channel') : 'whatsapp';
            $m['auto_send'] = (bool)input('auto_send');
            if ($m['twilio']['token_enc'] === '' || $m['twilio']['sid'] === '') { flash('error', t('Enter your Twilio Account SID and Auth Token.')); redirect('/app/developers#messaging'); }
        }
        flash('success', t('Saved.'));
    } elseif ($kind === 'slack') {
        $url = trim((string)input('url'));
        if (input('action') === 'remove' || $url === '') unset($m['slack']);
        elseif (!str_starts_with($url, 'https://') || !webhook_url_ok($url)) { flash('error', t('Enter the https:// Slack incoming webhook address.')); redirect('/app/developers#messaging'); }
        else $m['slack'] = ['url_enc' => encrypt_str($url)];
        flash('success', t('Saved.'));
    } elseif ($kind === 'telegram') {
        $old = $m['telegram'] ?? [];
        if (input('action') === 'remove') {
            if ($t = telegram_cfg($c)) telegram_api($t['token'], 'deleteWebhook', []);
            unset($m['telegram']);
            flash('success', t('Saved.'));
        } else {
            $tok = trim((string)input('token'));
            $enc = $tok !== '' ? encrypt_str($tok) : ($old['token_enc'] ?? '');
            $chat = trim((string)input('chat_id'));
            if ($enc === '' || $chat === '' || !preg_match('/^-?\d{4,20}$/', $chat)) { flash('error', t('Enter the bot token and the numeric chat ID.')); redirect('/app/developers#messaging'); }
            $secret = $old['secret'] ?? bin2hex(random_bytes(24));
            $m['telegram'] = ['token_enc' => $enc, 'chat_id' => $chat, 'secret' => $secret];
            $plain = decrypt_str($enc) ?? '';
            [$code, $j, $err] = telegram_api($plain, 'setWebhook', ['url' => abs_url('/hooks/telegram/' . $c['id']), 'secret_token' => $secret, 'allowed_updates' => ['callback_query']]);
            if ($code !== 200 || empty($j['ok'])) { flash('error', t('Telegram did not accept the bot token or the webhook. Check the token and that your site uses https.') . ($err ? ' ' . $err : '')); redirect('/app/developers#messaging'); }
            flash('success', t('Telegram is connected. When a payroll is sent for approval, the approvers get a message with an Approve button.'));
        }
    }
    msg_save((int)$c['id'], $m);
    log_activity((int)$c['id'], 'Changed messaging settings (' . $kind . ')');
    redirect('/app/developers#messaging');
}

function emp_msg_test(): void
{
    $c = my_company();
    chat_notify($c, 'Test message from PaySlip.tech. Chat notifications are working for ' . $c['name'] . '.');
    $m = msg_settings($c);
    if (!empty($m['twilio']) && ($u = current_user()) && ($ph = db_val("SELECT phone FROM employees WHERE company_id = ? AND email = ? AND phone <> '' LIMIT 1", [$c['id'], $u['email']]))) {
        [$ok, $err] = twilio_send($m['twilio'], wa_number($ph, (string)($c['country'] ?? 'US')), 'PaySlip.tech test message.', ($m['channel'] ?? 'whatsapp') !== 'sms');
        flash($ok ? 'success' : 'error', $ok ? t('Test message sent.') : ($err ?: t('Could not send.')));
    } else flash('success', t('Test sent to your chat channels. To test Twilio, send a payroll to an employee who has a phone number.'));
    redirect('/app/developers#messaging');
}
