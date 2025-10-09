<?php
session_start();

// ⬅️ NEW: ตั้งค่า Time Zone ให้ถูกต้อง
date_default_timezone_set('Asia/Bangkok');

// ตรวจสอบว่าผู้ใช้ได้เข้าสู่ระบบแล้วหรือไม่
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

// กำหนดการเชื่อมต่อฐานข้อมูล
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

// 1. ดึงข้อมูลผู้ใช้
$user_email = $_SESSION['user_email'];
$student_id = null;
$user_name = "ผู้ใช้งาน";

$sql_user = "SELECT student_id, name_prefix, first_name, last_name FROM member WHERE Email = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("s", $user_email);
$stmt_user->execute();
$result_user = $stmt_user->get_result();

if ($row_user = $result_user->fetch_assoc()) {
    $student_id = $row_user['student_id'];
    $user_name = trim($row_user['name_prefix'] . ' ' . $row_user['first_name'] . ' ' . $row_user['last_name']);
}
$stmt_user->close();

$room_info = null;
$booking_successful = false;
$booking_duration = 0;
$final_checkout_time = null;
$error_message = null;
$info_message = null; // ข้อความแจ้งเตือนสถานะห้อง
$checkin_time_db = null;

// กำหนดค่าเริ่มต้นสำหรับช่อง input แยกวันที่และเวลาปัจจุบัน
$now = new DateTime();
$current_date_input_value = $now->format('Y-m-d'); // Format: 2025-09-29
$current_time_input_value = $now->format('H:i'); // Format: 18:17 (นาทีที่ใกล้เคียงที่สุด)
$room_id_to_fetch = isset($_GET['room_id']) ? $_GET['room_id'] : (isset($_POST['room_id']) ? $_POST['room_id'] : null);

// *************************************************************************
// ** NEW LOGIC: ตรวจสอบการจองที่ยัง Active และกำหนดเวลาเริ่มต้นที่แนะนำ **
// *************************************************************************
$latest_checkout_datetime = null;
$latest_checkout_time_string = null;

if ($room_id_to_fetch) {
    // 1. ดึงข้อมูลห้องสำหรับแสดงผล
    $sql_room = "SELECT room_id, room_name FROM study_rooms WHERE room_id = ?";
    $stmt_room = $conn->prepare($sql_room);
    $stmt_room->bind_param("i", $room_id_to_fetch);
    $stmt_room->execute();
    $result_room = $stmt_room->get_result();

    if ($result_room->num_rows > 0) {
        $room_info = $result_room->fetch_assoc();
    }
    $stmt_room->close();

    // 2. ดึงเวลาสิ้นสุดการจองที่ยัง Active ล่าสุด
    // ดึงค่า MAX(checkout_time) ที่ cancel_status = 'Active' 
    $sql_latest_booking = "SELECT MAX(checkout_time) AS latest_checkout FROM reservations 
                           WHERE room_id = ? AND cancel_status = 'Active' AND checkout_time > NOW()";
    $stmt_latest = $conn->prepare($sql_latest_booking);
    if ($stmt_latest) {
        $stmt_latest->bind_param("i", $room_id_to_fetch);
        $stmt_latest->execute();
        $result_latest = $stmt_latest->get_result();
        if ($row_latest = $result_latest->fetch_assoc()) {
            if (!empty($row_latest['latest_checkout'])) {
                $latest_checkout_time_string = $row_latest['latest_checkout'];
                $latest_checkout_datetime = new DateTime($latest_checkout_time_string);
            }
        }
        $stmt_latest->close();
    }
}

// 3. ปรับค่าเริ่มต้นของฟอร์ม (ถ้ามีการจองอยู่และยังไม่หมดเวลา)
if ($latest_checkout_datetime) {
    // กำหนดเวลาเริ่มต้นการจองใหม่ให้เป็นเวลาสิ้นสุดของการจองล่าสุด + 1 นาที buffer
    $latest_checkout_datetime->modify('+1 minute');

    // ตั้งค่า input form เป็นเวลาเริ่มต้นที่แนะนำ
    $current_date_input_value = $latest_checkout_datetime->format('Y-m-d');
    $current_time_input_value = $latest_checkout_datetime->format('H:i');

    $info_message = "<i class='fas fa-info-circle'></i> **ห้องนี้ถูกจองไว้แล้ว** การจองของคุณจะเริ่มต้นต่อจากเวลาสิ้นสุดของการจองเดิม. เวลาเริ่มต้นที่แนะนำคือ: **" . $latest_checkout_datetime->format('H:i') . " น.**";
}
// *************************************************************************

