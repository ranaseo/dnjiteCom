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
  <a href="<?= e(url('accounting', ['tab' => 'facebook'])) ?>" class="tab <?= $tab === 'facebook' ? 'tab-on' : '' ?>">ফেসবুক অ্যাড অ্যাকাউন্ট</a>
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

<?php elseif ($tab === 'facebook'): ?>
<div class="grid lg:grid-cols-2 gap-4 items-start">
  <div class="card card-b space-y-4">
    <div class="flex items-center gap-2"><h2 class="font-semibold">ফেসবুক অ্যাড অ্যাকাউন্ট</h2><span class="badge <?= $fb['on'] ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $fb['on'] ? 'যুক্ত' : 'যুক্ত হয়নি' ?></span></div>
    <p class="text-sm text-slate-700">যুক্ত করলে প্রতিদিনের খরচ ঘণ্টায় ঘণ্টায় নিজে আসবে, ডলার রেটে টাকা হয়ে লাভ-ক্ষতিতে বসবে। আমরা শুধু খরচ পড়ি, আপনার অ্যাডে কিছু বদলাই না।</p>
    <?php if ($rate === null): ?><p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">আগে <a class="underline" href="<?= e(url('accounting')) ?>">হিসাব সেটিংস</a> থেকে ডলার রেট দিন।</p><?php endif; ?>
    <?php if ($fb['error']): ?><p class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2"><?= e((string) $fb['error']) ?></p><?php endif; ?>
    <?php if ($fb['overlap']): ?><p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2"><?= bn($fb['overlap']) ?> দিনে হাতে লেখা ফেসবুক খরচও আছে, তাই দুবার গোনা হচ্ছে। <a class="underline" href="<?= e(url('accounting', ['tab' => 'ads'])) ?>">বিজ্ঞাপন খরচ</a> থেকে হাতে লেখাগুলো মুছে দিন।</p><?php endif; ?>
    <?php if ($canSettings): ?>
    <?php if ($fb['donors'] && $fb['token'] === ''): ?>
    <form method="post" action="<?= e(url('accounting/facebook')) ?>" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-3 space-y-2"><?= csrf_field() ?>
      <p class="text-sm text-slate-800">আপনার অন্য দোকানে টোকেন দেওয়া আছে, সেটাই এখানে চলবে। নতুন করে বানাতে হবে না।</p>
      <div class="flex flex-wrap gap-2"><?php foreach ($fb['donors'] as $id => $d): ?><button name="from_shop" value="<?= (int) $id ?>" class="btn btn-primary"><?= htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8') ?>: এই দোকানের টোকেন ব্যবহার করুন</button><?php endforeach; ?></div>
    </form>
    <?php endif; ?>
    <form method="post" action="<?= e(url('accounting/facebook')) ?>" class="space-y-4"><?= csrf_field() ?>
      <div><label class="label" for="fb-token">Access token</label><input id="fb-token" name="fbads_token" class="input font-mono" value="<?= e($fb['token']) ?>" placeholder="EA…" autocomplete="off" spellcheck="false"></div>
      <?php if ($fb['list']): $picked = array_column($fb['accounts'], 'id'); ?>
      <fieldset class="space-y-1.5"><legend class="label">এই দোকানের অ্যাড অ্যাকাউন্ট</legend>
        <?php foreach ($fb['list'] as $a): ?><label class="flex items-start gap-2.5 rounded-lg border border-slate-200 px-3 py-2 cursor-pointer"><input type="checkbox" class="mt-1" name="accounts[]" value="<?= htmlspecialchars($a['id'], ENT_QUOTES, 'UTF-8') ?>" <?= in_array($a['id'], $picked, true) ? 'checked' : '' ?>><span class="min-w-0"><span class="font-medium"><?= htmlspecialchars($a['name'], ENT_QUOTES, 'UTF-8') ?></span> <span class="text-sm text-slate-600"><?= htmlspecialchars($a['currency'], ENT_QUOTES, 'UTF-8') ?></span><span class="block text-xs text-slate-500 num"><?= htmlspecialchars($a['id'], ENT_QUOTES, 'UTF-8') ?></span><?php foreach ($fb['donors'] as $d): if (in_array($a['id'], $d['accounts'], true)): ?><span class="block text-xs text-amber-800"><?= htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8') ?> দোকানে যুক্ত আছে, এখানেও নিলে খরচ দুই দোকানেই গোনা হবে</span><?php endif; endforeach; ?><?php if ($a['tz'] !== '' && $a['tz'] !== 'Asia/Dhaka'): ?><span class="block text-xs text-amber-800">এই অ্যাকাউন্টের দিন <?= htmlspecialchars($a['tz'], ENT_QUOTES, 'UTF-8') ?> সময়ে শুরু হয়, তাই দৈনিক খরচ বাংলাদেশের দিনের সাথে কয়েক ঘণ্টা এদিক-ওদিক হবে</span><?php endif; ?></span></label><?php endforeach; ?>
      </fieldset><?php endif; ?>
      <div class="flex flex-wrap gap-2"><button class="btn btn-primary"><?= $fb['list'] ? 'সেভ ও খরচ আনুন' : 'টোকেন যাচাই করুন' ?></button><?php if ($fb['token'] !== ''): ?><button name="forget" value="1" class="btn btn-danger" data-confirm="ফেসবুক অ্যাড অ্যাকাউন্ট সরাবেন? নতুন খরচ আর আসবে না।">সরান</button><?php endif; ?></div>
    </form>
    <?php endif; ?>
    <?php if ($fb['on']): ?><form method="post" action="<?= e(url('accounting/facebook/sync')) ?>" class="flex items-center gap-3 border-t border-slate-100 pt-4"><?= csrf_field() ?><button class="btn btn-sm">এখনই আনুন</button><span class="text-xs text-slate-500">শেষ এসেছে: <?= bn_date((string) $fb['at'], true) ?></span></form><?php endif; ?>
  </div>
  <div class="card card-b space-y-3">
    <h2 class="font-semibold">টোকেন কোথায় পাবেন</h2>
    <ol class="text-sm text-slate-700 list-decimal pl-5 space-y-2">
      <li><a class="text-emerald-700 underline" href="https://business.facebook.com/settings/system-users" target="_blank" rel="noopener">Business Settings → System users</a> খুলুন, একজন system user বানান।</li>
      <li><b>Assign assets</b> চেপে এই দোকানের অ্যাড অ্যাকাউন্ট দিন, অনুমতি <b>View performance</b>।</li>
      <li><b>Generate token</b> চাপুন, আপনার Meta অ্যাপ বাছাই করুন, অনুমতিতে শুধু <b>ads_read</b> টিক দিন, মেয়াদ Never।</li>
      <li>টোকেনটা কপি করে Access token ঘরে বসান।</li>
    </ol>
    <p class="hint">অ্যাপে Marketing API না থাকলে ads_read দেখাবে না। তখন Meta অ্যাপে আগে Marketing API যোগ করুন।</p>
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
          <td><?= e(AccountingService::PLATFORMS[$r['platform']] ?? $r['platform']) ?><?php if ($r['campaign']): ?><div class="text-xs text-slate-500"><?= e($r['campaign']) ?></div><?php endif; ?><?php if ($r['source'] === 'meta'): ?><span class="badge bg-sky-100 text-sky-800">নিজে এসেছে</span><?php endif; ?></td>
          <td class="text-right num whitespace-nowrap"><?= $r['currency'] === 'USD' ? '$' . bn(number_format((float) $r['amount'], 2)) : money($r['amount']) ?><?php if ($r['currency'] === 'USD'): ?><div class="text-xs text-slate-500">৳<?= bn((float) $r['rate']) ?> রেট<?= (float) $r['fee_percent'] > 0 ? ' + ' . bn((float) $r['fee_percent']) . '%' : '' ?></div><?php endif; ?></td>
          <td class="text-right num font-medium"><?= money($r['amount_bdt']) ?></td>
          <td class="text-right"><?php if ($r['source'] !== 'meta'): ?><form method="post" action="<?= e(url('accounting/ad-spends/' . $r['id'] . '/delete')) ?>" data-confirm="এই খরচ মুছবেন?"><?= csrf_field() ?><button class="text-xs text-rose-600">মুছুন</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$spends): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">এই মাসে বিজ্ঞাপন খরচ লেখা হয়নি</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
