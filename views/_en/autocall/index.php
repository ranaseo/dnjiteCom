<?php
use App\Services\AutoCall;

$shop = (string) business()['name'];
$voiceLabel = [
    'question' => ['First, when they pick up', 'Required'], 'yes' => ['After pressing 1', 'Optional'],
    'no' => ['After pressing 2', 'Optional'], 'invalid' => ['After any other key', 'Optional'],
];
$vStatus = [];
foreach ($acc['voices'] ?? [] as $vo) {
    $vStatus[$vo['name']] = $vo['status'];
}
$stBadge = ['approved' => ['Approved', 'bg-green-100 text-green-800'], 'pending' => ['Waiting for approval', 'bg-amber-100 text-amber-800'], 'rejected' => ['Rejected', 'bg-rose-100 text-rose-800']];
$live = $on && $ready;
$switch = fn(string $name, bool $checked): string => '<input type="checkbox" name="' . te($name) . '" value="1" class="peer sr-only" ' . ($checked ? 'checked' : '') . '><span aria-hidden="true" class="relative shrink-0 w-10 h-6 rounded-full bg-slate-300 transition-colors peer-checked:bg-emerald-700 peer-focus-visible:ring-2 peer-focus-visible:ring-offset-2 peer-focus-visible:ring-emerald-600 after:content-[\'\'] after:absolute after:top-1 after:left-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4"></span>';
?>
<div class="flex flex-wrap items-center gap-3">
  <h1 class="text-xl font-semibold text-slate-900">Auto call</h1>
  <span class="badge <?= $live ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $live ? 'On' : 'Off' ?></span>
  <p class="text-sm text-slate-600 w-full">New orders trigger a call to the customer. Pressing 1 confirms the order, pressing 2 cancels it.</p>
</div>

<?php if ((int) $sum['n'] > 0): ?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php foreach ([['Calls in the last 30 days', $sum['n']], ['Answered', $sum['answered']], ['Confirmed', $sum['yes']], ['Cancelled', $sum['no']]] as [$l, $n]): ?>
  <div class="card card-b"><div class="text-xs text-slate-500"><?= te($l) ?></div><div class="text-xl font-semibold num"><?= bn((int) $n) ?></div></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<section class="card card-b space-y-4">
  <div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold">1. Calling account</h2>
    <span class="badge <?= $acc ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $acc ? 'Connected' : 'Not connected' ?></span>
    <?php if ($acc): ?><span class="text-sm text-slate-600 ml-auto">Balance <b class="num"><?= money($acc['balance']) ?></b></span><?php endif; ?></div>
  <?php if (!$acc): ?>
  <p class="text-sm text-slate-700">Calls go through AwajDigital, a Bangladeshi company. The account is yours and you pay them directly.</p>
  <ol class="text-sm text-slate-700 list-decimal pl-5 space-y-1">
    <li><a class="text-emerald-700 underline" href="https://awajdigital.com/" target="_blank" rel="noopener">awajdigital.com</a>: open an account there.</li>
    <li>Choose the plan that includes Voice Survey (Growth) and add some balance.</li>
    <li>Copy the API token from the account settings and paste it below.</li>
  </ol>
  <?php endif; ?>
  <form method="post" action="<?= e(url('auto-call/connect')) ?>" class="flex flex-wrap items-end gap-3">
    <?= csrf_field() ?>
    <div class="flex-1 min-w-60"><label class="label" for="ac-token">API token</label><input id="ac-token" name="awaj_api_token" class="input font-mono" value="<?= e($token) ?>" autocomplete="off" spellcheck="false"></div>
    <button class="btn <?= $acc ? '' : 'btn-primary' ?>"><?= $acc ? 'Check again' : 'Connect' ?></button>
    <?php if ($acc): ?><button name="forget" value="1" class="btn btn-danger" data-confirm="Remove the AwajDigital connection? Auto call will switch off.">Delete</button><?php endif; ?>
  </form>
</section>

<section class="card card-b space-y-4">
  <div><h2 class="font-semibold">2. What the customer hears</h2>
    <p class="text-sm text-slate-600">Read the text aloud and record it right here, or upload an audio file. It plays in calls once AwajDigital approves it.</p></div>
  <?php if (!$acc): ?><p class="text-sm text-slate-500">Finish step 1 first.</p><?php endif; ?>
  <div class="grid lg:grid-cols-2 gap-4">
  <?php foreach ($voiceLabel as $slot => [$lbl, $need]): $cur = $voices[$slot]; $st = $stBadge[$vStatus[$cur] ?? ''] ?? null; ?>
    <form method="post" enctype="multipart/form-data" action="<?= e(url('auto-call/voice/' . $slot)) ?>" class="rounded-lg border border-slate-200 p-4 space-y-3" data-voice>
      <?= csrf_field() ?>
      <div class="flex items-start justify-between gap-2"><div><h3 class="font-medium"><?= te($lbl) ?></h3><p class="text-xs text-slate-500"><?= te($need) ?></p></div>
        <?php if ($cur !== ''): ?><span class="badge <?= $st[1] ?? 'bg-slate-100 text-slate-600' ?>"><?= te($st[0] ?? 'Not in the list') ?></span><?php endif; ?></div>
      <p class="text-sm bg-slate-50 rounded-lg px-3 py-2 text-slate-800"><?= te(AutoCall::script($slot, $shop)) ?></p>
      <fieldset class="space-y-3" <?= $acc ? '' : 'disabled' ?>>
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="btn btn-sm" data-rec data-rec-stop="থামান">Record</button>
          <label class="btn btn-sm cursor-pointer">Upload a file<input type="file" name="audio" class="sr-only" accept=".mp3,.wav,.ogg,.m4a,.aac,.webm,.flac"></label>
          <span class="text-xs text-slate-500" data-rec-note role="status"></span>
        </div>
        <audio controls class="w-full hidden" data-rec-play></audio>
        <?php if (!empty($acc['voices'])): ?>
        <div><label class="label" for="ac-v-<?= $slot ?>">Or pick an existing voice</label><select id="ac-v-<?= $slot ?>" name="name" class="input"><option value="">None</option>
          <?php foreach ($acc['voices'] as $vo): ?><option value="<?= e($vo['name']) ?>" <?= $vo['name'] === $cur ? 'selected' : '' ?>><?= te($vo['name'] . (isset($stBadge[$vo['status']]) && $vo['status'] !== 'approved' ? ' (' . $stBadge[$vo['status']][0] . ')' : '')) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <button class="btn btn-primary btn-sm">Save</button>
      </fieldset>
    </form>
  <?php endforeach; ?>
  </div>
