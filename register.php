<?php
session_start();
require_once __DIR__ . '/config/db.php';

$error = '';
$success = '';
$ptjList = [];

$formData = [
    'ptj_id' => '',
    'employee_name' => '',
    'email' => '',
];

try {
    $ptjStmt = $pdo->query("SELECT `PTJID`, `PTJName` FROM `PTJ` ORDER BY `PTJName` ASC");
    $ptjList = $ptjStmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Gagal memuatkan senarai PTJ daripada pangkalan data.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['ptj_id'] = trim($_POST['ptj_id'] ?? '');
    $formData['employee_name'] = trim($_POST['employee_name'] ?? '');
    $formData['email'] = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($formData['ptj_id'] === '' || $formData['employee_name'] === '' || $formData['email'] === '' || $password === '' || $confirmPassword === '') {
        $error = 'Sila lengkapkan semua medan yang diperlukan.';
    } elseif (!filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Format e-mel tidak sah.';
    } elseif (strlen($password) < 6) {
        $error = 'Kata laluan sekurang-kurangnya 6 aksara.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Kata laluan dan pengesahan kata laluan tidak sepadan.';
    } else {
        try {
            // Semak jika e-mel sudah berdaftar
            $checkStmt = $pdo->prepare("SELECT `PTJEmployeeID` FROM `PTJ_EMPLOYEE` WHERE `Email` = :email LIMIT 1");
            $checkStmt->execute([':email' => $formData['email']]);

            if ($checkStmt->fetch()) {
                $error = 'E-mel ini sudah didaftarkan dalam sistem PTJ.';
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $insertStmt = $pdo->prepare("
                    INSERT INTO `PTJ_EMPLOYEE` (`PTJID`, `PTJEmployeeName`, `Email`, `Password`)
                    VALUES (:ptj_id, :employee_name, :email, :password)
                ");
                $insertStmt->execute([
                    ':ptj_id' => (int) $formData['ptj_id'],
                    ':employee_name' => $formData['employee_name'],
                    ':email' => $formData['email'],
                    ':password' => $hashedPassword,
                ]);

                $success = 'Pendaftaran staf PTJ berjaya! Anda kini boleh log masuk.';
                $formData = [
                    'ptj_id' => '',
                    'employee_name' => '',
                    'email' => '',
                ];
            }
        } catch (PDOException $e) {
            $error = 'Ralat semasa menyimpan rekod pendaftaran.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Daftar Akaun PTJ — Earn &amp; Learn UTeM</title>
  <link rel="stylesheet" href="css/auth.css">
</head>
<body>
  <main class="register-wrapper">
    <section class="register-card">
      <div class="register-header">
        <h1>Daftar Staf PTJ</h1>
        <p>Earn &amp; Learn PTJ Portal — UTeM</p>
      </div>

      <?php if ($error !== ''): ?>
        <div class="alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <?php if ($success !== ''): ?>
        <div class="alert-success">
          <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
          <a href="login.php">Pergi ke Log Masuk</a>
        </div>
      <?php endif; ?>

      <form method="POST" action="register.php" novalidate>
        <div class="form-group">
          <label for="ptj_id">Pusat Tanggungjawab (PTJ)</label>
          <select id="ptj_id" name="ptj_id" required>
            <option value="">-- Pilih PTJ --</option>
            <?php foreach ($ptjList as $ptj): ?>
              <option
                value="<?= (int) $ptj['PTJID'] ?>"
                <?= (string) $formData['ptj_id'] === (string) $ptj['PTJID'] ? 'selected' : '' ?>
              >
                <?= htmlspecialchars($ptj['PTJName'], ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="employee_name">Nama Penuh Staf</label>
          <input
            type="text"
            id="employee_name"
            name="employee_name"
            value="<?= htmlspecialchars($formData['employee_name'], ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Contoh: Nurul Huda binti Ahmad"
            required
          >
        </div>

        <div class="form-group">
          <label for="email">E-mel Rasmi PTJ</label>
          <input
            type="email"
            id="email"
            name="email"
            value="<?= htmlspecialchars($formData['email'], ENT_QUOTES, 'UTF-8') ?>"
            placeholder="contoh@utem.edu.my"
            required
          >
        </div>

        <div class="form-group">
          <label for="password">Kata Laluan</label>
          <input
            type="password"
            id="password"
            name="password"
            placeholder="Sekurang-kurangnya 6 aksara"
            required
          >
        </div>

        <div class="form-group">
          <label for="confirm_password">Sahkan Kata Laluan</label>
          <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            placeholder="Taip semula kata laluan"
            required
          >
        </div>

        <button type="submit" class="btn-submit">Daftar Akaun</button>
      </form>

      <div class="register-footer">
        <span>Sudah mempunyai akaun?</span>
        <a href="login.php">Log masuk di sini</a>
      </div>
    </section>
  </main>
</body>
</html>