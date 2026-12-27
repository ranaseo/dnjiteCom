<?php
use App\Services\AccountingService;
$biz = business();
$rateLabel = $rate ? '৳' . bn(rtrim(rtrim(number_format($rate, 2), '0'), '.')) . ' / USD' : 'No rate set';
?>
<h1 class="text-xl font-semibold text-slate-900">Marketing & accounting</h1>

<div class="grid lg:grid-cols-5 gap-4">
  <div class="card card-b lg:col-span-3 bg-gradient-to-br from-emerald-50 to-white">
    <div class="text-xs text-emerald-700 font-medium">Control centre</div>
    <div class="text-2xl font-semibold text-slate-900 mt-1"><?= te($biz['name']) ?></div>
    <p class="text-sm text-slate-600 mt-2 max-w-md">Dollar rate, ad spend and when a sale counts. Profit & loss and the dashboard use these numbers.</p>
    <div class="flex flex-wrap gap-2 mt-4 text-xs">
      <a href="<?= e(url('settings', ['tab' => 'tracking'])) ?>" class="badge bg-white border border-slate-200 text-slate-700">Facebook/TikTok pixel →</a>
      <a href="<?= e(url('settings', ['tab' => 'gsheet'])) ?>" class="badge bg-white border border-slate-200 text-slate-700">Google Sheets →</a>
      <a href="<?= e(url('reports/profit')) ?>" class="badge bg-white border border-slate-200 text-slate-700">Profit & loss →</a>
    </div>
  </div>
  <div class="rounded-2xl p-5 lg:col-span-2 text-white bg-gradient-to-br from-slate-900 to-emerald-950">
    <div class="text-xs text-emerald-300 font-medium tracking-wide">Accounting at a glance</div>
    <div class="text-3xl font-semibold mt-1"><?= te($rateLabel) ?></div>
    <div class="grid grid-cols-3 gap-2 mt-4 rounded-xl bg-white/10 p-3 text-xs">
      <div><div class="text-white/60">Dhaka charge</div><div class="font-semibold text-sm"><?= money($inside) ?></div></div>
      <div><div class="text-white/60">Outside charge</div><div class="font-semibold text-sm"><?= money($outside) ?></div></div>
      <div><div class="text-white/60">Sale counted</div><div class="font-semibold text-sm"><?= te(['delivered' => 'On delivery', 'confirmed' => 'Confirmed+', 'placed' => 'On order'][$basis]) ?></div></div>
    </div>
    <div class="flex flex-wrap gap-2 mt-3 text-xs"><span class="badge bg-white/15 text-white">Ad currency: <?= te($currency) ?></span><span class="badge bg-white/15 text-white">Extra fee: <?= bn($fee) ?>%</span></div>
  </div>
</div>

<div class="flex gap-1 bg-slate-100 rounded-xl p-1 overflow-x-auto">
  <a href="<?= e(url('accounting')) ?>" class="tab <?= $tab === 'settings' ? 'tab-on' : '' ?>">Accounting settings</a>
  <a href="<?= e(url('accounting', ['tab' => 'ads'])) ?>" class="tab <?= $tab === 'ads' ? 'tab-on' : '' ?>">Ad spend</a>
  <a href="<?= e(url('accounting', ['tab' => 'facebook'])) ?>" class="tab <?= $tab === 'facebook' ? 'tab-on' : '' ?>">Facebook ad account</a>
</div>

