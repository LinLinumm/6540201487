<?php
session_start();

// ตรวจสอบว่าผู้ใช้ได้เข้าสู่ระบบแล้วหรือไม่
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

// *** 1. กำหนด Mapping และตัวแปรสถานะ ***
$status_message = "";
$user_email = $_SESSION['user_email'];

// Mapping สำหรับ Faculty ID (อ้างอิงจาก register.php)
$faculty_map = [
    1 => 'วว.',
    2 => 'ศว.',
    3 => 'สส.',
    4 => 'ทอ.',
];

// Mapping สำหรับ Membership ID (อ้างอิงจาก register.php)
$membership_map = [
    1 => 'บุคคลภายนอก',
    2 => 'นิสิต',
    3 => 'อาจารย์',
];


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

// *** 2. จัดการการส่งข้อมูลเพื่อ UPDATE (POST handler) ***
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    // Sanitize and get inputs
    $new_name_prefix = $_POST['name_prefix'];
    $new_first_name = $_POST['first_name'];
    $new_last_name = $_POST['last_name'];
    $new_faculty_id = (int)$_POST['faculty_id'];

    // Validation (basic: check if faculty_id is valid)
    if (!array_key_exists($new_faculty_id, $faculty_map)) {
        $status_message = "<div class='message-error'><i class='fas fa-times-circle'></i> เกิดข้อผิดพลาด: รหัสคณะ/หน่วยงานไม่ถูกต้อง</div>";
    } else {
        // SQL UPDATE query
        $sql_update = "UPDATE member SET name_prefix = ?, first_name = ?, last_name = ?, faculty_id = ? WHERE Email = ?";
        $stmt_update = $conn->prepare($sql_update);

        // sssis: name_prefix(s), first_name(s), last_name(s), faculty_id(i), Email(s)
        if ($stmt_update) {
            $stmt_update->bind_param("sssis", $new_name_prefix, $new_first_name, $new_last_name, $new_faculty_id, $user_email);

            if ($stmt_update->execute()) {
                $status_message = "<div class='message-success'><i class='fas fa-check-circle'></i> บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว</div>";
            } else {
                $status_message = "<div class='message-error'><i class='fas fa-times-circle'></i> เกิดข้อผิดพลาดในการบันทึกข้อมูล: " . $stmt_update->error . "</div>";
            }
            $stmt_update->close();
        } else {
            $status_message = "<div class='message-error'><i class='fas fa-times-circle'></i> เกิดข้อผิดพลาดในการเตรียมคำสั่ง SQL: " . $conn->error . "</div>";
        }
    }
}


// *** 3. ดึงข้อมูลปัจจุบันของผู้ใช้ (เพื่อให้แสดงข้อมูลล่าสุดเสมอหลัง UPDATE) ***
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

