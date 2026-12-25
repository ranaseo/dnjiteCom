<?php
use App\Services\IncompleteService;
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-semibold text-slate-900">Incomplete orders</h1>
    <p class="text-sm text-slate-500">These people entered a phone number at your website checkout but left without ordering. Many will order if you call them.</p>
  </div>
</div>

<?php if (!$hasSnippet): ?>
<div class="card card-b bg-amber-50 border-amber-200 text-sm text-amber-900">
  No incomplete orders are coming from a website yet. <b>Settings → Website connection</b>has a small script next to your store. Add it to your website and the list will appear here.
  <?php if (can('settings.manage')): ?><a href="<?= e(url('settings', ['tab' => 'integrations'])) ?>" class="underline ml-1">Go there →</a><?php endif; ?>
</div>
<?php endif; ?>

<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach (IncompleteService::STATUSES as $k => $label): ?>
    <a href="<?= e(url('incomplete-orders', ['status' => $k])) ?>" class="tab <?= $status === $k ? 'tab-on' : '' ?>"><?= te($label) ?> <span class="text-xs text-slate-400"><?= bn($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</div>

<div class="card overflow-x-auto">
  <table class="tbl">
    <tr><th>Customer</th><th>Address</th><th>Products</th><th class="text-right">Total</th><th>Previous orders</th><th>Time</th><th></th></tr>
    <?php if (!$rows): ?><tr><td colspan="7" class="text-center text-slate-500 py-8">Nothing here</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $items = json_decode((string) $r['items'], true) ?: []; $h = $history[$r['phone']] ?? null; ?>
    <tr>
      <td><div class="font-medium"><?= te($r['name'] ?: '—') ?></div>
        <a href="tel:<?= e($r['phone']) ?>" class="font-mono text-sm"><?= te($r['phone']) ?></a></td>
      <td class="text-sm max-w-64"><?= te($r['address'] ?: '—') ?></td>
      <td class="text-sm">
        <?php foreach ($items as $i): ?><div><?= te($i['name']) ?> <span class="text-slate-400">× <?= bn($i['qty']) ?></span></div><?php endforeach; ?>
        <?php if (!$items): ?><span class="text-slate-400">—</span><?php endif; ?>
      </td>
      <td class="text-right num"><?= (float) $r['total'] > 0 ? money($r['total']) : '—' ?></td>
      <td class="text-sm"><?php if ($h): ?><?= bn($h['orders']) ?> orders, <?= bn($h['delivered']) ?> delivered<?php else: ?><span class="text-slate-400">New customer</span><?php endif; ?></td>
      <td class="text-xs text-slate-500 whitespace-nowrap"><?= te(bn_date((string) $r['updated_at'], true)) ?></td>
      <td class="whitespace-nowrap">
        <?php if ($r['status'] === 'open'): ?>
          <div class="flex gap-1.5">
            <a href="tel:<?= e($r['phone']) ?>" class="btn btn-sm">📞 Call</a>
            <form method="post" action="<?= e(url('incomplete-orders/' . $r['id'] . '/convert')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary">Create order</button></form>
            <form method="post" action="<?= e(url('incomplete-orders/' . $r['id'] . '/dismiss')) ?>"><?= csrf_field() ?><button class="btn btn-sm">Dismiss</button></form>
          </div>
        <?php elseif ($r['status'] === 'converted' && $r['order_id']): ?>
          <a href="<?= e(url('orders/' . $r['order_id'])) ?>" class="text-sm">View order →</a>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<p class="hint">When the same number orders later (on the website or in the panel), it changes to "Ordered" here by itself.</p>
