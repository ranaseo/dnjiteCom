<?php
$tabs = ['general' => 'General', 'look' => 'Look & banners', 'delivery' => 'On delivery', 'protect' => 'Order protection', 'fields' => 'Checkout fields', 'thanks' => 'Thank-you page', 'advance' => 'Advance payment', 'chat' => 'Chatbot', 'contact' => 'Contact & social', 'seo' => 'SEO'];
$chk = fn(string $k, string $label, string $hint = '') => '<label class="flex items-start gap-2"><input type="checkbox" class="mt-1" name="' . te($k) . '" value="1" ' . ($s[$k] === '1' ? 'checked' : '') . '><span>' . te($label) . ($hint !== '' ? '<span class="block text-xs text-slate-500">' . te($hint) . '</span>' : '') . '</span></label>';
if (!isset($tabs[$tab])) { $tab = 'general'; }
$img = fn(string $name, string $value, string $folder) => App\Core\View::partial('store/admin/_image', compact('name', 'value', 'folder'));
?>
<?php include __DIR__ . '/_nav.php'; ?>

<div class="card card-b flex flex-wrap items-center gap-4">
  <div class="flex-1 min-w-60">
    <?php if ($storeUrl && $b['store_enabled']): ?>
      <div class="text-sm text-slate-500">Your store is live</div>
      <a href="<?= e($storeUrl) ?>" target="_blank" rel="noopener" class="text-lg font-semibold text-emerald-700 break-all"><?= te(preg_replace('#^https?://#', '', $storeUrl)) ?> ↗</a>
    <?php elseif ($storeUrl): ?>
      <div class="text-sm text-amber-700">The store is still off. Tick "On" below</div>
      <div class="text-lg font-semibold text-slate-700 break-all"><?= te(preg_replace('#^https?://#', '', $storeUrl)) ?></div>
    <?php else: ?>
      <div class="text-sm text-slate-500">Your own online store. Orders come straight into this panel, and courier, SMS and pixels all work as before.</div>
      <div class="font-semibold mt-1">To start, set the store link below and save.</div>
    <?php endif; ?>
  </div>
  <div class="flex gap-6 text-center">
    <div><div class="text-2xl font-semibold num"><?= bn($stats['products']) ?></div><div class="text-xs text-slate-500">Published products</div></div>
    <div><div class="text-2xl font-semibold num"><?= bn($stats['categories']) ?></div><div class="text-xs text-slate-500">Category</div></div>
    <div><div class="text-2xl font-semibold num"><?= bn($stats['orders']) ?></div><div class="text-xs text-slate-500">Store orders</div></div>
  </div>
  <?php if ($previewUrl): ?><a href="<?= e($previewUrl) ?>" target="_blank" rel="noopener" class="btn">Preview ↗</a><?php endif; ?>
</div>

<?php if ($storeUrl && $stats['products'] === 0): ?>
<div class="card card-b bg-amber-50 border-amber-200 text-sm">No products are showing in the store. <a class="text-emerald-700 font-medium" href="<?= e(url('products')) ?>">Products & stock</a> : open a product, tick "Show in online store" and add images.</div>
<?php endif; ?>

<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach ($tabs as $k => $label): ?><a href="<?= e(url('store', ['tab' => $k])) ?>" class="tab <?= $tab === $k ? 'tab-on' : '' ?>"><?= te($label) ?></a><?php endforeach; ?>
</div>

<?php if ($tab === 'general'): ?>
<form method="post" action="<?= e(url('store/settings/general')) ?>" class="card card-b space-y-4 max-w-2xl">
  <?= csrf_field() ?>
  <div>
    <label class="label">store link</label>
    <div class="flex items-stretch"><span class="inline-flex items-center px-3 rounded-l-lg border border-r-0 border-slate-300 bg-slate-50 text-sm text-slate-500"><?= te(App\Services\StoreService::host()) ?>/</span><input name="store_slug" class="input !rounded-l-none font-mono" value="<?= e(old('store_slug', $suggest)) ?>" required pattern="[a-z0-9][a-z0-9-]{2,40}"></div>
    <p class="hint">Lowercase English letters, numbers and hyphens. To connect your own domain (e.g. myshop.com), see <a href="<?= e(url('store/domains')) ?>" class="text-emerald-700">Domain</a> .</p>
  </div>
  <label class="flex items-center gap-2"><input type="checkbox" name="store_enabled" value="1" <?= $b['store_enabled'] ? 'checked' : '' ?>> <span>Store on (customers can view it and place orders)</span></label>
  <button class="btn btn-primary">Save</button>
