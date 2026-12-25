<div class="flex items-center justify-between flex-wrap gap-2">
  <h1 class="text-xl font-semibold text-slate-900">Messenger orders</h1>
  <div class="flex gap-1 bg-slate-100 rounded-xl p-1">
    <a href="<?= e(url('messenger')) ?>" class="tab <?= $tab === 'pending' ? 'tab-on' : '' ?>">Drafts <?php if ($pendingCount): ?><span class="badge bg-emerald-600 text-white"><?= bn($pendingCount) ?></span><?php endif; ?></a>
    <a href="<?= e(url('messenger', ['tab' => 'done'])) ?>" class="tab <?= $tab === 'done' ? 'tab-on' : '' ?>">Done</a>
  </div>
</div>
<?php if ($reviewer): ?>
<div class="card card-b bg-sky-50 border-sky-200 text-sm">Test account for app review. Send the test message to the Page (Name: Test User, 01712345678, address), then refresh this page. Only test drafts are shown here.</div>
<?php elseif (!$connected): ?>
<div class="card card-b bg-amber-50 border-amber-200 text-sm">No Facebook Page is connected yet. <a class="text-emerald-700 font-medium" href="<?= e(url('settings', ['tab' => 'messenger'])) ?>">Settings → Messenger</a> : connect your Page there. When a customer sends a mobile number and address on Messenger, a draft order appears here automatically.</div>
<?php endif; ?>
<p class="text-sm text-slate-500">When a customer sends a mobile number to your Page, a draft is made from their messages of the last 48 hours: name, address and product. Check it and click "Create order". The form opens filled in; choose the product and save. Once that number has an order, the draft moves to "Done" by itself.</p>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>Customer</th><th>Address</th><th>Last message</th><?php if ($tab === 'pending'): ?><th>Delivery ratio</th><th></th><?php else: ?><th>Status</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $fr = $ratios[$r['id']] ?? null; ?>
      <tr>
        <td class="whitespace-nowrap">
          <div class="font-medium"><?= te($r['name'] ?: ($r['profile_name'] ?: '—')) ?></div>
          <?php if ($r['profile_name'] && $r['name'] && $r['profile_name'] !== $r['name']): ?><div class="text-xs text-slate-500">FB: <?= te($r['profile_name']) ?></div><?php endif; ?>
          <div class="text-sm font-mono"><?= te((string) $r['phone']) ?></div>
          <div class="text-xs text-slate-400"><?= te(bn_date((string) $r['updated_at'], true)) ?></div>
        </td>
        <td class="text-sm max-w-64"><?= te((string) $r['address']) ?><?php if ($r['product']): ?><div class="text-xs text-slate-500 mt-1">Product: <?= te($r['product']) ?><?= $r['qty'] ? ' × ' . bn($r['qty']) : '' ?></div><?php endif; ?></td>
        <td class="text-sm text-slate-600 max-w-72"><div class="line-clamp-3"><?= te((string) $r['last_text']) ?></div><a class="text-xs text-emerald-700" href="<?= e(url('messenger/' . $r['id'])) ?>">Full conversation (<?= bn($r['messages']) ?>) →</a></td>
        <?php if ($tab === 'pending'): ?>
        <td class="whitespace-nowrap text-sm"><?php if ($fr && $fr['total'] > 0): ?><span class="badge <?= $fr['rate'] >= 80 ? 'bg-green-100 text-green-800' : ($fr['rate'] >= 50 ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') ?>"><?= bn($fr['rate']) ?>%</span> <span class="text-xs text-slate-500"><?= bn($fr['delivered']) ?>/<?= bn($fr['total']) ?></span><?php else: ?><span class="text-xs text-slate-400">New customer</span><?php endif; ?></td>
        <td class="text-right whitespace-nowrap">
          <form method="post" action="<?= e(url('messenger/' . $r['id'] . '/convert')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Create order</button></form>
          <?php if (!$reviewer): ?><form method="post" action="<?= e(url('messenger/' . $r['id'] . '/dismiss')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">Dismiss</button></form><?php endif; ?>
        </td>
        <?php else: ?>
        <td class="text-sm"><?= $r['status'] === 'converted' ? '<span class="badge bg-green-100 text-green-800">Order ' . te((string) $r['invoice']) . '</span>' : '<span class="badge bg-slate-100 text-slate-600">Dismissed</span>' ?></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-slate-500 py-10"><?= $tab === 'pending' ? 'No drafts yet' : 'Nothing here' ?></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
