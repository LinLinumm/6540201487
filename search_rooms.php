<?php
session_start();
date_default_timezone_set('Asia/Bangkok'); // ⬅️ ตั้งค่า Time Zone ให้ถูกต้อง (UTC+7)



// กำหนดการเชื่อมต่อฐานข้อมูล (อ้างอิงจากโค้ดเดิม)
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


// 2. ลอจิกการค้นหาและดึงข้อมูลห้อง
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

// 3. ดึงข้อมูลการจองที่กำลังใช้งานอยู่ (Active reservations)
// 🟢 LOGIC: ดึงข้อมูลการจองที่ยังไม่หมดอายุ 15 นาที หรือ เช็คอินแล้ว เพื่อแสดงสถานะ
$reserved_rooms = [];
$sql_reserved = "SELECT 
                    r.room_id, 
                    r.checkout_time, 
                    r.checkin_date,         
                    r.checkin_time,         
                    r.checkin_completed_at, /* ใช้ในการตรวจสอบสถานะ Check-in */
                    r.reservation_id, 
                    r.Email 
                 FROM 
                    reservations r 
                 WHERE 
                    r.cancel_status = 'Active' 
                    AND (
                        /* Case 1: ห้องที่ถูกจองแต่ยังไม่ได้เช็คอิน (และยังไม่หมดเวลา 15 นาที) */
                        (r.checkin_completed_at IS NULL AND STR_TO_DATE(CONCAT(r.checkin_date, ' ', r.checkin_time), '%Y-%m-%d %H:%i:%s') + INTERVAL 15 MINUTE > NOW())
                        /* Case 2: ห้องที่เช็คอินแล้ว (กำลังใช้งาน) */
                        OR r.checkin_completed_at IS NOT NULL
                    )";
$result_reserved = $conn->query($sql_reserved);