<?php if ($tab === 'settings'): ?>
<div class="card card-b space-y-5">
  <div><h2 class="font-semibold">Accounting</h2><p class="text-sm text-slate-500">Dollar rate, ad currency and how sales are counted</p></div>
  <?php if ($canSettings): ?>
  <form method="post" action="<?= e(url('accounting/settings')) ?>" class="space-y-4">
    <?= csrf_field() ?>
    <div class="grid sm:grid-cols-2 gap-4">
      <div><label class="label">Dollar rate (1 USD = how many taka)</label><input name="rate" type="number" step="0.01" min="50" max="500" class="input num" value="<?= e($rate ? (string) $rate : '') ?>" placeholder="e.g. 125"></div>
      <div><label class="label">Rate effective from</label><input name="effective_on" type="date" class="input" value="<?= e(today()) ?>"><p class="hint">Spend from earlier days keeps the earlier rate</p></div>
    </div>
    <div class="grid sm:grid-cols-3 gap-4">
      <div><label class="label">Ad account currency</label><select name="ad_currency" class="input"><?php foreach (AccountingService::CURRENCIES as $k => $l): ?><option value="<?= $k ?>" <?= $currency === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select></div>
      <div><label class="label">Extra ad fee % (card fee/VAT)</label><input name="ad_fee_percent" type="number" step="0.01" min="0" max="50" class="input num" value="<?= e((string) $fee) ?>"><p class="hint">e.g. 15 if your bank card adds 15% VAT</p></div>
      <div><label class="label">When to count a sale</label><select name="sale_basis" class="input"><?php foreach (AccountingService::SALE_BASIS as $k => $l): ?><option value="<?= $k ?>" <?= $basis === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="flex justify-end"><button class="btn btn-primary">Save</button></div>
  </form>
  <?php else: ?><p class="text-sm text-slate-500">Only the owner or a manager can change these settings.</p><?php endif; ?>

  <div class="border-t border-slate-100 pt-4">
    <div class="flex items-center justify-between mb-2"><h3 class="font-semibold">Dollar rate history</h3><span class="badge bg-slate-100 text-slate-600"><?= bn(count($rates)) ?></span></div>
    <div class="overflow-x-auto"><table class="tbl">
      <thead><tr><th>Effective date</th><th class="text-right">Rate (1 USD)</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rates as $r): ?>
        <tr><td><?= te(bn_date($r['effective_on'])) ?></td><td class="text-right"><span class="badge bg-emerald-50 text-emerald-800">৳<?= bn(rtrim(rtrim(number_format((float) $r['rate'], 2), '0'), '.')) ?></span></td>
          <td class="text-right"><?php if ($canSettings): ?><form method="post" action="<?= e(url('accounting/rates/' . $r['id'] . '/delete')) ?>" data-confirm="Delete this rate?"><?= csrf_field() ?><button class="text-xs text-rose-600">Delete</button></form><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rates): ?><tr><td colspan="3" class="text-center text-slate-500 py-6">No rate added yet</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>

