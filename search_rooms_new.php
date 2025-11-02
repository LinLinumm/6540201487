<?php
session_start();
date_default_timezone_set('Asia/Bangkok'); // ⬅️ ตั้งค่า Time Zone ให้ถูกต้อง (UTC+7)

// ควรมีไฟล์ db_connect.php ที่เชื่อมต่อฐานข้อมูล
// หากคุณไม่มีไฟล์ db_connect.php โปรดใช้โค้ดเชื่อมต่อฐานข้อมูลที่ถูกต้องตรงนี้
// ตัวอย่าง:
$servername = "localhost";
$username = "Project";
$password = "6540201487";
$dbname = "project";

// สร้างการเชื่อมต่อ
$conn = new mysqli($servername, $username, $password, $dbname);

// ตรวจสอบการเชื่อมต่อ
if ($conn->connect_error) {
    die("การเชื่อมต่อล้มเหลว: " . $conn->connect_error);
}

// ตรวจสอบว่าผู้ใช้ได้เข้าสู่ระบบแล้วหรือไม่ (เพิ่มเพื่อความปลอดภัย)
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

// 1. ดึงข้อมูลผู้ใช้จากฐานข้อมูล
$user_email = $_SESSION['user_email'];
$sql_user = "SELECT name_prefix, first_name, last_name FROM member WHERE Email = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("s", $user_email);
$stmt_user->execute();
$result_user = $stmt_user->get_result();

$user_name = "ผู้ใช้งาน";
if ($result_user->num_rows > 0) {
    $row_user = $result_user->fetch_assoc();
    $user_name = trim($row_user['name_prefix'] . ' ' . $row_user['first_name'] . ' ' . $row_user['last_name']);
}
$stmt_user->close();

// 2. ลบการจองที่หมดเวลาเช็คอิน (15 นาที) โดยอัตโนมัติ
$sql_auto_cancel = "DELETE FROM reservations
                    WHERE
                        cancel_status = 'Active'
                        AND checkin_completed_at IS NULL
                        AND STR_TO_DATE(CONCAT(checkin_date, ' ', checkin_time), '%Y-%m-%d %H:%i:%s') + INTERVAL 15 MINUTE < NOW()";

if ($conn->query($sql_auto_cancel) === FALSE) {
    error_log("Error in auto-cancellation: " . $conn->error);
}


// 3. ลอจิกการค้นหาและดึงข้อมูลห้อง
$search_query = "";
$result = null;

if (isset($_GET['query']) && !empty($_GET['query'])) {
    $search_query = $_GET['query'];
    $sql = "SELECT room_id, room_name FROM study_rooms WHERE room_name LIKE ? OR room_id LIKE ?";
    $stmt = $conn->prepare($sql);
    $search_param = "%" . $search_query . "%";
    if ($stmt) {
        $stmt->bind_param("ss", $search_param, $search_param);
        $stmt->execute();
        $result = $stmt->get_result();
        $stmt->close();
    }
} else {
    // ถ้าไม่มีคำค้นหา ให้แสดงห้องทั้งหมด
    $sql = "SELECT room_id, room_name FROM study_rooms";
    $result = $conn->query($sql);
}

// 4. ดึงข้อมูลการจองที่กำลังใช้งานอยู่ทั้งหมด (รวมถึงจองล่วงหน้า)
$reserved_rooms = [];
// ดึงการจองที่ยัง Active และยังไม่หมดเวลา Checkout 
$sql_reserved = "SELECT 
                    r.room_id, 
                    r.checkout_time, 
                    r.checkin_date,         
                    r.checkin_time,         
                    r.checkin_completed_at, 
                    r.reservation_id, 
                    r.Email,
                    STR_TO_DATE(CONCAT(r.checkin_date, ' ', r.checkin_time), '%Y-%m-%d %H:%i:%s') AS start_datetime,
                    STR_TO_DATE(CONCAT(r.checkin_date, ' ', r.checkout_time), '%Y-%m-%d %H:%i:%s') AS end_datetime 
                 FROM 
                    reservations r 
                 WHERE 
                    r.cancel_status = 'Active' 
                    /* เงื่อนไข: การจองต้องยังไม่หมดเวลา Checkout ที่กำหนดไว้ (ครอบคลุม Advance Booking) */
                    AND STR_TO_DATE(CONCAT(r.checkin_date, ' ', r.checkout_time), '%Y-%m-%d %H:%i:%s') > NOW()
                ";
