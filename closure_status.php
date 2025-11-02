<?php
session_start();
date_default_timezone_set('Asia/Bangkok'); // เพิ่ม Time Zone ให้สอดคล้องกับไฟล์อื่น

// ตรวจสอบว่าผู้ใช้ได้เข้าสู่ระบบแล้วหรือไม่
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

include 'db_connect.php';

// ดึงข้อมูลวันปิดทำการของห้องสมุด
// ดึงข้อมูลวันปัจจุบันและอนาคตเท่านั้น
$today = date("Y-m-d");
$sql_closures = "SELECT date FROM libraryclosures WHERE date >= ? ORDER BY date ASC";
$stmt_closures = $conn->prepare($sql_closures);
$stmt_closures->bind_param("s", $today);
$stmt_closures->execute();
$result_closures = $stmt_closures->get_result();

$closures = [];
if ($result_closures->num_rows > 0) {
    while ($row = $result_closures->fetch_assoc()) {
        $closures[] = $row['date'];
    }
}
$stmt_closures->close();


// ดึงข้อมูลผู้ใช้เพื่อแสดงชื่อใน Header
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
$conn->close();

/**
 * ฟังก์ชันสำหรับแปลงวันที่จาก YYYY-MM-DD เป็นรูปแบบไทย
 * @param string $dateStr วันที่ในรูปแบบ YYYY-MM-DD
 * @return string วันที่ในรูปแบบ วันที่ เดือน (ภาษาไทย) พ.ศ.
 */
