<?php
use App\Services\Couriers\Couriers;

$tabs = ['general' => 'সাধারণ', 'couriers' => 'কুরিয়ার', 'sms' => 'SMS', 'fraud' => 'ফ্রড চেক', 'integrations' => 'ওয়েবসাইট সংযোগ'];
if (!isset($tabs[$tab])) {
    $tab = $tab === 'webhooks' ? 'couriers' : 'general';
}
$newSecret = $_SESSION['_new_secret'] ?? null;
unset($_SESSION['_new_secret']);
$secretInput = fn(string $name, string $value, string $ph = '') => '<input name="' . e($name) . '" class="input font-mono" value="' . e($value) . '" placeholder="' . e($ph) . '" autocomplete="off">';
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
      <?php foreach ($integrations as $i): ?>
        <li class="p-4 text-sm space-y-1">
          <div class="flex justify-between gap-2"><span class="font-medium"><?= e($i['name']) ?></span>
            <form method="post" action="<?= e(url('integrations/' . $i['id'] . '/delete')) ?>"><?= csrf_field() ?><button class="text-xs text-rose-600" data-confirm="এই সংযোগ মুছবেন? ওয়েবসাইটের নতুন অর্ডার আর আসবে না।">মুছুন</button></form></div>
          <div class="text-xs text-slate-500">Delivery URL:</div>
          <div class="font-mono text-xs break-all bg-slate-50 border rounded px-2 py-1 select-all"><?= e(url('webhook/woocommerce/' . $i['token'])) ?></div>
          <div class="text-xs text-slate-500">শেষ অর্ডার এসেছে: <?= bn_date($i['last_received_at'], true) ?></div>
        </li>
      <?php endforeach; ?>
      <?php if (!$integrations): ?><li class="p-6 text-center text-sm text-slate-500">কোনো স্টোর যুক্ত নেই</li><?php endif; ?>
    </ul>
  </div>
</div>
<?php endif; ?>
