<?php
require 'inc.php';
$me = require_role(ROLE_OSA);
$cats = q('SELECT * FROM categories ORDER BY category_name')->fetchAll();
$catIds = array_map('intval', array_column($cats, 'category_id'));
$errors = [];
$f = ['organization_id' => 0, 'organization_name' => '', 'category_id' => 0, 'description' => '', 'contact_details' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post('action');
    $id = (int)post('organization_id');

    if ($action === 'toggle') { // FR-026
        $o = q('SELECT organization_name, status FROM organizations WHERE organization_id = ?', [$id])->fetch();
        if (!$o) back_with('error', 'Organization not found.', 'osa_orgs.php');
        $new = $o['status'] === 'Active' ? 'Inactive' : 'Active';
        q('UPDATE organizations SET status = ? WHERE organization_id = ?', [$new, $id]);
        back_with('success', $o['organization_name'] . ($new === 'Active' ? ' is active again and visible to students.' : ' was deactivated and is hidden from students. Its data is kept.'), 'osa_orgs.php');
    }
    if ($action === 'assign') { // FR-027
        if (!q('SELECT 1 FROM organizations WHERE organization_id = ?', [$id])->fetchColumn()) back_with('error', 'Organization not found.', 'osa_orgs.php');
        $t = q('SELECT * FROM users WHERE email = ?', [strtolower(post('email'))])->fetch();
        $back = "osa_orgs.php?edit=$id";
        if (!$t) back_with('error', 'No account uses that email address. The person must register first.', $back);
        if ($t['status'] !== 'Active') back_with('error', 'That account is deactivated. Activate it first on the Users page.', $back);
        if ((int)$t['role_id'] === ROLE_OSA) back_with('error', 'OSA Admin accounts cannot be assigned to an organization.', $back);
        q('UPDATE users SET role_id = ?, organization_id = ? WHERE user_id = ?', [ROLE_ORG, $id, $t['user_id']]);
        notify((int)$t['user_id'], 'You are now an Org Admin. Open your dashboard to manage your organization.', 'dashboard.php');
        back_with('success', "{$t['full_name']} is now an Org Admin of this organization.", $back);
    }
    if ($action === 'unassign') {
        q('UPDATE users SET role_id = ?, organization_id = NULL WHERE user_id = ? AND role_id = ? AND organization_id = ?',
          [ROLE_STUDENT, (int)post('user_id'), ROLE_ORG, $id]);
        back_with('success', 'Assignment removed. The account is now a Student account.', "osa_orgs.php?edit=$id");
    }
    // Add or edit (FR-024, FR-025)
    foreach (['organization_name', 'description', 'contact_details'] as $k) $f[$k] = post($k);
    $f['category_id'] = (int)post('category_id');
    $f['organization_id'] = $id;
    if ($f['organization_name'] === '' || mb_strlen($f['organization_name']) > 150) $errors['organization_name'] = 'Enter the organization name (up to 150 characters).';
    elseif (q('SELECT 1 FROM organizations WHERE organization_name = ? AND organization_id <> ?', [$f['organization_name'], $id])->fetchColumn())
        $errors['organization_name'] = 'An organization with this name already exists.'; // BR-15
    if (!in_array($f['category_id'], $catIds, true)) $errors['category_id'] = 'Choose a category.';
    if ($f['description'] === '' || mb_strlen($f['description']) > 3000) $errors['description'] = 'Enter a description (up to 3000 characters).';
    if (mb_strlen($f['contact_details']) > 255) $errors['contact_details'] = 'Keep this under 255 characters.';
    if (!$errors) {
        if ($id) {
            q('UPDATE organizations SET organization_name = ?, category_id = ?, description = ?, contact_details = ? WHERE organization_id = ?',
              [$f['organization_name'], $f['category_id'], $f['description'], $f['contact_details'], $id]);
            back_with('success', 'Organization updated.', "osa_orgs.php?edit=$id");
        }
        q("INSERT INTO organizations (organization_name, category_id, description, contact_details, status, submission_status) VALUES (?,?,?,?,'Active','Open')",
          [$f['organization_name'], $f['category_id'], $f['description'], $f['contact_details']]);
        back_with('success', 'Organization added. It now appears in the student directory.', 'osa_orgs.php?edit=' . db()->lastInsertId());
    }
} elseif (isset($_GET['edit'])) {
    $f = q('SELECT * FROM organizations WHERE organization_id = ?', [(int)$_GET['edit']])->fetch();
    if (!$f) not_found('Organization not found.');
}
$admins = $f['organization_id'] ? q('SELECT user_id, full_name, email FROM users WHERE role_id = ? AND organization_id = ?', [ROLE_ORG, $f['organization_id']])->fetchAll() : [];

