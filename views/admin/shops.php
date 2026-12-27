<?php
$wa = fn(string $phone, string $text) => 'https://wa.me/88' . $phone . '?text=' . rawurlencode($text);
$badge = ['active' => ['চালু', 'bg-green-100 text-green-800'], 'rejected' => ['বাতিল', 'bg-slate-200 text-slate-700'], 'suspended' => ['বন্ধ করা', 'bg-rose-100 text-rose-800']];
$pstat = ['approved' => ['অনুমোদিত', 'bg-green-100 text-green-800'], 'rejected' => ['বাতিল', 'bg-slate-200 text-slate-700']];
$planName = fn(string $k) => $k === 'free' ? 'ফ্রি (নিজের)' : ($k === 'trial' ? 'ফ্রি ট্রায়াল' : ($plans[$k]['name'] ?? $k));
?>
<?php include __DIR__ . '/_nav.php'; ?>
<div>
  <p class="text-sm text-slate-500 mt-1">হোমপেজ বা লগইন পাতা থেকে যারা নতুন অ্যাকাউন্ট খুলেছে। অনুমোদন না দেওয়া পর্যন্ত তারা প্যানেলে ঢুকতে পারে না।</p>
</div>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>অপেক্ষায় <span class="badge bg-amber-100 text-amber-800"><?= bn(count($waiting)) ?></span></h2></div>
  <table class="tbl">
    <thead><tr><th>দোকান</th><th>মালিক</th><th>মোবাইল</th><th>আবেদনের সময়</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($waiting as $s): ?>
      <tr>
        <td class="font-medium"><?= e($s['name']) ?></td>
        <td><?= e($s['owner']) ?><?php if ($s['email']): ?><div class="text-xs text-slate-500"><?= e($s['email']) ?></div><?php endif; ?></td>
        <td class="num"><?= e($s['phone']) ?> <a class="text-xs" href="<?= e($wa((string) $s['phone'], '')) ?>" target="_blank" rel="noopener">WhatsApp</a></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['created_at'], true) ?></td>
        <td class="text-right whitespace-nowrap">
          <form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/approve')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-primary">অনুমোদন দিন</button></form>
          <form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/reject')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-danger" data-confirm="এই আবেদন বাতিল করবেন?">বাতিল করুন</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$waiting): ?><tr><td colspan="5" class="text-center text-slate-500 py-10">এখন কোনো আবেদন নেই</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?php if ($payments): ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>প্ল্যানের পেমেন্ট</h2><span class="text-xs text-slate-500">আগে bKash/Nagad অ্যাপে TrxID আর টাকা মিলিয়ে নিন</span></div>
  <table class="tbl">
    <thead><tr><th>দোকান</th><th>প্ল্যান</th><th class="text-right">টাকা</th><th>TrxID</th><th>যে নম্বর থেকে</th><th>সময়</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
      <tr>
        <td class="font-medium"><?= e($p['shop']) ?></td>
        <td><?= e($planName((string) $p['plan'])) ?>, <?= bn($p['months']) ?> মাস</td>
        <td class="text-right num font-medium"><?= money($p['amount']) ?></td>
        <td><span class="font-mono select-all"><?= e($p['trx']) ?></span><div class="text-xs text-slate-500"><?= $p['method'] === 'bkash' ? 'bKash' : 'Nagad' ?></div></td>
        <td class="num"><?= e($p['sender'] ?: '—') ?></td>
        <td class="text-xs text-slate-500"><?= bn_date($p['created_at'], true) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php if ($p['status'] === 'pending'): ?>
          <form method="post" action="<?= e(url('admin/payments/' . $p['id'])) ?>" class="inline"><?= csrf_field() ?><button name="decision" value="approve" class="btn btn-sm btn-primary">টাকা পেয়েছি</button></form>
          <form method="post" action="<?= e(url('admin/payments/' . $p['id'])) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="note" value="TrxID বা টাকার পরিমাণ মেলেনি"><button name="decision" value="reject" class="btn btn-sm btn-danger" data-confirm="এই পেমেন্ট মেলেনি বলে বাতিল করবেন?">মেলেনি</button></form>
          <?php else: [$pl, $pc] = $pstat[$p['status']]; ?><span class="badge <?= $pc ?>"><?= e($pl) ?></span><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php if ($domains): ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>হাতে চালু করতে হবে এমন ডোমেইন</h2><span class="text-xs text-slate-500">Vercel → dnjitecom → Domains-এ যোগ করে তারপর চাপুন</span></div>
  <table class="tbl"><tbody>
  <?php foreach ($domains as $d): ?><tr><td class="font-mono select-all"><?= e($d['host']) ?></td><td><?= e($d['shop']) ?></td><td class="text-right"><form method="post" action="<?= e(url('admin/domains/' . $d['id'] . '/active')) ?>"><?= csrf_field() ?><button class="btn btn-sm" data-confirm="Vercel-এ যোগ করা হয়েছে আর ডোমেইনটা খুলছে?">চালু হয়েছে</button></form></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>সব দোকান</h2></div>
  <table class="tbl">
    <thead><tr><th>দোকান</th><th>মালিক</th><th>মোবাইল</th><th class="text-right">অর্ডার</th><th>প্ল্যান</th><th>অবস্থা</th><th>খোলা হয়েছে</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($others as $s): [$bl, $bc] = $badge[$s['status']] ?? [$s['status'], 'bg-slate-100 text-slate-600']; ?>
      <tr>
        <td class="font-medium"><?= e($s['name']) ?></td>
        <td><?= e($s['owner']) ?></td>
        <td class="num"><?= e($s['phone']) ?></td>
        <td class="text-right num"><?= bn($s['orders']) ?></td>
        <td>
          <details><summary class="cursor-pointer"><?= e($planName((string) $s['plan'])) ?><?php if ($s['plan'] !== 'free' && $s['plan_expires_at']): ?> <span class="text-xs <?= strtotime((string) $s['plan_expires_at']) < time() ? 'text-rose-700' : 'text-slate-500' ?>"><?= bn_date($s['plan_expires_at']) ?></span><?php endif; ?></summary>
            <form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/plan')) ?>" class="flex gap-1.5 mt-2"><?= csrf_field() ?>
              <select name="plan" class="input !w-auto !py-1 text-xs"><?php foreach (['free', 'trial', 'p1', 'p2', 'p3'] as $k): ?><option value="<?= $k ?>" <?= $s['plan'] === $k ? 'selected' : '' ?>><?= e($planName($k)) ?></option><?php endforeach; ?></select>
              <input type="date" name="until" class="input !w-auto !py-1 text-xs" value="<?= $s['plan_expires_at'] ? e(substr((string) $s['plan_expires_at'], 0, 10)) : '' ?>" aria-label="মেয়াদ শেষের তারিখ"><button class="btn btn-sm">সেভ</button></form>
          </details>
        </td>
        <td><span class="badge <?= $bc ?>"><?= e($bl) ?></span></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['created_at']) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php $mine = (string) $s['phone'] === (string) auth()['phone']; ?>
          <?php if ($s['status'] === 'active' && !$mine): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/suspend')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm btn-danger" data-confirm="এই দোকান বন্ধ করবেন? মালিক আর ঢুকতে পারবে না, ডেটা থাকবে।">বন্ধ করুন</button></form>
          <?php elseif ($s['status'] === 'suspended'): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/resume')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">আবার চালু করুন</button></form><?php endif; ?>
          <?php if ($s['status'] === 'rejected'): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/approve')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">অনুমোদন দিন</button></form>
          <?php elseif ($s['status'] === 'active' && $s['phone'] && !$mine): ?><a class="text-xs" href="<?= e($wa((string) $s['phone'], 'আসসালামু আলাইকুম, DNJ IT eCom-এ আপনার দোকান চালু হয়েছে। লগইন করুন: ' . url('login'))) ?>" target="_blank" rel="noopener">WhatsApp-এ জানান</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
