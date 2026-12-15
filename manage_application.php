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
$initials = '';
foreach ($nameParts as $word) {
    $clean = preg_replace('/[^A-Za-z]/', '', $word);
    if ($clean !== '') {
        $initials .= strtoupper(substr($clean, 0, 1));
    }
    if (strlen($initials) >= 2) {
        break;
    }
}
if ($initials === '') {
    $initials = 'PT';
}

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

function getTableColumns(PDO $pdo, string $tableName): array
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$tableName}`");
    $cols = [];
    foreach ($stmt->fetchAll() as $row) {
        $cols[strtolower($row['Field'])] = $row['Field'];
    }
    return $cols;
}

function pickColumn(array $cols, array $candidates): ?string
{
    foreach ($candidates as $cand) {
        $key = strtolower($cand);
        if (isset($cols[$key])) {
            return $cols[$key];
        }
    }
    return null;
}

$successMsg = '';
$errorMsg = '';
$applications = [];
$jobOptions = [];

$searchText = trim($_GET['q'] ?? '');
$filterStatus = strtolower(trim($_GET['status'] ?? 'all'));
$filterJobId = isset($_GET['job_id']) ? (int) $_GET['job_id'] : 0;

try {
    $appCols = getTableColumns($pdo, 'APPLICATION');
    $stuCols = getTableColumns($pdo, 'STUDENT');

    $appIdCol = pickColumn($appCols, ['ApplicationID', 'AppID', 'ID']);
    $appJobCol = pickColumn($appCols, ['JobID', 'JobPostingID', 'AdvertisementID']);
    $appStuCol = pickColumn($appCols, ['StudentMatric', 'MatricNo', 'StudentID']);
    $appStatusCol = pickColumn($appCols, ['Status', 'ApplicationStatus', 'AppStatus']);
    $appDateCol = pickColumn($appCols, ['AppliedDate', 'ApplicationDate', 'CreatedAt', 'DateApplied']);

    $stuMatricCol = pickColumn($stuCols, ['StudentMatric', 'MatricNo', 'StudentID']);
    $stuNameCol = pickColumn($stuCols, ['StudentName', 'FullName', 'Name']);
    $stuProgCol = pickColumn($stuCols, ['Programme', 'Program', 'Course', 'CourseName']);

    $jobStmt = $pdo->prepare("SELECT `JobID`, `JobPosition` FROM `JOB_POSTING` WHERE `PTJID` = :ptj_id ORDER BY `JobID` DESC");
    $jobStmt->execute([':ptj_id' => $ptjId]);
    $jobOptions = $jobStmt->fetchAll();

    if (!$appIdCol || !$appJobCol || !$appStuCol || !$stuMatricCol) {
        $errorMsg = 'Struktur lajur jadual APPLICATION atau STUDENT tidak lengkap.';
    } else {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_app_status') {
            $targetAppId = (int) ($_POST['application_id'] ?? 0);
            $newStatus = trim($_POST['app_status'] ?? '');

            if ($appStatusCol && $targetAppId > 0 && in_array($newStatus, ['Pending', 'Reviewed', 'Approved', 'Rejected'], true)) {
                $chkStmt = $pdo->prepare("
                    SELECT a.`{$appIdCol}`
                    FROM `APPLICATION` a
                    INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`JobID`
                    WHERE a.`{$appIdCol}` = :app_id AND j.`PTJID` = :ptj_id
                    LIMIT 1
                ");
                $chkStmt->execute([':app_id' => $targetAppId, ':ptj_id' => $ptjId]);

                if ($chkStmt->fetch()) {
                    $updStmt = $pdo->prepare("UPDATE `APPLICATION` SET `{$appStatusCol}` = :status WHERE `{$appIdCol}` = :app_id");
                    $updStmt->execute([':status' => $newStatus, ':app_id' => $targetAppId]);
                    $successMsg = "Status permohonan #{$targetAppId} dikemaskini kepada {$newStatus}.";
                }
            }
        }

        $selectStuName = $stuNameCol ? "s.`{$stuNameCol}` AS student_name" : "s.`{$stuMatricCol}` AS student_name";
        $selectProg = $stuProgCol ? "s.`{$stuProgCol}` AS programme" : "'-' AS programme";
        $selectDate = $appDateCol ? "a.`{$appDateCol}` AS app_date" : "'' AS app_date";
        $selectStatus = $appStatusCol ? "a.`{$appStatusCol}` AS app_status" : "'Pending' AS app_status";

        $whereSql = "WHERE j.`PTJID` = :ptj_id";
        $params = [':ptj_id' => $ptjId];

        if ($filterJobId > 0) {
            $whereSql .= " AND j.`JobID` = :job_id";
            $params[':job_id'] = $filterJobId;
        }
        if ($appStatusCol && in_array($filterStatus, ['pending', 'reviewed', 'approved', 'rejected'], true)) {
            $whereSql .= " AND LOWER(COALESCE(a.`{$appStatusCol}`, '')) = :status_filter";
            $params[':status_filter'] = $filterStatus;
        }
        if ($searchText !== '') {
            $whereSql .= " AND (s.`{$stuMatricCol}` LIKE :q OR j.`JobPosition` LIKE :q"
                . ($stuNameCol ? " OR s.`{$stuNameCol}` LIKE :q" : "")
                . ($stuProgCol ? " OR s.`{$stuProgCol}` LIKE :q" : "")
                . ")";
            $params[':q'] = '%' . $searchText . '%';
        }

        $sql = "
            SELECT
                a.`{$appIdCol}` AS app_id,
                s.`{$stuMatricCol}` AS student_matric,
                {$selectStuName},
                {$selectProg},
                j.`JobPosition` AS applied_role,
                {$selectDate},
                {$selectStatus}
            FROM `APPLICATION` a
            INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`JobID`
            INNER JOIN `STUDENT` s ON a.`{$appStuCol}` = s.`{$stuMatricCol}`
            {$whereSql}
            ORDER BY a.`{$appIdCol}` DESC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $applications = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $errorMsg = 'Ralat pangkalan data: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Applications — Earn &amp; Learn UTeM</title>
  <link rel="stylesheet" href="css/portal.css">
</head>
<body>
  <div class="portal-shell">
    <aside class="sidebar">
      <div class="sidebar-brand">
        <div class="brand-title">EARN &amp; LEARN</div>
        <div class="brand-sub">UTeM Student Job Portal</div>
      </div>

      <div class="sidebar-section-label">PTJ WORKSPACE</div>
      <nav class="sidebar-nav">
        <a href="dashboard.php" class="nav-item"><span>Dashboard</span></a>
        <a href="manage_advertisements.php" class="nav-item"><span>Manage Advertisements</span></a>
        <a href="create_job.php" class="nav-item"><span>Create New Job</span></a>
        <a href="manage_application.php" class="nav-item active"><span>Manage Applications</span></a>
        <a href="notifications.php" class="nav-item"><span>Notifications</span></a>
        <a href="ptj_profile.php" class="nav-item"><span>PTJ Profile</span></a>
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
        <div class="page-head">
          <div>
            <div class="eyebrow">MANAGE APPLICATIONS</div>
            <h1>Manage Applications</h1>
            <p class="subtitle">Review and manage student applications for your department's job opportunities.</p>
          </div>
          <a href="create_job.php" class="btn-teal">+ Create New Job</a>
        </div>

        <?php if ($successMsg !== ''): ?>
          <div class="alert-success"><?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
          <div class="alert-box"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <section class="table-card" style="margin-bottom: 18px; padding-bottom: 4px;">
          <form method="GET" action="manage_application.php" class="filter-bar" style="border-bottom:none;margin-bottom:0;">
            <div class="filter-group">
              <label for="q">Search Applicant</label>
              <input type="text" id="q" name="q" value="<?= htmlspecialchars($searchText, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search by applicant name, programme or role...">
            </div>
            <div class="filter-group">
              <label for="status">Application Status</label>
              <select id="status" name="status" onchange="this.form.submit()">
                <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All statuses</option>
                <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="reviewed" <?= $filterStatus === 'reviewed' ? 'selected' : '' ?>>Reviewed</option>
                <option value="approved" <?= $filterStatus === 'approved' ? 'selected' : '' ?>>Approved</option>
                <option value="rejected" <?= $filterStatus === 'rejected' ? 'selected' : '' ?>>Rejected</option>
              </select>
            </div>
            <div class="filter-group">
              <label for="job_id">Opportunity</label>
              <select id="job_id" name="job_id" onchange="this.form.submit()">
                <option value="0">All opportunities</option>
                <?php foreach ($jobOptions as $opt): ?>
                  <option value="<?= (int) $opt['JobID'] ?>" <?= $filterJobId === (int) $opt['JobID'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $opt['JobPosition'], ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </form>
        </section>

        <section class="table-card">
          <div class="table-wrap">
            <table class="app-table">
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
                <?php if (count($applications) === 0): ?>
                  <tr>
                    <td colspan="6" class="empty-cell">No applications found.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($applications as $app): ?>
                    <?php
                      $rawStatus = (string) ($app['app_status'] ?? 'Pending');
                      $statusKey = strtolower(trim($rawStatus));
                      $badgeClass = 'badge-pending';
                      if (in_array($statusKey, ['approved', 'accepted', 'reviewed'], true)) {
                          $badgeClass = 'badge-approved';
                      } elseif (in_array($statusKey, ['rejected', 'declined'], true)) {
                          $badgeClass = 'badge-rejected';
                      }
                      $dateFormatted = '-';
                      if (!empty($app['app_date'])) {
                          $ts = strtotime((string) $app['app_date']);
                          $dateFormatted = $ts !== false ? date('d M Y', $ts) : (string) $app['app_date'];
                      }
                    ?>
                    <tr>
                      <td>
                        <div class="applicant-name"><?= htmlspecialchars((string) $app['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="applicant-matric"><?= htmlspecialchars((string) $app['student_matric'], ENT_QUOTES, 'UTF-8') ?></div>
                      </td>
                      <td class="cell-muted"><?= htmlspecialchars((string) $app['programme'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="cell-muted"><?= htmlspecialchars((string) $app['applied_role'], ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="cell-muted"><?= htmlspecialchars($dateFormatted, ENT_QUOTES, 'UTF-8') ?></td>
                      <td><span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars(ucfirst($rawStatus), ENT_QUOTES, 'UTF-8') ?></span></td>
                      <td class="td-right">
                        <form method="POST" action="manage_application.php" class="inline-form">
                          <input type="hidden" name="action" value="update_app_status">
                          <input type="hidden" name="application_id" value="<?= (int) $app['app_id'] ?>">
                          <select name="app_status">
                            <option value="Pending" <?= $statusKey === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="Reviewed" <?= $statusKey === 'reviewed' ? 'selected' : '' ?>>Reviewed</option>
                            <option value="Approved" <?= in_array($statusKey, ['approved', 'accepted'], true) ? 'selected' : '' ?>>Approved</option>
                            <option value="Rejected" <?= in_array($statusKey, ['rejected', 'declined'], true) ? 'selected' : '' ?>>Rejected</option>
                          </select>
                          <button type="submit" class="btn-review">Review</button>
                        </form>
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
</body>
</html>