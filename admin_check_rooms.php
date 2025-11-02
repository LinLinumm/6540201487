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

// 2. ดึงข้อมูลการจองที่กำลังใช้งานอยู่ (Active) และจัดกลุ่มตามห้องและเรียงตามเวลาเริ่มจอง
// ✅ MODIFIED: เปลี่ยนการเรียงลำดับเพื่อให้การจองที่เร็วที่สุดขึ้นก่อน
$sql_reserved = "SELECT 
                    r.reservation_id, r.room_id, r.checkout_time, r.Email, r.checkin_date, r.checkin_time,
                    m.name_prefix, m.first_name, m.last_name, m.student_id,
                    (SELECT COUNT(rb.reservation_id) FROM roombookings rb WHERE rb.reservation_id = r.reservation_id) AS checked_in_count
                 FROM reservations r
                 JOIN member m ON r.Email = m.Email
                 WHERE r.cancel_status = 'Active' 
                 ORDER BY r.room_id, r.checkin_date ASC, r.checkin_time ASC"; // ⭐ NEW ORDER BY

$result_reserved = $conn->query($sql_reserved);

if ($result_reserved && $result_reserved->num_rows > 0) {
    while ($row_reserved = $result_reserved->fetch_assoc()) {
        $room_id = $row_reserved['room_id'];

        // ⭐ NEW: Store ALL active reservations for the room
        $row_reserved['is_checked_in_db'] = ($row_reserved['checked_in_count'] > 0);
        $row_reserved['student_name'] = trim($row_reserved['name_prefix'] . ' ' . $row_reserved['first_name'] . ' ' . $row_reserved['last_name']);

        // Convert times for easier comparison/display later
        // ❗ NOTE: เพิ่ม ':00' เพื่อให้ DateTime::createFromFormat ทำงานได้ถูกต้อง
        $checkin_datetime = DateTime::createFromFormat('Y-m-d H:i:s', $row_reserved['checkin_date'] . ' ' . $row_reserved['checkin_time'] . ':00');
        $checkout_datetime = DateTime::createFromFormat('Y-m-d H:i:s', $row_reserved['checkin_date'] . ' ' . $row_reserved['checkout_time'] . ':00');

        // หากเวลาไม่ถูกต้องให้ลองฟอร์แมตอื่น (เผื่อ DB มีวินาทีอยู่แล้ว)
        if (!$checkout_datetime) {
            $checkout_datetime = DateTime::createFromFormat('Y-m-d H:i:s', $row_reserved['checkin_date'] . ' ' . $row_reserved['checkout_time']);
        }

        $row_reserved['checkin_datetime_obj'] = $checkin_datetime;
        $row_reserved['checkout_datetime_obj'] = $checkout_datetime;

        // Initialize room entry if not exists
        if (!isset($reserved_rooms[$room_id])) {
            $reserved_rooms[$room_id] = [];
        }

        // Add the reservation
        $reserved_rooms[$room_id][] = $row_reserved;
    }
}

