<?php
use App\Services\Coupons;
$n = fn($x) => (float) $x > 0 ? (string) (float) $x : '';
$c = $edit ?? ['code' => '', 'type' => 'percent', 'value' => '', 'max_discount' => 0, 'min_order' => 0, 'usage_limit' => 0, 'once_per_phone' => 0, 'ends_on' => null, 'is_active' => 1];
?>
<?php include __DIR__ . '/_nav.php'; ?>
<div class="grid lg:grid-cols-3 gap-4 items-start">
  <form method="post" action="<?= e(url('store/coupons' . ($edit ? '/' . $edit['id'] : ''))) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold"><?= $edit ? 'কুপন বদলান' : 'নতুন কুপন' ?></h2>
    <div><label class="label" for="c-code">কোড</label><input id="c-code" name="code" class="input font-mono uppercase" required value="<?= e(old('code', $c['code'])) ?>" placeholder="EID100"></div>
    <div><label class="label" for="c-type">ধরন</label><select id="c-type" name="type" class="input"><?php foreach (Coupons::TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $c['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label" for="c-val">কত (% বা ৳)</label><input id="c-val" name="value" class="input num" inputmode="decimal" value="<?= e($n($c['value'])) ?>"></div>
      <div><label class="label" for="c-max">সর্বোচ্চ ছাড় (৳)</label><input id="c-max" name="max_discount" class="input num" inputmode="decimal" value="<?= e($n($c['max_discount'])) ?>" placeholder="শতকরা হলে"></div>
      <div><label class="label" for="c-min">কমপক্ষে কত কিনতে হবে</label><input id="c-min" name="min_order" class="input num" inputmode="decimal" value="<?= e($n($c['min_order'])) ?>"></div>
      <div><label class="label" for="c-lim">মোট কতবার চলবে</label><input id="c-lim" name="usage_limit" class="input num" inputmode="numeric" value="<?= e($n($c['usage_limit'])) ?>" placeholder="ফাঁকা = সীমা নেই"></div>
    </div>
    <div><label class="label" for="c-end">শেষ তারিখ (ঐচ্ছিক)</label><input id="c-end" type="date" name="ends_on" class="input" value="<?= $c['ends_on'] ? e(substr((string) $c['ends_on'], 0, 10)) : '' ?>"></div>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="once_per_phone" value="1" <?= (int) $c['once_per_phone'] ? 'checked' : '' ?>> এক নম্বরে একবার</label>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" <?= (int) $c['is_active'] ? 'checked' : '' ?>> চালু</label>
    <div class="flex gap-2"><button class="btn btn-primary">সেভ</button><?php if ($edit): ?><a href="<?= e(url('store/coupons')) ?>" class="btn">বাদ দিন</a><?php endif; ?></div>
  </form>
  <div class="card overflow-x-auto lg:col-span-2">
    <div class="card-h"><h2>কুপন</h2></div>
    <table class="tbl"><thead><tr><th>কোড</th><th>ছাড়</th><th class="text-right">ব্যবহার</th><th class="text-right">মোট ছাড়</th><th>শেষ</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): $ended = $r['ends_on'] && substr((string) $r['ends_on'], 0, 10) < today(); ?>
      <tr><td class="font-mono font-semibold"><?= e($r['code']) ?> <?php if (!$r['is_active'] || $ended): ?><span class="badge bg-slate-100 text-slate-600 font-sans"><?= $ended ? 'মেয়াদ শেষ' : 'বন্ধ' ?></span><?php endif; ?></td>
        <td><?php if ($r['type'] === 'percent'): ?><?= bn((float) $r['value']) ?>%<?php elseif ($r['type'] === 'fixed'): ?><?= money($r['value']) ?><?php else: ?>ডেলিভারি ফ্রি<?php endif; ?><?php if ((float) $r['min_order'] > 0): ?><div class="text-xs text-slate-500">কমপক্ষে <?= money($r['min_order']) ?></div><?php endif; ?></td>
        <td class="text-right num"><?= bn($r['used']) ?><?= (int) $r['usage_limit'] ? ' / ' . bn($r['usage_limit']) : '' ?></td><td class="text-right num"><?= money($r['given']) ?></td><td class="text-xs"><?= $r['ends_on'] ? bn_date($r['ends_on']) : '—' ?></td>
        <td class="text-right whitespace-nowrap"><a class="btn btn-sm" href="<?= e(url('store/coupons', ['edit' => $r['id']])) ?>">বদলান</a> <form method="post" action="<?= e(url('store/coupons/' . $r['id'] . '/delete')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-danger" data-confirm="এই কুপন মুছবেন?">মুছুন</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-slate-500 py-10">এখনো কোনো কুপন নেই। বানালে চেকআউটে কুপনের ঘর দেখাবে।</td></tr><?php endif; ?>
    </tbody></table>
  </div>
</div>
