<?php
require 'inc.php';
[$u, $org] = require_org_admin();
$oid = (int)$org['organization_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $appId = (int)post('id');
    $decision = post('decision');
    $remark = mb_substr(post('remark'), 0, 500);
    if (!in_array($decision, ['Approved', 'Rejected'], true)) back_with('error', 'Choose Approve or Reject.', "org_applications.php?view=$appId");

    $pdo = db();
    try {
        $pdo->beginTransaction(); // decision + membership + notification: all or nothing (FR-021, NFR-004.2)
        $app = q('SELECT * FROM membership_applications WHERE application_id = ? AND organization_id = ? FOR UPDATE', [$appId, $oid])->fetch();
        if (!$app) { $pdo->rollBack(); deny('That application does not belong to your organization.'); }
        if ($app['status'] !== 'Pending') { $pdo->rollBack(); back_with('error', 'This application has already been decided and cannot be changed.', "org_applications.php?view=$appId"); }

        q('UPDATE membership_applications SET status = ?, reviewed_by = ?, remark = ?, date_reviewed = NOW() WHERE application_id = ?',
          [$decision, $u['user_id'], $remark !== '' ? $remark : null, $appId]);
        if ($decision === 'Approved') {
            $already = q("SELECT 1 FROM members WHERE user_id = ? AND organization_id = ? AND status = 'Active'", [$app['student_user_id'], $oid])->fetchColumn();
            if (!$already) q("INSERT INTO members (user_id, organization_id, application_id, status, date_joined) VALUES (?,?,?,'Active',NOW())",
                             [$app['student_user_id'], $oid, $appId]);
        }
        notify((int)$app['student_user_id'], "Your application to {$org['organization_name']} was " . strtolower($decision) . '.', 'my_applications.php'); // FR-020
        $pdo->commit();
        flash('success', $decision === 'Approved' ? 'Application approved. The student was added to your members.' : 'Application rejected.');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log((string)$ex);
        flash('error', 'The decision could not be saved. Nothing was changed. Please try again.');
    }
    redirect("org_applications.php?view=$appId");
}

page_header('Applications');

if (isset($_GET['view'])):
    $a = q('SELECT a.*, u.full_name, u.student_id, u.college, u.email, r.full_name AS reviewer FROM membership_applications a
            JOIN users u ON u.user_id = a.student_user_id LEFT JOIN users r ON r.user_id = a.reviewed_by
            WHERE a.application_id = ? AND a.organization_id = ?', [(int)$_GET['view'], $oid])->fetch();
    if (!$a): ?><div class="card"><p>Application not found in your organization.</p><a href="org_applications.php">Back</a></div><?php
    else: ?>
  <a href="org_applications.php">← All applications</a>
  <div class="card">
    <h1><?= e($a['full_name']) ?> <?= badge($a['status']) ?></h1>
    <dl class="details">
      <dt>Student ID</dt><dd><?= e($a['student_id']) ?></dd>
      <dt>College</dt><dd><?= e($a['college']) ?></dd>
      <dt>Email</dt><dd><?= e($a['email']) ?></dd>
      <dt>Year level</dt><dd><?= e($a['year_level']) ?></dd>
      <dt>Program</dt><dd><?= e($a['program']) ?></dd>
      <dt>Contact number</dt><dd><?= e($a['contact_number']) ?></dd>
      <dt>Reason for joining</dt><dd><?= nl2br(e($a['reason_for_joining'])) ?></dd>
      <dt>Submitted</dt><dd><?= fdate($a['date_submitted'], true) ?></dd>
      <?php if ($a['status'] !== 'Pending'): ?>
        <dt>Reviewed</dt><dd><?= fdate($a['date_reviewed'], true) ?> by <?= e($a['reviewer']) ?></dd>
        <dt>Remark</dt><dd><?= $a['remark'] ? e($a['remark']) : '—' ?></dd>
      <?php endif; ?>
    </dl>
    <?php if ($a['status'] === 'Pending'): ?>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $a['application_id'] ?>">
        <div class="field"><label for="remark">Remark (optional)</label><textarea id="remark" name="remark" maxlength="500"></textarea></div>
        <button class="btn ok" name="decision" value="Approved">Approve</button>
        <button class="btn danger" name="decision" value="Rejected">Reject</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif;
else:
    $status = in_array($_GET['status'] ?? '', ['Pending', 'Approved', 'Rejected'], true) ? $_GET['status'] : '';
    $where = 'a.organization_id = ?' . ($status ? ' AND a.status = ?' : '');
    $params = $status ? [$oid, $status] : [$oid];
    $total = (int)q("SELECT COUNT(*) FROM membership_applications a WHERE $where", $params)->fetchColumn();
    [$page, $pages, $offset] = paginate($total);
    $apps = q("SELECT a.*, u.full_name, u.student_id FROM membership_applications a JOIN users u ON u.user_id = a.student_user_id
               WHERE $where ORDER BY (a.status = 'Pending') DESC, a.date_submitted DESC LIMIT " . PER_PAGE . " OFFSET $offset", $params)->fetchAll();
?>
  <h1>Membership applications</h1>
  <div class="filters">
    <?php foreach (['' => 'All', 'Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected'] as $k => $label): ?>
      <a class="btn small <?= $status === $k ? '' : 'ghost' ?>" href="?status=<?= $k ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>
  <?php if (!$apps): ?>
    <div class="empty">There are no applications to show.</div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <tr><th>Applicant</th><th>Student ID</th><th>Submitted</th><th>Status</th><th></th></tr>
      <?php foreach ($apps as $a): ?>
        <tr><td><?= e($a['full_name']) ?></td><td><?= e($a['student_id']) ?></td><td><?= fdate($a['date_submitted']) ?></td>
          <td><?= badge($a['status']) ?></td><td><a class="btn small" href="?view=<?= $a['application_id'] ?>">View</a></td></tr>
      <?php endforeach; ?>
    </table></div>
    <?= pager($page, $pages) ?>
  <?php endif;
endif;
page_footer();
