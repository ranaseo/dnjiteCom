<?php
use App\Services\AccountingService;
$biz = business();
$rateLabel = $rate ? '৳' . bn(rtrim(rtrim(number_format($rate, 2), '0'), '.')) . ' / USD' : 'রেট দেওয়া নেই';
?>
<h1 class="text-xl font-semibold text-slate-900">মার্কেটিং ও হিসাব</h1>

<div class="grid lg:grid-cols-5 gap-4">
  <div class="card card-b lg:col-span-3 bg-gradient-to-br from-emerald-50 to-white">
    <div class="text-xs text-emerald-700 font-medium">কন্ট্রোল সেন্টার</div>
    <div class="text-2xl font-semibold text-slate-900 mt-1"><?= e($biz['name']) ?></div>
    <p class="text-sm text-slate-600 mt-2 max-w-md">ডলার রেট, বিজ্ঞাপন খরচ আর কখন বিক্রি গণ্য হবে — লাভ-ক্ষতি আর ড্যাশবোর্ডের হিসাব এখান থেকেই চলে।</p>
    <div class="flex flex-wrap gap-2 mt-4 text-xs">
      <a href="<?= e(url('settings', ['tab' => 'tracking'])) ?>" class="badge bg-white border border-slate-200 text-slate-700">Facebook/TikTok পিক্সেল →</a>
      <a href="<?= e(url('settings', ['tab' => 'gsheet'])) ?>" class="badge bg-white border border-slate-200 text-slate-700">Google Sheets →</a>
      <a href="<?= e(url('reports/profit')) ?>" class="badge bg-white border border-slate-200 text-slate-700">লাভ-ক্ষতি →</a>
    </div>
  </div>
  <div class="rounded-2xl p-5 lg:col-span-2 text-white bg-gradient-to-br from-slate-900 to-emerald-950">
    <div class="text-xs text-emerald-300 font-medium tracking-wide">হিসাব এক নজরে</div>
    <div class="text-3xl font-semibold mt-1"><?= e($rateLabel) ?></div>
    <div class="grid grid-cols-3 gap-2 mt-4 rounded-xl bg-white/10 p-3 text-xs">
      <div><div class="text-white/60">ঢাকা চার্জ</div><div class="font-semibold text-sm"><?= money($inside) ?></div></div>
      <div><div class="text-white/60">বাইরে চার্জ</div><div class="font-semibold text-sm"><?= money($outside) ?></div></div>
      <div><div class="text-white/60">বিক্রি গণ্য</div><div class="font-semibold text-sm"><?= e(['delivered' => 'ডেলিভারি', 'confirmed' => 'কনফার্ম+', 'placed' => 'অর্ডারেই'][$basis]) ?></div></div>
    </div>
    <div class="flex flex-wrap gap-2 mt-3 text-xs"><span class="badge bg-white/15 text-white">অ্যাড মুদ্রা: <?= e($currency) ?></span><span class="badge bg-white/15 text-white">বাড়তি ফি: <?= bn($fee) ?>%</span></div>
  </div>
</div>

<div class="flex gap-1 bg-slate-100 rounded-xl p-1 overflow-x-auto">
  <a href="<?= e(url('accounting')) ?>" class="tab <?= $tab === 'settings' ? 'tab-on' : '' ?>">হিসাব সেটিংস</a>
  <a href="<?= e(url('accounting', ['tab' => 'ads'])) ?>" class="tab <?= $tab === 'ads' ? 'tab-on' : '' ?>">বিজ্ঞাপন খরচ</a>
</div>

<?php if ($tab === 'settings'): ?>
<div class="card card-b space-y-5">
  <div><h2 class="font-semibold">হিসাব</h2><p class="text-sm text-slate-500">ডলার রেট, অ্যাডের মুদ্রা আর বিক্রি গণার নিয়ম</p></div>
  <?php if ($canSettings): ?>
  <form method="post" action="<?= e(url('accounting/settings')) ?>" class="space-y-4">
    <?= csrf_field() ?>
    <div class="grid sm:grid-cols-2 gap-4">
      <div><label class="label">ডলার রেট (১ USD = কত টাকা)</label><input name="rate" type="number" step="0.01" min="50" max="500" class="input num" value="<?= e($rate ? (string) $rate : '') ?>" placeholder="যেমন ১২৫"></div>
      <div><label class="label">রেট কার্যকর হওয়ার তারিখ</label><input name="effective_on" type="date" class="input" value="<?= e(today()) ?>"><p class="hint">আগের দিনের খরচ আগের রেটেই থাকবে</p></div>
    </div>
    <div class="grid sm:grid-cols-3 gap-4">
      <div><label class="label">অ্যাড অ্যাকাউন্টের মুদ্রা</label><select name="ad_currency" class="input"><?php foreach (AccountingService::CURRENCIES as $k => $l): ?><option value="<?= $k ?>" <?= $currency === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div><label class="label">বাড়তি অ্যাড ফি % (কার্ড ফি/ভ্যাট)</label><input name="ad_fee_percent" type="number" step="0.01" min="0" max="50" class="input num" value="<?= e((string) $fee) ?>"><p class="hint">যেমন ব্যাংক কার্ডে ১৫% ভ্যাট লাগলে ১৫</p></div>
      <div><label class="label">বিক্রি গণ্য হবে কখন</label><select name="sale_basis" class="input"><?php foreach (AccountingService::SALE_BASIS as $k => $l): ?><option value="<?= $k ?>" <?= $basis === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="flex justify-end"><button class="btn btn-primary">সেভ</button></div>
  </form>
  <?php else: ?><p class="text-sm text-slate-500">এই সেটিংস শুধু মালিক/ম্যানেজার বদলাতে পারেন।</p><?php endif; ?>

  <div class="border-t border-slate-100 pt-4">
    <div class="flex items-center justify-between mb-2"><h3 class="font-semibold">ডলার রেটের ইতিহাস</h3><span class="badge bg-slate-100 text-slate-600"><?= bn(count($rates)) ?>টা</span></div>
    <div class="overflow-x-auto"><table class="tbl">
      <thead><tr><th>কার্যকর তারিখ</th><th class="text-right">রেট (১ USD)</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rates as $r): ?>
        <tr><td><?= e(bn_date($r['effective_on'])) ?></td><td class="text-right"><span class="badge bg-emerald-50 text-emerald-800">৳<?= bn(rtrim(rtrim(number_format((float) $r['rate'], 2), '0'), '.')) ?></span></td>
          <td class="text-right"><?php if ($canSettings): ?><form method="post" action="<?= e(url('accounting/rates/' . $r['id'] . '/delete')) ?>" data-confirm="এই রেট মুছবেন?"><?= csrf_field() ?><button class="text-xs text-rose-600">মুছুন</button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rates): ?><tr><td colspan="3" class="text-center text-slate-500 py-6">এখনো রেট দেওয়া হয়নি</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>

