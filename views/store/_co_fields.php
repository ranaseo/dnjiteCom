<?php /** নাম, ফোন, ঠিকানা, এলাকা, বাড়তি ঘর আর অগ্রিম। আগে _co_setup.php লাগে */ ?>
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
