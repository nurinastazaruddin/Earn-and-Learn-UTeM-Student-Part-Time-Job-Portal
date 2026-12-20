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
if (in_array(strtolower($firstName), ['dr.', 'encik', 'en.', 'puan', 'pn.', 'cik'], true) && isset($nameParts[1])) {
    $firstName = $firstName . ' ' . $nameParts[1];
}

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

$successMessage = '';
$errorMessage = '';
$advertisements = [];
$pendingCount = 0;

try {
    $appCols = getTableColumns($pdo, 'APPLICATION');
    $appJobCol = pickColumn($appCols, ['JobID', 'JobPostingID', 'AdvertisementID']);
    $appStatusCol = pickColumn($appCols, ['Status', 'ApplicationStatus', 'AppStatus']);

    // Kira jumlah permohonan pending untuk badge sidebar
    if ($appJobCol) {
        if ($appStatusCol) {
            $pStmt = $pdo->prepare("
                SELECT COUNT(*) AS cnt
                FROM `APPLICATION` a
                INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`JobID`
                WHERE j.`PTJID` = :ptj_id
                  AND LOWER(COALESCE(a.`{$appStatusCol}`, '')) IN ('pending', 'pending review', 'in review')
            ");
        } else {
            $pStmt = $pdo->prepare("
                SELECT COUNT(*) AS cnt
                FROM `APPLICATION` a
                INNER JOIN `JOB_POSTING` j ON a.`{$appJobCol}` = j.`JobID`
                WHERE j.`PTJID` = :ptj_id
            ");
        }
        $pStmt->execute([':ptj_id' => $ptjId]);
        $pendingCount = (int) ($pStmt->fetch()['cnt'] ?? 0);
    }

    // Kemaskini JobStatus (Open / Closed) milik PTJ sendiri
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
        $targetJobId = (int) ($_POST['job_id'] ?? 0);
        $newStatus = trim($_POST['new_status'] ?? '');

        if ($targetJobId <= 0 || !in_array($newStatus, ['Open', 'Closed'], true)) {
            $errorMessage = 'Permintaan kemaskini status iklan tidak sah.';
        } else {
            $updStmt = $pdo->prepare("
                UPDATE `JOB_POSTING`
                SET `JobStatus` = :status
                WHERE `JobID` = :job_id AND `PTJID` = :ptj_id
            ");
            $updStmt->execute([
                ':status' => $newStatus,
                ':job_id' => $targetJobId,
                ':ptj_id' => $ptjId,
            ]);

            if ($updStmt->rowCount() > 0) {
                $successMessage = "Status iklan #{$targetJobId} berjaya dikemaskini kepada {$newStatus}.";
            } else {
                $errorMessage = 'Tiada perubahan dibuat atau iklan tidak ditemui di bawah PTJ anda.';
            }
        }
    }

    // Dapatkan senarai iklan kerja milik PTJ
    if ($appJobCol) {
        $listSql = "
            SELECT
                j.`JobID`,
                j.`PTJID`,
                j.`JobPosition`,
                j.`Location`,
                j.`WorkingDate`,
                j.`Schedule`,
                j.`PaymentPerHour`,
                j.`JobVacancy`,
                j.`JobStatus`,
                COUNT(a.`{$appJobCol}`) AS applicant_count
            FROM `JOB_POSTING` j
            LEFT JOIN `APPLICATION` a ON a.`{$appJobCol}` = j.`JobID`
            WHERE j.`PTJID` = :ptj_id
            GROUP BY
                j.`JobID`,
                j.`PTJID`,
                j.`JobPosition`,
                j.`Location`,
                j.`WorkingDate`,
                j.`Schedule`,
                j.`PaymentPerHour`,
                j.`JobVacancy`,
                j.`JobStatus`
            ORDER BY j.`JobID` DESC
        ";
    } else {
        $listSql = "
            SELECT
                j.`JobID`,
                j.`PTJID`,
                j.`JobPosition`,
                j.`Location`,
                j.`WorkingDate`,
                j.`Schedule`,
                j.`PaymentPerHour`,
                j.`JobVacancy`,
                j.`JobStatus`,
                0 AS applicant_count
            FROM `JOB_POSTING` j
            WHERE j.`PTJID` = :ptj_id
            ORDER BY j.`JobID` DESC
        ";
    }

    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute([':ptj_id' => $ptjId]);
    $advertisements = $listStmt->fetchAll();
} catch (PDOException $e) {
    $errorMessage = 'Ralat pangkalan data: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Advertisements — Earn &amp; Learn UTeM</title>
  <link rel="stylesheet" href="css/dashboard.css">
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
        <a href="dashboard.php" class="nav-item">
          <span>Dashboard</span>
        </a>
        <a href="manage_advertisements.php" class="nav-item active">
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
          <?php if ($pendingCount > 0): ?>
            <span class="nav-badge"><?= (int) $pendingCount ?></span>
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
        <div class="page-head">
          <div>
            <div class="eyebrow">ADVERTISEMENTS</div>
            <h1>Manage Advertisements</h1>
            <p class="subtitle">View, filter, and control job postings under <?= htmlspecialchars($ptjName, ENT_QUOTES, 'UTF-8') ?>.</p>
          </div>
          <a href="create_job.php" class="btn-teal">+ Create new job</a>
        </div>

        <?php if ($successMessage !== ''): ?>
          <div class="alert-success"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
          <div class="alert-box"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <section class="table-card">
          <div class="filter-bar">
            <div class="filter-group">
              <label for="searchTitle">Search Position</label>
              <input type="text" id="searchTitle" placeholder="Type position or location...">
            </div>
            <div class="filter-group">
              <label for="filterStatus">Status</label>
              <select id="filterStatus">
                <option value="all">All Status</option>
                <option value="open">Open</option>
                <option value="closed">Closed</option>
              </select>
            </div>
          </div>

          <div class="table-wrap">
            <table class="app-table" id="advertisementsTable">
              <thead>
                <tr>
                  <th>JOB ID</th>
                  <th>POSITION &amp; LOCATION</th>
                  <th>VACANCY</th>
                  <th>RATE / HR</th>
                  <th>WORKING DATE</th>
                  <th>APPLICANTS</th>
                  <th>STATUS</th>
                  <th class="th-right">ACTION</th>
                </tr>
              </thead>
              <tbody>
                <?php if (count($advertisements) === 0): ?>
                  <tr>
                    <td colspan="8" class="empty-cell">No job advertisements found for this PTJ.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($advertisements as $ad): ?>
                    <?php
                      $statusRaw = (string) ($ad['JobStatus'] ?? 'Open');
                      $statusLower = strtolower(trim($statusRaw));
                      $isClosed = ($statusLower === 'closed');
                      $badgeClass = $isClosed ? 'badge-closed' : 'badge-open';

                      $workingDateFormatted = '-';
                      if (!empty($ad['WorkingDate'])) {
                          $ts = strtotime((string) $ad['WorkingDate']);
                          $workingDateFormatted = $ts !== false ? date('d M Y', $ts) : (string) $ad['WorkingDate'];
                      }

                      $rateFormatted = 'RM ' . number_format((float) ($ad['PaymentPerHour'] ?? 0), 2);
                      $vacancyFormatted = (int) ($ad['JobVacancy'] ?? 0);
                      $searchMeta = strtolower(trim(($ad['JobPosition'] ?? '') . ' ' . ($ad['Location'] ?? '')));
                    ?>
                    <tr
                      data-status="<?= htmlspecialchars($statusLower, ENT_QUOTES, 'UTF-8') ?>"
                      data-title="<?= htmlspecialchars($searchMeta, ENT_QUOTES, 'UTF-8') ?>"
                    >
                      <td>#<?= (int) $ad['JobID'] ?></td>
                      <td>
                        <div class="applicant-name"><?= htmlspecialchars((string) ($ad['JobPosition'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="applicant-matric"><?= htmlspecialchars((string) ($ad['Location'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                      </td>
                      <td class="cell-muted"><?= $vacancyFormatted ?></td>
                      <td class="cell-muted"><?= htmlspecialchars($rateFormatted, ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="cell-muted">
                        <div><?= htmlspecialchars($workingDateFormatted, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php if (!empty($ad['Schedule'])): ?>
                          <div class="applicant-matric"><?= htmlspecialchars((string) $ad['Schedule'], ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <a href="manage_application.php?job_id=<?= (int) $ad['JobID'] ?>" class="app-count-link">
                          <?= (int) ($ad['applicant_count'] ?? 0) ?> applicants
                        </a>
                      </td>
                      <td>
                        <span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars(ucfirst($statusLower), ENT_QUOTES, 'UTF-8') ?></span>
                      </td>
                      <td class="td-right">
                        <form method="POST" action="manage_advertisements.php" class="inline-form">
                          <input type="hidden" name="action" value="toggle_status">
                          <input type="hidden" name="job_id" value="<?= (int) $ad['JobID'] ?>">
                          <?php if ($isClosed): ?>
                            <input type="hidden" name="new_status" value="Open">
                            <button type="submit" class="btn-action btn-open">Reopen</button>
                          <?php else: ?>
                            <input type="hidden" name="new_status" value="Closed">
                            <button type="submit" class="btn-action btn-close">Close</button>
                          <?php endif; ?>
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

  <script src="js/manage_advertisements.js"></script>
</body>
</html>