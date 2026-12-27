<?php $cur = request_path(); ?>
<div class="flex items-center justify-between gap-2 flex-wrap">
  <h1 class="text-xl font-semibold text-slate-900">Shops & billing</h1>
  <div class="flex gap-1 bg-slate-100 rounded-xl p-1">
    <?php foreach (['/admin/shops' => 'Shops & payments', '/admin/plans' => 'Plans & prices'] as $href => $label): ?><a href="<?= e(url($href)) ?>" class="tab <?= $cur === $href ? 'tab-on' : '' ?>"><?= te($label) ?></a><?php endforeach; ?>
  </div>
</div>
