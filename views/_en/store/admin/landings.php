<?php include __DIR__ . '/_nav.php'; ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>Landing pages</h2><a href="<?= e(url('store/landing/new')) ?>" class="btn btn-sm btn-primary">Create new</a></div>
  <?php if (!$rows): ?>
    <div class="p-8 text-center text-slate-600 max-w-lg mx-auto"><p>A sales page for one product with an order form. Use it as the link in your Facebook or TikTok ads; orders arrive straight in the panel.</p><a href="<?= e(url('store/landing/new')) ?>" class="btn btn-primary mt-4">Create the first one</a></div>
  <?php else: ?>
  <table class="tbl">
    <thead><tr><th>Page</th><th class="text-right">Views</th><th class="text-right">Orders</th><th class="text-right">Order rate</th><th class="text-right">On delivery</th><th class="text-right">Sale</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $l): $live = $base . '/l/' . rawurlencode((string) $l['slug']); ?>
      <tr>
        <td><a class="font-medium" href="<?= e(url('store/landing/' . $l['id'])) ?>"><?= te($l['title']) ?></a> <?php if (!$l['is_published']): ?><span class="badge bg-slate-100 text-slate-600">Drafts</span><?php endif; ?><div class="text-xs text-slate-500"><?= te($l['product'] ?? 'Product was deleted') ?></div></td>
        <td class="text-right num"><?= bn($l['views']) ?></td>
        <td class="text-right num"><?= bn($l['orders']) ?></td>
        <td class="text-right num"><?= (int) $l['views'] > 0 ? bn(round($l['orders'] * 100 / $l['views'], 1)) . '%' : '—' ?></td>
        <td class="text-right num"><?= bn($l['delivered']) ?></td>
        <td class="text-right num"><?= money($l['sales']) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php if ($l['is_published'] && $base): ?><a class="btn btn-sm" target="_blank" rel="noopener" href="<?= e($live) ?>">Open ↗</a><?php endif; ?>
          <form method="post" action="<?= e(url('store/landing/' . $l['id'] . '/copy')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">Copy</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
