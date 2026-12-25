<?php
use App\Services\Barcode;
use App\Services\Couriers\Couriers;

$sticker = $size === 'sticker';
?><!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<title>লেবেল প্রিন্ট (<?= bn(count($labels)) ?>)</title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<style>
  * { box-sizing: border-box; }
  body { font-family: "Noto Sans Bengali", sans-serif; margin: 0; background: #f1f5f9; color: #0f172a; }
  .bar { padding: 12px 16px; background: #022c22; color: #fff; display: flex; gap: 12px; align-items: center; }
  .bar a, .bar button { background: #fff; color: #022c22; border: 0; padding: 6px 12px; border-radius: 6px; font: inherit; cursor: pointer; text-decoration: none; }
  .sheet { display: grid; grid-template-columns: <?= $sticker ? '1fr' : '1fr 1fr' ?>; gap: <?= $sticker ? '0' : '6mm' ?>; padding: 8mm; width: <?= $sticker ? '100mm' : '210mm' ?>; margin: 12px auto; background: #fff; }
  .label { border: 1.5px dashed #64748b; padding: 4mm; height: <?= $sticker ? '150mm' : '66mm' ?>; display: flex; flex-direction: column; gap: 2mm; page-break-inside: avoid; break-inside: avoid; font-size: 12px; overflow: hidden; }
  .row { display: flex; justify-content: space-between; gap: 8px; }
  .shop { font-weight: 700; font-size: 14px; }
  .to { font-size: 14px; font-weight: 600; }
  .addr { line-height: 1.35; }
  .cod { font-size: 20px; font-weight: 700; border: 2px solid #0f172a; padding: 1mm 3mm; border-radius: 2mm; white-space: nowrap; }
  .muted { color: #475569; font-size: 11px; }
  .bc svg { height: 12mm; width: auto; max-width: 100%; }
  .items { font-size: 11px; color: #334155; }
  @media print { .bar { display: none; } body { background: #fff; } .sheet { margin: 0; padding: <?= $sticker ? '0' : '6mm' ?>; } @page { size: <?= $sticker ? '100mm 150mm' : 'A4' ?>; margin: 0; } }
</style>
</head>
<body>
<div class="bar">
  <strong><?= bn(count($labels)) ?>টা লেবেল</strong>
  <button onclick="window.print()">🖨 প্রিন্ট</button>
  <a href="?<?= e(http_build_query(array_merge($_GET, ['size' => $sticker ? 'a4' : 'sticker']))) ?>"><?= $sticker ? 'A4 (৮টা এক পাতায়)' : 'স্টিকার ১০০×১৫০ মিমি' ?></a>
</div>
<div class="sheet">
<?php foreach ($labels as $l): $o = $l['order']; $s = $l['shipment']; if (!$o) continue; ?>
  <div class="label">
    <div class="row"><div><div class="shop"><?= e($business['name']) ?></div><div class="muted"><?= e($business['phone'] ?? '') ?></div></div>
      <div style="text-align:right"><div><strong><?= e($o['invoice']) ?></strong></div><div class="muted"><?= e($s['courier'] ? (Couriers::ALL[$s['courier']] ?? $s['courier']) : 'কুরিয়ার বুক হয়নি') ?></div></div></div>
    <div class="row" style="align-items:flex-start">
      <div style="flex:1"><div class="muted">প্রাপক</div><div class="to"><?= e($o['recipient_name']) ?> · <?= e($o['recipient_phone']) ?></div><div class="addr"><?= e($o['recipient_address']) ?></div></div>
      <div class="cod">COD ৳<?= e(number_format((float) $o['cod_amount'])) ?></div>
    </div>
    <div class="items"><?= e(implode(', ', array_map(fn($i) => $i['name'] . ' ×' . $i['qty'], $o['items']))) ?></div>
    <?php if (!empty($o['courier_note'])): ?><div class="muted">নোট: <?= e($o['courier_note']) ?></div><?php endif; ?>
    <div style="margin-top:auto" class="row">
      <div class="bc"><?= $s['consignment_id'] ? Barcode::svg((string) $s['consignment_id']) : Barcode::svg((string) $o['invoice']) ?><div class="muted" style="text-align:center"><?= e($s['consignment_id'] ?: $o['invoice']) ?></div></div>
      <?php if (!empty($s['tracking_code']) && $s['tracking_code'] !== $s['consignment_id']): ?><div class="muted" style="align-self:flex-end">ট্র্যাকিং: <?= e($s['tracking_code']) ?></div><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php if (!$labels): ?><p style="text-align:center">কোনো লেবেল নেই</p><?php endif; ?>
</body>
</html>
