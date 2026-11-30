<div class="card p-7">
  <h1 class="text-xl font-semibold text-slate-900"><?= $first ? 'প্রথম অ্যাকাউন্ট তৈরি করুন' : 'নতুন অ্যাকাউন্ট' ?></h1>
  <p class="text-sm text-slate-500 mt-1"><?= $first ? 'এই অ্যাকাউন্টই হবে প্যানেলের মালিক।' : 'আপনার দোকানের জন্য প্যানেল খুলুন।' ?></p>
  <form method="post" action="<?= e(url('register')) ?>" class="mt-6 space-y-4">
    <?= csrf_field() ?>
    <div><label class="label">আপনার নাম</label><input name="name" class="input" required value="<?= e(old('name')) ?>"></div>
    <div><label class="label">ব্যবসা/দোকানের নাম</label><input name="shop" class="input" required value="<?= e(old('shop')) ?>" placeholder="যেমন DNJ Shop"></div>
    <div><label class="label">মোবাইল নম্বর</label><input name="phone" class="input" required value="<?= e(old('phone')) ?>" placeholder="01XXXXXXXXX" inputmode="tel"></div>
    <div><label class="label">ইমেইল (ঐচ্ছিক)</label><input name="email" type="email" class="input" value="<?= e(old('email')) ?>"></div>
    <div><label class="label">পাসওয়ার্ড</label><input name="password" type="password" class="input" required minlength="8" autocomplete="new-password"><p class="hint">অন্তত ৮ অক্ষর</p></div>
    <button class="btn btn-primary w-full !py-2.5">অ্যাকাউন্ট খুলুন</button>
  </form>
  <p class="text-sm text-center text-slate-500 mt-5"><a href="<?= e(url('login')) ?>">লগইন পেজে ফিরুন</a></p>
</div>
