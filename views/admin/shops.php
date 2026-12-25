<?php
$wa = fn(string $phone, string $text) => 'https://wa.me/88' . $phone . '?text=' . rawurlencode($text);
$badge = ['active' => ['চালু', 'bg-green-100 text-green-800'], 'rejected' => ['বাতিল', 'bg-slate-200 text-slate-700']];
?>
<div>
  <h1 class="text-xl font-semibold text-slate-900">দোকানের আবেদন</h1>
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
<div class="card overflow-x-auto">
  <div class="card-h"><h2>সব দোকান</h2></div>
  <table class="tbl">
    <thead><tr><th>দোকান</th><th>মালিক</th><th>মোবাইল</th><th class="text-right">অর্ডার</th><th>অবস্থা</th><th>খোলা হয়েছে</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($others as $s): [$bl, $bc] = $badge[$s['status']] ?? [$s['status'], 'bg-slate-100 text-slate-600']; ?>
      <tr>
        <td class="font-medium"><?= e($s['name']) ?></td>
        <td><?= e($s['owner']) ?></td>
        <td class="num"><?= e($s['phone']) ?></td>
        <td class="text-right num"><?= bn($s['orders']) ?></td>
        <td><span class="badge <?= $bc ?>"><?= e($bl) ?></span></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['created_at']) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php if ($s['status'] === 'rejected'): ?><form method="post" action="<?= e(url('admin/shops/' . $s['id'] . '/approve')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">অনুমোদন দিন</button></form>
          <?php elseif ($s['phone'] && (string) $s['phone'] !== (string) auth()['phone']): ?><a class="text-xs" href="<?= e($wa((string) $s['phone'], 'আসসালামু আলাইকুম, DNJ IT eCom-এ আপনার দোকান চালু হয়েছে। লগইন করুন: ' . url('login'))) ?>" target="_blank" rel="noopener">WhatsApp-এ জানান</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
