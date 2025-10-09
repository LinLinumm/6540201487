<?php
session_start();
date_default_timezone_set('Asia/Bangkok'); // กำหนด Time Zone

// 1. ตรวจสอบการล็อกอิน
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

// 2. การเชื่อมต่อฐานข้อมูล
// *** กรุณาตรวจสอบว่าไฟล์ 'db_connect.php' มีอยู่จริง ***
if (!file_exists('db_connect.php')) {
    // หากไม่มีไฟล์ db_connect.php ให้ทำการเชื่อมต่อฐานข้อมูลโดยตรง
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

// 3. กำหนดค่าคงที่และตัวแปร
const LIBRARY_CLOSING_TIME_STR = '20:00:00'; // เวลาปิดห้องสมุด (8 PM)
const MIN_TIME_BEFORE_EXTENSION_MINUTES = 30; // ต้องขอเพิ่มเวลาก่อนหมด 30 นาที
// *** แก้ไข: เปลี่ยนตัวเลือกการต่อเวลาเป็น 1 ชั่วโมง (60 นาที) และ 2 ชั่วโมง (120 นาที) เท่านั้น ***
$extension_options = [
    60 => '1 ชั่วโมง',
    120 => '2 ชั่วโมง',
];

$reservation_id = isset($_REQUEST['reservation_id']) ? (int)$_REQUEST['reservation_id'] : 0;
$user_email = $_SESSION['user_email'];

$reservation = null;
$status_message = "";
$status_type = "";
$show_form = false;
$valid_extension_options = [];

$current_datetime = new DateTime();
$redirect_url = "member.php"; // เปลี่ยนเป็นหน้าหลักของผู้ใช้ตามความเหมาะสม

// --- 4. ดึงข้อมูลการจองปัจจุบัน ---
if ($reservation_id > 0) {
    // เพิ่มเงื่อนไข r.checkin_completed_at IS NOT NULL เพื่อให้ต่อเวลาได้เฉพาะห้องที่เช็คอินแล้ว
    $sql_check = "SELECT r.reservation_id, r.room_id, r.checkin_date, r.checkout_time, r.checkin_completed_at, s.room_name 
                  FROM reservations r 
                  JOIN study_rooms s ON r.room_id = s.room_id
                  WHERE r.reservation_id = ? 
                  AND r.Email = ? 
                  AND r.cancel_status = 'Active'
                  AND r.checkin_completed_at IS NOT NULL";

    $stmt_check = $conn->prepare($sql_check);
    if ($stmt_check) {
        $stmt_check->bind_param("is", $reservation_id, $user_email);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        if ($result_check->num_rows > 0) {
            $reservation = $result_check->fetch_assoc();
            $stmt_check->close();
        }
    }
}

if (!$reservation) {
    $status_message = "ไม่พบการจองที่ใช้งานอยู่ของคุณ หรือยังไม่ได้ทำการเช็คอิน";
    $status_type = "error";
    // Redirect เพื่อแสดง error ใน member.php
    header("Location: {$redirect_url}?status_type={$status_type}&message=" . urlencode($status_message));
    exit();
}

// ----------------------------------------------------
// ⭐ การตรวจสอบเงื่อนไขทั้งหมด (สำหรับแสดงฟอร์ม และป้องกันการโจมตี/ส่งข้อมูลซ้ำ)
// ----------------------------------------------------
$checkout_time_dt = new DateTime($reservation['checkout_time']);
$time_left_minutes = ($checkout_time_dt->getTimestamp() - $current_datetime->getTimestamp()) / 60;

// Condition 2: สามารถต่อเวลาได้แต่ต้องขอก่อนหมดเวลาใช้ห้อง 30 นาที
if ($time_left_minutes < MIN_TIME_BEFORE_EXTENSION_MINUTES) {
    $status_message = "ไม่สามารถขอเพิ่มเวลาได้: ต้องขอก่อนเวลาสิ้นสุดการใช้งานอย่างน้อย " . MIN_TIME_BEFORE_EXTENSION_MINUTES . " นาที (เหลือเวลา {$time_left_minutes} นาที)";
    $status_type = "error";
    $conn->close();
    header("Location: {$redirect_url}?status_type={$status_type}&message=" . urlencode($status_message));
    exit();
}

// Condition 1: ต้องไม่มีผู้ใช้งานอื่นที่จะจองต่อห้องที่ตัวเองทำการจอง
// ตรวจสอบการจองอื่นที่เริ่มตั้งแต่เวลาสิ้นสุดปัจจุบันของเรา
$sql_next_booking = "SELECT reservation_id FROM reservations
                     WHERE room_id = ?
                     AND cancel_status = 'Active'
                     AND reservation_id != ?
                     AND CAST(CONCAT(checkin_date, ' ', checkin_time) AS DATETIME) >= ?
                     ORDER BY CAST(CONCAT(checkin_date, ' ', checkin_time) AS DATETIME) ASC
                     LIMIT 1";

$stmt_next = $conn->prepare($sql_next_booking);
if ($stmt_next) {
    // ใช้ r.checkout_time เป็นจุดเริ่มต้นของช่วงเวลาที่ตรวจสอบ
    $stmt_next->bind_param("iis", $reservation['room_id'], $reservation_id, $reservation['checkout_time']);
    $stmt_next->execute();
    $result_next = $stmt_next->get_result();
    if ($result_next->num_rows > 0) {
        $status_message = "ไม่สามารถขอเพิ่มเวลาได้: มีการจองห้องนี้ต่อจากเวลาสิ้นสุดของคุณแล้ว";
        $status_type = "error";
        $conn->close();
        header("Location: {$redirect_url}?status_type={$status_type}&message=" . urlencode($status_message));
        exit();
    }
    $stmt_next->close();
}


// Condition 3: สามารถต่อเวลาได้30นาที 1 ชั่วโมง 2 ชั่วโมง และสูงสุด 2 ชั่วโมง ก่อนเวลาปิดของห้องสมุด
// *** ปรับปรุง: ตรวจสอบตัวเลือก 1 ชั่วโมงและ 2 ชั่วโมงเท่านั้น ***
$reservation_date = $checkout_time_dt->format('Y-m-d');
$closing_time_dt = new DateTime("{$reservation_date} " . LIBRARY_CLOSING_TIME_STR);

// ตรวจสอบเงื่อนไขการต่อเวลา 1 ชั่วโมง และ 2 ชั่วโมง
foreach ($extension_options as $duration => $label) {
    $potential_checkout_dt = clone $checkout_time_dt;
    $potential_checkout_dt->modify("+$duration minutes");

    // ตรวจสอบกับเวลาปิดห้องสมุด
    if ($potential_checkout_dt <= $closing_time_dt) {
        $valid_extension_options[$duration] = $label;
    }
}
// การตรวจสอบสูงสุด 2 ชั่วโมง ถูกควบคุมโดย $extension_options ที่กำหนดให้มีสูงสุดเพียง 120 นาที
// และการกรองตามเวลาปิดห้องสมุดด้านบน

if (empty($valid_extension_options)) {
    $status_message = "ไม่สามารถขอเพิ่มเวลาได้: เวลาสิ้นสุดการใช้งานปัจจุบันของคุณใกล้ถึงเวลาปิดห้องสมุดแล้ว";
    $status_type = "error";
    $conn->close();
    header("Location: {$redirect_url}?status_type={$status_type}&message=" . urlencode($status_message));
    exit();
}

$show_form = true; // หากผ่านทุกเงื่อนไข ให้แสดงฟอร์ม

// ----------------------------------------------------
// ⭐ POST: การดำเนินการเพิ่มเวลา (ถ้าผู้ใช้กด Submit)
// ----------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['extension_duration'])) {
    $extension_duration_minutes = (int)$_POST['extension_duration'];

    // 1. ตรวจสอบว่า duration ที่ส่งมาถูกต้องตามที่ระบบกำหนดหรือไม่ (1 ชั่วโมง หรือ 2 ชั่วโมง)
    if (!isset($extension_options[$extension_duration_minutes])) {
        $status_message = "ข้อมูลระยะเวลาการต่อไม่ถูกต้อง";
        $status_type = "error";
    }
    // 2. ตรวจสอบเงื่อนไขกับเวลาปิดห้องสมุดซ้ำ (ป้องกันการแก้ไขฟอร์ม)
    else {
        $new_checkout_dt = clone $checkout_time_dt;
        $new_checkout_dt->modify("+$extension_duration_minutes minutes");

        if ($new_checkout_dt > $closing_time_dt) {
            $status_message = "ไม่สามารถเพิ่มเวลาได้: เกินเวลาปิดห้องสมุด ({$closing_time_dt->format('H:i')})";
            $status_type = "error";
        }
        // 3. ถ้าผ่านทุกเงื่อนไข ให้บันทึกการเพิ่มเวลา
        else {
            $new_checkout_time_str = $new_checkout_dt->format('Y-m-d H:i:s');
            $new_end_time_display = $new_checkout_dt->format('H:i') . ' น.';
            $extension_date = $current_datetime->format('Y-m-d');
            $extension_time_log = $current_datetime->format('H:i:s');

            // อัปเดตตาราง reservations
            $sql_update = "UPDATE reservations SET checkout_time = ? WHERE reservation_id = ?";
            $stmt_update = $conn->prepare($sql_update);
            if ($stmt_update) {
                $stmt_update->bind_param("si", $new_checkout_time_str, $reservation_id);
                if ($stmt_update->execute()) {
                    // Log การต่อเวลาในตาราง renewals (ถ้ามี)
                    // *** หมายเหตุ: ตาราง renewals ใน project (2).sql ไม่มีคอลัมน์ extension_duration_minutes 
                    // ดังนั้นจึงปรับการ Log ให้สอดคล้องกับโครงสร้างตารางเดิม (ไม่ใส่ extension_duration_minutes)
                    // หากต้องการเก็บระยะเวลา ควรเพิ่มคอลัมน์ extension_duration_minutes ในตาราง renewals 
                    // แต่ในที่นี้จะคงไว้ตามโครงสร้างเดิมและตัดตัวแปรที่ใช้ log ออก
                    $sql_log = "INSERT INTO renewals (reservation_id, extension_date, extension_time) 
                                VALUES (?, ?, ?)";
                    $stmt_log = $conn->prepare($sql_log);
                    if ($stmt_log) {
                        $stmt_log->bind_param("iss", $reservation_id, $extension_date, $extension_time_log);
                        $stmt_log->execute();
                        $stmt_log->close();
                    } else {
                        error_log("Failed to prepare renewal log statement: " . $conn->error);
                    }

                    $extension_hours = floor($extension_duration_minutes / 60);
                    $extension_minutes_rem = $extension_duration_minutes % 60;
                    $extension_display = "";
                    if ($extension_hours > 0) $extension_display .= "{$extension_hours} ชม. ";
                    if ($extension_minutes_rem > 0) $extension_display .= "{$extension_minutes_rem} น.";
                    if (empty($extension_display)) $extension_display = "0 นาที";

                    $status_message = "ขอเพิ่มเวลาใช้งานสำเร็จ! ต่อเวลาเพิ่มได้อีก {$extension_display} สิ้นสุดเวลาใหม่ที่ {$new_end_time_display}";
                    $status_type = "success";
                } else {
                    $status_message = "ไม่สามารถอัปเดตเวลาในฐานข้อมูลได้: " . $stmt_update->error;
                }
                $stmt_update->close();
            } else {
                $status_message = "ข้อผิดพลาดในการเตรียมคำสั่งอัปเดต: " . $conn->error;
            }
        }
    }

    $conn->close();
    // Redirect กลับไปหน้า member.php พร้อมสถานะ
    header("Location: {$redirect_url}?status_type={$status_type}&message=" . urlencode($status_message));
    exit();
}

