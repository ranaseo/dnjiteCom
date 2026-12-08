<?php
$tabs = ['general' => 'সাধারণ', 'look' => 'চেহারা ও ব্যানার', 'delivery' => 'ডেলিভারি ও চেকআউট', 'contact' => 'যোগাযোগ ও সোশ্যাল', 'seo' => 'SEO'];
if (!isset($tabs[$tab])) { $tab = 'general'; }
$img = fn(string $name, string $value, string $folder) => App\Core\View::partial('store/admin/_image', compact('name', 'value', 'folder'));
?>
<?php include __DIR__ . '/_nav.php'; ?>

<div class="card card-b flex flex-wrap items-center gap-4">
  <div class="flex-1 min-w-60">
    <?php if ($storeUrl && $b['store_enabled']): ?>
      <div class="text-sm text-slate-500">আপনার স্টোর চালু আছে</div>
      <a href="<?= e($storeUrl) ?>" target="_blank" rel="noopener" class="text-lg font-semibold text-emerald-700 break-all"><?= e(preg_replace('#^https?://#', '', $storeUrl)) ?> ↗</a>
    <?php elseif ($storeUrl): ?>
      <div class="text-sm text-amber-700">স্টোর এখনো বন্ধ — নিচে "চালু" টিক দিন</div>
      <div class="text-lg font-semibold text-slate-700 break-all"><?= e(preg_replace('#^https?://#', '', $storeUrl)) ?></div>
    <?php else: ?>
      <div class="text-sm text-slate-500">নিজের অনলাইন স্টোর — অর্ডার সরাসরি এই প্যানেলে আসবে, কুরিয়ার/SMS/পিক্সেল সব আগের মতো কাজ করবে।</div>
      <div class="font-semibold mt-1">শুরু করতে নিচে স্টোরের লিংক ঠিক করে সেভ করুন।</div>
    <?php endif; ?>
  </div>
  <div class="flex gap-6 text-center">
    <div><div class="text-2xl font-semibold num"><?= bn($stats['products']) ?></div><div class="text-xs text-slate-500">প্রকাশিত পণ্য</div></div>
    <div><div class="text-2xl font-semibold num"><?= bn($stats['categories']) ?></div><div class="text-xs text-slate-500">ক্যাটাগরি</div></div>
    <div><div class="text-2xl font-semibold num"><?= bn($stats['orders']) ?></div><div class="text-xs text-slate-500">স্টোরের অর্ডার</div></div>
  </div>
  <?php if ($previewUrl): ?><a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="btn">প্রিভিউ দেখুন ↗</a><?php endif; ?>
</div>

<?php if ($storeUrl && $stats['products'] === 0): ?>
<div class="card card-b bg-amber-50 border-amber-200 text-sm">স্টোরে কোনো পণ্য দেখাচ্ছে না। <a class="text-emerald-700 font-medium" href="<?= e(url('products')) ?>">পণ্য ও স্টক</a> থেকে পণ্য খুলে "অনলাইন স্টোরে দেখান" টিক আর ছবি দিন।</div>
<?php endif; ?>

<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach ($tabs as $k => $label): ?><a href="<?= e(url('store', ['tab' => $k])) ?>" class="tab <?= $tab === $k ? 'tab-on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
</div>

<?php if ($tab === 'general'): ?>
<form method="post" action="<?= e(url('store/settings/general')) ?>" class="card card-b space-y-4 max-w-2xl">
  <?= csrf_field() ?>
  <div>
    <label class="label">স্টোরের লিংক</label>
    <div class="flex items-stretch"><span class="inline-flex items-center px-3 rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 text-sm text-slate-500"><?= e(App\Services\StoreService::host()) ?>/</span><input name="store_slug" class="input !rounded-l-none font-mono" value="<?= e(old('store_slug', $suggest)) ?>" required pattern="[a-z0-9][a-z0-9-]{2,40}"></div>
    <p class="hint">ইংরেজি ছোট হাতের অক্ষর, সংখ্যা আর হাইফেন। নিজের ডোমেইন (যেমন myshop.com) যুক্ত করতে <a href="<?= e(url('store/domains')) ?>" class="text-emerald-700">ডোমেইন</a> দেখুন।</p>
  </div>
  <label class="flex items-center gap-2"><input type="checkbox" name="store_enabled" value="1" <?= $b['store_enabled'] ? 'checked' : '' ?>> <span>স্টোর চালু (গ্রাহকরা দেখতে ও অর্ডার করতে পারবে)</span></label>
  <button class="btn btn-primary">সেভ</button>
