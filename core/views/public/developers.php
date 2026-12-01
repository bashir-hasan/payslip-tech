<?php $base = abs_url('/api/v1/verify/'); ?>
<div class="page-narrow prose">
  <span class="kicker"><?= e(t('For banks, NBFIs and agencies')) ?></span>
  <h1><?= e(t('Verification API')) ?></h1>
  <p><?= e(t('Check payslips automatically from your loan, visa or onboarding system. The API is free and needs no key.')) ?></p>

  <h2><?= e(t('Request')) ?></h2>
  <pre class="code">GET <?= e($base) ?>{CODE}

# <?= e(t('Example')) ?>

curl <?= e($base) ?>PS-7KQM-4XHD?verifier=bank</pre>
  <p><?= e(t('The optional "verifier" parameter (bank, embassy, landlord, employer, other) tells the employer what kind of organisation checked the payslip.')) ?></p>

  <h2><?= e(t('Response')) ?></h2>
  <pre class="code">{
  "ok": true,
  "code": "PS-7KQM-4XHD",
  "result": "valid",
  "checked_at": "2026-11-25T14:03:11+06:00",
  "payslip": {
    "employer": "Nodi Digital Ltd.",
    "employee_name": "Rahim Uddin",
    "employee_id": "ND-001",
    "designation": "Senior Software Engineer",
    "period": "2026-10",
    "currency": "BDT",
    "issued_at": "2026-10-31T17:00:00+06:00",
    "fingerprint": "3F9A 1C07 B2D4 88E1",
    "gross": 60000,
    "total_deductions": 4800,
    "net": 55200
  }
}</pre>

  <h2><?= e(t('Result values')) ?></h2>
  <ul>
    <li><b>valid</b> — <?= e(t('issued by the employer and unchanged.')) ?></li>
    <li><b>revoked</b> — <?= e(t('the employer withdrew it; includes revoked_at and revoke_reason.')) ?></li>
    <li><b>tampered</b> — <?= e(t('the stored record failed its integrity check. Treat as invalid.')) ?></li>
    <li><b>not_found</b> — <?= e(t('no issued payslip has this code.')) ?></li>
  </ul>
  <p><?= e(t('Amounts are only included when the employer allows them to be shown. Bank account numbers are never returned.')) ?></p>

  <h2 id="errors"><?= e(t('Errors')) ?></h2>
  <p><?= e(t('Errors (unknown address, too many requests) are returned as RFC 9457 problem details with the content type application/problem+json.')) ?></p>
  <pre class="code">{
  "type": "<?= e(site_origin()) ?>/developers#error-too-many-requests",
  "title": "Too many requests",
  "status": 429,
  "detail": "The limit is 120 checks per hour per IP address. Try again later."
}</pre>

  <h2 id="agents"><?= e(t('For AI agents and integrations')) ?></h2>
  <ul>
    <li><b>OpenAPI 3.1</b>: <a href="<?= e(site_origin()) ?>/openapi.json">/openapi.json</a> · <?= e(t('API catalog (RFC 9727)')) ?>: <a href="<?= e(site_origin()) ?>/.well-known/api-catalog">/.well-known/api-catalog</a></li>
    <li><b>MCP</b> (Streamable HTTP): <code>POST <?= e(site_origin()) ?>/mcp</code>, <?= e(t('tool')) ?> <code>verify_document</code> · <?= e(t('server card')) ?>: <a href="<?= e(site_origin()) ?>/.well-known/mcp.json">/.well-known/mcp.json</a></li>
    <li><b>A2A</b>: <?= e(t('agent card')) ?> <a href="<?= e(site_origin()) ?>/.well-known/agent-card.json">/.well-known/agent-card.json</a>, <code>POST <?= e(site_origin()) ?>/a2a</code> (<code>message/send</code>)</li>
    <li><b>agents.json</b>: <a href="<?= e(site_origin()) ?>/.well-known/agents.json">/.well-known/agents.json</a> · <b>AGENTS.md</b>: <a href="<?= e(site_origin()) ?>/AGENTS.md">/AGENTS.md</a></li>
    <li><?= e(t('Every public page is available as Markdown: send the header Accept: text/markdown.')) ?></li>
    <li><?= e(t('No sign-in or API key is needed for verification, so there are no OAuth scopes.')) ?></li>
  </ul>
  <pre class="code">curl -X POST <?= e(site_origin()) ?>/mcp -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"verify_document","arguments":{"code":"PS-7KQM-4XHD"}}}'</pre>

  <h2><?= e(t('Limits')) ?></h2>
  <p><?= e(t('120 requests per hour per IP address. Contact us for higher limits.')) ?></p>
  <?php if ($se = setting('support_email')): ?><p><a class="btn btn-dark" href="mailto:<?= e($se) ?>?subject=API%20access"><?= icon('mail') ?> <?= e(t('Contact us about API access')) ?></a></p><?php endif; ?>
</div>

<section class="section" id="bulk" style="padding-top:0">
  <div class="container" style="max-width:820px">
    <h2>Bulk verification</h2>
    <p>Lenders and HR teams can check up to 50 codes in one request. No key needed; 30 requests per hour per IP address. Each check is logged for the employer, as with single checks.</p>
    <pre class="code"><code>curl -X POST <?= e(site_origin()) ?>/api/v1/verify/bulk \
  -H "Content-Type: application/json" \
  -d '{"codes":["PS-XXXX-XXXX","DC-XXXX-XXXX"],"verifier":"bank"}'</code></pre>
    <p>The response has <code>summary</code> (counts of valid, revoked, tampered and not_found) and a <code>results</code> array in the same order, each with the employer, period and employer trust level.</p>
  </div>
</section>

<section class="section" id="offline" style="padding-top:0">
  <div class="container" style="max-width:820px">
    <h2>Signed bundles: verify offline</h2>
    <p>Every genuine payslip and document has a signed bundle at <code>/v/{CODE}/bundle.json</code>. The payload is canonical JSON (keys sorted, no whitespace, slashes and unicode unescaped; money as strings with 2 decimals), signed with Ed25519. Public keys are at <a href="<?= e(url('/.well-known/payslip-keys.json')) ?>">/.well-known/payslip-keys.json</a>. Keep a copy of the key and you can verify a bundle without contacting us. Revocation can only be checked online.</p>
    <p>Check one in your browser at <a href="<?= e(url('/verify-offline')) ?>">/verify-offline</a>, or on the command line with <code>php tools/verify-bundle.php bundle.json KEY</code> from the open-source repository.</p>
  </div>
</section>
<section class="section" id="watch" style="padding-top:0">
  <div class="container" style="max-width:820px">
    <h2>Revocation alerts and status badge</h2>
    <p>Lenders and landlords can be told if a payslip they accepted is later revoked. No account needed:</p>
    <pre class="code"><code>curl -X POST <?= e(site_origin()) ?>/api/v1/watch \
  -H "Content-Type: application/json" \
  -d '{"code":"PS-XXXX-XXXX","callback_url":"https://you.example/hook"}'</code></pre>
    <p>The response includes a signing secret, shown once. When the payslip is revoked we POST a <code>payslip.revoked</code> event to your address, signed in the <code>X-PaySlip-Signature</code> header (HMAC-SHA256 of <code>timestamp.body</code>). Stop watching with <code>DELETE /api/v1/watch/{id}</code> and <code>Authorization: Bearer SECRET</code>.</p>
    <p>A live status badge for any code, for your own screens: <code>&lt;img src="<?= e(site_origin()) ?>/badge/PS-XXXX-XXXX.svg"&gt;</code></p>
  </div>
</section>
