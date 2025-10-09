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
include 'db_connect.php';

// ดึงข้อมูลผู้ใช้จากฐานข้อมูล
$user_email = $_SESSION['user_email'];

// SQL Query เพื่อดึงข้อมูลสมาชิก
// *** ตรวจสอบว่าคอลัมน์ 'student_id' และ 'Email' สะกดถูกต้อง ***
$sql_user = "SELECT student_id, name_prefix, first_name, last_name FROM member WHERE Email = ?";
$stmt_user = $conn->prepare($sql_user);

// *** ตรวจสอบความล้มเหลวของ prepare() ***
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
}
$stmt_user->close();

// ดึงข้อมูลการจองปัจจุบันของผู้ใช้
$current_reservation = null;
if (!empty($user_id)) {
    // *** ใช้ cancel_status='Active' ในการค้นหาการจองปัจจุบัน ***
    $sql_res = "SELECT r.*, sr.room_name FROM reservations r 
                JOIN study_rooms sr ON r.room_id = sr.room_id 
                WHERE r.Email = ? AND r.cancel_status = 'Active'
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
    }
    $stmt_res->close();
}

$conn->close();

// กำหนดตัวแปรสำหรับ JavaScript
$checkout_timestamp = 0;
if ($current_reservation && isset($current_reservation['checkout_time'])) {
    $checkout_timestamp = strtotime($current_reservation['checkout_time']) * 1000;
}
// Note: หากฐานข้อมูลใช้ end_time เป็นเวลาสิ้นสุด ควรเปลี่ยนเป็น $current_reservation['end_time']
// แต่ในโค้ดนี้ใช้ checkout_time ตามโครงสร้างเดิมของ member.php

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
                    <a href="search_rooms.php">ค้นหาห้อง</a>
                    <a href="closure_status.php">วันเปิด-ปิด</a>
                    <a href="profile.php">ข้อมูลส่วนตัว</a>
                    <a href="logout.php">ออกจากระบบ</a>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <h2>ยินดีต้อนรับเข้าสู่ระบบจองห้องศึกษา</h2>

        <?php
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
            // ใช้ column names ที่น่าจะถูกต้อง
            $start_time = $current_reservation['checkin_time'] ?? $current_reservation['booking_time'];
            // ใช้ end_time จากการจอง เพื่อให้สอดคล้องกับ extend_reservation.php
            $end_time = $current_reservation['end_time'] ?? $current_reservation['checkout_time'] ?? 'N/A';
            $status_text = ($current_reservation['cancel_status'] == 'Active' ? 'กำลังใช้งาน' : htmlspecialchars($current_reservation['cancel_status']));

            // ใช้ end_time ในการกำหนด checkout_timestamp เพื่อความสอดคล้อง
            $checkout_timestamp = strtotime($end_time) * 1000;
        ?>
            <div class="content-card">
                <h3><i class="fas fa-clock"></i> การจองห้องปัจจุบัน</h3>
                <div class="reservation-info">
                    <p><strong>ห้อง:</strong> <?= htmlspecialchars($current_reservation['room_name']) ?> (<?= htmlspecialchars($current_reservation['room_id']) ?>)</p>
                    <p><strong>เริ่มต้น:</strong> <?= date('Y-m-d H:i น.', strtotime($start_time)) ?></p>
                    <p><strong>สิ้นสุด:</strong> <?= date('Y-m-d H:i น.', strtotime($end_time)) ?></p>
                    <p><strong>สถานะ:</strong> <?= $status_text ?></p>
                </div>

                <?php if ($checkout_timestamp > 0): ?>
                    <div id="countdown-display" class="countdown-display"></div>
                <?php endif; ?>

                <?php
                // ตรวจสอบว่ามีคอลัมน์สำหรับการ Check-in แยกหรือไม่
                if (!empty($current_reservation['checkin_time']) && $current_reservation['cancel_status'] == 'Active' && strtotime($current_reservation['checkin_time']) === strtotime($current_reservation['booking_time'])):
                ?>
                    <a href="checkin.php?id=<?= $current_reservation['reservation_id'] ?>" class="action-button" style="background-color: #28a745;">
                        <i class="fas fa-sign-in-alt"></i> ยืนยันเข้าใช้งาน (Check-in)
                    </a>
                <?php endif; ?>

                <form action="extend_reservation.php" method="POST" style="display: inline-block;">
                    <input type="hidden" name="reservation_id" value="<?= htmlspecialchars($current_reservation['reservation_id']) ?>">
                    <button type="submit" class="action-button" style="background-color: #2acb45; border: none; cursor: pointer;">
                        <i class="fas fa-times-circle"></i> ขอเพิ่มเวลาการใช้งานห้อง
                    </button>
                </form>
            </div>
        <?php else: ?>
            <div class="content-card">
                <i class="fas fa-info-circle" style="color: #00796b; font-size: 3em; margin-bottom: 10px;"></i>
                <p>คุณไม่มีการจองที่กำลังใช้งานอยู่</p>
                <p>สามารถค้นหาและจองห้องเพื่อใช้บริการได้เลย</p>
                <a href="search_rooms.php" class="action-button">ค้นหาและจองห้อง</a>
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

        // JavaScript Countdown Timer
        // Note: ต้องอัปเดตค่า checkoutTimestamp ให้ใช้เวลา end_time/checkout_time ที่ถูกต้องจากฐานข้อมูล
        var checkoutTimestamp = <?= $checkout_timestamp ?>;
        var countdownElement = document.getElementById('countdown-display');

        if (checkoutTimestamp > 0 && countdownElement) {
            function updateCountdown() {
                // ไม่ต้องแก้ไขโค้ด JavaScript ในส่วนนี้ เพราะ JavaScript จะใช้ Time Zone ของ Browser ผู้ใช้ ซึ่งถูกต้องแล้ว
                var now = new Date().getTime();
                var timeLeft = checkoutTimestamp - now;

                if (timeLeft < 0) {
                    clearInterval(countdownTimer);
                    countdownElement.innerHTML = "หมดเวลาการจองแล้ว";
                    // Reload page after a delay
                    setTimeout(() => {
                        window.location.reload();
                    }, 5000);
                } else {
                    var hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                    var minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
                    var seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);
                    countdownElement.innerHTML = `เหลือเวลา: ${hours} ชม. ${minutes} น. ${seconds} วินาที`;
                }
            }
            var countdownTimer = setInterval(updateCountdown, 1000);
            updateCountdown();
        }
    </script>
</body>

</html>