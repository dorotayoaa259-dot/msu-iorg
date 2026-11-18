<?php
require 'inc.php';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (post('action') === 'read_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$u['user_id']]);
        back_with('success', 'All notifications marked as read.', 'notifications.php');
    }
    $n = q('SELECT * FROM notifications WHERE notification_id = ? AND user_id = ?', [(int)post('id'), $u['user_id']])->fetch();
    if (!$n) redirect('notifications.php');
    q('UPDATE notifications SET is_read = 1 WHERE notification_id = ?', [$n['notification_id']]);
    $safe = preg_match('#^[a-z_]+\.php(\?[A-Za-z0-9_=&%-]*)?$#', $n['link']); // only internal links
    redirect($safe ? $n['link'] : 'notifications.php');
}

$total = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$u['user_id']])->fetchColumn();
[$page, $pages, $offset] = paginate($total);
$list = q('SELECT * FROM notifications WHERE user_id = ? ORDER BY date_created DESC, notification_id DESC LIMIT ' . PER_PAGE . " OFFSET $offset", [$u['user_id']])->fetchAll();
page_header('Notifications');
?>
<h1>Notifications</h1>
<?php if (!$list): ?>
  <div class="empty">You have no notifications.</div>
<?php else: ?>
  <form method="post" style="margin-bottom:12px"><?= csrf_field() ?><input type="hidden" name="action" value="read_all">
    <button class="btn ghost small">Mark all as read</button></form>
  <div class="card" style="padding:0">
    <?php foreach ($list as $n): ?>
      <div class="notif <?= $n['is_read'] ? '' : 'unread' ?>">
        <div><?= e($n['message']) ?><br><span class="muted small"><?= fdate($n['date_created'], true) ?></span></div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $n['notification_id'] ?>">
          <button class="btn small">Open</button></form>
      </div>
    <?php endforeach; ?>
  </div>
  <?= pager($page, $pages) ?>
<?php endif; ?>
<?php page_footer();