$result_reserved = $conn->query($sql_reserved);

if ($result_reserved && $result_reserved->num_rows > 0) {
    $now = time();

    while ($row_reserved = $result_reserved->fetch_assoc()) {
        $is_checked_in = !empty($row_reserved['checkin_completed_at']);
        $start_datetime_ts = strtotime($row_reserved['start_datetime']);
        $grace_period_expiry_ts = $start_datetime_ts + (15 * 60);

        // NEW LOGIC: แยกสถานะ 3 แบบ
        $timestamp_to_use = 0;
        $status_display = '';
        $countdown_type = '';
        $status_class = '';

        if ($is_checked_in) {
            // Case A: กำลังใช้งาน (Checked In)
            $timestamp_to_use = strtotime($row_reserved['end_datetime']);
            $status_display = 'ไม่ว่าง (กำลังใช้งาน)';
            $countdown_type = 'checkout';
            $status_class = 'status-reserved';
        } elseif ($start_datetime_ts > $now) {
            // Case C: จองล่วงหน้า (Advance Booking)
            $timestamp_to_use = $start_datetime_ts;
            $status_display = 'ไม่ว่าง (จองล่วงหน้า)';
            $countdown_type = 'advance_checkin';
            $status_class = 'status-advance';
        } elseif ($now >= $start_datetime_ts && $now < $grace_period_expiry_ts) {
            // Case B: รอ Check-in (Within 15-minute grace period)
            $timestamp_to_use = $grace_period_expiry_ts;
            $status_display = 'ไม่ว่าง (รอแอดมินเช็คอิน)';
            $countdown_type = 'checkin_expiry';
            $status_class = 'status-waiting';
        } else {
            // การจองที่เลย 15 นาทีไปแล้ว ให้ข้ามไป
            continue;
        }

        $reserved_rooms[$row_reserved['room_id']] = [
            'status_display' => $status_display,
            'timestamp_to_use' => $timestamp_to_use * 1000, // สำหรับ JavaScript (ms)
            'countdown_type' => $countdown_type,
            'status_class' => $status_class,
            'reservation_id' => $row_reserved['reservation_id'],
            'Email' => $row_reserved['Email'],
            // ⭐ NEW: Add reservation details
            'checkin_date' => $row_reserved['checkin_date'],
            'checkin_time' => $row_reserved['checkin_time'],
            'checkout_time' => $row_reserved['checkout_time'],
        ];
    }
}

$conn->close();

