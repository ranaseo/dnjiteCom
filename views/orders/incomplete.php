<?php
use App\Services\IncompleteService;
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-semibold text-slate-900">অসম্পূর্ণ অর্ডার</h1>
    <p class="text-sm text-slate-500">ওয়েবসাইটের চেকআউটে ফোন নম্বর দিয়ে অর্ডার না করে চলে গেছেন — ফোন করলে অনেকেই অর্ডার করেন।</p>
  </div>
</div>

<?php if (!$hasSnippet): ?>
<div class="card card-b bg-amber-50 border-amber-200 text-sm text-amber-900">
  এখনো কোনো ওয়েবসাইট থেকে অসম্পূর্ণ অর্ডার আসছে না। <b>সেটিংস → ওয়েবসাইট সংযোগ</b>-এ আপনার স্টোরের পাশে একটা ছোট স্ক্রিপ্ট আছে — সেটা ওয়েবসাইটে বসালে এখানে তালিকা আসবে।
  <?php if (can('settings.manage')): ?><a href="<?= e(url('settings', ['tab' => 'integrations'])) ?>" class="underline ml-1">সেখানে যান →</a><?php endif; ?>
</div>
<?php endif; ?>

<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach (IncompleteService::STATUSES as $k => $label): ?>
    <a href="<?= e(url('incomplete-orders', ['status' => $k])) ?>" class="tab <?= $status === $k ? 'tab-on' : '' ?>"><?= e($label) ?> <span class="text-xs text-slate-400"><?= bn($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</div>

<div class="card overflow-x-auto">
  <table class="tbl">
    <tr><th>গ্রাহক</th><th>ঠিকানা</th><th>পণ্য</th><th class="text-right">মোট</th><th>আগের অর্ডার</th><th>সময়</th><th></th></tr>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-slate-500 py-8">কিছু নেই</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $items = json_decode((string) $r['items'], true) ?: []; $h = $history[$r['phone']] ?? null; ?>
    <tr>
      <td><div class="font-medium"><?= e($r['name'] ?: '—') ?></div>
        <a href="tel:<?= e($r['phone']) ?>" class="font-mono text-sm"><?= e($r['phone']) ?></a></td>
      <td class="text-sm max-w-64"><?= e($r['address'] ?: '—') ?></td>
      <td class="text-sm">
        <?php foreach ($items as $i): ?><div><?= e($i['name']) ?> <span class="text-slate-400">× <?= bn($i['qty']) ?></span></div><?php endforeach; ?>
        <?php if (!$items): ?><span class="text-slate-400">—</span><?php endif; ?>
      </td>
      <td class="text-right num"><?= (float) $r['total'] > 0 ? money($r['total']) : '—' ?></td>
      <td class="text-sm"><?php if ($h): ?><?= bn($h['orders']) ?>টা অর্ডার, <?= bn($h['delivered']) ?>টা ডেলিভারড<?php else: ?><span class="text-slate-400">নতুন গ্রাহক</span><?php endif; ?></td>
      <td class="text-xs text-slate-500 whitespace-nowrap"><?= e(bn_date((string) $r['updated_at'], true)) ?></td>
      <td class="whitespace-nowrap">
        <?php if ($r['status'] === 'open'): ?>
          <div class="flex gap-1.5">
            <a href="tel:<?= e($r['phone']) ?>" class="btn btn-sm">📞 কল</a>
            <form method="post" action="<?= e(url('incomplete-orders/' . $r['id'] . '/convert')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary">অর্ডার বানান</button></form>
            <form method="post" action="<?= e(url('incomplete-orders/' . $r['id'] . '/dismiss')) ?>"><?= csrf_field() ?><button class="btn btn-sm">বাদ</button></form>
          </div>
        <?php elseif ($r['status'] === 'converted' && $r['order_id']): ?>
          <a href="<?= e(url('orders/' . $r['order_id'])) ?>" class="text-sm">অর্ডার দেখুন →</a>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<p class="hint">একই নম্বরে পরে অর্ডার এলে (ওয়েবসাইট বা প্যানেল থেকে) এখানে নিজে থেকে "অর্ডার হয়েছে" হয়ে যায়।</p>
