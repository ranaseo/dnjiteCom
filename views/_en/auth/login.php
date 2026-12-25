<div class="card p-7">
  <h1 class="text-xl font-semibold text-slate-900">Log in</h1>
  <p class="text-sm text-slate-500 mt-1">Enter your mobile number or email</p>
  <form method="post" action="<?= e(url('login')) ?>" class="mt-6 space-y-4">
    <?= csrf_field() ?>
    <div>
      <label class="label" for="login">Mobile number or email</label>
      <input id="login" name="login" class="input" required autofocus autocomplete="username" value="<?= e(old('login')) ?>" placeholder="01XXXXXXXXX">
    </div>
    <div>
      <label class="label" for="password">Password</label>
      <input id="password" type="password" name="password" class="input" required autocomplete="current-password">
    </div>
    <button class="btn btn-primary w-full !py-2.5">Log in</button>
  </form>
  <?php if ($canRegister): ?>
    <div class="mt-6 pt-5 border-t border-slate-100 text-center">
      <p class="text-sm text-slate-500 mb-2">No account?</p>
      <a href="<?= e(url('register')) ?>" class="btn w-full !py-2.5 !border-emerald-700 !text-emerald-800">Create a new account</a>
    </div>
  <?php endif; ?>
</div>
