<?php
session_start();
date_default_timezone_set('Asia/Bangkok'); // ตั้งค่า Time Zone

// ตรวจสอบว่าผู้ใช้เป็น Admin หรือไม่
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// การเชื่อมต่อฐานข้อมูล
if (!file_exists('db_connect.php')) {
    $servername = "localhost";
    $username = "Project";
    $password = "6540201487";
    $dbname = "project";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        die("การเชื่อมต่อฐานข้อมูลล้มเหลว: " . $conn->connect_error);
    }
} else {
    include 'db_connect.php';
}

$admin_name = 'Admin';
if (isset($_SESSION['user_email'])) {
    $email = $_SESSION['user_email'];
    $sql = "SELECT Name FROM librarystaff WHERE email = ?";
    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $admin_name = $row['Name'];
        }
        $stmt->close();
    }
}

// ----------------------------------------------------
// ⭐ PHP LOGIC: การดึงข้อมูลรายงานสถิติการใช้งานห้องตามเดือน (เดิม)
// ----------------------------------------------------

// กำหนดปีที่เลือก (ค่าเริ่มต้นคือปีปัจจุบัน)
$current_year = (int)date('Y');
$selected_year = isset($_POST['selected_year']) ? (int)$_POST['selected_year'] : $current_year;

// กำหนดช่วงปีสำหรับตัวเลือก
$start_year = $current_year - 5;
$end_year = $current_year + 1;

// 1. ดึงชื่อห้องทั้งหมด (เพื่อใช้ในการคำนวณผลรวม แม้จะไม่ได้แสดงทั้งหมดในกราฟ)
$room_names = [];
$sql_rooms = "SELECT room_name FROM study_rooms ORDER BY room_id";
$result_rooms = $conn->query($sql_rooms);
if ($result_rooms->num_rows > 0) {
    while ($row = $result_rooms->fetch_assoc()) {
        $room_names[] = $row['room_name'];
    }
}

// 2. ดึงข้อมูลสถิติการใช้งานรายเดือน
$report_data = []; // เก็บข้อมูลในรูปแบบ [month_number => [room_name => usage_count]]
$month_names_th = [
    1 => 'ม.ค.',
    2 => 'ก.พ.',
    3 => 'มี.ค.',
    4 => 'เม.ย.',
    5 => 'พ.ค.',
    6 => 'มิ.ย.',
    7 => 'ก.ค.',
    8 => 'ส.ค.',
    9 => 'ก.ย.',
    10 => 'ต.ค.',
    11 => 'พ.ย.',
    12 => 'ธ.ค.'
];
$col_totals = array_fill_keys($room_names, 0); // เก็บผลรวมรายห้อง
$grand_total = 0;

// ⭐ NEW: เก็บชื่อห้องที่มีการจองจริง
$rooms_with_reservations = [];

// SQL Query: นับจำนวนการเข้าใช้งาน (นับเฉพาะที่มีการ Check-in) ในแต่ละห้องแยกตามเดือน
$sql_report = "
    SELECT
        sr.room_name,
        MONTH(r.checkin_date) AS month,
        COUNT(r.reservation_id) AS usage_count
    FROM
        reservations r
    JOIN
        study_rooms sr ON r.room_id = sr.room_id
    WHERE
        YEAR(r.checkin_date) = ? AND 
        r.checkin_date IS NOT NULL AND 
        r.cancel_status = 'Active'
    GROUP BY
        sr.room_name, month
    ORDER BY
        month, sr.room_name
";

