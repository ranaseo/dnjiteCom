<?php $cur = request_path(); $items = ['/store' => 'স্টোর', '/store/landing' => 'ল্যান্ডিং পেজ', '/store/coupons' => 'কুপন', '/store/categories' => 'ক্যাটাগরি', '/store/pages' => 'পেজ', '/store/domains' => 'ডোমেইন']; ?>
<div class="flex items-center justify-between gap-2 flex-wrap">
  <h1 class="text-xl font-semibold text-slate-900">অনলাইন স্টোর</h1>
  <div class="flex gap-1 bg-slate-100 rounded-xl p-1 overflow-x-auto">
    <?php foreach ($items as $href => $label): ?><a href="<?= e(url($href)) ?>" class="tab <?= $cur === $href || ($href !== '/store' && str_starts_with($cur, $href . '/')) ? 'tab-on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
    <a href="<?= e(url('products')) ?>" class="tab">পণ্য →</a>
  </div>
</div>
