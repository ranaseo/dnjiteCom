<?php
use App\Services\Couriers\Couriers;

$tabs = ['general' => 'General', 'couriers' => 'Courier', 'sms' => 'SMS', 'messages' => 'Message texts', 'telegram' => 'Telegram', 'gsheet' => 'Google Sheets', 'messenger' => 'Messenger', 'tracking' => 'Ad tracking', 'fraud' => 'Fraud check', 'integrations' => 'Website connection'];
if (!isset($tabs[$tab])) {
    $tab = $tab === 'webhooks' ? 'couriers' : 'general';
}
$newSecret = $_SESSION['_new_secret'] ?? null;
unset($_SESSION['_new_secret']);
$secretInput = fn(string $name, string $value, string $ph = '') => '<input name="' . te($name) . '" class="input font-mono" value="' . te($value) . '" placeholder="' . te($ph) . '" autocomplete="off">';
// গোপন ঘর + (মান থাকলে) "মুছে ফেলুন" টিক
$secretWithClear = fn(string $name, string $value, string $ph = '') => $secretInput($name, $value, $ph)
    . ($value !== '' ? '<label class="flex items-center gap-1.5 text-xs text-slate-500 mt-1"><input type="checkbox" name="' . te($name) . '__clear" value="1"> Clear</label>' : '');
$outboxTable = function (array $rows, string $tab): string {
    if (!$rows) {
        return '<p class="text-sm text-slate-500">Nothing sent yet.</p>';
    }
    $badge = ['sent' => 'bg-green-100 text-green-800', 'pending' => 'bg-amber-100 text-amber-800', 'sending' => 'bg-sky-100 text-sky-800', 'failed' => 'bg-rose-100 text-rose-800'];
    $label = ['sent' => 'Sent', 'pending' => 'Waiting', 'sending' => 'Sending', 'failed' => 'Failed'];
    $h = '<div class="overflow-x-auto"><table class="tbl"><tr><th>Where</th><th>Orders</th><th>Status</th><th>Time</th><th></th></tr>';
    foreach ($rows as $r) {
        $h .= '<tr><td>' . te(['meta' => 'Meta', 'tiktok' => 'TikTok', 'ga4' => 'GA4', 'telegram' => 'Telegram', 'gsheet' => 'Google Sheet', 'site' => 'Website', 'push' => 'Phone'][$r['kind']] ?? $r['kind']) . '</td>'
            . '<td class="text-sm">' . te((string) $r['label']) . '</td>'
            . '<td><span class="badge ' . ($badge[$r['status']] ?? '') . '">' . te($label[$r['status']] ?? $r['status']) . '</span>'
            . ($r['last_error'] ? '<div class="text-xs text-rose-700 mt-1 max-w-72">' . te($r['last_error']) . '</div>' : '') . '</td>'
            . '<td class="text-xs text-slate-500 whitespace-nowrap">' . te(bn_date((string) ($r['sent_at'] ?? $r['created_at']), true)) . '</td><td>';
        if ($r['status'] === 'failed') {
            $h .= '<form method="post" action="' . te(url('settings/outbox-retry')) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="tab" value="' . te($tab) . '"><button class="btn btn-sm">Send again</button></form>';
        }
        $h .= '</td></tr>';
    }
    return $h . '</table></div>';
};
?>
<h1 class="text-xl font-semibold text-slate-900">Settings</h1>
<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach ($tabs as $k => $label): ?><a href="<?= e(url('settings', ['tab' => $k])) ?>" class="tab <?= $tab === $k ? 'tab-on' : '' ?>"><?= te($label) ?></a><?php endforeach; ?>
</div>

