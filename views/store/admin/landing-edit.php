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
  <h2 class="text-lg font-semibold text-slate-900 mr-auto"><?= $p ? e($p['title']) : 'নতুন ল্যান্ডিং পেজ' ?></h2>
  <?php if ($p): ?>
    <a class="btn" target="_blank" rel="noopener" href="<?= e($preview) ?>">দেখে নিন ↗</a>
    <form method="post" action="<?= e(url('store/landing/' . $p['id'] . '/delete')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="এই ল্যান্ডিং পেজ মুছবেন? চলমান বিজ্ঞাপনের লিংক আর খুলবে না।">মুছুন</button></form>
  <?php endif; ?>
</div>
<?php if ($p && $p['is_published']): ?>
<div class="card card-b text-sm"><div class="text-slate-500">বিজ্ঞাপনে এই লিংক দিন</div><div class="font-mono break-all select-all mt-1"><?= e(rawurldecode((string) $live)) ?></div><?php if (!$b['store_enabled']): ?><p class="text-amber-800 mt-2">স্টোর বন্ধ আছে, তাই লিংকটা খুলবে না। আগে "স্টোর" ট্যাব থেকে স্টোর চালু করুন।</p><?php endif; ?></div>
<?php endif; ?>
<form method="post" action="<?= e(url('store/landing' . ($p ? '/' . $p['id'] : ''))) ?>" class="grid lg:grid-cols-3 gap-4 items-start">
  <?= csrf_field() ?>
  <div class="lg:col-span-2 space-y-4">
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">শুরুর অংশ</h2>
      <div><label class="label" for="l-prod">পণ্য</label><select id="l-prod" name="product_id" class="input" required><option value="">বাছাই করুন</option><?php foreach ($products as $pr): ?><option value="<?= (int) $pr['id'] ?>" <?= (int) $v('product_id', '0') === (int) $pr['id'] ? 'selected' : '' ?>><?= e($pr['name']) ?> (<?= money($pr['sale_price']) ?>)</option><?php endforeach; ?></select></div>
      <div><label class="label" for="l-head">বড় শিরোনাম</label><input id="l-head" name="headline" class="input" maxlength="200" value="<?= e($v('headline')) ?>" placeholder="ফাঁকা = পণ্যের নাম"><p class="hint">কাস্টমারের লাভ বা সমস্যার সমাধান এক লাইনে লিখুন</p></div>
      <div><label class="label" for="l-sub">নিচের ছোট লেখা</label><textarea id="l-sub" name="subhead" rows="2" class="input"><?= e($v('subhead')) ?></textarea></div>
      <div><label class="label" for="l-vid">ভিডিওর লিংক (YouTube বা Facebook, ঐচ্ছিক)</label><input id="l-vid" name="video_url" class="input" value="<?= e($v('video_url')) ?>" placeholder="https://youtu.be/…"><p class="hint">দিলে প্রথম ছবির জায়গায় ভিডিও বসবে</p></div>
      <div data-images-field><label class="label">ছবি</label><div class="flex flex-wrap gap-2 mb-2" data-thumbs></div>
        <textarea name="images" rows="2" class="input font-mono text-xs" placeholder="ফাঁকা = পণ্যের ছবিগুলো"><?= e($v('images') !== ($p['images'] ?? '') ? $v('images') : $images) ?></textarea>
        <label class="btn cursor-pointer mt-2">ছবি আপলোড<input type="file" multiple accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" data-upload="products"></label></div>
    </div>
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">দাম ও প্যাক</h2>
      <p class="hint">যেমন: ১ পিস ৯৯০, ২ পিস ১৮০০। ফাঁকা রাখলে পণ্যের নিজের দামে ১ পিস।</p>
      <?php foreach ($pad($packs, 3, 6, ['label' => '', 'qty' => '', 'price' => '', 'was' => '']) as $i => $k): ?>
      <div class="grid grid-cols-2 sm:grid-cols-12 gap-2">
        <input name="pack_label[<?= $i ?>]" class="input col-span-2 sm:col-span-5" value="<?= e($k['label']) ?>" placeholder="নাম, যেমন ২ পিস (কাপল প্যাক)" aria-label="প্যাকের নাম">
        <input name="pack_qty[<?= $i ?>]" type="number" min="1" max="50" class="input num sm:col-span-2" value="<?= e((string) $k['qty']) ?>" placeholder="কয়টা" aria-label="কয়টা">
        <input name="pack_price[<?= $i ?>]" class="input num sm:col-span-2" inputmode="decimal" value="<?= e((string) $k['price']) ?>" placeholder="দাম ৳" aria-label="দাম">
        <input name="pack_was[<?= $i ?>]" class="input num col-span-2 sm:col-span-3" inputmode="decimal" value="<?= $k['was'] ? e((string) $k['was']) : '' ?>" placeholder="আগের দাম (ঐচ্ছিক)" aria-label="আগের দাম">
      </div>
      <?php endforeach; ?>
    </div>
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">কেন কিনবে</h2>
      <div><label class="label" for="l-pts">সুবিধাগুলো (প্রতি লাইনে একটা)</label><textarea id="l-pts" name="points" rows="5" class="input"><?= e($v('points')) ?></textarea></div>
      <div><label class="label" for="l-body">বিস্তারিত</label><textarea id="l-body" name="body" rows="5" class="input" placeholder="ফাঁকা = পণ্যের বিবরণ"><?= e($v('body')) ?></textarea></div>
    </div>
    <div class="card card-b space-y-3">
      <h2 class="font-semibold">গ্রাহকের রিভিউ</h2>
      <p class="hint">শুধু আসল রিভিউ দিন: নাম আর লেখা, অথবা মেসেজের স্ক্রিনশট। বানানো রিভিউ ধরা পড়লে বিজ্ঞাপন অ্যাকাউন্ট বন্ধ হতে পারে।</p>
      <?php foreach ($pad($reviews, 2, 12, ['name' => '', 'text' => '', 'image' => '']) as $i => $r): ?>
      <div class="border border-slate-200 rounded-lg p-3 space-y-2">
        <div class="grid sm:grid-cols-3 gap-2"><input name="rv_name[<?= $i ?>]" class="input" value="<?= e($r['name']) ?>" placeholder="নাম, এলাকা" aria-label="নাম"><input name="rv_text[<?= $i ?>]" class="input sm:col-span-2" value="<?= e($r['text']) ?>" placeholder="কী বলেছে" aria-label="রিভিউ"></div>
        <?= App\Core\View::partial('store/admin/_image', ['name' => "rv_image[$i]", 'value' => $r['image'], 'folder' => 'images']) ?>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="card card-b space-y-2">
      <h2 class="font-semibold">প্রশ্ন ও উত্তর</h2>
      <?php foreach ($pad($faq, 3, 12, ['q' => '', 'a' => '']) as $i => $f): ?>
      <div class="grid sm:grid-cols-5 gap-2"><input name="faq_q[<?= $i ?>]" class="input sm:col-span-2" value="<?= e($f['q']) ?>" placeholder="প্রশ্ন, যেমন: ডেলিভারি চার্জ কত?"><input name="faq_a[<?= $i ?>]" class="input sm:col-span-3" value="<?= e($f['a']) ?>" placeholder="উত্তর"></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card card-b space-y-4 lg:sticky lg:top-20">
    <label class="flex items-start gap-2"><input type="checkbox" class="mt-1" name="is_published" value="1" <?= $v('is_published', '0') ? 'checked' : '' ?>><span><b>প্রকাশ করুন</b><span class="block text-xs text-slate-500">টিক না দিলে খসড়া, শুধু আপনি দেখবেন</span></span></label>
    <fieldset><legend class="label">ডিজাইন</legend><div class="space-y-1.5"><?php foreach (Landing::STYLES as $k => $label): ?><label class="flex items-center gap-2 text-sm"><input type="radio" name="style" value="<?= $k ?>" <?= $v('style', 'clean') === $k ? 'checked' : '' ?>> <?= e($label) ?></label><?php endforeach; ?></div></fieldset>
    <?php $col = $v('color') ?: App\Services\StoreService::settings(bid())['store_color']; ?>
    <div><label class="label">রঙ</label><div class="flex gap-2 items-center"><input type="color" value="<?= e($col) ?>" class="h-10 w-14 rounded border border-slate-300" aria-label="রঙ বাছুন" oninput="this.nextElementSibling.value=this.value"><input name="color" class="input font-mono" value="<?= e($col) ?>" pattern="#[0-9a-fA-F]{6}"></div></div>
    <div><label class="label" for="l-btn">বাটনের লেখা</label><input id="l-btn" name="button" class="input" maxlength="60" value="<?= e($v('button')) ?>" placeholder="অর্ডার করুন"></div>
    <div><label class="label" for="l-not">উপরের ঘোষণা-বার (ঐচ্ছিক)</label><input id="l-not" name="notice" class="input" maxlength="200" value="<?= e($v('notice')) ?>" placeholder="যেমন: আজ অর্ডার করলে ডেলিভারি ফ্রি"></div>
    <div><label class="label" for="l-title">নিজের চেনার নাম</label><input id="l-title" name="title" class="input" maxlength="150" value="<?= e($v('title')) ?>" placeholder="ফাঁকা = পণ্যের নাম"></div>
    <div><label class="label" for="l-slug">লিংকের শেষ অংশ</label><input id="l-slug" name="slug" class="input font-mono" value="<?= e($v('slug')) ?>" placeholder="eid-panjabi"><p class="hint">ইংরেজিতে ছোট রাখলে ভালো। বিজ্ঞাপন চালুর পর বদলাবেন না।</p></div>
    <button class="btn btn-primary w-full">সেভ</button>
  </div>
</form>