</form>
<div class="card card-b max-w-2xl text-sm text-slate-600 space-y-2">
  <h2 class="font-semibold text-slate-900">How it works</h2>
  <p>1. <a class="text-emerald-700" href="<?= e(url('products')) ?>">Products</a> : add images and a description, and tick "Show in online store". 2. <a class="text-emerald-700" href="<?= e(url('store/categories')) ?>">Category</a> : create them. 3. Set the logo, colour and banners under "Look & banners".</p>
  <p>When a customer orders, it appears in <b>Orders</b> as "Website"; if they leave the checkout after entering a phone number, it goes to <b>incomplete orders</b> . Your Meta/TikTok/GA4 pixels from Settings work in the store too.</p>
</div>

<?php elseif ($tab === 'look'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('store/settings/look')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">Brand</h2>
    <fieldset><legend class="label">Store design</legend>
      <div class="grid sm:grid-cols-2 gap-2"><?php foreach (App\Services\StoreService::THEMES as $k => [$tn, $td]): ?>
        <label class="flex gap-2 items-start rounded-lg border border-slate-200 p-3 cursor-pointer has-checked:border-emerald-600 has-checked:bg-emerald-50"><input type="radio" class="mt-1" name="store_theme" value="<?= $k ?>" <?= $s['store_theme'] === $k ? 'checked' : '' ?>><span class="min-w-0"><b class="block text-sm"><?= te($tn) ?></b><span class="block text-xs text-slate-500"><?= te($td) ?></span><?php if ($previewUrl): ?><a class="text-xs" target="_blank" rel="noopener" href="<?= e($previewUrl . '?theme=' . $k) ?>">Preview ↗</a><?php endif; ?></span></label>
      <?php endforeach; ?></div></fieldset>
    <div><label class="label">Logo</label><?= $img('store_logo', $s['store_logo'], 'logo') ?><p class="hint">A wide logo looks best (e.g. 400×120). If empty, the shop name is shown.</p></div>
    <div><label class="label">Favicon (small icon in the browser tab)</label><?= $img('store_favicon', $s['store_favicon'], 'logo') ?></div>
    <div><label class="label">Main colour</label><div class="flex gap-2 items-center"><input type="color" value="<?= e($s['store_color']) ?>" class="h-10 w-14 rounded border border-slate-300" oninput="this.nextElementSibling.value=this.value"><input name="store_color" class="input font-mono w-36" value="<?= e($s['store_color']) ?>" pattern="#[0-9a-fA-F]{6}"></div></div>
    <div><label class="label">Tagline</label><input name="store_tagline" class="input" value="<?= e($s['store_tagline']) ?>" placeholder="e.g. Genuine products, cash on delivery nationwide"></div>
    <div><label class="label">Announcement bar at the top</label><input name="store_announcement" class="input" value="<?= e($s['store_announcement']) ?>" placeholder="e.g. Free delivery on orders over 1000 taka!"></div>
    <div><label class="label">Heading for the homepage product list</label><input name="store_home_title" class="input" value="<?= e($s['store_home_title']) ?>"></div>
    <div><label class="label">Footer text</label><textarea name="store_footer_text" rows="2" class="input"><?= e($s['store_footer_text']) ?></textarea></div>
    <button class="btn btn-primary">Save</button>
  </form>
  <form method="post" action="<?= e(url('store/settings/banners')) ?>" class="card card-b space-y-3" data-banners>
    <?= csrf_field() ?><h2 class="font-semibold">Homepage banners (slider)</h2>
    <p class="hint">1600×600 pixels works best. Up to 8.</p>
    <?php foreach (array_pad($banners, max(3, count($banners) + 1), ['image' => '', 'link' => '', 'title' => '']) as $i => $bn): if ($i >= 8) break; ?>
      <div class="border border-slate-200 rounded-lg p-3 space-y-2">
        <div class="text-xs text-slate-500">Banner <?= bn($i + 1) ?></div>
        <?= $img('banner_image[' . $i . ']', $bn['image'], 'banners') ?>
        <div class="grid grid-cols-2 gap-2"><input name="banner_link[<?= $i ?>]" class="input" value="<?= e($bn['link']) ?>" placeholder="Where a click goes (optional)"><input name="banner_title[<?= $i ?>]" class="input" value="<?= e($bn['title'] ?? '') ?>" placeholder="Description (optional)"></div>
      </div>
    <?php endforeach; ?>
    <p class="hint">To remove a banner, clear its image link and save.</p>
    <button class="btn btn-primary">Save banners</button>
  </form>
</div>

<?php elseif ($tab === 'delivery'): ?>
<form method="post" action="<?= e(url('store/settings/delivery')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">Delivery charges & areas</h2>
  <div><label class="label">Charge type</label>
    <select name="store_delivery_mode" class="input max-w-sm"><option value="zones" <?= $s['store_delivery_mode'] === 'zones' ? 'selected' : '' ?>>Separate: Dhaka / outside Dhaka</option><option value="flat" <?= $s['store_delivery_mode'] === 'flat' ? 'selected' : '' ?>>One charge nationwide</option></select></div>
  <div class="grid sm:grid-cols-3 gap-3">
    <div><label class="label">One charge nationwide (৳)</label><input name="store_delivery_flat" type="number" min="0" class="input num" value="<?= e($s['store_delivery_flat']) ?>"><p class="hint">If you choose "One charge"</p></div>
    <div><label class="label"><?= te($s['store_delivery_inside_label']) ?> (৳)</label><input name="store_delivery_inside" type="number" min="0" class="input num" value="<?= e($s['store_delivery_inside']) ?>"></div>
    <div><label class="label"><?= te($s['store_delivery_outside_label']) ?> (৳)</label><input name="store_delivery_outside" type="number" min="0" class="input num" value="<?= e($s['store_delivery_outside']) ?>"></div>
  </div>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">Name of area 1</label><input name="store_delivery_inside_label" class="input" value="<?= e($s['store_delivery_inside_label']) ?>"></div>
    <div><label class="label">Name of area 2</label><input name="store_delivery_outside_label" class="input" value="<?= e($s['store_delivery_outside_label']) ?>"></div>
  </div>
  <div><label class="label">Free delivery from this amount (0 = never)</label><input name="store_free_delivery_over" type="number" min="0" class="input num max-w-48" value="<?= e($s['store_free_delivery_over']) ?>"></div>
  <div class="border-t border-slate-100 pt-4 space-y-3">
    <?= $chk('store_ask_district', 'Ask for district and thana at checkout', 'When on, the customer chooses district → thana and the charge is set automatically. When off, they only choose "Dhaka / outside Dhaka".') ?>
    <div class="grid sm:grid-cols-3 gap-3">
      <div><label class="label">"Inside" district</label><select name="store_inside_district" class="input"><?php foreach (array_keys(App\Services\StoreService::geo()) as $d): ?><option <?= $s['store_inside_district'] === $d ? 'selected' : '' ?>><?= te($d) ?></option><?php endforeach; ?></select><p class="hint">The thanas of this district listed below get the "inside" charge</p></div>
      <div class="sm:col-span-2"><label class="label">Thanas/areas with the inside charge (one per line)</label><textarea name="store_inside_thanas" rows="6" class="input text-sm"><?= e($s['store_inside_thanas']) ?></textarea><p class="hint">Default: the 50 thanas of Dhaka city. Places not listed, such as Savar or Keraniganj, get the outside charge.</p></div>
    </div>
  </div>
  <div class="border-t border-slate-100 pt-4 space-y-3">
    <div><label class="label">Delivery time notice (shown at checkout)</label><input name="store_delivery_notice" class="input" value="<?= e($s['store_delivery_notice']) ?>" placeholder="e.g. Delivery in 1–2 days in Dhaka, 2–4 days outside"></div>
    <div><label class="label">Return policy (shown at checkout)</label><textarea name="store_return_policy" rows="3" class="input"><?= e($s['store_return_policy']) ?></textarea></div>
    <div><label class="label">Small note at checkout</label><input name="store_checkout_note" class="input" value="<?= e($s['store_checkout_note']) ?>"></div>
    <?= $chk('store_block_out_of_stock', 'Don\'t accept orders when out of stock') ?>
  </div>
  <button class="btn btn-primary">Save</button>
</form>

<?php elseif ($tab === 'protect'): ?>
<form method="post" action="<?= e(url('store/settings/protect')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">Block fake and duplicate orders</h2>
  <div><label class="label">Repeat orders from the same number or phone/browser: within how many hours (0 = off)</label><input name="store_dup_hours" type="number" min="0" max="720" class="input num max-w-40" value="<?= e($s['store_dup_hours']) ?>"></div>
  <?= $chk('store_dup_block', 'Don\'t allow the second order', 'When off, the order comes in but its page shows a warning.') ?>
  <?= $chk('store_dup_ip', 'Also compare IP', 'Many people share an IP on mobile data, so turning this on may sometimes block real customers.') ?>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">Maximum orders per hour from one IP (0 = no limit)</label><input name="store_ip_hourly" type="number" min="0" class="input num" value="<?= e($s['store_ip_hourly']) ?>"></div>
    <div><label class="label">Minimum time to fill in the form (seconds)</label><input name="store_min_fill" type="number" min="0" max="120" class="input num" value="<?= e($s['store_min_fill']) ?>"><p class="hint">Anything submitted faster is treated as a bot</p></div>
  </div>
  <p class="text-xs text-slate-500">Orders placed from the "Order again" button on the thank-you page (within 7 days) are not blocked for the same number. The hidden trap field and form signature are always on.</p>
  <button class="btn btn-primary">Save</button>
</form>

<?php elseif ($tab === 'fields'): $cfs = App\Services\StoreService::customFields($s); ?>
<form method="post" action="<?= e(url('store/settings/fields')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">Checkout fields</h2>
  <p class="text-sm text-slate-600">Name, mobile and address are always there. What the customer enters in extra fields goes into the order note and shows on the order page, label and Google Sheet.</p>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">Note field</label><select name="store_note_mode" class="input"><?php foreach (['optional' => 'Show, optional', 'required' => 'Show, required', 'hidden' => 'Hidden'] as $k => $l): ?><option value="<?= $k ?>" <?= $s['store_note_mode'] === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select></div>
    <div><label class="label">Name of the note field</label><input name="store_note_label" class="input" value="<?= e($s['store_note_label']) ?>" placeholder="Blank = "নোট" (Note)"></div>
  </div>
  <div class="border-t border-slate-100 pt-4"><h3 class="font-medium mb-2">Extra fields (up to 8)</h3>
    <div class="space-y-2">
    <?php foreach (array_pad($cfs, min(8, count($cfs) + 2), ['label' => '', 'type' => 'text', 'options' => [], 'required' => false]) as $i => $f): ?>
      <div class="grid sm:grid-cols-12 gap-2 items-center">
        <input name="cf_label[<?= $i ?>]" class="input sm:col-span-4" value="<?= e($f['label']) ?>" placeholder="Field name, e.g. shoe size">
        <select name="cf_type[<?= $i ?>]" class="input sm:col-span-2"><?php foreach (['text' => 'Text', 'number' => 'Number', 'select' => 'List'] as $k => $l): ?><option value="<?= $k ?>" <?= $f['type'] === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select>
        <input name="cf_options[<?= $i ?>]" class="input sm:col-span-4" value="<?= e(implode(', ', $f['options'])) ?>" placeholder="For a list: S, M, L, XL">
        <label class="sm:col-span-2 text-sm flex items-center gap-1.5"><input type="checkbox" name="cf_required[<?= $i ?>]" value="1" <?= $f['required'] ? 'checked' : '' ?>> Required</label>
      </div>
    <?php endforeach; ?>
    </div>
    <p class="hint mt-2">To remove a field, clear its name and save. If you need more, new empty rows appear after saving.</p>
  </div>
  <button class="btn btn-primary">Save</button>
</form>

<?php elseif ($tab === 'thanks'): ?>
<form method="post" action="<?= e(url('store/settings/thanks')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">Thank-you page</h2>
  <p class="text-xs text-slate-500">You can use: <code>{name}</code> first name, <code>{full_name}</code>, <code>{order_no}</code>, <code>{total}</code></p>
  <div><label class="label">Title</label><input name="store_thanks_title" class="input" value="<?= e($s['store_thanks_title']) ?>" placeholder="ধন্যবাদ, {name}!"></div>
  <div><label class="label">Text below the title</label><input name="store_thanks_text" class="input" value="<?= e($s['store_thanks_text']) ?>" placeholder="আপনার অর্ডারটি সফলভাবে গ্রহণ করা হয়েছে।"></div>
  <div><label class="label">Special message (optional, in its own card)</label><textarea name="store_thanks_special" rows="2" class="input"><?= e($s['store_thanks_special']) ?></textarea></div>
  <div class="border-t border-slate-100 pt-4 space-y-3">
    <?= $chk('store_again_on', 'Show the "Order again" button', 'From this button the name/mobile are already filled in, and the same number is not blocked for 7 days.') ?>
    <div class="grid sm:grid-cols-2 gap-3">
      <div><label class="label">Card title</label><input name="store_again_title" class="input" value="<?= e($s['store_again_title']) ?>" placeholder="e.g. Need another one?"></div>
      <div><label class="label">Button text</label><input name="store_again_button" class="input" value="<?= e($s['store_again_button']) ?>" placeholder="আরেকটি অর্ডার করুন"></div>
    </div>
    <div><label class="label">Card text</label><input name="store_again_text" class="input" value="<?= e($s['store_again_text']) ?>"></div>
    <div><label class="label">Link to send them to another page (optional)</label><input name="store_again_url" class="input" value="<?= e($s['store_again_url']) ?>" placeholder="Blank = store homepage"></div>
  </div>
  <button class="btn btn-primary">Save</button>
</form>

<?php elseif ($tab === 'advance'): ?>
<form method="post" action="<?= e(url('store/settings/advance')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">Advance by bKash / Nagad</h2>
  <p class="text-sm text-slate-600">Taking an advance cuts fake orders a lot. The customer sends the money and gives the TrxID; you match it in the bKash/Nagad app and click "Verified" on the order page. The amount is then deducted from the COD.</p>
  <div class="grid sm:grid-cols-3 gap-3">
    <div><label class="label">Advance amount</label><select name="store_adv_mode" class="input"><?php foreach (App\Services\CheckoutRules::ADV_MODES as $k => $l): ?><option value="<?= $k ?>" <?= $s['store_adv_mode'] === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select></div>
    <div><label class="label">Fixed amount (৳)</label><input name="store_adv_fixed" type="number" min="0" class="input num" value="<?= e($s['store_adv_fixed']) ?>"><p class="hint">If you choose "Fixed amount"</p></div>
    <div><label class="label">From whom</label><select name="store_adv_scope" class="input"><option value="all" <?= $s['store_adv_scope'] === 'all' ? 'selected' : '' ?>>All orders</option><option value="outside" <?= $s['store_adv_scope'] === 'outside' ? 'selected' : '' ?>>Outside Dhaka only</option></select></div>
  </div>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">bKash number</label><input name="store_bkash" class="input" inputmode="tel" value="<?= e($s['store_bkash']) ?>" placeholder="Personal or merchant"></div>
    <div><label class="label">Nagad number</label><input name="store_nagad" class="input" inputmode="tel" value="<?= e($s['store_nagad']) ?>"></div>
  </div>
  <div><label class="label">Instructions for the customer (optional)</label><textarea name="store_adv_note" rows="2" class="input" placeholder="e.g. Use Send Money and write your name as the reference"><?= e($s['store_adv_note']) ?></textarea></div>
  <button class="btn btn-primary">Save</button>
</form>

<?php elseif ($tab === 'chat'): $faq = App\Services\StoreService::chatFaq($s); ?>
<form method="post" action="<?= e(url('store/settings/chat')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold">Floating chatbot</h2>
  <?= $chk('store_chat_on', 'Chatbot on', 'A button in the corner of the store that opens questions and answers, WhatsApp, Messenger and call options.') ?>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">Title (optional)</label><input name="store_chat_title" class="input" value="<?= e($s['store_chat_title']) ?>" placeholder="কীভাবে সাহায্য করতে পারি?"></div>
    <div><label class="label">Facebook Page (Messenger)</label><input name="store_chat_messenger" class="input" value="<?= e($s['store_chat_messenger']) ?>" placeholder="facebook.com/yourpage or yourpage"></div>
  </div>
  <div><label class="label">Pre-written WhatsApp message (optional)</label><input name="store_chat_message" class="input" value="<?= e($s['store_chat_message']) ?>" placeholder="e.g. Hello, I would like to place an order"></div>
  <p class="text-xs text-slate-500">WhatsApp and phone numbers come from the "Contact & social" tab (<?= te($s['store_whatsapp'] ?: 'No WhatsApp') ?> · <?= te($s['store_phone'] ?: 'No phone') ?>)।</p>
  <?= $chk('store_chat_call', 'Show the call button') ?>
  <div class="border-t border-slate-100 pt-4"><h3 class="font-medium mb-2">Questions and answers (up to 15)</h3>
    <div class="space-y-2">
    <?php foreach (array_pad($faq, min(15, max(3, count($faq) + 2)), ['q' => '', 'a' => '']) as $i => $f): ?>
      <div class="grid sm:grid-cols-5 gap-2"><input name="faq_q[<?= $i ?>]" class="input sm:col-span-2" value="<?= e($f['q']) ?>" placeholder="Question, e.g. How much is delivery?"><input name="faq_a[<?= $i ?>]" class="input sm:col-span-3" value="<?= e($f['a']) ?>" placeholder="Answer"></div>
    <?php endforeach; ?>
    </div>
  </div>
  <button class="btn btn-primary">Save</button>
</form>

<?php elseif ($tab === 'contact'): ?>
<form method="post" action="<?= e(url('store/settings/contact')) ?>" class="card card-b grid sm:grid-cols-2 gap-3 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold sm:col-span-2">Contact</h2>
  <div><label class="label">Phone</label><input name="store_phone" class="input" value="<?= e($s['store_phone']) ?>"></div>
  <div><label class="label">WhatsApp number (floating button)</label><input name="store_whatsapp" class="input" value="<?= e($s['store_whatsapp']) ?>" placeholder="01XXXXXXXXX"></div>
  <div><label class="label">Email</label><input name="store_email" type="email" class="input" value="<?= e($s['store_email']) ?>"></div>
  <div><label class="label">Address</label><input name="store_address" class="input" value="<?= e($s['store_address']) ?>"></div>
  <h2 class="font-semibold sm:col-span-2 pt-2">Social links</h2>
  <?php foreach (['store_facebook' => 'Facebook Page', 'store_instagram' => 'Instagram', 'store_youtube' => 'YouTube', 'store_tiktok' => 'TikTok'] as $k => $label): ?>
    <div><label class="label"><?= te($label) ?></label><input name="<?= $k ?>" class="input" value="<?= e($s[$k]) ?>" placeholder="https://"></div>
  <?php endforeach; ?>
  <div class="sm:col-span-2"><button class="btn btn-primary">Save</button></div>
</form>

<?php else: ?>
<form method="post" action="<?= e(url('store/settings/seo')) ?>" class="card card-b space-y-3 max-w-2xl">
  <?= csrf_field() ?><h2 class="font-semibold">Search engines (Google)</h2>
  <div><label class="label">Homepage title</label><input name="store_seo_title" class="input" maxlength="70" value="<?= e($s['store_seo_title']) ?>" placeholder="<?= te($b['name']) ?> — Online shop"><p class="hint">Keep it within 60 characters. If blank, the shop name is used.</p></div>
  <div><label class="label">Meta description</label><textarea name="store_seo_description" rows="3" maxlength="200" class="input"><?= e($s['store_seo_description']) ?></textarea><p class="hint">150–160 characters. Shown under the title in Google results.</p></div>
  <button class="btn btn-primary">Save</button>
  <?php if ($storeUrl): ?><p class="text-sm text-slate-500 pt-2">Sitemap: <span class="font-mono text-xs"><?= te($storeUrl) ?>/sitemap.xml</span> . Submit it in Google Search Console. Product and category pages get their title, description and Product schema automatically.</p><?php endif; ?>
</form>
<?php endif; ?>
