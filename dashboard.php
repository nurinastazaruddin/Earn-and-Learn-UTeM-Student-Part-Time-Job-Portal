<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_role'], $_SESSION['ptj_employee_id'], $_SESSION['ptj_id']) || $_SESSION['user_role'] !== 'PTJ_EMPLOYEE') {
    header('Location: login.php');
    exit;
}

$ptjId = (int) $_SESSION['ptj_id'];
$ptjName = $_SESSION['ptj_name'] ?? '';
$employeeName = $_SESSION['user_name'] ?? '';

$nameParts = preg_split('/\s+/', trim($employeeName));
$firstName = $nameParts[0] ?? $employeeName;
if (in_array(strtolower($firstName), ['dr.', 'encik', 'en.', 'puan', 'pn.', 'cik'], true) && isset($nameParts[1])) {$firstName = $firstName . ' ' .$nameParts[1];
}

$initials = '';
foreach ($nameParts as$word) {
    $clean = preg_replace('/[^A-Za-z]/', '',$word);
    if ($clean !== '') {
        $initials .= strtoupper(substr($clean, 0, 1));
    }
    if (strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {$initials = 'PT';
}

$stats = [
    'total_jobs'         => 0,
    'active_jobs'        => 0,
    'total_applications' => 0,
    'pending_review'     => 0,
];
$recentApplications = [];$dbWarning = '';

$unreadNotifCount = 0;
$lastReadId = (int) ($_SESSION['notif_last_read_id'] ?? 0);

try {
    $nStmt = $pdo->prepare("
        SELECT COUNT(*) AS cnt
        FROM `APPLICATION` a
        INNER JOIN `JOB_POSTING` j ON a.`JobID` = j.`JobID`
        WHERE j.`PTJID` = :ptj_id
          AND a.`ApplicationID` > :last_read_id
          AND LOWER(COALESCE(a.`Status`, 'pending')) IN ('pending', 'pending review', 'in review')
    ");
    $nStmt->execute([
        ':ptj_id'       => $ptjId,
        ':last_read_id' => $lastReadId,
    ]);
    $unreadNotifCount = (int) ($nStmt->fetch()['cnt'] ?? 0);
} catch (PDOException $e) {
    $unreadNotifCount = 0;
}

function getTableColumns(PDO $pdo, string$tableName): array
{
    $stmt =$pdo->query("SHOW COLUMNS FROM `{$tableName}`");
    $cols = [];
    foreach ($stmt->fetchAll() as $row) {$cols[strtolower($row['Field'])] =$row['Field'];
    }
    return $cols;
}

function pickColumn(array $cols, array$candidates): ?string
{
    foreach ($candidates as$cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

try {
    $jobCols = getTableColumns($pdo, 'JOB_POSTING');
    $jobPtjCol = pickColumn($jobCols, ['PTJID', 'ptj_id']);
    $jobIdCol = pickColumn($jobCols, ['JobID', 'JobPostingID', 'AdvertisementID', 'ID']);
    $jobTitleCol = pickColumn($jobCols, ['JobTitle', 'Title', 'PositionTitle', 'RoleTitle']);
    $jobStatusCol = pickColumn($jobCols, ['Status', 'JobStatus', 'ApprovalStatus']);

    if ($jobPtjCol) {
        if ($jobStatusCol) {$sql = "
                SELECT
                    COUNT(*) AS total_jobs,
                    SUM(CASE WHEN LOWER(COALESCE(`{$jobStatusCol}`, '')) IN ('active', 'open', 'approved', 'published') THEN 1 ELSE 0 END) AS active_jobs
                FROM `JOB_POSTING`
                WHERE `{$jobPtjCol}` = :ptj_id
            ";
        } else {
            $sql = "SELECT COUNT(*) AS total_jobs, COUNT(*) AS active_jobs FROM `JOB_POSTING` WHERE `{$jobPtjCol}` = :ptj_id";
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':ptj_id' =>$ptjId]);
        $row =$stmt->fetch();
        $stats['total_jobs'] = (int) ($row['total_jobs'] ?? 0);
        $stats['active_jobs'] = (int) ($row['active_jobs'] ?? 0);
    }

    $appCols = getTableColumns($pdo, 'APPLICATION');
    $stuCols = getTableColumns($pdo, 'STUDENT');

    $appIdCol = pickColumn($appCols, ['ApplicationID', 'AppID', 'ID']);
    $appJobCol = pickColumn($appCols, ['JobID', 'JobPostingID', 'AdvertisementID']);
    $appStuCol = pickColumn($appCols, ['StudentMatric', 'MatricNo', 'StudentID']);
    $appStatusCol = pickColumn($appCols, ['Status', 'ApplicationStatus']);
    $appDateCol = pickColumn($appCols, ['AppliedDate', 'ApplicationDate', 'CreatedAt', 'DateApplied']);

    $stuMatricCol = pickColumn($stuCols, ['StudentMatric', 'MatricNo', 'StudentID']);
    $stuNameCol = pickColumn($stuCols, ['StudentName', 'FullName', 'Name']);
    $stuProgCol = pickColumn($stuCols, ['Programme', 'Program', 'Course', 'CourseName']);

    if ($jobPtjCol && $jobIdCol &&$appJobCol && $appStuCol &&$stuMatricCol) {
        $selectAppId =$appIdCol ? "a.`{$appIdCol}` AS app_id" : "0 AS app_id";
        $selectMatric = "s.`{$stuMatricCol}` AS student_matric";
        $selectStuName =$stuNameCol ? "s.`{$stuNameCol}` AS student_name" : "s.`{$stuMatricCol}` AS student_name";
        $selectProg =$stuProgCol ? "s.`{$stuProgCol}` AS programme" : "'Bachelor Programme' AS programme";
        $selectRole =$jobTitleCol ? "j.`{$jobTitleCol}` AS applied_role" : "'Student Assistant' AS applied_role";
        $selectDate =$appDateCol ? "a.`{$appDateCol}` AS app_date" : "'' AS app_date";
        $selectStatus =$appStatusCol ? "a.`{$appStatusCol}` AS app_status" : "'Pending' AS app_status";

        if ($appStatusCol) {$statSql = "
                SELECT
                    COUNT(*) AS total_apps,
                    SUM(CASE WHEN LOWER(COALESCE(a.`{$appStatusCol}`, '')) IN ('pending', 'pending review', 'in review') THEN 1 ELSE 0 END) AS pending_apps
                FROM `APPLICATION` a
                INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`{$jobIdCol}`
                WHERE j.`{$jobPtjCol}` = :ptj_id
            ";
        } else {
            $statSql = "
                SELECT COUNT(*) AS total_apps, 0 AS pending_apps
                FROM `APPLICATION` a
                INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`{$jobIdCol}`
                WHERE j.`{$jobPtjCol}` = :ptj_id
            ";
        }
        $statStmt = $pdo->prepare($statSql);
        $statStmt->execute([':ptj_id' =>$ptjId]);
        $statRow =$statStmt->fetch();
        $stats['total_applications'] = (int) ($statRow['total_apps'] ?? 0);
        $stats['pending_review'] = (int) ($statRow['pending_apps'] ?? 0);

        $orderBy =$appIdCol ? "a.`{$appIdCol}` DESC" : "1 DESC";
        $listSql = "
            SELECT
                {$selectAppId},
                {$selectMatric},
                {$selectStuName},
                {$selectProg},
                {$selectRole},
                {$selectDate},
                {$selectStatus}
            FROM `APPLICATION` a
            INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`{$jobIdCol}`
            INNER JOIN `STUDENT` s ON a.`{$appStuCol}` = s.`{$stuMatricCol}`
            WHERE j.`{$jobPtjCol}` = :ptj_id
            ORDER BY {$orderBy}
            LIMIT 8
        ";
        $listStmt = $pdo->prepare($listSql);
        $listStmt->execute([':ptj_id' =>$ptjId]);
        $recentApplications =$listStmt->fetchAll();
    }
} catch (PDOException $e) {
    $dbWarning = 'Semakan data pangkalan data: ' .$e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PTJ Dashboard — Earn &amp; Learn UTeM</title>
  <link rel="stylesheet" href="css/portal.css">
</head>
<body>
  <div class="portal-shell">
    <aside class="sidebar">
      <div class="sidebar-brand">
        <div class="brand-title">EARN &amp; LEARN</div>
        <div class="brand-sub">UTeM Student Job Portal</div>
      </div>

      <div class="sidebar-section-label">WORKSPACE</div>
      <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-item active">
          <span>Dashboard</span>
        </a>
        <a href="manage_advertisements.php" class="nav-item">
          <span>Manage Advertisements</span>
        </a>
        <a href="create_job.php" class="nav-item">
          <span>Create New Job</span>
        </a>
        <a href="manage_application.php" class="nav-item">
          <span>Manage Applications</span>
        </a>
        <a href="notifications.php" class="nav-item">
          <span>Notifications</span>
          <?php if ($stats['pending_review'] > 0): ?>
            <span class="nav-badge"><?= (int) $stats['pending_review'] ?></span>
          <?php endif; ?>
        </a>
        <a href="ptj_profile.php" class="nav-item">
          <span>PTJ Profile</span>
        </a>
      </nav>

      <div class="sidebar-footer">
        <a href="logout.php" class="logout-link">Log out</a>
        <div class="version-text">Earn &amp; Learn v1.0</div>
      </div>
    </aside>

    <div class="main-area">
      <header class="topbar">
        <div class="topbar-left">
          <span class="topbar-ptj"><?= htmlspecialchars($ptjName, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="topbar-right">
          <a href="notifications.php" class="notif-link">Notifications</a>
          <div class="avatar-circle"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
          <div class="user-meta">
            <div class="user-name"><?= htmlspecialchars($employeeName, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="user-role">PTJ Representative</div>
          </div>
        </div>
      </header>

      <main class="content-container">
        <?php if ($dbWarning !== ''): ?>
          <div class="alert-box"><?= htmlspecialchars($dbWarning, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="page-head">
          <div>
            <div class="eyebrow">PTJ DASHBOARD</div>
            <h1>Welcome back, <?= htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') ?>.</h1>
            <p class="subtitle">Manage your department's job opportunities and student applications in one place.</p>
          </div>
          <a href="create_job.php" class="btn-teal">+ Create new job</a>
        </div>

        <section class="dept-banner">
          <div class="dept-left">
            <div class="dept-badge-box">PTJ</div>
            <div>
              <div class="eyebrow-sm">YOUR REGISTERED DEPARTMENT</div>
              <div class="dept-name"><?= htmlspecialchars($ptjName, ENT_QUOTES, 'UTF-8') ?></div>
              <div class="dept-sub">PTJ account &bull; Authorized representative</div>
            </div>
          </div>
          <span class="status-pill-active">Active</span>
        </section>

        <section class="kpi-grid">
          <article class="kpi-card">
            <div class="kpi-top">
              <span class="kpi-label">Total jobs posted</span>
              <span class="kpi-dot kpi-dot-teal"></span>
            </div>
            <div class="kpi-number"><?= $stats['total_jobs'] ?></div>
          </article>

          <article class="kpi-card">
            <div class="kpi-top">
              <span class="kpi-label">Active advertisements</span>
              <span class="kpi-dot kpi-dot-green"></span>
            </div>
            <div class="kpi-number"><?= $stats['active_jobs'] ?></div>
          </article>

          <article class="kpi-card">
            <div class="kpi-top">
              <span class="kpi-label">Total applications</span>
              <span class="kpi-dot kpi-dot-blue"></span>
            </div>
            <div class="kpi-number"><?= $stats['total_applications'] ?></div>
          </article>

          <article class="kpi-card">
            <div class="kpi-top">
              <span class="kpi-label">Pending review</span>
              <span class="kpi-dot kpi-dot-amber"></span>
            </div>
            <div class="kpi-number"><?= $stats['pending_review'] ?></div>
          </article>
        </section>

        <section class="table-card">
          <div class="table-card-head">
            <div>
              <h2>Recently received applications</h2>
              <p>Latest student applications for your department's opportunities.</p>
            </div>
            <a href="manage_application.php" class="view-all-link">View all applications &rarr;</a>
          </div>

          <div class="table-wrap">
            <table class="app-table" id="recentApplicationsTable">
              <thead>
                <tr>
                  <th>APPLICANT</th>
                  <th>PROGRAMME</th>
                  <th>APPLIED ROLE</th>
                  <th>DATE</th>
                  <th>STATUS</th>
                  <th class="th-right">ACTION</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($recentApplications) === 0): ?>
                  <tr>
                    <td colspan="6" class="empty-cell">No student applications received yet.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($recentApplications as$app): ?>
                    <?php
                      $rawStatus = (string) ($app['app_status'] ?? 'Pending');$statusKey = strtolower(trim($rawStatus));$badgeClass = 'badge-pending';
                      if (in_array($statusKey, ['approved', 'accepted', 'shortlisted'], true)) {$badgeClass = 'badge-approved';
                      } elseif (in_array($statusKey, ['rejected', 'declined'], true)) {$badgeClass = 'badge-rejected';
                      }
                      $formattedDate = '-';
                      if (!empty($app['app_date'])) {
                          $ts = strtotime((string)$app['app_date']);
                          $formattedDate =$ts !== false ? date('d M Y', $ts) : (string)$app['app_date'];
                      }
                    ?>
                    <tr data-status="<?= htmlspecialchars($statusKey, ENT_QUOTES, 'UTF-8') ?>">
                      <td>
                        <div class="applicant-name"><?= htmlspecialchars((string) $app['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="applicant-matric"><?= htmlspecialchars((string) $app['student_matric'], ENT_QUOTES, 'UTF-8') ?></div>
                      </td>
                      <td class="cell-muted"><?= htmlspecialchars((string) $app['programme'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="cell-muted"><?= htmlspecialchars((string) $app['applied_role'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="cell-muted"><?= htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8') ?></td>
                      <td>
                        <span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars(ucfirst($rawStatus), ENT_QUOTES, 'UTF-8') ?></span>
                      </td>
                      <td class="td-right">
                        <a href="manage_application.php?id=<?= (int) ($app['app_id'] ?? 0) ?>" class="btn-review">Review</a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>
      </main>
    </div>
  </div>

  <script src="js/dashboard.js"></script>
</body>
</html>