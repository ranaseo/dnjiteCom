<div class="flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-semibold text-slate-900">Products & stock</h1>
    <?php if (can('cost.view')): ?><p class="text-sm text-slate-500">Total cost of stock: <span class="num font-medium"><?= money($stockValue) ?></span></p><?php endif; ?>
  </div>
  <div class="flex gap-2">
    <form class="flex gap-2"><input name="q" class="input" value="<?= e($q) ?>" placeholder="Name, SKU, barcode"><button class="btn">Search</button></form>
    <a href="<?= e(url('products', ['low' => 1])) ?>" class="btn">Low stock</a>
    <?php if (can('products.manage')): ?><a href="<?= e(url('products/create')) ?>" class="btn btn-primary">+ Product</a><?php endif; ?>
  </div>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>Products</th><th>SKU</th><th class="text-right">Sale price</th><?php if (can('cost.view')): ?><th class="text-right">Cost price</th><th class="text-right">Margin</th><?php endif; ?><th class="text-right">Stock</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($products as $p): $low = $p['stock'] <= $p['low_stock_alert']; $margin = (float) $p['sale_price'] > 0 ? ((float) $p['sale_price'] - (float) $p['cost_price']) / (float) $p['sale_price'] * 100 : 0; ?>
      <tr class="<?= (int) $p['is_active'] === 0 ? 'opacity-50' : '' ?>">
        <td class="font-medium"><?= te($p['name']) ?></td>
        <td class="text-slate-500"><?= te($p['sku'] ?? '—') ?></td>
        <td class="text-right num"><?= money($p['sale_price']) ?></td>
        <?php if (can('cost.view')): ?><td class="text-right num text-slate-600"><?= money($p['cost_price']) ?></td><td class="text-right num"><?= bn((int) round($margin)) ?>%</td><?php endif; ?>
        <td class="text-right"><span class="badge <?= $p['stock'] <= 0 ? 'bg-rose-100 text-rose-700' : ($low ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700') ?> num"><?= bn($p['stock']) ?></span></td>
        <td class="text-right"><?php if (can('products.manage')): ?><a href="<?= e(url('products/' . $p['id'] . '/edit')) ?>" class="text-sm">Edit</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$products): ?><tr><td colspan="7" class="text-center py-8 text-slate-500">No products. <a href="<?= e(url('products/create')) ?>">Add your first product</a></td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
