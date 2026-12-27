<?php
use App\Services\AutoCall;

$shop = (string) business()['name'];
$voiceLabel = [
    'question' => ['কল ধরলে প্রথমে', 'এটা লাগবেই'], 'yes' => ['১ চাপলে', 'না দিলেও চলে'],
    'no' => ['২ চাপলে', 'না দিলেও চলে'], 'invalid' => ['অন্য বোতাম চাপলে', 'না দিলেও চলে'],
];
$vStatus = [];
foreach ($acc['voices'] ?? [] as $vo) {
    $vStatus[$vo['name']] = $vo['status'];
}
$stBadge = ['approved' => ['অনুমোদিত', 'bg-green-100 text-green-800'], 'pending' => ['অনুমোদনের অপেক্ষায়', 'bg-amber-100 text-amber-800'], 'rejected' => ['বাতিল হয়েছে', 'bg-rose-100 text-rose-800']];
$live = $on && $ready;
$switch = fn(string $name, bool $checked): string => '<input type="checkbox" name="' . e($name) . '" value="1" class="peer sr-only" ' . ($checked ? 'checked' : '') . '><span aria-hidden="true" class="relative shrink-0 w-10 h-6 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-700 peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-emerald-600 after:content-[\'\'] after:absolute after:top-1 after:left-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4"></span>';
?>
<div class="flex flex-wrap items-center gap-3">
  <h1 class="text-xl font-semibold text-slate-900">অটো কল</h1>
  <span class="badge <?= $live ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $live ? 'চালু' : 'বন্ধ' ?></span>
  <p class="text-sm text-slate-600 w-full">নতুন অর্ডার এলে গ্রাহকের কাছে নিজে থেকে কল যায়। গ্রাহক ১ চাপলে অর্ডার কনফার্ম, ২ চাপলে বাতিল।</p>
</div>

<?php if ((int) $sum['n'] > 0): ?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([['গত ৩০ দিনে কল', $sum['n']], ['ধরেছেন', $sum['answered']], ['কনফার্ম', $sum['yes']], ['বাতিল', $sum['no']]] as [$l, $n]): ?>
  <div class="card card-b"><div class="text-xs text-slate-500"><?= e($l) ?></div><div class="text-xl font-semibold num"><?= bn((int) $n) ?></div></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<section class="card card-b space-y-4">
  <div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold">১. কলের অ্যাকাউন্ট</h2>
    <span class="badge <?= $acc ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $acc ? 'যুক্ত' : 'যুক্ত হয়নি' ?></span>
    <?php if ($acc): ?><span class="text-sm text-slate-600 ml-auto">ব্যালেন্স <b class="num"><?= money($acc['balance']) ?></b></span><?php endif; ?></div>
  <?php if (!$acc): ?>
  <p class="text-sm text-slate-700">কলগুলো যায় বাংলাদেশি কোম্পানি AwajDigital-এর মাধ্যমে। অ্যাকাউন্ট আপনার নিজের, টাকাও সরাসরি তাদের দেবেন।</p>
  <ol class="text-sm text-slate-700 list-decimal pl-5 space-y-1">
    <li><a class="text-emerald-700 underline" href="https://awajdigital.com/" target="_blank" rel="noopener">awajdigital.com</a>-এ অ্যাকাউন্ট খুলুন।</li>
    <li>যে প্ল্যানে Voice Survey আছে (Growth) সেটা নিন আর কিছু টাকা রিচার্জ করুন।</li>
    <li>অ্যাকাউন্ট সেটিংস থেকে API টোকেন কপি করে নিচে বসান।</li>
  </ol>
  <?php endif; ?>
  <form method="post" action="<?= e(url('auto-call/connect')) ?>" class="flex flex-wrap items-end gap-3">
    <?= csrf_field() ?>
    <div class="flex-1 min-w-60"><label class="label" for="ac-token">API টোকেন</label><input id="ac-token" name="awaj_api_token" class="input font-mono" value="<?= e($token) ?>" autocomplete="off" spellcheck="false"></div>
    <button class="btn <?= $acc ? '' : 'btn-primary' ?>"><?= $acc ? 'আবার যাচাই করুন' : 'যুক্ত করুন' ?></button>
    <?php if ($acc): ?><button name="forget" value="1" class="btn btn-danger" data-confirm="AwajDigital সংযোগ মুছবেন? অটো কল বন্ধ হয়ে যাবে।">মুছুন</button><?php endif; ?>
  </form>
