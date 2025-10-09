<?php
session_start();
// ⬅️ สำคัญ: ตั้งค่า Time Zone ให้ถูกต้องเพื่อให้เวลาที่คำนวณใน PHP ตรงกับเวลาจริง
date_default_timezone_set('Asia/Bangkok');


// *** กรุณาตรวจสอบว่าไฟล์ 'db_connect.php' มีอยู่จริง และตัวแปร $conn ถูกกำหนดค่าอย่างถูกต้อง ***
// ถ้าไม่มีไฟล์ดังกล่าว โปรดใช้โค้ดเชื่อมต่อฐานข้อมูลตรงนี้แทน:
/*
$servername = "localhost";
$username = "Project";
$password = "6540201487";
$dbname = "project";
$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("การเชื่อมต่อล้มเหลว: " . $conn->connect_error);
}
*/
include 'db_connect.php';

// ************************************************
// ************* ดึงข้อมูลและประมวลผล PHP *************
// ************************************************

$rooms = [];
$user_name = "ผู้ใช้งาน";
$current_time_str = date('H:i:s'); // NEW: เวลาปัจจุบันสำหรับตรวจสอบการหมดเวลา


// 1. ดึงข้อมูลผู้ใช้จากฐานข้อมูล
if (isset($_SESSION['user_email'])) {
    $email = $_SESSION['user_email'];

    $sql_user = "SELECT name_prefix, first_name, last_name FROM member WHERE Email = ?";
    $stmt_user = $conn->prepare($sql_user);

    if ($stmt_user) {
        $stmt_user->bind_param("s", $email);
        $stmt_user->execute();
        $result_user = $stmt_user->get_result();

        if ($row_user = $result_user->fetch_assoc()) {
            $user_name = trim($row_user['name_prefix'] . ' ' . $row_user['first_name'] . ' ' . $row_user['last_name']);
        }
        $stmt_user->close();
    }
}


// 2. ดึงข้อมูลห้องทั้งหมด
$sql_rooms = "SELECT room_id, room_name FROM study_rooms ORDER BY room_id";
$result_rooms = $conn->query($sql_rooms);


// ⭐ NEW CODE BLOCK: ดึงข้อมูลการจองที่กำลังใช้งานอยู่ พร้อมสถานะการเช็คอิน
$reserved_rooms = [];
$sql_reserved = "SELECT r.room_id, r.checkout_time, r.reservation_id, r.Email, r.checkin_completed_at FROM reservations r WHERE r.cancel_status = 'Active'";
$result_reserved = $conn->query($sql_reserved);

if ($result_reserved && $result_reserved->num_rows > 0) {
    while ($row_reserved = $result_reserved->fetch_assoc()) {
        $checkout_time = $row_reserved['checkout_time'];

        // ตรวจสอบว่าการจองหมดเวลาแล้วหรือไม่ (เทียบกับเวลาปัจจุบัน)
        // NOTE: ต้องตรวจสอบเฉพาะเวลา (H:i:s) เท่านั้น เพราะตาราง reservations เก็บ checkin_date, checkin_time (H:i:s), checkout_time (Y-m-d H:i:s)
        // แต่ตรรกะเดิมในไฟล์นี้ใช้เพียง checkout_time (H:i:s) ซึ่งอาจมีปัญหาหากจองข้ามวัน (แต่ระบบจองต่อในวันเดียวกัน)
        // อ้างอิงจากโค้ดเดิมที่จองต่อในวันเดียวกัน จึงใช้ H:i:s เปรียบเทียบ
        $checkout_expired = (strtotime($checkout_time) <= strtotime($current_time_str));

        $reserved_rooms[$row_reserved['room_id']] = [
            'checkout_time' => $checkout_time,
            'reservation_id' => $row_reserved['reservation_id'],
            'Email' => $row_reserved['Email'],
            // สถานะการเช็คอิน: เป็น true หากมีค่า checkin_completed_at
            'is_checked_in' => !empty($row_reserved['checkin_completed_at']),
            'is_expired' => $checkout_expired // สถานะการหมดเวลา
        ];
    }
}
// ⭐ END NEW CODE BLOCK

