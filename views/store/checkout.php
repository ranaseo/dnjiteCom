<?php include __DIR__ . '/_co_setup.php'; ?>
<h1 class="text-xl font-semibold text-slate-900 mb-4">অর্ডার করুন</h1>
<?php if ($errors): ?><div class="card card-b bg-rose-50 border-rose-200 text-rose-800 text-sm mb-4 space-y-1" role="alert"><?php foreach ($errors as $er): ?><div>• <?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e($link('checkout')) ?>" class="grid lg:grid-cols-5 gap-4" data-checkout data-collect="<?= e($collectUrl) ?>">
  <?php include __DIR__ . '/_co_hidden.php'; ?>
  <div class="card card-b space-y-3 lg:col-span-3">
    <h2 class="font-semibold">ডেলিভারির তথ্য</h2>
    <?php include __DIR__ . '/_co_fields.php'; ?>
  </div>
  <div class="card card-b space-y-3 lg:col-span-2 self-start">
    <h2 class="font-semibold">অর্ডারের সারাংশ</h2>
    <div data-co-items class="space-y-2 text-sm"><div class="text-slate-500">লোড হচ্ছে…</div></div>
    <?php if ($coupons): ?>
    <div data-coupon-box>
      <label class="label" for="co-coupon">কুপন কোড</label>
      <div class="flex gap-2"><input id="co-coupon" name="coupon" class="input uppercase" value="<?= e($old['coupon'] ?? '') ?>" autocomplete="off" data-coupon><button type="button" class="btn shrink-0" data-coupon-apply>প্রয়োগ</button></div>
      <p class="text-xs mt-1 hidden" data-coupon-msg role="status"></p>
    </div>
    <?php endif; ?>
    <div class="border-t border-slate-100 pt-2 text-sm space-y-1">
      <div class="flex justify-between"><span>সাবটোটাল</span><span data-co-subtotal>৳০</span></div>
      <div class="flex justify-between text-green-700 hidden" data-co-discount-row><span>কুপন ছাড়</span><span data-co-discount></span></div>
      <div class="flex justify-between"><span>ডেলিভারি</span><span data-co-delivery>—</span></div>
      <div class="flex justify-between font-semibold text-base"><span>মোট</span><span data-co-total>৳০</span></div>
      <div class="flex justify-between text-pink-800 hidden" data-co-adv-row><span>এখন অগ্রিম</span><span data-co-adv>৳০</span></div>
    </div>
    <p class="text-xs text-slate-500"><?= e($s['store_checkout_note']) ?></p>
    <button class="btn btn-brand w-full !py-3 text-base" data-co-submit>অর্ডার কনফার্ম করুন</button>
    <?php if ($s['store_return_policy']): ?><details class="text-xs text-slate-600"><summary class="cursor-pointer">রিটার্ন নীতি</summary><p class="mt-1 whitespace-pre-line"><?= e($s['store_return_policy']) ?></p></details><?php endif; ?>
  </div>
</form>
