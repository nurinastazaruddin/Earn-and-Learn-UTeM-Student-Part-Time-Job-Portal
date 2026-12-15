<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (isset($_SESSION['user_role'], $_SESSION['ptj_employee_id'], $_SESSION['ptj_id']) && $_SESSION['user_role'] === 'PTJ_EMPLOYEE') {
    header('Location: dashboard.php');
    exit;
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

$loginId = '';
$rememberMe = false;
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginId = trim($_POST['login_id'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $rememberMe = isset($_POST['remember_me']);

    if ($loginId === '' || $password === '') {
        $errorMsg = 'Sila masukkan ID Staf / E-mel PTJ dan kata laluan.';
    } else {
        try {
            $empCols = getTableColumns($pdo, 'PTJ_EMPLOYEE');
            $ptjCols = getTableColumns($pdo, 'PTJ');

            $empIdCol = pickColumn($empCols, ['EmployeeID', 'PTJEmployeeID', 'StaffID', 'ID']);
            $empPtjCol = pickColumn($empCols, ['PTJID', 'ptj_id']);
            $empNameCol = pickColumn($empCols, ['EmployeeName', 'FullName', 'Name']);
            $empEmailCol = pickColumn($empCols, ['Email', 'EmployeeEmail', 'PTJEmail']);
            $empStaffNoCol = pickColumn($empCols, ['StaffID', 'StaffNo', 'EmployeeNo', 'Username']);
            $empPassCol = pickColumn($empCols, ['PasswordHash', 'Password', 'PassHash']);

            $ptjIdCol = pickColumn($ptjCols, ['PTJID', 'ptj_id']);
            $ptjNameCol = pickColumn($ptjCols, ['PTJName', 'DepartmentName', 'Name']);

            $whereParts = [];
            $params = [':login_val' => $loginId];

            if ($empEmailCol) {
                $whereParts[] = "e.`{$empEmailCol}` = :login_val";
            }
            if ($empStaffNoCol && $empStaffNoCol !== $empEmailCol) {
                $whereParts[] = "e.`{$empStaffNoCol}` = :login_val";
            }
            if ($empIdCol && ctype_digit($loginId)) {
                $whereParts[] = "e.`{$empIdCol}` = :login_id_num";
                $params[':login_id_num'] = (int) $loginId;
            }

            if (empty($whereParts) || !$empPassCol || !$empPtjCol) {
                $errorMsg = 'Struktur lajur pada jadual PTJ_EMPLOYEE tidak sepadan.';
            } else {
                $selectEmpId = $empIdCol ? "e.`{$empIdCol}` AS emp_id" : "1 AS emp_id";
                $selectName = $empNameCol ? "e.`{$empNameCol}` AS emp_name" : "'' AS emp_name";
                $selectEmail = $empEmailCol ? "e.`{$empEmailCol}` AS emp_email" : "'' AS emp_email";
                $selectPtjName = ($ptjIdCol && $ptjNameCol)
                    ? "p.`{$ptjNameCol}` AS ptj_name"
                    : "'' AS ptj_name";

                $joinSql = ($ptjIdCol && $ptjNameCol)
                    ? "LEFT JOIN `PTJ` p ON e.`{$empPtjCol}` = p.`{$ptjIdCol}`"
                    : "";

                $sql = "
                    SELECT
                        {$selectEmpId},
                        e.`{$empPtjCol}` AS ptj_id,
                        {$selectName},
                        {$selectEmail},
                        e.`{$empPassCol}` AS pass_stored,
                        {$selectPtjName}
                    FROM `PTJ_EMPLOYEE` e
                    {$joinSql}
                    WHERE (" . implode(' OR ', $whereParts) . ")
                    LIMIT 1
                ";

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $user = $stmt->fetch();

                $passwordValid = false;
                if ($user) {
                    $stored = (string) ($user['pass_stored'] ?? '');
                    if ($stored !== '' && password_verify($password, $stored)) {
                        $passwordValid = true;
                    } elseif ($stored !== '' && hash_equals($stored, $password)) {
                        $passwordValid = true;
                    }
                }

                if ($user && $passwordValid) {
                    session_regenerate_id(true);
                    $_SESSION['user_role'] = 'PTJ_EMPLOYEE';
                    $_SESSION['ptj_employee_id'] = (int) $user['emp_id'];
                    $_SESSION['ptj_id'] = (int) $user['ptj_id'];
                    $_SESSION['user_name'] = (string) ($user['emp_name'] ?? '');
                    $_SESSION['user_email'] = (string) ($user['emp_email'] ?? '');
                    $_SESSION['ptj_name'] = (string) ($user['ptj_name'] ?? '');

                    header('Location: dashboard.php');
                    exit;
                } else {
                    $errorMsg = 'ID / E-mel atau kata laluan tidak sah.';
                }
            }
        } catch (PDOException $e) {
            $errorMsg = 'Ralat pangkalan data: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — Earn &amp; Learn UTeM</title>
  <link rel="stylesheet" href="css/auth.css">
</head>
<body>
  <div class="auth-split">
    <!-- Left Brand Panel -->
    <aside class="brand-panel">
      <div class="brand-top">
        <div class="brand-badge-box">EL</div>
        <div>
          <div class="brand-name">EARN &amp; LEARN</div>
          <div class="brand-caption">UTeM Student Jobs Portal</div>
        </div>
      </div>

      <div class="community-pill">UTeM community only</div>

      <div class="brand-hero">
        <h1>Campus opportunities, <span>within your reach.</span></h1>
        <p>A secure, centralised platform connecting UTeM students with trusted part-time roles across university departments.</p>
      </div>

      <div class="security-box">
        <div class="security-title">Secure role-based access</div>
        <p>Your account is protected and access is limited to your authorised workspace.</p>
      </div>
    </aside>

    <!-- Right Login Form Panel -->
    <main class="form-panel">
      <div class="form-box">
        <div class="welcome-tag">WELCOME BACK</div>
        <h2>Sign in to your account</h2>
        <p class="form-sub">Use your UTeM PTJ staff credentials.</p>

        <?php if ($errorMsg !== ''): ?>
          <div class="auth-alert"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php" novalidate>
          <div class="field-group">
            <label for="login_id"> UTeM Staff Email</label>
            <input
              type="text"
              id="login_id"
              name="login_id"
              value="<?= htmlspecialchars($loginId, ENT_QUOTES, 'UTF-8') ?>"
              placeholder="Enter your Staff ID or PTJ Email"
              required
              autofocus
            >
          </div>

          <div class="field-group">
            <label for="password">Password</label>
            <div class="password-wrap">
              <input
                type="password"
                id="password"
                name="password"
                placeholder="Enter your password"
                required
              >
              <button type="button" class="toggle-pass-btn" id="togglePassword">Show</button>
            </div>
          </div>

          <div class="options-row">
            <label class="remember-label">
              <input type="checkbox" name="remember_me" <?= $rememberMe ? 'checked' : '' ?>>
              <span>Remember me</span>
            </label>
            <span class="help-note">PTJ Staff Access</span>
          </div>

          <button type="submit" class="btn-signin">Sign in securely</button>
        </form>

        <div class="bottom-register">
          Belum mempunyai akaun PTJ? <a href="register.php">Daftar di sini</a>
        </div>
      </div>
    </main>
  </div>

  <script src="js/login.js"></script>
</body>
</html>
