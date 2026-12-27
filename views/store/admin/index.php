<?php
$tabs = ['general' => 'সাধারণ', 'look' => 'চেহারা ও ব্যানার', 'delivery' => 'ডেলিভারি', 'protect' => 'অর্ডার সুরক্ষা', 'fields' => 'চেকআউটের ঘর', 'thanks' => 'থ্যাংক ইউ পেজ', 'advance' => 'অগ্রিম পেমেন্ট', 'chat' => 'চ্যাটবট', 'contact' => 'যোগাযোগ ও সোশ্যাল', 'seo' => 'SEO'];
$chk = fn(string $k, string $label, string $hint = '') => '<label class="flex items-start gap-2"><input type="checkbox" class="mt-1" name="' . e($k) . '" value="1" ' . ($s[$k] === '1' ? 'checked' : '') . '><span>' . e($label) . ($hint !== '' ? '<span class="block text-xs text-slate-500">' . e($hint) . '</span>' : '') . '</span></label>';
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
    <fieldset><legend class="label">স্টোরের ডিজাইন</legend>
      <div class="grid sm:grid-cols-2 gap-2"><?php foreach (App\Services\StoreService::THEMES as $k => [$tn, $td]): ?>
        <label class="flex gap-2 items-start rounded-lg border border-slate-200 p-3 cursor-pointer has-checked:border-emerald-600 has-checked:bg-emerald-50"><input type="radio" class="mt-1" name="store_theme" value="<?= $k ?>" <?= $s['store_theme'] === $k ? 'checked' : '' ?>><span class="min-w-0"><b class="block text-sm"><?= e($tn) ?></b><span class="block text-xs text-slate-500"><?= e($td) ?></span><?php if ($previewUrl): ?><a class="text-xs" target="_blank" rel="noopener" href="<?= e($previewUrl . '?theme=' . $k) ?>">দেখে নিন ↗</a><?php endif; ?></span></label>
      <?php endforeach; ?></div></fieldset>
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
<form method="post" action="<?= e(url('store/settings/delivery')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">ডেলিভারি চার্জ ও এলাকা</h2>
  <div><label class="label">চার্জের ধরন</label>
    <select name="store_delivery_mode" class="input max-w-sm"><option value="zones" <?= $s['store_delivery_mode'] === 'zones' ? 'selected' : '' ?>>ঢাকা / ঢাকার বাইরে আলাদা</option><option value="flat" <?= $s['store_delivery_mode'] === 'flat' ? 'selected' : '' ?>>সারা দেশে এক চার্জ</option></select></div>
  <div class="grid sm:grid-cols-3 gap-3">
    <div><label class="label">সারা দেশে এক চার্জ (৳)</label><input name="store_delivery_flat" type="number" min="0" class="input num" value="<?= e($s['store_delivery_flat']) ?>"><p class="hint">"এক চার্জ" বাছলে</p></div>
    <div><label class="label"><?= e($s['store_delivery_inside_label']) ?> (৳)</label><input name="store_delivery_inside" type="number" min="0" class="input num" value="<?= e($s['store_delivery_inside']) ?>"></div>
    <div><label class="label"><?= e($s['store_delivery_outside_label']) ?> (৳)</label><input name="store_delivery_outside" type="number" min="0" class="input num" value="<?= e($s['store_delivery_outside']) ?>"></div>
  </div>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">এলাকা ১-এর নাম</label><input name="store_delivery_inside_label" class="input" value="<?= e($s['store_delivery_inside_label']) ?>"></div>
    <div><label class="label">এলাকা ২-এর নাম</label><input name="store_delivery_outside_label" class="input" value="<?= e($s['store_delivery_outside_label']) ?>"></div>
  </div>
  <div><label class="label">এত টাকা বা বেশি কিনলে ডেলিভারি ফ্রি (০ = কখনো না)</label><input name="store_free_delivery_over" type="number" min="0" class="input num max-w-48" value="<?= e($s['store_free_delivery_over']) ?>"></div>
  <div class="border-t border-slate-100 pt-4 space-y-3">
    <?= $chk('store_ask_district', 'চেকআউটে জেলা ও থানা বাছাই করাবে', 'চালু থাকলে কাস্টমার জেলা → থানা বাছবে, চার্জ নিজে থেকে ঠিক হবে। বন্ধ থাকলে শুধু "ঢাকা / ঢাকার বাইরে" বাছবে।') ?>
    <div class="grid sm:grid-cols-3 gap-3">
      <div><label class="label">"ভেতরের" জেলা</label><select name="store_inside_district" class="input"><?php foreach (array_keys(App\Services\StoreService::geo()) as $d): ?><option <?= $s['store_inside_district'] === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select><p class="hint">এই জেলার নিচের থানাগুলোতে "ভেতরের" চার্জ</p></div>
      <div class="sm:col-span-2"><label class="label">ভেতরের চার্জের থানা/এলাকা (প্রতি লাইনে একটা)</label><textarea name="store_inside_thanas" rows="6" class="input text-sm"><?= e($s['store_inside_thanas']) ?></textarea><p class="hint">ডিফল্ট: ঢাকা মহানগরের ৫০টা থানা। সাভার, কেরাণীগঞ্জ ইত্যাদি তালিকায় না থাকলে বাইরের চার্জ।</p></div>
    </div>
  </div>
  <div class="border-t border-slate-100 pt-4 space-y-3">
    <div><label class="label">ডেলিভারি সময়ের নোটিশ (চেকআউটে দেখাবে)</label><input name="store_delivery_notice" class="input" value="<?= e($s['store_delivery_notice']) ?>" placeholder="যেমন: ঢাকায় ১-২ দিন, বাইরে ২-৪ দিনে ডেলিভারি"></div>
    <div><label class="label">রিটার্ন নীতি (চেকআউটে দেখাবে)</label><textarea name="store_return_policy" rows="3" class="input"><?= e($s['store_return_policy']) ?></textarea></div>
    <div><label class="label">চেকআউটে ছোট নোট</label><input name="store_checkout_note" class="input" value="<?= e($s['store_checkout_note']) ?>"></div>
    <?= $chk('store_block_out_of_stock', 'স্টক শেষ হলে অর্ডার নেবে না') ?>
  </div>
  <button class="btn btn-primary">সেভ</button>