<?php elseif ($tab === 'facebook'): ?>
<div class="grid lg:grid-cols-2 gap-4 items-start">
  <div class="card card-b space-y-4">
    <div class="flex items-center gap-2"><h2 class="font-semibold">Facebook ad account</h2><span class="badge <?= $fb['on'] ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $fb['on'] ? 'Connected' : 'Not connected' ?></span></div>
    <p class="text-sm text-slate-700">Once connected, daily spend arrives every hour, is converted at your dollar rate and goes into Profit & loss. We only read the spend and never change your ads.</p>
    <?php if ($rate === null): ?><p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">First set the <a class="underline" href="<?= e(url('accounting')) ?>">Accounting settings</a> : set the dollar rate there first.</p><?php endif; ?>
    <?php if ($fb['error']): ?><p class="text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2"><?= te((string) $fb['error']) ?></p><?php endif; ?>
    <?php if ($fb['overlap']): ?><p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2"><?= bn($fb['overlap']) ?> days also have Facebook spend entered by hand, so it is counted twice. <a class="underline" href="<?= e(url('accounting', ['tab' => 'ads'])) ?>">Ad spend</a> : delete the hand-entered ones there.</p><?php endif; ?>
    <?php if ($canSettings): ?>
    <?php if ($fb['donors'] && $fb['token'] === ''): ?>
    <form method="post" action="<?= e(url('accounting/facebook')) ?>" class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-3 space-y-2"><?= csrf_field() ?>
      <p class="text-sm text-slate-800">Another shop of yours already has a token, and it works here too. No need to make a new one.</p>
      <div class="flex flex-wrap gap-2"><?php foreach ($fb['donors'] as $id => $d): ?><button name="from_shop" value="<?= (int) $id ?>" class="btn btn-primary"><?= htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8') ?>: use this shop's token</button><?php endforeach; ?></div>
    </form>
    <?php endif; ?>
    <form method="post" action="<?= e(url('accounting/facebook')) ?>" class="space-y-4"><?= csrf_field() ?>
      <div><label class="label" for="fb-token">Access token</label><input id="fb-token" name="fbads_token" class="input font-mono" value="<?= e($fb['token']) ?>" placeholder="EA…" autocomplete="off" spellcheck="false"></div>
      <?php if ($fb['list']): $picked = array_column($fb['accounts'], 'id'); ?>
      <fieldset class="space-y-1.5"><legend class="label">This shop's ad accounts</legend>
        <?php foreach ($fb['list'] as $a): ?><label class="flex items-start gap-2.5 rounded-lg border border-slate-200 px-3 py-2 cursor-pointer"><input type="checkbox" class="mt-1" name="accounts[]" value="<?= htmlspecialchars($a['id'], ENT_QUOTES, 'UTF-8') ?>" <?= in_array($a['id'], $picked, true) ? 'checked' : '' ?>><span class="min-w-0"><span class="font-medium"><?= htmlspecialchars($a['name'], ENT_QUOTES, 'UTF-8') ?></span> <span class="text-sm text-slate-600"><?= htmlspecialchars($a['currency'], ENT_QUOTES, 'UTF-8') ?></span><span class="block text-xs text-slate-500 num"><?= htmlspecialchars($a['id'], ENT_QUOTES, 'UTF-8') ?></span><?php foreach ($fb['donors'] as $d): if (in_array($a['id'], $d['accounts'], true)): ?><span class="block text-xs text-amber-800"><?= htmlspecialchars($d['name'], ENT_QUOTES, 'UTF-8') ?> already uses this account. Picking it here too counts the spend in both shops</span><?php endif; endforeach; ?><?php if ($a['tz'] !== '' && $a['tz'] !== 'Asia/Dhaka'): ?><span class="block text-xs text-amber-800">This account's day starts in <?= htmlspecialchars($a['tz'], ENT_QUOTES, 'UTF-8') ?> time, so daily spend is a few hours off from the Bangladesh day</span><?php endif; ?></span></label><?php endforeach; ?>
      </fieldset><?php endif; ?>
      <div class="flex flex-wrap gap-2"><button class="btn btn-primary"><?= $fb['list'] ? 'Save and fetch spend' : 'Check token' ?></button><?php if ($fb['token'] !== ''): ?><button name="forget" value="1" class="btn btn-danger" data-confirm="Remove the Facebook ad account? New spend will stop arriving.">Remove</button><?php endif; ?></div>
    </form>
    <?php endif; ?>
    <?php if ($fb['on']): ?><form method="post" action="<?= e(url('accounting/facebook/sync')) ?>" class="flex items-center gap-3 border-t border-slate-100 pt-4"><?= csrf_field() ?><button class="btn btn-sm">Fetch now</button><span class="text-xs text-slate-500">Last fetched: <?= bn_date((string) $fb['at'], true) ?></span></form><?php endif; ?>
  </div>
  <div class="card card-b space-y-3">
    <h2 class="font-semibold">Where to get the token</h2>
    <ol class="text-sm text-slate-700 list-decimal pl-5 space-y-2">
      <li><a class="text-emerald-700 underline" href="https://business.facebook.com/settings/system-users" target="_blank" rel="noopener">Business Settings → System users</a> : open it and create a system user.</li>
      <li><b>Assign assets</b> : give it this shop's ad account with the permission <b>View performance</b>।</li>
      <li><b>Generate token</b> : choose your Meta app and tick only <b>ads_read</b> , expiry Never.</li>
      <li>Copy the token and paste it in the Access token box.</li>
    </ol>
    <p class="hint">If the app has no Marketing API, ads_read will not appear. Add Marketing API to your Meta app first.</p>
  </div>
</div>