// เตรียมข้อมูลสำหรับแสดงผล
$user_name = trim($profile_data['name_prefix'] . ' ' . $profile_data['first_name'] . ' ' . $profile_data['last_name']);
$faculty_name = $faculty_map[$profile_data['faculty_id']] ?? 'ไม่ระบุ';
$membership_name = $membership_map[$profile_data['membership_id']] ?? 'ไม่ระบุ';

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
            background-color: white;
            /* เปลี่ยนเป็นสีขาวเพื่อแก้ไขได้ */
            color: #333;
        }

        /* ⭐ สไตล์สำหรับช่องที่ไม่สามารถแก้ไขได้ */
        .profile-form input[readonly] {
            background-color: #eef7ee;
            /* พื้นหลังสีเขียวอ่อนมาก */
            color: #555;
            font-weight: bold;
            cursor: default;
        }

        .profile-form input[type="text"]:focus,
        .profile-form input[type="email"]:focus,
        .profile-form select:focus {
            border-color: var(--ku-green-dark);
            box-shadow: 0 0 0 1px var(--ku-green-dark);
            outline: none;
        }

        /* ⭐ สไตล์สำหรับปุ่มบันทึกและปุ่มเปลี่ยนรหัสผ่าน */
        /* ลบ display: flex และ gap ออก เนื่องจากเหลือปุ่มเดียว */
        .action-buttons {
            margin-top: 30px;
        }

        .btn-save {
            width: 100%;
            /* ⭐ ให้ปุ่มเต็มความกว้าง */
            padding: 12px 20px;
            text-align: center;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background-color 0.3s;
            box-sizing: border-box;
            font-weight: bold;
            font-size: 1.1em;
            cursor: pointer;
            border: none;
            background-color: var(--ku-green-dark);
        }

        .btn-save:hover {
            background-color: var(--ku-green-light);
        }

        /* ลบ .btn-change-password ออก */

        /* สไตล์สำหรับข้อความแจ้งเตือน */
        .message-success {
            padding: 10px;
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
            border-radius: 5px;
            margin-bottom: 15px;
            text-align: center;
        }

        .message-error {
            padding: 10px;
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
            border-radius: 5px;
            margin-bottom: 15px;
            text-align: center;
        }

        /* ⭐ สไตล์สำหรับปุ่ม "กลับหน้าหลัก" */
        .back-link-btn {
            display: block;
            width: 100%;
            text-align: center;
            margin-top: 30px;
            padding: 12px 20px;
            background-color: #007bff;
            /* ใช้สีน้ำเงินเพื่อแยกจากปุ่มหลัก */
            color: white;
            text-decoration: none;
            border-radius: 5px;
            transition: background-color 0.3s;
            box-sizing: border-box;
            font-weight: bold;
            font-size: 1.1em;
        }

        .back-link-btn:hover {
            background-color: #0056b3;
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
                    <a href="search_rooms_new.php">ค้นหาห้อง</a>
                    <a href="closure_status.php">วันเปิด-ปิด</a>
                    <a href="profile.php">ข้อมูลส่วนตัว</a>
                    <a href="logout.php">ออกจากระบบ</a>
                </div>
            </div>
        </div>
    </div>

    <div class="container">
        <h2><i class="fas fa-user-circle" style="color:var(--ku-gold); margin-right: 10px;"></i> แก้ไขข้อมูลส่วนตัว </h2>

        <?= $status_message; // แสดงข้อความสถานะ 
        ?>

        <?php if ($profile_data): ?>
            <form class="profile-form" action="profile.php" method="POST">
                <div class="form-group">
                    <label for="email"><i class="fas fa-envelope"></i> อีเมล:</label>
                    <input type="email" id="email" value="<?= htmlspecialchars($profile_data['Email']) ?>" readonly>
                </div>

                <div class="form-group">
                    <label for="name_prefix"><i class="fas fa-id-badge"></i> คำนำหน้า:</label>
                    <select id="name_prefix" name="name_prefix" required>
                        <?php $current_prefix = $profile_data['name_prefix']; ?>
                        <option value="นาย" <?= $current_prefix == 'นาย' ? 'selected' : '' ?>>นาย</option>
                        <option value="นาง" <?= $current_prefix == 'นาง' ? 'selected' : '' ?>>นาง</option>
                        <option value="นางสาว" <?= $current_prefix == 'นางสาว' ? 'selected' : '' ?>>นางสาว</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="first_name"><i class="fas fa-user"></i> ชื่อจริง:</label>
                    <input type="text" id="first_name" name="first_name" value="<?= htmlspecialchars($profile_data['first_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="last_name"><i class="fas fa-user"></i> นามสกุล:</label>
                    <input type="text" id="last_name" name="last_name" value="<?= htmlspecialchars($profile_data['last_name']) ?>" required>
                </div>

                <div class="form-group">
                    <label for="membership_type"><i class="fas fa-user-tag"></i> ประเภทสมาชิก:</label>
                    <input type="text" id="membership_type" value="<?= htmlspecialchars($membership_name) ?>" readonly>
                </div>


                <div class="form-group">
                    <label for="student_id"><i class="fas fa-fingerprint"></i> รหัสนิสิต (Student ID):</label>
                    <input type="text" id="student_id" name="student_id"
                        value="<?= htmlspecialchars($profile_data['student_id'] ?? '-') ?>"
                        readonly>
                </div>

                <div class="form-group">
                    <label for="faculty_id"><i class="fas fa-graduation-cap"></i> คณะ/หน่วยงาน:</label>
                    <select id="faculty_id" name="faculty_id" required>
                        <?php $current_faculty_id = $profile_data['faculty_id']; ?>
                        <option value="" disabled>เลือกคณะ/หน่วยงาน</option>
                        <?php foreach ($faculty_map as $id => $name): ?>
                            <option value="<?= $id ?>" <?= $current_faculty_id == $id ? 'selected' : '' ?>>
                                <?= htmlspecialchars($name) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="action-buttons">
                    <button type="submit" name="update_profile" class="btn-save">
                        <i class="fas fa-save"></i> บันทึกข้อมูล
                    </button>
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