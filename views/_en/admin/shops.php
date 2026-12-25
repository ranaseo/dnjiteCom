<?php
$wa = fn(string $phone, string $text) => 'https://wa.me/88' . $phone . '?text=' . rawurlencode($text);
$badge = ['active' => ['Active', 'bg-green-100 text-green-800'], 'rejected' => ['Rejected', 'bg-slate-200 text-slate-700']];
?>
<div>
  <h1 class="text-xl font-semibold text-slate-900">Shop requests</h1>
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
<div class="card overflow-x-auto">
  <div class="card-h"><h2>All shops</h2></div>
  <table class="tbl">
    <thead><tr><th>Shop</th><th>Owner</th><th>Mobile</th><th class="text-right">Orders</th><th>Status</th><th>Opened</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($others as $s): [$bl, $bc] = $badge[$s['status']] ?? [$s['status'], 'bg-slate-100 text-slate-600']; ?>
      <tr>
        <td class="font-medium"><?= te($s['name']) ?></td>
        <td><?= te($s['owner']) ?></td>
        <td class="num"><?= te($s['phone']) ?></td>
        <td class="text-right num"><?= bn($s['orders']) ?></td>
        <td><span class="badge <?= $bc ?>"><?= te($bl) ?></span></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['created_at']) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php if ($s['status'] === 'rejected'): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/approve')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">Approve</button></form>
          <?php elseif ($s['phone'] && (string) $s['phone'] !== (string) auth()['phone']): ?><a class="text-xs" href="<?= e($wa((string) $s['phone'], 'আসসালামু আলাইকুম, DNJ IT eCom-এ আপনার দোকান চালু হয়েছে। লগইন করুন: ' . url('login'))) ?>" target="_blank" rel="noopener">Tell them on WhatsApp</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
