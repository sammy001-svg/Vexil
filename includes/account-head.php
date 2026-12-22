<?php
/**
 * VEXIL - donor portal page header.
 *
 * Set $phead before including:
 *   $phead = array(
 *     'title'   => 'Wallet',
 *     'sub'     => 'Your balances and withdrawals',
 *     'crumb'   => 'Wallet',              // the current page, after Overview
 *     'meta'    => array('<span class="chip">...</span>'),
 *     'actions' => '<a class="btn btn--sm" href="#">Do a thing</a>',
 *   );
 */
$phead = isset($phead) ? $phead : array();
$pTitle   = isset($phead['title'])   ? $phead['title']   : '';
$pSub     = isset($phead['sub'])     ? $phead['sub']     : '';
$pCrumb   = isset($phead['crumb'])   ? $phead['crumb']   : '';
$pMeta    = isset($phead['meta'])    ? $phead['meta']    : array();
$pActions = isset($phead['actions']) ? $phead['actions'] : '';
?>
<div class="phead">
  <?php if ($pCrumb !== ''): ?>
    <nav class="phead__crumbs" aria-label="Breadcrumb">
      <a href="<?= e(url(portal_home_url())) ?>"><?= is_marketer() ? 'Marketer portal' : 'My account' ?></a><span>/</span><?= e($pCrumb) ?>
    </nav>
  <?php endif; ?>

  <div class="phead__bar">
    <div style="min-width:0">
      <h1 class="phead__title"><?= e($pTitle) ?></h1>
      <?php if ($pSub !== ''): ?>
        <p class="phead__sub"><?= $pSub ?></p>
      <?php endif; ?>
      <?php if ($pMeta): ?>
        <div class="phead__meta">
          <?php foreach ($pMeta as $m): ?><?= $m ?><?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($pActions !== ''): ?>
      <div class="phead__actions"><?= $pActions ?></div>
    <?php endif; ?>
  </div>
</div>
<?php
// Prevent the header leaking into the next include on the same request.
unset($phead, $pTitle, $pSub, $pCrumb, $pMeta, $pActions);