</form>
<div class="card card-b max-w-2xl text-sm text-slate-600 space-y-2">
  <h2 class="font-semibold text-slate-900">কীভাবে কাজ করে</h2>
  <p>১. <a class="text-emerald-700" href="<?= e(url('products')) ?>">পণ্যে</a> ছবি, বিবরণ আর "অনলাইন স্টোরে দেখান" দিন। ২. <a class="text-emerald-700" href="<?= e(url('store/categories')) ?>">ক্যাটাগরি</a> বানান। ৩. "চেহারা" থেকে লোগো, রঙ, ব্যানার দিন।</p>
  <p>গ্রাহক অর্ডার করলে সেটা <b>অর্ডার</b> তালিকায় "ওয়েবসাইট" হিসেবে আসবে; ফোন নম্বর দিয়ে চেকআউট ছেড়ে গেলে <b>অসম্পূর্ণ অর্ডারে</b> আসবে। সেটিংসের Meta/TikTok/GA4 পিক্সেল স্টোরেও কাজ করবে।</p>
</div>

<?php elseif ($tab === 'look'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('store/settings/look')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">ব্র্যান্ড</h2>
    <div><label class="label">লোগো</label><?= $img('store_logo', $s['store_logo'], 'logo') ?><p class="hint">চওড়া লোগো ভালো দেখায় (যেমন ৪০০×১২০)। না দিলে দোকানের নাম দেখাবে।</p></div>
    <div><label class="label">ফেভিকন (ব্রাউজার ট্যাবের ছোট আইকন)</label><?= $img('store_favicon', $s['store_favicon'], 'logo') ?></div>
    <div><label class="label">মূল রঙ</label><div class="flex gap-2 items-center"><input type="color" value="<?= e($s['store_color']) ?>" class="h-10 w-14 rounded border border-slate-300" oninput="this.nextElementSibling.value=this.value"><input name="store_color" class="input font-mono w-36" value="<?= e($s['store_color']) ?>" pattern="#[0-9a-fA-F]{6}"></div></div>
    <div><label class="label">ট্যাগলাইন</label><input name="store_tagline" class="input" value="<?= e($s['store_tagline']) ?>" placeholder="যেমন: খাঁটি পণ্য, সারা দেশে ক্যাশ অন ডেলিভারি"></div>
    <div><label class="label">উপরের ঘোষণা-বার</label><input name="store_announcement" class="input" value="<?= e($s['store_announcement']) ?>" placeholder="যেমন: ১০০০ টাকার বেশি কিনলে ডেলিভারি ফ্রি!"></div>
    <div><label class="label">হোমপেজের পণ্য-তালিকার শিরোনাম</label><input name="store_home_title" class="input" value="<?= e($s['store_home_title']) ?>"></div>
    <div><label class="label">ফুটারের লেখা</label><textarea name="store_footer_text" rows="2" class="input"><?= e($s['store_footer_text']) ?></textarea></div>
    <button class="btn btn-primary">সেভ</button>
  </form>
  <form method="post" action="<?= e(url('store/settings/banners')) ?>" class="card card-b space-y-3" data-banners>
    <?= csrf_field() ?><h2 class="font-semibold">হোমপেজের ব্যানার (স্লাইডার)</h2>
    <p class="hint">মাপ ১৬০০×৬০০ পিক্সেল ভালো। সর্বোচ্চ ৮টা।</p>
    <?php foreach (array_pad($banners, max(3, count($banners) + 1), ['image' => '', 'link' => '', 'title' => '']) as $i => $bn): if ($i >= 8) break; ?>
      <div class="border border-slate-200 rounded-lg p-3 space-y-2">
        <div class="text-xs text-slate-500">ব্যানার <?= bn($i + 1) ?></div>
        <?= $img('banner_image[' . $i . ']', $bn['image'], 'banners') ?>
        <div class="grid grid-cols-2 gap-2"><input name="banner_link[<?= $i ?>]" class="input" value="<?= e($bn['link']) ?>" placeholder="ক্লিক করলে কোথায় যাবে (ঐচ্ছিক)"><input name="banner_title[<?= $i ?>]" class="input" value="<?= e($bn['title'] ?? '') ?>" placeholder="বিবরণ (ঐচ্ছিক)"></div>
      </div>
    <?php endforeach; ?>
    <p class="hint">কোনো ব্যানার সরাতে তার ছবির লিংক মুছে সেভ করুন।</p>
    <button class="btn btn-primary">ব্যানার সেভ</button>
  </form>
</div>

<?php elseif ($tab === 'delivery'): ?>
<form method="post" action="<?= e(url('store/settings/delivery')) ?>" class="card card-b space-y-3 max-w-2xl">
  <?= csrf_field() ?><h2 class="font-semibold">ডেলিভারি চার্জ</h2>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">এলাকা ১-এর নাম</label><input name="store_delivery_inside_label" class="input" value="<?= e($s['store_delivery_inside_label']) ?>"></div>
    <div><label class="label">চার্জ (৳)</label><input name="store_delivery_inside" type="number" min="0" class="input num" value="<?= e($s['store_delivery_inside']) ?>"></div>
    <div><label class="label">এলাকা ২-এর নাম</label><input name="store_delivery_outside_label" class="input" value="<?= e($s['store_delivery_outside_label']) ?>"></div>
    <div><label class="label">চার্জ (৳)</label><input name="store_delivery_outside" type="number" min="0" class="input num" value="<?= e($s['store_delivery_outside']) ?>"></div>
  </div>
  <div><label class="label">এত টাকা বা বেশি কিনলে ডেলিভারি ফ্রি (০ = কখনো না)</label><input name="store_free_delivery_over" type="number" min="0" class="input num max-w-48" value="<?= e($s['store_free_delivery_over']) ?>"></div>
  <label class="flex items-center gap-2"><input type="checkbox" name="store_block_out_of_stock" value="1" <?= $s['store_block_out_of_stock'] === '1' ? 'checked' : '' ?>> স্টক শেষ হলে অর্ডার নেবে না</label>
  <div><label class="label">চেকআউটে ছোট নোট</label><input name="store_checkout_note" class="input" value="<?= e($s['store_checkout_note']) ?>"></div>
  <button class="btn btn-primary">সেভ</button>
</form>

<?php elseif ($tab === 'contact'): ?>
<form method="post" action="<?= e(url('store/settings/contact')) ?>" class="card card-b grid sm:grid-cols-2 gap-3 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold sm:col-span-2">যোগাযোগ</h2>
  <div><label class="label">ফোন</label><input name="store_phone" class="input" value="<?= e($s['store_phone']) ?>"></div>
  <div><label class="label">WhatsApp নম্বর (ভাসমান বোতাম)</label><input name="store_whatsapp" class="input" value="<?= e($s['store_whatsapp']) ?>" placeholder="01XXXXXXXXX"></div>
  <div><label class="label">ইমেইল</label><input name="store_email" type="email" class="input" value="<?= e($s['store_email']) ?>"></div>
  <div><label class="label">ঠিকানা</label><input name="store_address" class="input" value="<?= e($s['store_address']) ?>"></div>
  <h2 class="font-semibold sm:col-span-2 pt-2">সোশ্যাল লিংক</h2>
  <?php foreach (['store_facebook' => 'Facebook পেজ', 'store_instagram' => 'Instagram', 'store_youtube' => 'YouTube', 'store_tiktok' => 'TikTok'] as $k => $label): ?>
    <div><label class="label"><?= e($label) ?></label><input name="<?= $k ?>" class="input" value="<?= e($s[$k]) ?>" placeholder="https://"></div>
  <?php endforeach; ?>
  <div class="sm:col-span-2"><button class="btn btn-primary">সেভ</button></div>
</form>

<?php else: ?>
<form method="post" action="<?= e(url('store/settings/seo')) ?>" class="card card-b space-y-3 max-w-2xl">
  <?= csrf_field() ?><h2 class="font-semibold">সার্চ ইঞ্জিন (Google)</h2>
  <div><label class="label">হোমপেজের টাইটেল</label><input name="store_seo_title" class="input" maxlength="70" value="<?= e($s['store_seo_title']) ?>" placeholder="<?= e($b['name']) ?> — অনলাইন শপ"><p class="hint">৬০ অক্ষরের মধ্যে রাখুন। খালি থাকলে দোকানের নাম।</p></div>
  <div><label class="label">মেটা ডিসক্রিপশন</label><textarea name="store_seo_description" rows="3" maxlength="200" class="input"><?= e($s['store_seo_description']) ?></textarea><p class="hint">১৫০–১৬০ অক্ষর। Google-এর ফলাফলে নিচে দেখায়।</p></div>
  <button class="btn btn-primary">সেভ</button>
  <?php if ($storeUrl): ?><p class="text-sm text-slate-500 pt-2">সাইটম্যাপ: <span class="font-mono text-xs"><?= e($storeUrl) ?>/sitemap.xml</span> — Google Search Console-এ জমা দিন। পণ্য আর ক্যাটাগরির পেজে নিজে থেকেই টাইটেল, ডিসক্রিপশন আর Product schema বসে।</p><?php endif; ?>
</form>
<?php endif; ?>
