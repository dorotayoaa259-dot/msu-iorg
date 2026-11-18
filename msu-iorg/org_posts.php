<?php
require 'inc.php';
[$u, $org] = require_org_admin();
$oid = (int)$org['organization_id'];
$errors = [];
$p = ['announcement_id' => 0, 'post_type' => 'Announcement', 'title' => '', 'details' => '', 'event_date' => '', 'venue' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)post('announcement_id');
    if ($id && !q('SELECT 1 FROM announcements WHERE announcement_id = ? AND organization_id = ?', [$id, $oid])->fetchColumn())
        deny('That post does not belong to your organization.');
    if (post('action') === 'delete') {
        q('DELETE FROM announcements WHERE announcement_id = ? AND organization_id = ?', [$id, $oid]);
        back_with('success', 'The post was deleted from all pages.', 'org_posts.php');
    }
    foreach ($p as $k => $_) $p[$k] = post($k);
    $p['announcement_id'] = $id;
    if (!in_array($p['post_type'], ['Announcement', 'Event'], true)) $errors['post_type'] = 'Choose a post type.';
    if ($p['title'] === '' || mb_strlen($p['title']) > 150) $errors['title'] = 'Enter a title (up to 150 characters).';
    if ($p['details'] === '' || mb_strlen($p['details']) > 5000) $errors['details'] = 'Enter the details (up to 5000 characters).';
    $eventDate = null; $venue = null;
    if ($p['post_type'] === 'Event') { // BR-12
        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $p['event_date']);
        if (!$dt) $errors['event_date'] = 'Enter the event date and time.'; else $eventDate = $dt->format('Y-m-d H:i:s');
        if ($p['venue'] === '' || mb_strlen($p['venue']) > 150) $errors['venue'] = 'Enter the venue.'; else $venue = $p['venue'];
    }
    if (!$errors) {
        if ($id) {
            q('UPDATE announcements SET post_type = ?, title = ?, details = ?, event_date = ?, venue = ? WHERE announcement_id = ? AND organization_id = ?',
              [$p['post_type'], $p['title'], $p['details'], $eventDate, $venue, $id, $oid]);
        } else {
            q('INSERT INTO announcements (organization_id, posted_by, post_type, title, details, event_date, venue) VALUES (?,?,?,?,?,?,?)',
              [$oid, $u['user_id'], $p['post_type'], $p['title'], $p['details'], $eventDate, $venue]);
        }
        back_with('success', $id ? 'Post updated.' : 'Post published.', 'org_posts.php');
    }
} elseif (isset($_GET['edit'])) {
    $row = q('SELECT * FROM announcements WHERE announcement_id = ? AND organization_id = ?', [(int)$_GET['edit'], $oid])->fetch();
    if (!$row) not_found('That post was not found in your organization.');
    $p = $row;
    $p['event_date'] = $row['event_date'] ? date('Y-m-d\TH:i', strtotime($row['event_date'])) : '';
}

$total = (int)q('SELECT COUNT(*) FROM announcements WHERE organization_id = ?', [$oid])->fetchColumn();
[$page, $pages, $offset] = paginate($total);
$posts = q('SELECT * FROM announcements WHERE organization_id = ? ORDER BY date_posted DESC LIMIT ' . PER_PAGE . " OFFSET $offset", [$oid])->fetchAll();
page_header('Posts');
?>
<h1>Announcements and events</h1>
<section class="card">
  <h2><?= $p['announcement_id'] ? 'Edit post' : 'New post' ?></h2>
  <?php if ($errors): ?><div class="alert error">Please fix the highlighted fields. The post was not saved.</div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="announcement_id" value="<?= (int)$p['announcement_id'] ?>">
    <div class="field"><label for="post_type">Type <span class="req">*</span></label>
      <select id="post_type" name="post_type">
        <option <?= $p['post_type'] === 'Announcement' ? 'selected' : '' ?>>Announcement</option>
        <option <?= $p['post_type'] === 'Event' ? 'selected' : '' ?>>Event</option>
      </select><?= ferr($errors, 'post_type') ?></div>
    <?= field('title', 'Title', $p, $errors, 'text', 'required maxlength="150"') ?>
    <div class="field"><label for="details">Details <span class="req">*</span></label>
      <textarea id="details" name="details" maxlength="5000" required><?= e($p['details']) ?></textarea><?= ferr($errors, 'details') ?></div>
    <div data-event-fields>
      <?= field('event_date', 'Event date and time', $p, $errors, 'datetime-local', '') ?>
      <?= field('venue', 'Venue', $p, $errors, 'text', 'maxlength="150"') ?>
    </div>
    <button class="btn"><?= $p['announcement_id'] ? 'Save changes' : 'Publish' ?></button>
    <?php if ($p['announcement_id']): ?><a class="btn ghost" href="org_posts.php">Cancel</a><?php endif; ?>
  </form>
</section>

<section class="card">
  <h2>Your posts</h2>
  <?php if (!$posts): ?><p class="muted">No posts yet.</p><?php endif; ?>
  <?php foreach ($posts as $post): ?>
    <?= post_html($post) ?>
    <div class="row-form" style="margin-bottom:10px">
      <a class="btn small ghost" href="org_posts.php?edit=<?= $post['announcement_id'] ?>">Edit</a>
      <form method="post" data-confirm="Delete this post? It will be removed from all pages.">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="announcement_id" value="<?= $post['announcement_id'] ?>">
        <button class="btn small danger">Delete</button>
      </form>
    </div>
  <?php endforeach; ?>
  <?= pager($page, $pages) ?>
</section>
<?php page_footer();
