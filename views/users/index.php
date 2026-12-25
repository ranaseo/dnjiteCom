<?php use App\Services\Permissions; ?>
<h1 class="text-xl font-semibold text-slate-900">টিম ও অনুমতি</h1>
<div class="grid lg:grid-cols-3 gap-4">
  <div class="card lg:col-span-2 overflow-x-auto">
    <div class="card-h"><h2>টিম</h2></div>
    <table class="tbl">
      <thead><tr><th>নাম</th><th>মোবাইল</th><th>রোল</th><th>শেষ লগইন</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $self = (int) $u['id'] === (int) auth()['id']; ?>
        <tr>
          <td class="font-medium"><?= e($u['name']) ?><?= $self ? ' <span class="text-xs text-slate-400">(আপনি)</span>' : '' ?></td>
          <td class="num"><?= e($u['phone']) ?></td>
          <td>
            <?php if ($u['role'] === 'owner' || $self): ?><span class="badge bg-emerald-100 text-emerald-800"><?= e(Permissions::ROLES[$u['role']]) ?></span>
            <?php else: ?>
              <form method="post" action="<?= e(url('users/' . $u['id'] . '/role')) ?>"><?= csrf_field() ?>
                <select name="role" class="input !py-1 !w-auto" onchange="this.form.submit()"><?php foreach (Permissions::ROLES as $k => $l): if ($k === 'owner') continue; ?><option value="<?= e($k) ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
              </form>
            <?php endif; ?>
          </td>
          <td class="text-xs text-slate-500"><?= bn_date($u['last_login_at'], true) ?></td>
          <td class="text-right"><?php if ($u['role'] !== 'owner' && !$self): ?><form method="post" action="<?= e(url('users/' . $u['id'] . '/remove')) ?>"><?= csrf_field() ?><button class="text-xs text-rose-600" data-confirm="<?= e($u['name']) ?>-কে টিম থেকে বাদ দেবেন?">বাদ দিন</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form method="post" action="<?= e(url('users')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">স্টাফ যোগ করুন</h2>
    <div><label class="label">নাম</label><input name="name" class="input" required></div>
    <div><label class="label">মোবাইল (লগইনের জন্য)</label><input name="phone" class="input" required placeholder="01XXXXXXXXX"></div>
    <div><label class="label">রোল</label><select name="role" class="input"><?php foreach (Permissions::ROLES as $k => $l): if ($k === 'owner') continue; ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select><p class="hint">রিভিউয়ার শুধু পরীক্ষার মেসেঞ্জার খসড়া দেখে, আসল কাস্টমারের তথ্য দেখে না, কিছু সেভও করতে পারে না।</p></div>
    <div><label class="label">পাসওয়ার্ড</label><input name="password" type="password" class="input" minlength="8" autocomplete="new-password"><p class="hint">নতুন হলে লাগবে; অন্য দোকানে আগে থেকে থাকলে খালি রাখুন</p></div>
    <button class="btn btn-primary w-full">যোগ করুন</button>
  </form>
</div>

<form method="post" action="<?= e(url('permissions')) ?>" class="card overflow-x-auto">
  <?= csrf_field() ?>
  <div class="card-h"><h2>কোন রোল কী করতে পারবে</h2><button class="btn btn-primary btn-sm">সেভ</button></div>
  <table class="tbl">
    <thead><tr><th>অনুমতি</th><?php foreach (array_keys($matrix) as $role): ?><th class="text-center"><?= e(Permissions::ROLES[$role]) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach (Permissions::PERMISSIONS as $perm => $label): ?>
      <tr><td><?= e($label) ?></td><?php foreach ($matrix as $role => $perms): ?><td class="text-center"><input type="checkbox" name="perm[<?= e($role) ?>][]" value="<?= e($perm) ?>" <?= in_array($perm, $perms, true) ? 'checked' : '' ?> aria-label="<?= e(Permissions::ROLES[$role]) ?>: <?= e($label) ?>"></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="px-4 py-3 text-xs text-slate-500">মালিক সবসময় সব কাজ করতে পারে।</p>
</form>
