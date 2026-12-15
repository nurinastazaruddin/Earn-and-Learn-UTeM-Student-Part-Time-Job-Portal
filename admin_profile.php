<?php
mysqli_report(MYSQLI_REPORT_OFF);

// Connect to the database (XAMPP default login)
$conn = mysqli_connect("localhost", "root", "", "earn_and_learn");
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

$adminId = 1; // Diyana Wahidin

// Makes text safe to print in HTML
function e($text) {
    return htmlspecialchars((string) $text);
}

// Makes text safe to use in an SQL query
function clean($conn, $text) {
    return mysqli_real_escape_string($conn, trim($text));
}

// Gets one number from a COUNT query
function getNumber($conn, $sql) {
    $result = mysqli_query($conn, $sql);
    $row = mysqli_fetch_row($result);
    return (int) $row[0];
}

// Today, Yesterday or a date like 22 May 2025
function friendlyDate($dateTime) {
    $day = date("Y-m-d", strtotime($dateTime));
    if ($day == date("Y-m-d")) {
        return "Today";
    }
    if ($day == date("Y-m-d", strtotime("-1 day"))) {
        return "Yesterday";
    }
    return date("j M Y", strtotime($dateTime));
}

// Admin name, initials and unread notifications (top bar and menu)
$result = mysqli_query($conn, "SELECT * FROM HEPA WHERE HEPAID = $adminId");
$admin = mysqli_fetch_assoc($result);
$words = explode(" ", $admin["AdminName"]);
$initials = strtoupper(substr($words[0], 0, 1));
if (count($words) > 1) {
    $initials = $initials . strtoupper(substr($words[1], 0, 1));
}
$unread = getNumber($conn, "SELECT COUNT(*) FROM NOTIFICATIONS WHERE HEPAID = $adminId AND ReadStatus = 0");

$message = "";
$error = "";

if (isset($_GET["msg"]) && $_GET["msg"] == "saved") {
    $message = "Profile updated.";
}
if (isset($_GET["msg"]) && $_GET["msg"] == "password") {
    $message = "Password changed.";
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if ($_POST["action"] == "profile") {
        $name = clean($conn, $_POST["full_name"]);
        $email = clean($conn, $_POST["email"]);
        $phone = clean($conn, $_POST["phone"]);

        if ($name == "" || $email == "") {
            $error = "Please fill in your name and email.";
        } else {
            $ok = mysqli_query($conn, "UPDATE HEPA SET AdminName = '$name', Email = '$email', PhoneNumber = '$phone' WHERE HEPAID = $adminId");
            if ($ok) {
                header("Location: admin_profile.php?msg=saved");
                exit;
            }
            $error = "That email is already used by another account.";
        }
    } else {
        $current = $_POST["current_password"];
        $new = $_POST["new_password"];
        $confirm = $_POST["confirm_password"];

        if (!password_verify($current, $admin["Password"])) {
            $error = "The current password is not correct.";
        } elseif (strlen($new) < 6) {
            $error = "The new password must be at least 6 characters.";
        } elseif ($new != $confirm) {
            $error = "The new passwords do not match.";
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            mysqli_query($conn, "UPDATE HEPA SET Password = '$hash', PasswordChangedAt = NOW() WHERE HEPAID = $adminId");
            header("Location: admin_profile.php?msg=password");
            exit;
        }
    }
}

