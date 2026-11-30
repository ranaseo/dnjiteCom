<?php
use App\Services\Couriers\Couriers;
use App\Services\Couriers\StatusMap;

$statusLabels = ['pending' => 'পিকআপের অপেক্ষায়', 'hold' => 'হোল্ড', 'in_transit' => 'পথে', 'delivered' => 'ডেলিভারড', 'partial' => 'আংশিক', 'returned' => 'রিটার্ন', 'cancelled' => 'বাতিল'];
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900">পার্সেল ট্র্যাকিং</h1>
  <form method="post" action="<?= e(url('courier/sync')) ?>"><?= csrf_field() ?><button class="btn">↻ কুরিয়ার থেকে স্ট্যাটাস আনুন</button></form>
</div>

<?php if ($perf): ?>
<div class="card">
  <div class="card-h"><h2>কুরিয়ারের পারফরম্যান্স (৬০ দিন)</h2></div>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr><th>কুরিয়ার</th><th class="text-right">মোট</th><th class="text-right">ডেলিভারড</th><th class="text-right">রিটার্ন</th><th class="text-right">চলমান</th><th class="text-right">সফলতা</th></tr></thead>
      <tbody>
      <?php foreach ($perf as $courier => $st):
        $ok = ($st['delivered'] ?? 0) + ($st['partial'] ?? 0); $ret = $st['returned'] ?? 0; $tot = array_sum($st); $live = $tot - $ok - $ret - ($st['cancelled'] ?? 0); ?>
        <tr><td class="font-medium"><?= e(Couriers::ALL[$courier] ?? $courier) ?></td><td class="text-right num"><?= bn($tot) ?></td><td class="text-right num text-green-700"><?= bn($ok) ?></td><td class="text-right num text-rose-700"><?= bn($ret) ?></td><td class="text-right num"><?= bn($live) ?></td>
          <td class="text-right num font-medium"><?= ($ok + $ret) ? bn((int) round($ok * 100 / ($ok + $ret))) . '%' : '—' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<form class="flex flex-wrap gap-2">
  <select name="status" class="input !w-auto"><option value="">সব অবস্থা</option><?php foreach ($statusLabels as $k => $v): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
  <select name="courier" class="input !w-auto"><option value="">সব কুরিয়ার</option><?php foreach (Couriers::ALL as $k => $v): ?><option value="<?= e($k) ?>" <?= $courier === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
  <button class="btn">ফিল্টার</button>
</form>

<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>ইনভয়েস</th><th>কুরিয়ার</th><th>কনসাইনমেন্ট</th><th>গ্রাহক</th><th>অবস্থা</th><th class="text-right">COD</th><th class="text-right">চার্জ</th><th>টাকা</th><th>বুকিং</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): $url = Couriers::make($s['courier'], (int) $s['business_id'])->trackingUrl($s); ?>
      <tr>
        <td><a href="<?= e(url('orders/' . $s['order_id'])) ?>" class="font-medium"><?= e($s['invoice']) ?></a></td>
        <td><?= e(Couriers::ALL[$s['courier']] ?? $s['courier']) ?></td>
        <td class="num"><?= $url ? '<a target="_blank" rel="noopener" href="' . e($url) . '">' . e($s['consignment_id']) . '</a>' : e($s['consignment_id']) ?></td>
        <td><?= e($s['recipient_name']) ?><div class="text-xs text-slate-500 num"><?= e($s['recipient_phone']) ?></div></td>
        <td><?= status_badge(StatusMap::orderStatus($s['status'])) ?><div class="text-xs text-slate-400 mt-0.5"><?= e($s['courier_status']) ?></div></td>
        <td class="text-right num"><?= money($s['cod_collected'] ?? $s['cod_expected']) ?></td>
        <td class="text-right num text-slate-600"><?= money($s['charge']) ?></td>
        <td class="text-xs"><?= $s['settlement_id'] ? '<span class="text-green-700">✓ পেয়েছি</span>' : (in_array($s['status'], ['delivered', 'partial'], true) ? '<span class="text-amber-700">বাকি</span>' : '—') ?></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['booked_at'], true) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="9" class="text-center py-8 text-slate-500">কোনো পার্সেল নেই</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
