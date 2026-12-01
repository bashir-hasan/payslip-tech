<div class="verify-page">
  <div class="center" style="margin-bottom:24px">
    <span class="eyebrow"><?= icon('shield', 15) ?> <?= e(t('Runs in your browser · Nothing is uploaded')) ?></span>
    <h1><?= e(t('Verify a signed bundle')) ?></h1>
    <p class="muted" style="max-width:600px;margin:0 auto"><?= e(t('Every genuine payslip has a signed bundle (a small JSON file). Drop it here and your browser checks the signature against our public key. Revocation can only be checked online.')) ?></p>
  </div>
  <div class="card card-pad">
    <div class="field"><label class="label" for="bundle"><?= e(t('Bundle file (.json)')) ?></label><input class="input" type="file" id="bundle" accept=".json,application/json"></div>
    <div class="field"><label class="label" for="bundle-text"><?= e(t('Or paste the JSON')) ?></label><textarea class="textarea mono" id="bundle-text" rows="5"></textarea></div>
    <button class="btn btn-primary btn-lg btn-block" id="bundle-go" type="button"><?= icon('shield') ?> <?= e(t('Check signature')) ?></button>
    <div id="bundle-out" class="small" style="margin-top:14px" role="status"></div>
  </div>
</div>
<script src="<?= e(asset('js/offline.js')) ?>" defer></script>