$stmt_report = $conn->prepare($sql_report);
if ($stmt_report) {
    $stmt_report->bind_param("i", $selected_year);
    $stmt_report->execute();
    $result_report = $stmt_report->get_result();

    if ($result_report->num_rows > 0) {
        while ($row = $result_report->fetch_assoc()) {
            $month = (int)$row['month'];
            $room_name = $row['room_name'];
            $count = (int)$row['usage_count'];

            // ⭐ NEW: เพิ่มชื่อห้องที่มีข้อมูลการจอง
            $rooms_with_reservations[$room_name] = true;

            if (!isset($report_data[$month])) {
                // เริ่มต้นข้อมูลสำหรับเดือนใหม่ด้วย 0 ทุกห้อง
                $report_data[$month] = array_fill_keys($room_names, 0);
            }

            // บันทึกจำนวนการใช้งาน
            $report_data[$month][$room_name] = $count;

            // คำนวณผลรวม
            $col_totals[$room_name] += $count;
            $grand_total += $count;
        }
    }
    $stmt_report->close();
}

// ⭐ NEW: กำหนดรายการห้องที่จะแสดงในกราฟ (เฉพาะห้องที่มีการจอง)
$display_room_names = array_keys($rooms_with_reservations);

// ----------------------------------------------------
// ⭐ EDITED: Data Preparation for Chart.js (Multi-Bar Chart: Monthly Check-ins per Room)
// ----------------------------------------------------
$chart_datasets = [];
// ชุดสีที่หลากหลาย
$colors = ['#1e88e5', '#4caf50', '#ff9800', '#f44336', '#9c27b0', '#00bcd4', '#8bc34a', '#ffeb3b', '#607d8b', '#795548', '#e91e63', '#03a9f4'];
$color_index = 0;

// เปลี่ยนการวนลูปจาก $room_names เป็น $display_room_names เพื่อแสดงเฉพาะห้องที่มีการจอง
foreach ($display_room_names as $room_name) {
    $monthly_data = [];
    for ($m = 1; $m <= 12; $m++) {
        // ดึงจำนวนการใช้งานของห้องนั้นในแต่ละเดือน (หรือ 0 หากไม่มีข้อมูล)
        // ตรวจสอบว่ามีข้อมูลเดือนนั้นและห้องนั้นอยู่ใน $report_data หรือไม่
        $monthly_data[] = $report_data[$m][$room_name] ?? 0;
    }

    $backgroundColor = $colors[$color_index % count($colors)] . 'D0'; // เพิ่มความทึบของสี
    $borderColor = $colors[$color_index % count($colors)];

    $chart_datasets[] = [
        'label' => $room_name,
        'data' => $monthly_data,
        'borderColor' => $borderColor, // กำหนดสีขอบแท่ง
        'backgroundColor' => $backgroundColor, // กำหนดสีพื้นหลังแท่ง
        'borderWidth' => 1, // เพิ่มความหนาของขอบ
    ];
    $color_index++;
}

// เตรียม JSON สำหรับ JavaScript
$chart_labels = json_encode(array_values($month_names_th));
$chart_datasets_json = json_encode($chart_datasets);


