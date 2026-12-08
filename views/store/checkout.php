<?php
$free = (float) $s['store_free_delivery_over'];
$area = $old['area'] ?? '';
?>
<h1 class="text-xl font-semibold text-slate-900 mb-4">অর্ডার করুন</h1>
<?php if ($errors): ?><div class="card card-b bg-rose-50 border-rose-200 text-rose-800 text-sm mb-4 space-y-1"><?php foreach ($errors as $er): ?><div>• <?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e($link('checkout')) ?>" class="grid lg:grid-cols-5 gap-4" data-checkout data-collect="<?= e($collectUrl) ?>"
      data-inside="<?= e($s['store_delivery_inside']) ?>" data-outside="<?= e($s['store_delivery_outside']) ?>" data-free-over="<?= e((string) $free) ?>">
  <input type="hidden" name="t" value="<?= (int) $formT ?>"><input type="hidden" name="sig" value="<?= e($formSig) ?>">
  <div class="hidden" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="card card-b space-y-3 lg:col-span-3">
    <h2 class="font-semibold">ডেলিভারির তথ্য</h2>
    <div><label class="label">আপনার নাম *</label><input name="name" class="input" required value="<?= e($old['name'] ?? '') ?>" autocomplete="name"></div>
    <div><label class="label">মোবাইল নম্বর *</label><input name="phone" class="input" required inputmode="tel" placeholder="01XXXXXXXXX" value="<?= e($old['phone'] ?? '') ?>" autocomplete="tel"></div>
    <div><label class="label">পুরো ঠিকানা *</label><textarea name="address" rows="2" class="input" required placeholder="বাসা/রোড, এলাকা, থানা, জেলা"><?= e($old['address'] ?? '') ?></textarea></div>
    <div><div class="label">ডেলিভারি এলাকা *</div>
      <div class="grid sm:grid-cols-2 gap-2">
        <label class="flex items-center gap-2 border border-slate-300 rounded-lg px-3 py-2.5 cursor-pointer"><input type="radio" name="area" value="inside" required <?= $area === 'inside' ? 'checked' : '' ?>> <?= e($s['store_delivery_inside_label']) ?> <span class="ml-auto text-sm text-slate-500"><?= money($s['store_delivery_inside']) ?></span></label>
        <label class="flex items-center gap-2 border border-slate-300 rounded-lg px-3 py-2.5 cursor-pointer"><input type="radio" name="area" value="outside" required <?= $area === 'outside' ? 'checked' : '' ?>> <?= e($s['store_delivery_outside_label']) ?> <span class="ml-auto text-sm text-slate-500"><?= money($s['store_delivery_outside']) ?></span></label>
      </div>
      <?php if ($free > 0): ?><p class="hint"><?= money($free) ?> বা বেশি কিনলে ডেলিভারি ফ্রি</p><?php endif; ?>
    </div>
    <div><label class="label">নোট (ঐচ্ছিক)</label><input name="note" class="input" value="<?= e($old['note'] ?? '') ?>" placeholder="যেমন: সাইজ L, বিকেলে দেবেন"></div>
  </div>
  <div class="card card-b space-y-3 lg:col-span-2 self-start">
    <h2 class="font-semibold">অর্ডারের সারাংশ</h2>
    <div data-co-items class="space-y-2 text-sm"><div class="text-slate-500">লোড হচ্ছে…</div></div>
    <div class="border-t border-slate-100 pt-2 text-sm space-y-1">
      <div class="flex justify-between"><span>সাবটোটাল</span><span data-co-subtotal>৳০</span></div>
      <div class="flex justify-between"><span>ডেলিভারি</span><span data-co-delivery>—</span></div>
      <div class="flex justify-between font-semibold text-base"><span>মোট</span><span data-co-total>৳০</span></div>
    </div>
    <p class="text-xs text-slate-500"><?= e($s['store_checkout_note']) ?></p>
    <button class="btn btn-brand w-full !py-3 text-base" data-co-submit>অর্ডার কনফার্ম করুন</button>
  </div>
</form>
