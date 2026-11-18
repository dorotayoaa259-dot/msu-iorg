<?php
require 'inc.php';
$q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$cat = (int)($_GET['cat'] ?? 0);
$cats = q('SELECT * FROM categories ORDER BY category_name')->fetchAll();

$where = ["o.status = 'Active'"];
$params = [];
if ($q !== '') { $where[] = 'o.organization_name LIKE ?'; $params[] = like($q); }
if ($cat > 0)  { $where[] = 'o.category_id = ?';          $params[] = $cat; }
$w = implode(' AND ', $where);

$total = (int)q("SELECT COUNT(*) FROM organizations o WHERE $w", $params)->fetchColumn();
[$page, $pages, $offset] = paginate($total, 12);
$orgs = q("SELECT o.*, c.category_name FROM organizations o JOIN categories c ON c.category_id = o.category_id
           WHERE $w ORDER BY o.organization_name LIMIT 12 OFFSET $offset", $params)->fetchAll();
$filtered = $q !== '' || $cat > 0;

page_header('Organizations');
?>
<section class="hero">
  <h1>Find your organization at MSU–Main</h1>
  <p>Browse recognized student organizations, read their announcements, and apply online.</p>
</section>

<form class="filters" method="get">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by organization name" maxlength="100" aria-label="Search">
  <select name="cat" aria-label="Category">
    <option value="0">All categories</option>
    <?php foreach ($cats as $c): ?>
      <option value="<?= $c['category_id'] ?>" <?= $cat === (int)$c['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn">Search</button>
  <?php if ($filtered): ?><a class="btn ghost" href="index.php">Clear</a><?php endif; ?>
</form>

<?php if (!$orgs): ?>
  <div class="empty"><?= $filtered ? 'No organizations found.' : 'No organizations have been registered yet.' ?></div>
<?php else: ?>
  <p class="muted small"><?= $total ?> organization<?= $total === 1 ? '' : 's' ?></p>
  <div class="grid">
    <?php foreach ($orgs as $o): ?>
      <a class="org-card" href="org.php?id=<?= $o['organization_id'] ?>">
        <?= logo($o) ?>
        <div>
          <h3><?= e($o['organization_name']) ?></h3>
          <span class="tag"><?= e($o['category_name']) ?></span>
          <?php if ($o['submission_status'] === 'Open'): ?><span class="tag open">Accepting applications</span><?php endif; ?>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
  <?= pager($page, $pages) ?>
<?php endif; ?>
<?php page_footer();
