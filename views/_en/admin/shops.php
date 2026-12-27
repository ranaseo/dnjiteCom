<?php
$wa = fn(string $phone, string $text) => 'https://wa.me/88' . $phone . '?text=' . rawurlencode($text);
$badge = ['active' => ['Active', 'bg-green-100 text-green-800'], 'rejected' => ['Rejected', 'bg-slate-200 text-slate-700'], 'suspended' => ['Suspended', 'bg-rose-100 text-rose-800']];
$pstat = ['approved' => ['Approved', 'bg-green-100 text-green-800'], 'rejected' => ['Rejected', 'bg-slate-200 text-slate-700']];
$planName = fn(string $k) => $k === 'free' ? 'Free (own shop)' : ($k === 'trial' ? 'Free trial' : ($plans[$k]['name'] ?? $k));
?>
<?php include __DIR__ . '/_nav.php'; ?>
<div>
  <p class="text-sm text-slate-500 mt-1">People who signed up from the homepage or login page. They can't enter the panel until you approve them.</p>
</div>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>Waiting <span class="badge bg-amber-100 text-amber-800"><?= bn(count($waiting)) ?></span></h2></div>
  <table class="tbl">
    <thead><tr><th>Shop</th><th>Owner</th><th>Mobile</th><th>Requested</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($waiting as $s): ?>
      <tr>
        <td class="font-medium"><?= te($s['name']) ?></td>
        <td><?= te($s['owner']) ?><?php if ($s['email']): ?><div class="text-xs text-slate-500"><?= te($s['email']) ?></div><?php endif; ?></td>
        <td class="num"><?= te($s['phone']) ?> <a class="text-xs" href="<?= e($wa((string) $s['phone'], '')) ?>" target="_blank" rel="noopener">WhatsApp</a></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['created_at'], true) ?></td>
        <td class="text-right whitespace-nowrap">
          <form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/approve')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Approve</button></form>
          <form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/reject')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-danger" data-confirm="Reject this request?">Reject</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$waiting): ?><tr><td colspan="5" class="text-center text-slate-500 py-10">No requests right now</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php if ($payments): ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>Plan payments</h2><span class="text-xs text-slate-500">Match the TrxID and amount in your bKash/Nagad app first</span></div>
  <table class="tbl">
    <thead><tr><th>Shop</th><th>Plan</th><th class="text-right">Amount</th><th>TrxID</th><th>Sent from</th><th>Time</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
      <tr>
        <td class="font-medium"><?= te($p['shop']) ?></td>
        <td><?= te($planName((string) $p['plan'])) ?>, <?= bn($p['months']) ?> Month</td>
        <td class="text-right num font-medium"><?= money($p['amount']) ?></td>
        <td><span class="font-mono select-all"><?= te($p['trx']) ?></span><div class="text-xs text-slate-500"><?= $p['method'] === 'bkash' ? 'bKash' : 'Nagad' ?></div></td>
        <td class="num"><?= te($p['sender'] ?: '—') ?></td>
        <td class="text-xs text-slate-500"><?= bn_date($p['created_at'], true) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php if ($p['status'] === 'pending'): ?>
          <form method="post" action="<?= e(url('admin/payments/' . $p['id'])) ?>" class="inline"><?= csrf_field() ?><button name="decision" value="approve" class="btn btn-sm btn-primary">Money received</button></form>
          <form method="post" action="<?= e(url('admin/payments/' . $p['id'])) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="note" value="TrxID বা টাকার পরিমাণ মেলেনি"><button name="decision" value="reject" class="btn btn-sm btn-danger" data-confirm="Reject this payment as not matching?">No match</button></form>
          <?php else: [$pl, $pc] = $pstat[$p['status']]; ?><span class="badge <?= $pc ?>"><?= te($pl) ?></span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php if ($domains): ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>Domains to activate by hand</h2><span class="text-xs text-slate-500">Add it in Vercel → dnjitecom → Domains, then press the button</span></div>
  <table class="tbl"><tbody>
  <?php foreach ($domains as $d): ?><tr><td class="font-mono select-all"><?= te($d['host']) ?></td><td><?= te($d['shop']) ?></td><td class="text-right"><form method="post" action="<?= e(url('admin/domains/' . $d['id'] . '/active')) ?>"><?= csrf_field() ?><button class="btn btn-sm" data-confirm="Is it added in Vercel and does the domain open?">It is live</button></form></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>All shops</h2></div>
  <table class="tbl">
    <thead><tr><th>Shop</th><th>Owner</th><th>Mobile</th><th class="text-right">Orders</th><th>Plan</th><th>Status</th><th>Opened</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($others as $s): [$bl, $bc] = $badge[$s['status']] ?? [$s['status'], 'bg-slate-100 text-slate-600']; ?>
      <tr>
        <td class="font-medium"><?= te($s['name']) ?></td>
        <td><?= te($s['owner']) ?></td>
        <td class="num"><?= te($s['phone']) ?></td>
        <td class="text-right num"><?= bn($s['orders']) ?></td>
        <td>
          <details><summary class="cursor-pointer"><?= te($planName((string) $s['plan'])) ?><?php if ($s['plan'] !== 'free' && $s['plan_expires_at']): ?> <span class="text-xs <?= strtotime((string) $s['plan_expires_at']) < time() ? 'text-rose-700' : 'text-slate-500' ?>"><?= bn_date($s['plan_expires_at']) ?></span><?php endif; ?></summary>
            <form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/plan')) ?>" class="flex gap-1.5 mt-2"><?= csrf_field() ?>
              <select name="plan" class="input !w-auto !py-1 text-xs"><?php foreach (['free', 'trial', 'p1', 'p2', 'p3'] as $k): ?><option value="<?= $k ?>" <?= $s['plan'] === $k ? 'selected' : '' ?>><?= te($planName($k)) ?></option><?php endforeach; ?></select>
              <input type="date" name="until" class="input !w-auto !py-1 text-xs" value="<?= $s['plan_expires_at'] ? e(substr((string) $s['plan_expires_at'], 0, 10)) : '' ?>" aria-label="Plan end date"><button class="btn btn-sm">Save</button></form>
          </details>
        </td>
        <td><span class="badge <?= $bc ?>"><?= te($bl) ?></span></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['created_at']) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php $mine = (string) $s['phone'] === (string) auth()['phone']; ?>
          <?php if ($s['status'] === 'active' && !$mine): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/suspend')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-danger" data-confirm="Suspend this shop? The owner will be locked out; the data stays.">Suspend</button></form>
          <?php elseif ($s['status'] === 'suspended'): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/resume')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">Reactivate</button></form><?php endif; ?>
          <?php if ($s['status'] === 'rejected'): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/approve')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">Approve</button></form>
          <?php elseif ($s['status'] === 'active' && $s['phone'] && !$mine): ?><a class="text-xs" href="<?= e($wa((string) $s['phone'], 'আসসালামু আলাইকুম, DNJ IT eCom-এ আপনার দোকান চালু হয়েছে। লগইন করুন: ' . url('login'))) ?>" target="_blank" rel="noopener">Tell them on WhatsApp</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
