<?php
require 'inc.php';
$u = require_role(ROLE_STUDENT);
$oid = (int)($_GET['org'] ?? $_POST['org'] ?? 0);
$years = ['1st Year', '2nd Year', '3rd Year', '4th Year', '5th Year'];

function block_reason(array $u, $org): ?string {
    if (!$org || $org['status'] !== 'Active') return 'This organization was not found or is no longer active.';
    if ($org['submission_status'] !== 'Open') return 'This organization is not accepting applications right now.';
    if (q("SELECT 1 FROM membership_applications WHERE student_user_id = ? AND organization_id = ? AND status = 'Pending'",
          [$u['user_id'], $org['organization_id']])->fetchColumn())
        return 'You already have a pending application to this organization. You can follow it in My Applications.';
    if (q("SELECT 1 FROM members WHERE user_id = ? AND organization_id = ? AND status = 'Active'",
          [$u['user_id'], $org['organization_id']])->fetchColumn())
        return 'You are already an active member of this organization.';
    return null;
}

$org = q('SELECT * FROM organizations WHERE organization_id = ?', [$oid])->fetch();
$v = ['year_level' => '', 'program' => '', 'contact_number' => '', 'reason_for_joining' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Checked again on submit, so a form opened before the status changed is still refused (FR-012)
    if ($reason = block_reason($u, $org)) back_with('error', $reason, $org ? "org.php?id=$oid" : 'index.php');

    foreach ($v as $k => $_) $v[$k] = post($k);
    $v['contact_number'] = preg_replace('/[\s-]/', '', $v['contact_number']);
    if (!in_array($v['year_level'], $years, true)) $errors['year_level'] = 'Choose your year level.';
    if ($v['program'] === '' || mb_strlen($v['program']) > 100) $errors['program'] = 'Enter your program (up to 100 characters).';
    if (!preg_match('/^(09\d{9}|\+639\d{9})$/', $v['contact_number'])) $errors['contact_number'] = 'Enter a valid mobile number, e.g., 09171234567.';
    if ($v['reason_for_joining'] === '' || mb_strlen($v['reason_for_joining']) > 1000) $errors['reason_for_joining'] = 'Tell us why you want to join (up to 1000 characters).';

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        q('INSERT INTO membership_applications (student_user_id, organization_id, year_level, program, contact_number, reason_for_joining, status)
           VALUES (?,?,?,?,?,?,\'Pending\')',
          [$u['user_id'], $oid, $v['year_level'], $v['program'], $v['contact_number'], $v['reason_for_joining']]);
        $appId = (int)$pdo->lastInsertId();
        $admins = q("SELECT user_id FROM users WHERE role_id = ? AND organization_id = ? AND status = 'Active'", [ROLE_ORG, $oid])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $adminId) notify((int)$adminId, "New membership application from {$u['full_name']}.", "org_applications.php?view=$appId"); // FR-013
        $pdo->commit();
        back_with('success', "Your application to {$org['organization_name']} was submitted. Its status is Pending.", 'my_applications.php');
    }
}

$reason = block_reason($u, $org);
page_header('Apply');
if ($reason): ?>
  <div class="card"><h1>Cannot apply</h1><div class="alert error"><?= e($reason) ?></div>
  <a class="btn" href="<?= $org ? 'org.php?id=' . $oid : 'index.php' ?>">Back</a></div>
<?php page_footer(); exit; endif; ?>

<div class="card" style="max-width:720px">
  <h1>Apply to <?= e($org['organization_name']) ?></h1>
  <?php if ($errors): ?><div class="alert error">Please fix the highlighted fields.</div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="org" value="<?= $oid ?>">
    <h3>Your account details</h3>
    <dl class="details">
      <dt>Name</dt><dd><?= e($u['full_name']) ?></dd>
      <dt>Student ID</dt><dd><?= e($u['student_id']) ?></dd>
      <dt>College</dt><dd><?= e($u['college']) ?></dd>
      <dt>Email</dt><dd><?= e($u['email']) ?></dd>
    </dl>
    <h3>Application details</h3>
    <div class="field"><label for="year_level">Year level <span class="req">*</span></label>
      <select id="year_level" name="year_level" required><option value="">Choose…</option>
        <?php foreach ($years as $y): ?><option <?= $v['year_level'] === $y ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?>
      </select><?= ferr($errors, 'year_level') ?></div>
    <?= field('program', 'Program', $v, $errors, 'text', 'required maxlength="100" placeholder="e.g., BS Information Technology"') ?>
    <?= field('contact_number', 'Contact number', $v, $errors, 'text', 'required maxlength="16" placeholder="09XXXXXXXXX"') ?>
    <div class="field"><label for="reason_for_joining">Reason for joining <span class="req">*</span></label>
      <textarea id="reason_for_joining" name="reason_for_joining" maxlength="1000" required><?= e($v['reason_for_joining']) ?></textarea>
      <?= ferr($errors, 'reason_for_joining') ?></div>
    <button class="btn">Submit application</button>
    <a class="btn ghost" href="org.php?id=<?= $oid ?>">Cancel</a>
  </form>
</div>
<?php page_footer();
