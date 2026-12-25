<?php include __DIR__ . '/_nav.php'; $c = $edit ?? []; ?>
<div class="grid lg:grid-cols-3 gap-4">
  <div class="card lg:col-span-2 overflow-x-auto">
    <table class="tbl">
      <tr><th>Category</th><th>Link</th><th>Products</th><th>Order</th><th></th></tr>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td class="flex items-center gap-2"><?php if ($r['image']): ?><img src="<?= e($r['image']) ?>" alt="" class="w-8 h-8 rounded object-cover"><?php endif; ?><?= te($r['name']) ?></td>
        <td class="text-xs font-mono text-slate-500">/c/<?= te($r['slug']) ?></td>
        <td class="num"><?= bn($r['products']) ?></td>
        <td class="num"><?= bn($r['sort']) ?></td>
        <td class="text-right whitespace-nowrap">
          <a href="<?= e(url('store/categories', ['edit' => $r['id']])) ?>" class="btn btn-sm">Edit</a>
          <form method="post" action="<?= e(url('store/categories/' . $r['id'] . '/delete')) ?>" class="inline" data-confirm="Delete this category? Its products will be kept."><?= csrf_field() ?><button class="btn btn-sm text-rose-700">Delete</button></form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">No categories yet</td></tr><?php endif; ?>
    </table>
  </div>
  <form method="post" action="<?= e(url($c ? 'store/categories/' . $c['id'] : 'store/categories')) ?>" class="card card-b space-y-3 self-start">
    <?= csrf_field() ?><h2 class="font-semibold"><?= $c ? 'Edit category' : 'New category' ?></h2>
    <div><label class="label">Name *</label><input name="name" class="input" required value="<?= e(old('name', $c['name'] ?? '')) ?>" placeholder="e.g. Saree"></div>
    <div><label class="label">Link (optional)</label><input name="slug" class="input font-mono" value="<?= e(old('slug', $c['slug'] ?? '')) ?>" placeholder="Made from the name"></div>
    <div><label class="label">Image (optional)</label><?= App\Core\View::partial('store/admin/_image', ['name' => 'image', 'value' => (string) ($c['image'] ?? ''), 'folder' => 'categories']) ?></div>
    <div><label class="label">Order (smaller numbers first)</label><input name="sort" type="number" class="input num" value="<?= e(old('sort', $c['sort'] ?? 0)) ?>"></div>
    <div class="flex gap-2"><button class="btn btn-primary">Save</button><?php if ($c): ?><a href="<?= e(url('store/categories')) ?>" class="btn">Cancelled</a><?php endif; ?></div>
    <p class="hint">Choose categories from the product's edit page. Only categories with published products appear in the store menu.</p>
  </form>
</div>
