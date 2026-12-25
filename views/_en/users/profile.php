<h1 class="text-xl font-semibold text-slate-900">My profile</h1>
<form method="post" action="<?= e(url('profile')) ?>" class="card card-b space-y-3 max-w-lg">
  <?= csrf_field() ?>
  <div><label class="label">Name</label><input name="name" class="input" value="<?= e($user['name']) ?>" required></div>
  <div><label class="label">Mobile</label><input name="phone" class="input" inputmode="tel" value="<?= e($user['phone']) ?>" required></div>
  <div><label class="label">Email</label><input name="email" type="email" class="input" value="<?= e((string) $user['email']) ?>" placeholder="Optional"><p class="hint">You can log in with either the mobile number or this email.</p></div>
  <hr class="border-slate-100">
  <p class="text-sm font-medium">Change password</p>
  <div><label class="label">Current password</label><input name="current_password" type="password" class="input" autocomplete="current-password"></div>
  <div><label class="label">New password</label><input name="new_password" type="password" class="input" minlength="8" autocomplete="new-password"></div>
  <button class="btn btn-primary">Save</button>
</form>
