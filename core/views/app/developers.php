<div class="page-head"><div><h1><?= e(t('Developers')) ?></h1><p><?= e(t('Connect PaySlip.tech to your own tools with API keys and webhooks. Works with Zapier, Make, n8n or your own code.')) ?></p></div></div>
<?php if ($demo): ?><div class="alert alert-info"><?= icon('lock') ?><div><?= e(t('Not available in the demo account.')) ?></div></div><?php endif; ?>

<?php if ($new): ?>
<div class="alert alert-success" style="align-items:flex-start"><?= icon('check') ?><div style="min-width:0">
  <b><?= e($new['type'] === 'key' ? t('Your new API key. Copy it now; it is shown only once.') : t('Your webhook signing secret. Copy it now; it is shown only once.')) ?></b>
  <div class="mono" style="margin-top:8px;word-break:break-all;background:var(--card);border:1px solid var(--line);border-radius:10px;padding:10px"><?= e($new['value']) ?></div>
</div></div>
<?php endif; ?>

<div class="card" style="margin-bottom:18px"><div class="card-body">
  <div class="fieldset-title"><?= icon('shield', 16) ?> <?= e(t('API keys')) ?></div>
  <p class="small muted"><?= e(t('Each key works for this company only. Read keys list employees, payroll runs and payslips. Write keys can also add employees, start a draft payroll and manage webhooks. Full keys can finalise payroll, which issues payslips. Keep keys secret. Limit: 600 requests per hour per key.')) ?></p>
  <form method="post" action="<?= e(url('/app/developers/key')) ?>" class="row" style="gap:10px;flex-wrap:wrap;margin-bottom:14px">
    <?= csrf_field() ?>
    <input class="input" name="name" placeholder="<?= e(t('Key name, for example Zapier')) ?>" style="max-width:240px" maxlength="80">
    <select class="select" name="scope" style="max-width:300px" aria-label="<?= e(t('Access')) ?>"><option value="read"><?= e(t('Read only')) ?></option><option value="write"><?= e(t('Read + add employees and draft payroll')) ?></option><option value="payroll"><?= e(t('Full: also finalise payroll')) ?></option></select>
    <button class="btn btn-primary" <?= $demo ? 'disabled' : '' ?>><?= icon('plus', 16) ?> <?= e(t('Create key')) ?></button>
  </form>
  <?php if ($keys): ?>
  <div class="table-wrap"><table class="table stack-m"><thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('Key')) ?></th><th><?= e(t('Access')) ?></th><th><?= e(t('Last used')) ?></th><th></th></tr></thead><tbody>
    <?php foreach ($keys as $k): ?>
      <tr><td><?= e($k['name']) ?></td><td class="mono"><?= e($k['prefix']) ?>…</td><td><?= e($k['scope'] ?? 'read') ?></td>
        <td><?= $k['revoked_at'] ? '<span class="badge">' . e(t('Revoked')) . '</span>' : e($k['last_used_at'] ? date_fmt($k['last_used_at']) : t('Never')) ?></td>
        <td class="num"><?php if (!$k['revoked_at']): ?><form method="post" action="<?= e(url('/app/developers/key/' . $k['id'] . '/revoke')) ?>" onsubmit="return confirm('<?= e(t('Revoke this key?')) ?>')"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Revoke')) ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
  <details style="margin-top:14px"><summary class="small"><b><?= e(t('Example requests')) ?></b></summary>
<pre class="code" style="overflow:auto"><code>curl -H "Authorization: Bearer psk_YOUR_KEY" <?= e(site_origin()) ?>/api/v1/company/employees
curl -H "Authorization: Bearer psk_YOUR_KEY" "<?= e(site_origin()) ?>/api/v1/company/payslips?period=<?= e(date('Y-m')) ?>"
curl -H "Authorization: Bearer psk_YOUR_KEY" <?= e(site_origin()) ?>/api/v1/company/runs
# write keys
curl -X POST -H "Authorization: Bearer psk_YOUR_KEY" -d '{"emp_code":"E-9","name":"Rina Akter","basic":30000}' <?= e(site_origin()) ?>/api/v1/company/employees
curl -X POST -H "Authorization: Bearer psk_YOUR_KEY" -d '{"period":"<?= e(date('Y-m')) ?>"}' <?= e(site_origin()) ?>/api/v1/company/runs</code></pre>
  </details>
