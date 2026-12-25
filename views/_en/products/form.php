<?php
$p = $product ?? [];
$v = fn($k, $d = '') => old($k, $p[$k] ?? $d);
$imgs = json_decode((string) ($p['images'] ?? ''), true);
$imagesText = (string) old('images', is_array($imgs) ? implode("\n", $imgs) : '');
$reasons = ['opening' => 'Opening stock', 'purchase' => 'Purchase', 'sale' => 'Sale', 'return' => 'Return', 'adjust' => 'Adjustment', 'damage' => 'Damaged', 'booking_cancelled' => 'Booking cancelled'];
?>
<div class="flex items-center justify-between"><h1 class="text-xl font-semibold text-slate-900"><?= te($title) ?></h1><a href="<?= e(url('products')) ?>" class="btn">← List</a></div>
<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" action="<?= e($product ? url('products/' . $p['id']) : url('products')) ?>" class="card card-b lg:col-span-2 grid sm:grid-cols-2 gap-4">
    <?= csrf_field() ?>
    <div class="sm:col-span-2"><label class="label">Product name *</label><input name="name" class="input" required value="<?= e($v('name')) ?>"></div>
    <div><label class="label">SKU</label><input name="sku" class="input" value="<?= e($v('sku')) ?>"><p class="hint">If it matches the WooCommerce SKU, website orders reduce stock automatically</p></div>
    <div><label class="label">Barcode</label><input name="barcode" class="input" value="<?= e($v('barcode')) ?>"></div>
    <div><label class="label">Sale price (৳)</label><input name="sale_price" type="number" step="0.01" min="0" class="input num" value="<?= e($v('sale_price', 0)) ?>"></div>
    <div><label class="label">Cost price (৳)</label><input name="cost_price" type="number" step="0.01" min="0" class="input num" value="<?= e($v('cost_price', 0)) ?>"><p class="hint">Needed for profit</p></div>
    <div><label class="label">Low stock alert</label><input name="low_stock_alert" type="number" min="0" class="input num" value="<?= e($v('low_stock_alert', 5)) ?>"></div>
    <div><label class="label">Weight (kg)</label><input name="weight_kg" type="number" step="0.1" min="0.1" class="input num" value="<?= e($v('weight_kg', 0.5)) ?>"></div>
    <?php if (!$product): ?><div><label class="label">Opening stock</label><input name="opening_stock" type="number" class="input num" value="0"></div><?php endif; ?>
    <div class="sm:col-span-2 border-t border-slate-100 pt-4"><h2 class="font-semibold">Online store</h2><p class="hint">How it looks in your <a href="<?= e(url('store')) ?>" class="text-emerald-700">online store</a>  </p></div>
    <div><label class="label">Category</label><select name="category_id" class="input"><option value="">— None —</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $v('category_id', 0) === (int) $c['id'] ? 'selected' : '' ?>><?= te($c['name']) ?></option><?php endforeach; ?></select><?php if (!$categories): ?><p class="hint"><a href="<?= e(url('store/categories')) ?>" class="text-emerald-700">Create categories →</a></p><?php endif; ?></div>
    <div><label class="label">Old price (crossed out, optional)</label><input name="compare_price" type="number" step="0.01" min="0" class="input num" value="<?= e($v('compare_price', 0)) ?>"><p class="hint">If higher than the sale price, "% off" is shown</p></div>
    <div class="sm:col-span-2" data-images-field>
      <label class="label">Images</label>
      <div class="flex flex-wrap gap-2 mb-2" data-thumbs></div>
      <textarea name="images" rows="2" class="input font-mono text-xs" placeholder="One image link per line, or upload"><?= e($imagesText) ?></textarea>
      <div class="flex items-center gap-2 mt-2"><label class="btn btn-sm cursor-pointer">Upload images<input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple class="hidden" data-upload="products"></label><span class="hint !mt-0">The first image is the main one. Square (1000×1000) works best.</span></div>
    </div>
    <div class="sm:col-span-2"><label class="label">Description</label><textarea name="description" rows="5" class="input"><?= e($v('description')) ?></textarea></div>
    <div><label class="label">Link (optional)</label><input name="slug" class="input font-mono" value="<?= e($v('slug')) ?>" placeholder="Made from the name"></div>
    <div class="flex flex-col justify-end gap-2 text-sm">
      <label class="flex items-center gap-2"><input type="hidden" name="is_published" value="0"><input type="checkbox" name="is_published" value="1" <?= (int) $v('is_published', 1) === 1 ? 'checked' : '' ?>> Show in online store</label>
      <label class="flex items-center gap-2"><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" <?= (int) $v('is_featured', 0) === 1 ? 'checked' : '' ?>> Show in "Featured products" on the homepage</label>
    </div>
    <div class="flex items-center gap-2 sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" id="is_active" name="is_active" value="1" <?= (int) $v('is_active', 1) === 1 ? 'checked' : '' ?>><label for="is_active" class="text-sm">Active (shown in the order form)</label></div>
    <div class="sm:col-span-2"><button class="btn btn-primary">Save</button></div>
  </form>

  <?php if ($product): ?>
  <div class="space-y-4">
    <div class="card card-b">
      <div class="text-sm text-slate-500">Current stock</div>
      <div class="text-3xl font-semibold num"><?= bn($p['stock']) ?></div>
      <form method="post" action="<?= e(url('products/' . $p['id'] . '/stock')) ?>" class="mt-4 space-y-2">
        <?= csrf_field() ?>
        <div class="grid grid-cols-2 gap-2">
          <input name="qty" type="number" class="input num" placeholder="+10 or -2" required>
          <select name="reason" class="input"><option value="purchase">Purchase</option><option value="adjust">Adjustment</option><option value="damage">Damaged</option><option value="return">Return</option></select>
        </div>
        <input name="reference" class="input" placeholder="Reference (optional)">
        <button class="btn w-full">Update stock</button>
      </form>
    </div>
    <div class="card">
      <div class="card-h"><h2>Stock history</h2></div>
      <ul class="divide-y divide-slate-100 text-sm max-h-96 overflow-y-auto">
        <?php foreach ($movements as $m): ?>
          <li class="px-4 py-2 flex justify-between gap-2"><span><?= te($reasons[$m['reason']] ?? $m['reason']) ?> <span class="text-xs text-slate-400"><?= te($m['reference'] ?? '') ?></span><div class="text-xs text-slate-500"><?= bn_date($m['created_at'], true) ?> · <?= te($m['user_name'] ?? 'System') ?></div></span><span class="num font-medium <?= $m['qty'] < 0 ? 'text-rose-700' : 'text-green-700' ?>"><?= $m['qty'] > 0 ? '+' : '' ?><?= bn($m['qty']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <?php endif; ?>
</div>
