<?php
$p = $product ?? [];
$v = fn($k, $d = '') => old($k, $p[$k] ?? $d);
$reasons = ['opening' => 'শুরুর স্টক', 'purchase' => 'কেনা', 'sale' => 'বিক্রি', 'return' => 'রিটার্ন', 'adjust' => 'সমন্বয়', 'damage' => 'নষ্ট', 'booking_cancelled' => 'বুকিং বাতিল'];
?>
<div class="flex items-center justify-between"><h1 class="text-xl font-semibold text-slate-900"><?= e($title) ?></h1><a href="<?= e(url('products')) ?>" class="btn">← তালিকা</a></div>
<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" action="<?= e($product ? url('products/' . $p['id']) : url('products')) ?>" class="card card-b lg:col-span-2 grid sm:grid-cols-2 gap-4">
    <?= csrf_field() ?>
    <div class="sm:col-span-2"><label class="label">পণ্যের নাম *</label><input name="name" class="input" required value="<?= e($v('name')) ?>"></div>
    <div><label class="label">SKU</label><input name="sku" class="input" value="<?= e($v('sku')) ?>"><p class="hint">WooCommerce-এর SKU-র সাথে মিললে ওয়েবসাইটের অর্ডারে স্টক নিজে থেকে কমবে</p></div>
    <div><label class="label">বারকোড</label><input name="barcode" class="input" value="<?= e($v('barcode')) ?>"></div>
    <div><label class="label">বিক্রয়মূল্য (৳)</label><input name="sale_price" type="number" step="0.01" min="0" class="input num" value="<?= e($v('sale_price', 0)) ?>"></div>
    <div><label class="label">ক্রয়মূল্য (৳)</label><input name="cost_price" type="number" step="0.01" min="0" class="input num" value="<?= e($v('cost_price', 0)) ?>"><p class="hint">লাভের হিসাবে লাগবে</p></div>
    <div><label class="label">স্টক কম হলে সতর্কতা</label><input name="low_stock_alert" type="number" min="0" class="input num" value="<?= e($v('low_stock_alert', 5)) ?>"></div>
    <div><label class="label">ওজন (কেজি)</label><input name="weight_kg" type="number" step="0.1" min="0.1" class="input num" value="<?= e($v('weight_kg', 0.5)) ?>"></div>
    <?php if (!$product): ?><div><label class="label">শুরুর স্টক</label><input name="opening_stock" type="number" class="input num" value="0"></div><?php endif; ?>
    <div class="flex items-center gap-2 sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" id="is_active" name="is_active" value="1" <?= (int) $v('is_active', 1) === 1 ? 'checked' : '' ?>><label for="is_active" class="text-sm">চালু (অর্ডার ফর্মে দেখাবে)</label></div>
    <div class="sm:col-span-2"><button class="btn btn-primary">সেভ করুন</button></div>
  </form>

  <?php if ($product): ?>
  <div class="space-y-4">
    <div class="card card-b">
      <div class="text-sm text-slate-500">বর্তমান স্টক</div>
      <div class="text-3xl font-semibold num"><?= bn($p['stock']) ?></div>
      <form method="post" action="<?= e(url('products/' . $p['id'] . '/stock')) ?>" class="mt-4 space-y-2">
        <?= csrf_field() ?>
        <div class="grid grid-cols-2 gap-2">
          <input name="qty" type="number" class="input num" placeholder="+১০ বা -২" required>
          <select name="reason" class="input"><option value="purchase">কেনা</option><option value="adjust">সমন্বয়</option><option value="damage">নষ্ট</option><option value="return">রিটার্ন</option></select>
        </div>
        <input name="reference" class="input" placeholder="রেফারেন্স (ঐচ্ছিক)">
        <button class="btn w-full">স্টক আপডেট</button>
      </form>
    </div>
    <div class="card">
      <div class="card-h"><h2>স্টক ইতিহাস</h2></div>
      <ul class="divide-y divide-slate-100 text-sm max-h-96 overflow-y-auto">
        <?php foreach ($movements as $m): ?>
          <li class="px-4 py-2 flex justify-between gap-2"><span><?= e($reasons[$m['reason']] ?? $m['reason']) ?> <span class="text-xs text-slate-400"><?= e($m['reference'] ?? '') ?></span><div class="text-xs text-slate-500"><?= bn_date($m['created_at'], true) ?> · <?= e($m['user_name'] ?? 'সিস্টেম') ?></div></span><span class="num font-medium <?= $m['qty'] < 0 ? 'text-rose-700' : 'text-green-700' ?>"><?= $m['qty'] > 0 ? '+' : '' ?><?= bn($m['qty']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <?php endif; ?>
</div>
