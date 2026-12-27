<?php $cur = request_path(); ?>
<div class="flex items-center justify-between gap-2 flex-wrap">
  <h1 class="text-xl font-semibold text-slate-900">দোকান ও বিল</h1>
  <div class="flex gap-1 bg-slate-100 rounded-xl p-1">
    <?php foreach (['/admin/shops' => 'দোকান ও পেমেন্ট', '/admin/plans' => 'প্ল্যান ও দাম'] as $href => $label): ?><a href="<?= e(url($href)) ?>" class="tab <?= $cur === $href ? 'tab-on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
  </div>
</div>