// ************************************************
// ************* ส่วนแสดงผล HTML *************
// ************************************************
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>หน้าหลัก - ระบบจองห้องศึกษา</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* ... CSS เดิม ... */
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
            background-color: #f1f1f1;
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

        h2 {
            color: #004d40;
            text-align: center;
            margin-bottom: 25px;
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
        }

        .room-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.2);
        }

        .room-card img {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }

        .room-info {
            padding: 15px;
        }

        .room-name {
            font-size: 1.5em;
            color: #004d40;
            margin-top: 0;
            margin-bottom: 5px;
        }

        .room-status {
            font-weight: bold;
            margin-bottom: 10px;
        }

        .status-available {
            color: #28a745;
            /* สีเขียว */
        }

        .status-reserved {
            color: #dc3545;
            /* สีแดง */
        }

        /* ⭐ CSS เดิม: สำหรับสถานะรอเช็คอิน */
        .status-reserved-pending {
            color: orange;
        }

        .countdown-display {
            font-size: 1em;
            font-weight: bold;
            color: #d32f2f;
            margin-top: 5px;
        }


        .action-button {
            display: block;
            width: 100%;
            padding: 10px;
            background-color: #00796b;
            /* สีเขียวสำหรับห้องว่างจริง */
            color: white;
            text-align: center;
            text-decoration: none;
            border: none;
            border-radius: 0 0 10px 10px;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        .action-button:hover {
            background-color: #004d40;
        }

        /* ⭐ NEW CSS: ปุ่มจองสำหรับห้องที่ถูกจองแล้ว (แต่จองต่อได้) */
        .action-button.reserved-active-booking {
            background-color: #ff9800;
            /* สีส้ม */
        }

        .action-button.reserved-active-booking:hover {
            background-color: #e65100;
        }

        /* ลบคลาส .reserved ที่ใช้สำหรับปุ่ม Disabled เดิมออก */
        /* .action-button.reserved { ... } */

        /* สำหรับหน้าจอขนาดเล็ก */
        @media (max-width: 768px) {
            .room-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <h1>ระบบการจองห้องศึกษาด้วยตนเองของห้องสมุดมหาวิทยาลัย</h1>
        <div class="user-info">
            <div class="dropdown">
                <a href="#" class="dropbtn" onclick="toggleDropdown()">เมนู <i class="fas fa-caret-down"></i></a>
                <div id="dropdownContent" class="dropdown-content">
                    <a href="login.php">เข้าสู่ระบบ</a>

                    <a href="library_hours.php">ตรวจสอบวันและเวลาทำการ</a>

                </div>
            </div>

        </div>
    </div>

    <div class="container">
        <h2>สถานะห้องศึกษาทั้งหมด</h2>

        <div class="room-grid">
            <?php
            if ($result_rooms && $result_rooms->num_rows > 0) {
                while ($row = $result_rooms->fetch_assoc()) {
                    $room_id = $row['room_id'];
                    $room_name = $row['room_name'];
                    $is_reserved = isset($reserved_rooms[$room_id]);

                    // ⭐ NEW: ดึงสถานะการเช็คอินและการหมดเวลา
                    $is_checked_in = $is_reserved ? $reserved_rooms[$room_id]['is_checked_in'] : false;
                    $is_expired = $is_reserved ? $reserved_rooms[$room_id]['is_expired'] : false; // NEW

                    // ⭐ NEW: กำหนดสถานะและ Class ตามการเช็คอิน
                    $room_status_text = "ว่าง";
                    $status_class = "status-available";
                    if ($is_reserved) {
                        if ($is_checked_in) {
                            $room_status_text = $is_expired ? "ว่าง (รอคืนห้อง)" : "ไม่ว่าง (กำลังใช้งาน)";
                            $status_class = $is_expired ? "status-reserved" : "status-reserved";
                        } else {
                            $room_status_text = "ไม่ว่าง (รอเช็คอิน)";
                            $status_class = "status-reserved-pending";
                        }
                    }

                    $checkout_time = $is_reserved ? $reserved_rooms[$room_id]['checkout_time'] : null;
                    $reservation_id = $is_reserved ? $reserved_rooms[$room_id]['reservation_id'] : null;

                    // *** การคำนวณ timestamp ***
                    $checkout_timestamp_ms = 0;
                    // ⭐ เงื่อนไขใหม่: ต้องมีการจอง, มีการเช็คอินเสร็จสิ้นแล้ว และยังไม่หมดเวลา
                    if ($is_reserved && $is_checked_in && !$is_expired && $checkout_time) {
                        // แปลง datetime string เป็น UNIX timestamp (วินาที) แล้วคูณ 1000
                        $checkout_timestamp_ms = strtotime($checkout_time) * 1000;
                    }
                    // *** สิ้นสุดการปรับปรุง ***

                    // ⭐ NEW LOGIC: การแสดงปุ่มจอง (เปลี่ยนจาก disabled button เป็น active link)
                    $button_link = "reserve.php?room_id=" . $room_id;
                    $button_class = "action-button";
                    $button_text = "<i class=\"fas fa-calendar-alt\"></i> จองห้องนี้";

                    if ($is_reserved) {
                        // ถ้าห้องถูกจองแล้ว (Active reservation) ให้ใช้สีปุ่มที่แตกต่าง
                        $button_class .= " reserved-active-booking";
                    }
            ?>
                    <div class="room-card">

                        <div class="room-info">
                            <h3 class="room-name"><i class="fas fa-cube"></i> ห้อง: <?= htmlspecialchars($room_name) ?> (<?= htmlspecialchars($room_id) ?>)</h3>
                            <p class="room-status <?= $status_class ?>">
                                <i class="fas fa-circle" style="font-size: 0.8em;"></i> สถานะ: <?= $room_status_text ?>
                            </p>

                            <?php
                            // ⭐ NEW: แสดงเวลานับถอยหลังเฉพาะเมื่อเช็คอินเสร็จแล้วและยังไม่หมดเวลา
                            if ($is_reserved && $is_checked_in && !$is_expired): ?>
                                <p class="countdown-display room-countdown-timer"
                                    id="countdown_<?= $room_id ?>"
                                    data-timestamp="<?= $checkout_timestamp_ms ?>">
                                    เหลือเวลา: กำลังโหลด...
                                </p>
                            <?php elseif ($is_reserved && !$is_checked_in): ?>
                                <p class="countdown-display" style="color: orange; font-weight: bold;">
                                    รอเจ้าหน้าที่เช็คอินเพื่อเริ่มนับเวลา
                                </p>
                            <?php elseif ($is_reserved && $is_expired): ?>
                                <p class="countdown-display" style="color: green; font-weight: bold;">
                                    ห้องว่างให้จองถัดไปแล้ว
                                </p>
                            <?php endif; ?>
                        </div>

                        <a href="<?= $button_link ?>" class="<?= $button_class ?>">
                            <?= $button_text ?>
                        </a>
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

        // ⭐ NEW JAVASCRIPT: ฟังก์ชัน Universal สำหรับนับถอยหลัง
        document.addEventListener('DOMContentLoaded', function() {
            // ค้นหาทุกองค์ประกอบที่มีคลาส 'room-countdown-timer'
            const countdowns = document.querySelectorAll('.room-countdown-timer');

            countdowns.forEach(countdownElement => {
                // ดึงค่า timestamp (มิลลิวินาที) จาก data-timestamp attribute
                const checkoutTimestamp = parseInt(countdownElement.getAttribute('data-timestamp'));

                // ตรวจสอบว่ามี timestamp ที่ถูกต้อง (มากกว่า 0)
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
                            // คำนวณเวลาที่เหลือ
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
                } else {
                    // กรณีที่เวลาหมดแล้วหรือมีข้อผิดพลาดในการบันทึกเวลา
                    // โค้ดนี้ถูกจัดการด้วย PHP ด้านบนแล้ว
                }
            });
        });
        // ⭐ END NEW JAVASCRIPT
    </script>
</body>

</html>