// ----------------------------------------------------
// ⭐ END LOGIC
// ----------------------------------------------------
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
        }

        .room-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }

        .room-card {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s;
        }

        .room-card.reserved {
            border-left: 5px solid #ffc107;
            /* สีเหลือง-ส้ม สำหรับจองแล้ว/รอเช็คอิน */
        }

        .room-card.in-use {
            border-left: 5px solid #28a745;
            /* สีเขียว สำหรับกำลังใช้งาน */
        }

        .room-card.available {
            border-left: 5px solid #1e88e5;
            /* สีน้ำเงิน สำหรับว่าง */
        }

        .room-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
        }

        .room-name {
            font-size: 1.5em;
            margin-bottom: 10px;
            padding-bottom: 5px;
            border-bottom: 1px solid #eee;
            color: #333;
            font-weight: bold;
        }

        .status-tag {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 4px;
            color: white;
            font-weight: bold;
            margin-bottom: 15px;
            font-size: 0.9em;
        }

        .status-tag.available {
            background-color: #1e88e5;
        }

        .status-tag.reserved,
        .status-tag.pending-checkout {
            background-color: #ffc107;
            color: #333;
        }

        .status-tag.in-use {
            background-color: #28a745;
        }

        .reservation-info {
            border-top: 1px solid #f0f0f0;
            padding-top: 10px;
            margin-top: 10px;
        }

        .reservation-info p {
            margin: 5px 0;
            font-size: 0.95em;
        }

        .reservation-info strong {
            color: #555;
            font-weight: 600;
        }

        .reservation-list {
            max-height: 200px;
            /* จำกัดความสูงของรายการจอง */
            overflow-y: auto;
            /* ให้สามารถเลื่อนได้ */
            margin-top: 10px;
            padding-right: 10px;
            /* เพื่อให้มีที่ว่างสำหรับ scrollbar */
        }

        .reservation-item {
            border-left: 3px solid #ccc;
            padding-left: 10px;
            margin-bottom: 10px;
            font-size: 0.9em;
        }

        .reservation-item.current-use {
            border-left-color: #28a745;
            font-weight: bold;
        }

        .reservation-item.pending-checkin {
            border-left-color: #ffc107;
            font-weight: bold;
        }


        .btn-action {
            display: block;
            width: 100%;
            text-align: center;
            padding: 10px;
            margin-top: 15px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: bold;
            transition: background-color 0.3s;
        }

        .btn-reserve {
            background-color: #1e88e5;
            color: white;
        }

        .btn-reserve:hover {
            background-color: #0056b3;
        }

        .btn-checkin {
            background-color: #ffc107;
            color: #333;
        }

        .btn-checkin:hover {
            background-color: #ff9800;
        }

        .btn-checkout {
            background-color: #dc3545;
            color: white;
        }

        .btn-checkout:hover {
            background-color: #c82333;
        }

        /* Countdown Style */
        .countdown {
            font-size: 0.9em;
            color: #c62828;
            /* สีแดงเข้ม */
            font-weight: bold;
            margin-top: 5px;
        }

        /* Page header */
        .page-header {
            text-align: center;
            margin-bottom: 25px;
            border-bottom: 3px solid #1e88e5;
            padding-bottom: 15px;
        }

        .page-header h1 {
            color: #1e88e5;
            font-size: 28px;
        }

        /* Responsive CSS */
        @media (max-width: 768px) {
            .room-grid {
                grid-template-columns: 1fr;
            }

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
        }
    </style>
</head>

