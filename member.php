<?php
session_start();
date_default_timezone_set('Asia/Bangkok'); // ⬅️ เพิ่ม/แก้ไข: ตั้งค่า Time Zone ให้ถูกต้อง

// ตรวจสอบว่าผู้ใช้ได้เข้าสู่ระบบแล้วหรือไม่
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

// ควรมีไฟล์ db_connect.php ที่เชื่อมต่อฐานข้อมูลและกำหนดตัวแปร $conn
// หากคุณไม่มีไฟล์ db_connect.php โปรดใช้โค้ดเชื่อมต่อฐานข้อมูลที่ถูกต้องตรงนี้
// ตัวอย่าง:
// $conn = new mysqli("localhost", "Project", "6540201487", "project");
// if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }
// *** สมมติว่าไฟล์ db_connect.php มีอยู่จริง ***
include 'db_connect.php';

// ดึงข้อมูลผู้ใช้จากฐานข้อมูล
$user_email = $_SESSION['user_email'];

// 💡 NEW: เพิ่มตัวแปรสำหรับสถานะและเหตุผล
$user_status = 'active';
$deactivation_reason = '';

// 💡 MODIFIED: SQL Query เพื่อดึงข้อมูลสมาชิก (เพิ่ม status และ deactivation_reason)
$sql_user = "SELECT student_id, name_prefix, first_name, last_name, status, deactivation_reason FROM member WHERE Email = ?";
$stmt_user = $conn->prepare($sql_user);

if ($stmt_user === false) {
    die("Error preparing user SQL: " . $conn->error);
}

$stmt_user->bind_param("s", $user_email);
$stmt_user->execute();
$result_user = $stmt_user->get_result();

$user_id = null;
$user_name = "ผู้ใช้งาน";
if ($result_user->num_rows > 0) {
    $row_user = $result_user->fetch_assoc();
    $user_id = $row_user['student_id'];
    $user_name = trim($row_user['name_prefix'] . ' ' . $row_user['first_name'] . ' ' . $row_user['last_name']);

    // 💡 NEW: ดึงค่าสถานะและเหตุผล
    $user_status = $row_user['status'] ?? 'active';
    $deactivation_reason = $row_user['deactivation_reason'] ?? '';
}
$stmt_user->close();

// ดึงข้อมูลการจองปัจจุบันของผู้ใช้ (ที่ยัง Active และยังไม่หมดอายุ/ใช้งานอยู่)
$current_reservation = null;
$target_timestamp_ms = 0;
$status_text = "";
$countdown_type = ""; // 'checkin_expiry' หรือ 'checkout'

if (!empty($user_email)) {
    // 🟢 NEW LOGIC: ดึงการจองที่ยัง Active และยังไม่หมดเวลา (ใช้ Logic คล้าย search_rooms_new.php)
    $sql_res = "SELECT 
                    r.*, 
                    sr.room_name 
                FROM 
                    reservations r 
                JOIN 
                    study_rooms sr ON r.room_id = sr.room_id 
                WHERE 
                    r.Email = ? AND r.cancel_status = 'Active'
                    AND (
                        /* Case 1: ห้องที่ถูกจองแต่ยังไม่ได้เช็คอิน (และยังไม่หมดเวลา 15 นาที) */
                        (r.checkin_completed_at IS NULL AND STR_TO_DATE(CONCAT(r.checkin_date, ' ', r.checkin_time), '%Y-%m-%d %H:%i:%s') + INTERVAL 15 MINUTE > NOW())
                        /* Case 2: ห้องที่เช็คอินแล้ว (กำลังใช้งาน) */
                        OR r.checkin_completed_at IS NOT NULL
                    )
                ORDER BY r.reservation_id DESC LIMIT 1";
    $stmt_res = $conn->prepare($sql_res);

    if ($stmt_res === false) {
        die("Error preparing reservation SQL: " . $conn->error);
    }

    $stmt_res->bind_param("s", $user_email);
    $stmt_res->execute();
    $result_res = $stmt_res->get_result();

    if ($result_res->num_rows > 0) {
        $current_reservation = $result_res->fetch_assoc();

        // 🟢 NEW LOGIC: กำหนดสถานะและเวลาเป้าหมาย
        $is_checked_in = !empty($current_reservation['checkin_completed_at']);

        if ($is_checked_in) {
            // สถานะ: กำลังใช้งาน (นับถอยหลังถึงเวลา Checkout)
            $checkout_datetime_str = $current_reservation['checkin_date'] . ' ' . $current_reservation['checkout_time'];
            $target_timestamp_ms = strtotime($checkout_datetime_str) * 1000;
            $status_text = 'กำลังใช้งาน (Check-in แล้ว)';
            $countdown_type = 'checkout';
        } else {
            // สถานะ: รอ Check-in (นับถอยหลังถึง 15 นาทีหมดอายุ)
            $checkin_datetime_str = $current_reservation['checkin_date'] . ' ' . $current_reservation['checkin_time'];
            $checkin_timestamp = strtotime($checkin_datetime_str);
            // ใช้เวลาเริ่มต้นจอง + 15 นาทีเป็นเวลาหมดอายุ
            $target_timestamp_ms = ($checkin_timestamp + (15 * 60)) * 1000;
            $status_text = 'รอ Check-in (หมดอายุใน 15 นาที)';
            $countdown_type = 'checkin_expiry';
        }
    }
    $stmt_res->close();
}

