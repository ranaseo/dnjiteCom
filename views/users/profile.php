<h1 class="text-xl font-semibold text-slate-900">আমার প্রোফাইল</h1>
<form method="post" action="<?= e(url('profile')) ?>" class="card card-b space-y-3 max-w-lg">
  <?= csrf_field() ?>
  <div><label class="label">নাম</label><input name="name" class="input" value="<?= e($user['name']) ?>" required></div>
  <div><label class="label">মোবাইল</label><input name="phone" class="input" inputmode="tel" value="<?= e($user['phone']) ?>" required></div>
  <div><label class="label">ইমেইল</label><input name="email" type="email" class="input" value="<?= e((string) $user['email']) ?>" placeholder="ঐচ্ছিক"><p class="hint">মোবাইল নম্বর বা এই ইমেইল — যেকোনোটা দিয়ে লগইন করা যায়।</p></div>
  <hr class="border-slate-100">
  <p class="text-sm font-medium">পাসওয়ার্ড বদলান</p>
  <div><label class="label">বর্তমান পাসওয়ার্ড</label><input name="current_password" type="password" class="input" autocomplete="current-password"></div>
  <div><label class="label">নতুন পাসওয়ার্ড</label><input name="new_password" type="password" class="input" minlength="8" autocomplete="new-password"></div>
  <button class="btn btn-primary">সেভ</button>
</form>