</form>

<?php elseif ($tab === 'protect'): ?>
<form method="post" action="<?= e(url('store/settings/protect')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">ভুয়া ও ডুপ্লিকেট অর্ডার আটকানো</h2>
  <div><label class="label">একই নম্বর, ফোন/ব্রাউজার থেকে আবার অর্ডার — কত ঘণ্টার মধ্যে ধরবে (০ = বন্ধ)</label><input name="store_dup_hours" type="number" min="0" max="720" class="input num max-w-40" value="<?= e($s['store_dup_hours']) ?>"></div>
  <?= $chk('store_dup_block', 'দ্বিতীয় অর্ডার জমা হতে দেবে না', 'বন্ধ রাখলে অর্ডার আসবে, কিন্তু অর্ডারের পেজে সতর্কবার্তা দেখাবে।') ?>
  <?= $chk('store_dup_ip', 'IP-ও মিলিয়ে দেখবে', 'মোবাইল ডাটায় অনেকে একই IP পায় — চালু করলে মাঝে মাঝে আসল কাস্টমারও আটকে যেতে পারে।') ?>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">এক IP থেকে ঘণ্টায় সর্বোচ্চ অর্ডার (০ = সীমা নেই)</label><input name="store_ip_hourly" type="number" min="0" class="input num" value="<?= e($s['store_ip_hourly']) ?>"></div>
    <div><label class="label">ফর্ম পূরণের সর্বনিম্ন সময় (সেকেন্ড)</label><input name="store_min_fill" type="number" min="0" max="120" class="input num" value="<?= e($s['store_min_fill']) ?>"><p class="hint">এর চেয়ে দ্রুত জমা হলে বট ধরে নেওয়া হয়</p></div>
  </div>
  <p class="text-xs text-slate-500">থ্যাংক ইউ পেজের "আরেকটি অর্ডার করুন" বাটন থেকে এলে (৭ দিনের মধ্যে) একই নম্বরের অর্ডার আটকায় না। লুকানো ফাঁদ-ঘর আর ফর্মের সই সবসময় চালু।</p>
  <button class="btn btn-primary">সেভ</button>
</form>