// ตรวจสอบการส่งข้อมูล POST เพื่อยืนยันการจอง
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_booking'])) {

    $checkin_date_form = $_POST['checkin_date'];
    $checkin_time_form = $_POST['checkin_time'];

    // หากมีข้อผิดพลาดจากการตรวจสอบครั้งที่แล้ว ให้ใช้ค่าที่ผู้ใช้กรอกมา
    $current_date_input_value = $checkin_date_form;
    $current_time_input_value = $checkin_time_form;

    $email = $_SESSION['user_email'];
    $room_id = $_POST['room_id'];
    $booking_duration = intval($_POST['booking_duration']);
    $can_proceed = true;

    // รวมวันที่และเวลาจากฟอร์มเข้าด้วยกัน
    $checkin_datetime_string = $checkin_date_form . ' ' . $checkin_time_form . ':00'; // เพิ่มวินาที 00

    // 1. กำหนดและตรวจสอบเวลาเริ่มต้น
    try {
        $start_datetime = new DateTime($checkin_datetime_string);
        $checkin_date_db = $start_datetime->format('Y-m-d');
        $checkin_time_part_db = $start_datetime->format('H:i:s');

        // 1.1 ตรวจสอบว่าเวลาเริ่มต้นที่เลือกไม่ได้เป็นอดีต
        $now_check = new DateTime();
        $now_check->modify('-1 minute');
        if ($start_datetime < $now_check) {
            $error_message = "เวลาเริ่มต้นการจองต้องเป็นเวลาปัจจุบันหรืออนาคตเท่านั้น (เลือกได้ย้อนหลังไม่เกิน 1 นาที)";
            $can_proceed = false;
        }
    } catch (Exception $e) {
        $error_message = "รูปแบบวันที่และเวลาเริ่มต้นไม่ถูกต้อง";
        $can_proceed = false;
    }

    if ($can_proceed) {
        // 2. คำนวณเวลาสิ้นสุด
        $end_datetime = clone $start_datetime;
        $end_datetime->modify("+{$booking_duration} hours");
        $checkout_time_db = $end_datetime->format('Y-m-d H:i:s');

        // *************************************************************************
        // ** NEW LOGIC: ตรวจสอบการจองล่วงหน้าไม่เกิน 7 วัน **
        // *************************************************************************
        $max_future_date = new DateTime();
        $max_future_date->modify('+7 days');
        // ต้องกำหนดเวลาของ $max_future_date ให้เป็น 23:59:59 ของวันนั้น
        $max_future_date->setTime(23, 59, 59);

        if ($start_datetime > $max_future_date) {
            $error_message = "ไม่สามารถจองห้องล่วงหน้าเกิน 7 วันได้. วันที่จองสูงสุดคือ **" . $max_future_date->format('Y-m-d') . "**";
            $can_proceed = false;
        }
        // *************************************************************************

        // *************************************************************************
        // ** NEW LOGIC: ตรวจสอบการซ้อนทับเวลาในการจอง (แทนที่การตรวจสอบเดิม) **
        // *************************************************************************
        $latest_active_booking_post = null;
        // ดึงเวลาสิ้นสุดการจองที่ยัง Active ล่าสุด
        $sql_active_booking = "SELECT checkout_time FROM reservations 
                               WHERE room_id = ? AND cancel_status = 'Active' ORDER BY checkout_time DESC LIMIT 1";
        $stmt_active = $conn->prepare($sql_active_booking);
        $stmt_active->bind_param("i", $room_id);
        $stmt_active->execute();
        $result_active = $stmt_active->get_result();

        if ($result_active->num_rows > 0) {
            $row_active = $result_active->fetch_assoc();
            $latest_checkout_dt = new DateTime($row_active['checkout_time']);
            $latest_checkout_dt->modify('+1 minute'); // +1 นาที buffer เพื่อให้ไม่ซ้ำซ้อน

            // 3.2 เปรียบเทียบเวลาเริ่มต้นการจองของผู้ใช้กับเวลาสิ้นสุดการจองล่าสุด
            // ถ้าเวลาเริ่มต้นการจองใหม่ มาก่อนเวลาสิ้นสุดของการจองเดิม
            if ($start_datetime < $latest_checkout_dt) {
                $error_message = "เวลาเริ่มต้นการจองซ้อนทับกับการจองเดิม. การจองเดิมจะสิ้นสุดเวลา **" . $latest_checkout_dt->format('Y-m-d H:i') . " น.** กรุณาเลือกเวลาเริ่มต้นหลังเวลานี้";
                $can_proceed = false;
            }
        }
        $stmt_active->close();
        // *************************************************************************

        // 4. บันทึกการจอง (ถ้าผ่านการตรวจสอบทั้งหมด)
        if ($can_proceed) {
            // ใช้ checkin_date, checkin_time, checkout_time, cancel_status
            $sql_insert = "INSERT INTO reservations (Email, room_id, checkin_date, checkin_time, checkout_time, cancel_status) 
                           VALUES (?, ?, ?, ?, ?, 'Active')";

            $stmt_insert = $conn->prepare($sql_insert);
            if ($stmt_insert) {
                // NOTE: checkin_time_part_db คือ H:i:s (ใช้สำหรับคอลัมน์ checkin_time เดิม)
                $stmt_insert->bind_param("sisss", $email, $room_id, $checkin_date_db, $checkin_time_part_db, $checkout_time_db);

                if ($stmt_insert->execute()) {
                    $booking_successful = true;
                    $final_checkout_time = $end_datetime->format('H:i'); // แสดงผลเป็นเวลาอย่างเดียว
                } else {
                    $error_message = "เกิดข้อผิดพลาดในการบันทึกการจอง: " . $stmt_insert->error;
                }
                $stmt_insert->close();
            } else {
                $error_message = "เกิดข้อผิดพลาดในการเตรียม SQL (INSERT): " . $conn->error;
            }
        }
    }
}
$conn->close();