<body>
    <div class="header">
        <h1><i class="fas fa-door-open"></i> Admin: สถานะห้องศึกษา</h1>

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
        <div class="page-header">
            <h1><i class="fas fa-building"></i> ตรวจสอบสถานะห้องศึกษาปัจจุบัน</h1>
            <p>ยินดีต้อนรับ **<?php echo htmlspecialchars($admin_name); ?>**</p>
        </div>

        <div class="room-grid">
            <?php foreach ($rooms as $room) : ?>
                <?php
                $room_id = $room['room_id'];
                $has_active_reservation = isset($reserved_rooms[$room_id]);
                $reservation_list = $has_active_reservation ? $reserved_rooms[$room_id] : [];

                $status_class = 'available';
                $status_text = 'ว่าง';
                $action_button_html = '<a href="reserve.php?room_id=' . htmlspecialchars($room_id) . '" class="btn-action btn-reserve"><i class="fas fa-calendar-plus"></i> จองห้อง</a>';

                if ($has_active_reservation) {
                    $has_checked_in = false;
                    $has_pending_checkin = false;

                    foreach ($reservation_list as $reservation) {
                        if ($reservation['is_checked_in_db']) {
                            $has_checked_in = true;
                        } else {
                            $has_pending_checkin = true;
                        }
                    }

                    // ลำดับความสำคัญ: กำลังใช้งาน > รอ Check-in
                    if ($has_checked_in) {
                        $status_class = 'in-use';
                        $status_text = 'กำลังใช้งาน';

                        // แสดงปุ่ม Check-out สำหรับการจองที่เช็คอินแล้ว
                        $current_use_reservation = array_values(array_filter($reservation_list, function ($r) {
                            return $r['is_checked_in_db'];
                        }))[0]; // ดึงรายการที่กำลังใช้งานอันแรก (ถ้ามี)

                        if ($current_use_reservation) {
                            // ใช้ปุ่ม Check-out ที่พาไปหน้า checkin_new เพื่อเคลียร์สถานะ
                            $action_button_html = '<a href="admin_checkin_new.php?checkout_id=' . htmlspecialchars($current_use_reservation['reservation_id']) . '" 
                                                   onclick="return confirm(\'คุณแน่ใจหรือไม่ว่าต้องการสิ้นสุดการใช้งาน (Check-out) สำหรับรหัสการจองนี้?\')"
                                                   class="btn-action btn-checkout"><i class="fas fa-sign-out-alt"></i> Check-out</a>';
                        }
                    } elseif ($has_pending_checkin) {
                        $status_class = 'reserved';
                        $status_text = 'รอ Check-in';

                        // แสดงปุ่ม Check-in สำหรับรายการที่รอ Check-in (รายการแรก)
                        $pending_reservation = array_values(array_filter($reservation_list, function ($r) {
                            return !$r['is_checked_in_db'];
                        }))[0]; // ดึงรายการที่รอเช็คอินอันแรก

                        if ($pending_reservation) {
                            // ⭐ สำคัญ: ลิงก์ Check-in ไปยังหน้า admin_checkin_new.php ด้วย GET request
                            $action_button_html = '<a href="admin_checkin_new.php?reservation_id=' . htmlspecialchars($pending_reservation['reservation_id']) . '" 
                                                   class="btn-action btn-checkin"><i class="fas fa-sign-in-alt"></i> **Check-in** (แก้ไข/บันทึก)</a>'; //
                        }
                    }
                }
                ?>

                <div class="room-card <?php echo $status_class; ?>" data-room-id="<?php echo htmlspecialchars($room_id); ?>">
                    <div class="room-name">
                        <i class="fas fa-chair"></i> <?php echo htmlspecialchars($room['room_name']); ?>
                    </div>
                    <p>ความจุ: **<?php echo htmlspecialchars($room['capacity']); ?>** ที่นั่ง</p>
                    <span class="status-tag <?php echo $status_class; ?>"><i class="fas fa-lightbulb"></i> สถานะ: <?php echo $status_text; ?></span>

                    <div class="reservation-info">
                        <?php if ($has_active_reservation) : ?>
                            <p><strong>รายการจองที่กำลัง Active:</strong></p>
                            <div class="reservation-list">
                                <?php foreach ($reservation_list as $reservation) :
                                    $is_current_use = $reservation['is_checked_in_db'];
                                    $item_class = $is_current_use ? 'current-use' : 'pending-checkin';
                                    $item_status = $is_current_use ? '<span style="color: #28a745;">ใช้งานอยู่</span>' : '<span style="color: #ff9800;">รอ Check-in</span>';
                                    $checkout_str = $reservation['checkout_datetime_obj'] ? $reservation['checkout_datetime_obj']->format('H:i') : 'N/A';
                                ?>
                                    <div class="reservation-item <?php echo $item_class; ?>">
                                        <p>รหัส: **<?php echo htmlspecialchars($reservation['reservation_id']); ?>** (<?php echo $item_status; ?>)</p>
                                        <p>ผู้จอง: **<?php echo htmlspecialchars($reservation['student_name']); ?>** (<?php echo htmlspecialchars($reservation['student_id']); ?>)</p>
                                        <p>สิ้นสุดเวลา: **<?php echo $checkout_str; ?>** น.</p>
                                        <?php if ($is_current_use) : ?>
                                            <div class="countdown" id="countdown-<?php echo htmlspecialchars($reservation['reservation_id']); ?>" data-checkout-time="<?php echo htmlspecialchars($reservation['checkout_datetime_obj']->format('Y-m-d H:i:s')); ?>">
                                                <i class="fas fa-spinner fa-spin"></i> กำลังคำนวณ...
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else : ?>
                            <p><strong>ไม่มีการจองที่กำลัง Active</strong></p>
                        <?php endif; ?>
                    </div>

                    <?php echo $action_button_html; ?>
                </div>
            <?php endforeach; ?>
        </div>

    </div>

    <script>
        // 🚀 NEW: Menu Toggle Function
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


        // Countdown Timer Logic
        document.addEventListener('DOMContentLoaded', function() {
            const countdownElements = document.querySelectorAll('.countdown');

            countdownElements.forEach(countdownElement => {
                const checkoutTimeStr = countdownElement.getAttribute('data-checkout-time');
                // Convert YYYY-MM-DD HH:MM:SS to a recognizable format for Date constructor
                const checkoutTimestamp = new Date(checkoutTimeStr.replace(/-/g, "/")).getTime();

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