</div></div>

<div class="card" style="margin-bottom:18px"><div class="card-body">
  <div class="fieldset-title"><?= icon('send', 16) ?> <?= e(t('Webhooks')) ?></div>
  <p class="small muted"><?= e(t('We send a signed JSON POST to your address when something happens. Failed deliveries are retried up to 6 times.')) ?></p>
  <form method="post" action="<?= e(url('/app/developers/hook')) ?>" style="margin-bottom:14px">
    <?= csrf_field() ?>
    <div class="field"><label class="label"><?= e(t('Endpoint address')) ?></label><input class="input mono" name="url" placeholder="https://example.com/payslip-webhook" required></div>
    <div class="row" style="gap:14px;flex-wrap:wrap;margin-bottom:12px"><?php foreach (WEBHOOK_EVENTS as $ev): ?><label class="check small"><input type="checkbox" name="events[]" value="<?= e($ev) ?>" checked> <span class="mono"><?= e($ev) ?></span></label><?php endforeach; ?></div>
    <button class="btn btn-primary" <?= $demo ? 'disabled' : '' ?>><?= icon('plus', 16) ?> <?= e(t('Add webhook')) ?></button>
  </form>
  <?php foreach ($hooks as $h): ?>
    <div class="row" style="gap:10px;padding:10px 0;border-top:1px solid var(--line);align-items:center;flex-wrap:wrap">
      <div style="flex:1;min-width:220px"><div class="mono" style="word-break:break-all"><?= e($h['url']) ?></div><div class="small muted"><?= e(str_replace(',', ' · ', $h['events'])) ?></div></div>
      <form method="post" action="<?= e(url('/app/developers/hook/' . $h['id'] . '/test')) ?>"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Send test')) ?></button></form>
      <form method="post" action="<?= e(url('/app/developers/hook/' . $h['id'] . '/delete')) ?>" onsubmit="return confirm('<?= e(t('Delete this webhook?')) ?>')"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Delete')) ?></button></form>
    </div>
  <?php endforeach; ?>
  <details style="margin-top:14px"><summary class="small"><b><?= e(t('Verify the signature')) ?></b></summary>
    <p class="small muted"><?= e(t('Each request has the header X-PaySlip-Signature: t=TIMESTAMP,v1=HEX. Compute HMAC-SHA256 of "TIMESTAMP.BODY" with your signing secret and compare. Reject timestamps older than 5 minutes.')) ?></p>
<pre class="code" style="overflow:auto"><code>$expected = hash_hmac('sha256', $t . '.' . $rawBody, $secret);
hash_equals($expected, $v1);</code></pre>
  </details>
  <?php if ($deliveries): ?>
  <div class="table-wrap" style="margin-top:14px"><table class="table stack-m"><thead><tr><th><?= e(t('Event')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('When')) ?></th></tr></thead><tbody>
    <?php foreach ($deliveries as $d): ?><tr><td class="mono"><?= e($d['event']) ?></td><td><?= e($d['status']) ?><?= $d['last_error'] ? ' · ' . e($d['last_error']) : '' ?><?= $d['last_code'] ? ' · ' . (int)$d['last_code'] : '' ?></td><td><?= e(date_fmt($d['created_at'])) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
</div></div>

<?php $am = acct_map($c); ?>
<div class="card" id="accounting" style="margin-bottom:18px"><div class="card-body">
  <div class="fieldset-title"><?= icon('file', 16) ?> <?= e(t('Accounting export settings')) ?></div>
  <p class="small muted"><?= e(t('Used by the QuickBooks and Xero journal files on each finalised payroll. Enter the account names (QuickBooks) or account codes (Xero) exactly as they exist in your books. These are import files, not a live connection: you upload them yourself.')) ?></p>
  <form method="post" action="<?= e(url('/app/developers/acct')) ?>"><?= csrf_field() ?>
    <div class="form-grid">
      <div class="field"><label class="label"><?= e(t('Salary expense account')) ?></label><input class="input" name="acct_expense" value="<?= e($am['expense'] ?? '') ?>" placeholder="Salaries and wages / 477"></div>
      <div class="field"><label class="label"><?= e(t('Net pay payable account')) ?></label><input class="input" name="acct_payable" value="<?= e($am['payable'] ?? '') ?>" placeholder="Net salaries payable / 804"></div>
      <div class="field"><label class="label"><?= e(t('Deductions liability account')) ?></label><input class="input" name="acct_deductions" value="<?= e($am['deductions'] ?? '') ?>" placeholder="Payroll liabilities / 820"></div>
      <div class="field"><label class="label"><?= e(t('Xero tax rate name')) ?></label><input class="input" name="acct_tax_rate" value="<?= e($am['tax_rate'] ?? '') ?>" placeholder="Tax Exempt"></div>
    </div>
    <button class="btn btn-primary" style="margin-top:10px" <?= $demo ? 'disabled' : '' ?>><?= e(t('Save')) ?></button>
  </form>