</section>

<form method="post" action="<?= e(url('auto-call')) ?>" class="card card-b space-y-5">
  <?= csrf_field() ?>
  <h2 class="font-semibold">3. When to call</h2>
  <div class="grid sm:grid-cols-2 gap-4">
    <div><label class="label" for="ac-scope">Which orders</label><select id="ac-scope" name="autocall_scope" class="input"><?php foreach (AutoCall::SCOPES as $k => $l): ?><option value="<?= $k ?>" <?= $opt['autocall_scope'] === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select></div>
    <div><label class="label" for="ac-delay">Minutes after the order</label><input id="ac-delay" type="number" min="0" max="1440" name="autocall_delay" class="input" value="<?= e($opt['autocall_delay']) ?>"></div>
    <div><label class="label" for="ac-from">Call from</label><input id="ac-from" type="time" name="autocall_from" class="input" value="<?= e($opt['autocall_from']) ?>" required></div>
    <div><label class="label" for="ac-to">Call until</label><input id="ac-to" type="time" name="autocall_to" class="input" value="<?= e($opt['autocall_to']) ?>" required></div>
    <div><label class="label" for="ac-retry">Retries if not answered</label><input id="ac-retry" type="number" min="0" max="3" name="autocall_retry" class="input" value="<?= e($opt['autocall_retry']) ?>"></div>
    <div><label class="label" for="ac-gap">Minutes before a retry</label><input id="ac-gap" type="number" min="5" max="1440" name="autocall_gap" class="input" value="<?= e($opt['autocall_gap']) ?>"></div>
    <?php if (!empty($acc['senders'])): ?><div><label class="label" for="ac-sender">Number to call from</label><select id="ac-sender" name="autocall_sender" class="input"><?php foreach ($acc['senders'] as $s): ?><option <?= $s === $sender ? 'selected' : '' ?>><?= te($s) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  </div>
  <p class="hint">Orders placed at night are called the next morning. Delayed calls and retries can be up to 30 minutes off.</p>
  <label class="flex items-start gap-3 cursor-pointer"><?= $switch('autocall_apply', $opt['autocall_apply'] === '1') ?><span><b class="font-medium">Update the order from the result</b><span class="block text-sm text-slate-600">When off, only the result is recorded and your team decides. Orders with an unchecked advance payment always need a person to confirm.</span></span></label>
  <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
    <label class="flex items-center gap-3 cursor-pointer"><?= $switch('autocall_on', $on) ?><b class="font-medium">Switch on auto call</b></label>
    <button class="btn btn-primary">Save</button>
  </div>
</form>

<form method="post" action="<?= e(url('auto-call/test')) ?>" class="card card-b space-y-3">
  <?= csrf_field() ?>
  <div><h2 class="font-semibold">4. Test call</h2><p class="text-sm text-slate-600">Call your own number before switching on. An answered call costs one minute.</p></div>
  <div class="flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-48"><label class="label" for="ac-phone">Mobile number</label><input id="ac-phone" name="phone" class="input" inputmode="tel" value="<?= e($myPhone) ?>" required></div>
    <button class="btn" <?= $ready ? '' : 'disabled' ?>>Call</button>
  </div>
</form>

<div class="card"><div class="card-h"><h2>Recent calls</h2></div>
  <?php if (!$calls): ?><p class="card-b text-sm text-slate-500">No calls yet.</p><?php else: ?>
  <div class="overflow-x-auto"><table class="tbl"><thead><tr><th>Number</th><th>Orders</th><th>Result</th><th>Time</th></tr></thead><tbody>
    <?php foreach ($calls as $c): [$dl, $dc] = AutoCall::describe($c); ?>
    <tr><td class="num whitespace-nowrap"><?= te($c['phone']) ?></td>
      <td class="whitespace-nowrap"><?= $c['order_id'] ? '<a href="' . te(url('orders/' . $c['order_id'])) . '">' . te((string) $c['invoice']) . '</a>' : te('Test call') ?><?php if ((int) $c['attempt'] > 1): ?> <span class="text-xs text-slate-500">(<?= bn($c['attempt']) ?> )</span><?php endif; ?></td>
      <td><span class="badge <?= $dc ?>"><?= te($dl) ?></span><?php if ($c['error']): ?><div class="text-xs text-slate-600 mt-1 max-w-80"><?= te($c['error']) ?></div><?php endif; ?></td>
      <td class="text-xs text-slate-500 whitespace-nowrap"><?= bn_date((string) ($c['called_at'] ?? $c['due_at']), true) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<p class="hint">Cost (from AwajDigital's page): the Growth plan is ৳500 a month, plus ৳0.55 per minute for answered calls. Unanswered calls are free. Prices can change, so check their site first.</p>
