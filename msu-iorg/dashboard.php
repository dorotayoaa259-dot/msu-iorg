<?php
require 'inc.php';
$u = require_login();
$role = (int)$u['role_id'];

if ($role === ROLE_ORG) {
    [$u, $org] = require_org_admin();
    $oid = (int)$org['organization_id'];
    $pending = (int)q("SELECT COUNT(*) FROM membership_applications WHERE organization_id = ? AND status = 'Pending'", [$oid])->fetchColumn();
    $members = (int)q("SELECT COUNT(*) FROM members WHERE organization_id = ? AND status = 'Active'", [$oid])->fetchColumn();
    $posts = (int)q('SELECT COUNT(*) FROM announcements WHERE organization_id = ?', [$oid])->fetchColumn();
} elseif ($role === ROLE_OSA) {
    $s = q("SELECT (SELECT COUNT(*) FROM organizations WHERE status = 'Active') AS active_orgs,
                   (SELECT COUNT(*) FROM organizations WHERE status = 'Inactive') AS inactive_orgs,
                   (SELECT COUNT(*) FROM users WHERE role_id = 1) AS students,
                   (SELECT COUNT(*) FROM users WHERE role_id = 2) AS org_admins,
                   (SELECT COUNT(*) FROM membership_applications WHERE status = 'Pending') AS pending")->fetch();
} else {
    $counts = q('SELECT status, COUNT(*) FROM membership_applications WHERE student_user_id = ? GROUP BY status', [$u['user_id']])->fetchAll(PDO::FETCH_KEY_PAIR);
    $memberships = q("SELECT o.organization_id, o.organization_name, m.date_joined FROM members m
                      JOIN organizations o ON o.organization_id = m.organization_id
                      WHERE m.user_id = ? AND m.status = 'Active' ORDER BY o.organization_name", [$u['user_id']])->fetchAll();
}
page_header('Dashboard');
?>
<h1>Welcome, <?= e($u['full_name']) ?></h1>

<?php if ($role === ROLE_STUDENT): ?>
  <div class="stats">
    <div class="stat"><b><?= (int)($counts['Pending'] ?? 0) ?></b><span>Pending</span></div>
    <div class="stat"><b><?= (int)($counts['Approved'] ?? 0) ?></b><span>Approved</span></div>
    <div class="stat"><b><?= (int)($counts['Rejected'] ?? 0) ?></b><span>Rejected</span></div>
  </div>
  <section class="card">
    <h2>My organizations</h2>
    <?php if (!$memberships): ?><p class="muted">You are not a member of any organization yet. <a href="index.php">Browse organizations</a>.</p><?php endif; ?>
    <?php foreach ($memberships as $m): ?>
      <p><a href="org.php?id=<?= $m['organization_id'] ?>"><?= e($m['organization_name']) ?></a> <span class="muted small">· member since <?= fdate($m['date_joined']) ?></span></p>
    <?php endforeach; ?>
  </section>
  <a class="btn" href="my_applications.php">View my applications</a>
  <a class="btn ghost" href="index.php">Find organizations</a>

<?php elseif ($role === ROLE_ORG): ?>
  <p class="muted">Organization Administrator · <?= e($org['organization_name']) ?> <?= badge($org['status']) ?></p>
  <div class="stats">
    <a class="stat" href="org_applications.php?status=Pending"><b><?= $pending ?></b><span>Pending applications</span></a>
    <a class="stat" href="org_members.php"><b><?= $members ?></b><span>Active members</span></a>
    <a class="stat" href="org_posts.php"><b><?= $posts ?></b><span>Posts</span></a>
  </div>
  <section class="card">
    <h2>Application submission</h2>
    <p>Applications are currently <?= badge($org['submission_status']) ?>.</p>
    <form method="post" action="org_profile.php" <?= $org['submission_status'] === 'Open' ? 'data-confirm="Close applications? Students will not be able to apply until you open them again."' : '' ?>>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="set_submission">
      <input type="hidden" name="back" value="dashboard">
      <input type="hidden" name="value" value="<?= $org['submission_status'] === 'Open' ? 'Closed' : 'Open' ?>">
      <button class="btn <?= $org['submission_status'] === 'Open' ? 'danger' : 'ok' ?>">
        <?= $org['submission_status'] === 'Open' ? 'Close applications' : 'Open applications' ?>
      </button>
    </form>
  </section>
  <a class="btn ghost" href="org.php?id=<?= $oid ?>">View public profile</a>

<?php else: ?>
  <p class="muted">System Administrator · Office of Student Affairs</p>
  <div class="stats">
    <a class="stat" href="osa_orgs.php"><b><?= (int)$s['active_orgs'] ?></b><span>Active organizations</span></a>
    <a class="stat" href="osa_orgs.php?status=Inactive"><b><?= (int)$s['inactive_orgs'] ?></b><span>Inactive organizations</span></a>
    <a class="stat" href="osa_users.php?role=1"><b><?= (int)$s['students'] ?></b><span>Students</span></a>
    <a class="stat" href="osa_users.php?role=2"><b><?= (int)$s['org_admins'] ?></b><span>Org Admins</span></a>
    <div class="stat"><b><?= (int)$s['pending'] ?></b><span>Pending applications (all orgs)</span></div>
  </div>
  <a class="btn" href="osa_orgs.php">Manage organizations</a>
  <a class="btn ghost" href="osa_users.php">Manage user accounts</a>
<?php endif; ?>
<?php page_footer();
