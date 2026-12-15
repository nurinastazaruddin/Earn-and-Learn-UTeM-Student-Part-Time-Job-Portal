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

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $action = $_POST["action"];
    $role = $_POST["role"];
    $name = clean($conn, $_POST["full_name"] ?? "");
    $faculty = clean($conn, $_POST["faculty"] ?? "");
    $key = clean($conn, $_POST["key"] ?? "");

    // Which table the role belongs to
    if ($role == "Student") {
        $table = "STUDENT";
        $keyColumn = "StudentMatric";
        $nameColumn = "StudentName";
    } elseif ($role == "PTJ Representative") {
        $table = "PTJ_EMPLOYEE";
        $keyColumn = "PTJEmployeeID";
        $nameColumn = "PTJEmployeeName";
    } else {
        $table = "HEPA";
        $keyColumn = "HEPAID";
        $nameColumn = "AdminName";
    }

    if ($action == "create") {
        $utemId = clean($conn, $_POST["utem_id"]);
        $email = strtolower($utemId) . "@utem.edu.my";
        $password = password_hash("password", PASSWORD_DEFAULT);

        if ($name == "" || $utemId == "") {
            $error = "Please fill in the full name and UTeM ID.";
        } else {
            if ($role == "Student") {
                $ok = mysqli_query($conn, "INSERT INTO STUDENT (StudentMatric, StudentName, Email, Faculty, PhoneNumber, Password, Programme) VALUES ('$utemId', '$name', '$email', '$faculty', '-', '$password', '-')");
            } elseif ($role == "PTJ Representative") {
                // The PTJ is found with the code typed in Faculty / unit (PTJ 1 if not found)
                $result = mysqli_query($conn, "SELECT PTJID FROM PTJ WHERE PTJCode = '$faculty'");
                $ptjId = 1;
                if (mysqli_num_rows($result) > 0) {
                    $ptjId = mysqli_fetch_assoc($result)["PTJID"];
                }
                $ok = mysqli_query($conn, "INSERT INTO PTJ_EMPLOYEE (PTJID, PTJEmployeeName, Email, PhoneNumber, Password, UTeMID, Faculty) VALUES ($ptjId, '$name', '$email', '-', '$password', '$utemId', '$faculty')");
            } else {
                $ok = mysqli_query($conn, "INSERT INTO HEPA (AdminName, Email, PhoneNumber, Password, UTeMID) VALUES ('$name', '$email', '-', '$password', '$utemId')");
            }

            if ($ok) {
                header("Location: admin_user_management.php");
                exit;
            }
            $error = "The account could not be created. The UTeM ID or email may already exist.";
        }
    } elseif ($action == "edit") {
        $sql = "UPDATE $table SET $nameColumn = '$name' WHERE $keyColumn = '$key'";
        if ($role != "HEPA Administrator") {
            $sql = "UPDATE $table SET $nameColumn = '$name', Faculty = '$faculty' WHERE $keyColumn = '$key'";
        }
        mysqli_query($conn, $sql);
        header("Location: admin_user_management.php");
        exit;
    } elseif ($action == "toggle") {
        // An admin cannot deactivate their own account
        if (!($role == "HEPA Administrator" && $key == $adminId)) {
            mysqli_query($conn, "UPDATE $table SET Status = IF(Status = 'Active', 'Inactive', 'Active') WHERE $keyColumn = '$key'");
        }
        header("Location: admin_user_management.php");
        exit;
    }
}

// Students, PTJ representatives and admins in one list
$sql = "SELECT 'Student' AS Role, StudentMatric AS UserKey, StudentMatric AS UtemId, StudentName AS FullName, Email, Faculty, Status FROM STUDENT
        UNION ALL
        SELECT 'PTJ Representative', PTJEmployeeID, UTeMID, PTJEmployeeName, Email, Faculty, Status FROM PTJ_EMPLOYEE
        UNION ALL
        SELECT 'HEPA Administrator', HEPAID, UTeMID, AdminName, Email, 'HEPA', Status FROM HEPA";
