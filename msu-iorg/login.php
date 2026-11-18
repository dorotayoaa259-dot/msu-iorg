<?php
require 'inc.php';
if (user()) redirect('dashboard.php');
$email = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(post('email'));
    $pw = (string)($_POST['password'] ?? '');
    $row = $email === '' ? false : q('SELECT *, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked
                                       FROM users WHERE email = ?', [$email])->fetch();

    if ($email === '' || $pw === '') {
        $error = 'Enter your email address and password.';
    } elseif ($row && $row['is_locked']) {
        $error = 'Too many failed attempts. Please wait 5 minutes and try again.'; // NFR-002.6
    } elseif (!$row || !password_verify($pw, $row['password_hash'])) {
        if ($row) {
            $fails = (int)$row['failed_logins'] + 1;
            if ($fails >= 5) q('UPDATE users SET failed_logins = 0, locked_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE) WHERE user_id = ?', [$row['user_id']]);
            else q('UPDATE users SET failed_logins = ? WHERE user_id = ?', [$fails, $row['user_id']]);
        }
        $error = 'Incorrect email or password.'; // generic message (NFR-002.6)
    } elseif ($row['status'] !== 'Active') {
        $error = 'This account has been deactivated. Please contact the Office of Student Affairs.';
    } else {
        q('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE user_id = ?', [$row['user_id']]);
        session_regenerate_id(true); // NFR-002.5
        $_SESSION['uid'] = (int)$row['user_id'];
        $_SESSION['last'] = time();
        $to = (string)($_SESSION['after_login'] ?? '');
        unset($_SESSION['after_login']);
        redirect(preg_match('#^/[^/\\\\]#', $to) ? $to : 'dashboard.php'); // FR-011: return to the form after login
    }
}
page_header('Log in');
?>
<div class="card auth">
  <h1>Log in</h1>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <?= field('email', 'Email address', ['email' => $email], [], 'email') ?>
    <?= field('password', 'Password', [], [], 'password') ?>
    <button class="btn">Log in</button>
  </form>
  <p class="small">No account yet? <a href="register.php">Register as a student</a></p>
</div>
<?php page_footer();