<?php else: ?>
<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" action="<?= e(url('accounting/ad-spends')) ?>" class="card card-b space-y-3 self-start">
    <?= csrf_field() ?><h2 class="font-semibold">বিজ্ঞাপন খরচ লিখুন</h2>
    <div class="grid grid-cols-2 gap-2">
      <div><label class="label">তারিখ</label><input name="spent_on" type="date" class="input" value="<?= e(today()) ?>" max="<?= e(today()) ?>"></div>
      <div><label class="label">প্ল্যাটফর্ম</label><select name="platform" class="input"><?php foreach (AccountingService::PLATFORMS as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="grid grid-cols-3 gap-2">
      <div class="col-span-2"><label class="label">পরিমাণ</label><input name="amount" type="number" step="0.01" min="0.01" class="input num" required placeholder="যেমন ২৫.৫০"></div>
      <div><label class="label">মুদ্রা</label><select name="currency" class="input"><?php foreach (AccountingService::CURRENCIES as $k => $l): ?><option value="<?= $k ?>" <?= $currency === $k ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select></div>
    </div>
    <div><label class="label">ক্যাম্পেইন (ঐচ্ছিক)</label><input name="campaign" class="input" placeholder="যেমন ঈদ পাঞ্জাবি — Sales"></div>
    <div><label class="label">নোট (ঐচ্ছিক)</label><input name="note" class="input"></div>
    <p class="hint">ডলারে দিলে সেই তারিখের রেট (<?= e($rateLabel) ?>) আর <?= bn($fee) ?>% বাড়তি ফি দিয়ে টাকায় হিসাব হবে।</p>
    <button class="btn btn-primary w-full">যোগ করুন</button>
  </form>
  <div class="card lg:col-span-2 overflow-x-auto">
    <div class="card-h flex-wrap gap-2">
      <h2>এই মাসের বিজ্ঞাপন খরচ: <?= money($spendSum['total']) ?></h2>
      <form class="flex gap-2"><input type="hidden" name="tab" value="ads"><input type="month" name="month" class="input !py-1" value="<?= e($month) ?>"><button class="btn btn-sm">দেখুন</button></form>
    </div>
    <?php if ($spendSum['by_platform']): ?><div class="px-4 pt-2 flex flex-wrap gap-2 text-xs"><?php foreach ($spendSum['by_platform'] as $p => $t): ?><span class="badge bg-slate-100 text-slate-700"><?= e(AccountingService::PLATFORMS[$p] ?? $p) ?>: <?= money($t) ?></span><?php endforeach; ?></div><?php endif; ?>
    <table class="tbl">
      <thead><tr><th>তারিখ</th><th>প্ল্যাটফর্ম</th><th class="text-right">খরচ</th><th class="text-right">টাকায়</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($spends as $r): ?>
        <tr>
          <td class="whitespace-nowrap"><?= e(bn_date($r['spent_on'])) ?></td>
          <td><?= e(AccountingService::PLATFORMS[$r['platform']] ?? $r['platform']) ?><?php if ($r['campaign']): ?><div class="text-xs text-slate-500"><?= e($r['campaign']) ?></div><?php endif; ?></td>
          <td class="text-right num whitespace-nowrap"><?= $r['currency'] === 'USD' ? '$' . bn(number_format((float) $r['amount'], 2)) : money($r['amount']) ?><?php if ($r['currency'] === 'USD'): ?><div class="text-xs text-slate-500">৳<?= bn((float) $r['rate']) ?> রেট<?= (float) $r['fee_percent'] > 0 ? ' + ' . bn((float) $r['fee_percent']) . '%' : '' ?></div><?php endif; ?></td>
          <td class="text-right num font-medium"><?= money($r['amount_bdt']) ?></td>
          <td class="text-right"><form method="post" action="<?= e(url('accounting/ad-spends/' . $r['id'] . '/delete')) ?>" data-confirm="এই খরচ মুছবেন?"><?= csrf_field() ?><button class="text-xs text-rose-600">মুছুন</button></form></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$spends): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">এই মাসে বিজ্ঞাপন খরচ লেখা হয়নি</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
