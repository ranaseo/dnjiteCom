<div class="max-w-md mx-auto">
  <h1 class="text-xl font-semibold mb-4">অর্ডার ট্র্যাক করুন</h1>
  <?php if ($searched): ?><div class="card card-b bg-amber-50 border-amber-200 text-sm mb-3">এই নম্বর আর অর্ডার নম্বরে কিছু পাওয়া যায়নি।</div><?php endif; ?>
  <form action="<?= e($link('track')) ?>" class="card card-b space-y-3">
    <div><label class="label">মোবাইল নম্বর</label><input name="phone" class="input" required inputmode="tel" value="<?= e($phone) ?>"></div>
    <div><label class="label">অর্ডার নম্বর</label><input name="invoice" class="input" required placeholder="যেমন DNJ1023" value="<?= e($invoice) ?>"></div>
    <button class="btn btn-brand w-full">দেখুন</button>
  </form>
</div>
