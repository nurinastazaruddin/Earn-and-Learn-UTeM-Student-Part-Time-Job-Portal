<?php
mysqli_report(MYSQLI_REPORT_OFF);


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

$totalJobs = getNumber($conn, "SELECT COUNT(*) FROM JOB_POSTING");
$openJobs = getNumber($conn, "SELECT COUNT(*) FROM JOB_POSTING WHERE JobStatus = 'Open'");
$totalApplications = getNumber($conn, "SELECT COUNT(*) FROM APPLICATION");
$activeDepartments = getNumber($conn, "SELECT COUNT(*) FROM PTJ WHERE PTJStatus = 'Registered'");

// Jobs by PTJ department
$byPtj = array();
$result = mysqli_query($conn, "SELECT PTJ.PTJCode, COUNT(JOB_POSTING.JobID) AS total FROM PTJ LEFT JOIN JOB_POSTING ON JOB_POSTING.PTJID = PTJ.PTJID GROUP BY PTJ.PTJID, PTJ.PTJCode ORDER BY PTJ.PTJID");
while ($row = mysqli_fetch_assoc($result)) {
    $byPtj[$row["PTJCode"]] = (int) $row["total"];
}
$maxPtj = 1;
if (count($byPtj) > 0 && max($byPtj) > 0) {
    $maxPtj = max($byPtj);
}

// Applications by status
$status = array("Pending" => 0, "Approved" => 0, "Rejected" => 0);
$result = mysqli_query($conn, "SELECT ApplicationStatus, COUNT(*) AS total FROM APPLICATION GROUP BY ApplicationStatus");
while ($row = mysqli_fetch_assoc($result)) {
    $status[$row["ApplicationStatus"]] = (int) $row["total"];
}
$maxStatus = max($status);
if ($maxStatus == 0) {
    $maxStatus = 1;
}

// Advertisements in the last 6 months (months without jobs stay 0)
$months = array();
for ($i = 5; $i >= 0; $i--) {
    $months[date("Y-m", strtotime("first day of -$i month"))] = 0;
}
$result = mysqli_query($conn, "SELECT DATE_FORMAT(CreatedAt, '%Y-%m') AS ym, COUNT(*) AS total FROM JOB_POSTING GROUP BY ym");
while ($row = mysqli_fetch_assoc($result)) {
    if (isset($months[$row["ym"]])) {
        $months[$row["ym"]] = (int) $row["total"];
    }
}
$maxMonth = max($months);
if ($maxMonth == 0) {
    $maxMonth = 1;
}