<?php if ($tab === 'general'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/business')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">Business details</h2>
    <div><label class="label">Business name</label><input name="name" class="input" value="<?= e($business['name']) ?>" required></div>
    <div><label class="label">Phone (printed on labels)</label><input name="phone" class="input" value="<?= e($business['phone'] ?? '') ?>"></div>
    <div><label class="label">Address</label><textarea name="address" rows="2" class="input"><?= e($business['address'] ?? '') ?></textarea></div>
    <button class="btn btn-primary">Save</button>
  </form>
  <?php if ($business['role'] === 'owner'): ?>
  <form method="post" action="<?= e(url('business/create')) ?>" class="card card-b space-y-3 lg:order-last">
    <?= csrf_field() ?><h2 class="font-semibold">Open another shop</h2>
    <p class="text-xs text-slate-500">A separate shop under the same login. Orders, stock, courier API and accounts are all kept apart. Switch shops from the dropdown at the top.</p>
    <div class="flex gap-2"><input name="name" class="input" placeholder="e.g. OwnCare BD" required><button class="btn btn-primary">Open</button></div>
  </form>
  <?php endif; ?>
  <form method="post" action="<?= e(url('settings/general')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">Orders & accounting</h2>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label">Invoice prefix</label><input name="invoice_prefix" class="input" value="<?= e($v['invoice_prefix'] ?: 'DNJ') ?>" maxlength="8"></div>
      <div><label class="label">Default delivery charge</label><input name="default_delivery_charge" type="number" class="input num" value="<?= e($v['default_delivery_charge']) ?>"></div>
      <div><label class="label">Default courier</label><select name="default_courier" class="input"><?php foreach (Couriers::ALL as $k => $l): ?><option value="<?= e($k) ?>" <?= $v['default_courier'] === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select></div>
      <div><label class="label">Return charge (default)</label><input name="default_return_charge" type="number" class="input num" value="<?= e($v['default_return_charge']) ?>"><p class="hint">Deducted from profit when a parcel is returned</p></div>
      <div><label class="label">Days before COD is overdue</label><input name="cod_overdue_days" type="number" min="1" class="input num" value="<?= e($v['cod_overdue_days'] ?: 7) ?>"></div>
    </div>
    <button class="btn btn-primary">Save</button>
  </form>
</div>
<?php endif; ?>

<?php if ($tab === 'couriers'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/steadfast')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?>
    <div class="flex items-center justify-between"><h2 class="font-semibold">Steadfast</h2><?= in_array('steadfast', $configured, true) ? '<span class="badge bg-green-100 text-green-800">Connected</span>' : '<span class="badge bg-slate-100 text-slate-600">Not set up</span>' ?></div>
    <p class="text-xs text-slate-500">Get both keys from the Steadfast merchant panel → API section. Money goes straight to your Steadfast account.</p>
    <div><label class="label">API Key</label><?= $secretInput('steadfast_api_key', $v['steadfast_api_key']) ?></div>
    <div><label class="label">Secret Key</label><?= $secretInput('steadfast_secret_key', $v['steadfast_secret_key']) ?></div>
    <div><label class="label">Return charge (Steadfast)</label><input name="return_charge_steadfast" type="number" class="input num" value="<?= e($v['return_charge_steadfast']) ?>" placeholder="Leave blank to use the default"></div>
    <details class="text-sm"><summary class="cursor-pointer text-slate-600">Advanced</summary>
      <div class="mt-2"><label class="label">API base URL</label><input name="steadfast_base_url" class="input font-mono text-xs" value="<?= e($v['steadfast_base_url']) ?>" placeholder="https://portal.packzy.com/api/v1"></div>
    </details>
    <div class="rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs space-y-2">
      <div class="font-medium text-slate-700">Status webhook (optional, but recommended)</div>
      <div>Enter this URL in the Steadfast panel:<div class="font-mono break-all bg-white border rounded px-2 py-1 mt-1 select-all"><?= te($webhooks['steadfast']) ?></div></div>
      <div>
        <label class="label !text-xs">Auth token: copy it into the "Auth token" field on Steadfast's Webhook page</label>
        <?php if ($steadfastToken !== ''): ?>
          <div class="flex gap-2"><input id="sfToken" class="input font-mono !text-xs" value="<?= e($steadfastToken) ?>" readonly onclick="this.select()"><button type="button" class="btn btn-sm" data-copy="#sfToken">Copy</button></div>
          <button formaction="<?= e(url('settings/steadfast-token')) ?>" formnovalidate class="text-xs text-slate-500 underline mt-1" data-confirm="If you create a new token, you must also update it in Steadfast. Continue?">Create a new token</button>
        <?php else: ?>
          <button formaction="<?= e(url('settings/steadfast-token')) ?>" formnovalidate class="btn btn-sm">Create token</button>
        <?php endif; ?>
        <details class="mt-1"><summary class="cursor-pointer text-slate-500">To use your own token</summary><div class="mt-1"><?= $secretInput('steadfast_webhook_token', '', 'Paste the token you have in Steadfast here') ?></div></details>
      </div>
    </div>
    <div class="flex gap-2"><button class="btn btn-primary">Save</button></div>
  </form>

  <form method="post" action="<?= e(url('settings/pathao')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?>
    <div class="flex items-center justify-between"><h2 class="font-semibold">Pathao</h2><?= in_array('pathao', $configured, true) ? '<span class="badge bg-green-100 text-green-800">Connected</span>' : '<span class="badge bg-slate-100 text-slate-600">Not set up</span>' ?></div>
    <p class="text-xs text-slate-500">Pathao merchant panel → Developers API → turn on Merchant API Credentials.</p>
    <div class="grid grid-cols-2 gap-3">
      <div><label class="label">Client ID</label><?= $secretInput('pathao_client_id', $v['pathao_client_id']) ?></div>
      <div><label class="label">Client Secret</label><?= $secretInput('pathao_client_secret', $v['pathao_client_secret']) ?></div>
      <div><label class="label">Merchant email</label><?= $secretInput('pathao_username', $v['pathao_username']) ?></div>
      <div><label class="label">Merchant password</label><input type="password" name="pathao_password" class="input" value="<?= e($v['pathao_password']) ?>" autocomplete="new-password"></div>
      <div><label class="label">Store ID</label>
        <?php if ($pathaoStores): ?>
          <select name="pathao_store_id" class="input" required><option value="">— Choose a store —</option><?php foreach ($pathaoStores as $st): ?><option value="<?= e($st['id']) ?>" <?= (string) $v['pathao_store_id'] === (string) $st['id'] ? 'selected' : '' ?>><?= te($st['name'] . ' (' . $st['id'] . ')') ?></option><?php endforeach; ?></select>
        <?php else: ?>
          <input name="pathao_store_id" class="input num" value="<?= e($v['pathao_store_id']) ?>"><p class="hint">Run "Test connection" to load the list</p>
        <?php endif; ?>
      </div>
      <div><label class="label">Return charge (Pathao)</label><input name="return_charge_pathao" type="number" class="input num" value="<?= e($v['return_charge_pathao']) ?>"></div>
    </div>
    <label class="text-sm flex items-center gap-2"><input type="checkbox" name="pathao_sandbox" value="1" <?= $v['pathao_sandbox'] === '1' ? 'checked' : '' ?>> Sandbox (test) mode</label>
    <div class="rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs space-y-2">
      <div class="font-medium text-slate-700">Status webhook</div>
      <div>Enter this callback URL in the Pathao Developers API:<div class="font-mono break-all bg-white border rounded px-2 py-1 mt-1 select-all"><?= te($webhooks['pathao']) ?></div></div>
      <div><label class="label !text-xs">Webhook secret (to enter in Pathao)</label><?= $secretInput('pathao_webhook_secret', $v['pathao_webhook_secret']) ?></div>
    </div>
    <button class="btn btn-primary">Save</button>
  </form>
</div>
<div class="flex flex-wrap gap-2">
  <form method="post" action="<?= e(url('settings/test/steadfast')) ?>"><?= csrf_field() ?><button class="btn">Test Steadfast connection</button></form>
  <form method="post" action="<?= e(url('settings/test/pathao')) ?>"><?= csrf_field() ?><button class="btn">Test Pathao connection and load stores</button></form>
  <form method="post" action="<?= e(url('settings/rotate-webhook')) ?>"><?= csrf_field() ?><button class="btn btn-danger" data-confirm="If you create a new webhook URL, you must also change it in the courier's panel. Continue?">Change webhook URL</button></form>
</div>
<p class="text-xs text-slate-500">Steadfast locks the account for an hour after repeated attempts with a wrong key. Test once, then fix the key.</p>
<?php endif; ?>

<?php if ($tab === 'telegram'): ?>
<div class="grid lg:grid-cols-2 gap-4">
<form method="post" action="<?= e(url('settings/telegram')) ?>" class="card card-b space-y-4">
  <?= csrf_field() ?>
  <h2 class="font-semibold">Order alerts on Telegram</h2>
  <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-1">
    <li>In Telegram, message <b>@BotFather</b>and send <code>/newbot</code> to create a bot. It gives you a <b>token</b> .</li>
    <li>Add the bot to your group (or make it an admin of your channel) and send any message in the group.</li>
    <li>To find the group's <b>chat id</b> , add <b>@RawDataBot</b>to the group and it will show you (it usually starts with -100).</li>
  </ol>
  <div><label class="label">Bot token</label><?= $secretWithClear('telegram_bot_token', $v['telegram_bot_token'], '123456789:AA…') ?></div>
  <div><label class="label">Chat id</label><input name="telegram_chat_id" class="input font-mono" value="<?= e($v['telegram_chat_id']) ?>" placeholder="-1001234567890 or @channelname"></div>
  <div class="space-y-1.5">
    <div class="label">When to send alerts</div>
    <?php foreach (App\Services\Telegram::EVENTS as $k => $label): ?>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="telegram_on_<?= e($k) ?>" value="1" <?= ($v['telegram_on_' . $k] ?? '') === '1' ? 'checked' : '' ?>> <?= te($label) ?></label>
    <?php endforeach; ?>
  </div>
  <div class="flex gap-2"><button class="btn btn-primary">Save</button>
    <button formaction="<?= e(url('settings/test-telegram')) ?>" class="btn">Send a test message</button></div>
  <p class="hint">Save first, then test. Each shop can have its own group, or share one; the message includes the shop's name.</p>
</form>
<div class="card"><div class="card-h"><h2>Recently sent</h2></div><div class="card-b"><?= $outboxTable(array_values(array_filter($outbox, fn($r) => $r['kind'] === 'telegram')), 'telegram') ?></div></div>
</div>
<?php endif; ?>

<?php if ($tab === 'tracking'): ?>
<h2 class="font-semibold text-lg mb-2">Who visits your shop and what they do</h2>
<div class="grid md:grid-cols-2 gap-4 mb-2">
  <?php foreach ([
      ['ga4-web', 'Google Analytics', 'Free reports on where your visitors come from and which pages they see.', 'ga4_measurement_id', 'Measurement ID', 'G-ABC123XYZ', 'In Google Analytics: Admin → Data streams → your store → Measurement ID', 'ga4_on', 'https://analytics.google.com/', 'M4 20V10M10 20V4M16 20v-7M22 20H2'],
      ['clarity', 'Microsoft Clarity', 'Free screen recordings and heatmaps that show where shoppers tap and where they get stuck.', 'clarity_project_id', 'Project ID', 'abc123xyz9', 'In Microsoft Clarity: Settings → Overview → Project ID (pasting the whole code works too)', 'clarity_on', 'https://clarity.microsoft.com/', 'M9 9l11 4-5 2-2 5zM5 3v2M3 5h2M10 4l-1 1M4 10l1-1'],
  ] as [$sec, $ttl, $desc, $idf, $idl, $ph, $where, $onf, $site, $ico]): $isOn = $v[$idf] !== '' && $v[$onf] === '1'; ?>
  <form method="post" action="<?= e(url('settings/' . $sec)) ?>" class="card card-b flex flex-col gap-3">
    <?= csrf_field() ?>
    <div class="flex items-start gap-3">
      <span class="w-10 h-10 shrink-0 rounded-lg bg-emerald-50 text-emerald-800 grid place-items-center"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $ico ?>"/></svg></span>
      <div class="flex-1 min-w-0"><h3 class="font-semibold"><?= te($ttl) ?></h3><p class="text-sm text-slate-600"><?= te($desc) ?></p></div>
      <span class="badge shrink-0 <?= $isOn ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $isOn ? 'On' : 'Off' ?></span>
    </div>
    <div><label class="label" for="an-<?= e($sec) ?>"><?= te($idl) ?></label><input id="an-<?= e($sec) ?>" name="<?= e($idf) ?>" class="input font-mono" value="<?= e($v[$idf]) ?>" placeholder="<?= te($ph) ?>" autocomplete="off" spellcheck="false">
      <p class="hint"><?= te($where) ?>। <a class="text-emerald-700 underline" href="<?= e($site) ?>" target="_blank" rel="noopener">Open</a></p></div>
    <div class="mt-auto flex items-center justify-between gap-3 pt-1">
      <label class="flex items-center gap-2.5 text-sm font-medium cursor-pointer"><input type="checkbox" name="<?= e($onf) ?>" value="1" class="peer sr-only" <?= $v[$onf] === '1' ? 'checked' : '' ?>><span aria-hidden="true" class="relative w-10 h-6 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-700 peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-emerald-600 after:content-[''] after:absolute after:top-1 after:left-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4"></span>Switch on</label>
      <button class="btn btn-primary">Save</button>
    </div>
  </form>
  <?php endforeach; ?>
</div>
<p class="hint mb-6">These run on your online store and landing pages. What shoppers type in forms, and the name and address on the order page, are hidden in Clarity recordings. When you switch one on, mention it in a line on your privacy page.</p>
<h2 class="font-semibold text-lg mb-2">Send real sales to your ads</h2>
<div class="card card-b mb-4 text-sm text-slate-700 space-y-1.5">
  <p><b>What happens:</b> When an order is confirmed or actually delivered, the server reports it directly to Meta, TikTok and Google Analytics. Your ads then learn which clicks lead to <b>real sales</b> , not to cancelled or returned orders.</p>
  <p>The customer's phone, first name and district are sent as SHA-256 hashes (encrypted), as the platforms require.</p>
  <p class="text-amber-800">⚠️ If your website's pixel/plugin already sends <b>Purchase</b> at checkout, using the same name here will count sales twice. Give the delivery event a different name (e.g. <code>DeliveredPurchase</code>) and create a Custom Conversion with it in Meta to optimise for.</p>
</div>
<div class="grid lg:grid-cols-3 gap-4">
  <?php
  $platformCards = [
      'meta' => ['title' => 'Meta (Facebook/Instagram)', 'id' => ['meta_pixel_id', 'Pixel ID', '15–16 digit number'], 'secret' => ['meta_capi_token', 'Conversions API Access Token', 'Events Manager → Settings → Generate access token'], 'test' => ['meta_test_code', 'Test event code (optional)', 'TEST12345'], 'events' => 'Purchase, Lead, or your own name'],
      'tiktok' => ['title' => 'TikTok', 'id' => ['tiktok_pixel_code', 'Pixel Code', 'C1A2B3…'], 'secret' => ['tiktok_access_token', 'Events API Access Token', 'Events Manager → Settings → Generate'], 'test' => ['tiktok_test_code', 'Test event code (optional)', 'TEST12345'], 'events' => 'CompletePayment, PlaceAnOrder'],
      'ga4' => ['title' => 'Google Analytics (from the server)', 'id' => null, 'secret' => ['ga4_api_secret', 'Measurement Protocol API secret', 'Admin → Data streams → Measurement Protocol API secrets'], 'test' => null, 'events' => 'purchase'],
  ];
  foreach ($platformCards as $p => $c): ?>
  <form method="post" action="<?= e(url('settings/tracking')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?>
    <div class="flex items-center justify-between"><h2 class="font-semibold"><?= te($c['title']) ?></h2>
      <span class="badge <?= $trackingReady[$p] ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $trackingReady[$p] ? 'On' : 'Not set up' ?></span></div>
    <?php if (!$c['id']): ?><p class="text-sm text-slate-600">The Measurement ID comes from the Google Analytics card above<?= $v['ga4_measurement_id'] !== '' ? ': ' . te($v['ga4_measurement_id']) : '. Add it there first.' ?></p>
    <?php else: ?><div><label class="label"><?= te($c['id'][1]) ?></label><input name="<?= e($c['id'][0]) ?>" class="input font-mono" value="<?= e($v[$c['id'][0]]) ?>" placeholder="<?= te($c['id'][2]) ?>"></div><?php endif; ?>
    <div><label class="label"><?= te($c['secret'][1]) ?></label><?= $secretWithClear($c['secret'][0], $v[$c['secret'][0]]) ?><p class="hint"><?= te($c['secret'][2]) ?></p></div>
    <?php if ($c['test']): ?><div><label class="label"><?= te($c['test'][1]) ?></label><input name="<?= e($c['test'][0]) ?>" class="input font-mono" value="<?= e($v[$c['test'][0]]) ?>" placeholder="<?= te($c['test'][2]) ?>"><p class="hint">is set, all events go only to "Test events". Clear it after testing.</p></div><?php endif; ?>
    <?php foreach (App\Services\Tracking::TRIGGERS as $t => $tl): ?>
      <div><label class="label"><?= te($tl) ?> Events</label><input name="<?= e("{$p}_event_{$t}") ?>" class="input font-mono" value="<?= e($v["{$p}_event_{$t}"]) ?>" placeholder="Blank = don't send"></div>
    <?php endforeach; ?>
    <p class="hint">e.g. <?= te($c['events']) ?>. The delivery value is what was actually collected (less for partial deliveries).</p>
    <div class="flex gap-2"><button class="btn btn-primary">Save</button>
      <button formaction="<?= e(url('settings/test-' . $p)) ?>" class="btn">Test</button></div>
  </form>
  <?php endforeach; ?>
</div>
<form method="post" action="<?= e(url('settings/tracking')) ?>" class="card card-b mt-4 flex flex-wrap items-end gap-3">
  <?= csrf_field() ?>
  <div class="flex-1 min-w-60"><label class="label">Google Tag Manager (Container ID)</label><input name="gtm_container_id" class="input font-mono" value="<?= e($v['gtm_container_id']) ?>" placeholder="GTM-XXXXXXX"></div>
  <button class="btn btn-primary">Save</button>
  <p class="hint w-full">Added to your online store and landing pages. view_item, add_to_cart, begin_checkout and purchase events go to the dataLayer. If you entered a Pixel ID above, do not add the same pixel again in GTM or it will count twice.</p>
</form>
<p class="hint mt-2">Google Ads: link GA4 to Google Ads and import GA4's <code>purchase</code> conversion into Google Ads. No separate setup is needed.</p>
<div class="card mt-4"><div class="card-h"><h2>Recently sent events</h2><span class="text-xs text-slate-500">If one fails, it retries by itself after 1, 4, 9, 16 and 25 minutes</span></div>
  <div class="card-b"><?= $outboxTable(array_values(array_filter($outbox, fn($r) => $r['kind'] !== 'telegram')), 'tracking') ?></div></div>
<?php endif; ?>

<?php if ($tab === 'sms'): ?>
<form method="post" action="<?= e(url('settings/sms')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?>
  <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="sms_enabled" value="1" <?= $v['sms_enabled'] === '1' ? 'checked' : '' ?>> SMS on</label>
  <div><label class="label">Gateway URL template</label><input name="sms_url" class="input font-mono text-xs" value="<?= e($v['sms_url']) ?>" placeholder="https://api.sms.net.bd/sendsms?api_key={api_key}&msg={message}&to={to}">
    <p class="hint">See your SMS company's API documentation. {api_key}, {sender_id}, {to} (8801…) and {message} are filled in automatically.</p></div>
  <div class="grid sm:grid-cols-2 gap-3">
    <div><label class="label">API Key</label><?= $secretInput('sms_api_key', $v['sms_api_key']) ?></div>
    <div><label class="label">Sender ID (for masking)</label><input name="sms_sender_id" class="input" value="<?= e($v['sms_sender_id']) ?>"></div>
  </div>
  <div class="space-y-2">
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sms_on_confirmed" value="1" <?= $v['sms_on_confirmed'] === '1' ? 'checked' : '' ?>> SMS when an order is confirmed</label>
    <textarea name="sms_tpl_confirmed" rows="2" class="input"><?= e($v['sms_tpl_confirmed']) ?></textarea>
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sms_on_booked" value="1" <?= $v['sms_on_booked'] === '1' ? 'checked' : '' ?>> SMS when sent to courier</label>
    <textarea name="sms_tpl_booked" rows="2" class="input"><?= e($v['sms_tpl_booked']) ?></textarea>
    <p class="hint">Available: {name} {shop} {invoice} {amount} {tracking}. A Bangla SMS holds 70 characters per part, so keep it short to save cost.</p>
  </div>
  <button class="btn btn-primary">Save</button>
</form>
<?php endif; ?>

<?php if ($tab === 'messages'): ?>
<form method="post" action="<?= e(url('settings/messages')) ?>" class="card card-b space-y-4 max-w-3xl">
  <?= csrf_field() ?>
  <p class="text-sm text-slate-700">The <b>WhatsApp</b> and <b>Message</b> buttons next to an order fill in these texts. The right one is picked from the order status.</p>
  <p class="hint">Filled in for you: <?php foreach (['name' => 'Name', 'shop' => 'Shop', 'invoice' => 'order number', 'items' => 'product list', 'amount' => 'amount to pay', 'address' => 'Address', 'courier' => 'Courier', 'tracking' => 'tracking link'] as $k => $l): ?><code>{<?= $k ?>}</code> <?= te($l) ?> &nbsp; <?php endforeach; ?></p>
  <?php foreach (App\Services\OrderMessage::TEMPLATES as $k => [$l]): ?>
  <div><label class="label" for="mt-<?= $k ?>"><?= te($l) ?></label><textarea id="mt-<?= $k ?>" name="msg_tpl_<?= $k ?>" rows="<?= $k === 'blank' ? 2 : 6 ?>" maxlength="1000" class="input"><?= e($v['msg_tpl_' . $k]) ?></textarea></div>
  <?php endforeach; ?>
  <p class="hint">Clear a box and save to bring back the original text.</p>
  <button class="btn btn-primary">Save</button>
</form>
<?php endif; ?>

<?php if ($tab === 'fraud'): ?>
<form method="post" action="<?= e(url('settings/fraud')) ?>" class="card card-b space-y-4 max-w-xl">
  <?= csrf_field() ?>
  <p class="text-sm text-slate-600">Colours by the customer's successful delivery rate:</p>
  <div class="grid grid-cols-2 gap-3">
    <div><label class="label">Safe (this % or higher)</label><input name="fraud_safe_rate" type="number" min="1" max="100" class="input num" value="<?= e($v['fraud_safe_rate'] ?: 80) ?>"></div>
    <div><label class="label">Risky (below this %)</label><input name="fraud_risky_rate" type="number" min="1" max="100" class="input num" value="<?= e($v['fraud_risky_rate'] ?: 50) ?>"></div>
  </div>
  <p class="hint">Anything in between is "Caution". If two or more shops have blocked a number, it always shows as risky.</p>
  <button class="btn btn-primary">Save</button>
</form>
<?php endif; ?>

<?php if ($tab === 'integrations'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('integrations')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">Add a WooCommerce store</h2>
    <div><label class="label">Store name</label><input name="name" class="input" placeholder="e.g. DNJ Shop website" required></div>
    <div><label class="label">Website</label><input name="url" class="input" placeholder="https://dnj-shop.com"></div>
    <button class="btn btn-primary">Add</button>
    <div class="text-xs text-slate-600 space-y-1 pt-2 border-t border-slate-100">
      <p class="font-medium">What to do in WooCommerce:</p>
      <ol class="list-decimal pl-5 space-y-0.5"><li>WooCommerce → Settings → Advanced → Webhooks → Add webhook</li><li>Topic: <b>Order created</b>, Status: Active</li><li>Take the Delivery URL and Secret from the list below</li><li>You can add another webhook with "Order updated" (cancelled orders will be cancelled here too)</li></ol>
    </div>
  </form>
  <div class="card">
    <div class="card-h"><h2>Connected stores</h2></div>
    <?php if ($newSecret): ?><div class="mx-4 mt-3 rounded-lg bg-amber-50 border border-amber-200 p-3 text-sm">Secret for the new store (shown only once, copy it now):<div class="font-mono break-all bg-white border rounded px-2 py-1 mt-1 select-all"><?= te($newSecret) ?></div></div><?php endif; ?>
    <ul class="divide-y divide-slate-100">
      <?php $integrations = array_values(array_filter($integrations, fn($x) => $x['type'] === 'woocommerce')); ?>
      <?php foreach ($integrations as $i): ?>
        <li class="p-4 text-sm space-y-1">
          <div class="flex justify-between gap-2"><span class="font-medium"><?= te($i['name']) ?></span>
            <form method="post" action="<?= e(url('integrations/' . $i['id'] . '/delete')) ?>"><?= csrf_field() ?><button class="text-xs text-rose-600" data-confirm="Delete this connection? New website orders will stop coming in.">Delete</button></form></div>
          <div class="text-xs text-slate-500">Delivery URL:</div>
          <div class="font-mono text-xs break-all bg-slate-50 border rounded px-2 py-1 select-all"><?= te(url('webhook/woocommerce/' . $i['token'])) ?></div>
          <div class="text-xs text-slate-500">Last order received: <?= bn_date($i['last_received_at'], true) ?></div>
          <?php if (!empty($i['status_url'])): ?><div class="text-xs text-emerald-700">Order status and tracking code go back to: <?= te((string) parse_url((string) $i['status_url'], PHP_URL_HOST)) ?></div><?php endif; ?>
          <details class="pt-1" <?= App\Services\WooSync::hasKeys($i) ? 'open' : '' ?>><summary class="cursor-pointer text-xs text-emerald-700">Import existing products and orders in one click</summary>
            <div class="mt-2 space-y-3 rounded-lg border border-slate-200 p-3">
              <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-0.5">
                <li>WordPress → WooCommerce → Settings → Advanced → <b>REST API</b> → Add key</li>
                <li>Description: DNJ IT eCom, Permissions: <b>Read</b> → Generate API key</li>
                <li>Enter the Consumer key and Consumer secret below and save (we only read; nothing on your website is changed)</li>
              </ol>
              <form method="post" action="<?= e(url('integrations/' . $i['id'] . '/api-keys')) ?>" class="space-y-2">
                <?= csrf_field() ?>
                <input name="url" class="input" value="<?= e((string) $i['url']) ?>" placeholder="https://dnj-shop.com" required>
                <div class="grid sm:grid-cols-2 gap-2">
                  <input name="api_key" class="input font-mono !text-xs" autocomplete="off" placeholder="<?= $i['api_key'] ? 'ck_•••••• (saved)' : 'ck_…' ?>">
                  <input name="api_secret" class="input font-mono !text-xs" autocomplete="off" placeholder="<?= $i['api_secret'] ? 'cs_•••••• (saved)' : 'cs_…' ?>">
                </div>
                <button class="btn btn-sm">Save and test</button>
              </form>
              <?php if (App\Services\WooSync::hasKeys($i)): ?>
              <div class="border-t border-slate-100 pt-3 space-y-2" data-woo-import="<?= e(url('integrations/' . $i['id'] . '/import')) ?>">
                <div class="flex flex-wrap gap-2 items-center">
                  <button type="button" class="btn btn-sm btn-primary" data-woo-run="products">Import products</button>
                  <select class="input !w-auto !py-1 text-xs" data-woo-since>
                    <option value="30">Orders from the last 30 days</option><option value="90" selected>Orders from the last 90 days</option><option value="365">Orders from the last year</option><option value="0">All orders</option>
                  </select>
                  <button type="button" class="btn btn-sm btn-primary" data-woo-run="orders">Import orders</button>
                </div>
                <div class="text-xs text-slate-600" data-woo-status><?= $i['last_import_at'] ? 'Last import: ' . te(bn_date($i['last_import_at'], true)) : 'Import products first, then orders, so order items can be matched by SKU.' ?></div>
                <p class="hint">Running it again does not create duplicates. Importing old orders does not send any SMS, Telegram message, pixel event or sheet row. Completed → Delivered, Cancelled/Failed → Cancelled, Processing/Pending → New. Stock and cost price of existing products are not changed.</p>
              </div>
              <?php endif; ?>
            </div>
          </details>
          <?php if ($i['public_key']): ?>
          <details class="pt-1"><summary class="cursor-pointer text-xs text-emerald-700">Script to catch incomplete orders</summary>
            <p class="text-xs text-slate-600 mt-1">When someone enters a phone number at checkout and leaves without ordering, they appear in "Incomplete orders". Add it to your website's footer, for example with <b>Header Footer Code Manager</b> or <b>WPCode</b> , on the Checkout page only.</p>
            <div class="flex gap-2 mt-1 items-start"><textarea id="snip<?= (int) $i['id'] ?>" rows="3" readonly class="input font-mono !text-xs" onclick="this.select()"><?= e(App\Services\IncompleteService::snippet($i['public_key'])) ?></textarea>
              <button type="button" class="btn btn-sm" data-copy="#snip<?= (int) $i['id'] ?>">Copy</button></div>
          </details>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if (!$integrations): ?><li class="p-6 text-center text-sm text-slate-500">No stores connected</li><?php endif; ?>
    </ul>
  </div>
</div>
<?php endif; ?>

<?php if ($tab === 'gsheet'): ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/gsheet')) ?>" class="card card-b space-y-4">
    <?= csrf_field() ?>
    <h2 class="font-semibold">New orders to Google Sheets</h2>
    <p class="text-sm text-slate-600">Each new order becomes a new row in the sheet. When its status changes (confirmed, with courier, delivered…) the same row is updated. No Google login or password is needed here.</p>
    <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-1">
      <li>Open a new Google Sheet → <b>Extensions → Apps Script</b></li>
      <li>Delete what is there, paste the code from the right → Save</li>
      <li><b>Deploy → New deployment</b> → type <b>Web app</b> → Execute as: <b>Me</b>, Who has access: <b>Anyone</b> → Deploy (Google asks for permission the first time; choose Allow)</li>
      <li>Copy the <b>Web app URL</b> it shows (it ends with …/exec), paste it below and save, then click "Test"</li>
    </ol>
    <div><label class="label">Web app URL</label><?= $secretWithClear('gsheet_url', $v['gsheet_url'], 'https://script.google.com/macros/s/…/exec') ?></div>
    <label class="flex items-center gap-2"><input type="checkbox" name="gsheet_on" value="1" <?= $v['gsheet_on'] === '1' ? 'checked' : '' ?>> On (new orders and status changes go to the sheet)</label>
    <div class="flex flex-wrap gap-2">
      <button class="btn btn-primary">Save</button>
    </div>
  </form>
  <div class="card card-b space-y-3">
    <div class="flex items-center justify-between"><h2 class="font-semibold">Apps Script code</h2><button type="button" class="btn btn-sm" data-copy="#gsScript">Copy</button></div>
    <textarea id="gsScript" rows="14" readonly class="input font-mono !text-xs" onclick="this.select()"><?= e($gsheetScript) ?></textarea>
    <p class="hint">The code contains your shop's secret token. Nobody can write to the sheet without it. Don't share the code.</p>
  </div>
  <div class="card card-b space-y-3">
    <h2 class="font-semibold">Test and earlier orders</h2>
    <div class="flex flex-wrap gap-2">
      <form method="post" action="<?= e(url('settings/test-gsheet')) ?>"><?= csrf_field() ?><button class="btn">Test (send the latest order)</button></form>
      <button type="button" class="btn" data-gs-backfill="<?= e(url('gsheet/backfill')) ?>">Send all earlier orders to the sheet</button>
    </div>
    <div class="text-xs text-slate-600" data-gs-status></div>
  </div>
  <div class="card card-b">
    <h2 class="font-semibold mb-2">Last few sent</h2>
    <?= $outboxTable(array_values(array_filter($outbox, fn($r) => $r['kind'] === 'gsheet')), 'gsheet') ?>
  </div>
</div>
<?php endif; ?>

<?php if ($tab === 'messenger'): $hookUrl = url('webhook/messenger/' . $business['webhook_token']); ?>
<div class="grid lg:grid-cols-2 gap-4">
  <form method="post" action="<?= e(url('settings/messenger')) ?>" class="card card-b space-y-4">
    <?= csrf_field() ?>
    <h2 class="font-semibold">Facebook Page → draft orders</h2>
    <p class="text-sm text-slate-600">When a customer sends a mobile number and address to your Page on Messenger, a draft appears in "Messenger orders". You review and confirm it. No order or message is ever sent automatically.</p>
    <div><label class="label">Page ID</label><input name="messenger_page_id" class="input font-mono" value="<?= e($v['messenger_page_id']) ?>" placeholder="e.g. 102345678901234"><p class="hint">Leave blank to fill it in from the token</p></div>
    <div><label class="label">Page Access Token</label><?= $secretWithClear('messenger_page_token', $v['messenger_page_token'], 'EA…') ?></div>
    <div><label class="label">App Secret</label><?= $secretWithClear('messenger_app_secret', $v['messenger_app_secret'], '32 characters') ?><p class="hint">Used to verify that a message really came from Facebook</p></div>
    <label class="flex items-center gap-2"><input type="checkbox" name="messenger_on" value="1" <?= $v['messenger_on'] === '1' ? 'checked' : '' ?>> On</label>
    <div class="flex flex-wrap gap-2"><button class="btn btn-primary">Save</button></div>
  </form>
  <div class="card card-b space-y-3">
    <h2 class="font-semibold">What to enter in the Meta app</h2>
    <div><div class="label">Callback URL</div><div class="flex gap-2"><input id="msgrHook" readonly class="input font-mono !text-xs" value="<?= e($hookUrl) ?>"><button type="button" class="btn btn-sm" data-copy="#msgrHook">Copy</button></div></div>
    <div><div class="label">Verify token</div><div class="flex gap-2"><input id="msgrVerify" readonly class="input font-mono !text-xs" value="<?= e($messengerVerify) ?>"><button type="button" class="btn btn-sm" data-copy="#msgrVerify">Copy</button></div></div>
    <ol class="text-xs text-slate-600 list-decimal pl-5 space-y-1">
      <li>developers.facebook.com → My Apps → <b>Create App</b> (Business) → <b>Messenger</b> Add</li>
      <li>Messenger → Settings → <b>Webhooks</b>: enter the callback URL and verify token above → Verify and save; under Fields, tick <b>messages</b> and <b>message_echoes</b> </li>
      <li>On the same page, <b>Access Tokens</b> → connect the Page and <b>Generate token</b> → paste the token on the left</li>
      <li>App settings → Basic → <b>App Secret</b> (Show) → paste it on the left → Save → "Test connection" below</li>
    </ol>
    <form method="post" action="<?= e(url('settings/test-messenger')) ?>"><?= csrf_field() ?><button class="btn">Test connection and connect Page</button></form>
    <p class="hint">For your own Page (you are admin of both the app and the Page) it works in the app's "Development" mode. Other shops' Pages will need Meta's App Review later.</p>
  </div>
</div>
<?php endif; ?>
