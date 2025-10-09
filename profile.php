<?php
session_start();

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

// ดึงข้อมูลผู้ใช้จากฐานข้อมูล
$user_email = $_SESSION['user_email'];

// *** ลบโค้ดส่วน POST handler ออกทั้งหมด เนื่องจากห้ามแก้ไขข้อมูล ***
// (โค้ดที่เคยมี if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) { ... } ถูกลบออกไปแล้ว)


// ดึงข้อมูลปัจจุบันของผู้ใช้
$sql_user = "SELECT * FROM member WHERE Email = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("s", $user_email);
$stmt_user->execute();
$result_user = $stmt_user->get_result();

$profile_data = null;
if ($result_user->num_rows > 0) {
    $profile_data = $result_user->fetch_assoc();
} else {
    // กรณีไม่พบข้อมูลผู้ใช้
    $stmt_user->close();
    $conn->close();
    header("Location: logout.php");
    exit();
}
$stmt_user->close();
$conn->close();

$user_name = trim($profile_data['name_prefix'] . ' ' . $profile_data['first_name'] . ' ' . $profile_data['last_name']);
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ข้อมูลส่วนตัว</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* ⭐ สไตล์ที่ใช้สีเขียวและเหลืองทองของ มก. (เหมือนเดิม) */
        :root {
            --ku-green-dark: #006400;
            --ku-green-light: #2E8B57;
            --ku-gold: #FFD700;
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
            background-color: #e0e0e0;
        }

        .dropdown-content.show {
            display: block;
        }

        .container {
            max-width: 700px;
            margin: 50px auto;
            padding: 30px;
            background-color: white;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        }

        h2 {
            color: var(--ku-green-dark);
            text-align: center;
            margin-bottom: 30px;
            /* เพิ่มระยะห่างด้านล่าง */
            border-bottom: 2px solid var(--ku-green-light);
            padding-bottom: 10px;
        }

        /* *** สไตล์สำหรับฟอร์มแสดงข้อมูลเท่านั้น (Read-Only) *** */
        .profile-form .form-group {
            margin-bottom: 20px;
        }

        .profile-form label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: var(--ku-green-light);
        }

        .profile-form input[type="text"],
        .profile-form input[type="email"],
        .profile-form select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            /* ขอบสีอ่อนลง */
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 1em;

            /* ⭐ สไตล์สำหรับข้อมูลที่ไม่สามารถแก้ไขได้ */
            background-color: #eef7ee;
            /* พื้นหลังสีเขียวอ่อนมาก */
            color: #555;
            /* ข้อความสีเทาเข้ม */
            font-weight: bold;
            /* ตัวหนาเล็กน้อย */
            cursor: default;
            /* เปลี่ยนเคอร์เซอร์เป็น default */
        }

        /* ลบ focus style สำหรับการแก้ไขออก */
        .profile-form input[type="text"]:focus,
        .profile-form input[type="email"]:focus,
        .profile-form select:focus {
            border-color: #ddd;
            box-shadow: none;
        }

        /* ⭐ สไตล์สำหรับปุ่ม "กลับหน้าหลัก" (เปลี่ยนให้เป็นปุ่มหลัก) */
        .back-link-btn {
            display: block;
            width: 100%;
            text-align: center;
            margin-top: 30px;
            padding: 12px 20px;
            background-color: var(--ku-green-dark);
            /* ใช้สีเขียวเข้ม */
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background-color 0.3s;
            box-sizing: border-box;
            font-weight: bold;
            font-size: 1.1em;
        }

        .back-link-btn:hover {
            background-color: var(--ku-green-light);
            /* Hover สีเขียวอ่อน */
        }
    </style>
</head>

<body>
    <div class="header">
        <h1>ข้อมูลส่วนตัว</h1>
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
        <h2><i class="fas fa-user-circle" style="color:var(--ku-gold); margin-right: 10px;"></i> ข้อมูลส่วนตัว </h2>

        <?php if ($profile_data): ?>
            <form class="profile-form" action="#" method="GET">
                <div class="form-group">
                    <label for="email"><i class="fas fa-envelope"></i> อีเมล:</label>
                    <input type="email" id="email" value="<?= htmlspecialchars($profile_data['Email']) ?>" readonly>
                </div>

                <div class="form-group">
                    <label for="name_prefix"><i class="fas fa-id-badge"></i> คำนำหน้า:</label>
                    <input type="text" id="name_prefix" name="name_prefix" value="<?= htmlspecialchars($profile_data['name_prefix']) ?>" readonly>
                </div>

                <div class="form-group">
                    <label for="first_name"><i class="fas fa-user"></i> ชื่อจริง:</label>
                    <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($profile_data['first_name']) ?>" readonly>
                </div>

                <div class="form-group">
                    <label for="last_name"><i class="fas fa-user"></i> นามสกุล:</label>
                    <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($profile_data['last_name']) ?>" readonly>
                </div>

                <div class="form-group">
                    <label for="student_id"><i class="fas fa-fingerprint"></i> รหัสนิสิต (Student ID):</label>
                    <input type="text" id="student_id" name="student_id"
                        value="<?= htmlspecialchars($profile_data['student_id'] ?? '-') ?>"
                        readonly>
                </div>

            </form>

            <a href="member.php" class="back-link-btn">
                <i class="fas fa-arrow-left"></i> กลับหน้าหลัก
            </a>
        <?php else : ?>
            <p style="text-align: center; color: var(--alert-red);">ไม่พบข้อมูลผู้ใช้</p>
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
    </script>
</body>

</html>