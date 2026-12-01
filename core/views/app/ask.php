<div class="page-head"><div><h1><?= e(t('Ask your payroll')) ?></h1><p><?= e(t('Ask questions in plain English, or draft an HR letter. It uses your own AI key. The AI sees employee codes and amounts, never names.')) ?></p></div></div>
<?php if (!$ai): ?>
  <div class="alert alert-info"><?= icon('info') ?><div><?= e(t('Add your own AI key first to use this page.')) ?> <a href="<?= e(url('/app/developers#ai')) ?>"><?= e(t('Open Developers')) ?></a></div></div>
<?php endif; ?>
<div class="card" style="margin-bottom:18px"><div class="card-body">
  <form method="post" action="<?= e(url('/app/ask')) ?>"><?= csrf_field() ?>
    <div class="field"><label class="label"><?= e(t('Your question')) ?></label><input class="input" name="question" maxlength="400" required placeholder="<?= e(t('e.g. Which month had the highest payroll? Who earned the most last month?')) ?>" value="<?= e(($res['kind'] ?? '') === 'answer' ? $res['q'] : '') ?>"></div>
    <button class="btn btn-primary" <?= $ai ? '' : 'disabled' ?>><?= icon('zap', 16) ?> <?= e(t('Ask')) ?></button>
  </form>
  <?php if (($res['kind'] ?? '') === 'answer'): ?>
    <div class="ask-answer" style="margin-top:16px;padding:14px 16px;border:1px solid var(--line, #e5e7eb);border-radius:12px">
      <?php if ($res['error']): ?><p class="muted"><?= e($res['error']) ?></p><?php else: ?><?= $res['html'] ?><?php endif; ?>
    </div>
    <p class="small muted" style="margin-top:8px"><?= e(t('AI can make mistakes. Check important numbers in the payroll reports.')) ?></p>
  <?php endif; ?>
</div></div>

<div class="card" id="letter"><div class="card-body">
  <div class="fieldset-title"><?= icon('file', 16) ?> <?= e(t('Letter writer')) ?></div>
  <form method="post" action="<?= e(url('/app/ask/letter')) ?>"><?= csrf_field() ?>
    <div class="form-grid">
      <div class="field"><label class="label"><?= e(t('Employee')) ?></label><select class="select" name="employee_id" required><?php foreach ($employees as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['name']) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label class="label"><?= e(t('Letter type')) ?></label><select class="select" name="kind"><?php foreach (letter_kinds() as $k => $v): ?><option value="<?= e($k) ?>"><?= e(t($v)) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="field"><label class="label"><?= e(t('What should it say? (optional)')) ?></label><textarea class="textarea" name="notes" rows="3" maxlength="600" placeholder="<?= e(t('Key points, tone, dates. Avoid private details you do not want sent to your AI provider.')) ?>"></textarea></div>
    <button class="btn btn-primary" <?= $ai ? '' : 'disabled' ?>><?= e(t('Draft the letter')) ?></button>
  </form>
  <?php if (($res['kind'] ?? '') === 'letter'): ?>
    <?php if ($res['error']): ?><p class="muted" style="margin-top:14px"><?= e($res['error']) ?></p><?php else: ?>
      <label class="label" style="margin-top:16px"><?= e($res['q']) ?></label>
      <textarea class="textarea" rows="14" readonly id="letter-text"><?= e($res['letter']) ?></textarea>
      <p class="small muted"><?= e(t('This is a draft. Read it and edit it before you use it. For a signed, verifiable letter use Documents.')) ?></p>
    <?php endif; ?>
  <?php endif; ?>
</div></div>
