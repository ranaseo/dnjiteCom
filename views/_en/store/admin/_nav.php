<?php $cur = request_path(); $items = ['/store' => 'Store', '/store/landing' => 'Landing pages', '/store/coupons' => 'Coupons', '/store/categories' => 'Category', '/store/pages' => 'Page', '/store/domains' => 'Domain']; ?>
<div class="flex items-center justify-between gap-2 flex-wrap">
  <h1 class="text-xl font-semibold text-slate-900">Online store</h1>
  <div class="flex gap-1 bg-slate-100 rounded-xl p-1 overflow-x-auto">
    <?php foreach ($items as $href => $label): ?><a href="<?= e(url($href)) ?>" class="tab <?= $cur === $href || ($href !== '/store' && str_starts_with($cur, $href . '/')) ? 'tab-on' : '' ?>"><?= te($label) ?></a><?php endforeach; ?>
    <a href="<?= e(url('products')) ?>" class="tab">Products →</a>
  </div>
</div>