?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ค้นหาและจองห้องศึกษา</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* ⭐ สไตล์ที่แก้ไขให้ใช้สีเขียวและเหลืองทองของ มก. */
        :root {
            /* สีเขียวเข้ม มก. */
            --ku-green-dark: #006400;
            /* สีเขียวอ่อน/ปานกลาง */
            --ku-green-light: #2E8B57;
            /* สีเหลืองทอง มก. */
            --ku-gold: #FFD700;
            /* สีเขียวมาตรฐานสำหรับ "ว่าง" */
            --status-available: #008000;
            /* สีแดงมาตรฐานสำหรับ "ไม่ว่าง" */
            --status-reserved: #dc3545;
            /* 🟡 NEW: สีส้มสำหรับ "รอแอดมินเช็คอิน" */
            --status-waiting: #FFC107;
            /* ⭐ NEW: สีเขียวเข้มกว่าสำหรับ "จองล่วงหน้า" */
            --status-advance: var(--ku-green-light);
            /* ใช้สีเขียวอ่อน/ปานกลาง */
            /* สีแดงสำหรับนับถอยหลัง */
            --alert-red: #d32f2f;
        }

        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 0;
            color: #333;
        }

        .header {
            background-color: var(--ku-green-dark);
            /* สีเขียวเข้ม */
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            margin: 0;
            font-size: 24px;
        }

        .user-info {
            display: flex;
            align-items: center;
        }

        .username {
            margin-right: 20px;
            font-weight: bold;
        }

        .dropdown {
            position: relative;
            display: inline-block;
        }

        .dropbtn {
            background-color: var(--ku-gold);
            /* สีเหลืองทอง */
            color: black;
            padding: 10px 15px;
            border: none;
            cursor: pointer;
            font-size: 16px;
            border-radius: 5px;
            transition: background-color 0.2s;
        }

        .dropbtn:hover {
            background-color: #e6c500;
            /* เหลืองเข้มขึ้น */
        }

        .dropdown-content {
            display: none;
            position: absolute;
            background-color: #f9f9f9;
            min-width: 160px;
            box-shadow: 0px 8px 16px 0px rgba(0, 0, 0, 0.2);
            z-index: 10;
            right: 0;
            border-radius: 5px;
            overflow: hidden;
        }

        .dropdown-content a {
            color: black;
            padding: 12px 16px;
            text-decoration: none;
            display: block;
        }

        .dropdown-content a:hover {
            background-color: #e0e0e0;
        }

        .dropdown-content.show {
            display: block;
        }

        .container {
            max-width: 1200px;
            margin: 30px auto;
            padding: 20px;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        /* ส่วน Search Form */
        .search-form {
            text-align: center;
            margin-bottom: 30px;
            padding: 15px;
            background-color: #f0fff0;
            /* พื้นหลังสีเขียวอ่อนมาก */
            border-radius: 8px;
            display: flex;
            justify-content: center;
            gap: 10px;
            border: 1px solid var(--ku-green-light);
        }

        .search-form input[type="text"] {
            padding: 10px 15px;
            width: 70%;
            max-width: 400px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 16px;
        }

        .search-form button {
            padding: 10px 20px;
            background-color: var(--ku-green-dark);
            /* ปุ่มสีเขียวเข้ม */
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            transition: background-color 0.3s;
        }

        .search-form button:hover {
            background-color: var(--ku-green-light);
            /* Hover สีเขียวอ่อน */
        }

        /* ส่วน Room Display */
        .room-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            padding: 20px 0;
        }

        .room-card {
            background-color: #fff;
            border: 1px solid #ddd;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s;
            position: relative;
            border-left: 5px solid var(--ku-green-light);
            /* เพิ่มแถบสีเขียวด้านซ้าย */
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* สไตล์พิเศษสำหรับห้องที่ถูกจอง (เพิ่มแถบสีทอง) */
        .room-card.is-reserved {
            border-left-color: var(--ku-gold);
        }

        .room-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.2);
        }


        .room-info {
            padding: 15px;
        }

        .room-name {
            font-size: 1.5em;
            color: var(--ku-green-dark);
            /* สีเขียวเข้ม */
            margin-top: 0;
            margin-bottom: 5px;
        }

        .room-status {
            font-weight: bold;
            margin-bottom: 10px;
            display: inline-block;
            padding: 2px 8px;
            border-radius: 4px;
        }

        .status-available {
            color: white;
            background-color: var(--status-available);
            /* สีเขียวสำหรับว่าง */
        }

        .status-reserved {
            color: white;
            background-color: var(--status-reserved);
            /* สีแดงสำหรับไม่ว่าง (กำลังใช้งาน) */
        }

        /* 🟡 NEW: สไตล์สำหรับสถานะ "รอแอดมินเช็คอิน" */
        .room-status.status-waiting {
            color: #333;
            background-color: var(--status-waiting);
            /* สีส้ม */
        }

        /* ⭐ NEW: สไตล์สำหรับสถานะ "จองล่วงหน้า" */
        .room-status.status-advance {
            color: white;
            background-color: var(--status-advance);
            /* สีเขียวอ่อน/ปานกลาง */
        }

        .countdown-display {
            font-size: 1em;
            font-weight: bold;
            color: var(--alert-red);
            /* สีแดงสำหรับนับถอยหลัง */
            margin-top: 5px;
        }

        /* === ⭐ สไตล์ปุ่มจอง (Action Button) ที่ปรับปรุงแล้ว ⭐ === */
        .action-button {
            display: block;
            text-align: center;
            padding: 15px 0;
            margin-top: auto;
            /* ดันปุ่มไปด้านล่างสุดของ Card */
            background-color: var(--ku-green-dark);
            /* สีเขียวเข้ม */
            color: white;
            text-decoration: none;
            font-size: 1.1em;
            font-weight: bold;
            border: none;
            border-top-left-radius: 0;
            border-top-right-radius: 0;
            border-bottom-left-radius: 10px;
            /* ให้เข้ากับมุม Card */
            border-bottom-right-radius: 10px;
            cursor: pointer;
            transition: background-color 0.3s, transform 0.3s, box-shadow 0.3s;
            box-shadow: 0 -2px 5px rgba(0, 0, 0, 0.1);
            /* เงาด้านบนปุ่ม */
        }

        .action-button:hover {
            background-color: var(--ku-green-light);
            /* สีเขียวอ่อนลงเมื่อ Hover */
            transform: translateY(-3px);
            /* ปุ่มลอยขึ้นเล็กน้อย */
            box-shadow: 0 -4px 8px rgba(0, 0, 0, 0.2);
            /* เงาเข้มขึ้น */
        }

        /* ⭐ NEW CSS: สไตล์สำหรับปุ่มจองห้องที่ถูกจองแล้ว (Reserved Button Style) */
        .action-button.reserved {
            background-color: var(--ku-gold);
            /* สีทอง */
            color: var(--ku-green-dark);
            /* ตัวอักษรสีเขียวเข้ม */
            pointer-events: auto;
            /* เปิดการใช้งานให้กดได้เพื่อไปจองเวลาอื่น */
            cursor: pointer;
            opacity: 1;
            transform: none;
            box-shadow: 0 -2px 5px rgba(0, 0, 0, 0.2);
            font-weight: bold;
            font-size: 1em;
            /* เล็กกว่าปุ่มจองเล็กน้อย */
        }

        .action-button.reserved:hover {
            background-color: #e6c500;
            /* เหลืองเข้มขึ้นเมื่อ Hover */
            transform: translateY(-3px);
            box-shadow: 0 -4px 8px rgba(0, 0, 0, 0.3);
        }

        .reservation-details {
            margin-top: 10px;
            padding: 5px 0;
            border-top: 1px dashed #ddd;
            font-size: 0.9em;
            line-height: 1.5;
            color: #555;
        }

        .reservation-details strong {
            color: var(--ku-green-dark);
            font-weight: bold;
        }

        /* สำหรับหน้าจอขนาดเล็ก */
        @media (max-width: 768px) {
            .search-form {
                flex-direction: column;
                gap: 5px;
            }

            .search-form input[type="text"] {
                width: 100%;
                max-width: none;
            }

            .room-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <h1>ค้นหาห้องศึกษาด้วยตนเอง</h1>
        <div class="user-info">
            <span class="username"><?= htmlspecialchars($user_name) ?></span>
            <div class="dropdown">
                <a href="#" class="dropbtn" onclick="toggleDropdown()">เมนู <i class="fas fa-caret-down"></i></a>
                <div id="dropdownContent" class="dropdown-content">
                    <a href="member.php">หน้าหลัก</a>
                    <a href="search_rooms_new.php">ค้นหาห้อง</a>
                    <a href="closure_status.php">วันเปิด-ปิด</a>
                    <a href="profile.php">ข้อมูลส่วนตัว</a>
                    <a href="logout.php">ออกจากระบบ</a>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <form action="search_rooms_new.php" method="GET" class="search-form">
            <input type="text" name="query" placeholder="ค้นหาด้วยชื่อห้องหรือหมายเลขห้อง" value="<?= htmlspecialchars($search_query) ?>">
            <button type="submit">ค้นหา</button>
        </form>


        <?php if (!empty($search_query)): ?>
            <p style="text-align: center; margin-bottom: 20px;">แสดงผลการค้นหาสำหรับ: <strong><?= htmlspecialchars($search_query) ?></strong></p>
        <?php endif; ?>

        <div class="room-grid">
            <?php
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $room_id = $row['room_id'];
                    $room_name = $row['room_name'];

                    $is_reserved = isset($reserved_rooms[$room_id]);

                    $room_status_text = "ว่าง";
                    $status_class = 'status-available';
                    $countdown_html = "";
                    $reservation_detail_html = ""; // ⭐ NEW

                    if ($is_reserved) {
                        $room_status = $reserved_rooms[$room_id];
                        $room_status_text = $room_status['status_display'];
                        $checkout_timestamp_ms = $room_status['timestamp_to_use'];
                        $countdown_type = $room_status['countdown_type'];
                        $status_class = $room_status['status_class'];

                        // 🟢 NEW LOGIC: แสดง Countdown สำหรับทุกสถานะ Active
                        $countdown_html = "<p class='countdown-display room-countdown-timer'
                                            id='countdown_{$room_id}'
                                            data-timestamp='{$checkout_timestamp_ms}'
                                            data-countdown-type='{$countdown_type}'>
                                            เหลือเวลา: กำลังโหลด...
                                        </p>";

                        // ⭐ NEW: Display Reservation Details
                        $booking_date = date('d/m/Y', strtotime($room_status['checkin_date']));
                        $start_time = date('H:i', strtotime($room_status['checkin_time']));
                        $end_time = date('H:i', strtotime($room_status['checkout_time']));

                        $reservation_detail_html = "<div class='reservation-details'>";
                        $reservation_detail_html .= "<strong><i class=\"fas fa-calendar-check\"></i> รายละเอียดการจอง:</strong>";
                        $reservation_detail_html .= "<div><strong>วันที่จอง:</strong> " . htmlspecialchars($booking_date) . "</div>";
                        $reservation_detail_html .= "<div><strong>เวลา:</strong> " . htmlspecialchars($start_time) . " - " . htmlspecialchars($end_time) . " น.</div>";
                        $reservation_detail_html .= "</div>";
                    }
            ?>
                    <div class="room-card <?= $is_reserved ? 'is-reserved' : '' ?>">

                        <div class="room-info">
                            <h3 class="room-name"><i class="fas fa-cube"></i> ห้อง: <?= htmlspecialchars($room_name) ?> (<?= htmlspecialchars($room_id) ?>)</h3>
                            <p class="room-status <?= $status_class ?>">
                                <i class="fas fa-circle" style="font-size: 0.8em;"></i> สถานะ: <?= $room_status_text ?>
                            </p>

                            <?php if ($is_reserved && !empty($countdown_html)): ?>
                                <?= $countdown_html ?>
                            <?php endif; ?>

                            <?= $reservation_detail_html ?>

                        </div>

                        <a href="reserve.php?room_id=<?= $room_id ?>" class="action-button <?= $is_reserved ? 'reserved' : '' ?>">
                            <i class="fas fa-calendar-alt"></i> <?= $is_reserved ? 'จองห้องนี้' : 'จองห้องนี้' ?>
                        </a>
                    </div>
            <?php
                }
            } else {
                echo "<p style='text-align: center; width: 100%;'>ไม่พบห้องศึกษาที่ตรงกับคำค้นหา</p>";
            }
            ?>
        </div>
    </div>

    <script>
        function toggleDropdown() {
            document.getElementById("dropdownContent").classList.toggle("show");
        }

        window.onclick = function(event) {
            if (!event.target.matches('.dropbtn') && !event.target.closest('.user-info')) {
                var dropdowns = document.getElementsByClassName("dropdown-content");
                for (var i = 0; i < dropdowns.length; i++) {
                    var openDropdown = dropdowns[i];
                    if (openDropdown.classList.contains('show')) {
                        openDropdown.classList.remove('show');
                    }
                }
            }
        }

        // *** โค้ด JavaScript Universal สำหรับนับถอยหลังทั้งหมด (ไม่เปลี่ยนแปลง) ***
        document.addEventListener('DOMContentLoaded', function() {
            const countdowns = document.querySelectorAll('.room-countdown-timer');

            countdowns.forEach(countdownElement => {
                const targetTimestamp = parseInt(countdownElement.getAttribute('data-timestamp'));
                const countdownType = countdownElement.getAttribute('data-countdown-type');

                if (targetTimestamp > 0) {

                    const countdownInterval = setInterval(function() {
                        const now = new Date().getTime();
                        let timeLeft = targetTimestamp - now;

                        if (timeLeft <= 0) {
                            clearInterval(countdownInterval);

                            let finalMessage = "<i class='fas fa-times-circle'></i> หมดเวลาการใช้ห้อง";
                            let finalColor = 'var(--alert-red)';

                            if (countdownType === 'checkin_expiry') {
                                finalMessage = "<i class='fas fa-times-circle'></i> หมดเวลา Check-in (ยกเลิกอัตโนมัติ)";
                            } else if (countdownType === 'advance_checkin') {
                                finalMessage = "<i class='fas fa-sign-in-alt'></i> ถึงเวลา Check-in แล้ว";
                                finalColor = 'var(--ku-green-dark)';
                            }

                            countdownElement.innerHTML = finalMessage;
                            countdownElement.style.color = finalColor;

                            // รีโหลดหน้าเมื่อนับถอยหลังหมด
                            if (countdownType !== 'advance_checkin') {
                                setTimeout(function() {
                                    window.location.reload();
                                }, 5000);
                            }
                        } else {
                            // คำนวณเวลาที่เหลือ
                            const days = Math.floor(timeLeft / (1000 * 60 * 60 * 24));
                            const hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                            const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
                            const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);

                            let countdownText = 'เหลือเวลา: ';
                            let displayTime = `${hours} ชม. ${minutes} น. ${seconds} วินาที`;

                            if (countdownType === 'advance_checkin') {
                                // ⭐ Advance Booking Countdown
                                countdownText = 'เหลือเวลาถึงเวลาเข้าใช้งาน: ';
                                countdownElement.style.color = 'var(--ku-green-dark)';
                                if (days > 0) {
                                    displayTime = `${days} วัน ${hours} ชม. ${minutes} น. ${seconds} วินาที`;
                                }
                            } else if (countdownType === 'checkin_expiry') {
                                // 15-minute Check-in Expiry Countdown
                                countdownText = 'หมดเวลา Check-in ใน: ';
                                const totalMinutesLeft = Math.floor(timeLeft / (1000 * 60));
                                if (totalMinutesLeft <= 5) {
                                    countdownElement.style.color = 'var(--alert-red)'; // สีแดงเตือน
                                } else {
                                    countdownElement.style.color = 'var(--status-waiting)'; // สีส้ม
                                }
                            } else {
                                // Checkout Countdown (default)
                                countdownText = 'เหลือเวลาใช้งาน: ';
                                countdownElement.style.color = 'var(--alert-red)';
                            }

                            // แสดงผล
                            countdownElement.innerHTML = `<i class="fas fa-hourglass-half"></i> ${countdownText} ${displayTime}`;
                        }
                    }, 1000);
                } else {
                    countdownElement.innerHTML = "หมดเวลาการใช้ห้อง / เวลาไม่ถูกต้อง";
                }
            });
        });
        // *** สิ้นสุดโค้ด JavaScript Universal สำหรับนับถอยหลังทั้งหมด ***
    </script>
</body>

</html>