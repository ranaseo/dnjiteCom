<div class="flex items-center justify-between flex-wrap gap-2">
  <h1 class="text-xl font-semibold text-slate-900">মেসেঞ্জার অর্ডার</h1>
  <div class="flex gap-1 bg-slate-100 rounded-xl p-1">
    <a href="<?= e(url('messenger')) ?>" class="tab <?= $tab === 'pending' ? 'tab-on' : '' ?>">খসড়া <?php if ($pendingCount): ?><span class="badge bg-emerald-600 text-white"><?= bn($pendingCount) ?></span><?php endif; ?></a>
    <a href="<?= e(url('messenger', ['tab' => 'done'])) ?>" class="tab <?= $tab === 'done' ? 'tab-on' : '' ?>">শেষ হয়েছে</a>
  </div>
</div>
<?php if ($reviewer): ?>
<div class="card card-b bg-sky-50 border-sky-200 text-sm">Test account for app review. Send the test message to the Page (Name: Test User, 01712345678, address), then refresh this page. Only test drafts are shown here. <b>পুরো কথোপকথন</b> = Full conversation, <b>অর্ডার বানান</b> = Create order.</div>
<?php elseif (!$connected): ?>
<div class="card card-b bg-amber-50 border-amber-200 text-sm">ফেসবুক পেজ এখনো যুক্ত হয়নি। <a class="text-emerald-700 font-medium" href="<?= e(url('settings', ['tab' => 'messenger'])) ?>">সেটিংস → Messenger</a> থেকে পেজ যুক্ত করুন — তারপর কাস্টমার মেসেঞ্জারে মোবাইল নম্বর আর ঠিকানা দিলে এখানে নিজে থেকে খসড়া অর্ডার আসবে।</div>
<?php endif; ?>
<p class="text-sm text-slate-500">কাস্টমার পেজে মোবাইল নম্বর দিলে তার শেষ ৪৮ ঘণ্টার মেসেজ থেকে নাম, ঠিকানা, পণ্য আলাদা করে খসড়া বানানো হয়। দেখে "অর্ডার বানান" চাপুন — ফর্মে সব বসানো থাকবে, পণ্য বাছাই করে সেভ করুন। একই নম্বরে অর্ডার হলে খসড়া নিজে থেকে "শেষ হয়েছে"-তে যায়।</p>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>গ্রাহক</th><th>ঠিকানা</th><th>শেষ মেসেজ</th><?php if ($tab === 'pending'): ?><th>ডেলিভারি রেশিও</th><th></th><?php else: ?><th>অবস্থা</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $fr = $ratios[$r['id']] ?? null; ?>
      <tr>
        <td class="whitespace-nowrap">
          <div class="font-medium"><?= e($r['name'] ?: ($r['profile_name'] ?: '—')) ?></div>
          <?php if ($r['profile_name'] && $r['name'] && $r['profile_name'] !== $r['name']): ?><div class="text-xs text-slate-500">FB: <?= e($r['profile_name']) ?></div><?php endif; ?>
          <div class="text-sm font-mono"><?= e((string) $r['phone']) ?></div>
          <div class="text-xs text-slate-400"><?= e(bn_date((string) $r['updated_at'], true)) ?></div>
        </td>
        <td class="text-sm max-w-64"><?= e((string) $r['address']) ?><?php if ($r['product']): ?><div class="text-xs text-slate-500 mt-1">পণ্য: <?= e($r['product']) ?><?= $r['qty'] ? ' × ' . bn($r['qty']) : '' ?></div><?php endif; ?></td>
        <td class="text-sm text-slate-600 max-w-72"><div class="line-clamp-3"><?= e((string) $r['last_text']) ?></div><a class="text-xs text-emerald-700" href="<?= e(url('messenger/' . $r['id'])) ?>">পুরো কথোপকথন (<?= bn($r['messages']) ?>) →</a></td>
        <?php if ($tab === 'pending'): ?>
        <td class="whitespace-nowrap text-sm"><?php if ($fr && $fr['total'] > 0): ?><span class="badge <?= $fr['rate'] >= 80 ? 'bg-green-100 text-green-800' : ($fr['rate'] >= 50 ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') ?>"><?= bn($fr['rate']) ?>%</span> <span class="text-xs text-slate-500"><?= bn($fr['delivered']) ?>/<?= bn($fr['total']) ?></span><?php else: ?><span class="text-xs text-slate-400">নতুন গ্রাহক</span><?php endif; ?></td>
        <td class="text-right whitespace-nowrap">
          <form method="post" action="<?= e(url('messenger/' . $r['id'] . '/convert')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-primary">অর্ডার বানান</button></form>
          <?php if (!$reviewer): ?><form method="post" action="<?= e(url('messenger/' . $r['id'] . '/dismiss')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">বাদ</button></form><?php endif; ?>
        </td>
        <?php else: ?>
        <td class="text-sm"><?= $r['status'] === 'converted' ? '<span class="badge bg-green-100 text-green-800">অর্ডার ' . e((string) $r['invoice']) . '</span>' : '<span class="badge bg-slate-100 text-slate-600">বাদ দেওয়া</span>' ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-slate-500 py-10"><?= $tab === 'pending' ? 'এখনো কোনো খসড়া নেই' : 'কিছু নেই' ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