</section>

<section class="card card-b space-y-4">
  <div><h2 class="font-semibold">২. গ্রাহক কী শুনবেন</h2>
    <p class="text-sm text-slate-600">লেখাটা পড়ে ফোন থেকেই রেকর্ড করুন, বা অডিও ফাইল দিন। AwajDigital অনুমোদন করলে তারপর কলে বাজবে।</p></div>
  <?php if (!$acc): ?><p class="text-sm text-slate-500">আগে ১ নম্বর ধাপ শেষ করুন।</p><?php endif; ?>
  <div class="grid lg:grid-cols-2 gap-4">
  <?php foreach ($voiceLabel as $slot => [$lbl, $need]): $cur = $voices[$slot]; $st = $stBadge[$vStatus[$cur] ?? ''] ?? null; ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('auto-call/voice/' . $slot)) ?>" class="rounded-lg border border-slate-200 p-4 space-y-3" data-voice>
      <?= csrf_field() ?>
      <div class="flex items-start justify-between gap-2"><div><h3 class="font-medium"><?= e($lbl) ?></h3><p class="text-xs text-slate-500"><?= e($need) ?></p></div>
        <?php if ($cur !== ''): ?><span class="badge <?= $st[1] ?? 'bg-slate-100 text-slate-600' ?>"><?= e($st[0] ?? 'তালিকায় নেই') ?></span><?php endif; ?></div>
      <p class="text-sm bg-slate-50 rounded-lg px-3 py-2 text-slate-800"><?= e(AutoCall::script($slot, $shop)) ?></p>
      <fieldset class="space-y-3" <?= $acc ? '' : 'disabled' ?>>
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="btn btn-sm" data-rec data-rec-stop="থামান">রেকর্ড করুন</button>
          <label class="btn btn-sm cursor-pointer">ফাইল দিন<input type="file" name="audio" class="sr-only" accept=".mp3,.wav,.ogg,.m4a,.aac,.webm,.flac"></label>
          <span class="text-xs text-slate-500" data-rec-note role="status"></span>
        </div>
        <audio controls class="w-full hidden" data-rec-play></audio>
        <?php if (!empty($acc['voices'])): ?>
        <div><label class="label" for="ac-v-<?= $slot ?>">বা আগের কণ্ঠ বাছাই করুন</label><select id="ac-v-<?= $slot ?>" name="name" class="input"><option value="">কিছু না</option>
          <?php foreach ($acc['voices'] as $vo): ?><option value="<?= e($vo['name']) ?>" <?= $vo['name'] === $cur ? 'selected' : '' ?>><?= e($vo['name'] . (isset($stBadge[$vo['status']]) && $vo['status'] !== 'approved' ? ' (' . $stBadge[$vo['status']][0] . ')' : '')) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <button class="btn btn-primary btn-sm">সেভ</button>
      </fieldset>
    </form>
  <?php endforeach; ?>
  </div>
</section>