$conn->close();
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รายงานสถิติการใช้งานห้อง - Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.7.0/dist/chart.min.js"></script>
    <style>
        /* 🎨 CSS Style จาก admin_manage_rooms.php */
        body {
            font-family: 'Tahoma', sans-serif;
            background-color: #f4f7f9;
            color: #333;
            margin: 0;
            padding: 0;
        }

        .header {
            background-color: #1e88e5;
            /* สีน้ำเงิน */
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            margin: 0;
            font-size: 24px;
        }

        .user-info {
            font-size: 16px;
            margin-right: 20px;
        }

        .menu {
            position: relative;
        }

        .hamburger-icon {
            display: none;
            /* ซ่อนสำหรับ desktop */
            font-size: 24px;
            cursor: pointer;
        }

        .menu-links {
            display: flex;
            gap: 20px;
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .menu-links a {
            color: white;
            text-decoration: none;
            padding: 5px 10px;
            border-radius: 4px;
            transition: background-color 0.3s;
        }

        .menu-links a:hover,
        .menu-links a.active {
            background-color: #42a5f5;
        }

        .menu-links .logout a {
            background-color: #ff5252;
        }

        .menu-links .logout a:hover {
            background-color: #ff1744;
        }

        .container {
            padding: 30px;
            max-width: 1400px;
            margin: 20px auto;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        /* ⭐ NEW: Chart Container Styling */
        .chart-container {
            width: 100%;
            height: 500px;
            /* กำหนดความสูงเพื่อให้กราฟแสดงผลได้ดี */
            margin-top: 30px;
            padding: 20px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            background-color: #fff;
        }

        /* ⭐ END NEW */


        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .data-table th,
        .data-table td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: center;
            /* ⭐ แก้ไขให้เป็น Center สำหรับตัวเลข */
            vertical-align: middle;
        }

        .data-table th {
            background-color: #f0f0f0;
            color: #333;
            font-weight: bold;
            position: sticky;
            /* ทำให้ Header ค้าง */
            top: 0;
            z-index: 10;
        }

        .data-table th:first-child {
            text-align: left;
        }

        .data-table td:first-child {
            text-align: left;
            font-weight: bold;
        }

        .data-table tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        .data-table tr:hover {
            background-color: #f1f1f1;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .no-data {
            color: #e91e63;
            text-align: center;
            padding: 20px;
            border: 1px solid #ffcdd2;
            background-color: #fce4ec;
            border-radius: 4px;
            margin-top: 20px;
        }

        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #1e88e5;
            padding-bottom: 10px;
            margin-top: 0;
            color: #1e88e5;
        }

        .report-header h2 {
            margin: 0;
        }

        /* ฟอร์มเลือกปี */
        .year-form {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .year-form select {
            padding: 8px;
            border-radius: 4px;
            border: 1px solid #ccc;
        }

        .year-form button {
            background-color: #4caf50;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        .year-form button:hover {
            background-color: #43a047;
        }


        /* Responsive */
        @media (max-width: 768px) {
            .header {
                flex-wrap: wrap;
            }

            .user-info {
                width: 100%;
                text-align: right;
                margin-top: 10px;
            }

            .menu-links {
                display: none;
                flex-direction: column;
                position: absolute;
                top: 60px;
                right: 20px;
                background-color: #1e88e5;
                box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
                border-radius: 4px;
                width: 200px;
                z-index: 10;
            }

            .menu-links.show {
                display: flex;
            }

            .menu-links a {
                padding: 10px 20px;
                border-radius: 0;
            }

            .hamburger-icon {
                display: block;
            }

            .report-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .year-form {
                margin-top: 15px;
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <h1><i class="fas fa-chart-line"></i> รายงานสถิติ</h1>
        <div class="user-info">
            <?= htmlspecialchars($admin_name) ?>
        </div>
        <div class="menu">
            <i class="fas fa-bars hamburger-icon" onclick="toggleMenu()"></i>
            <ul class="menu-links">
                <li><a href="admin_dashboard.php"><i class="fas fa-home"></i> หน้าหลัก</a></li>
                <li><a href="admin_checkin_new.php"><i class="fas fa-sign-in-alt"></i> เช็คอิน</a></li>
                <li><a href="admin_check_rooms.php" class="active"><i class="fas fa-door-open"></i> สถานะห้อง</a></li>
                <li><a href="admin_room_reports.php"><i class="fas fa-chart-line"></i> รายงาน</a></li>
                <li><a href="admin_manage_rooms.php"><i class="fas fa-tasks"></i> จัดการห้อง</a></li>
                <li><a href="admin_opening_hours.php"><i class="fas fa-clock"></i> เวลาทำการ</a></li>
                <li><a href="admin_manage_members.php" class="active"><i class="fas fa-users-cog"></i> จัดการสมาชิก</a></li>
                <li class="logout"><a href="logout.php"><i class="fas fa-sign-out-alt"></i> ออกจากระบบ</a></li>
            </ul>
        </div>
    </div>

    <div class="container">
        <div class="report-header">
            <h2><i class="fas fa-chart-bar"></i> กราฟแสดงสถิติการใช้งานห้องตามเดือน (พ.ศ. <?= htmlspecialchars($selected_year + 543) ?>)</h2>
            <form method="POST" class="year-form">
                <label for="selected_year">เลือกปี:</label>
                <select name="selected_year" id="selected_year">
                    <?php for ($year = $end_year; $year >= $start_year; $year--): ?>
                        <option value="<?= $year ?>" <?= ($year === $selected_year) ? 'selected' : '' ?>>
                            พ.ศ. <?= htmlspecialchars($year + 543) ?> (ค.ศ. <?= htmlspecialchars($year) ?>)
                        </option>
                    <?php endfor; ?>
                </select>
                <button type="submit"><i class="fas fa-search"></i> แสดงรายงาน</button>
            </form>
        </div>

        <p style="margin-top: 15px; color: #555;">*จำนวนครั้งที่นับคือ **จำนวนการจอง** ที่มีการ **เช็คอิน** สำเร็จ</p>

        <?php if (!empty($display_room_names)): ?>
            <div class="chart-container">
                <canvas id="monthlyUsageChart"></canvas>
            </div>

            <p style="text-align: center; margin-top: 20px; font-weight: bold;">สรุปยอดรวมการใช้งานทั้งปี: <?= number_format($grand_total) ?> ครั้ง</p>
        <?php else: ?>
            <p class="no-data"><i class="fas fa-exclamation-circle"></i> ไม่มีข้อมูลการใช้งานห้องศึกษาในปี พ.ศ. <?= htmlspecialchars($selected_year + 543) ?> นี้</p>
        <?php endif; ?>
    </div>

    <script>
        function toggleMenu() {
            document.getElementById("menu-links").classList.toggle("show");
        }

        window.onclick = function(event) {
            if (!event.target.matches('.hamburger-icon') && !event.target.closest('.menu')) {
                var dropdowns = document.getElementsByClassName("menu-links");
                for (var i = 0; i < dropdowns.length; i++) {
                    var openDropdown = dropdowns[i];
                    if (openDropdown.classList.contains('show')) {
                        openDropdown.classList.remove('show');
                    }
                }
            }
        }

        // ----------------------------------------------------
        // ⭐ EDITED: Chart.js Rendering Logic (Bar Chart)
        // ----------------------------------------------------
        document.addEventListener('DOMContentLoaded', function() {
            const chartLabels = <?= $chart_labels ?>; // ['ม.ค.', 'ก.พ.', ...]
            const chartDatasets = <?= $chart_datasets_json ?>; // [{label: 'Room 1', data: [10, 20, ...]}, ...]

            if (chartDatasets.length > 0) {
                const ctx = document.getElementById('monthlyUsageChart').getContext('2d');
                new Chart(ctx, {
                    type: 'bar', // กำหนดเป็นกราฟแท่ง
                    data: {
                        labels: chartLabels,
                        datasets: chartDatasets
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    boxWidth: 15,
                                    padding: 20
                                }
                            },
                            title: {
                                display: true,
                                text: 'กราฟแสดงสถิติการใช้งานห้องตามเดือน (จำนวนครั้งที่ Check-in)',
                                font: {
                                    size: 16
                                }
                            },
                            tooltip: {
                                mode: 'nearest',
                                intersect: true,
                                callbacks: {
                                    title: function(tooltipItems) {
                                        // แสดงชื่อเดือน
                                        return 'เดือน ' + tooltipItems[0].label;
                                    },
                                    label: function(context) {
                                        let label = context.dataset.label || '';
                                        if (label) {
                                            label += ': ';
                                        }
                                        label += context.parsed.y + ' ครั้ง';
                                        return label;
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                title: {
                                    display: true,
                                    text: 'เดือน'
                                },
                                stacked: false,
                            },
                            y: {
                                beginAtZero: true,
                                title: {
                                    display: true,
                                    text: 'จำนวนการใช้งาน (ครั้ง)'
                                },
                                ticks: {
                                    // บังคับให้แสดงผลเป็นจำนวนเต็มเท่านั้น
                                    callback: function(value) {
                                        if (value % 1 === 0) {
                                            return value;
                                        }
                                    }
                                },
                                stacked: false,
                            }
                        }
                    }
                });
            }
        });
        // ----------------------------------------------------
    </script>
</body>

</html>