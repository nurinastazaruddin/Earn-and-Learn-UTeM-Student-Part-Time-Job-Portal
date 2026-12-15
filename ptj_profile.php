<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_role'], $_SESSION['ptj_employee_id'], $_SESSION['ptj_id']) || $_SESSION['user_role'] !== 'PTJ_EMPLOYEE') {
    header('Location: login.php');
    exit;
}

$empId = (int) $_SESSION['ptj_employee_id'];
$ptjId = (int) $_SESSION['ptj_id'];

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

$profile = [
    'rep_name'  => $_SESSION['user_name'] ?? '',
    'staff_id'  => (string) $empId,
    'email'     => $_SESSION['user_email'] ?? '',
    'phone'     => '',
    'ptj_name'  => $_SESSION['ptj_name'] ?? '',
    'ptj_code'  => '',
];

try {
    $empCols = getTableColumns($pdo, 'PTJ_EMPLOYEE');
    $ptjCols = getTableColumns($pdo, 'PTJ');

    $empPkCol    = pickColumn($empCols, ['EmployeeID', 'PTJEmployeeID', 'StaffID', 'ID']);
    $empNameCol  = pickColumn($empCols, ['EmployeeName', 'FullName', 'Name']);
    $empEmailCol = pickColumn($empCols, ['Email', 'EmployeeEmail', 'PTJEmail']);
    $empPhoneCol = pickColumn($empCols, ['Phone', 'PhoneNo', 'ContactNo', 'ContactNumber', 'TelNo']);
    $empStaffCol = pickColumn($empCols, ['StaffID', 'StaffNo', 'EmployeeNo']);

    $ptjPkCol    = pickColumn($ptjCols, ['PTJID', 'ptj_id']);
    $ptjNameCol  = pickColumn($ptjCols, ['PTJName', 'DepartmentName', 'Name']);
    $ptjCodeCol  = pickColumn($ptjCols, ['PTJCode', 'Code', 'DepartmentCode']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $empPkCol) {
        $newName  = trim($_POST['rep_name'] ?? '');
        $newEmail = trim($_POST['email'] ?? '');
        $newPhone = trim($_POST['phone'] ?? '');

        if ($newName === '') {
            $errorMsg = 'Representative Name tidak boleh kosong.';
        } else {
            $sets = [];
            $params = [':emp_id' => $empId];

            if ($empNameCol) {
                $sets[] = "`{$empNameCol}` = :rep_name";
                $params[':rep_name'] = $newName;
            }
            if ($empEmailCol) {
                $sets[] = "`{$empEmailCol}` = :email";
                $params[':email'] = $newEmail;
            }
            if ($empPhoneCol) {
                $sets[] = "`{$empPhoneCol}` = :phone";
                $params[':phone'] = $newPhone;
            }

            if (!empty($sets)) {
                $upd = $pdo->prepare("UPDATE `PTJ_EMPLOYEE` SET " . implode(', ', $sets) . " WHERE `{$empPkCol}` = :emp_id");
                $upd->execute($params);

                $_SESSION['user_name'] = $newName;
                if ($empEmailCol) {
                    $_SESSION['user_email'] = $newEmail;
                }
                $successMsg = 'Maklumat profil berjaya disimpan.';
            }
        }
    }

    if ($empPkCol) {
        $selName  = $empNameCol ? "e.`{$empNameCol}` AS rep_name" : "'' AS rep_name";
        $selEmail = $empEmailCol ? "e.`{$empEmailCol}` AS email" : "'' AS email";
        $selPhone = $empPhoneCol ? "e.`{$empPhoneCol}` AS phone" : "'' AS phone";
        $selStaff = $empStaffCol ? "e.`{$empStaffCol}` AS staff_no" : "e.`{$empPkCol}` AS staff_no";

        $selPtjName = ($ptjPkCol && $ptjNameCol) ? "p.`{$ptjNameCol}` AS ptj_name" : "'' AS ptj_name";
        $selPtjCode = ($ptjPkCol && $ptjCodeCol) ? "p.`{$ptjCodeCol}` AS ptj_code" : "'' AS ptj_code";
        $joinPtj    = ($ptjPkCol && ($ptjNameCol || $ptjCodeCol)) ? "LEFT JOIN `PTJ` p ON e.`PTJID` = p.`{$ptjPkCol}`" : "";

        $stmt = $pdo->prepare("
            SELECT {$selName}, {$selEmail}, {$selPhone}, {$selStaff}, {$selPtjName}, {$selPtjCode}
            FROM `PTJ_EMPLOYEE` e
            {$joinPtj}
            WHERE e.`{$empPkCol}` = :emp_id
            LIMIT 1
        ");
        $stmt->execute([':emp_id' => $empId]);
        $row = $stmt->fetch();

        if ($row) {
            $profile['rep_name'] = (string) ($row['rep_name'] ?? '');
            $profile['staff_id'] = (string) ($row['staff_no'] ?? $empId);
            $profile['email']    = (string) ($row['email'] ?? '');
            $profile['phone']    = (string) ($row['phone'] ?? '');
            $profile['ptj_name'] = (string) ($row['ptj_name'] ?? ($ptjName ?? ''));
            $profile['ptj_code'] = (string) ($row['ptj_code'] ?? '');
            $_SESSION['ptj_name'] = $profile['ptj_name'];
        }
    }
} catch (PDOException $e) {
    $errorMsg = 'Ralat pangkalan data: ' . $e->getMessage();
}

$ptjName = $profile['ptj_name'];
$employeeName = $profile['rep_name'];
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>PTJ Profile — Earn &amp; Learn UTeM</title>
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
        <a href="notifications.php" class="nav-item"><span>Notifications</span></a>
        <a href="ptj_profile.php" class="nav-item active"><span>PTJ Profile</span></a>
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
            <div class="eyebrow">PTJ PROFILE</div>
            <h1>PTJ Profile</h1>
            <p class="subtitle">View and manage your PTJ representative profile information.</p>
          </div>
        </div>

        <?php if ($successMsg !== ''): ?>
          <div class="alert-success"><?= htmlspecialchars($successMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if ($errorMsg !== ''): ?>
          <div class="alert-box"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="filter-bar" style="border-bottom:none;margin-bottom:18px;padding-bottom:0;">
          <div class="dept-banner" style="margin-bottom:0;flex:1;">
            <div class="dept-left">
              <div class="avatar-circle" style="width:44px;height:44px;font-size:14px;"><?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?></div>
              <div>
                <div class="eyebrow-sm">Representative Name</div>
                <div class="dept-name"><?= htmlspecialchars($profile['rep_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <span class="status-pill-active" style="margin-top:6px;display:inline-block;">PTJ Representative</span>
              </div>
            </div>
          </div>

          <div class="dept-banner" style="margin-bottom:0;flex:1;">
            <div class="dept-left">
              <div class="dept-badge-box">PTJ</div>
              <div>
                <div class="eyebrow-sm">Department</div>
                <div class="dept-name"><?= htmlspecialchars($profile['ptj_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php if ($profile['ptj_code'] !== ''): ?>
                  <div class="dept-sub">PTJ Code: <?= htmlspecialchars($profile['ptj_code'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <section class="table-card">
          <div class="table-card-head">
            <div>
              <h2>Edit Profile Information</h2>
              <p>Update your personal and department details.</p>
            </div>
          </div>

          <form method="POST" action="ptj_profile.php">
            <div class="filter-bar">
              <div class="filter-group">
                <label for="rep_name">Representative Name</label>
                <input type="text" id="rep_name" name="rep_name" value="<?= htmlspecialchars($profile['rep_name'], ENT_QUOTES, 'UTF-8') ?>" required>
              </div>
              <div class="filter-group">
                <label for="staff_id">Staff ID</label>
                <input type="text" id="staff_id" value="<?= htmlspecialchars($profile['staff_id'], ENT_QUOTES, 'UTF-8') ?>" readonly>
              </div>
            </div>

            <div class="filter-bar">
              <div class="filter-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars($profile['email'], ENT_QUOTES, 'UTF-8') ?>">
              </div>
              <div class="filter-group">
                <label for="department">Department</label>
                <input type="text" id="department" value="<?= htmlspecialchars($profile['ptj_name'], ENT_QUOTES, 'UTF-8') ?>" readonly>
              </div>
            </div>

            <div class="filter-bar" style="border-bottom:none;">
              <div class="filter-group" style="max-width:50%;">
                <label for="phone">Contact Number</label>
                <input type="text" id="phone" name="phone" value="<?= htmlspecialchars($profile['phone'], ENT_QUOTES, 'UTF-8') ?>">
              </div>
            </div>

            <div style="display:flex;justify-content:flex-end;">
              <button type="submit" class="btn-teal">Save changes</button>
            </div>
          </form>
        </section>
      </main>
    </div>
  </div>
</body>
</html>