$conn->close();

?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>หน้าหลักสมาชิก</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* สไตล์ CSS ของคุณที่นี่ */
        /* ... (CSS ส่วนอื่น ๆ คงเดิม) ... */
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 0;
            color: #333;
        }

        .header {
            background-color: #004d40;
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
            background-color: #004d40;
            color: white;
            padding: 10px 15px;
            border: none;
            cursor: pointer;
            font-size: 16px;
            border-radius: 5px;
        }

        .dropdown-content {
            display: none;
            position: absolute;
            background-color: #f9f9f9;
            min-width: 160px;
            box-shadow: 0px 8px 16px 0px rgba(0, 0, 0, 0.2);
            z-index: 1;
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
            background-color: #f1f1f1;
        }

        .dropdown-content.show {
            display: block;
        }

        .container {
            max-width: 800px;
            margin: 50px auto;
            padding: 30px;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        h2 {
            color: #004d40;
            margin-bottom: 20px;
        }

        .content-card {
            background-color: #e8f5e9;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 5px solid #00796b;
            text-align: left;
        }

        .content-card-warning {
            background-color: #fff3cd;
            border-left: 5px solid #ffc107;
        }

        .action-button {
            display: inline-block;
            padding: 10px 20px;
            margin-top: 15px;
            background-color: #00796b;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background-color 0.3s;
        }

        .action-button:hover {
            background-color: #004d40;
        }

        .reservation-info {
            margin-top: 10px;
            line-height: 1.8;
        }

        .countdown-display {
            font-size: 1.4em;
            font-weight: bold;
            color: #d32f2f;
            margin-top: 10px;
        }

        /* 🟢 NEW: สไตล์เพิ่มเติมสำหรับสถานะรอ Check-in */
        .status-waiting {
            color: #d89e00;
            /* สีส้มอมเหลือง */
            font-weight: bold;
        }
    </style>
</head>

<body>
    <div class="header">
        <h1>หน้าหลักสมาชิก</h1>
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
        <h2>ยินดีต้อนรับเข้าสู่ระบบจองห้องศึกษา</h2>

        <?php if ($user_status === 'deactivated'): ?>
            <div class="alert alert-danger" style="background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; padding: 15px; margin-bottom: 20px; border-radius: 5px; text-align: center;">
                <h4 style="margin-top: 0; color: #721c24;"><i class="fas fa-ban"></i> **บัญชีถูกระงับการใช้งาน**</h4>
                <p>คุณไม่สามารถทำการจองห้องได้เนื่องจากบัญชีนี้ถูกระงับสถานะสมาชิก</p>
                <p style="font-size: 1.1em;"><strong>สาเหตุ:</strong> <?php echo htmlspecialchars($deactivation_reason); ?></p>
                <p>โปรดติดต่อเจ้าหน้าที่ห้องสมุดเพื่อสอบถามรายละเอียดเพิ่มเติม</p>
            </div>
        <?php endif; ?>

        <?php
        // ... (ส่วนการแสดง Message และ User ID Warning คงเดิม) ...
        if (isset($_GET['message']) && isset($_GET['status_type'])) {
            $message = htmlspecialchars($_GET['message']);
            $status_type = htmlspecialchars($_GET['status_type']); // success, error, warning

            $card_class = "content-card";
            $icon = '<i class="fas fa-info-circle"></i>';
            $style_color = '#00796b'; // default success

            if ($status_type === 'error') {
                $card_class .= " content-card-warning";
                $icon = '<i class="fas fa-times-circle"></i>';
                $style_color = '#d32f2f';
            } elseif ($status_type === 'warning') {
                // สำหรับ warning จะใช้สีส้ม
                $card_class = "content-card content-card-warning"; // ใช้ content-card-warning เพื่อให้มีพื้นหลังเหลือง
                $icon = '<i class="fas fa-exclamation-triangle"></i>';
                $style_color = '#ffc107'; // สีขอบและหัวข้อเป็นสีส้ม
            } else {
                // success
                $icon = '<i class="fas fa-check-circle"></i>';
            }
        ?>
            <div class="<?= $card_class ?>" style="border-left-color: <?= $style_color ?>; background-color: <?= ($status_type === 'error' || $status_type === 'warning') ? '#fff3cd' : '#e8f5e9' ?>;">
                <h3 style="color: <?= $style_color ?>;"><?= $icon ?> แจ้งเตือนจากระบบ</h3>
                <p style="color: #333;"><?= $message ?></p>
            </div>
        <?php } ?>
        <?php if (empty($user_id)): ?>
            <div class="content-card content-card-warning">
                <h3><i class="fas fa-exclamation-triangle"></i> ข้อมูลส่วนตัวไม่สมบูรณ์</h3>
                <p><strong>ไม่พบรหัสนิสิตของคุณในระบบ</strong> กรุณาอัปเดตข้อมูลส่วนตัวในหน้าโปรไฟล์เพื่อดำเนินการจองห้องได้</p>
                <a href="profile.php" class="action-button" style="background-color: #ffc107; color: #333;">
                    <i class="fas fa-user-edit"></i> อัปเดตข้อมูลส่วนตัว
                </a>
            </div>
        <?php endif; ?>

        <?php if ($current_reservation):
            // ใช้ข้อมูลจาก $current_reservation ที่ดึงมาใหม่
            $start_time = $current_reservation['checkin_time'];
            $end_time = $current_reservation['checkout_time'];

            // 🟢 NEW: ใช้สถานะที่คำนวณไว้ด้านบน
            $is_waiting_checkin = ($countdown_type === 'checkin_expiry');
            $status_class = $is_waiting_checkin ? 'status-waiting' : ''; // ใช้สไตล์เตือนสำหรับรอ Check-in
        ?>
            <div class="content-card">
                <h3><i class="fas <?= $is_waiting_checkin ? 'fa-hourglass-half' : 'fa-clock' ?>"></i> การจองห้องปัจจุบัน</h3>
                <div class="reservation-info">
                    <p><strong>ห้อง:</strong> <?= htmlspecialchars($current_reservation['room_name']) ?> (<?= htmlspecialchars($current_reservation['room_id']) ?>)</p>
                    <p><strong>เริ่มต้น:</strong> <?= date('Y-m-d H:i น.', strtotime($current_reservation['checkin_date'] . ' ' . $start_time)) ?></p>
                    <p><strong>สิ้นสุด:</strong> <?= date('Y-m-d H:i น.', strtotime($current_reservation['checkin_date'] . ' ' . $end_time)) ?></p>
                    <p><strong>สถานะ:</strong> <span class="<?= $status_class ?>"><?= $status_text ?></span></p>
                </div>

                <?php if ($target_timestamp_ms > 0): ?>
                    <div id="countdown-display"
                        class="countdown-display"
                        data-timestamp="<?= $target_timestamp_ms ?>"
                        data-countdown-type="<?= $countdown_type ?>">
                        เหลือเวลา: กำลังโหลด...
                    </div>
                <?php endif; ?>

                <?php
                // 🟢 NEW LOGIC: แสดงปุ่ม Check-in เฉพาะเมื่ออยู่ในสถานะ "รอ Check-in" เท่านั้น
                if ($is_waiting_checkin):
                ?>
                <?php endif; ?>

                <?php
                // 🟢 NEW LOGIC: แสดงปุ่มขอเพิ่มเวลาเฉพาะเมื่อ Check-in แล้ว (กำลังใช้งาน)
                if (!$is_waiting_checkin && $current_reservation['checkin_completed_at']):
                ?>
                    <form action="extend_reservation.php" method="POST" style="display: inline-block;">
                        <input type="hidden" name="reservation_id" value="<?= htmlspecialchars($current_reservation['reservation_id']) ?>">
                        <button type="submit" class="action-button" style="background-color: #00796b; border: none; cursor: pointer;">
                            <i class="fas fa-plus-circle"></i> ขอเพิ่มเวลาการใช้งานห้อง
                        </button>
                    </form>
                <?php endif; ?>

            </div>
        <?php else: ?>
            <div class="content-card">
                <i class="fas fa-info-circle" style="color: #00796b; font-size: 3em; margin-bottom: 10px;"></i>
                <p>คุณไม่มีการจองที่กำลังใช้งานอยู่</p>
                <p>สามารถค้นหาและจองห้องเพื่อใช้บริการได้เลย</p>
                <a href="search_rooms_new.php" class="action-button">ค้นหาและจองห้อง</a>
            </div>
        <?php endif; ?>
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

        // 🟢 NEW: JavaScript Countdown Timer (ปรับปรุงให้รองรับ 2 สถานะ)
        document.addEventListener('DOMContentLoaded', function() {
            var countdownElement = document.getElementById('countdown-display');

            if (countdownElement) {
                const targetTimestamp = parseInt(countdownElement.getAttribute('data-timestamp'));
                const countdownType = countdownElement.getAttribute('data-countdown-type'); // 'checkin_expiry' หรือ 'checkout'

                if (targetTimestamp > 0) {
                    function updateCountdown() {
                        var now = new Date().getTime();
                        var timeLeft = targetTimestamp - now;

                        if (timeLeft <= 0) {
                            clearInterval(countdownTimer);

                            if (countdownType === 'checkin_expiry') {
                                countdownElement.innerHTML = "<i class='fas fa-times-circle'></i> หมดเวลา Check-in (ยกเลิกอัตโนมัติ)";
                                countdownElement.style.color = '#d32f2f'; // สีแดง
                            } else {
                                countdownElement.innerHTML = "<i class='fas fa-times-circle'></i> หมดเวลาการใช้ห้อง";
                            }

                            // Reload page after a delay
                            setTimeout(() => {
                                window.location.reload();
                            }, 5000);
                        } else {
                            var hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                            var minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
                            var seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);

                            let countdownText = 'เหลือเวลา: ';
                            if (countdownType === 'checkin_expiry') {
                                countdownText = 'เหลือเวลา Check-in: ';
                                // เพิ่มการแจ้งเตือนเมื่อใกล้หมดเวลา Check-in
                                const totalMinutesLeft = Math.floor(timeLeft / (1000 * 60));
                                if (totalMinutesLeft <= 5) {
                                    countdownElement.style.color = '#d32f2f'; // เปลี่ยนเป็นสีแดงเตือน
                                } else {
                                    countdownElement.style.color = '#d89e00'; // สีส้มอมเหลืองสำหรับรอ Check-in
                                }
                            } else {
                                // สีแดงปกติสำหรับการนับถอยหลัง Checkout
                                countdownElement.style.color = '#d32f2f';
                            }

                            countdownElement.innerHTML = `<i class="fas fa-hourglass-half"></i> ${countdownText} ${hours} ชม. ${minutes} น. ${seconds} วินาที`;
                        }
                    }
                    var countdownTimer = setInterval(updateCountdown, 1000);
                    updateCountdown();
                } else {
                    countdownElement.innerHTML = "ไม่สามารถนับถอยหลังได้";
                }
            }
        });
        // *** สิ้นสุดโค้ด JavaScript Countdown Timer ***
    </script>
</body>

</html>