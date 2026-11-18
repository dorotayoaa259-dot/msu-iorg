<?php
require 'inc.php';
$exists = (int)q('SELECT COUNT(*) FROM users WHERE role_id = ?', [ROLE_OSA])->fetchColumn();
$v = ['full_name' => '', 'email' => ''];
$errors = [];
if (!$exists && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $v = ['full_name' => post('full_name'), 'email' => strtolower(post('email'))];
    $pw = $_POST['password'] ?? '';
    if ($v['full_name'] === '') $errors['full_name'] = 'Enter a name.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (strlen($pw) < 8 || strlen($pw) > 72) $errors['password'] = 'Password must be 8 to 72 characters.';
    elseif ($pw !== ($_POST['password_confirm'] ?? '')) $errors['password_confirm'] = 'Passwords do not match.';
    if (!$errors) {
        q("INSERT INTO users (role_id, full_name, college, email, password_hash) VALUES (?,?,?,?,?)",
          [ROLE_OSA, $v['full_name'], 'Office of Student Affairs', $v['email'], password_hash($pw, PASSWORD_DEFAULT)]);
        back_with('success', 'OSA Admin account created. Log in, then DELETE setup.php from the server.', 'login.php');
    }
}
page_header('Setup');
?>
<div class="card auth">
<?php if ($exists): ?>
  <h1>Setup is already done</h1>
  <p>An OSA Admin account already exists. Delete <code>setup.php</code> from the server now.</p>
<?php else: ?>
  <h1>Create the first OSA Admin</h1>
  <form method="post">
    <?= csrf_field() ?>
    <?= field('full_name', 'Full name', $v, $errors) ?>
    <?= field('email', 'Email address', $v, $errors, 'email') ?>
    <?= field('password', 'Password (at least 8 characters)', $v, $errors, 'password', 'required minlength="8"') ?>
    <?= field('password_confirm', 'Confirm password', $v, $errors, 'password') ?>
    <button class="btn">Create OSA Admin</button>
  </form>
<?php endif; ?>
</div>
<?php page_footer();
