<?php
require 'inc.php';
$type = in_array($_GET['type'] ?? '', ['Announcement', 'upcoming'], true) ? $_GET['type'] : '';
$orgF = (int)($_GET['org'] ?? 0);

$where = ["o.status = 'Active'"];
$params = [];
if ($orgF) { $where[] = 'a.organization_id = ?'; $params[] = $orgF; }
if ($type === 'Announcement') $where[] = "a.post_type = 'Announcement'";
if ($type === 'upcoming') $where[] = "a.post_type = 'Event' AND a.event_date >= NOW()";
$w = implode(' AND ', $where);
$order = $type === 'upcoming' ? 'a.event_date ASC' : 'a.date_posted DESC';

$total = (int)q("SELECT COUNT(*) FROM announcements a JOIN organizations o ON o.organization_id = a.organization_id WHERE $w", $params)->fetchColumn();
[$page, $pages, $offset] = paginate($total);
$posts = q("SELECT a.*, o.organization_name FROM announcements a JOIN organizations o ON o.organization_id = a.organization_id
            WHERE $w ORDER BY $order LIMIT " . PER_PAGE . " OFFSET $offset", $params)->fetchAll();
$base = $orgF ? "org=$orgF&" : '';

page_header('Announcements');
?>
<h1>Announcements and events</h1>
<div class="filters">
  <a class="btn <?= $type === '' ? '' : 'ghost' ?>" href="?<?= $base ?>">All posts</a>
  <a class="btn <?= $type === 'Announcement' ? '' : 'ghost' ?>" href="?<?= $base ?>type=Announcement">Announcements</a>
  <a class="btn <?= $type === 'upcoming' ? '' : 'ghost' ?>" href="?<?= $base ?>type=upcoming">Upcoming events</a>
  <?php if ($orgF): ?><a class="btn ghost" href="announcements.php">All organizations</a><?php endif; ?>
</div>
<div class="card">
  <?php if (!$posts): ?><p class="muted">There are no posts to show yet.</p><?php endif; ?>
  <?php foreach ($posts as $p) echo post_html($p, true); ?>
</div>
<?= pager($page, $pages) ?>
<?php page_footer();
