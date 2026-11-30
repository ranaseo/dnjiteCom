<div class="card p-7">
  <h1 class="text-xl font-semibold text-slate-900">লগইন করুন</h1>
  <p class="text-sm text-slate-500 mt-1">আপনার মোবাইল নম্বর বা ইমেইল দিন</p>
  <form method="post" action="<?= e(url('login')) ?>" class="mt-6 space-y-4">
    <?= csrf_field() ?>
    <div>
      <label class="label" for="login">মোবাইল নম্বর বা ইমেইল</label>
      <input id="login" name="login" class="input" required autofocus autocomplete="username" value="<?= e(old('login')) ?>" placeholder="01XXXXXXXXX">
    </div>
    <div>
      <label class="label" for="password">পাসওয়ার্ড</label>
      <input id="password" type="password" name="password" class="input" required autocomplete="current-password">
    </div>
    <button class="btn btn-primary w-full !py-2.5">লগইন</button>
  </form>
  <?php if ($canRegister): ?>
    <p class="text-sm text-center text-slate-500 mt-5">অ্যাকাউন্ট নেই? <a href="<?= e(url('register')) ?>" class="font-medium">নতুন অ্যাকাউন্ট খুলুন</a></p>
  <?php endif; ?>
</div>
