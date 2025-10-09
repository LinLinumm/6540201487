<?php
session_start();
// ⬅️ NEW: ตั้งค่า Time Zone ให้ถูกต้อง
date_default_timezone_set('Asia/Bangkok');

// ตรวจสอบว่าผู้ใช้เป็น Admin หรือไม่
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// ตรวจสอบว่าไฟล์ db_connect.php มีอยู่จริง
if (!file_exists('db_connect.php')) {
    // หากไม่มีไฟล์ db_connect.php ให้ทำการเชื่อมต่อฐานข้อมูลโดยตรง (ตามตัวอย่างที่มักใช้)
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
    $sql = "SELECT first_name, last_name FROM librarystaff WHERE email = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $admin_name = $row['first_name'] . ' ' . $row['last_name'];
        }
        $stmt->close();
    }
}

// ----------------------------------------------------
// ⭐ LOGIC: ดึงข้อมูลห้องและการจองที่ Active
// ----------------------------------------------------
$rooms = [];
$reserved_rooms = [];
$current_time_dt = new DateTime();
$current_time_str = $current_time_dt->format('Y-m-d H:i:s');

// 1. ดึงข้อมูลห้องทั้งหมด
$sql_rooms = "SELECT room_id, room_name, capacity FROM study_rooms ORDER BY room_id";
$result_rooms = $conn->query($sql_rooms);
if ($result_rooms->num_rows > 0) {
    while ($row = $result_rooms->fetch_assoc()) {
        $rooms[] = $row;
    }
}

// 2. ดึงข้อมูลการจองที่กำลังใช้งานอยู่ (Active)
// ✅ MODIFIED: เพิ่ม Subquery เพื่อตรวจสอบว่ามีการบันทึกข้อมูลใน roombookings หรือไม่
$sql_reserved = "SELECT 
                    r.reservation_id, r.room_id, r.checkout_time, r.Email, r.checkin_date, r.checkin_time,
                    m.name_prefix, m.first_name, m.last_name, m.student_id,
                    (SELECT COUNT(rb.reservation_id) FROM roombookings rb WHERE rb.reservation_id = r.reservation_id) AS checked_in_count
                 FROM reservations r
                 JOIN member m ON r.Email = m.Email
                 WHERE r.cancel_status = 'Active' 
                 ORDER BY r.checkout_time ASC";

$result_reserved = $conn->query($sql_reserved);

if ($result_reserved && $result_reserved->num_rows > 0) {
    while ($row_reserved = $result_reserved->fetch_assoc()) {
        $room_id = $row_reserved['room_id'];

        // ใช้การจองที่สิ้นสุดไกลที่สุดเพื่อกำหนดสถานะ "ไม่ว่าง"
        if (!isset($reserved_rooms[$room_id]) || (new DateTime($row_reserved['checkout_time']) > new DateTime($reserved_rooms[$room_id]['checkout_time']))) {
            $reserved_rooms[$room_id] = $row_reserved;

            // ✅ MODIFIED LOGIC: สถานะเช็คอินจะนับว่าสำเร็จก็ต่อเมื่อมีข้อมูลใน roombookings > 0
            $reserved_rooms[$room_id]['is_checked_in_db'] = ($row_reserved['checked_in_count'] > 0);

            $reserved_rooms[$room_id]['student_name'] = trim($row_reserved['name_prefix'] . ' ' . $row_reserved['first_name'] . ' ' . $row_reserved['last_name']);
        }
    }
}

// ----------------------------------------------------
// ⭐ END LOGIC
// ----------------------------------------------------

// ❗ OLD: $conn->close(); ถูกลบออกจากตรงนี้แล้ว เพื่อให้สามารถเรียกใช้ DB ในลูปแสดงผลได้

