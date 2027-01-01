<?php
use App\Services\Couriers\Couriers;

$tabs = ['general' => 'সাধারণ', 'couriers' => 'কুরিয়ার', 'sms' => 'SMS', 'messages' => 'মেসেজের লেখা', 'telegram' => 'Telegram', 'gsheet' => 'Google Sheets', 'messenger' => 'Messenger', 'tracking' => 'বিজ্ঞাপন ট্র্যাকিং', 'fraud' => 'ফ্রড চেক', 'integrations' => 'ওয়েবসাইট সংযোগ'];
if (!isset($tabs[$tab])) {
    $tab = $tab === 'webhooks' ? 'couriers' : 'general';
}
$newSecret = $_SESSION['_new_secret'] ?? null;
unset($_SESSION['_new_secret']);
$secretInput = fn(string $name, string $value, string $ph = '') => '<input name="' . e($name) . '" class="input font-mono" value="' . e($value) . '" placeholder="' . e($ph) . '" autocomplete="off">';
// গোপন ঘর + (মান থাকলে) "মুছে ফেলুন" টিক
$secretWithClear = fn(string $name, string $value, string $ph = '') => $secretInput($name, $value, $ph)
    . ($value !== '' ? '<label class="flex items-center gap-1.5 text-xs text-slate-500 mt-1"><input type="checkbox" name="' . e($name) . '__clear" value="1"> মুছে ফেলুন</label>' : '');
$outboxTable = function (array $rows, string $tab): string {
    if (!$rows) {
        return '<p class="text-sm text-slate-500">এখনো কিছু পাঠানো হয়নি।</p>';
    }
    $badge = ['sent' => 'bg-green-100 text-green-800', 'pending' => 'bg-amber-100 text-amber-800', 'sending' => 'bg-sky-100 text-sky-800', 'failed' => 'bg-rose-100 text-rose-800'];
    $label = ['sent' => 'পাঠানো হয়েছে', 'pending' => 'অপেক্ষায়', 'sending' => 'পাঠানো হচ্ছে', 'failed' => 'ব্যর্থ'];
    $h = '<div class="overflow-x-auto"><table class="tbl"><tr><th>কোথায়</th><th>অর্ডার</th><th>অবস্থা</th><th>সময়</th><th></th></tr>';
    foreach ($rows as $r) {
        $h .= '<tr><td>' . e(['meta' => 'Meta', 'tiktok' => 'TikTok', 'ga4' => 'GA4', 'telegram' => 'Telegram', 'gsheet' => 'Google Sheet', 'site' => 'Website', 'push' => 'ফোন'][$r['kind']] ?? $r['kind']) . '</td>'
            . '<td class="text-sm">' . e((string) $r['label']) . '</td>'
            . '<td><span class="badge ' . ($badge[$r['status']] ?? '') . '">' . e($label[$r['status']] ?? $r['status']) . '</span>'
            . ($r['last_error'] ? '<div class="text-xs text-rose-700 mt-1 max-w-72">' . e($r['last_error']) . '</div>' : '') . '</td>'
            . '<td class="text-xs text-slate-500 whitespace-nowrap">' . e(bn_date((string) ($r['sent_at'] ?? $r['created_at']), true)) . '</td><td>';
        if ($r['status'] === 'failed') {
            $h .= '<form method="post" action="' . e(url('settings/outbox-retry')) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="tab" value="' . e($tab) . '"><button class="btn btn-sm">আবার পাঠান</button></form>';
        }
        $h .= '</td></tr>';
    }
    return $h . '</table></div>';
};
?>
<h1 class="text-xl font-semibold text-slate-900">সেটিংস</h1>
<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach ($tabs as $k => $label): ?><a href="<?= e(url('settings', ['tab' => $k])) ?>" class="tab <?= $tab === $k ? 'tab-on' : '' ?>"><?= e($label) ?></a><?php endforeach; ?>
</div>

