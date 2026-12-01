<div class="verify-page">
  <div class="center" style="margin-bottom:24px">
    <span class="eyebrow"><?= icon('shield', 15) ?> <?= e(t('Free · No account needed')) ?></span>
    <h1><?= e(t('Check a payslip file')) ?></h1>
    <p class="muted" style="max-width:560px;margin:0 auto"><?= e(t('Got a payslip as a PDF or photo? Upload it or paste its text. We find the code and check it against what the employer issued.')) ?></p>
  </div>
  <div class="card card-pad">
    <form method="post" action="<?= e(url('/check')) ?>" enctype="multipart/form-data" id="check-form">
      <?= csrf_field() ?>
      <div class="field">
        <label class="label" for="file"><?= e(t('Payslip file (PDF, text or photo of the QR code)')) ?></label>
        <input class="input" type="file" id="file" name="file" accept=".pdf,.txt,image/*">
        <span class="hint" id="check-hint"><?= e(t('Photos are read in your browser and never uploaded.')) ?></span>
      </div>
      <div class="field">
        <label class="label" for="text"><?= e(t('Or paste text or links')) ?></label>
        <textarea class="textarea" id="text" name="text" rows="4" placeholder="PS-XXXX-XXXX"></textarea>
      </div>
      <div class="field">
        <label class="label" for="vt"><?= e(t('Who is verifying? (optional)')) ?></label>
        <select class="select" id="vt" name="verifier_type"><option value=""><?= e(t('Prefer not to say')) ?></option><?php foreach (verifier_types() as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select>
      </div>
      <button class="btn btn-primary btn-lg btn-block"><?= icon('shield') ?> <?= e(t('Check')) ?></button>
    </form>
  </div>
  <?php if ($note): ?><div class="card card-pad" style="margin-top:16px"><?= e($note) ?></div><?php endif; ?>
  <?php if ($results): ?>
    <div class="card card-pad" style="margin-top:16px">
      <h2 style="margin-top:0"><?= e(t('Results')) ?></h2>
      <?php foreach ($results as $r): $ok = $r['result'] === 'valid'; ?>
        <div class="row" style="gap:12px;padding:12px 0;border-top:1px solid var(--line);align-items:flex-start">
          <b class="mono"><?= e($r['code']) ?></b>
          <div style="flex:1"><b style="color:var(--<?= $ok ? 'ok' : ($r['result'] === 'revoked' ? 'warn' : 'bad') ?>)"><?= e(['valid' => t('Genuine'), 'revoked' => t('Revoked'), 'tampered' => t('Altered'), 'not_found' => t('Not found')][$r['result']] ?? $r['result']) ?></b>
            <?php if (!empty($r['employer'])): ?><div class="small muted"><?= e($r['employer']) ?> · <?= e($r['employee_name']) ?><?= !empty($r['period']) ? ' · ' . e($r['period']) : '' ?></div><?php endif; ?>
            <a class="small" href="<?= e($r['verify_url']) ?>"><?= e(t('Full details')) ?></a></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<script src="<?= e(asset('js/check.js')) ?>" defer></script>