function toThaiDate($dateStr)
{
    $timestamp = strtotime($dateStr);
    $thai_months = [
        1 => 'มกราคม',
        2 => 'กุมภาพันธ์',
        3 => 'มีนาคม',
        4 => 'เมษายน',
        5 => 'พฤษภาคม',
        6 => 'มิถุนายน',
        7 => 'กรกฎาคม',
        8 => 'สิงหาคม',
        9 => 'กันยายน',
        10 => 'ตุลาคม',
        11 => 'พฤศจิกายน',
        12 => 'ธันวาคม'
    ];
    $day = date('d', $timestamp);
    $month = (int)date('m', $timestamp);
    $year = date('Y', $timestamp) + 543; // แปลงเป็น พ.ศ.
    return $day . ' ' . $thai_months[$month] . ' ' . $year;
}
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตรวจสอบวันปิดทำการ</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* ⭐ สไตล์ที่แก้ไขให้ใช้สีเขียวและเหลืองทองของ มก. */
        :root {
            --ku-green-dark: #006400;
            --ku-green-light: #2E8B57;
            --ku-gold: #FFD700;
            --alert-red: #d32f2f;
            --alert-warning-bg: #fff3cd;
            /* Light yellow background */
            --alert-warning-border: #ffc107;
            /* Orange/Gold border */
            --alert-success-bg: #e8f5e9;
            /* Light green background */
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
            /* สีเขียวเข้ม มก. */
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
            /* สีเหลืองทอง มก. */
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
            max-width: 800px;
            margin: 30px auto;
            padding: 25px;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            /* เพิ่มเงาให้ดูโดดเด่น */
            text-align: center;
        }

        h2 {
            color: var(--ku-green-dark);
            /* สีเขียวเข้ม มก. */
            border-bottom: 2px solid var(--ku-green-light);
            /* เส้นใต้สีเขียวอ่อน */
            padding-bottom: 10px;
            margin-bottom: 25px;
        }


        /* NEW: ปรับปรุง Search Box ให้ดูดีขึ้น */
        .search-container {
            display: flex;
            justify-content: center;
            margin-bottom: 30px;
            padding: 10px;
            background-color: #f0fff0;
            /* พื้นหลังสีเขียวอ่อนมาก */
            border-radius: 8px;
            border: 1px solid var(--ku-green-light);
        }

        .search-container form {
            display: flex;
            width: 100%;
            max-width: 500px;
        }

        .search-container input[type="search"] {
            padding: 10px;
            flex-grow: 1;
            border: 1px solid #ccc;
            border-radius: 5px 0 0 5px;
            outline: none;
            font-size: 16px;
        }

        .search-container button {
            padding: 10px 15px;
            border: none;
            background-color: var(--ku-green-dark);
            /* ปุ่มสีเขียวเข้ม */
            color: white;
            border-radius: 0 5px 5px 0;
            cursor: pointer;
            transition: background-color 0.3s;
        }

        .search-container button:hover {
            background-color: var(--ku-green-light);
            /* Hover สีเขียวอ่อน */
        }

        /* END NEW SEARCH BOX STYLES */

        .closure-list {
            margin-top: 20px;
            text-align: left;
        }

        .closure-item {
            background-color: var(--alert-warning-bg);
            /* สีเหลืองอ่อน */
            border: 1px solid var(--alert-warning-border);
            /* สีส้ม/ทองขอบ */
            border-left: 5px solid var(--ku-gold);
            /* แถบสีเหลืองทอง */
            padding: 15px;
            margin-bottom: 10px;
            border-radius: 5px;
            display: flex;
            align-items: center;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }

        .closure-item i {
            color: var(--ku-gold);
            /* ไอคอนสีเหลืองทอง */
            font-size: 1.5em;
            margin-right: 15px;
        }

        .closure-item span {
            font-size: 1.1em;
            color: #333;
            font-weight: bold;
        }

        .no-closures {
            padding: 20px;
            background-color: var(--alert-success-bg);
            /* สีเขียวอ่อน */
            color: var(--ku-green-dark);
            /* ข้อความสีเขียวเข้ม */
            border: 1px solid var(--ku-green-light);
            border-radius: 5px;
            font-size: 1.1em;
            font-weight: bold;
        }

        .back-button {
            display: inline-block;
            margin-top: 30px;
            padding: 10px 20px;
            background-color: var(--ku-green-dark);
            /* ปุ่มสีเขียวเข้ม */
            color: white;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            transition: background-color 0.3s ease;
        }

        .back-button:hover {
            background-color: var(--ku-green-light);
            /* Hover สีเขียวอ่อน */
        }

        /* Media Query เพื่อให้ Responsive */
        @media (max-width: 600px) {
            .search-container form {
                flex-direction: column;
            }

            .search-container button {
                border-radius: 0 0 5px 5px;
            }

            .search-container input[type="search"] {
                border-radius: 5px 5px 0 0;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <h1>ตรวจสอบวันปิดทำการ</h1>
        <div class="user-info">
            <span class="username">ยินดีต้อนรับ: <strong><?= htmlspecialchars($user_name) ?></strong></span>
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

        <div class="search-container">
            <form action="search_rooms_new.php" method="get">
                <input type="search" name="query" placeholder="ค้นหาห้อง (ชื่อหรือรหัส)" required>
                <button type="submit"><i class="fas fa-search"></i> ค้นหา</button>
            </form>
        </div>

        <h2><i class="fas fa-calendar-times" style="color:var(--ku-gold);"></i> ปฏิทินวันปิดทำการห้องสมุด</h2>

        <p style="color: var(--ku-green-dark); font-weight: bold;">เวลาทำการปกติ (โปรดตรวจสอบอีกครั้งก่อนจอง)</p>
        <p><strong>วันจันทร์ - ศุกร์:</strong> 09:00 - 21:00 น.</p>
        <p style="margin-bottom: 25px;"><strong>วันเสาร์ - อาทิตย์:</strong> 10:00 - 18:00 น.</p>

        <div class="closure-list">
            <?php if (!empty($closures)): ?>
                <?php foreach ($closures as $date): ?>
                    <div class="closure-item">
                        <i class="fas fa-exclamation-triangle"></i>
                        <span>**<?= toThaiDate($date) ?>** - ห้องสมุดปิดทำการ</span>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-closures">
                    <i class="fas fa-calendar-check"></i> ไม่พบรายการวันปิดทำการในอนาคตอันใกล้ ห้องสมุดเปิดให้บริการตามปกติ
                </div>
            <?php endif; ?>
        </div>

        <a href="member.php" class="back-button">
            <i class="fas fa-arrow-left"></i> กลับหน้าหลัก
        </a>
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
    </script>
</body>

</html>