// Export summary downloads to CSV
if (isset($_GET["export"])) {
    header("Content-Type: text/csv");
    header("Content-Disposition: attachment; filename=platform_summary.csv");
    echo "Summary,Total\n";
    echo "Total advertisements,$totalJobs\n";
    echo "Open opportunities,$openJobs\n";
    echo "Student applications,$totalApplications\n";
    echo "Active departments,$activeDepartments\n";
    echo "\nJobs by PTJ department,Total\n";
    foreach ($byPtj as $code => $total) {
        echo "$code,$total\n";
    }
    echo "\nApplication status,Total\n";
    foreach ($status as $name => $total) {
        echo "$name,$total\n";
    }
    echo "\nMonth,Advertisements\n";
    foreach ($months as $month => $total) {
        echo date("M Y", strtotime($month . "-01")) . ",$total\n";
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Statistics | Earn &amp; Learn</title>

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


        /* ===== Reports and statistics ===== */
        .stats4 {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 24px;
        }

        .stat-card {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 26px;
        }

        .icon-box {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .teal { background: #d9f1ea; color: #0f766e; }
        .grey { background: #e6ebf2; color: #34495e; }
        .purple { background: #ebe6f6; color: #6f5aa8; }

        .label {
            font-size: 12px;
            color: #667788;
            font-weight: bold;
        }

        .number {
            font-size: 28px;
            font-weight: bold;
            line-height: 1.3;
        }

        .panels2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 24px;
        }

        .panel {
            padding: 28px;
        }

        .panel h2 {
            font-size: 19px;
            font-weight: normal;
        }

        .panel-sub {
            font-size: 12px;
            color: #667788;
            margin-bottom: 30px;
        }

        .bar-row {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 18px;
            font-size: 12px;
            color: #667788;
        }

        .bar-label {
            width: 70px;
        }

        .bar-track {
            flex: 1;
            height: 10px;
            background: #e8edf0;
            border-radius: 5px;
            overflow: hidden;
        }

        .bar-fill {
            height: 100%;
            border-radius: 5px;
        }

        .bar-count {
            width: 24px;
            text-align: right;
            color: #0f2238;
            font-weight: bold;
        }

        .fill-pending { background: #d99a2b; }
        .fill-approved { background: #17806f; }
        .fill-rejected { background: #b94a55; }
        .fill-blue { background: #2a6f8f; }

        .chart {
            display: flex;
            align-items: flex-end;
            justify-content: space-around;
            gap: 20px;
            height: 260px;
            border-bottom: 1px solid #e3e8ec;
        }

        .chart-col {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
            font-size: 12px;
            font-weight: bold;
        }

        .chart-bar {
            width: 26px;
            background: #2a7f95;
            border-radius: 4px 4px 0 0;
            margin-top: 6px;
        }

        .chart-months {
            display: flex;
            justify-content: space-around;
            gap: 20px;
            padding-top: 10px;
            font-size: 12px;
            color: #667788;
        }

        .chart-months span {
            flex: 1;
            text-align: center;
        }

        @media (max-width: 1100px) {
            .stats4 {
                grid-template-columns: 1fr 1fr;
            }

            .panels2 {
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
                    <li><a href="admin_report_and_statistics.php" class="active"><svg viewBox="0 0 24 24"><path d="M4 20V4M4 20h16M9 20v-8M14 20V8M19 20v-5"/></svg>Reports &amp; Statistics</a></li>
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
                        <p class="small-title">REPORTS &amp; STATISTICS</p>
                        <h1>Platform performance</h1>
                        <p class="subtitle">Basic summaries of jobs, applications, and PTJ activity.</p>
                    </div>
                    <a href="admin_report_and_statistics.php?export=1" class="btn-big"><svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg>Export summary</a>
                </div>

                <div class="stats4">
                    <div class="card stat-card">
                        <div class="icon-box purple"><svg viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2M3 13h18"/></svg></div>
                        <div><p class="label">Total advertisements</p><p class="number"><?php echo $totalJobs; ?></p></div>
                    </div>
                    <div class="card stat-card">
                        <div class="icon-box teal"><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg></div>
                        <div><p class="label">Open opportunities</p><p class="number"><?php echo $openJobs; ?></p></div>
                    </div>
                    <div class="card stat-card">
                        <div class="icon-box teal"><svg viewBox="0 0 24 24"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/></svg></div>
                        <div><p class="label">Student applications</p><p class="number"><?php echo $totalApplications; ?></p></div>
                    </div>
                    <div class="card stat-card">
                        <div class="icon-box grey"><svg viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 8h2M13 8h2M9 12h2M13 12h2M10 21v-4h4v4"/></svg></div>
                        <div><p class="label">Active departments</p><p class="number"><?php echo $activeDepartments; ?></p></div>
                    </div>
                </div>

                <div class="panels2">
                    <div class="card panel">
                        <h2>Jobs by PTJ department</h2>
                        <p class="panel-sub">Current advertisement distribution</p>
                        <?php foreach ($byPtj as $code => $total) { ?>
                        <div class="bar-row">
                            <span class="bar-label"><?php echo e($code); ?></span>
                            <div class="bar-track"><div class="bar-fill fill-blue" style="width: <?php echo $total / $maxPtj * 100; ?>%"></div></div>
                            <span class="bar-count"><?php echo $total; ?></span>
                        </div>
                        <?php } ?>
                    </div>

                    <div class="card panel">
                        <h2>Application status summary</h2>
                        <p class="panel-sub">All submitted applications</p>
                        <?php foreach ($status as $name => $total) { ?>
                        <div class="bar-row">
                            <span class="bar-label"><?php echo $name; ?></span>
                            <div class="bar-track"><div class="bar-fill fill-<?php echo strtolower($name); ?>" style="width: <?php echo $total / $maxStatus * 100; ?>%"></div></div>
                            <span class="bar-count"><?php echo $total; ?></span>
                        </div>
                        <?php } ?>
                    </div>
                </div>

                <div class="card panel">
                    <h2>Monthly advertisements</h2>
                    <p class="panel-sub">Basic six-month activity summary</p>
                    <div class="chart">
                        <?php foreach ($months as $month => $total) { ?>
                        <div class="chart-col">
                            <?php echo $total; ?>
                            <div class="chart-bar" style="height: <?php echo $total / $maxMonth * 180; ?>px"></div>
                        </div>
                        <?php } ?>
                    </div>
                    <div class="chart-months">
                        <?php foreach ($months as $month => $total) { ?>
                        <span><?php echo date("M", strtotime($month . "-01")); ?></span>
                        <?php } ?>
                    </div>
                </div>
            </main>
        </div>
    </div>
</body>
</html>