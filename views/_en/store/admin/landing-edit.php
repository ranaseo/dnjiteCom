<?php
use App\Services\Landing;
$v = fn(string $k, string $d = '') => old($k, $p[$k] ?? $d);
$packs = Landing::list($p['packs'] ?? null);
$reviews = Landing::list($p['reviews'] ?? null);
$faq = Landing::list($p['faq'] ?? null);
$images = implode("\n", Landing::list($p['images'] ?? null));
$pad = fn(array $rows, int $min, int $max, array $empty) => array_pad($rows, min($max, max($min, count($rows) + 1)), $empty);
?>
<?php include __DIR__ . '/_nav.php'; ?>
<div class="flex flex-wrap items-center gap-2">
  <h2 class="text-lg font-semibold text-slate-900 mr-auto"><?= $p ? te($p['title']) : 'New landing page' ?></h2>
  <?php if ($p): ?>
    <a class="btn" target="_blank" rel="noopener" href="<?= e($preview) ?>">Preview ↗</a>
    <form method="post" action="<?= e(url('store/landing/' . $p['id'] . '/delete')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="Delete this landing page? Links in running ads will stop working.">Delete</button></form>
  <?php endif; ?>
</div>
<?php if ($p && $p['is_published']): ?>
<div class="card card-b text-sm"><div class="text-slate-500">Use this link in your ads</div><div class="font-mono break-all select-all mt-1"><?= te(rawurldecode((string) $live)) ?></div><?php if (!$b['store_enabled']): ?><p class="text-amber-800 mt-2">Your store is off, so this link will not open. Turn the store on from the Store tab first.</p><?php endif; ?></div>
<?php endif; ?>
<form method="post" action="<?= e(url('store/landing' . ($p ? '/' . $p['id'] : ''))) ?>" class="grid lg:grid-cols-3 gap-4 items-start">
  <?= csrf_field() ?>
  <div class="lg:col-span-2 space-y-4">
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">Top of the page</h2>
      <div><label class="label" for="l-prod">Products</label><select id="l-prod" name="product_id" class="input" required><option value="">Choose</option><?php foreach ($products as $pr): ?><option value="<?= (int) $pr['id'] ?>" <?= (int) $v('product_id', '0') === (int) $pr['id'] ? 'selected' : '' ?>><?= te($pr['name']) ?> (<?= money($pr['sale_price']) ?>)</option><?php endforeach; ?></select></div>
      <div><label class="label" for="l-head">Headline</label><input id="l-head" name="headline" class="input" maxlength="200" value="<?= e($v('headline')) ?>" placeholder="Empty = product name"><p class="hint">Say in one line what the customer gains or which problem it solves</p></div>
      <div><label class="label" for="l-sub">Text under the headline</label><textarea id="l-sub" name="subhead" rows="2" class="input"><?= e($v('subhead')) ?></textarea></div>
      <div><label class="label" for="l-vid">Video link (YouTube or Facebook, optional)</label><input id="l-vid" name="video_url" class="input" value="<?= e($v('video_url')) ?>" placeholder="https://youtu.be/…"><p class="hint">The video replaces the first image</p></div>
      <div data-images-field><label class="label">Images</label><div class="flex flex-wrap gap-2 mb-2" data-thumbs></div>
        <textarea name="images" rows="2" class="input font-mono text-xs" placeholder="Empty = the product images"><?= e($v('images') !== ($p['images'] ?? '') ? $v('images') : $images) ?></textarea>
        <label class="btn cursor-pointer mt-2">Upload images<input type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" data-upload="products"></label></div>
    </div>
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">Price & packs</h2>
      <p class="hint">e.g. 1 piece 990, 2 pieces 1800. Leave empty to sell 1 piece at the product price.</p>
      <?php foreach ($pad($packs, 3, 6, ['label' => '', 'qty' => '', 'price' => '', 'was' => '']) as $i => $k): ?>
      <div class="grid grid-cols-2 sm:grid-cols-12 gap-2">
        <input name="pack_label[<?= $i ?>]" class="input col-span-2 sm:col-span-5" value="<?= e($k['label']) ?>" placeholder="Name, e.g. 2 pieces (couple pack)" aria-label="Pack name">
        <input name="pack_qty[<?= $i ?>]" type="number" min="1" max="50" class="input num sm:col-span-2" value="<?= e((string) $k['qty']) ?>" placeholder="Quantity" aria-label="Quantity">
        <input name="pack_price[<?= $i ?>]" class="input num sm:col-span-2" inputmode="decimal" value="<?= e((string) $k['price']) ?>" placeholder="Price ৳" aria-label="Price">
        <input name="pack_was[<?= $i ?>]" class="input num col-span-2 sm:col-span-3" inputmode="decimal" value="<?= $k['was'] ? e((string) $k['was']) : '' ?>" placeholder="Old price (optional)" aria-label="Old price">
      </div>
      <?php endforeach; ?>
    </div>
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">Why buy it</h2>
      <div><label class="label" for="l-pts">Benefits (one per line)</label><textarea id="l-pts" name="points" rows="5" class="input"><?= e($v('points')) ?></textarea></div>
      <div><label class="label" for="l-body">Details</label><textarea id="l-body" name="body" rows="5" class="input" placeholder="Empty = the product description"><?= e($v('body')) ?></textarea></div>
    </div>
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">Customer reviews</h2>
      <p class="hint">Use real reviews only: a name and text, or a screenshot of the message. Fake reviews can get your ad account shut down.</p>
      <?php foreach ($pad($reviews, 2, 12, ['name' => '', 'text' => '', 'image' => '']) as $i => $r): ?>
      <div class="border border-slate-200 rounded-lg p-3 space-y-2">
        <div class="grid sm:grid-cols-3 gap-2"><input name="rv_name[<?= $i ?>]" class="input" value="<?= e($r['name']) ?>" placeholder="Name, area" aria-label="Name"><input name="rv_text[<?= $i ?>]" class="input sm:col-span-2" value="<?= e($r['text']) ?>" placeholder="What they said" aria-label="Review"></div>
        <?= App\Core\View::partial('store/admin/_image', ['name' => "rv_image[$i]", 'value' => $r['image'], 'folder' => 'images']) ?>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="card card-b space-y-2">
      <h2 class="font-semibold">Questions & answers</h2>
      <?php foreach ($pad($faq, 3, 12, ['q' => '', 'a' => '']) as $i => $f): ?>
      <div class="grid sm:grid-cols-5 gap-2"><input name="faq_q[<?= $i ?>]" class="input sm:col-span-2" value="<?= e($f['q']) ?>" placeholder="Question, e.g. How much is delivery?"><input name="faq_a[<?= $i ?>]" class="input sm:col-span-3" value="<?= e($f['a']) ?>" placeholder="Answer"></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card card-b space-y-4 lg:sticky lg:top-20">
    <label class="flex items-start gap-2"><input type="checkbox" class="mt-1" name="is_published" value="1" <?= $v('is_published', '0') ? 'checked' : '' ?>><span><b>Publish</b><span class="block text-xs text-slate-500">Without a tick it stays a draft only you can see</span></span></label>
    <fieldset><legend class="label">Design</legend><div class="space-y-1.5"><?php foreach (Landing::STYLES as $k => $label): ?><label class="flex items-center gap-2 text-sm"><input type="radio" name="style" value="<?= $k ?>" <?= $v('style', 'clean') === $k ? 'checked' : '' ?>> <?= te($label) ?></label><?php endforeach; ?></div></fieldset>
    <?php $col = $v('color') ?: App\Services\StoreService::settings(bid())['store_color']; ?>
    <div><label class="label">Colour</label><div class="flex gap-2 items-center"><input type="color" value="<?= e($col) ?>" class="h-10 w-14 rounded border border-slate-300" aria-label="Pick a colour" oninput="this.nextElementSibling.value=this.value"><input name="color" class="input font-mono" value="<?= e($col) ?>" pattern="#[0-9a-fA-F]{6}"></div></div>
    <div><label class="label" for="l-btn">Button text</label><input id="l-btn" name="button" class="input" maxlength="60" value="<?= e($v('button')) ?>" placeholder="Order now"></div>
    <div><label class="label" for="l-not">Announcement bar (optional)</label><input id="l-not" name="notice" class="input" maxlength="200" value="<?= e($v('notice')) ?>" placeholder="e.g. Free delivery on orders today"></div>
    <div><label class="label" for="l-title">Name for your own list</label><input id="l-title" name="title" class="input" maxlength="150" value="<?= e($v('title')) ?>" placeholder="Empty = product name"></div>
    <div><label class="label" for="l-slug">End of the link</label><input id="l-slug" name="slug" class="input font-mono" value="<?= e($v('slug')) ?>" placeholder="eid-panjabi"><p class="hint">Keep it short. Do not change it once ads are running.</p></div>
    <button class="btn btn-primary w-full">Save</button>
  </div>
</form>
