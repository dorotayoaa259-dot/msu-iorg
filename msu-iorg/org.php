<?php
require 'inc.php';
$id = (int)($_GET['id'] ?? 0);
$org = q("SELECT o.*, c.category_name FROM organizations o JOIN categories c ON c.category_id = o.category_id
          WHERE o.organization_id = ? AND o.status = 'Active'", [$id])->fetch();
if (!$org) not_found('This organization was not found or is no longer active.');

$officers = q('SELECT * FROM officers WHERE organization_id = ? ORDER BY display_order, officer_id', [$id])->fetchAll();
$posts = q('SELECT * FROM announcements WHERE organization_id = ? ORDER BY date_posted DESC LIMIT 5', [$id])->fetchAll();
$u = user();
$canApply = !$u || (int)$u['role_id'] === ROLE_STUDENT;

page_header($org['organization_name']);
?>
<div class="card profile-head">
  <?= logo($org, 'logo lg') ?>
  <div class="grow">
    <h1><?= e($org['organization_name']) ?></h1>
    <span class="tag"><?= e($org['category_name']) ?></span>
    <span class="badge b-<?= strtolower($org['submission_status']) ?>">Applications <?= e($org['submission_status']) ?></span>
  </div>
  <div class="apply-box">
    <?php if ($org['submission_status'] === 'Open' && $canApply): ?>
      <a class="btn" href="apply.php?org=<?= $id ?>">Apply</a>
    <?php elseif ($org['submission_status'] === 'Closed'): ?>
      <button class="btn" disabled>Apply</button>
      <p class="muted small">Not accepting applications</p>
    <?php endif; ?>
  </div>
</div>

<div class="cols">
  <div>
    <section class="card">
      <h2>About</h2>
      <p><?= nl2br(e($org['description'])) ?></p>
      <?php if ($org['mission_vision']): ?><h3>Mission and vision</h3><p><?= nl2br(e($org['mission_vision'])) ?></p><?php endif; ?>
    </section>
    <section class="card">
      <h2>Membership requirements</h2>
      <p><?= $org['membership_requirements'] ? nl2br(e($org['membership_requirements'])) : '<span class="muted">No requirements listed.</span>' ?></p>
    </section>
    <section class="card">
      <h2>Recent announcements and events</h2>
      <?php if (!$posts): ?><p class="muted">No announcements yet.</p><?php endif; ?>
      <?php foreach ($posts as $p) echo post_html($p); ?>
      <?php if ($posts): ?><a href="announcements.php?org=<?= $id ?>">See all posts from this organization →</a><?php endif; ?>
    </section>
  </div>
  <aside>
    <section class="card">
      <h2>Officers</h2>
      <?php if (!$officers): ?><p class="muted">No officers listed.</p><?php endif; ?>
      <?php foreach ($officers as $of): ?>
        <p><strong><?= e($of['officer_name']) ?></strong><br><span class="muted"><?= e($of['position']) ?></span></p>
      <?php endforeach; ?>
    </section>
    <section class="card">
      <h2>Contact</h2>
      <p><?= $org['contact_details'] ? nl2br(e($org['contact_details'])) : '<span class="muted">No contact details listed.</span>' ?></p>
    </section>
  </aside>
</div>
<?php page_footer();
