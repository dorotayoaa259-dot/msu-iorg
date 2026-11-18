<?php
require 'inc.php';
[$u, $org] = require_org_admin();
$oid = (int)$org['organization_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = post('action');

    if ($action === 'set_submission') { // FR-032
        $val = post('value') === 'Closed' ? 'Closed' : 'Open';
        q('UPDATE organizations SET submission_status = ? WHERE organization_id = ?', [$val, $oid]);
        flash('success', $val === 'Open' ? 'Applications are now OPEN. Students can apply.'
                                         : 'Applications are now CLOSED. Pending applications can still be reviewed.');
        redirect(post('back') === 'dashboard' ? 'dashboard.php' : 'org_profile.php');
    }
    if ($action === 'add_officer' || $action === 'update_officer') {
        $name = post('officer_name'); $pos = post('position'); $ord = (int)post('display_order');
        if ($name === '' || $pos === '' || mb_strlen($name) > 120 || mb_strlen($pos) > 80)
            back_with('error', 'Officer name and position are required.', 'org_profile.php#officers');
        if ($action === 'add_officer')
            q('INSERT INTO officers (organization_id, officer_name, position, display_order) VALUES (?,?,?,?)', [$oid, $name, $pos, $ord]);
        else
            q('UPDATE officers SET officer_name = ?, position = ?, display_order = ? WHERE officer_id = ? AND organization_id = ?',
              [$name, $pos, $ord, (int)post('officer_id'), $oid]);
        back_with('success', 'Officer saved.', 'org_profile.php#officers');
    }
    if ($action === 'delete_officer') {
        q('DELETE FROM officers WHERE officer_id = ? AND organization_id = ?', [(int)post('officer_id'), $oid]);
        back_with('success', 'Officer removed.', 'org_profile.php#officers');
    }
    if ($action === 'save_profile') {
        foreach (['description', 'mission_vision', 'contact_details', 'membership_requirements'] as $k) $org[$k] = post($k);
        if ($org['description'] === '' || mb_strlen($org['description']) > 3000) $errors['description'] = 'A description is required (up to 3000 characters).';
        if (mb_strlen($org['mission_vision']) > 3000) $errors['mission_vision'] = 'Keep this under 3000 characters.';
        if (mb_strlen($org['contact_details']) > 255) $errors['contact_details'] = 'Keep this under 255 characters.';
        if (mb_strlen($org['membership_requirements']) > 3000) $errors['membership_requirements'] = 'Keep this under 3000 characters.';
        $newLogo = null;
        if (!$errors) { $newLogo = save_logo($_FILES['logo'] ?? null, $err); if ($err) $errors['logo'] = $err; }
        if (!$errors) {
            q('UPDATE organizations SET description = ?, mission_vision = ?, contact_details = ?, membership_requirements = ? WHERE organization_id = ?',
              [$org['description'], $org['mission_vision'], $org['contact_details'], $org['membership_requirements'], $oid]);
            if ($newLogo) {
                $old = q('SELECT logo_path FROM organizations WHERE organization_id = ?', [$oid])->fetchColumn();
                q('UPDATE organizations SET logo_path = ? WHERE organization_id = ?', [$newLogo, $oid]);
                if ($old && str_starts_with($old, 'uploads/') && is_file(__DIR__ . '/' . $old)) unlink(__DIR__ . '/' . $old);
            }
            back_with('success', 'Profile saved and published.', 'org_profile.php');
        }
    }
}
$officers = q('SELECT * FROM officers WHERE organization_id = ? ORDER BY display_order, officer_id', [$oid])->fetchAll();
page_header('Organization profile');
?>
<div class="card profile-head">
  <?= logo($org, 'logo lg') ?>
  <div class="grow">
    <h1><?= e($org['organization_name']) ?></h1>
    <span class="tag"><?= e($org['category_name']) ?></span> <?= badge($org['status']) ?>
    <p class="muted small">Name and category are managed by the OSA. <a href="org.php?id=<?= $oid ?>">View public profile</a></p>
  </div>
</div>

<section class="card">
  <h2>Application submission</h2>
  <p>Applications are currently <?= badge($org['submission_status']) ?>. Closing does not affect applications that are already pending.</p>
  <form method="post" <?= $org['submission_status'] === 'Open' ? 'data-confirm="Close applications? Students will not be able to apply until you open them again."' : '' ?>>
    <?= csrf_field() ?><input type="hidden" name="action" value="set_submission">
    <input type="hidden" name="value" value="<?= $org['submission_status'] === 'Open' ? 'Closed' : 'Open' ?>">
    <button class="btn <?= $org['submission_status'] === 'Open' ? 'danger' : 'ok' ?>"><?= $org['submission_status'] === 'Open' ? 'Close applications' : 'Open applications' ?></button>
  </form>
</section>

<section class="card">
  <h2>Profile details</h2>
  <?php if ($errors): ?><div class="alert error">Please fix the highlighted fields. Nothing was saved.</div><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_profile">
    <div class="field"><label for="description">Description <span class="req">*</span></label>
      <textarea id="description" name="description" maxlength="3000" required><?= e($org['description']) ?></textarea><?= ferr($errors, 'description') ?></div>
    <div class="field"><label for="mission_vision">Mission and vision</label>
      <textarea id="mission_vision" name="mission_vision" maxlength="3000"><?= e($org['mission_vision']) ?></textarea><?= ferr($errors, 'mission_vision') ?></div>
    <div class="field"><label for="membership_requirements">Membership requirements</label>
      <textarea id="membership_requirements" name="membership_requirements" maxlength="3000"><?= e($org['membership_requirements']) ?></textarea><?= ferr($errors, 'membership_requirements') ?></div>
    <?= field('contact_details', 'Contact details', $org, $errors, 'text', 'maxlength="255"') ?>
    <div class="field"><label for="logo">Logo (PNG, JPG, or WEBP, max 2 MB)</label>
      <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp"><?= ferr($errors, 'logo') ?></div>
    <button class="btn">Save profile</button>
  </form>
</section>

<section class="card" id="officers">
  <h2>Officers</h2>
  <?php foreach ($officers as $of): ?>
    <div class="officer-row">
      <form method="post" class="row-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="update_officer"><input type="hidden" name="officer_id" value="<?= $of['officer_id'] ?>">
        <input type="text" name="officer_name" value="<?= e($of['officer_name']) ?>" required maxlength="120" aria-label="Name">
        <input type="text" name="position" value="<?= e($of['position']) ?>" required maxlength="80" aria-label="Position">
        <input type="number" name="display_order" value="<?= (int)$of['display_order'] ?>" style="max-width:90px" aria-label="Order">
        <button class="btn small">Save</button>
      </form>
      <form method="post" data-confirm="Remove this officer?">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete_officer"><input type="hidden" name="officer_id" value="<?= $of['officer_id'] ?>">
        <button class="btn small danger">Remove</button>
      </form>
    </div>
  <?php endforeach; ?>
  <h3>Add officer</h3>
  <form method="post" class="row-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_officer">
    <input type="text" name="officer_name" placeholder="Name" required maxlength="120">
    <input type="text" name="position" placeholder="Position (e.g., President)" required maxlength="80">
    <input type="number" name="display_order" value="<?= count($officers) + 1 ?>" style="max-width:90px" aria-label="Order">
    <button class="btn small">Add</button>
  </form>
</section>
<?php page_footer();
