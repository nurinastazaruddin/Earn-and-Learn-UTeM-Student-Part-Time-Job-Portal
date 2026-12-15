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

$successMsg = '';
$errorMsg = '';

$formData = [
    'job_position'     => '',
    'job_category'     => '',
    'job_description'  => '',
    'location'         => '',
    'working_date'     => '',
    'working_hours'    => '',
    'job_vacancy'      => '1',
    'payment_per_hour' => '',
    'deadline'         => '',
    'job_status'       => 'Open',
];

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $formData['job_position']     = trim($_POST['job_position'] ?? '');
        $formData['job_category']     = trim($_POST['job_category'] ?? '');
        $formData['job_description']  = trim($_POST['job_description'] ?? '');
        $formData['location']         = trim($_POST['location'] ?? '');
        $formData['working_date']     = trim($_POST['working_date'] ?? '');
        $formData['working_hours']    = trim($_POST['working_hours'] ?? '');
        $formData['job_vacancy']      = trim($_POST['job_vacancy'] ?? '1');
        $formData['payment_per_hour'] = trim($_POST['payment_per_hour'] ?? '');
        $formData['deadline']         = trim($_POST['deadline'] ?? '');
        $formData['job_status']       = in_array(($_POST['job_status'] ?? 'Open'), ['Open', 'Closed'], true) ? $_POST['job_status'] : 'Open';

        $vacancyInt = filter_var($formData['job_vacancy'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        $rateRaw = preg_replace('/[^0-9.]/', '', $formData['payment_per_hour']);
        $rateFloat = ($rateRaw !== '' && is_numeric($rateRaw)) ? (float) $rateRaw : -1;
        $dateValid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $formData['working_date']) === 1;

        if ($formData['job_position'] === '') {
            $errorMsg = 'Sila masukkan Job title.';
        } elseif ($formData['location'] === '') {
            $errorMsg = 'Sila masukkan Job location.';
        } elseif (!$dateValid) {
            $errorMsg = 'Sila pilih Working date yang sah.';
        } elseif ($rateFloat < 0) {
            $errorMsg = 'Sila masukkan Payment rate yang sah.';
        } elseif ($vacancyInt === false) {
            $errorMsg = 'Number of vacancies mestilah sekurang-kurangnya 1.';
        } else {
            $scheduleParts = [];
            if ($formData['working_hours'] !== '') {
                $scheduleParts[] = $formData['working_hours'];
            }
            if ($formData['deadline'] !== '') {
                $scheduleParts[] = 'Deadline: ' . $formData['deadline'];
            }
            $scheduleCombined = implode(' | ', $scheduleParts);

            $insStmt = $pdo->prepare("
                INSERT INTO `JOB_POSTING`
                    (`PTJID`, `JobPosition`, `Location`, `WorkingDate`, `Schedule`, `PaymentPerHour`, `JobVacancy`, `JobStatus`)
                VALUES
                    (:ptj_id, :job_position, :location, :working_date, :schedule, :payment_per_hour, :job_vacancy, :job_status)
            ");
            $insStmt->execute([
                ':ptj_id'           => $ptjId,
                ':job_position'     => $formData['job_position'],
                ':location'         => $formData['location'],
                ':working_date'     => $formData['working_date'],
                ':schedule'         => $scheduleCombined !== '' ? $scheduleCombined : null,
                ':payment_per_hour' => number_format($rateFloat, 2, '.', ''),
                ':job_vacancy'      => $vacancyInt,
                ':job_status'       => $formData['job_status'],
            ]);

            $newId = (int) $pdo->lastInsertId();
            $successMsg = "Iklan kerja (#{$newId} — {$formData['job_position']}) berjaya diterbitkan.";
            $formData = [
                'job_position'     => '',
                'job_category'     => '',
                'job_description'  => '',
                'location'         => '',
                'working_date'     => '',
                'working_hours'    => '',
                'job_vacancy'      => '1',
                'payment_per_hour' => '',
                'deadline'         => '',
                'job_status'       => 'Open',
            ];
        }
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
  <title>Create New Job — Earn &amp; Learn UTeM</title>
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
        <a href="create_job.php" class="nav-item active"><span>Create New Job</span></a>
        <a href="manage_application.php" class="nav-item"><span>Manage Applications</span></a>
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
            <div class="eyebrow">JOB ADVERTISEMENT MANAGEMENT</div>
            <h1>Create a new opportunity</h1>
            <p class="subtitle">Publish a verified part-time role for UTeM students.</p>
          </div>
        </div>

        <?php if ($successMsg !== ''): ?>
          <div class="alert-success">
            <?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?>
            <a href="manage_advertisements.php" class="app-count-link">View Advertisements</a>
          </div>
        <?php endif; ?>

        <?php if ($errorMsg !== ''): ?>
          <div class="alert-box"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="create_job.php">
          <section class="table-card" style="margin-bottom: 18px;">
            <div class="table-card-head">
              <div>
                <h2>Basic information</h2>
                <p>Provide a clear title and overview for students.</p>
              </div>
            </div>

            <div class="filter-bar">
              <div class="filter-group">
                <label for="job_position">Job title</label>
                <input type="text" id="job_position" name="job_position" value="<?= htmlspecialchars($formData['job_position'], ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. Research Assistant" required>
              </div>
              <div class="filter-group">
                <label for="job_category">Job category</label>
                <select id="job_category" name="job_category">
                  <option value="">Select a category</option>
                  <option value="Research &amp; Lab" <?= $formData['job_category'] === 'Research &amp; Lab' ? 'selected' : '' ?>>Research &amp; Lab</option>
                  <option value="Administrative" <?= $formData['job_category'] === 'Administrative' ? 'selected' : '' ?>>Administrative</option>
                  <option value="IT &amp; Media" <?= $formData['job_category'] === 'IT &amp; Media' ? 'selected' : '' ?>>IT &amp; Media</option>
                  <option value="Event Support" <?= $formData['job_category'] === 'Event Support' ? 'selected' : '' ?>>Event Support</option>
                </select>
              </div>
            </div>

            <div class="filter-bar">
              <div class="filter-group">
                <label for="ptj_department">PTJ department</label>
                <input type="text" id="ptj_department" value="<?= htmlspecialchars($ptjName, ENT_QUOTES, 'UTF-8') ?>" readonly>
              </div>
            </div>

            <div class="filter-group" style="margin-bottom: 0;">
              <label for="job_description">Job description</label>
              <textarea id="job_description" name="job_description" rows="3" placeholder="Describe the purpose and scope of this opportunity." style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-family:inherit;font-size:13px;"><?= htmlspecialchars($formData['job_description'], ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
          </section>

          <section class="table-card" style="margin-bottom: 18px;">
            <div class="table-card-head">
              <div>
                <h2>Schedule and compensation</h2>
                <p>Set expectations for availability and payment.</p>
              </div>
            </div>

            <div class="filter-bar">
              <div class="filter-group">
                <label for="location">Job location</label>
                <input type="text" id="location" name="location" value="<?= htmlspecialchars($formData['location'], ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. Main Campus, Bandar Melaka" required>
              </div>
              <div class="filter-group">
                <label for="working_date">Working date</label>
                <input type="date" id="working_date" name="working_date" value="<?= htmlspecialchars($formData['working_date'], ENT_QUOTES, 'UTF-8') ?>" required>
              </div>
            </div>

            <div class="filter-bar">
              <div class="filter-group">
                <label for="working_hours">Working hours</label>
                <input type="text" id="working_hours" name="working_hours" value="<?= htmlspecialchars($formData['working_hours'], ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. 12 hours / week">
              </div>
              <div class="filter-group">
                <label for="job_vacancy">Number of vacancies</label>
                <input type="number" id="job_vacancy" name="job_vacancy" min="1" max="1000" value="<?= htmlspecialchars($formData['job_vacancy'], ENT_QUOTES, 'UTF-8') ?>" required>
              </div>
            </div>

            <div class="filter-bar" style="border-bottom: none; margin-bottom: 0; padding-bottom: 0;">
              <div class="filter-group">
                <label for="payment_per_hour">Payment rate</label>
                <input type="text" id="payment_per_hour" name="payment_per_hour" value="<?= htmlspecialchars($formData['payment_per_hour'], ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. RM8.00 / hour" required>
              </div>
              <div class="filter-group">
                <label for="deadline">Application deadline</label>
                <input type="date" id="deadline" name="deadline" value="<?= htmlspecialchars($formData['deadline'], ENT_QUOTES, 'UTF-8') ?>">
              </div>
            </div>
          </section>

          <div class="table-card" style="display:flex;justify-content:flex-end;gap:10px;padding:14px 20px;">
            <a href="manage_advertisements.php" class="btn-review" style="padding:9px 16px;">Cancel</a>
            <button type="submit" class="btn-teal">Publish advertisement &rarr;</button>
          </div>
        </form>
      </main>
    </div>
  </div>
</body>
</html>