<?php elseif ($tab === 'fields'): $cfs = App\Services\StoreService::customFields($s); ?>
<form method="post" action="<?= e(url('store/settings/fields')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">চেকআউটের ঘর</h2>
  <p class="text-sm text-slate-600">নাম, মোবাইল আর ঠিকানা সবসময় থাকে। বাড়তি ঘরে কাস্টমার যা লিখবে তা অর্ডারের নোটে যাবে — অর্ডার পেজ, লেবেল, Google Sheet সব জায়গায় দেখাবে।</p>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">নোট ঘর</label><select name="store_note_mode" class="input"><?php foreach (['optional' => 'দেখাবে, ঐচ্ছিক', 'required' => 'দেখাবে, বাধ্যতামূলক', 'hidden' => 'লুকানো'] as $k => $l): ?><option value="<?= $k ?>" <?= $s['store_note_mode'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div><label class="label">নোট ঘরের নাম</label><input name="store_note_label" class="input" value="<?= e($s['store_note_label']) ?>" placeholder="ফাঁকা = নোট"></div>
  </div>
  <div class="border-t border-slate-100 pt-4"><h3 class="font-medium mb-2">বাড়তি ঘর (সর্বোচ্চ ৮টা)</h3>
    <div class="space-y-2">
    <?php foreach (array_pad($cfs, min(8, count($cfs) + 2), ['label' => '', 'type' => 'text', 'options' => [], 'required' => false]) as $i => $f): ?>
      <div class="grid sm:grid-cols-12 gap-2 items-center">
        <input name="cf_label[<?= $i ?>]" class="input sm:col-span-4" value="<?= e($f['label']) ?>" placeholder="ঘরের নাম, যেমন পায়ের মাপ">
        <select name="cf_type[<?= $i ?>]" class="input sm:col-span-2"><?php foreach (['text' => 'লেখা', 'number' => 'সংখ্যা', 'select' => 'তালিকা'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <input name="cf_options[<?= $i ?>]" class="input sm:col-span-4" value="<?= e(implode(', ', $f['options'])) ?>" placeholder="তালিকা হলে: S, M, L, XL">
        <label class="sm:col-span-2 text-sm flex items-center gap-1.5"><input type="checkbox" name="cf_required[<?= $i ?>]" value="1" <?= $f['required'] ? 'checked' : '' ?>> বাধ্যতামূলক</label>
      </div>
    <?php endforeach; ?>
    </div>
    <p class="hint mt-2">ঘর সরাতে নাম মুছে সেভ করুন। আরও ঘর লাগলে সেভ করার পর নতুন খালি সারি আসবে।</p>
  </div>
  <button class="btn btn-primary">সেভ</button>
</form>

<?php elseif ($tab === 'thanks'): ?>
<form method="post" action="<?= e(url('store/settings/thanks')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">থ্যাংক ইউ পেজ</h2>
  <p class="text-xs text-slate-500">লেখায় ব্যবহার করা যায়: <code>{name}</code> নামের প্রথম অংশ, <code>{full_name}</code>, <code>{order_no}</code>, <code>{total}</code></p>
  <div><label class="label">শিরোনাম</label><input name="store_thanks_title" class="input" value="<?= e($s['store_thanks_title']) ?>" placeholder="ধন্যবাদ, {name}!"></div>
  <div><label class="label">শিরোনামের নিচের লেখা</label><input name="store_thanks_text" class="input" value="<?= e($s['store_thanks_text']) ?>" placeholder="আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে।"></div>
  <div><label class="label">বিশেষ বার্তা (ঐচ্ছিক, আলাদা কার্ডে)</label><textarea name="store_thanks_special" rows="2" class="input"><?= e($s['store_thanks_special']) ?></textarea></div>
  <div class="border-t border-slate-100 pt-4 space-y-3">
    <?= $chk('store_again_on', '"আরেকটি অর্ডার করুন" বাটন দেখাবে', 'বাটন থেকে এলে নাম/মোবাইল আগে থেকে বসানো থাকবে, আর ৭ দিনের মধ্যে একই নম্বরের অর্ডার আটকাবে না।') ?>
    <div class="grid sm:grid-cols-2 gap-3">
      <div><label class="label">কার্ডের শিরোনাম</label><input name="store_again_title" class="input" value="<?= e($s['store_again_title']) ?>" placeholder="যেমন: আরেকটা লাগবে?"></div>
      <div><label class="label">বাটনের লেখা</label><input name="store_again_button" class="input" value="<?= e($s['store_again_button']) ?>" placeholder="আরেকটি অর্ডার করুন"></div>
    </div>
    <div><label class="label">কার্ডের লেখা</label><input name="store_again_text" class="input" value="<?= e($s['store_again_text']) ?>"></div>
    <div><label class="label">অন্য পেজে পাঠাতে চাইলে লিংক (ঐচ্ছিক)</label><input name="store_again_url" class="input" value="<?= e($s['store_again_url']) ?>" placeholder="ফাঁকা = স্টোরের হোমপেজ"></div>
  </div>
  <button class="btn btn-primary">সেভ</button>
</form>

<?php elseif ($tab === 'advance'): ?>
<form method="post" action="<?= e(url('store/settings/advance')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">bKash / Nagad-এ অগ্রিম</h2>
  <p class="text-sm text-slate-600">অগ্রিম নিলে ভুয়া অর্ডার অনেক কমে। কাস্টমার টাকা পাঠিয়ে TrxID দেবে; আপনি bKash/Nagad অ্যাপে মিলিয়ে অর্ডারের পেজ থেকে "যাচাই হয়েছে" চাপবেন — তখন COD থেকে সেই টাকা কমে যাবে।</p>
  <div class="grid sm:grid-cols-3 gap-3">
    <div><label class="label">কত টাকা অগ্রিম</label><select name="store_adv_mode" class="input"><?php foreach (App\Services\CheckoutRules::ADV_MODES as $k => $l): ?><option value="<?= $k ?>" <?= $s['store_adv_mode'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div><label class="label">নির্দিষ্ট পরিমাণ (৳)</label><input name="store_adv_fixed" type="number" min="0" class="input num" value="<?= e($s['store_adv_fixed']) ?>"><p class="hint">"নির্দিষ্ট পরিমাণ" বাছলে</p></div>
    <div><label class="label">কার কাছ থেকে</label><select name="store_adv_scope" class="input"><option value="all" <?= $s['store_adv_scope'] === 'all' ? 'selected' : '' ?>>সব অর্ডার</option><option value="outside" <?= $s['store_adv_scope'] === 'outside' ? 'selected' : '' ?>>শুধু ঢাকার বাইরে</option></select></div>
  </div>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">bKash নম্বর</label><input name="store_bkash" class="input" inputmode="tel" value="<?= e($s['store_bkash']) ?>" placeholder="পার্সোনাল বা মার্চেন্ট"></div>
    <div><label class="label">Nagad নম্বর</label><input name="store_nagad" class="input" inputmode="tel" value="<?= e($s['store_nagad']) ?>"></div>
  </div>
  <div><label class="label">কাস্টমারের জন্য নির্দেশনা (ঐচ্ছিক)</label><textarea name="store_adv_note" rows="2" class="input" placeholder="যেমন: Send Money করুন, রেফারেন্সে আপনার নাম লিখুন"><?= e($s['store_adv_note']) ?></textarea></div>
  <button class="btn btn-primary">সেভ</button>
</form>

<?php elseif ($tab === 'chat'): $faq = App\Services\StoreService::chatFaq($s); ?>
<form method="post" action="<?= e(url('store/settings/chat')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">ভাসমান চ্যাটবট</h2>
  <?= $chk('store_chat_on', 'চ্যাটবট চালু', 'স্টোরের কোণে একটা বাটন — চাপলে প্রশ্ন-উত্তর, WhatsApp, Messenger আর কলের অপশন।') ?>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">শিরোনাম (ঐচ্ছিক)</label><input name="store_chat_title" class="input" value="<?= e($s['store_chat_title']) ?>" placeholder="কীভাবে সাহায্য করতে পারি?"></div>
    <div><label class="label">Facebook পেজ (Messenger)</label><input name="store_chat_messenger" class="input" value="<?= e($s['store_chat_messenger']) ?>" placeholder="facebook.com/yourpage বা yourpage"></div>
  </div>
  <div><label class="label">WhatsApp-এ আগে থেকে লেখা বার্তা (ঐচ্ছিক)</label><input name="store_chat_message" class="input" value="<?= e($s['store_chat_message']) ?>" placeholder="যেমন: আসসালামু আলাইকুম, অর্ডার করতে চাই"></div>
  <p class="text-xs text-slate-500">WhatsApp আর ফোন নম্বর আসে "যোগাযোগ ও সোশ্যাল" ট্যাব থেকে (<?= e($s['store_whatsapp'] ?: 'WhatsApp নেই') ?> · <?= e($s['store_phone'] ?: 'ফোন নেই') ?>)।</p>
  <?= $chk('store_chat_call', 'কলের বাটন দেখাবে') ?>
  <div class="border-t border-slate-100 pt-4"><h3 class="font-medium mb-2">প্রশ্ন ও উত্তর (সর্বোচ্চ ১৫টা)</h3>
    <div class="space-y-2">
    <?php foreach (array_pad($faq, min(15, max(3, count($faq) + 2)), ['q' => '', 'a' => '']) as $i => $f): ?>
      <div class="grid sm:grid-cols-5 gap-2"><input name="faq_q[<?= $i ?>]" class="input sm:col-span-2" value="<?= e($f['q']) ?>" placeholder="প্রশ্ন, যেমন: ডেলিভারি চার্জ কত?"><input name="faq_a[<?= $i ?>]" class="input sm:col-span-3" value="<?= e($f['a']) ?>" placeholder="উত্তর"></div>
    <?php endforeach; ?>
    </div>
  </div>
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
