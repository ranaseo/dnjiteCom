<?php use App\Services\Permissions; ?>
<h1 class="text-xl font-semibold text-slate-900">Team & permissions</h1>
<div class="grid lg:grid-cols-3 gap-4">
  <div class="card lg:col-span-2 overflow-x-auto">
    <div class="card-h"><h2>Team</h2></div>
    <table class="tbl">
      <thead><tr><th>Name</th><th>Mobile</th><th>Role</th><th>Last login</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): $self = (int) $u['id'] === (int) auth()['id']; ?>
        <tr>
          <td class="font-medium"><?= te($u['name']) ?><?= $self ? ' <span class="text-xs text-slate-400">(you)</span>' : '' ?></td>
          <td class="num"><?= te($u['phone']) ?></td>
          <td>
            <?php if ($u['role'] === 'owner' || $self): ?><span class="badge bg-emerald-100 text-emerald-800"><?= te(Permissions::ROLES[$u['role']]) ?></span>
            <?php else: ?>
              <form method="post" action="<?= e(url('users/' . $u['id'] . '/role')) ?>"><?= csrf_field() ?>
                <select name="role" class="input !py-1 !w-auto" onchange="this.form.submit()"><?php foreach (Permissions::ROLES as $k => $l): if ($k === 'owner') continue; ?><option value="<?= e($k) ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= te($l) ?></option><?php endforeach; ?></select>
              </form>
            <?php endif; ?>
          </td>
          <td class="text-xs text-slate-500"><?= bn_date($u['last_login_at'], true) ?></td>
          <td class="text-right"><?php if ($u['role'] !== 'owner' && !$self): ?><form method="post" action="<?= e(url('users/' . $u['id'] . '/remove')) ?>"><?= csrf_field() ?><button class="text-xs text-rose-600" data-confirm="<?= te($u['name']) ?>: remove from the team?">Dismiss</button></form><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <form method="post" action="<?= e(url('users')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?><h2 class="font-semibold">Add staff</h2>
    <div><label class="label">Name</label><input name="name" class="input" required></div>
    <div><label class="label">Mobile (used to log in)</label><input name="phone" class="input" required placeholder="01XXXXXXXXX"></div>
    <div><label class="label">Role</label><select name="role" class="input"><?php foreach (Permissions::ROLES as $k => $l): if ($k === 'owner') continue; ?><option value="<?= e($k) ?>"><?= te($l) ?></option><?php endforeach; ?></select><p class="hint">A reviewer sees only the Messenger test drafts. They can't see real customers or save anything.</p></div>
    <div><label class="label">Password</label><input name="password" type="password" class="input" minlength="8" autocomplete="new-password"><p class="hint">Needed for a new person; leave blank if they already have an account in another shop</p></div>
    <button class="btn btn-primary w-full">Add</button>
  </form>
</div>

<form method="post" action="<?= e(url('permissions')) ?>" class="card overflow-x-auto">
  <?= csrf_field() ?>
  <div class="card-h"><h2>What each role can do</h2><button class="btn btn-primary btn-sm">Save</button></div>
  <table class="tbl">
    <thead><tr><th>Permission</th><?php foreach (array_keys($matrix) as $role): ?><th class="text-center"><?= te(Permissions::ROLES[$role]) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php foreach (Permissions::PERMISSIONS as $perm => $label): ?>
      <tr><td><?= te($label) ?></td><?php foreach ($matrix as $role => $perms): ?><td class="text-center"><input type="checkbox" name="perm[<?= e($role) ?>][]" value="<?= e($perm) ?>" <?= in_array($perm, $perms, true) ? 'checked' : '' ?> aria-label="<?= te(Permissions::ROLES[$role]) ?>: <?= te($label) ?>"></td><?php endforeach; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="px-4 py-3 text-xs text-slate-500">The owner can always do everything.</p>
</form>
