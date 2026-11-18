<?php
require 'inc.php';
$me = require_role(ROLE_OSA);
$orgs = q('SELECT organization_id, organization_name FROM organizations ORDER BY organization_name')->fetchAll();
$orgIds = array_map('intval', array_column($orgs, 'organization_id'));
function active_osa_count(): int {
    return (int)q("SELECT COUNT(*) FROM users WHERE role_id = ? AND status = 'Active'", [ROLE_OSA])->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $qs = (string)($_POST['qs'] ?? '');
    $back = 'osa_users.php' . ($qs !== '' && preg_match('/^[\w=&%+.@-]*$/', $qs) ? '?' . $qs : '');
    $id = (int)post('user_id');
    $t = q('SELECT * FROM users WHERE user_id = ?', [$id])->fetch();
    if (!$t) back_with('error', 'User not found.', $back);

    if (post('action') === 'toggle') { // FR-029
        if ($id === (int)$me['user_id']) back_with('error', 'You cannot deactivate your own account.', $back);
        $new = $t['status'] === 'Active' ? 'Inactive' : 'Active';
        if ($new === 'Inactive' && (int)$t['role_id'] === ROLE_OSA && active_osa_count() <= 1) back_with('error', 'The last active OSA Admin cannot be deactivated.', $back);
        q('UPDATE users SET status = ? WHERE user_id = ?', [$new, $id]);
        back_with('success', "{$t['full_name']}'s account is now " . strtolower($new) . '.', $back);
    }
    if (post('action') === 'role') { // FR-030
        $role = (int)post('role_id');
        $orgId = (int)post('organization_id');
        if (!in_array($role, [ROLE_STUDENT, ROLE_ORG, ROLE_OSA], true)) back_with('error', 'Choose a valid role.', $back);
        if ($role === ROLE_ORG && !in_array($orgId, $orgIds, true)) back_with('error', 'Choose an organization for the Org Admin role.', $back);
        if ((int)$t['role_id'] === ROLE_OSA && $role !== ROLE_OSA && $t['status'] === 'Active' && active_osa_count() <= 1)
            back_with('error', 'The last active OSA Admin cannot be demoted.', $back);
        q('UPDATE users SET role_id = ?, organization_id = ? WHERE user_id = ?', [$role, $role === ROLE_ORG ? $orgId : null, $id]);
        back_with('success', "Role updated for {$t['full_name']}. It applies from their next page load.", $back);
    }
}

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$roleF = (int)($_GET['role'] ?? 0);
$st = in_array($_GET['status'] ?? '', ['Active', 'Inactive'], true) ? $_GET['status'] : '';
$where = '1=1'; $params = [];
if ($q !== '') { $where .= ' AND (u.full_name LIKE ? OR u.student_id LIKE ? OR u.email LIKE ?)'; array_push($params, like($q), like($q), like($q)); }
if ($roleF) { $where .= ' AND u.role_id = ?'; $params[] = $roleF; }
if ($st) { $where .= ' AND u.status = ?'; $params[] = $st; }
$total = (int)q("SELECT COUNT(*) FROM users u WHERE $where", $params)->fetchColumn();
[$page, $pages, $offset] = paginate($total);
$users = q("SELECT u.*, r.role_name, o.organization_name FROM users u JOIN roles r ON r.role_id = u.role_id
            LEFT JOIN organizations o ON o.organization_id = u.organization_id
            WHERE $where ORDER BY u.full_name LIMIT " . PER_PAGE . " OFFSET $offset", $params)->fetchAll();
$qs = http_build_query($_GET);

page_header('User accounts');
?>
<h1>User accounts</h1>
<form class="filters" method="get">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, student ID, or email">
  <select name="role"><option value="0">All roles</option>
    <?php foreach ([1 => 'Student', 2 => 'Org Admin', 3 => 'OSA Admin'] as $k => $label): ?><option value="<?= $k ?>" <?= $roleF === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
  </select>
  <select name="status"><option value="">All statuses</option>
    <option <?= $st === 'Active' ? 'selected' : '' ?>>Active</option><option <?= $st === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select>
  <button class="btn">Filter</button>
</form>

<?php if (!$users): ?><div class="empty">No user accounts match your search.</div><?php else: ?>
<div class="table-wrap"><table>
  <tr><th>Name</th><th>Email</th><th>Status</th><th>Role</th><th></th></tr>
  <?php foreach ($users as $x): ?>
    <tr>
      <td><?= e($x['full_name']) ?><br><span class="muted small"><?= e($x['student_id'] ?? '') ?></span></td>
      <td><?= e($x['email']) ?></td>
      <td><?= badge($x['status']) ?></td>
      <td>
        <form method="post" class="row-form" data-role-form>
          <?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= $x['user_id'] ?>"><input type="hidden" name="qs" value="<?= e($qs) ?>">
          <select name="role_id" aria-label="Role">
            <?php foreach ([1 => 'Student', 2 => 'Org Admin', 3 => 'OSA Admin'] as $k => $label): ?><option value="<?= $k ?>" <?= (int)$x['role_id'] === $k ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
          </select>
          <select name="organization_id" aria-label="Organization"><option value="0">Choose organization…</option>
            <?php foreach ($orgs as $o): ?><option value="<?= $o['organization_id'] ?>" <?= (int)$x['organization_id'] === (int)$o['organization_id'] ? 'selected' : '' ?>><?= e($o['organization_name']) ?></option><?php endforeach; ?>
          </select>
          <button class="btn small">Save</button>
        </form>
      </td>
      <td>
        <?php if ((int)$x['user_id'] !== (int)$me['user_id']): ?>
        <form method="post" data-confirm="<?= $x['status'] === 'Active' ? 'Deactivate this account? The user will be logged out.' : 'Activate this account?' ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= $x['user_id'] ?>"><input type="hidden" name="qs" value="<?= e($qs) ?>">
          <button class="btn small <?= $x['status'] === 'Active' ? 'danger' : 'ok' ?>"><?= $x['status'] === 'Active' ? 'Deactivate' : 'Activate' ?></button>
        </form>
        <?php else: ?><span class="muted small">You</span><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
</table></div>
<?= pager($page, $pages) ?>
<?php endif; ?>
<?php page_footer();