<?php if ($tab === 'general'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/business')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">ব্যবসার তথ্য</h2>
    <div><label class="label">ব্যবসার নাম</label><input name="name" class="input" value="<?= e($business['name']) ?>" required></div>
    <div><label class="label">ফোন (লেবেলে ছাপা হবে)</label><input name="phone" class="input" value="<?= e($business['phone'] ?? '') ?>"></div>
    <div><label class="label">ঠিকানা</label><textarea name="address" rows="2" class="input"><?= e($business['address'] ?? '') ?></textarea></div>
    <button class="btn btn-primary">সেভ</button>
  </form>
  <?php if ($business['role'] === 'owner'): ?>
  <form method="post" action="<?= e(url('business/create')) ?>" class="card card-b space-y-3 lg:order-last">
    <?= csrf_field() ?><h2 class="font-semibold">আরেকটা দোকান খুলুন</h2>
    <p class="text-xs text-slate-500">একই লগইনে আলাদা দোকান — অর্ডার, স্টক, কুরিয়ার API, হিসাব সব আলাদা থাকবে। উপরের ড্রপডাউন থেকে দোকান বদলাবেন।</p>
    <div class="flex gap-2"><input name="name" class="input" placeholder="যেমন OwnCare BD" required><button class="btn btn-primary">খুলুন</button></div>
  </form>
  <?php endif; ?>
  <form method="post" action="<?= e(url('settings/general')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">অর্ডার ও হিসাব</h2>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label">ইনভয়েসের শুরু</label><input name="invoice_prefix" class="input" value="<?= e($v['invoice_prefix'] ?: 'DNJ') ?>" maxlength="8"></div>
      <div><label class="label">ডিফল্ট ডেলিভারি চার্জ</label><input name="default_delivery_charge" type="number" class="input num" value="<?= e($v['default_delivery_charge']) ?>"></div>
      <div><label class="label">ডিফল্ট কুরিয়ার</label><select name="default_courier" class="input"><?php foreach (Couriers::ALL as $k => $l): ?><option value="<?= e($k) ?>" <?= $v['default_courier'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div><label class="label">রিটার্ন চার্জ (ডিফল্ট)</label><input name="default_return_charge" type="number" class="input num" value="<?= e($v['default_return_charge']) ?>"><p class="hint">রিটার্ন হলে লাভের হিসাবে কাটা হবে</p></div>
      <div><label class="label">COD কত দিনে বকেয়া ধরবেন</label><input name="cod_overdue_days" type="number" min="1" class="input num" value="<?= e($v['cod_overdue_days'] ?: 7) ?>"></div>
    </div>
    <button class="btn btn-primary">সেভ</button>
  </form>
</div>
<?php endif; ?>

<?php if ($tab === 'couriers'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/steadfast')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?>
    <div class="flex items-center justify-between"><h2 class="font-semibold">Steadfast</h2><?= in_array('steadfast', $configured, true) ? '<span class="badge bg-green-100 text-green-800">সংযুক্ত</span>' : '<span class="badge bg-slate-100 text-slate-600">সেটআপ হয়নি</span>' ?></div>
    <p class="text-xs text-slate-500">Steadfast মার্চেন্ট প্যানেল → API সেকশন থেকে কী দুটো নিন। টাকা সরাসরি আপনার Steadfast অ্যাকাউন্টেই যাবে।</p>
    <div><label class="label">API Key</label><?= $secretInput('steadfast_api_key', $v['steadfast_api_key']) ?></div>
    <div><label class="label">Secret Key</label><?= $secretInput('steadfast_secret_key', $v['steadfast_secret_key']) ?></div>
    <div><label class="label">রিটার্ন চার্জ (Steadfast)</label><input name="return_charge_steadfast" type="number" class="input num" value="<?= e($v['return_charge_steadfast']) ?>" placeholder="খালি রাখলে ডিফল্ট"></div>
    <details class="text-sm"><summary class="cursor-pointer text-slate-600">উন্নত</summary>
      <div class="mt-2"><label class="label">API base URL</label><input name="steadfast_base_url" class="input font-mono text-xs" value="<?= e($v['steadfast_base_url']) ?>" placeholder="https://portal.packzy.com/api/v1"></div>
    </details>
    <div class="rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs space-y-2">
      <div class="font-medium text-slate-700">স্ট্যাটাস Webhook (ঐচ্ছিক, তবে ভালো)</div>
      <div>Steadfast প্যানেলে এই URL দিন:<div class="font-mono break-all bg-white border rounded px-2 py-1 mt-1 select-all"><?= e($webhooks['steadfast']) ?></div></div>
      <div>
        <label class="label !text-xs">Auth টোকেন — কপি করে Steadfast-এর Webhook পেজে "Auth token" ঘরে বসান</label>
        <?php if ($steadfastToken !== ''): ?>
          <div class="flex gap-2"><input id="sfToken" class="input font-mono !text-xs" value="<?= e($steadfastToken) ?>" readonly onclick="this.select()"><button type="button" class="btn btn-sm" data-copy="#sfToken">কপি</button></div>
          <button formaction="<?= e(url('settings/steadfast-token')) ?>" formnovalidate class="text-xs text-slate-500 underline mt-1" data-confirm="নতুন টোকেন তৈরি করলে Steadfast-এও নতুনটা বসাতে হবে। চালিয়ে যাবেন?">নতুন টোকেন তৈরি করুন</button>
        <?php else: ?>
          <button formaction="<?= e(url('settings/steadfast-token')) ?>" formnovalidate class="btn btn-sm">টোকেন তৈরি করুন</button>
        <?php endif; ?>
        <details class="mt-1"><summary class="cursor-pointer text-slate-500">নিজের টোকেন বসাতে চাইলে</summary><div class="mt-1"><?= $secretInput('steadfast_webhook_token', '', 'Steadfast-এ যে টোকেন আছে সেটা এখানে পেস্ট করুন') ?></div></details>
      </div>
    </div>
    <div class="flex gap-2"><button class="btn btn-primary">সেভ</button></div>
  </form>

  <form method="post" action="<?= e(url('settings/pathao')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?>
    <div class="flex items-center justify-between"><h2 class="font-semibold">Pathao</h2><?= in_array('pathao', $configured, true) ? '<span class="badge bg-green-100 text-green-800">সংযুক্ত</span>' : '<span class="badge bg-slate-100 text-slate-600">সেটআপ হয়নি</span>' ?></div>
    <p class="text-xs text-slate-500">Pathao মার্চেন্ট প্যানেল → Developers API → Merchant API Credentials চালু করুন।</p>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label">Client ID</label><?= $secretInput('pathao_client_id', $v['pathao_client_id']) ?></div>
      <div><label class="label">Client Secret</label><?= $secretInput('pathao_client_secret', $v['pathao_client_secret']) ?></div>
      <div><label class="label">মার্চেন্ট ইমেইল</label><?= $secretInput('pathao_username', $v['pathao_username']) ?></div>
      <div><label class="label">মার্চেন্ট পাসওয়ার্ড</label><input type="password" name="pathao_password" class="input" value="<?= e($v['pathao_password']) ?>" autocomplete="new-password"></div>
      <div><label class="label">Store ID</label>
        <?php if ($pathaoStores): ?>
          <select name="pathao_store_id" class="input" required><option value="">— স্টোর বাছাই করুন —</option><?php foreach ($pathaoStores as $st): ?><option value="<?= e($st['id']) ?>" <?= (string) $v['pathao_store_id'] === (string) $st['id'] ? 'selected' : '' ?>><?= e($st['name'] . ' (' . $st['id'] . ')') ?></option><?php endforeach; ?></select>
        <?php else: ?>
          <input name="pathao_store_id" class="input num" value="<?= e($v['pathao_store_id']) ?>"><p class="hint">"সংযোগ পরীক্ষা" করলে তালিকা আসবে</p>
        <?php endif; ?>
      </div>
      <div><label class="label">রিটার্ন চার্জ (Pathao)</label><input name="return_charge_pathao" type="number" class="input num" value="<?= e($v['return_charge_pathao']) ?>"></div>
    </div>
    <label class="text-sm flex items-center gap-2"><input type="checkbox" name="pathao_sandbox" value="1" <?= $v['pathao_sandbox'] === '1' ? 'checked' : '' ?>> Sandbox (টেস্ট) মোড</label>
    <div class="rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs space-y-2">
      <div class="font-medium text-slate-700">স্ট্যাটাস Webhook</div>
      <div>Pathao Developers API-তে এই Callback URL দিন:<div class="font-mono break-all bg-white border rounded px-2 py-1 mt-1 select-all"><?= e($webhooks['pathao']) ?></div></div>
      <div><label class="label !text-xs">Webhook Secret (Pathao-তে যা দেবেন)</label><?= $secretInput('pathao_webhook_secret', $v['pathao_webhook_secret']) ?></div>
    </div>
    <button class="btn btn-primary">সেভ</button>
  </form>
</div>
<div class="flex flex-wrap gap-2">
  <form method="post" action="<?= e(url('settings/test/steadfast')) ?>"><?= csrf_field() ?><button class="btn">Steadfast সংযোগ পরীক্ষা</button></form>
  <form method="post" action="<?= e(url('settings/test/pathao')) ?>"><?= csrf_field() ?><button class="btn">Pathao সংযোগ পরীক্ষা ও স্টোর আনুন</button></form>
  <form method="post" action="<?= e(url('settings/rotate-webhook')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="নতুন webhook URL বানালে কুরিয়ারের প্যানেলেও বদলাতে হবে। চালিয়ে যাবেন?">Webhook URL বদলান</button></form>
</div>
<p class="text-xs text-slate-500">ভুল কী দিয়ে বারবার চেষ্টা করলে Steadfast এক ঘণ্টার জন্য অ্যাকাউন্ট লক করে — একবার পরীক্ষা করে ঠিক করুন।</p>
<?php endif; ?>

<?php if ($tab === 'telegram'): ?>
<div class="grid lg:grid-cols-2 gap-4">
<form method="post" action="<?= e(url('settings/telegram')) ?>" class="card card-b space-y-4">
  <?= csrf_field() ?>
  <h2 class="font-semibold">Telegram-এ অর্ডারের খবর</h2>
  <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-1">
    <li>Telegram-এ <b>@BotFather</b>-কে <code>/newbot</code> লিখে একটা বট বানান — সে একটা <b>token</b> দেবে।</li>
    <li>বটটাকে আপনার গ্রুপে যোগ করুন (বা চ্যানেলে অ্যাডমিন বানান), গ্রুপে যেকোনো একটা মেসেজ দিন।</li>
    <li>গ্রুপের <b>chat id</b> জানতে <b>@RawDataBot</b>-কে গ্রুপে যোগ করলে সে দেখিয়ে দেবে (সাধারণত -100 দিয়ে শুরু)।</li>
  </ol>
  <div><label class="label">Bot token</label><?= $secretWithClear('telegram_bot_token', $v['telegram_bot_token'], '123456789:AA…') ?></div>
  <div><label class="label">Chat id</label><input name="telegram_chat_id" class="input font-mono" value="<?= e($v['telegram_chat_id']) ?>" placeholder="-1001234567890 বা @channelname"></div>
  <div class="space-y-1.5">
    <div class="label">কখন বার্তা যাবে</div>
    <?php foreach (App\Services\Telegram::EVENTS as $k => $label): ?>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="telegram_on_<?= e($k) ?>" value="1" <?= ($v['telegram_on_' . $k] ?? '') === '1' ? 'checked' : '' ?>> <?= e($label) ?></label>
    <?php endforeach; ?>
  </div>
  <div class="flex gap-2"><button class="btn btn-primary">সেভ</button>
    <button formaction="<?= e(url('settings/test-telegram')) ?>" class="btn">পরীক্ষামূলক বার্তা পাঠান</button></div>
  <p class="hint">আগে সেভ করুন, তারপর পরীক্ষা। প্রতিটা দোকানের জন্য আলাদা গ্রুপ রাখতে পারেন, বা একই গ্রুপ — বার্তায় দোকানের নাম থাকে।</p>
</form>
<div class="card"><div class="card-h"><h2>সাম্প্রতিক পাঠানো</h2></div><div class="card-b"><?= $outboxTable(array_values(array_filter($outbox, fn($r) => $r['kind'] === 'telegram')), 'telegram') ?></div></div>
</div>
<?php endif; ?>

<?php if ($tab === 'tracking'): ?>
<h2 class="font-semibold text-lg mb-2">দোকানে কে আসছে, কী করছে</h2>
<div class="grid md:grid-cols-2 gap-4 mb-2">
  <?php foreach ([
      ['ga4-web', 'Google Analytics', 'গ্রাহক কোথা থেকে আসছে আর কোন পাতা দেখছে, তার ফ্রি রিপোর্ট।', 'ga4_measurement_id', 'Measurement ID', 'G-ABC123XYZ', 'Google Analytics-এ: Admin → Data streams → আপনার স্টোর → Measurement ID', 'ga4_on', 'https://analytics.google.com/', 'M4 20V10M10 20V4M16 20v-7M22 20H2'],
      ['clarity', 'Microsoft Clarity', 'গ্রাহক কোথায় চাপছে, কোথায় আটকে যাচ্ছে, তার ফ্রি ভিডিও রেকর্ডিং আর হিটম্যাপ।', 'clarity_project_id', 'Project ID', 'abc123xyz9', 'Microsoft Clarity-তে: Settings → Overview → Project ID (পুরো কোডটা পেস্ট করলেও হবে)', 'clarity_on', 'https://clarity.microsoft.com/', 'M9 9l11 4-5 2-2 5zM5 3v2M3 5h2M10 4l-1 1M4 10l1-1'],
  ] as [$sec, $ttl, $desc, $idf, $idl, $ph, $where, $onf, $site, $ico]): $isOn = $v[$idf] !== '' && $v[$onf] === '1'; ?>
  <form method="post" action="<?= e(url('settings/' . $sec)) ?>" class="card card-b flex flex-col gap-3">
    <?= csrf_field() ?>
    <div class="flex items-start gap-3">
      <span class="w-10 h-10 shrink-0 rounded-lg bg-emerald-50 text-emerald-800 grid place-items-center"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $ico ?>"/></svg></span>
      <div class="flex-1 min-w-0"><h3 class="font-semibold"><?= e($ttl) ?></h3><p class="text-sm text-slate-600"><?= e($desc) ?></p></div>
      <span class="badge shrink-0 <?= $isOn ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $isOn ? 'চালু' : 'বন্ধ' ?></span>
    </div>
    <div><label class="label" for="an-<?= e($sec) ?>"><?= e($idl) ?></label><input id="an-<?= e($sec) ?>" name="<?= e($idf) ?>" class="input font-mono" value="<?= e($v[$idf]) ?>" placeholder="<?= e($ph) ?>" autocomplete="off" spellcheck="false">
      <p class="hint"><?= e($where) ?>। <a class="text-emerald-700 underline" href="<?= e($site) ?>" target="_blank" rel="noopener">খুলুন</a></p></div>
    <div class="mt-auto flex items-center justify-between gap-3 pt-1">
      <label class="flex items-center gap-2.5 text-sm font-medium cursor-pointer"><input type="checkbox" name="<?= e($onf) ?>" value="1" class="peer sr-only" <?= $v[$onf] === '1' ? 'checked' : '' ?>><span aria-hidden="true" class="relative w-10 h-6 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-700 peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-emerald-600 after:content-[''] after:absolute after:top-1 after:left-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4"></span>চালু রাখুন</label>
      <button class="btn btn-primary">সেভ</button>
    </div>
  </form>
  <?php endforeach; ?>
</div>
<p class="hint mb-6">এগুলো আপনার অনলাইন স্টোর আর ল্যান্ডিং পেজে বসে। গ্রাহক ফর্মে যা লেখেন আর অর্ডারের পাতার নাম-ঠিকানা Clarity-র রেকর্ডিং-এ ঢাকা থাকে। চালু করলে আপনার প্রাইভেসি পাতায় এক লাইনে জানিয়ে দিন।</p>
<h2 class="font-semibold text-lg mb-2">বিজ্ঞাপনে আসল বিক্রির খবর পাঠানো</h2>
<div class="card card-b mb-4 text-sm text-slate-700 space-y-1.5">
  <p><b>কী হয়:</b> অর্ডার কনফার্ম বা আসলে ডেলিভারি হলে সেই খবর সার্ভার থেকে সরাসরি Meta, TikTok আর Google Analytics-এ যায়। ফলে বিজ্ঞাপন শেখে কোন ক্লিক থেকে <b>আসল বিক্রি</b> হয়েছে — বাতিল বা রিটার্ন হওয়া অর্ডার নয়।</p>
  <p>গ্রাহকের ফোন, নামের প্রথম অংশ আর জেলা SHA-256 করে (এনক্রিপ্ট করা আকারে) পাঠানো হয়, যেমন প্ল্যাটফর্মগুলো চায়।</p>
  <p class="text-amber-800">⚠️ ওয়েবসাইটের পিক্সেল/প্লাগইন যদি চেকআউটেই <b>Purchase</b> পাঠায়, এখানে একই নাম দিলে বিক্রি দুবার গোনা হবে। তখন ডেলিভারির ইভেন্টের নাম আলাদা দিন (যেমন <code>DeliveredPurchase</code>) আর Meta-তে সেটা দিয়ে Custom Conversion বানিয়ে অপটিমাইজ করুন।</p>
</div>
<div class="grid lg:grid-cols-3 gap-4">
  <?php
  $platformCards = [
      'meta' => ['title' => 'Meta (Facebook/Instagram)', 'id' => ['meta_pixel_id', 'Pixel ID', '১৫-১৬ অঙ্কের সংখ্যা'], 'secret' => ['meta_capi_token', 'Conversions API Access Token', 'Events Manager → Settings → Generate access token'], 'test' => ['meta_test_code', 'Test event code (ঐচ্ছিক)', 'TEST12345'], 'events' => 'Purchase, Lead, বা নিজের নাম'],
      'tiktok' => ['title' => 'TikTok', 'id' => ['tiktok_pixel_code', 'Pixel Code', 'C1A2B3…'], 'secret' => ['tiktok_access_token', 'Events API Access Token', 'Events Manager → Settings → Generate'], 'test' => ['tiktok_test_code', 'Test event code (ঐচ্ছিক)', 'TEST12345'], 'events' => 'CompletePayment, PlaceAnOrder'],
      'ga4' => ['title' => 'Google Analytics (সার্ভার থেকে)', 'id' => null, 'secret' => ['ga4_api_secret', 'Measurement Protocol API secret', 'Admin → Data streams → Measurement Protocol API secrets'], 'test' => null, 'events' => 'purchase'],
  ];
  foreach ($platformCards as $p => $c): ?>
  <form method="post" action="<?= e(url('settings/tracking')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?>
    <div class="flex items-center justify-between"><h2 class="font-semibold"><?= e($c['title']) ?></h2>
      <span class="badge <?= $trackingReady[$p] ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $trackingReady[$p] ? 'চালু' : 'সেটআপ হয়নি' ?></span></div>
    <?php if (!$c['id']): ?><p class="text-sm text-slate-600">Measurement ID উপরের Google Analytics কার্ড থেকে নেয়<?= $v['ga4_measurement_id'] !== '' ? ': ' . e($v['ga4_measurement_id']) : '। আগে ওখানে বসান।' ?></p>
    <?php else: ?><div><label class="label"><?= e($c['id'][1]) ?></label><input name="<?= e($c['id'][0]) ?>" class="input font-mono" value="<?= e($v[$c['id'][0]]) ?>" placeholder="<?= e($c['id'][2]) ?>"></div><?php endif; ?>
    <div><label class="label"><?= e($c['secret'][1]) ?></label><?= $secretWithClear($c['secret'][0], $v[$c['secret'][0]]) ?><p class="hint"><?= e($c['secret'][2]) ?></p></div>
    <?php if ($c['test']): ?><div><label class="label"><?= e($c['test'][1]) ?></label><input name="<?= e($c['test'][0]) ?>" class="input font-mono" value="<?= e($v[$c['test'][0]]) ?>" placeholder="<?= e($c['test'][2]) ?>"><p class="hint">থাকলে সব ইভেন্ট শুধু "Test events"-এ যাবে — পরীক্ষা শেষে মুছে দিন।</p></div><?php endif; ?>
    <?php foreach (App\Services\Tracking::TRIGGERS as $t => $tl): ?>
      <div><label class="label"><?= e($tl) ?> ইভেন্ট</label><input name="<?= e("{$p}_event_{$t}") ?>" class="input font-mono" value="<?= e($v["{$p}_event_{$t}"]) ?>" placeholder="ফাঁকা = পাঠাবে না"></div>
    <?php endforeach; ?>
    <p class="hint">যেমন: <?= e($c['events']) ?>। ডেলিভারির মূল্য = আসলে যা আদায় হয়েছে (আংশিক ডেলিভারিতে কম)।</p>
    <div class="flex gap-2"><button class="btn btn-primary">সেভ</button>
      <button formaction="<?= e(url('settings/test-' . $p)) ?>" class="btn">পরীক্ষা</button></div>
  </form>
  <?php endforeach; ?>
</div>
<form method="post" action="<?= e(url('settings/tracking')) ?>" class="card card-b mt-4 flex flex-wrap items-end gap-3">
  <?= csrf_field() ?>
  <div class="flex-1 min-w-60"><label class="label">Google Tag Manager (Container ID)</label><input name="gtm_container_id" class="input font-mono" value="<?= e($v['gtm_container_id']) ?>" placeholder="GTM-XXXXXXX"></div>
  <button class="btn btn-primary">সেভ</button>
  <p class="hint w-full">আপনার অনলাইন স্টোর আর ল্যান্ডিং পেজে বসে। view_item, add_to_cart, begin_checkout আর purchase ইভেন্ট dataLayer-এ যায়। উপরে Pixel ID দেওয়া থাকলে GTM-এ একই Pixel আবার বসাবেন না, নইলে দুবার গোনা হবে।</p>
</form>
<p class="hint mt-2">Google Ads: GA4-কে Google Ads-এর সাথে লিংক করে GA4-এর <code>purchase</code> কনভার্সন Google Ads-এ import করুন — আলাদা সেটআপ লাগে না।</p>
<div class="card mt-4"><div class="card-h"><h2>সাম্প্রতিক পাঠানো ইভেন্ট</h2><span class="text-xs text-slate-500">ব্যর্থ হলে ১, ৪, ৯, ১৬, ২৫ মিনিট পরে নিজে থেকে আবার চেষ্টা</span></div>
  <div class="card-b"><?= $outboxTable(array_values(array_filter($outbox, fn($r) => $r['kind'] !== 'telegram')), 'tracking') ?></div></div>
<?php endif; ?>

<?php if ($tab === 'sms'): ?>
<form method="post" action="<?= e(url('settings/sms')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?>
  <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="sms_enabled" value="1" <?= $v['sms_enabled'] === '1' ? 'checked' : '' ?>> SMS চালু</label>
  <div><label class="label">গেটওয়ের URL টেমপ্লেট</label><input name="sms_url" class="input font-mono text-xs" value="<?= e($v['sms_url']) ?>" placeholder="https://api.sms.net.bd/sendsms?api_key={api_key}&msg={message}&to={to}">
    <p class="hint">আপনার SMS কোম্পানির API ডকুমেন্টেশন দেখে বসান। {api_key}, {sender_id}, {to} (8801…), {message} নিজে থেকে বসবে।</p></div>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">API Key</label><?= $secretInput('sms_api_key', $v['sms_api_key']) ?></div>
    <div><label class="label">Sender ID (মাস্কিং হলে)</label><input name="sms_sender_id" class="input" value="<?= e($v['sms_sender_id']) ?>"></div>
  </div>
  <div class="space-y-2">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sms_on_confirmed" value="1" <?= $v['sms_on_confirmed'] === '1' ? 'checked' : '' ?>> অর্ডার কনফার্ম হলে SMS</label>
    <textarea name="sms_tpl_confirmed" rows="2" class="input"><?= e($v['sms_tpl_confirmed']) ?></textarea>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sms_on_booked" value="1" <?= $v['sms_on_booked'] === '1' ? 'checked' : '' ?>> কুরিয়ারে পাঠালে SMS</label>
    <textarea name="sms_tpl_booked" rows="2" class="input"><?= e($v['sms_tpl_booked']) ?></textarea>
    <p class="hint">ব্যবহারযোগ্য: {name} {shop} {invoice} {amount} {tracking}। বাংলা SMS-এ ৭০ অক্ষরে এক পার্ট — ছোট রাখলে খরচ কম।</p>
  </div>
  <button class="btn btn-primary">সেভ</button>
</form>
<?php endif; ?>

<?php if ($tab === 'messages'): ?>
<form method="post" action="<?= e(url('settings/messages')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?>
  <p class="text-sm text-slate-700">অর্ডারের পাশের <b>WhatsApp</b> আর <b>মেসেজ</b> বোতাম চাপলে এই লেখাগুলো নিজে থেকে বসে। অর্ডারের অবস্থা দেখে ঠিক লেখাটা বাছাই হয়।</p>
  <p class="hint">নিজে থেকে বসবে: <?php foreach (['name' => 'নাম', 'shop' => 'দোকান', 'invoice' => 'অর্ডার নম্বর', 'items' => 'পণ্যের তালিকা', 'amount' => 'কত টাকা দেবেন', 'address' => 'ঠিকানা', 'courier' => 'কুরিয়ার', 'tracking' => 'ট্র্যাকিং লিংক'] as $k => $l): ?><code>{<?= $k ?>}</code> <?= e($l) ?> &nbsp; <?php endforeach; ?></p>
  <?php foreach (App\Services\OrderMessage::TEMPLATES as $k => [$l]): ?>
  <div><label class="label" for="mt-<?= $k ?>"><?= e($l) ?></label><textarea id="mt-<?= $k ?>" name="msg_tpl_<?= $k ?>" rows="<?= $k === 'blank' ? 2 : 6 ?>" maxlength="1000" class="input"><?= e($v['msg_tpl_' . $k]) ?></textarea></div>
  <?php endforeach; ?>
  <p class="hint">কোনো ঘর খালি করে সেভ করলে আগের লেখা ফিরে আসবে।</p>
  <button class="btn btn-primary">সেভ</button>
</form>
<?php endif; ?>

<?php if ($tab === 'fraud'): ?>
<form method="post" action="<?= e(url('settings/fraud')) ?>" class="card card-b space-y-4 max-w-xl">
  <?= csrf_field() ?>
  <p class="text-sm text-slate-600">গ্রাহকের সফল ডেলিভারির হার অনুযায়ী রং:</p>
  <div class="grid grid-cols-2 gap-3">
    <div><label class="label">নিরাপদ (এর সমান বা বেশি %)</label><input name="fraud_safe_rate" type="number" min="1" max="100" class="input num" value="<?= e($v['fraud_safe_rate'] ?: 80) ?>"></div>
    <div><label class="label">ঝুঁকিপূর্ণ (এর কম %)</label><input name="fraud_risky_rate" type="number" min="1" max="100" class="input num" value="<?= e($v['fraud_risky_rate'] ?: 50) ?>"></div>
  </div>
  <p class="hint">মাঝের অংশ "সাবধান"। দুই বা তার বেশি দোকান কোনো নম্বর ব্লক করলে সেটা সবসময় ঝুঁকিপূর্ণ দেখাবে।</p>
  <button class="btn btn-primary">সেভ</button>
</form>
<?php endif; ?>

<?php if ($tab === 'integrations'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('integrations')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">WooCommerce স্টোর যোগ করুন</h2>
    <div><label class="label">স্টোরের নাম</label><input name="name" class="input" placeholder="যেমন DNJ Shop ওয়েবসাইট" required></div>
    <div><label class="label">ওয়েবসাইট</label><input name="url" class="input" placeholder="https://dnj-shop.com"></div>
    <button class="btn btn-primary">যোগ করুন</button>
    <div class="text-xs text-slate-600 space-y-1 pt-2 border-t border-slate-100">
      <p class="font-medium">WooCommerce-এ যা করবেন:</p>
      <ol class="list-decimal pl-5 space-y-0.5"><li>WooCommerce → Settings → Advanced → Webhooks → Add webhook</li><li>Topic: <b>Order created</b>, Status: Active</li><li>Delivery URL ও Secret নিচের তালিকা থেকে বসান</li><li>চাইলে আরেকটা webhook "Order updated" দিয়ে (বাতিল অর্ডার এখানেও বাতিল হবে)</li></ol>
    </div>
  </form>
  <div class="card">
    <div class="card-h"><h2>সংযুক্ত স্টোর</h2></div>
    <?php if ($newSecret): ?><div class="mx-4 mt-3 rounded-lg bg-amber-50 border border-amber-200 p-3 text-sm">নতুন স্টোরের Secret (একবারই দেখানো হচ্ছে, কপি করে রাখুন):<div class="font-mono break-all bg-white border rounded px-2 py-1 mt-1 select-all"><?= e($newSecret) ?></div></div><?php endif; ?>
    <ul class="divide-y divide-slate-100">
      <?php $integrations = array_values(array_filter($integrations, fn($x) => $x['type'] === 'woocommerce')); ?>
      <?php foreach ($integrations as $i): ?>
        <li class="p-4 text-sm space-y-1">
          <div class="flex justify-between gap-2"><span class="font-medium"><?= e($i['name']) ?></span>
            <form method="post" action="<?= e(url('integrations/' . $i['id'] . '/delete')) ?>"><?= csrf_field() ?><button class="text-xs text-rose-600" data-confirm="এই সংযোগ মুছবেন? ওয়েবসাইটের নতুন অর্ডার আর আসবে না।">মুছুন</button></form></div>
          <div class="text-xs text-slate-500">Delivery URL:</div>
          <div class="font-mono text-xs break-all bg-slate-50 border rounded px-2 py-1 select-all"><?= e(url('webhook/woocommerce/' . $i['token'])) ?></div>
          <div class="text-xs text-slate-500">শেষ অর্ডার এসেছে: <?= bn_date($i['last_received_at'], true) ?></div>
          <?php if (!empty($i['status_url'])): ?><div class="text-xs text-emerald-700">অর্ডারের অবস্থা আর ট্র্যাকিং কোড ফেরত যাচ্ছে: <?= e((string) parse_url((string) $i['status_url'], PHP_URL_HOST)) ?></div><?php endif; ?>
          <details class="pt-1" <?= App\Services\WooSync::hasKeys($i) ? 'open' : '' ?>><summary class="cursor-pointer text-xs text-emerald-700">আগের পণ্য ও অর্ডার এক ক্লিকে আনুন</summary>
            <div class="mt-2 space-y-3 rounded-lg border border-slate-200 p-3">
              <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-0.5">
                <li>WordPress → WooCommerce → Settings → Advanced → <b>REST API</b> → Add key</li>
                <li>Description: DNJ IT eCom, Permissions: <b>Read</b> → Generate API key</li>
                <li>Consumer key আর Consumer secret নিচে বসিয়ে সেভ করুন (আমরা শুধু পড়ি, ওয়েবসাইটে কিছু বদলাই না)</li>
              </ol>
              <form method="post" action="<?= e(url('integrations/' . $i['id'] . '/api-keys')) ?>" class="space-y-2">
                <?= csrf_field() ?>
                <input name="url" class="input" value="<?= e((string) $i['url']) ?>" placeholder="https://dnj-shop.com" required>
                <div class="grid sm:grid-cols-2 gap-2">
                  <input name="api_key" class="input font-mono !text-xs" autocomplete="off" placeholder="<?= $i['api_key'] ? 'ck_•••••• (সেভ করা আছে)' : 'ck_…' ?>">
                  <input name="api_secret" class="input font-mono !text-xs" autocomplete="off" placeholder="<?= $i['api_secret'] ? 'cs_•••••• (সেভ করা আছে)' : 'cs_…' ?>">
                </div>
                <button class="btn btn-sm">সেভ ও পরীক্ষা</button>
              </form>
              <?php if (App\Services\WooSync::hasKeys($i)): ?>
              <div class="border-t border-slate-100 pt-3 space-y-2" data-woo-import="<?= e(url('integrations/' . $i['id'] . '/import')) ?>">
                <div class="flex flex-wrap gap-2 items-center">
                  <button type="button" class="btn btn-sm btn-primary" data-woo-run="products">পণ্য আনুন</button>
                  <select class="input !w-auto !py-1 text-xs" data-woo-since>
                    <option value="30">শেষ ৩০ দিনের অর্ডার</option><option value="90" selected>শেষ ৯০ দিনের অর্ডার</option><option value="365">শেষ ১ বছরের অর্ডার</option><option value="0">সব অর্ডার</option>
                  </select>
                  <button type="button" class="btn btn-sm btn-primary" data-woo-run="orders">অর্ডার আনুন</button>
                </div>
                <div class="text-xs text-slate-600" data-woo-status><?= $i['last_import_at'] ? 'শেষ ইমপোর্ট: ' . e(bn_date($i['last_import_at'], true)) : 'আগে পণ্য, তারপর অর্ডার আনুন — SKU মিলিয়ে অর্ডারের পণ্য চেনা যায়।' ?></div>
                <p class="hint">আবার চালালেও ডুপ্লিকেট হয় না। পুরোনো অর্ডার আনার সময় SMS, Telegram, পিক্সেল বা শিটে কিছু যায় না। Completed → ডেলিভারি, Cancelled/Failed → বাতিল, Processing/Pending → নতুন। আগে থেকে থাকা পণ্যের স্টক আর ক্রয়মূল্য বদলায় না।</p>
              </div>
              <?php endif; ?>
            </div>
          </details>
          <?php if ($i['public_key']): ?>
          <details class="pt-1"><summary class="cursor-pointer text-xs text-emerald-700">অসম্পূর্ণ অর্ডার ধরার স্ক্রিপ্ট</summary>
            <p class="text-xs text-slate-600 mt-1">চেকআউটে ফোন নম্বর দিয়ে অর্ডার না করে চলে গেলে "অসম্পূর্ণ অর্ডার" তালিকায় আসবে। ওয়েবসাইটের ফুটারে বসান — যেমন <b>Header Footer Code Manager</b> বা <b>WPCode</b> প্লাগইন দিয়ে, শুধু Checkout পেজে।</p>
            <div class="flex gap-2 mt-1 items-start"><textarea id="snip<?= (int) $i['id'] ?>" rows="3" readonly class="input font-mono !text-xs" onclick="this.select()"><?= e(App\Services\IncompleteService::snippet($i['public_key'])) ?></textarea>
              <button type="button" class="btn btn-sm" data-copy="#snip<?= (int) $i['id'] ?>">কপি</button></div>
          </details>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if (!$integrations): ?><li class="p-6 text-center text-sm text-slate-500">কোনো স্টোর যুক্ত নেই</li><?php endif; ?>
    </ul>
  </div>
</div>
<?php endif; ?>

<?php if ($tab === 'gsheet'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/gsheet')) ?>" class="card card-b space-y-4">
    <?= csrf_field() ?>
    <h2 class="font-semibold">নতুন অর্ডার Google Sheet-এ</h2>
    <p class="text-sm text-slate-600">প্রতিটা নতুন অর্ডার শিটে নতুন সারি হয়ে যাবে; অবস্থা বদলালে (কনফার্ম, কুরিয়ারে, ডেলিভারি…) একই সারি আপডেট হবে। কোনো Google লগইন বা পাসওয়ার্ড এখানে দিতে হয় না।</p>
    <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-1">
      <li>নতুন একটা Google Sheet খুলুন → <b>Extensions → Apps Script</b></li>
      <li>সেখানে যা আছে মুছে ডান পাশের কোড পেস্ট করুন → Save</li>
      <li><b>Deploy → New deployment</b> → টাইপ <b>Web app</b> → Execute as: <b>Me</b>, Who has access: <b>Anyone</b> → Deploy (প্রথমবার Google অনুমতি চাইবে — Allow দিন)</li>
      <li>যে <b>Web app URL</b> দেখাবে (…/exec দিয়ে শেষ) সেটা নিচে বসিয়ে সেভ করুন, তারপর "পরীক্ষা" চাপুন</li>
    </ol>
    <div><label class="label">Web app URL</label><?= $secretWithClear('gsheet_url', $v['gsheet_url'], 'https://script.google.com/macros/s/…/exec') ?></div>
    <label class="flex items-center gap-2"><input type="checkbox" name="gsheet_on" value="1" <?= $v['gsheet_on'] === '1' ? 'checked' : '' ?>> চালু (নতুন অর্ডার আর অবস্থা বদল শিটে যাবে)</label>
    <div class="flex flex-wrap gap-2">
      <button class="btn btn-primary">সেভ</button>
    </div>
  </form>
  <div class="card card-b space-y-3">
    <div class="flex items-center justify-between"><h2 class="font-semibold">Apps Script কোড</h2><button type="button" class="btn btn-sm" data-copy="#gsScript">কপি</button></div>
    <textarea id="gsScript" rows="14" readonly class="input font-mono !text-xs" onclick="this.select()"><?= e($gsheetScript) ?></textarea>
    <p class="hint">কোডে আপনার দোকানের গোপন টোকেন আছে — এটা ছাড়া কেউ শিটে লিখতে পারবে না। কোড কাউকে শেয়ার করবেন না।</p>
  </div>
  <div class="card card-b space-y-3">
    <h2 class="font-semibold">পরীক্ষা ও আগের অর্ডার</h2>
    <div class="flex flex-wrap gap-2">
      <form method="post" action="<?= e(url('settings/test-gsheet')) ?>"><?= csrf_field() ?><button class="btn">পরীক্ষা (শেষ অর্ডারটা পাঠান)</button></form>
      <button type="button" class="btn" data-gs-backfill="<?= e(url('gsheet/backfill')) ?>">আগের সব অর্ডার শিটে পাঠান</button>
    </div>
    <div class="text-xs text-slate-600" data-gs-status></div>
  </div>
  <div class="card card-b">
    <h2 class="font-semibold mb-2">শেষ কয়েকটা পাঠানো</h2>
    <?= $outboxTable(array_values(array_filter($outbox, fn($r) => $r['kind'] === 'gsheet')), 'gsheet') ?>
  </div>
</div>
<?php endif; ?>

<?php if ($tab === 'messenger'): $hookUrl = url('webhook/messenger/' . $business['webhook_token']); ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/messenger')) ?>" class="card card-b space-y-4">
    <?= csrf_field() ?>
    <h2 class="font-semibold">ফেসবুক পেজ → খসড়া অর্ডার</h2>
    <p class="text-sm text-slate-600">কাস্টমার পেজের মেসেঞ্জারে মোবাইল নম্বর আর ঠিকানা দিলে "মেসেঞ্জার অর্ডার"-এ নিজে থেকে খসড়া আসবে। আপনি দেখে কনফার্ম করবেন — নিজে থেকে কোনো অর্ডার বা মেসেজ পাঠানো হয় না।</p>
    <div><label class="label">Page ID</label><input name="messenger_page_id" class="input font-mono" value="<?= e($v['messenger_page_id']) ?>" placeholder="যেমন 102345678901234"><p class="hint">ফাঁকা রাখলে টোকেন থেকে নিজে বসবে</p></div>
    <div><label class="label">Page Access Token</label><?= $secretWithClear('messenger_page_token', $v['messenger_page_token'], 'EA…') ?></div>
    <div><label class="label">App Secret</label><?= $secretWithClear('messenger_app_secret', $v['messenger_app_secret'], '৩২ অক্ষর') ?><p class="hint">এটা দিয়ে যাচাই হয় মেসেজটা সত্যিই ফেসবুক থেকে এসেছে</p></div>
    <label class="flex items-center gap-2"><input type="checkbox" name="messenger_on" value="1" <?= $v['messenger_on'] === '1' ? 'checked' : '' ?>> চালু</label>
    <div class="flex flex-wrap gap-2"><button class="btn btn-primary">সেভ</button></div>
  </form>
  <div class="card card-b space-y-3">
    <h2 class="font-semibold">Meta অ্যাপে যা বসাবেন</h2>
    <div><div class="label">Callback URL</div><div class="flex gap-2"><input id="msgrHook" readonly class="input font-mono !text-xs" value="<?= e($hookUrl) ?>"><button type="button" class="btn btn-sm" data-copy="#msgrHook">কপি</button></div></div>
    <div><div class="label">Verify token</div><div class="flex gap-2"><input id="msgrVerify" readonly class="input font-mono !text-xs" value="<?= e($messengerVerify) ?>"><button type="button" class="btn btn-sm" data-copy="#msgrVerify">কপি</button></div></div>
    <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-1">
      <li>developers.facebook.com → My Apps → <b>Create App</b> (Business) → <b>Messenger</b> যোগ করুন</li>
      <li>Messenger → Settings → <b>Webhooks</b>: উপরের Callback URL আর Verify token দিন → Verify and save; Fields-এ <b>messages</b> ও <b>message_echoes</b> টিক দিন</li>
      <li>একই পেজে <b>Access Tokens</b> → পেজ যুক্ত করে <b>Generate token</b> → টোকেনটা বাঁ পাশে বসান</li>
      <li>App settings → Basic → <b>App Secret</b> (Show) → বাঁ পাশে বসান → সেভ → নিচের "সংযোগ পরীক্ষা"</li>
    </ol>
    <form method="post" action="<?= e(url('settings/test-messenger')) ?>"><?= csrf_field() ?><button class="btn">সংযোগ পরীক্ষা ও পেজ যুক্ত করুন</button></form>
    <p class="hint">নিজের পেজে (আপনি অ্যাপ আর পেজ দুটোর অ্যাডমিন) অ্যাপ "Development" মোডেই কাজ করে। অন্য দোকানের পেজের জন্য পরে Meta-র App Review লাগবে।</p>
  </div>
</div>
<?php endif; ?>
