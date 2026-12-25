<div class="card p-7">
  <h1 class="text-xl font-semibold text-slate-900"><?= $first ? 'Create the first account' : 'New account' ?></h1>
  <p class="text-sm text-slate-500 mt-1"><?= $first ? 'This account will be the owner of the panel.' : 'Open a panel for your shop.' ?></p>
  <form method="post" action="<?= e(url('register')) ?>" class="mt-6 space-y-4">
    <?= csrf_field() ?>
    <div><label class="label">Your name</label><input name="name" class="input" required value="<?= e(old('name')) ?>"></div>
    <div><label class="label">Business/shop name</label><input name="shop" class="input" required value="<?= e(old('shop')) ?>" placeholder="e.g. DNJ Shop"></div>
    <div><label class="label">Mobile number</label><input name="phone" class="input" required value="<?= e(old('phone')) ?>" placeholder="01XXXXXXXXX" inputmode="tel"></div>
    <div><label class="label">Email (optional)</label><input name="email" type="email" class="input" value="<?= e(old('email')) ?>"></div>
    <div><label class="label">Password</label><input name="password" type="password" class="input" required minlength="8" autocomplete="new-password"><p class="hint">At least 8 characters</p></div>
    <button class="btn btn-primary w-full !py-2.5">Create account</button>
  </form>
  <p class="text-sm text-center text-slate-500 mt-5"><a href="<?= e(url('login')) ?>">Back to login</a></p>
</div>