$users = mysqli_query($conn, $sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management | Earn &amp; Learn</title>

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


        /* ===== User management ===== */
        .filter-bar {
            display: flex;
            gap: 16px;
            padding: 16px;
            margin-bottom: 24px;
        }

        .search-box {
            flex: 1;
            position: relative;
        }

        .search-box svg {
            position: absolute;
            top: 15px;
            left: 16px;
            color: #667788;
        }

        .search-box input {
            width: 100%;
            padding: 15px 16px 15px 46px;
            border: 1px solid #cfd8df;
            border-radius: 10px;
        }

        .filter-bar select {
            width: 220px;
            padding: 15px 16px;
            border: 1px solid #cfd8df;
            border-radius: 10px;
            background: #ffffff;
        }

        .actions {
            display: flex;
            gap: 8px;
        }

        .icon-btn {
            width: 36px;
            height: 36px;
            border: 1px solid #cfd8df;
            border-radius: 8px;
            background: #ffffff;
            color: #0f2238;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        .icon-btn:hover {
            background: #f4f8f8;
        }

        .icon-btn svg {
            width: 17px;
            height: 17px;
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
                    <li><a href="admin_user_management.php" class="active"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c2.2.6 3.5 2.4 3.5 5.5"/></svg>User Management</a></li>
                    <li><a href="admin_ptj_management.php"><svg viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 8h2M13 8h2M9 12h2M13 12h2M10 21v-4h4v4"/></svg>PTJ Management</a></li>
                    <li><a href="admin_job_monitoring.php"><svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M3 13h18"/></svg>Job Monitoring</a></li>
                    <li><a href="admin_applications.php"><svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>Application Monitoring</a></li>
                    <li><a href="admin_report_and_statistics.php"><svg viewBox="0 0 24 24"><path d="M4 20V4M4 20h16M9 20v-8M14 20V8M19 20v-5"/></svg>Reports &amp; Statistics</a></li>
                    <li><a href="admin_notifications.php"><svg viewBox="0 0 24 24"><path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4zM10 21h4"/></svg>Notifications<?php if ($unread > 0) { ?><span class="badge"><?php echo $unread; ?></span><?php } ?></a></li>
                    <li><a href="admin_profile.php"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/></svg>Admin Profile</a></li>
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
                        <p class="small-title">USER &amp; ACCESS MANAGEMENT</p>
                        <h1>Registered users</h1>
                        <p class="subtitle">Manage student, PTJ representative, and administrator accounts.</p>
                    </div>
                    <button type="button" class="btn-main" id="openCreate"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>Create account</button>
                </div>

                <?php if ($error != "") { ?>
                <div class="notice notice-error"><?php echo e($error); ?></div>
                <?php } ?>

                <div class="card filter-bar">
                    <div class="search-box">
                        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.5-4.5"/></svg>
                        <input type="text" id="searchBox" placeholder="Search name or UTeM ID...">
                    </div>
                    <select id="roleFilter">
                        <option value="">All roles</option>
                        <option>Student</option>
                        <option>PTJ Representative</option>
                        <option>HEPA Administrator</option>
                    </select>
                </div>

                <div class="card table-card"><div class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>USER</th>
                                <th>UTEM ID</th>
                                <th>ROLE</th>
                                <th>FACULTY / UNIT</th>
                                <th>STATUS</th>
                                <th>ACTIONS</th>
                            </tr>
                        </thead>
                        <tbody id="userBody">
                            <?php while ($row = mysqli_fetch_assoc($users)) { ?>
                            <tr>
                                <td><span class="name"><?php echo e($row["FullName"]); ?></span><span class="small"><?php echo e($row["Email"]); ?></span></td>
                                <td class="utem-id"><?php echo e($row["UtemId"]); ?></td>
                                <td class="role"><?php echo e($row["Role"]); ?></td>
                                <td class="faculty"><?php echo e($row["Faculty"]); ?></td>
                                <td><span class="pill <?php echo strtolower($row["Status"]); ?>"><?php echo e($row["Status"]); ?></span></td>
                                <td>
                                    <div class="actions">
                                        <button type="button" class="icon-btn btn-edit" value="<?php echo e($row["UserKey"]); ?>" title="Edit"><svg viewBox="0 0 24 24"><path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/><path d="M13.5 6.5l4 4"/></svg></button>
                                        <?php if (!($row["Role"] == "HEPA Administrator" && $row["UserKey"] == $adminId)) { ?>
                                            <?php if ($row["Status"] == "Active") { ?>
                                            <button type="button" class="icon-btn btn-toggle" value="<?php echo e($row["UserKey"]); ?>" title="Deactivate"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
                                            <?php } else { ?>
                                            <button type="button" class="icon-btn btn-toggle" value="<?php echo e($row["UserKey"]); ?>" title="Activate"><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg></button>
                                            <?php } ?>
                                        <?php } ?>
                                    </div>
                                </td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div></div>
            </main>
        </div>
    </div>

    <!-- Create / edit account popup -->
    <div class="popup" id="popupUser">
        <form class="popup-box" method="post" action="admin_user_management.php">
            <input type="hidden" name="action" id="userAction" value="create">
            <input type="hidden" name="key" id="userKey">
            <input type="hidden" name="role" id="roleHidden" value="Student">

            <div class="popup-head">
                <div>
                    <small>EARN &amp; LEARN</small>
                    <h2 id="userTitle">Create user account</h2>
                </div>
                <button type="button" class="close-x close-popup"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
            </div>

            <div class="popup-body">
                <label for="fullName">Full name</label>
                <input type="text" name="full_name" id="fullName" required>

                <label for="utemId">UTeM ID</label>
                <input type="text" name="utem_id" id="utemId" required>

                <div class="two-columns">
                    <div>
                        <label for="roleSelect">Account role</label>
                        <select id="roleSelect">
                            <option>Student</option>
                            <option>PTJ Representative</option>
                            <option>HEPA Administrator</option>
                        </select>
                    </div>
                    <div>
                        <label for="faculty">Faculty / unit</label>
                        <input type="text" name="faculty" id="faculty" value="FTMK">
                    </div>
                </div>
            </div>

            <div class="popup-foot">
                <button type="button" class="btn-big close-popup">Cancel</button>
                <button type="submit" class="btn-main" id="userSubmit">Create account</button>
            </div>
        </form>
    </div>

    <!-- Activate / deactivate -->
    <form id="toggleForm" method="post" action="admin_user_management.php">
        <input type="hidden" name="action" value="toggle">
        <input type="hidden" name="role" id="toggleRole">
        <input type="hidden" name="key" id="toggleKey">
    </form>

    <script>
        const popupUser = document.getElementById("popupUser");
        const roleSelect = document.getElementById("roleSelect");

        // The select has no name, so its value is copied into the hidden field
        roleSelect.addEventListener("change", function () {
            document.getElementById("roleHidden").value = roleSelect.value;
        });

        // Create account
        document.getElementById("openCreate").addEventListener("click", function () {
            document.getElementById("userTitle").textContent = "Create user account";
            document.getElementById("userAction").value = "create";
            document.getElementById("userKey").value = "";
            document.getElementById("fullName").value = "";
            document.getElementById("utemId").value = "";
            document.getElementById("utemId").readOnly = false;
            roleSelect.value = "Student";
            roleSelect.disabled = false;
            document.getElementById("roleHidden").value = "Student";
            document.getElementById("faculty").value = "FTMK";
            document.getElementById("userSubmit").textContent = "Create account";
            popupUser.classList.add("show");
        });

        // Edit account: the form is filled with the data of the row
        function openEdit(row, key) {
            const role = row.querySelector(".role").textContent;
            document.getElementById("userTitle").textContent = "Edit user account";
            document.getElementById("userAction").value = "edit";
            document.getElementById("userKey").value = key;
            document.getElementById("fullName").value = row.querySelector(".name").textContent;
            document.getElementById("utemId").value = row.querySelector(".utem-id").textContent;
            document.getElementById("utemId").readOnly = true;
            roleSelect.value = role;
            roleSelect.disabled = true;
            document.getElementById("roleHidden").value = role;
            document.getElementById("faculty").value = row.querySelector(".faculty").textContent;
            document.getElementById("userSubmit").textContent = "Save changes";
            popupUser.classList.add("show");
        }

        // Activate or deactivate an account
        function toggleUser(row, key) {
            const name = row.querySelector(".name").textContent;
            let word = "deactivate";
            if (row.querySelector(".pill").textContent === "Inactive") {
                word = "activate";
            }
            if (confirm(`Do you want to ${word} the account of ${name}?`)) {
                document.getElementById("toggleRole").value = row.querySelector(".role").textContent;
                document.getElementById("toggleKey").value = key;
                document.getElementById("toggleForm").submit();
            }
        }

        const editButtons = document.querySelectorAll(".btn-edit");
        for (let i = 0; i < editButtons.length; i++) {
            editButtons[i].addEventListener("click", function () {
                openEdit(editButtons[i].closest("tr"), editButtons[i].value);
            });
        }

        const toggleButtons = document.querySelectorAll(".btn-toggle");
        for (let i = 0; i < toggleButtons.length; i++) {
            toggleButtons[i].addEventListener("click", function () {
                toggleUser(toggleButtons[i].closest("tr"), toggleButtons[i].value);
            });
        }

        // Search box and role filter
        function filterUsers() {
            const search = document.getElementById("searchBox").value.toLowerCase();
            const role = document.getElementById("roleFilter").value;
            const rows = document.querySelectorAll("#userBody tr");

            for (let i = 0; i < rows.length; i++) {
                const rowText = rows[i].textContent.toLowerCase();
                const rowRole = rows[i].querySelector(".role").textContent;

                if (rowText.includes(search) && (role === "" || rowRole === role)) {
                    rows[i].style.display = "";
                } else {
                    rows[i].style.display = "none";
                }
            }
        }

        document.getElementById("searchBox").addEventListener("input", filterUsers);
        document.getElementById("roleFilter").addEventListener("change", filterUsers);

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