$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$st = in_array($_GET['status'] ?? '', ['Active', 'Inactive'], true) ? $_GET['status'] : '';
$where = '1=1'; $params = [];
if ($q !== '') { $where .= ' AND o.organization_name LIKE ?'; $params[] = like($q); }
if ($st) { $where .= ' AND o.status = ?'; $params[] = $st; }
$total = (int)q("SELECT COUNT(*) FROM organizations o WHERE $where", $params)->fetchColumn();
[$page, $pages, $offset] = paginate($total);
$orgs = q("SELECT o.*, c.category_name, (SELECT COUNT(*) FROM users u WHERE u.role_id = 2 AND u.organization_id = o.organization_id) AS admin_count
           FROM organizations o JOIN categories c ON c.category_id = o.category_id
           WHERE $where ORDER BY o.organization_name LIMIT " . PER_PAGE . " OFFSET $offset", $params)->fetchAll();

page_header('Manage organizations');
?>
<h1>Manage organizations</h1>
<div class="cols">
  <div>
    <form class="filters" method="get">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search organizations">
      <select name="status"><option value="">All statuses</option>
        <option <?= $st === 'Active' ? 'selected' : '' ?>>Active</option><option <?= $st === 'Inactive' ? 'selected' : '' ?>>Inactive</option></select>
      <button class="btn">Filter</button>
    </form>
    <?php if (!$orgs): ?><div class="empty">No organizations found.</div><?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>Organization</th><th>Category</th><th>Status</th><th>Admins</th><th></th></tr>
      <?php foreach ($orgs as $o): ?>
        <tr>
          <td><?= e($o['organization_name']) ?></td><td><?= e($o['category_name']) ?></td>
          <td><?= badge($o['status']) ?> <?= badge($o['submission_status']) ?></td><td><?= (int)$o['admin_count'] ?></td>
          <td class="row-form">
            <a class="btn small" href="?edit=<?= $o['organization_id'] ?>">Edit</a>
            <form method="post" data-confirm="<?= $o['status'] === 'Active' ? 'Deactivate this organization? It will be hidden from students.' : 'Reactivate this organization?' ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="organization_id" value="<?= $o['organization_id'] ?>">
              <button class="btn small <?= $o['status'] === 'Active' ? 'danger' : 'ok' ?>"><?= $o['status'] === 'Active' ? 'Deactivate' : 'Reactivate' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table></div>
    <?= pager($page, $pages) ?>
    <?php endif; ?>
  </div>

  <aside>
    <section class="card">
      <h2><?= $f['organization_id'] ? 'Edit organization' : 'Add organization' ?></h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="organization_id" value="<?= (int)$f['organization_id'] ?>">
        <?= field('organization_name', 'Name', $f, $errors, 'text', 'required maxlength="150"') ?>
        <div class="field"><label for="category_id">Category <span class="req">*</span></label>
          <select id="category_id" name="category_id" required><option value="">Choose…</option>
            <?php foreach ($cats as $c): ?><option value="<?= $c['category_id'] ?>" <?= (int)$f['category_id'] === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option><?php endforeach; ?>
          </select><?= ferr($errors, 'category_id') ?></div>
        <div class="field"><label for="description">Description <span class="req">*</span></label>
          <textarea id="description" name="description" maxlength="3000" required><?= e($f['description']) ?></textarea><?= ferr($errors, 'description') ?></div>
        <?= field('contact_details', 'Contact details', $f, $errors, 'text', 'maxlength="255"') ?>
        <button class="btn"><?= $f['organization_id'] ? 'Save changes' : 'Add organization' ?></button>
        <?php if ($f['organization_id']): ?><a class="btn ghost" href="osa_orgs.php">New</a><?php endif; ?>
      </form>
    </section>
    <?php if ($f['organization_id']): ?>
    <section class="card">
      <h2>Org Admins</h2>
      <?php if (!$admins): ?><p class="muted">No Org Admin assigned yet.</p><?php endif; ?>
      <?php foreach ($admins as $a): ?>
        <div class="row-form" style="margin-bottom:8px">
          <span class="grow"><?= e($a['full_name']) ?><br><span class="muted small"><?= e($a['email']) ?></span></span>
          <form method="post" data-confirm="Remove this Org Admin? The account becomes a Student account.">
            <?= csrf_field() ?><input type="hidden" name="action" value="unassign">
            <input type="hidden" name="organization_id" value="<?= (int)$f['organization_id'] ?>"><input type="hidden" name="user_id" value="<?= $a['user_id'] ?>">
            <button class="btn small danger">Remove</button>
          </form>
        </div>
      <?php endforeach; ?>
      <form method="post" class="row-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="organization_id" value="<?= (int)$f['organization_id'] ?>">
        <input type="email" name="email" placeholder="Email of a registered user" required>
        <button class="btn small">Assign</button>
      </form>
    </section>
    <?php endif; ?>
  </aside>
</div>
<?php page_footer();
