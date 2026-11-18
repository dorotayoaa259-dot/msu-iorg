<?php
require 'inc.php';

$u = require_role(ROLE_STUDENT);
$total = (int)q('SELECT COUNT(*) FROM membership_applications WHERE student_user_id = ?', [$u['user_id']])->fetchColumn();
[$page, $pages, $offset] = paginate($total);
$apps = q("SELECT a.*, o.organization_name FROM membership_applications a
           JOIN organizations o ON o.organization_id = a.organization_id
           WHERE a.student_user_id = ? ORDER BY a.date_submitted DESC LIMIT " . PER_PAGE . " OFFSET $offset", [$u['user_id']])->fetchAll();
page_header('My Applications');
?>
<h1>My applications</h1>
<?php if (!$apps): ?>
  <div class="empty">You have not applied to any organization yet. <a href="index.php">Browse organizations</a></div>
<?php else: ?>
  <div class="table-wrap"><table>
    <tr><th>Organization</th><th>Date submitted</th><th>Status</th><th>Remark</th></tr>
    <?php foreach ($apps as $a): ?>
      <tr>
        <td><a href="org.php?id=<?= $a['organization_id'] ?>"><?= e($a['organization_name']) ?></a></td>
        <td><?= fdate($a['date_submitted'], true) ?></td>
        <td><?= badge($a['status']) ?><?php if ($a['date_reviewed']): ?><br><span class="muted small"><?= fdate($a['date_reviewed']) ?></span><?php endif; ?></td>
        <td><?= $a['remark'] ? e($a['remark']) : '<span class="muted">—</span>' ?></td>
      </tr>
    <?php endforeach; ?>
  </table></div>
  <?= pager($page, $pages) ?>
<?php endif; ?>
<?php page_footer();
