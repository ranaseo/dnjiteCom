<?php use App\Services\Couriers\Couriers; ?>
<div class="flex items-center justify-between"><h1 class="text-xl font-semibold text-slate-900">পেমেন্ট স্টেটমেন্ট আপলোড</h1><a href="<?= e(url('cod')) ?>" class="btn">← COD হিসাব</a></div>
<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" action="<?= e(url('cod/import')) ?>" enctype="multipart/form-data" class="card card-b lg:col-span-2 grid sm:grid-cols-2 gap-4">
    <?= csrf_field() ?>
    <div><label class="label">কুরিয়ার *</label><select name="courier" class="input" required><?php foreach (Couriers::ALL as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></div>
    <div><label class="label">টাকা পাওয়ার তারিখ</label><input type="date" name="received_at" class="input" value="<?= e(today()) ?>"></div>
    <div><label class="label">পেমেন্ট/ইনভয়েস নম্বর</label><input name="reference" class="input" placeholder="কুরিয়ারের পেমেন্ট আইডি"></div>
    <div><label class="label">ব্যাংক/বিকাশে আসলে কত এসেছে</label><input name="amount_received" type="number" step="0.01" class="input num" placeholder="খালি রাখলে CSV-র যোগফল"></div>
    <div class="sm:col-span-2"><label class="label">CSV ফাইল</label><input type="file" name="csv" accept=".csv,text/csv,.txt" class="input"></div>
    <div class="sm:col-span-2"><label class="label">অথবা টেক্সট পেস্ট করুন</label><textarea name="csv_text" rows="6" class="input font-mono text-xs" placeholder="consignment_id,collected_amount,delivery_charge&#10;12345678,1250,60"></textarea></div>
    <div class="sm:col-span-2"><label class="label">নোট</label><input name="note" class="input"></div>
    <div class="sm:col-span-2"><button class="btn btn-primary">আপলোড করে মেলান</button></div>
  </form>
  <div class="card card-b text-sm space-y-3">
    <h2 class="font-semibold">কীভাবে কাজ করে</h2>
    <ol class="list-decimal pl-5 space-y-1 text-slate-600">
      <li>কুরিয়ারের মার্চেন্ট প্যানেল থেকে পেমেন্টের বিস্তারিত Excel/CSV নামান।</li>
      <li>Excel হলে "Save as CSV" করে এখানে দিন।</li>
      <li>প্রতিটা লাইনের কনসাইনমেন্ট আইডি (বা ট্র্যাকিং/ইনভয়েস) দিয়ে আপনার পার্সেল খুঁজে টাকা মেলানো হবে।</li>
    </ol>
    <p class="text-slate-600">যে কলামগুলো চেনে: <code class="text-xs">consignment_id / tracking_code / invoice</code>, <code class="text-xs">collected_amount / cod</code>, <code class="text-xs">delivery_charge / fee</code>, <code class="text-xs">net / payable</code>।</p>
  </div>
</div>