// "Last changed 42 days ago"
if ($admin["PasswordChangedAt"] == null) {
    $changedText = "Password has not been changed yet";
} else {
    $days = floor((time() - strtotime($admin["PasswordChangedAt"])) / 86400);
    $changedText = "Last changed $days days ago";
    if ($days == 0) {
        $changedText = "Last changed today";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Profile | Earn &amp; Learn</title>

    <style>
        /* ===== General ===== */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            line-height: 1.6;
            background: #f2f5f6;
            color: #0f2238;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button,
        input,
        select {
            font-family: inherit;
            font-size: 14px;
        }

        svg {
            width: 20px;
            height: 20px;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
            flex-shrink: 0;
        }

        /* ===== Layout: sidebar on the left, content on the right ===== */
        #wrapper {
            display: grid;
            grid-template-columns: 260px 1fr;
            min-height: 100vh;
        }

        #content {
            min-width: 0;
        }

        /* ===== Sidebar ===== */
        #sidebar {
            background: #112a46;
            color: #c3d0de;
            position: sticky;
            top: 0;
            height: 100vh;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 20px;
            border-bottom: 1px solid #1f3a58;
        }

        .logo {
            width: 38px;
            height: 38px;
            background: #17806f;
            border-radius: 10px;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .brand h2 {
            font-size: 15px;
            color: #ffffff;
        }

        .brand p {
            font-size: 11px;
            color: #8da2b8;
        }

        .menu-title {
            padding: 26px 24px 10px;
            font-size: 11px;
            letter-spacing: 1px;
            color: #8da2b8;
        }

        #sidebar ul {
            list-style: none;
            padding: 0 14px;
        }

        #sidebar li a {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px;
            margin-bottom: 6px;
            border-radius: 9px;
            font-size: 14px;
            font-weight: bold;
            transition: all 0.3s ease;
        }

        #sidebar li a:hover {
            background: #1a3552;
        }

        #sidebar li a.active {
            background: #173a5a;
            color: #ffffff;
            border-left: 3px solid #2bb39c;
        }

        .badge {
            margin-left: auto;
            min-width: 22px;
            height: 20px;
            padding: 0 6px;
            border-radius: 10px;
            background: #6f5aa8;
            color: #ffffff;
            font-size: 11px;
            text-align: center;
            line-height: 20px;
        }

        .side-bottom {
            margin-top: auto;
            border-top: 1px solid #1f3a58;
            padding: 16px 14px;
        }

        .logout {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 12px;
            font-size: 14px;
            font-weight: bold;
        }

        .version {
            padding: 8px 12px 0;
            font-size: 11px;
            color: #5f7791;
        }

        /* ===== Top bar ===== */
        header {
            height: 68px;
            background: #ffffff;
            border-bottom: 1px solid #e3e8ec;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 40px;
        }

        header .where {
            font-size: 13px;
            color: #667788;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 18px;
        }

        .bell {
            position: relative;
            width: 50px;
            height: 50px;
            border: 1px solid #e3e8ec;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .bell .badge {
            position: absolute;
            top: -6px;
            right: -6px;
            min-width: 18px;
            height: 18px;
            line-height: 18px;
            font-size: 10px;
            padding: 0 4px;
        }

        .admin {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #d9f1ea;
            color: #0f766e;
            font-size: 13px;
            font-weight: bold;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .admin strong {
            display: block;
            font-size: 14px;
        }

        .admin small {
            color: #667788;
            font-size: 12px;
        }

        .admin svg {
            width: 16px;
            color: #667788;
        }

        /* ===== Main content ===== */
        main {
            padding: 44px 40px 60px;
        }

        .page-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 32px;
        }

        .small-title {
            color: #0f766e;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 1px;
            margin-bottom: 12px;
        }

        h1 {
            font-size: 34px;
            font-weight: normal;
            margin-bottom: 10px;
        }

        .subtitle {
            color: #667788;
        }

        .card {
            background: #ffffff;
            border: 1px solid #e3e8ec;
            border-radius: 16px;
        }

        .notice {
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .notice-ok {
            background: #d9f1ea;
            color: #0f766e;
        }

        .notice-error {
            background: #fbe2e2;
            color: #a32c2c;
        }

        /* ===== Buttons ===== */
        .btn {
            padding: 10px 16px;
            border: 1px solid #cfd8df;
            border-radius: 8px;
            background: #ffffff;
            color: #0f766e;
            font-size: 12px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn:hover {
            background: #f4f8f8;
        }

        .btn-green {
            background: #0f766e;
            border-color: #0f766e;
            color: #ffffff;
        }

        .btn-green:hover {
            background: #0c625b;
        }

        .btn-red {
            color: #a32c2c;
            border-color: #efc4c4;
        }

        .btn-big {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 13px 22px;
            border: 1px solid #cfd8df;
            border-radius: 10px;
            background: #ffffff;
            color: #0f2238;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn-big:hover {
            background: #f4f8f8;
        }

        .btn-main {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 14px 24px;
            border: none;
            border-radius: 10px;
            background: #0f766e;
            color: #ffffff;
            font-size: 15px;
            font-weight: bold;
            box-shadow: 0 6px 14px rgba(15, 118, 110, 0.3);
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-main:hover {
            background: #0c625b;
        }

        /* ===== Table ===== */
        .table-card {
            overflow: hidden;
        }

        .table-scroll {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        th {
            text-align: left;
            font-size: 11px;
            letter-spacing: 1px;
            color: #667788;
            padding: 18px 20px;
            border-bottom: 1px solid #e3e8ec;
        }

        td {
            padding: 18px 20px;
            border-bottom: 1px solid #e3e8ec;
            color: #445568;
            font-size: 14px;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .name {
            display: block;
            color: #0f2238;
            font-weight: bold;
        }

        .small {
            display: block;
            font-size: 11px;
            color: #7d8da0;
        }

        .empty {
            text-align: center;
            padding: 40px 20px;
            color: #667788;
        }

        /* ===== Status pills ===== */
        .pill {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .pill.pending {
            background: #fdf0d2;
            color: #8a5b06;
        }

        .pill.approved,
        .pill.active,
        .pill.open,
        .pill.registered {
            background: #d9f1ea;
            color: #0f766e;
        }

        .pill.rejected {
            background: #fbe2e2;
            color: #a32c2c;
        }

        .pill.inactive,
        .pill.closed {
            background: #e8edf0;
            color: #667788;
        }

        /* ===== Popup (hidden until a button opens it) ===== */
        .popup {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 34, 56, 0.5);
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 50;
        }

        .popup.show {
            display: flex;
        }

        .popup-box {
            background: #ffffff;
            border-radius: 16px;
            width: 100%;
            max-width: 520px;
            max-height: 92vh;
            overflow-y: auto;
        }

        .popup-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 22px 24px;
            border-bottom: 1px solid #e3e8ec;
        }

        .popup-head small {
            color: #0f766e;
            font-size: 11px;
            font-weight: bold;
            letter-spacing: 1.5px;
        }

        .popup-head h2 {
            font-size: 22px;
            font-weight: normal;
        }

        .close-x {
            border: none;
            background: none;
            color: #667788;
            cursor: pointer;
        }

        .popup-body {
            padding: 20px 24px;
        }

        .popup-body label {
            display: block;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .popup-body input,
        .popup-body select {
            width: 100%;
            padding: 14px;
            border: 1px solid #cfd8df;
            border-radius: 10px;
            margin-bottom: 18px;
            background: #ffffff;
        }

        .popup-body input:read-only {
            background: #f2f5f6;
        }

        .popup-body p {
            margin-bottom: 8px;
            font-size: 14px;
        }

        .two-columns {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .message-box {
            background: #f2f5f6;
            border-radius: 10px;
            padding: 12px 14px;
            margin-top: 14px;
            font-size: 13px;
        }

        .popup-foot {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 10px;
            padding: 18px 24px;
            border-top: 1px solid #e3e8ec;
        }

        .popup-foot .btn-big,
        .popup-foot .btn-main {
            padding: 12px 20px;
            font-size: 14px;
        }

        .button-group {
            display: flex;
            gap: 10px;
        }

        /* ===== Phone screens ===== */
        @media (max-width: 800px) {
            #wrapper {
                grid-template-columns: 1fr;
            }

            #sidebar {
                position: static;
                height: auto;
            }

            header {
                padding: 0 18px;
            }

            main {
                padding: 32px 18px;
            }

            .admin div {
                display: none;
            }

            .page-top {
                flex-direction: column;
            }
        }


        /* ===== Admin profile ===== */
        .profile-grid {
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 24px;
        }

        .profile-left {
            text-align: center;
            padding: 36px 20px;
        }

        .big-avatar {
            width: 78px;
            height: 78px;
            border-radius: 50%;
            background: #d9f1ea;
            color: #0f766e;
            font-size: 24px;
            font-weight: bold;
            margin: 0 auto 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .profile-left h2 {
            font-size: 20px;
            font-weight: normal;
        }

        .profile-role {
            color: #667788;
            font-size: 13px;
            margin-bottom: 14px;
        }

        .profile-right {
            padding: 24px;
        }

        .details-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
        }

        .details-head h2 {
            font-size: 19px;
            font-weight: normal;
        }

        .details-head p {
            font-size: 12px;
            color: #667788;
        }

        .field-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            column-gap: 24px;
        }

        .field {
            padding: 18px 0;
            border-bottom: 1px solid #e3e8ec;
        }

        .field small {
            display: block;
            font-size: 10px;
            letter-spacing: 1px;
            color: #667788;
            font-weight: bold;
        }

        .field p {
            font-size: 14px;
        }

        .security {
            display: flex;
            align-items: center;
            gap: 14px;
            background: #f2f5f6;
            border-radius: 12px;
            padding: 18px 20px;
            margin-top: 22px;
        }

        .security svg {
            color: #0f766e;
        }

        .security div {
            flex: 1;
        }

        .security strong {
            display: block;
            font-size: 13px;
        }

        .security small {
            font-size: 11px;
            color: #7d8da0;
        }

        @media (max-width: 1000px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }

            .field-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .stats4,
            .mini-stats {
                grid-template-columns: 1fr;
            }

            .filter-bar {
                flex-direction: column;
            }

            .filter-bar select {
                width: 100%;
            }
        }
    </style>
</head>

<body>
    <div id="wrapper">

        <!-- Sidebar menu -->
        <aside id="sidebar">
            <div class="brand">
                <div class="logo"><svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M3 13h18"/></svg></div>
                <div>
                    <h2>EARN &amp; LEARN</h2>
                    <p>UTeM Student Job Portal</p>
                </div>
            </div>

            <p class="menu-title">ADMINISTRATION</p>
            <nav>
                <ul>
                    <li><a href="admin_dashboard.php"><svg viewBox="0 0 24 24"><path d="M3 11l9-8 9 8v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/></svg>Dashboard</a></li>
                    <li><a href="admin_user_management.php"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c2.2.6 3.5 2.4 3.5 5.5"/></svg>User Management</a></li>
                    <li><a href="admin_ptj_management.php"><svg viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 8h2M13 8h2M9 12h2M13 12h2M10 21v-4h4v4"/></svg>PTJ Management</a></li>
                    <li><a href="admin_job_monitoring.php"><svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M3 13h18"/></svg>Job Monitoring</a></li>
                    <li><a href="admin_applications.php"><svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>Application Monitoring</a></li>
                    <li><a href="admin_report_and_statistics.php"><svg viewBox="0 0 24 24"><path d="M4 20V4M4 20h16M9 20v-8M14 20V8M19 20v-5"/></svg>Reports &amp; Statistics</a></li>
                    <li><a href="admin_notifications.php"><svg viewBox="0 0 24 24"><path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/></svg>Notifications<?php if ($unread > 0) { ?><span class="badge"><?php echo $unread; ?></span><?php } ?></a></li>
                    <li><a href="admin_profile.php" class="active"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/></svg>Admin Profile</a></li>
                </ul>
            </nav>

            <div class="side-bottom">
                <a href="logout.php" class="logout"><svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>Log out</a>
                <p class="version">Earn &amp; Learn v1.0</p>
            </div>
        </aside>

        <div id="content">
            <!-- Top bar -->
            <header>
                <span class="where">HEPA Central Administration</span>
                <div class="header-right">
                    <a href="admin_notifications.php" class="bell"><svg viewBox="0 0 24 24"><path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/></svg><?php if ($unread > 0) { ?><span class="badge"><?php echo $unread; ?></span><?php } ?></a>
                    <a href="admin_profile.php" class="admin">
                        <span class="avatar"><?php echo e($initials); ?></span>
                        <div>
                            <strong><?php echo e($admin["AdminName"]); ?></strong>
                            <small>HEPA Administrator</small>
                        </div>
                        <svg viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg>
                    </a>
                </div>
            </header>

            <main>
                <div class="page-top">
                    <div>
                        <p class="small-title">ACCOUNT MANAGEMENT</p>
                        <h1>Profile information</h1>
                        <p class="subtitle">Review and update the information connected to your account.</p>
                    </div>
                </div>

                <?php if ($message != "") { ?>
                <div class="notice notice-ok"><?php echo e($message); ?></div>
                <?php } ?>
                <?php if ($error != "") { ?>
                <div class="notice notice-error"><?php echo e($error); ?></div>
                <?php } ?>

                <div class="profile-grid">
                    <div class="card profile-left">
                        <div class="big-avatar"><?php echo e($initials); ?></div>
                        <h2><?php echo e($admin["AdminName"]); ?></h2>
                        <p class="profile-role">HEPA Administrator</p>
                        <span class="pill <?php echo strtolower($admin["Status"]); ?>"><?php echo e($admin["Status"]); ?> account</span>
                    </div>

                    <div class="card profile-right">
                        <div class="details-head">
                            <div>
                                <h2>Personal details</h2>
                                <p>Keep your contact information current.</p>
                            </div>
                            <button type="button" class="btn-big" id="openProfile"><svg viewBox="0 0 24 24"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/><path d="M13.5 6.5l4 4"/></svg>Edit profile</button>
                        </div>

                        <div class="field-grid">
                            <div class="field"><small>FULL NAME</small><p><?php echo e($admin["AdminName"]); ?></p></div>
                            <div class="field"><small>UTEM ID</small><p><?php echo e($admin["UTeMID"]); ?></p></div>
                            <div class="field"><small>EMAIL ADDRESS</small><p><?php echo e($admin["Email"]); ?></p></div>
                            <div class="field"><small>DEPARTMENT / UNIT</small><p>Hal Ehwal Pelajar dan Alumni</p></div>
                            <div class="field"><small>CONTACT NUMBER</small><p><?php echo e($admin["PhoneNumber"]); ?></p></div>
                            <div class="field"><small>ACCOUNT ROLE</small><p>HEPA Administrator</p></div>
                        </div>

                        <div class="security">
                            <svg viewBox="0 0 24 24"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
                            <div>
                                <strong>Password &amp; security</strong>
                                <small><?php echo $changedText; ?></small>
                            </div>
                            <button type="button" class="btn-big" id="openPassword">Change password</button>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Edit profile popup -->
    <div class="popup" id="popupProfile">
        <form class="popup-box" method="post" action="admin_profile.php">
            <input type="hidden" name="action" value="profile">
            <div class="popup-head">
                <div>
                    <small>EARN &amp; LEARN</small>
                    <h2>Edit profile</h2>
                </div>
                <button type="button" class="close-x close-popup"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
            </div>
            <div class="popup-body">
                <label for="profileName">Full name</label>
                <input type="text" name="full_name" id="profileName" value="<?php echo e($admin["AdminName"]); ?>" required>

                <label for="profileEmail">Email address</label>
                <input type="email" name="email" id="profileEmail" value="<?php echo e($admin["Email"]); ?>" required>

                <label for="profilePhone">Contact number</label>
                <input type="text" name="phone" id="profilePhone" value="<?php echo e($admin["PhoneNumber"]); ?>">
            </div>
            <div class="popup-foot">
                <button type="button" class="btn-big close-popup">Cancel</button>
                <button type="submit" class="btn-main">Save changes</button>
            </div>
        </form>
    </div>

    <!-- Change password popup -->
    <div class="popup" id="popupPassword">
        <form class="popup-box" method="post" action="admin_profile.php">
            <input type="hidden" name="action" value="password">
            <div class="popup-head">
                <div>
                    <small>EARN &amp; LEARN</small>
                    <h2>Change password</h2>
                </div>
                <button type="button" class="close-x close-popup"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
            </div>
            <div class="popup-body">
                <label for="currentPassword">Current password</label>
                <input type="password" name="current_password" id="currentPassword" required>

                <label for="newPassword">New password</label>
                <input type="password" name="new_password" id="newPassword" required>

                <label for="confirmPassword">Confirm new password</label>
                <input type="password" name="confirm_password" id="confirmPassword" required>
            </div>
            <div class="popup-foot">
                <button type="button" class="btn-big close-popup">Cancel</button>
                <button type="submit" class="btn-main">Change password</button>
            </div>
        </form>
    </div>

    <script>
        document.getElementById("openProfile").addEventListener("click", function () {
            document.getElementById("popupProfile").classList.add("show");
        });

        document.getElementById("openPassword").addEventListener("click", function () {
            document.getElementById("popupPassword").classList.add("show");
        });

        // Every X and Cancel button closes its popup
        const closeButtons = document.querySelectorAll(".close-popup");
        for (let i = 0; i < closeButtons.length; i++) {
            closeButtons[i].addEventListener("click", function () {
                closeButtons[i].closest(".popup").classList.remove("show");
            });
        }
    </script>
</body>
</html>