$conn->close(); // ปิดการเชื่อมต่อหากเป็น GET request

// ----------------------------------------------------
// ⭐ HTML: แสดงฟอร์มการต่อเวลา
// ----------------------------------------------------
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ขอเพิ่มเวลาใช้งานห้อง</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }

        .container {
            background-color: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 450px;
            text-align: center;
        }

        h2 {
            color: #004d40;
            margin-bottom: 20px;
        }

        .reservation-info {
            background-color: #e0f2f1;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: left;
            border-left: 5px solid #004d40;
        }

        .reservation-info p {
            margin: 5px 0;
        }

        .form-group {
            margin-bottom: 15px;
            text-align: left;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #333;
        }

        select,
        button {
            width: 100%;
            padding: 10px;
            border-radius: 5px;
            font-size: 16px;
            box-sizing: border-box;
        }

        select {
            border: 1px solid #ccc;
            background-color: #fff;
        }

        button {
            background-color: #007bff;
            color: white;
            border: none;
            cursor: pointer;
            transition: background-color 0.3s;
            margin-top: 10px;
        }

        button:hover {
            background-color: #0056b3;
        }

        .btn-back {
            display: block;
            width: 100%;
            padding: 10px;
            background-color: #6c757d;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin-top: 10px;
        }

        .alert-message {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>

<body>

    <div class="container">
        <h2><i class="fas fa-history"></i> ขอเพิ่มเวลาใช้งานห้อง</h2>

        <?php if ($show_form): ?>

            <div class="reservation-info">
                <p><strong>ห้อง:</strong> <?= htmlspecialchars($reservation['room_name']) ?></p>
                <p><strong>เวลาสิ้นสุดปัจจุบัน:</strong> <?= (new DateTime($reservation['checkout_time']))->format('Y-m-d H:i') ?> น.</p>
                <p><strong>เวลาปิดห้องสมุด:</strong> <?= (new DateTime("{$reservation_date} " . LIBRARY_CLOSING_TIME_STR))->format('H:i') ?> น.</p>
            </div>

            <form method="POST" action="extend_reservation.php">
                <input type="hidden" name="reservation_id" value="<?= htmlspecialchars($reservation_id) ?>">

                <div class="form-group">
                    <label for="extension_duration"><i class="fas fa-clock"></i> เลือกเวลาที่ต้องการเพิ่ม:</label>
                    <select name="extension_duration" id="extension_duration" required>
                        <?php foreach ($valid_extension_options as $duration => $label): ?>
                            <option value="<?= $duration ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" name="extend_submit"><i class="fas fa-paper-plane"></i> ยืนยันขอเพิ่มเวลา</button>
                <a href="<?= $redirect_url ?>" class="btn-back"><i class="fas fa-arrow-left"></i> ยกเลิก/กลับ</a>
            </form>

        <?php else: ?>
            <div class="alert-message alert-error">
                <p><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($status_message) ?></p>
            </div>
            <a href="<?= $redirect_url ?>" class="btn-back"><i class="fas fa-arrow-left"></i> กลับหน้าหลัก</a>
        <?php endif; ?>
    </div>

</body>

</html>