</div></div>

<?php $mg = msg_settings($c); $tw = $mg['twilio'] ?? []; $tg = $mg['telegram'] ?? []; ?>
<div class="card" id="messaging" style="margin-bottom:18px"><div class="card-body">
  <div class="fieldset-title"><?= icon('send', 16) ?> <?= e(t('Messaging (your own accounts)')) ?></div>
  <p class="small muted"><?= e(t('Deliver payslips by WhatsApp or SMS, and approve payroll from chat. You use your own Twilio, Telegram or Slack account, so you pay them directly. Messages contain a link to the payslip, never amounts.')) ?></p>

  <h3 style="margin:14px 0 6px"><?= e(t('WhatsApp / SMS with Twilio')) ?></h3>
  <form method="post" action="<?= e(url('/app/developers/msg')) ?>">
    <?= csrf_field() ?><input type="hidden" name="kind" value="twilio">
    <div class="form-grid">
      <div class="field"><label class="label"><?= e(t('Account SID')) ?></label><input class="input mono" name="sid" value="<?= e($tw['sid'] ?? '') ?>" placeholder="AC…"></div>
      <div class="field"><label class="label"><?= e(t('Auth token')) ?></label><input class="input mono" type="password" name="token" autocomplete="off" placeholder="<?= !empty($tw['token_enc']) ? '••••••••' : '' ?>"></div>
      <div class="field"><label class="label"><?= e(t('WhatsApp sender number')) ?></label><input class="input mono" name="from_wa" value="<?= e($tw['from_wa'] ?? '') ?>" placeholder="+14155238886"></div>
      <div class="field"><label class="label"><?= e(t('SMS sender number')) ?></label><input class="input mono" name="from_sms" value="<?= e($tw['from_sms'] ?? '') ?>" placeholder="+1…"></div>
      <div class="field"><label class="label"><?= e(t('Send by')) ?></label><select class="select" name="channel"><?php foreach (['whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'both' => 'Both'] as $k => $v): ?><option value="<?= e($k) ?>" <?= ($mg['channel'] ?? 'whatsapp') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
      <label class="check" style="align-self:end"><input type="checkbox" name="auto_send" value="1" <?= !empty($mg['auto_send']) ? 'checked' : '' ?>> <span><?= e(t('Send every employee their payslip link when payroll is finalised')) ?></span></label>
    </div>
    <div class="row" style="gap:10px;margin-top:10px"><button class="btn btn-primary" <?= $demo ? 'disabled' : '' ?>><?= e(t('Save')) ?></button><?php if ($tw): ?><button class="btn btn-light" name="action" value="remove" formnovalidate><?= e(t('Remove')) ?></button><?php endif; ?></div>
  </form>

  <h3 style="margin:22px 0 6px"><?= e(t('Approve payroll from Telegram')) ?></h3>
  <p class="small muted"><?= e(t('Create a bot with @BotFather, add it to a private chat or group of the people who approve payroll, and paste the token and the chat ID. Anyone in that chat can press the Approve button, so keep it private.')) ?></p>
  <form method="post" action="<?= e(url('/app/developers/msg')) ?>">
    <?= csrf_field() ?><input type="hidden" name="kind" value="telegram">
    <div class="form-grid">
      <div class="field"><label class="label"><?= e(t('Bot token')) ?></label><input class="input mono" type="password" name="token" autocomplete="off" placeholder="<?= !empty($tg['token_enc']) ? '••••••••' : '123456:ABC…' ?>"></div>
      <div class="field"><label class="label"><?= e(t('Chat ID')) ?></label><input class="input mono" name="chat_id" value="<?= e($tg['chat_id'] ?? '') ?>" placeholder="-1001234567890"></div>
    </div>
    <div class="row" style="gap:10px;margin-top:10px"><button class="btn btn-primary" <?= $demo ? 'disabled' : '' ?>><?= e(t('Connect')) ?></button><?php if ($tg): ?><button class="btn btn-light" name="action" value="remove" formnovalidate><?= e(t('Disconnect')) ?></button><span class="badge badge-success"><?= e(t('Connected')) ?></span><?php endif; ?></div>
  </form>

  <h3 style="margin:22px 0 6px"><?= e(t('Slack notifications')) ?></h3>
  <form method="post" action="<?= e(url('/app/developers/msg')) ?>">
    <?= csrf_field() ?><input type="hidden" name="kind" value="slack">
    <div class="field"><label class="label"><?= e(t('Incoming webhook address')) ?></label><input class="input mono" type="password" name="url" autocomplete="off" placeholder="<?= !empty($mg['slack']) ? '••••••••' : 'https://hooks.slack.com/services/…' ?>"></div>
    <div class="row" style="gap:10px;margin-top:10px"><button class="btn btn-primary" <?= $demo ? 'disabled' : '' ?>><?= e(t('Save')) ?></button><?php if (!empty($mg['slack'])): ?><button class="btn btn-light" name="action" value="remove" formnovalidate><?= e(t('Remove')) ?></button><?php endif; ?></div>
  </form>
  <form method="post" action="<?= e(url('/app/developers/msg/test')) ?>" style="margin-top:14px"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Send a test message')) ?></button></form>
</div></div>

<?php $ai = ai_settings($c); $aiRaw = json_decode((string)($c['audit_ai'] ?? ''), true) ?: []; ?>
<div class="card" id="ai" style="margin-bottom:18px"><div class="card-body">
  <div class="fieldset-title"><?= icon('zap', 16) ?> <?= e(t('AI payroll review (your own key)')) ?></div>
  <p class="small muted"><?= e(t('Use your own OpenAI, Anthropic or Google Gemini key. On a draft payroll, click "AI review" and the AI points out what looks unusual. Only employee codes and amounts are sent to the provider; names, bank and contact details are never sent. You pay the provider directly, and we never use your key for anything else.')) ?></p>
  <form method="post" action="<?= e(url('/app/developers/ai')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="field"><label class="label"><?= e(t('Provider')) ?></label><select class="select" name="provider"><?php foreach (ai_providers() as $k => $pv): ?><option value="<?= e($k) ?>" <?= ($aiRaw['provider'] ?? '') === $k ? 'selected' : '' ?>><?= e($pv['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label class="label"><?= e(t('Model (optional)')) ?></label><input class="input mono" name="model" value="<?= e($aiRaw['model'] ?? '') ?>" placeholder="gpt-4o-mini · claude-3-5-haiku-latest · gemini-1.5-flash"><span class="hint"><?= e(t('Leave empty for the default. Change it if your provider has retired that model.')) ?></span></div>
      <div class="field span-2"><label class="label"><?= e(t('API key')) ?></label><input class="input mono" type="password" name="api_key" autocomplete="off" placeholder="<?= $ai ? e('•••• ' . ($aiRaw['last4'] ?? '')) : 'sk-…' ?>"><span class="hint"><?= e(t('Stored encrypted. It is never shown again.')) ?></span></div>
    </div>
    <div class="row" style="gap:10px;margin-top:10px"><button class="btn btn-primary" <?= $demo ? 'disabled' : '' ?>><?= e(t('Save')) ?></button>
    <?php if ($ai): ?><button class="btn btn-light" name="action" value="remove" formnovalidate><?= e(t('Remove key')) ?></button><span class="badge badge-success"><?= e(t('Connected')) ?></span><?php endif; ?></div>
  </form>
</div></div>

<div class="card"><div class="card-body">
  <div class="fieldset-title"><?= icon('user', 16) ?> <?= e(t('Income API for lenders')) ?></div>
  <p class="small muted"><?= e(t('When an employee creates a proof-of-income link, a lender can also read it as JSON at /api/v1/income/{token}. The employee chooses what it shows and can switch it off at any time. No key is needed.')) ?></p>
</div></div>