<form method="post" action="<?= e(url('auto-call')) ?>" class="card card-b space-y-5">
  <?= csrf_field() ?>
  <h2 class="font-semibold">৩. কখন কল যাবে</h2>
  <div class="grid sm:grid-cols-2 gap-4">
    <div><label class="label" for="ac-scope">কোন অর্ডারে</label><select id="ac-scope" name="autocall_scope" class="input"><?php foreach (AutoCall::SCOPES as $k => $l): ?><option value="<?= $k ?>" <?= $opt['autocall_scope'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div><label class="label" for="ac-delay">অর্ডারের কত মিনিট পরে</label><input id="ac-delay" type="number" min="0" max="1440" name="autocall_delay" class="input" value="<?= e($opt['autocall_delay']) ?>"></div>
    <div><label class="label" for="ac-from">দিনের কখন থেকে</label><input id="ac-from" type="time" name="autocall_from" class="input" value="<?= e($opt['autocall_from']) ?>" required></div>
    <div><label class="label" for="ac-to">কখন পর্যন্ত</label><input id="ac-to" type="time" name="autocall_to" class="input" value="<?= e($opt['autocall_to']) ?>" required></div>
    <div><label class="label" for="ac-retry">না ধরলে আবার কতবার</label><input id="ac-retry" type="number" min="0" max="3" name="autocall_retry" class="input" value="<?= e($opt['autocall_retry']) ?>"></div>
    <div><label class="label" for="ac-gap">আবার কলের আগে কত মিনিট</label><input id="ac-gap" type="number" min="5" max="1440" name="autocall_gap" class="input" value="<?= e($opt['autocall_gap']) ?>"></div>
    <?php if (!empty($acc['senders'])): ?><div><label class="label" for="ac-sender">কোন নম্বর থেকে কল যাবে</label><select id="ac-sender" name="autocall_sender" class="input"><?php foreach ($acc['senders'] as $s): ?><option <?= $s === $sender ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  </div>
  <p class="hint">রাতে আসা অর্ডারে পরদিন সকালে কল যাবে। দেরিতে যাওয়া আর আবার-কলের সময় সর্বোচ্চ ৩০ মিনিট এদিক-ওদিক হতে পারে।</p>
  <label class="flex items-start gap-3 cursor-pointer"><?= $switch('autocall_apply', $opt['autocall_apply'] === '1') ?><span><b class="font-medium">ফল অনুযায়ী অর্ডার নিজে বদলাবে</b><span class="block text-sm text-slate-600">বন্ধ রাখলে শুধু ফল লেখা থাকবে, সিদ্ধান্ত আপনার টিম নেবে। অগ্রিম যাচাই বাকি থাকলে সবসময় হাতে কনফার্ম করতে হবে।</span></span></label>
  <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
    <label class="flex items-center gap-3 cursor-pointer"><?= $switch('autocall_on', $on) ?><b class="font-medium">অটো কল চালু রাখুন</b></label>
    <button class="btn btn-primary">সেভ</button>
  </div>
</form>

<form method="post" action="<?= e(url('auto-call/test')) ?>" class="card card-b space-y-3">
  <?= csrf_field() ?>
  <div><h2 class="font-semibold">৪. টেস্ট কল</h2><p class="text-sm text-slate-600">চালু করার আগে নিজের নম্বরে একটা কল দিয়ে শুনে নিন। কল ধরলে এক মিনিটের খরচ কাটবে।</p></div>
  <div class="flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-48"><label class="label" for="ac-phone">মোবাইল নম্বর</label><input id="ac-phone" name="phone" class="input" inputmode="tel" value="<?= e($myPhone) ?>" required></div>
    <button class="btn" <?= $ready ? '' : 'disabled' ?>>কল দিন</button>
  </div>
</form>

<div class="card"><div class="card-h"><h2>সাম্প্রতিক কল</h2></div>
  <?php if (!$calls): ?><p class="card-b text-sm text-slate-500">এখনো কোনো কল যায়নি।</p><?php else: ?>
  <div class="overflow-x-auto"><table class="tbl"><thead><tr><th>নম্বর</th><th>অর্ডার</th><th>ফল</th><th>সময়</th></tr></thead><tbody>
    <?php foreach ($calls as $c): [$dl, $dc] = AutoCall::describe($c); ?>
    <tr><td class="num whitespace-nowrap"><?= e($c['phone']) ?></td>
      <td class="whitespace-nowrap"><?= $c['order_id'] ? '<a href="' . e(url('orders/' . $c['order_id'])) . '">' . e((string) $c['invoice']) . '</a>' : e('টেস্ট কল') ?><?php if ((int) $c['attempt'] > 1): ?> <span class="text-xs text-slate-500">(<?= bn($c['attempt']) ?> নম্বর বার)</span><?php endif; ?></td>
      <td><span class="badge <?= $dc ?>"><?= e($dl) ?></span><?php if ($c['error']): ?><div class="text-xs text-slate-600 mt-1 max-w-80"><?= e($c['error']) ?></div><?php endif; ?></td>
      <td class="text-xs text-slate-500 whitespace-nowrap"><?= bn_date((string) ($c['called_at'] ?? $c['due_at']), true) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<p class="hint">খরচ (AwajDigital-এর পেজ অনুযায়ী): Growth প্ল্যান মাসে ৳৫০০, আর ধরা কলে প্রতি মিনিট ৳০.৫৫। না ধরলে টাকা কাটে না। দাম বদলাতে পারে, নেওয়ার আগে তাদের সাইটে দেখে নিন।</p>
