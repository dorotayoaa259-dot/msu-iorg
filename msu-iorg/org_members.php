<?php
require 'inc.php';
[$u, $org] = require_org_admin();
$oid = (int)$org['organization_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $n = q("UPDATE members SET status = 'Removed', date_removed = NOW() WHERE member_id = ? AND organization_id = ? AND status = 'Active'",
           [(int)post('member_id'), $oid])->rowCount();
    back_with($n ? 'success' : 'error', $n ? 'The member was removed. The record is kept for history.' : 'Member not found.', 'org_members.php');
}

page_header('Members');

if (isset($_GET['view'])):
    $m = q('SELECT m.*, u.full_name, u.student_id, u.college, u.email, a.year_level, a.program, a.contact_number
            FROM members m JOIN users u ON u.user_id = m.user_id JOIN membership_applications a ON a.application_id = m.application_id
            WHERE m.member_id = ? AND m.organization_id = ?', [(int)$_GET['view'], $oid])->fetch();
    if (!$m): ?><div class="card"><p>Member not found.</p><a href="org_members.php">Back</a></div><?php
    else: ?>
  <a href="org_members.php">← All members</a>
  <div class="card">
    <h1><?= e($m['full_name']) ?> <?= badge($m['status']) ?></h1>
    <dl class="details">
      <dt>Student ID</dt><dd><?= e($m['student_id']) ?></dd>
      <dt>College</dt><dd><?= e($m['college']) ?></dd>
      <dt>Program</dt><dd><?= e($m['program']) ?> · <?= e($m['year_level']) ?></dd>
      <dt>Email</dt><dd><?= e($m['email']) ?></dd>
      <dt>Contact number</dt><dd><?= e($m['contact_number']) ?></dd>
      <dt>Date joined</dt><dd><?= fdate($m['date_joined']) ?></dd>
    </dl>
    <?php if ($m['status'] === 'Active'): ?>
      <form method="post" data-confirm="Remove this member? They will disappear from the active list.">
        <?= csrf_field() ?><input type="hidden" name="member_id" value="<?= $m['member_id'] ?>">
        <button class="btn danger">Remove member</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif;
else:
    $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
    $where = "m.organization_id = ? AND m.status = 'Active'";
    $params = [$oid];
    if ($q !== '') { $where .= ' AND (u.full_name LIKE ? OR u.student_id LIKE ?)'; $params[] = like($q); $params[] = like($q); }
    $total = (int)q("SELECT COUNT(*) FROM members m JOIN users u ON u.user_id = m.user_id WHERE $where", $params)->fetchColumn();
    [$page, $pages, $offset] = paginate($total);
    $list = q("SELECT m.*, u.full_name, u.student_id, u.college FROM members m JOIN users u ON u.user_id = m.user_id
               WHERE $where ORDER BY u.full_name LIMIT " . PER_PAGE . " OFFSET $offset", $params)->fetchAll();
?>
  <h1>Members (<?= $total ?>)</h1>
  <form class="filters" method="get">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name or student ID">
    <button class="btn">Search</button>
    <?php if ($q !== ''): ?><a class="btn ghost" href="org_members.php">Clear</a><?php endif; ?>
  </form>
  <?php if (!$list): ?>
    <div class="empty"><?= $q !== '' ? 'No members match your search.' : 'Your organization has no members yet.' ?></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>Name</th><th>Student ID</th><th>College</th><th>Date joined</th><th></th></tr>
      <?php foreach ($list as $m): ?>
        <tr><td><?= e($m['full_name']) ?></td><td><?= e($m['student_id']) ?></td><td><?= e($m['college']) ?></td>
          <td><?= fdate($m['date_joined']) ?></td><td><a class="btn small" href="?view=<?= $m['member_id'] ?>">View</a></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?= pager($page, $pages) ?>
  <?php endif;
endif;
page_footer();