<?php else: ?>
<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" action="<?= e(url('accounting/ad-spends')) ?>" class="card card-b space-y-3 self-start">
    <?= csrf_field() ?><h2 class="font-semibold">Add ad spend</h2>
    <div class="grid grid-cols-2 gap-2">
      <div><label class="label">Date</label><input name="spent_on" type="date" class="input" value="<?= e(today()) ?>" max="<?= e(today()) ?>"></div>
      <div><label class="label">Platform</label><select name="platform" class="input"><?php foreach (AccountingService::PLATFORMS as $k => $l): ?><option value="<?= $k ?>"><?= te($l) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="grid grid-cols-3 gap-2">
      <div class="col-span-2"><label class="label">Amount</label><input name="amount" type="number" step="0.01" min="0.01" class="input num" required placeholder="e.g. 25.50"></div>
      <div><label class="label">Currency</label><select name="currency" class="input"><?php foreach (AccountingService::CURRENCIES as $k => $l): ?><option value="<?= $k ?>" <?= $currency === $k ? 'selected' : '' ?>><?= te($k) ?></option><?php endforeach; ?></select></div>
    </div>
    <div><label class="label">Campaign (optional)</label><input name="campaign" class="input" placeholder="e.g. Eid Panjabi — Sales"></div>
    <div><label class="label">Note (optional)</label><input name="note" class="input"></div>
    <p class="hint">If entered in dollars, that date's rate (<?= te($rateLabel) ?>) and <?= bn($fee) ?>% extra fee are used to convert it to taka.</p>
    <button class="btn btn-primary w-full">Add</button>
  </form>
  <div class="card lg:col-span-2 overflow-x-auto">
    <div class="card-h flex-wrap gap-2">
      <h2>Ad spend this month: <?= money($spendSum['total']) ?></h2>
      <form class="flex gap-2"><input type="hidden" name="tab" value="ads"><input type="month" name="month" class="input !py-1" value="<?= e($month) ?>"><button class="btn btn-sm">View</button></form>
    </div>
    <?php if ($spendSum['by_platform']): ?><div class="px-4 pt-2 flex flex-wrap gap-2 text-xs"><?php foreach ($spendSum['by_platform'] as $p => $t): ?><span class="badge bg-slate-100 text-slate-700"><?= te(AccountingService::PLATFORMS[$p] ?? $p) ?>: <?= money($t) ?></span><?php endforeach; ?></div><?php endif; ?>
    <table class="tbl">
      <thead><tr><th>Date</th><th>Platform</th><th class="text-right">Spend</th><th class="text-right">In taka</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($spends as $r): ?>
        <tr>
          <td class="whitespace-nowrap"><?= te(bn_date($r['spent_on'])) ?></td>
          <td><?= te(AccountingService::PLATFORMS[$r['platform']] ?? $r['platform']) ?><?php if ($r['campaign']): ?><div class="text-xs text-slate-500"><?= te($r['campaign']) ?></div><?php endif; ?><?php if ($r['source'] === 'meta'): ?><span class="badge bg-sky-100 text-sky-800">Automatic</span><?php endif; ?></td>
          <td class="text-right num whitespace-nowrap"><?= $r['currency'] === 'USD' ? '$' . bn(number_format((float) $r['amount'], 2)) : money($r['amount']) ?><?php if ($r['currency'] === 'USD'): ?><div class="text-xs text-slate-500">৳<?= bn((float) $r['rate']) ?> Rate<?= (float) $r['fee_percent'] > 0 ? ' + ' . bn((float) $r['fee_percent']) . '%' : '' ?></div><?php endif; ?></td>
          <td class="text-right num font-medium"><?= money($r['amount_bdt']) ?></td>
          <td class="text-right"><?php if ($r['source'] !== 'meta'): ?><form method="post" action="<?= e(url('accounting/ad-spends/' . $r['id'] . '/delete')) ?>" data-confirm="Delete this expense?"><?= csrf_field() ?><button class="text-xs text-rose-600">Delete</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$spends): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">No ad spend added this month</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
