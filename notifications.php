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

$items = [];
$errorMsg = '';
$unreadNotifCount = 0;
$lastReadId = (int) ($_SESSION['notif_last_read_id'] ?? 0);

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

    // Jika tekan "Mark all as read", simpan ApplicationID tertinggi milik PTJ semasa
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_read' && $appIdCol && $appJobCol) {
        $maxStmt = $pdo->prepare("
            SELECT COALESCE(MAX(a.`{$appIdCol}`), 0) AS max_id
            FROM `APPLICATION` a
            INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`JobID`
            WHERE j.`PTJID` = :ptj_id
        ");
        $maxStmt->execute([':ptj_id' => $ptjId]);
        $_SESSION['notif_last_read_id'] = (int) ($maxStmt->fetch()['max_id'] ?? 0);
        $lastReadId = $_SESSION['notif_last_read_id'];
    }

    if ($appJobCol && $appStuCol && $stuMatricCol) {
        $selectAppId = $appIdCol ? "a.`{$appIdCol}` AS app_id" : "0 AS app_id";
        $selectStuName = $stuNameCol ? "s.`{$stuNameCol}` AS student_name" : "s.`{$stuMatricCol}` AS student_name";
        $selectDate = $appDateCol ? "a.`{$appDateCol}` AS app_date" : "'' AS app_date";
        $selectStatus = $appStatusCol ? "a.`{$appStatusCol}` AS app_status" : "'Pending' AS app_status";
        $orderBy = $appIdCol ? "a.`{$appIdCol}` DESC" : "1 DESC";

        $sql = "
            SELECT
                {$selectAppId},
                {$selectStuName},
                j.`JobPosition` AS job_position,
                {$selectDate},
                {$selectStatus}
            FROM `APPLICATION` a
            INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`JobID`
            INNER JOIN `STUDENT` s ON a.`{$appStuCol}` = s.`{$stuMatricCol}`
            WHERE j.`PTJID` = :ptj_id
            ORDER BY {$orderBy}
            LIMIT 15
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':ptj_id' => $ptjId]);
        $items = $stmt->fetchAll();
    }

    if ($appIdCol && $appJobCol) {
        $cntWhere = "j.`PTJID` = :ptj_id AND a.`{$appIdCol}` > :last_read_id";
        if ($appStatusCol) {
            $cntWhere .= " AND LOWER(COALESCE(a.`{$appStatusCol}`, 'pending')) IN ('pending', 'pending review', 'in review')";
        }
        $cntStmt = $pdo->prepare("
            SELECT COUNT(*) AS cnt
            FROM `APPLICATION` a
            INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`JobID`
            WHERE {$cntWhere}
        ");
        $cntStmt->execute([
            ':ptj_id'       => $ptjId,
            ':last_read_id' => $lastReadId,
        ]);
        $unreadNotifCount = (int) ($cntStmt->fetch()['cnt'] ?? 0);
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
  <title>Notifications — Earn &amp; Learn UTeM</title>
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
        <a href="manage_application.php" class="nav-item"><span>Manage Applications</span></a>
        <a href="notifications.php" class="nav-item active">
          <span>Notifications</span>
          <a href="notifications.php" class="nav-item">
            <span>Notifications</span>
            <?php if ($unreadNotifCount > 0): ?>
                <span class="nav-badge"><?= $unreadNotifCount ?></span>
                <?php endif; ?>
            </a>
          <?php if ($unreadNotifCount > 0): ?>
            <span class="nav-badge"><?= $unreadNotifCount ?></span>
          <?php endif; ?>
        </a>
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
            <a href="notifications.php" class="notif-link">
                Notifications
                <?php if ($unreadNotifCount > 0): ?>
                    <span class="nav-badge"><?= $unreadNotifCount ?></span>
                    <?php endif; ?>
                </a>
          <a href="notifications.php" class="notif-link">
            Notifications
            <?php if ($unreadNotifCount > 0): ?>
              <span class="nav-badge"><?= $unreadNotifCount ?></span>
            <?php endif; ?>
          </a>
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
            <div class="eyebrow">NOTIFICATIONS</div>
            <h1>Notifications</h1>
            <p class="subtitle">Stay updated with the latest student applications, status changes and important deadlines.</p>
          </div>
          <form method="POST" action="notifications.php" style="margin:0;">
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn-teal">Mark all as read</button>
          </form>
        </div>

        <?php if ($errorMsg !== ''): ?>
          <div class="alert-box"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div style="display:flex;flex-direction:column;gap:12px;">
          <?php if (count($items) === 0): ?>
            <div class="table-card empty-cell">No notifications yet.</div>
          <?php else: ?>
            <?php foreach ($items as $row): ?>
              <?php
                $appId = (int) ($row['app_id'] ?? 0);
                $rawStatus = (string) ($row['app_status'] ?? 'Pending');
                $statusLower = strtolower(trim($rawStatus));
                $isUnread = ($appId > $lastReadId && in_array($statusLower, ['pending', 'pending review', 'in review'], true));

                $dateLabel = '-';
                if (!empty($row['app_date'])) {
                    $ts = strtotime((string) $row['app_date']);
                    $dateLabel = $ts !== false ? date('d M Y', $ts) : (string) $row['app_date'];
                }
              ?>
              <a href="manage_application.php?id=<?= $appId ?>" class="dept-banner" style="margin-bottom:0;text-decoration:none;<?= $isUnread ? 'border-color:#99f6e4;background-color:#f0fdfa;' : '' ?>">
                <div class="dept-left">
                  <div class="dept-badge-box">APP</div>
                  <div>
                    <div class="dept-name">Student application — <?= htmlspecialchars((string) $row['student_name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="dept-sub">Applied for <?= htmlspecialchars((string) $row['job_position'], ENT_QUOTES, 'UTF-8') ?> (Status: <?= htmlspecialchars(ucfirst($rawStatus), ENT_QUOTES, 'UTF-8') ?>)</div>
                  </div>
                </div>
                <div style="display:flex;align-items:center;gap:10px;">
                  <span class="cell-muted" style="font-size:12px;"><?= htmlspecialchars($dateLabel, ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if ($isUnread): ?>
                    <span class="kpi-dot kpi-dot-blue"></span>
                  <?php endif; ?>
                </div>
              </a>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </main>
    </div>
  </div>
</body>
</html>