if ($result_reserved && $result_reserved->num_rows > 0) {
    while ($row_reserved = $result_reserved->fetch_assoc()) {
        $is_checked_in = !empty($row_reserved['checkin_completed_at']);

        if ($is_checked_in) {
            // สถานะ: กำลังใช้งาน (นับถอยหลังถึงเวลา Checkout)
            $checkout_datetime_str = $row_reserved['checkin_date'] . ' ' . $row_reserved['checkout_time'];
            $timestamp_to_use = strtotime($checkout_datetime_str);
            $status_display = 'ไม่ว่าง (กำลังใช้งาน)';
            $countdown_type = 'checkout';
        } else {
            // สถานะ: รอ Check-in (นับถอยหลังถึง 15 นาทีหมดอายุ)
            $checkin_datetime_str = $row_reserved['checkin_date'] . ' ' . $row_reserved['checkin_time'];
            $checkin_timestamp = strtotime($checkin_datetime_str);
            // ใช้เวลาเริ่มต้นจอง + 15 นาทีเป็นเวลาหมดอายุ
            $timestamp_to_use = $checkin_timestamp + (15 * 60);
            $status_display = 'ไม่ว่าง (รอแอดมินเช็คอิน)';
            $countdown_type = 'checkin_expiry';
        }

        $reserved_rooms[$row_reserved['room_id']] = [
            'status_display' => $status_display,
            'timestamp_to_use' => $timestamp_to_use * 1000, // สำหรับ JavaScript (ms)
            'countdown_type' => $countdown_type,
            'reservation_id' => $row_reserved['reservation_id'],
            'Email' => $row_reserved['Email']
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

        .countdown-display {
            font-size: 1em;
            font-weight: bold;
            color: var(--alert-red);
            /* สีแดงสำหรับนับถอยหลัง */
            margin-top: 5px;
        }

        /* 🟢 NEW: สไตล์สำหรับเวลานับถอยหลังของสถานะรอเช็คอิน */
        .status-waiting-countdown {
            color: var(--ku-green-dark);
            /* ใช้สีเขียวเข้มเพื่อให้เด่นกว่าข้อความสถานะหลัก */
            font-weight: bold;
        }


        .action-button {
            display: block;
            width: 100%;
            padding: 10px;
            background-color: var(--ku-green-dark);
            /* ปุ่มสีเขียวเข้ม */
            color: white;
            text-align: center;
            text-decoration: none;
            border: none;
            border-radius: 0 0 10px 10px;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        .action-button:hover {
            background-color: var(--ku-green-light);
            /* Hover สีเขียวอ่อน */
        }

        .action-button.reserved {
            background-color: #6c757d;
            /* สีเทาสำหรับไม่ว่าง/ปิดใช้งาน */
            cursor: default;
        }

        .action-button.reserved:hover {
            background-color: #6c757d;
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
            // ตรวจสอบว่ามีผลลัพธ์การค้นหาหรือไม่
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $room_id = $row['room_id'];
                    $room_name = $row['room_name'];
                    // $is_reserved จะเป็น true ถ้าห้องนั้นมีการจองที่ Active
                    $is_reserved = isset($reserved_rooms[$room_id]);

                    // 🟢 กำหนดสถานะและเวลาสำหรับ Countdown 
                    $room_status_text = "ว่าง";
                    $status_class = 'status-available';
                    $countdown_html = "";
                    $checkout_timestamp_ms = 0;

                    if ($is_reserved) {
                        $room_status = $reserved_rooms[$room_id];
                        $room_status_text = $room_status['status_display'];
                        $checkout_timestamp_ms = $room_status['timestamp_to_use'];
                        $countdown_type = $room_status['countdown_type']; // 'checkout' or 'checkin_expiry'

                        // กำหนด Class และ HTML ตามสถานะใหม่
                        if ($countdown_type === 'checkin_expiry') {
                            // สถานะ: รอแอดมินเช็คอิน (สีส้ม/เหลือง)
                            $status_class = 'status-waiting';
                            // ❌ NEW LOGIC: ไม่แสดงเวลานับถอยหลังสำหรับสถานะรอแอดมินเช็คอิน
                            $countdown_html = "";
                        } else {
                            // สถานะ: กำลังใช้งาน (สีแดง)
                            $status_class = 'status-reserved';
                            // ✅ แสดงเวลานับถอยหลังสำหรับสถานะกำลังใช้งาน (ถึงเวลา Checkout)
                            $countdown_html = "<p class='countdown-display room-countdown-timer'
                                                id='countdown_{$room_id}'
                                                data-timestamp='{$checkout_timestamp_ms}'
                                                data-countdown-type='{$countdown_type}'>
                                                เหลือเวลา: กำลังโหลด...
                                            </p>";
                        }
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
                        </div>

                        <a href="reserve.php?room_id=<?= $room_id ?>" class="action-button">
                            <i class="fas fa-calendar-alt"></i> จองห้องนี้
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

        // *** โค้ด JavaScript Universal สำหรับนับถอยหลังทั้งหมด ***
        document.addEventListener('DOMContentLoaded', function() {
            // ค้นหาทุกองค์ประกอบที่มีคลาส 'room-countdown-timer'
            const countdowns = document.querySelectorAll('.room-countdown-timer');

            countdowns.forEach(countdownElement => {
                // ดึงค่า timestamp (มิลลิวินาที) จาก data-timestamp attribute
                const targetTimestamp = parseInt(countdownElement.getAttribute('data-timestamp'));
                // 🟢 NEW: ดึงประเภทการนับถอยหลัง (checkin_expiry หรือ checkout)
                const countdownType = countdownElement.getAttribute('data-countdown-type');


                // ตรวจสอบว่ามี timestamp ที่ถูกต้อง (มากกว่า 0)
                if (targetTimestamp > 0) {

                    const countdownInterval = setInterval(function() {
                        const now = new Date().getTime();
                        let timeLeft = targetTimestamp - now;

                        if (timeLeft <= 0) {
                            clearInterval(countdownInterval);

                            // 🟢 NEW LOGIC: ตรวจสอบประเภทการนับถอยหลังเมื่อหมดเวลา
                            if (countdownType === 'checkin_expiry') {
                                // ❌ NOTE: ใน PHP เราจะไม่แสดงองค์ประกอบนี้แล้ว แต่เก็บ Logic ไว้ใน JS เผื่อมีการเปลี่ยนแปลง
                                countdownElement.innerHTML = "<i class='fas fa-times-circle'></i> หมดเวลา Check-in (ยกเลิกอัตโนมัติ)";
                                countdownElement.style.color = 'var(--alert-red)';
                            } else {
                                countdownElement.innerHTML = "<i class='fas fa-times-circle'></i> หมดเวลาการใช้ห้อง";
                            }

                            // รีโหลดหน้าเมื่อนับถอยหลังหมด
                            setTimeout(function() {
                                window.location.reload();
                            }, 5000);
                        } else {
                            // คำนวณเวลาที่เหลือ
                            const hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                            const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
                            const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);

                            // 🟢 NEW LOGIC: ปรับข้อความแสดงผลตามประเภทการนับถอยหลัง
                            let countdownText = 'เหลือเวลา: ';
                            if (countdownType === 'checkin_expiry') {
                                countdownText = 'หมดเวลา Check-in ใน: ';
                                // เพิ่มการแจ้งเตือนเมื่อใกล้หมดเวลา Check-in (เช่น เหลือ 5 นาทีสุดท้าย)
                                const totalMinutesLeft = Math.floor(timeLeft / (1000 * 60));
                                if (totalMinutesLeft <= 5) {
                                    countdownElement.style.color = 'var(--alert-red)'; // เปลี่ยนเป็นสีแดงเตือน
                                }
                            }

                            // แสดงผล
                            countdownElement.innerHTML = `<i class="fas fa-hourglass-half"></i> ${countdownText} ${hours} ชม. ${minutes} น. ${seconds} วินาที`;
                        }
                    }, 1000);
                } else {
                    // กรณีที่เวลาหมดแล้วหรือมีข้อผิดพลาดในการบันทึกเวลา
                    countdownElement.innerHTML = "หมดเวลาการใช้ห้อง / เวลาไม่ถูกต้อง";
                }
            });
        });
        // *** สิ้นสุดโค้ด JavaScript Universal สำหรับนับถอยหลังทั้งหมด ***
    </script>
</body>

</html>