// *************************************************************************
// ** ส่วน HTML/CSS/JavaScript (ใช้โค้ดเดิมของผู้ใช้) **
// *************************************************************************
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ยืนยันการจองห้องศึกษา</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* NEW STYLES: ใช้โทนสีอ่อนโยน (Teal/Mint) เพื่อความสบายตา และปรับขนาดให้พอดีจอ */
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f7f9fc;
            /* Soft light blue-gray */
            margin: 0;
            padding: 0;
            color: #495057;
            /* Darker gray text for readability */
        }

        .header {
            background-color: #008C8C;
            /* Calming Teal */
            color: white;
            padding: 18px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            margin: 0;
            font-size: 24px;
            /* ลดขนาดหัวข้อเล็กน้อย */
            font-weight: 400;
        }

        .user-info {
            display: flex;
            align-items: center;
        }

        .username {
            margin-right: 20px;
            font-weight: 500;
            font-size: 15px;
            /* ลดขนาดชื่อผู้ใช้เล็กน้อย */
        }

        .dropdown {
            position: relative;
            display: inline-block;
        }

        .dropbtn {
            background-color: #00A8A8;
            /* Lighter Teal */
            color: white;
            padding: 10px 15px;
            border: none;
            cursor: pointer;
            font-size: 15px;
            border-radius: 5px;
            transition: background-color 0.3s;
        }

        .dropbtn:hover {
            background-color: #007979;
        }

        .dropdown-content {
            display: none;
            position: absolute;
            background-color: #ffffff;
            min-width: 180px;
            box-shadow: 0px 8px 16px 0px rgba(0, 0, 0, 0.2);
            z-index: 10;
            right: 0;
            border-radius: 5px;
            overflow: hidden;
            border: 1px solid #ddd;
        }

        .dropdown-content a {
            color: #495057;
            padding: 12px 16px;
            text-decoration: none;
            display: block;
            font-size: 14px;
        }

        .dropdown-content a:hover {
            background-color: #f1f1f1;
            color: #008C8C;
        }

        .dropdown-content.show {
            display: block;
        }

        .container {
            max-width: 600px;
            /* จำกัดความกว้าง */
            margin: 50px auto;
            padding: 30px;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.1);
        }

        h2 {
            color: #008C8C;
            text-align: center;
            margin-bottom: 25px;
            font-weight: 500;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #343a40;
        }

        .form-group input[type="date"],
        .form-group input[type="time"],
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            box-sizing: border-box;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #00A8A8;
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(0, 168, 168, 0.25);
        }

        .form-group.inline {
            display: flex;
            gap: 15px;
        }

        .form-group.inline>div {
            flex: 1;
        }

        /* Message Styles */
        .message-box {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 6px;
            font-weight: 500;
        }

        .success-message {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .info-message {
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
        }

        .btn-group {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            gap: 15px;
        }

        .btn-reserve,
        .btn-back {
            padding: 12px 25px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 600;
            text-align: center;
            text-decoration: none;
            transition: background-color 0.3s, transform 0.1s;
        }

        .btn-reserve {
            flex: 2;
            background-color: #00A8A8;
            color: white;
        }

        .btn-reserve:hover {
            background-color: #007979;
            transform: translateY(-1px);
        }

        .btn-back {
            flex: 1;
            background-color: #adb5bd;
            color: white;
        }

        .btn-back:hover {
            background-color: #6c757d;
            transform: translateY(-1px);
        }
    </style>
</head>

<body>
    <div class="header">
        <h1>ยืนยันการจองห้องศึกษา</h1>
        <div class="user-info">
            <span class="username"><?= htmlspecialchars($user_name) ?></span>
            <div class="dropdown">
                <a href="#" class="dropbtn" onclick="toggleDropdown()">เมนู <i class="fas fa-caret-down"></i></a>
                <div id="dropdownContent" class="dropdown-content">
                    <a href="member.php">หน้าหลัก</a>
                    <a href="search_rooms.php">ค้นหาห้อง</a>
                    <a href="closure_status.php">วันเปิด-ปิด</a>
                    <a href="profile.php">ข้อมูลส่วนตัว</a>
                    <a href="logout.php">ออกจากระบบ</a>
                </div>
            </div>
        </div>
    </div>

    <?php if ($booking_successful): ?>
        <div class="container">
            <div class="message-box success-message">
                <p><i class="fas fa-check-circle"></i> **การจองห้องสำเร็จ!**</p>
                <p>ห้อง: **<?= htmlspecialchars($room_info['room_name']) ?>** (หมายเลข <?= htmlspecialchars($room_info['room_id']) ?>)</p>
                <p>เวลาสิ้นสุดการจอง: **<?= htmlspecialchars($final_checkout_time) ?> น.**</p>
                <p style="margin-top: 15px;">**โปรดติดต่อเจ้าหน้าที่เพื่อทำการเช็คอินตามเวลาที่กำหนด**</p>
                <a href="search_rooms.php" class="btn-back" style="margin-top: 20px; display: inline-block;">กลับไปค้นหาห้อง</a>
            </div>
        </div>
    <?php elseif ($room_info): ?>
        <div class="container">
            <h2>ห้อง: <?= htmlspecialchars($room_info['room_name']) ?></h2>

            <?php if ($error_message): ?>
                <div class="message-box error-message">
                    <p><i class="fas fa-times-circle"></i> **เกิดข้อผิดพลาดในการจอง:**</p>
                    <p><?= $error_message ?></p>
                </div>
            <?php endif; ?>

            <?php if ($info_message): ?>
                <div class="message-box info-message">
                    <p><?= $info_message ?></p>
                </div>
            <?php endif; ?>

            <form method="POST" action="reserve.php">
                <input type="hidden" name="room_id" value="<?= htmlspecialchars($room_info['room_id']) ?>">

                <div class="form-group">
                    <label for="booking_duration"><i class="fas fa-clock"></i> ระยะเวลาการจอง (ชั่วโมง):</label>
                    <select name="booking_duration" id="booking_duration" required>
                        <option value="1">1 ชั่วโมง</option>
                        <option value="2">2 ชั่วโมง</option>
                        <option value="3">3 ชั่วโมง</option>

                    </select>
                    <small style="color: #6c757d;">(สูงสุด 4 ชั่วโมงต่อการจอง)</small>
                </div>

                <div class="form-group inline">
                    <div>
                        <label for="checkin_date"><i class="fas fa-calendar-alt"></i> วันที่เริ่มต้น:</label>
                        <input type="date" name="checkin_date" id="checkin_date"
                            value="<?= htmlspecialchars($current_date_input_value) ?>" required>
                    </div>
                    <div>
                        <label for="checkin_time"><i class="fas fa-hourglass-start"></i> เวลาเริ่มต้น:</label>
                        <input type="time" name="checkin_time" id="checkin_time"
                            value="<?= htmlspecialchars($current_time_input_value) ?>" required>
                    </div>
                </div>

                <div class="btn-group">
                    <button type="submit" name="confirm_booking" class="btn-reserve">
                        <i class="fas fa-calendar-check"></i> **ยืนยันการจอง**
                    </button>
                    <a href="search_rooms.php" class="btn-back">
                        <i class="fas fa-arrow-left"></i> ย้อนกลับ
                    </a>
                </div>
            </form>
        </div>
    <?php else: ?>
        <div class="container">
            <div class="error-message">
                <p><i class="fas fa-exclamation-triangle"></i> **ไม่พบข้อมูลห้องหรือไม่สามารถดำเนินการจองได้ในขณะนี้**</p>
                <a href="search_rooms.php" class="btn-back" style="margin-top: 15px; display: inline-block;">กลับไปค้นหาห้อง</a>
            </div>
        </div>
    <?php endif; ?>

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
    </script>
</body>

</html>