?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตรวจสอบสถานะห้อง (Admin)</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* NEW STYLES: เพิ่มสไตล์สำหรับสถานะห้อง */
        body {
            font-family: 'Tahoma', sans-serif;
            background-color: #f4f7f9;
            margin: 0;
            padding: 0;
            color: #333;
        }

        /* ⭐ START: Header Style ⭐ */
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
            white-space: nowrap;
            /* ป้องกันข้อความเมนูตกบรรทัด */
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

        /* ⭐ END: Header Style ⭐ */

        /* ⭐ START: Main Content and Room Card Style Improvement ⭐ */
        .container {
            max-width: 1300px;
            /* ขยายความกว้างของคอนเทนเนอร์ */
            margin: 30px auto;
            padding: 30px;
            /* เพิ่ม Padding */
            background-color: white;
            border-radius: 12px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1);
            /* เงาที่ชัดเจนขึ้น */
        }

        h2 {
            color: #1e88e5;
            text-align: center;
            margin-bottom: 30px;
            /* เพิ่มระยะห่างด้านล่าง */
            font-size: 28px;
            /* ปรับขนาดหัวข้อ */
            border-bottom: 2px solid #e0e0e0;
            padding-bottom: 10px;
        }

        /* Room Display Grid */
        .room-grid {
            display: grid;
            /* ปรับให้รองรับ 3-4 คอลัมน์ได้ดีขึ้น */
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 25px;
            /* เพิ่มระยะห่างระหว่างบัตร */
            padding: 10px 0;
        }

        .room-card {
            background-color: #fff;
            border: 1px solid #e0e0e0;
            border-radius: 15px;
            /* โค้งมนมากขึ้น */
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
            /* เงาที่ดูนุ่มนวล */
            transition: transform 0.3s, box-shadow 0.3s;
            position: relative;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            /* ป้องกันขอบคม */
        }

        .room-card:hover {
            transform: translateY(-5px);
            /* ยกขึ้นเล็กน้อยเมื่อ Hover */
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .room-info {
            padding: 20px;
            /* เพิ่ม Padding */
            flex-grow: 1;
        }

        .room-name {
            font-size: 1.6em;
            /* ขนาดใหญ่ขึ้น */
            color: #1e88e5;
            margin-top: 0;
            margin-bottom: 15px;
            border-bottom: 3px solid #f0f0f0;
            padding-bottom: 8px;
            font-weight: 600;
        }

        /* NEW STATUS STYLES */
        .room-status {
            font-weight: bold;
            margin-bottom: 10px;
            padding: 8px 0;
            display: flex;
            align-items: center;
            font-size: 1.1em;
            /* ขนาดใหญ่ขึ้น */
        }

        .room-status i {
            margin-right: 10px;
            font-size: 0.9em;
        }

        .status-available {
            color: #28a745;
            /* Green */
        }

        .status-reserved {
            color: #dc3545;
            /* Red (In Use) */
        }

        .status-reserved-pending {
            color: #ff9800;
            /* Orange (Pending Check-in) */
        }

        .status-expired {
            color: #6c757d;
            /* Gray (Expired / Waiting cleanup) */
        }

        /* Countdown Display */
        .countdown-display {
            font-size: 1.2em;
            /* ขนาดใหญ่ขึ้น */
            font-weight: bold;
            color: #d32f2f;
            margin-top: 15px;
            padding: 10px 5px;
            background-color: #ffe0b2;
            border-radius: 6px;
            text-align: center;
            border: 1px solid #ff9800;
        }

        .reservation-detail {
            font-size: 1.0em;
            /* ขนาดที่อ่านง่าย */
            color: #555;
            margin-top: 10px;
            line-height: 1.6;
            padding-left: 5px;
            border-left: 3px solid #f0f0f0;
        }

        /* NEW: สไตล์เฉพาะสำหรับรหัสนิสิต */
        .student-id-list {
            font-size: 0.9em;
            color: #343a40;
            display: block;
            margin-top: 5px;
            word-break: break-all;
        }

        /* Capacity Display */
        .capacity-info {
            font-size: 1.0em;
            color: #343a40;
            margin-top: 15px;
            padding: 5px 0;
            border-top: 1px dashed #e0e0e0;
        }

        .action-button {
            display: block;
            width: 100%;
            padding: 15px;
            /* เพิ่ม Padding */
            text-align: center;
            text-decoration: none;
            border: none;
            /* ทำให้ปุ่มติดขอบล่างโค้งมนของ Card */
            border-radius: 0 0 15px 15px;
            cursor: pointer;
            font-weight: bold;
            font-size: 1.1em;
            transition: background-color 0.3s;
        }

        .action-button.check-out {
            background-color: #dc3545;
            color: white;
        }

        .action-button.check-out:hover {
            background-color: #c82333;
        }

        .action-button.no-action {
            background-color: #28a745;
            color: white;
            cursor: default;
        }

        .action-button.no-action.pending {
            background-color: #ff9800;
            color: white;
            cursor: default;
        }

        .action-button.no-action.pending:hover {
            background-color: #ff9800;
        }

        .action-button.no-action:hover {
            background-color: #28a745;
        }

        .action-button.expired {
            background-color: #6c757d;
            color: white;
            cursor: default;
        }

        /* ⭐ END: Main Content and Room Card Style Improvement ⭐ */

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

            .container {
                padding: 15px;
            }

            .room-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <h1><i class="fas fa-door-open"></i> Admin: ตรวจสอบสถานะห้องศึกษา</h1>
        <div class="user-info">
            ยินดีต้อนรับ, <?= htmlspecialchars($admin_name) ?>
        </div>
        <div class="menu">
            <i class="fas fa-bars hamburger-icon" onclick="toggleMenu()"></i>
            <ul class="menu-links" id="menu-links">
                <li><a href="admin_dashboard.php"><i class="fas fa-home"></i> หน้าหลัก</a></li>
                <li><a href="admin_checkin.php"><i class="fas fa-sign-in-alt"></i> เช็คอิน</a></li>
                <li><a href="admin_check_rooms.php" class="active"><i class="fas fa-door-open"></i> สถานะห้อง</a></li>
                <li><a href="admin_room_reports.php"><i class="fas fa-chart-line"></i> รายงาน</a></li>
                <li><a href="admin_manage_rooms.php"><i class="fas fa-tasks"></i> จัดการห้อง</a></li>
                <li><a href="admin_opening_hours.php"><i class="fas fa-clock"></i> เวลาทำการ</a></li>
                <li class="logout"><a href="logout.php"><i class="fas fa-sign-out-alt"></i> ออกจากระบบ</a></li>
            </ul>
        </div>
    </div>

    <div class="container">
        <h2><i class="fas fa-list-alt" style="margin-right: 10px;"></i> รายละเอียดสถานะห้องทั้งหมด</h2>

        <div class="room-grid">
            <?php
            if (!empty($rooms)) {
                foreach ($rooms as $room) {
                    $room_id = $room['room_id'];
                    $room_name = $room['room_name'];
                    $capacity = $room['capacity'];

                    $reservation = isset($reserved_rooms[$room_id]) ? $reserved_rooms[$room_id] : null;

                    // ⭐ กำหนดตัวแปรสำหรับ HTML นับถอยหลัง
                    $countdown_html = "";

                    // ⭐ กำหนดสถานะและ Action
                    $status_text = "ว่าง";
                    $status_class = "status-available";
                    $action_button_html = "<span class='action-button no-action'><i class='fas fa-check'></i> ว่าง/จองได้</span>";
                    $reservation_info_html = "ไม่มีการจองที่ใช้งานอยู่";

                    if ($reservation) {
                        // การจองในระบบใช้ checkin_time และ checkout_time ที่เป็นแค่ 'เวลา'
                        $checkin_time_str = $reservation['checkin_time'];
                        $checkout_time_str = $reservation['checkout_time'];
                        $reservation_date = $reservation['checkin_date']; // วันที่จอง

                        // ✅ เงื่อนไขใหม่: ตรวจสอบจาก roombookings count
                        $is_checked_in = $reservation['is_checked_in_db'];

                        // สร้าง DateTime ของเวลาปัจจุบัน
                        $current_time_dt = new DateTime();

                        // สร้าง DateTime ของเวลาสิ้นสุดการจอง
                        // ใช้ checkin_date (ถ้ามี) หรือ วันที่ปัจจุบัน (ถ้าไม่มี) เพื่อสร้าง Checkout Datetime
                        $date_for_checkout = $reservation_date != '0000-00-00' ? $reservation_date : $current_time_dt->format('Y-m-d');

                        // ❗ NOTE: ต้องเพิ่ม ':00' ถ้า checkout_time ใน DB ไม่มีวินาที
                        $checkout_datetime = DateTime::createFromFormat('Y-m-d H:i:s', $date_for_checkout . ' ' . $checkout_time_str . ':00');
                        if (!$checkout_datetime) {
                            // ลองฟอร์แมตอื่นเผื่อ DB มีวินาที
                            $checkout_datetime = DateTime::createFromFormat('Y-m-d H:i:s', $date_for_checkout . ' ' . $checkout_time_str);
                        }


                        // ตรวจสอบว่าเวลา checkout ผ่านเวลาปัจจุบันไปแล้วหรือไม่
                        $is_expired = ($checkout_datetime && $checkout_datetime < $current_time_dt);

                        // ➡️ START: เงื่อนไขการแสดงผลตามสถานะเช็คอิน
                        if ($is_checked_in) {

                            // 🟢 NEW: ดึงรายชื่อนิสิตที่เช็คอิน
                            $student_list = [];
                            $sql_checked_in_students = "SELECT student_id FROM roombookings WHERE reservation_id = ?";
                            $stmt_students = $conn->prepare($sql_checked_in_students);
                            if ($stmt_students) {
                                $stmt_students->bind_param("i", $reservation['reservation_id']);
                                $stmt_students->execute();
                                $result_students = $stmt_students->get_result();
                                while ($row_student = $result_students->fetch_assoc()) {
                                    $student_list[] = $row_student['student_id'];
                                }
                                $stmt_students->close();
                            }
                            $checked_in_students_str = implode(', ', array_map('htmlspecialchars', $student_list));

                            if ($is_expired) {
                                $status_text = "เลยเวลาคืนห้อง";
                                $status_class = "status-expired";
                                // แสดงปุ่มบังคับเช็คเอาท์
                                $action_button_html = "<a href='admin_checkin.php?checkout_id={$reservation['reservation_id']}' class='action-button check-out' onclick=\"return confirm('ยืนยันการบังคับเช็คเอาท์การจอง ID: {$reservation['reservation_id']}?');\"><i class='fas fa-sign-out-alt'></i> บังคับเช็คเอาท์</a>";

                                // 🟢 NEW: แสดงรายละเอียดแบบครบถ้วนแม้หมดเวลาแล้ว
                                $reservation_info_html = "ผู้จองหลัก: <strong>" . htmlspecialchars($reservation['student_name']) . "</strong>" . "<br>"
                                    . "<strong>เวลาใช้งาน:</strong> " . htmlspecialchars($reservation['checkin_date']) . " " . htmlspecialchars($reservation['checkin_time']) . " น." . "<br>"
                                    . "<strong>เวลาสิ้นสุด (จอง):</strong> " . htmlspecialchars($checkout_time_str) . " น." . "<br>"
                                    . "<strong>รหัสนิสิตที่เช็คอิน:</strong> <span class='student-id-list'>" . $checked_in_students_str . "</span>"
                                    . "<br><strong style='color: red;'>*** เลยเวลาใช้งานแล้ว ***</strong>";
                            } else {
                                $status_text = "ไม่ว่าง (กำลังใช้งาน)";
                                $status_class = "status-reserved";
                                // แสดงปุ่มเช็คเอาท์
                                $action_button_html = "<a href='admin_checkin.php?checkout_id={$reservation['reservation_id']}' class='action-button check-out' onclick=\"return confirm('ยืนยันการเช็คเอาท์การจอง ID: {$reservation['reservation_id']}?');\"><i class='fas fa-sign-out-alt'></i> เช็คเอาท์</a>";

                                // 🟢 NEW: แสดงรายละเอียดแบบครบถ้วน
                                $reservation_info_html = "ผู้จองหลัก: <strong>" . htmlspecialchars($reservation['student_name']) . "</strong>" . "<br>"
                                    . "<strong>เวลาใช้งาน:</strong> " . htmlspecialchars($reservation['checkin_date']) . " " . htmlspecialchars($reservation['checkin_time']) . " น." . "<br>"
                                    . "<strong>เวลาสิ้นสุด (จอง):</strong> " . htmlspecialchars($checkout_time_str) . " น." . "<br>"
                                    . "<strong>รหัสนิสิตที่เช็คอิน:</strong> <span class='student-id-list'>" . $checked_in_students_str . "</span>";

                                // สร้าง Countdown HTML
                                $checkout_timestamp_ms = $checkout_datetime->getTimestamp() * 1000;
                                $countdown_html = '
                                    <p class="countdown-display room-countdown-timer"
                                       id="countdown_' . $room_id . '"
                                       data-timestamp="' . $checkout_timestamp_ms . '">
                                        เหลือเวลา: กำลังโหลด...
                                    </p>
                                ';
                            }
                        } else {
                            // สถานะรอเช็คอิน
                            $status_text = "ไม่ว่าง (รอเช็คอิน)";
                            $status_class = "status-reserved-pending";
                            $action_button_html = "<span class='action-button no-action pending'><i class='fas fa-clock'></i> รอเช็คอิน</span>";
                            $countdown_html = '<p class="countdown-display" style="color: #333; background-color: #ffedcc; font-size: 0.9em; border: 1px solid #ff9800;">รอเจ้าหน้าที่เช็คอินที่หน้าเช็คอิน (Admin)</p>';

                            // 🟢 NEW: ปรับข้อความรอเช็คอินให้ชัดเจนขึ้น
                            $reservation_info_html = "ผู้จอง: <strong>" . htmlspecialchars($reservation['student_name']) . "</strong> (รหัส: " . htmlspecialchars($reservation['student_id']) . ")" . "<br>"
                                . "เวลาที่จอง: " . $checkin_time_str . " - " . $checkout_time_str . " น.";
                        }
                        // ➡️ END: เงื่อนไขการแสดงผลตามสถานะเช็คอิน
                    }
            ?>
                    <div class="room-card">
                        <div class="room-info">
                            <h3 class="room-name"><i class="fas fa-building" style="margin-right: 5px;"></i> <?= htmlspecialchars($room_name) ?></h3>
                            <p class="room-status <?= $status_class ?>">
                                <i class="fas fa-circle"></i> สถานะ: **<?= $status_text ?>**
                            </p>

                            <div class="reservation-detail">
                                <?= $reservation_info_html ?>
                            </div>

                            <div class="capacity-info">
                                <i class="fas fa-users"></i> ความจุ: **<?= htmlspecialchars($capacity) ?>** คน
                            </div>

                            <?= $countdown_html ?>
                        </div>
                        <?= $action_button_html ?>
                    </div>
            <?php
                }
            } else {
                echo "<p style='text-align: center; width: 100%;'>ไม่พบห้องศึกษาในระบบ</p>";
            }
            ?>
        </div>
    </div>

    <script>
        function toggleMenu() {
            document.getElementById("menu-links").classList.toggle("show");
        }
        window.onclick = function(event) {
            if (!event.target.matches('.hamburger-icon') && !event.target.closest('.menu')) {
                var dropdowns = document.getElementsByClassName("menu-links");
                var i;
                for (i = 0; i < dropdowns.length; i++) {
                    var openDropdown = dropdowns[i];
                    if (openDropdown.classList.contains('show')) {
                        openDropdown.classList.remove('show');
                    }
                }
            }
        }

        // ฟังก์ชัน Universal สำหรับนับถอยหลัง
        document.addEventListener('DOMContentLoaded', function() {
            const countdowns = document.querySelectorAll('.room-countdown-timer');

            countdowns.forEach(countdownElement => {
                const checkoutTimestamp = parseInt(countdownElement.getAttribute('data-timestamp'));

                if (checkoutTimestamp > 0) {

                    const countdownInterval = setInterval(function() {
                        const now = new Date().getTime();
                        let timeLeft = checkoutTimestamp - now;

                        if (timeLeft <= 0) {
                            clearInterval(countdownInterval);
                            countdownElement.innerHTML = "หมดเวลาการใช้ห้อง";
                            // รีโหลดหน้าเมื่อนับถอยหลังหมด
                            setTimeout(function() {
                                window.location.reload();
                            }, 5000);
                        } else {
                            const msInHour = 1000 * 60 * 60;
                            const msInMinute = 1000 * 60;
                            const msInSecond = 1000;

                            const hours = Math.floor(timeLeft / msInHour);
                            const minutes = Math.floor((timeLeft % msInHour) / msInMinute);
                            const seconds = Math.floor((timeLeft % msInMinute) / msInSecond);

                            // แสดงผล
                            countdownElement.innerHTML = `เหลือเวลา: ${hours} ชม. ${minutes} น. ${seconds} วินาที`;
                        }
                    }, 1000);
                }
            });
        });
    </script>
</body>

</html>
<?php
// ❗ NEW: ปิดการเชื่อมต่อฐานข้อมูลเมื่อจบการประมวลผลทั้งหมด
if (isset($conn)) {
    $conn->close();
}
?>