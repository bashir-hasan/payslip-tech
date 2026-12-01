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
  <p class="small muted"><?= e(t('Keys give read-only access to this company only: employees, payroll runs and payslips. Keep them secret. Limit: 600 requests per hour per key.')) ?></p>
  <form method="post" action="<?= e(url('/app/developers/key')) ?>" class="row" style="gap:10px;flex-wrap:wrap;margin-bottom:14px">
    <?= csrf_field() ?>
    <input class="input" name="name" placeholder="<?= e(t('Key name, for example Zapier')) ?>" style="max-width:280px" maxlength="80">
    <button class="btn btn-primary" <?= $demo ? 'disabled' : '' ?>><?= icon('plus', 16) ?> <?= e(t('Create key')) ?></button>
  </form>
  <?php if ($keys): ?>
  <div class="table-wrap"><table class="table stack-m"><thead><tr><th><?= e(t('Name')) ?></th><th><?= e(t('Key')) ?></th><th><?= e(t('Last used')) ?></th><th></th></tr></thead><tbody>
    <?php foreach ($keys as $k): ?>
      <tr><td><?= e($k['name']) ?></td><td class="mono"><?= e($k['prefix']) ?>…</td>
        <td><?= $k['revoked_at'] ? '<span class="badge">' . e(t('Revoked')) . '</span>' : e($k['last_used_at'] ? date_fmt($k['last_used_at']) : t('Never')) ?></td>
        <td class="num"><?php if (!$k['revoked_at']): ?><form method="post" action="<?= e(url('/app/developers/key/' . $k['id'] . '/revoke')) ?>" onsubmit="return confirm('<?= e(t('Revoke this key?')) ?>')"><?= csrf_field() ?><button class="btn btn-light btn-sm"><?= e(t('Revoke')) ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php endif; ?>
  <details style="margin-top:14px"><summary class="small"><b><?= e(t('Example requests')) ?></b></summary>
<pre class="code" style="overflow:auto"><code>curl -H "Authorization: Bearer psk_YOUR_KEY" <?= e(site_origin()) ?>/api/v1/company/employees
curl -H "Authorization: Bearer psk_YOUR_KEY" "<?= e(site_origin()) ?>/api/v1/company/payslips?period=<?= e(date('Y-m')) ?>"
curl -H "Authorization: Bearer psk_YOUR_KEY" <?= e(site_origin()) ?>/api/v1/company/runs</code></pre>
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
