<section class="section">
  <div class="container" style="max-width:760px">
    <div class="section-head" style="text-align:left;margin-bottom:28px">
      <span class="kicker"><?= e(t('Changelog')) ?></span>
      <h1><?= e(t("What's new")) ?></h1>
      <p><?= e(t('Every release, newest first. Current version')) ?> <b class="mono">v<?= e(APP_VERSION) ?></b>.</p>
    </div>
    <ol class="changelog">
      <?php foreach ($releases as [$ver, $date, $title, $items]): ?>
        <li>
          <div class="cl-head"><span class="cl-ver mono">v<?= e($ver) ?></span><time><?= e(strlen($date) === 7 ? date('F Y', strtotime($date . '-01')) : date('j F Y', strtotime($date))) ?></time></div>
          <h2><?= e($title) ?></h2>
          <ul><?php foreach ($items as $it): ?><li><?= icon('check', 16) ?><?= e($it) ?></li><?php endforeach; ?></ul>
        </li>
      <?php endforeach; ?>
    </ol>
    <p class="muted small"><?= e(t('Built and maintained in Dhaka, Bangladesh. Ideas or bugs? Use the chat on any page.')) ?></p>
  </div>
</section>
