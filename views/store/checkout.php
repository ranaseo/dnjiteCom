<?php
use App\Services\CheckoutRules;
$free = (float) $s['store_free_delivery_over'];
$flat = $s['store_delivery_mode'] === 'flat';
$askDistrict = !$flat && $s['store_ask_district'] === '1';
$area = $old['area'] ?? '';
$methods = array_filter(['bkash' => $s['store_bkash'], 'nagad' => $s['store_nagad']]);
$advOn = $s['store_adv_mode'] !== 'off' && $methods;
$inside = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $s['store_inside_thanas']) ?: [])));
$cfg = [
    'mode' => $flat ? 'flat' : ($askDistrict ? 'district' : 'radio'),
    'inside' => (float) $s['store_delivery_inside'], 'outside' => (float) $s['store_delivery_outside'], 'flat' => (float) $s['store_delivery_flat'], 'freeOver' => $free,
    'insideDistrict' => $s['store_inside_district'], 'insideThanas' => $inside,
    'adv' => $advOn ? ['mode' => $s['store_adv_mode'], 'fixed' => (float) $s['store_adv_fixed'], 'scope' => $s['store_adv_scope']] : null,
];
$noteLabel = $s['store_note_label'] ?: 'নোট';
?>
<h1 class="text-xl font-semibold text-slate-900 mb-4">অর্ডার করুন</h1>
<?php if ($errors): ?><div class="card card-b bg-rose-50 border-rose-200 text-rose-800 text-sm mb-4 space-y-1" role="alert"><?php foreach ($errors as $er): ?><div>• <?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
<form method="post" action="<?= e($link('checkout')) ?>" class="grid lg:grid-cols-5 gap-4" data-checkout data-collect="<?= e($collectUrl) ?>">
  <script type="application/json" data-checkout-config><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
  <?php if ($askDistrict): ?><script type="application/json" data-geo><?= json_encode($districts, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>
  <input type="hidden" name="t" value="<?= (int) $formT ?>"><input type="hidden" name="sig" value="<?= e($formSig) ?>">
  <input type="hidden" name="device" value="" data-device><input type="hidden" name="again" value="<?= e($old['again'] ?? '') ?>" data-again>
  <div class="hidden" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="card card-b space-y-3 lg:col-span-3">
    <h2 class="font-semibold">ডেলিভারির তথ্য</h2>
    <div><label class="label" for="co-name">আপনার নাম *</label><input id="co-name" name="name" class="input" required value="<?= e($old['name'] ?? '') ?>" autocomplete="name"></div>
    <div><label class="label" for="co-phone">মোবাইল নম্বর *</label><input id="co-phone" name="phone" class="input" required inputmode="tel" placeholder="01XXXXXXXXX" value="<?= e($old['phone'] ?? '') ?>" autocomplete="tel"></div>
    <?php if ($askDistrict): ?>
    <div class="grid sm:grid-cols-2 gap-3">
      <div><label class="label" for="co-district">জেলা *</label><select id="co-district" name="district" class="input" required data-district><option value="">জেলা বাছাই করুন</option><?php foreach (array_keys($districts) as $d): ?><option <?= ($old['district'] ?? '') === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></div>
      <div><label class="label" for="co-thana">থানা / উপজেলা *</label><select id="co-thana" name="thana" class="input" required data-thana data-selected="<?= e($old['thana'] ?? '') ?>"><option value="">আগে জেলা বাছাই করুন</option></select></div>
    </div>
    <?php endif; ?>
    <div><label class="label" for="co-address"><?= $askDistrict ? 'বাসা, রোড, এলাকা *' : 'পুরো ঠিকানা *' ?></label><textarea id="co-address" name="address" rows="2" class="input" required placeholder="<?= $askDistrict ? 'বাসা/ফ্ল্যাট, রোড, এলাকার নাম' : 'বাসা/রোড, এলাকা, থানা, জেলা' ?>"><?= e($old['address'] ?? '') ?></textarea></div>
    <?php if (!$flat && !$askDistrict): ?>
    <div><div class="label">ডেলিভারি এলাকা *</div>
      <div class="grid sm:grid-cols-2 gap-2">
        <label class="flex items-center gap-2 border border-slate-300 rounded-lg px-3 py-2.5 cursor-pointer"><input type="radio" name="area" value="inside" required <?= $area === 'inside' ? 'checked' : '' ?>> <?= e($s['store_delivery_inside_label']) ?> <span class="ml-auto text-sm text-slate-500"><?= money($s['store_delivery_inside']) ?></span></label>
        <label class="flex items-center gap-2 border border-slate-300 rounded-lg px-3 py-2.5 cursor-pointer"><input type="radio" name="area" value="outside" required <?= $area === 'outside' ? 'checked' : '' ?>> <?= e($s['store_delivery_outside_label']) ?> <span class="ml-auto text-sm text-slate-500"><?= money($s['store_delivery_outside']) ?></span></label>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($free > 0): ?><p class="hint"><?= money($free) ?> বা বেশি কিনলে ডেলিভারি ফ্রি</p><?php endif; ?>
    <?php if ($s['store_delivery_notice']): ?><p class="text-sm rounded-lg bg-sky-50 text-sky-900 px-3 py-2">🚚 <?= e($s['store_delivery_notice']) ?></p><?php endif; ?>
    <?php foreach ($fields as $f): ?>
      <div><label class="label" for="co-<?= e($f['key']) ?>"><?= e($f['label']) ?><?= $f['required'] ? ' *' : '' ?></label>
        <?php if ($f['type'] === 'select'): ?>
          <select id="co-<?= e($f['key']) ?>" name="<?= e($f['key']) ?>" class="input" <?= $f['required'] ? 'required' : '' ?>><option value="">বাছাই করুন</option><?php foreach ($f['options'] as $op): ?><option <?= ($old[$f['key']] ?? '') === $op ? 'selected' : '' ?>><?= e($op) ?></option><?php endforeach; ?></select>
        <?php else: ?>
          <input id="co-<?= e($f['key']) ?>" name="<?= e($f['key']) ?>" class="input" <?= $f['type'] === 'number' ? 'inputmode="numeric"' : '' ?> <?= $f['required'] ? 'required' : '' ?> value="<?= e($old[$f['key']] ?? '') ?>">
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if ($s['store_note_mode'] !== 'hidden'): ?>
    <div><label class="label" for="co-note"><?= e($noteLabel) ?><?= $s['store_note_mode'] === 'required' ? ' *' : ' (ঐচ্ছিক)' ?></label><input id="co-note" name="note" class="input" <?= $s['store_note_mode'] === 'required' ? 'required' : '' ?> value="<?= e($old['note'] ?? '') ?>" placeholder="যেমন: সাইজ L, বিকেলে দেবেন"></div>
    <?php endif; ?>
    <?php if ($advOn): ?>
    <div class="rounded-xl border-2 border-dashed border-pink-300 bg-pink-50/60 p-4 space-y-3 hidden" data-adv-box>
      <div class="font-semibold text-pink-900">অগ্রিম পাঠান: <span data-adv-amount>৳০</span></div>
      <p class="text-sm text-slate-700">নিচের নম্বরে Send Money/Payment করে Transaction ID লিখুন। বাকি টাকা পণ্য হাতে পেয়ে দেবেন।</p>
      <div class="grid sm:grid-cols-2 gap-2 text-sm">
        <?php foreach ($methods as $m => $num): ?>
          <label class="flex items-center gap-2 bg-white border border-slate-300 rounded-lg px-3 py-2 cursor-pointer"><input type="radio" name="adv_method" value="<?= $m ?>" <?= ($old['adv_method'] ?? '') === $m ? 'checked' : '' ?>> <b><?= $m === 'bkash' ? 'bKash' : 'Nagad' ?></b> <span class="ml-auto font-mono"><?= e($num) ?></span></label>
        <?php endforeach; ?>
      </div>
      <?php if ($s['store_adv_note']): ?><p class="text-xs text-slate-600"><?= e($s['store_adv_note']) ?></p><?php endif; ?>
      <div class="grid sm:grid-cols-2 gap-2">
        <div><label class="label" for="co-trx">Transaction ID (TrxID) *</label><input id="co-trx" name="adv_trx" class="input font-mono uppercase" value="<?= e($old['adv_trx'] ?? '') ?>" placeholder="যেমন 9BG7H2K4LM" autocomplete="off"></div>
        <div><label class="label" for="co-sender">যে নম্বর থেকে পাঠিয়েছেন</label><input id="co-sender" name="adv_sender" class="input" inputmode="tel" value="<?= e($old['adv_sender'] ?? '') ?>"></div>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <div class="card card-b space-y-3 lg:col-span-2 self-start">
    <h2 class="font-semibold">অর্ডারের সারাংশ</h2>
    <div data-co-items class="space-y-2 text-sm"><div class="text-slate-500">লোড হচ্ছে…</div></div>
    <div class="border-t border-slate-100 pt-2 text-sm space-y-1">
      <div class="flex justify-between"><span>সাবটোটাল</span><span data-co-subtotal>৳০</span></div>
      <div class="flex justify-between"><span>ডেলিভারি</span><span data-co-delivery>—</span></div>
      <div class="flex justify-between font-semibold text-base"><span>মোট</span><span data-co-total>৳০</span></div>
      <div class="flex justify-between text-pink-800 hidden" data-co-adv-row><span>এখন অগ্রিম</span><span data-co-adv>৳০</span></div>
    </div>
    <p class="text-xs text-slate-500"><?= e($s['store_checkout_note']) ?></p>
    <button class="btn btn-brand w-full !py-3 text-base" data-co-submit>অর্ডার কনফার্ম করুন</button>
    <?php if ($s['store_return_policy']): ?><details class="text-xs text-slate-600"><summary class="cursor-pointer">রিটার্ন নীতি</summary><p class="mt-1 whitespace-pre-line"><?= e($s['store_return_policy']) ?></p></details><?php endif; ?>
  </div>
</form>
