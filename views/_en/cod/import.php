<?php use App\Services\Couriers\Couriers; ?>
<div class="flex items-center justify-between"><h1 class="text-xl font-semibold text-slate-900">Upload payment statement</h1><a href="<?= e(url('cod')) ?>" class="btn">← COD accounts</a></div>
<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" action="<?= e(url('cod/import')) ?>" enctype="multipart/form-data" class="card card-b lg:col-span-2 grid sm:grid-cols-2 gap-4">
    <?= csrf_field() ?>
    <div><label class="label">Courier *</label><select name="courier" class="input" required><?php foreach (Couriers::ALL as $k => $v): ?><option value="<?= e($k) ?>"><?= te($v) ?></option><?php endforeach; ?></select></div>
    <div><label class="label">Date money received</label><input type="date" name="received_at" class="input" value="<?= e(today()) ?>"></div>
    <div><label class="label">Payment/invoice number</label><input name="reference" class="input" placeholder="The courier's payment ID"></div>
    <div><label class="label">Amount actually received in bank/bKash</label><input name="amount_received" type="number" step="0.01" class="input num" placeholder="Leave blank to use the CSV total"></div>
    <div class="sm:col-span-2"><label class="label">CSV file</label><input type="file" name="csv" accept=".csv,text/csv,.txt" class="input"></div>
    <div class="sm:col-span-2"><label class="label">Or paste text</label><textarea name="csv_text" rows="6" class="input font-mono text-xs" placeholder="consignment_id,collected_amount,delivery_charge&#10;12345678,1250,60"></textarea></div>
    <div class="sm:col-span-2"><label class="label">Note</label><input name="note" class="input"></div>
    <div class="sm:col-span-2"><button class="btn btn-primary">Upload and match</button></div>
  </form>
  <div class="card card-b text-sm space-y-3">
    <h2 class="font-semibold">How it works</h2>
    <ol class="list-decimal pl-5 space-y-1 text-slate-600">
      <li>Download the payment details as Excel/CSV from the courier's merchant panel.</li>
      <li>If it is Excel, use "Save as CSV" and upload it here.</li>
      <li>Each line is matched to your parcel by consignment ID (or tracking/invoice).</li>
    </ol>
    <p class="text-slate-600">Columns it recognises: <code class="text-xs">consignment_id / tracking_code / invoice</code>, <code class="text-xs">collected_amount / cod</code>, <code class="text-xs">delivery_charge / fee</code>, <code class="text-xs">net / payable</code>।</p>
  </div>
</div>
