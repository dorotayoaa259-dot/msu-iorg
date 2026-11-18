<?php
require 'inc.php';
if (user()) redirect('dashboard.php');
$v = ['full_name' => '', 'student_id' => '', 'college' => '', 'email' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($v as $k => $_) $v[$k] = post($k);
    $v['email'] = strtolower($v['email']);
    $pw = (s
    tring)($_POST['password'] ?? '');
    $pc = (string)($_POST['password_confirm'] ?? '');

    if ($v['full_name'] === '' || mb_strlen($v['full_name']) > 120) $errors['full_name'] = 'Enter your full name (up to 120 characters).';
    if (!preg_match('/^[A-Za-z0-9-]{4,20}$/', $v['student_id'])) $errors['student_id'] = 'Enter a valid student ID (4–20 letters, numbers, or dashes).';
    if ($v['college'] === '' || mb_strlen($v['college']) > 120) $errors['college'] = 'Enter your college.';
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || strlen($v['email']) > 150) $errors['email'] = 'Enter a valid email address.';
    if (strlen($pw) < 8 || strlen($pw) > 72) $errors['password'] = 'Password must be 8 to 72 characters.';
    elseif ($pw !== $pc) $errors['password_confirm'] = 'Passwords do not match.';

    // FR-002: duplicate prevention, with a message naming the field already in use
    if (!isset($errors['student_id']) && q('SELECT 1 FROM users WHERE student_id = ?', [$v['student_id']])->fetchColumn())
        $errors['student_id'] = 'This student ID is already registered.';
    if (!isset($errors['email']) && q('SELECT 1 FROM users WHERE email = ?', [$v['email']])->fetchColumn())
        $errors['email'] = 'This email address is already registered.';

    if (!$errors) {
        q("INSERT INTO users (role_id, full_name, student_id, college, email, password_hash, status) VALUES (?,?,?,?,?,?,'Active')",
          [ROLE_STUDENT, $v['full_name'], $v['student_id'], $v['college'], $v['email'], password_hash($pw, PASSWORD_DEFAULT)]);
        back_with('success', 'Registration successful. You can now log in.', 'login.php');
    }
}
page_header('Register');
?>
<div class="card auth">
  <h1>Create a student account</h1>
  <?php if ($errors): ?><div class="alert error">Please fix the highlighted fields.</div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <?= field('full_name', 'Full name', $v, $errors, 'text', 'required maxlength="120"') ?>
    <?= field('student_id', 'Student ID', $v, $errors, 'text', 'required maxlength="20"') ?>
    <?= field('college', 'College', $v, $errors, 'text', 'required maxlength="120" placeholder="e.g., College of Information and Computing Sciences"') ?>
    <?= field('email', 'Email address', $v, $errors, 'email', 'required maxlength="150"') ?>
    <?= field('password', 'Password (at least 8 characters)', $v, $errors, 'password', 'required minlength="8" maxlength="72"') ?>
    <?= field('password_confirm', 'Confirm password', $v, $errors, 'password') ?>
    <button class="btn">Register</button>
  </form>
  <p class="small">Already have an account? <a href="login.php">Log in</a></p>
</div>
<?php page_footer();
