<?php
// inc.php: loaded first by every page.
// Contains the configuration, database connection, session handling, security helpers, and page layout.
declare(strict_types=1);
require __DIR__ . '/config.php';
date_default_timezone_set(APP_TIMEZONE);

const ROLE_STUDENT = 1;
const ROLE_ORG = 2;
const ROLE_OSA = 3;

// ---------- Session (NFR-002.5) ----------
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

// ---------- Security headers ----------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store, no-cache, must-revalidate'); // Back button cannot restore pages after logout (FR-005)

// ---------- Errors: logged on the server, friendly message for users (NFR-004.4) ----------
ini_set('display_errors', APP_DEBUG ? '1' : '0');
set_exception_handler(function (Throwable $ex): void {
    error_log((string)$ex);
    http_response_code(500);
    echo APP_DEBUG ? '<pre>' . htmlspecialchars((string)$ex) . '</pre>'
                   : 'Something went wrong and nothing was saved. Please go back and try again.';
});

// ---------- Database (prepared statements only, NFR-002.3) ----------
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}
function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}
function like(string $s): string { return '%' . addcslashes($s, '%_\\') . '%'; }

// ---------- Small helpers ----------
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } // escape output (XSS)
function post(string $k): string { return trim((string)($_POST[$k] ?? '')); }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function back_with(string $type, string $msg, string $url): never { flash($type, $msg); redirect($url); }
function fdate(?string $d, bool $time = false): string {
    return $d ? date($time ? 'M j, Y g:i A' : 'M j, Y', strtotime($d)) : '—';
}
function badge(string $status): string {
    return '<span class="badge b-' . e(strtolower($status)) . '">' . e($status) . '</span>';
}
function ferr(array $errors, string $k): string {
    return isset($errors[$k]) ? '<small class="field-error">' . e($errors[$k]) . '</small>' : '';
}
function field(string $name, string $label, array $v, array $errors, string $type = 'text', string $extra = 'required'): string {
    $val = $type === 'password' ? '' : e($v[$name] ?? '');
    $req = str_contains($extra, 'required') ? ' <span class="req">*</span>' : '';
    return '<div class="field"><label for="' . $name . '">' . e($label) . $req . '</label>'
         . '<input type="' . $type . '" id="' . $name . '" name="' . $name . '" value="' . $val . '" ' . $extra . '>'
         . ferr($errors, $name) . '</div>';
}
function logo(array $o, string $cls = 'logo'): string {
    if (!empty($o['logo_path'])) return '<img class="' . $cls . '" src="' . e($o['logo_path']) . '" alt="">';
    return '<div class="' . $cls . '">' . e(mb_strtoupper(mb_substr($o['organization_name'], 0, 2))) . '</div>';
}
function post_html(array $p, bool $showOrg = false): string {
    $h = '<article class="post"><div class="post-meta">' . badge($p['post_type']) . ' ';
    if ($showOrg) $h .= '<a href="org.php?id=' . (int)$p['organization_id'] . '">' . e($p['organization_name']) . '</a> · ';
    $h .= '<span class="muted">Posted ' . fdate($p['date_posted']) . '</span></div><h3>' . e($p['title']) . '</h3>';
    if ($p['post_type'] === 'Event') {
        $h .= '<p class="event-info">📅 ' . fdate($p['event_date'], true) . ' &nbsp;·&nbsp; 📍 ' . e($p['venue']) . '</p>';
    }
    return $h . '<p>' . nl2br(e($p['details'])) . '</p></article>';
}
function notify(int $userId, string $message, string $link): void {
    q('INSERT INTO notifications (user_id, message, link) VALUES (?,?,?)', [$userId, mb_substr($message, 0, 255), $link]);
}

// ---------- CSRF (NFR-002.3) ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('This form has expired. Go back, reload the page, and try again.');
    }
}

// ---------- Pagination (NFR-001.3) ----------
function paginate(int $total, int $per = PER_PAGE): array {
    $pages = max(1, (int)ceil($total / $per));
    $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    return [$page, $pages, ($page - 1) * $per];
}
function pager(int $page, int $pages): string {
    if ($pages <= 1) return '';
    $out = '<nav class="pager">';
    for ($i = 1; $i <= $pages; $i++) {
        $qs = http_build_query(array_merge($_GET, ['page' => $i]));
        $out .= $i === $page ? '<span class="current">' . $i . '</span>' : '<a href="?' . e($qs) . '">' . $i . '</a>';
    }
    return $out . '</nav>';
}

// ---------- Logo upload (NFR-002.4) ----------
function save_logo(?array $f, ?string &$err): ?string {
    $err = null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > MAX_LOGO_BYTES) { $err = 'The logo must be an image of 2 MB or less.'; return null; }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) { $err = 'The logo must be a PNG, JPG, or WEBP image.'; return null; }
    $name = 'uploads/' . bin2hex(random_bytes(16)) . '.' . $ext; // server-generated file name
    if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/' . $name)) { $err = 'The logo could not be saved. Please try again.'; return null; }
    return $name;
}

// ---------- Authentication and authorization (FR-004, NFR-002.1) ----------
function user(): ?array {
    static $loaded = false, $u = null;
    if (!$loaded) {
        $loaded = true;
        if (!empty($_SESSION['uid'])) {
            // Reloaded on every request, so deactivation and role changes apply on the next request (FR-029, FR-030)
            $u = q('SELECT * FROM users WHERE user_id = ?', [$_SESSION['uid']])->fetch() ?: null;
            if (!$u || $u['status'] !== 'Active') {
                $u = null;
                unset($_SESSION['uid']);
                flash('error', 'Your account is not active. Please contact the Office of Student Affairs.');
            }
        }
    }
    return $u;
}
function require_login(): array {
    $u = user();
    if (!$u) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') $_SESSION['after_login'] = $_SERVER['REQUEST_URI'];
        flash('info', 'Please log in to continue.');
        redirect('login.php');
    }
    return $u;
}
function require_role(int ...$roles): array {
    $u = require_login();
    if (!in_array((int)$u['role_id'], $roles, true)) deny();
    return $u;
}
// Org Admin pages: the organization always comes from the account, never from the URL (FR-023, BR-04)
function require_org_admin(): array {
    $u = require_role(ROLE_ORG);
    if (!$u['organization_id']) deny('Your account is not assigned to an organization. Please contact the OSA.');
    $org = q('SELECT o.*, c.category_name FROM organizations o JOIN categories c ON c.category_id = o.category_id
              WHERE o.organization_id = ?', [$u['organization_id']])->fetch();
    if (!$org) deny('Your organization could not be found. Please contact the OSA.');
    return [$u, $org];
}
function deny(string $msg = 'You do not have permission to open this page.'): never {
    http_response_code(403);
    page_header('Access denied');
    echo '<div class="card"><h1>Access denied</h1><p>' . e($msg) . '</p><a class="btn" href="dashboard.php">Go to my dashboard</a></div>';
    page_footer();
    exit;
}
function not_found(string $msg): never {
    http_response_code(404);
    page_header('Not found');
    echo '<div class="card"><h1>Not found</h1><p>' . e($msg) . '</p><a class="btn" href="index.php">Back to organizations</a></div>';
    page_footer();
    exit;
}

// ---------- Layout ----------
function page_header(string $title): void {
    $u = user();
    $r = $u ? (int)$u['role_id'] : 0;
    $unread = $u ? (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['user_id']])->fetchColumn() : 0;
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · MSU iOrg</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar"><div class="wrap nav">
  <a class="brand" href="index.php">MSU <span>iOrg</span></a>
  <button class="nav-toggle" type="button" aria-label="Open menu" data-nav-toggle>☰</button>
  <nav class="links" data-nav>
    <a href="index.php">Organizations</a>
    <a href="announcements.php">Announcements</a>
    <?php if ($u): ?>
      <a href="dashboard.php">Dashboard</a>
      <?php if ($r === ROLE_STUDENT): ?><a href="my_applications.php">My Applications</a><?php endif; ?>
      <?php if ($r === ROLE_ORG): ?>
        <a href="org_profile.php">Profile</a><a href="org_posts.php">Posts</a>
        <a href="org_applications.php">Applications</a><a href="org_members.php">Members</a>
      <?php endif; ?>
      <?php if ($r === ROLE_OSA): ?><a href="osa_orgs.php">Manage Orgs</a><a href="osa_users.php">Users</a><?php endif; ?>
      <a href="notifications.php">Notifications<?php if ($unread): ?> <span class="count"><?= $unread ?></span><?php endif; ?></a>
      <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button type="submit" class="linkbtn">Log out</button></form>
    <?php else: ?>
      <a href="login.php">Log in</a><a href="register.php">Register</a>
    <?php endif; ?>
  </nav>
</div></header>
<main class="wrap">
<?php
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) echo '<div class="alert ' . e($type) . '" role="status">' . e($msg) . '</div>';
    unset($_SESSION['flash']);
}
function page_footer(): void { ?>
</main>
<footer>MSU iOrg · Mindanao State University – Main Campus · CCC181 Project</footer>
<script src="assets/app.js"></script>
</body>
</html>
<?php }

// ---------- Inactivity timeout: 30 minutes (NFR-002.5) ----------
if (isset($_SESSION['uid'])) {
    if (time() - ($_SESSION['last'] ?? 0) > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('info', 'Your session expired after 30 minutes of inactivity. Please log in again.');
    } else {
        $_SESSION['last'] = time();
    }
}
