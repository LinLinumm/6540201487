<?php
$message = "";
// ตรวจสอบการส่งข้อมูลแบบ POST
if ($_SERVER["REQUEST_METHOD"] == "POST") {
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

    $email = $_POST['email'];
    $name_prefix = $_POST['name_prefix'];
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    // รับค่ารหัสนิสิตจากฟอร์ม
    $student_id = $_POST['student_id'];
    $password_input = $_POST['password'];
    $faculty_id = $_POST['faculty_id'];
    $membership_type = $_POST['membership_type'];

    // ⭐ แก้ไข: 1. ทำการ HASH รหัสผ่านก่อนบันทึก (สำคัญมาก!)
    $hashed_password = password_hash($password_input, PASSWORD_DEFAULT);
    // ----------------------------------------------------

    // กำหนด membership_id ตามประเภทสมาชิกที่เลือก
    $membership_id = 1; // default for 'บุคคลทั่วไป'
    if ($membership_type === 'นิสิต') {
        $membership_id = 2; // 'นิสิต'
        // ตรวจสอบว่ารหัสนิสิตถูกส่งมาและไม่ว่างเปล่า
        if (empty($student_id)) {
            $message = "กรุณาระบุรหัสนิสิตสำหรับสมาชิกประเภทนิสิต";
        }
    } else {
        // หากไม่ใช่ 'นิสิต' ให้กำหนด student_id เป็น NULL ในฐานข้อมูล (ถ้าคอลัมน์นี้อนุญาต NULL)
        // หรือตั้งเป็นค่าว่าง ('' ถ้าคอลัมน์เป็น VARCHAR)
        $student_id = NULL; // ตั้งเป็น NULL เพื่อให้สอดคล้องกับบุคคลทั่วไป
    }

    if (empty($message)) {
        // 2. ตรวจสอบว่า Email ถูกใช้ไปแล้วหรือไม่
        $sql_check = "SELECT Email FROM member WHERE Email = ?";
        $stmt_check = $conn->prepare($sql_check);
        $stmt_check->bind_param("s", $email);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();

        if ($result_check->num_rows > 0) {
            $message = "อีเมลนี้ถูกใช้ลงทะเบียนแล้ว";
        } else {
            // 3. ทำการ INSERT ข้อมูลสมาชิกใหม่
            // 🚨 แก้ไข: เปลี่ยน 'membership_type' เป็น 'membership_id' ใน SQL Query
            $sql = "INSERT INTO member (Email, name_prefix, first_name, last_name, student_id, password, faculty_id, membership_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);

            if ($stmt) {
                // 'sssssssi' คือประเภทของตัวแปรที่ผูก:
                // s: string (Email, name_prefix, first_name, last_name, student_id (ถ้าเป็น string), password)
                // i: integer (faculty_id, membership_id)
                // **หมายเหตุ:** ถ้า student_id เป็น string (varchar) ในฐานข้อมูล ให้ใช้ 's' ถ้าเป็น integer ให้ใช้ 'i'
                // ตาม schema ใช้ 'i' สำหรับ membership_id

                // ตรวจสอบประเภทของ student_id: ถ้าตาราง member กำหนด student_id เป็น INT หรือ NULL
                // เราต้อง bind student_id เป็น s (string) หรือจัดการเป็น null/0 ก่อน
                // ในตัวอย่างนี้ เราจะผูก student_id เป็น string (s) เพื่อรองรับค่าว่าง/NULL (ถ้าฐานข้อมูลอนุญาต)

                // 🚨 แก้ไข: การ bind parameters ต้องตรงกับจำนวนคอลัมน์และประเภท
                // Email(s), name_prefix(s), first_name(s), last_name(s), student_id(s), password(s), faculty_id(i), membership_id(i)
                $stmt->bind_param("ssssssii", $email, $name_prefix, $first_name, $last_name, $student_id, $hashed_password, $faculty_id, $membership_id);

                if ($stmt->execute()) {
                    $message = "การลงทะเบียนสำเร็จ! คุณสามารถเข้าสู่ระบบได้แล้ว";
                    // ❗ หากสำเร็จ ควรเปลี่ยนเส้นทางไปหน้า login ทันที
                    // header("Location: login.php?success=1");
                    // exit();
                } else {
                    $message = "เกิดข้อผิดพลาดในการลงทะเบียน: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $message = "เกิดข้อผิดพลาดในการเตรียมคำสั่ง SQL: " . $conn->error;
            }
        }
        $stmt_check->close();
    }
    $conn->close();
}
// ----------------------------------------------------
// โค้ด HTML และ Form ที่เหลือ...
// ----------------------------------------------------
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ลงทะเบียน</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* CSS styles remain the same */
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            box-sizing: border-box;
        }

        .container {
            background-color: white;
            padding: 30px 40px;
            border-radius: 8px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 500px;
        }

        h2 {
            text-align: center;
            color: #333;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #555;
        }

        input[type="email"],
        input[type="text"],
        input[type="password"],
        select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 16px;
        }

        .password-container {
            position: relative;
        }

        .password-container input {
            padding-right: 40px;
        }

        .toggle-password {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #555;
        }

        .btn-register {
            width: 100%;
            background-color: #007bff;
            color: white;
            padding: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 18px;
            margin-top: 10px;
        }

        .btn-register:hover {
            background-color: #0056b3;
        }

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

        .login-link {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
        }

        .login-link a {
            color: #007bff;
            text-decoration: none;
            font-weight: bold;
        }

        .login-link a:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body>
    <div class="container">
        <h2><i class="fas fa-user-plus"></i> ลงทะเบียนสมาชิก</h2>

        <?php if (!empty($message)): ?>
            <div class="<?= (strpos($message, 'สำเร็จ') !== false) ? 'message-success' : 'message-error'; ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <form action="register.php" method="post">
            <div class="form-group">
                <label for="email"><i class="fas fa-envelope"></i> อีเมล:</label>
                <input type="email" id="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="name_prefix"><i class="fas fa-user"></i> คำนำหน้าชื่อ:</label>
                <select id="name_prefix" name="name_prefix" required>
                    <?php $selected_prefix = $_POST['name_prefix'] ?? ''; ?>
                    <option value="" disabled <?= empty($selected_prefix) ? 'selected' : '' ?>>เลือกคำนำหน้าชื่อ</option>
                    <option value="นาย" <?= $selected_prefix == 'นาย' ? 'selected' : '' ?>>นาย</option>
                    <option value="นาง" <?= $selected_prefix == 'นาง' ? 'selected' : '' ?>>นาง</option>
                    <option value="นางสาว" <?= $selected_prefix == 'นางสาว' ? 'selected' : '' ?>>นางสาว</option>
                </select>
            </div>

            <div class="form-group">
                <label for="first_name">ชื่อ:</label>
                <input type="text" id="first_name" name="first_name" required value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="last_name">นามสกุล:</label>
                <input type="text" id="last_name" name="last_name" required value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="membership_type"><i class="fas fa-user-tag"></i> ประเภทสมาชิก:</label>
                <select id="membership_type" name="membership_type" required onchange="toggleStudentIdField()">
                    <?php $selected_type = $_POST['membership_type'] ?? ''; ?>
                    <option value="" disabled <?= empty($selected_type) ? 'selected' : '' ?>>เลือกประเภทสมาชิก</option>
                    <option value="นิสิต" <?= $selected_type == 'นิสิต' ? 'selected' : '' ?>>นิสิต</option>
                    <option value="บุคคลทั่วไป" <?= $selected_type == 'บุคคลทั่วไป' ? 'selected' : '' ?>>บุคลากร</option>
                    <option value="บุคคลทั่วไป" <?= $selected_type == 'บุคคลทั่วไป' ? 'selected' : '' ?>>บุคคลทั่วไป</option>

                </select>
            </div>

            <div class="form-group" id="studentIdField" style="display: none;">
                <label for="student_id"><i class="fas fa-id-card"></i> รหัสนิสิต:</label>
                <input type="text" id="student_id" name="student_id" value="<?= htmlspecialchars($_POST['student_id'] ?? '') ?>" placeholder="รหัสนิสิต (ถ้าเป็นนิสิต)">
            </div>

            <div class="form-group">
                <label for="faculty_id"><i class="fas fa-graduation-cap"></i> คณะ/หน่วยงาน:</label>
                <select id="faculty_id" name="faculty_id" required>
                    <?php $selected_faculty = $_POST['faculty_id'] ?? ''; ?>
                    <option value="" disabled <?= empty($selected_faculty) ? 'selected' : '' ?>>เลือกคณะ/หน่วยงาน</option>
                    <option value="1" <?= $selected_faculty == '1' ? 'selected' : '' ?>>วว.</option>
                    <option value="2" <?= $selected_faculty == '2' ? 'selected' : '' ?>>ศว.</option>
                    <option value="3" <?= $selected_faculty == '3' ? 'selected' : '' ?>>สส.</option>
                    <option value="4" <?= $selected_faculty == '4' ? 'selected' : '' ?>>ทอ.</option>

                </select>
            </div>


            <div class="form-group">
                <label for="password"><i class="fas fa-lock"></i> รหัสผ่าน:</label>
                <div class="password-container">
                    <input type="password" id="password" name="password" required>
                    <span class="toggle-password" onclick="togglePasswordVisibility('password', 'toggleIcon')">
                        <i class="fas fa-eye" id="toggleIcon"></i>
                    </span>
                </div>
            </div>

            <button type="submit" class="btn-register">ลงทะเบียน</button>
        </form>

        <div class="login-link">
            มีบัญชีอยู่แล้ว? <a href="login.php">เข้าสู่ระบบที่นี่</a>
        </div>
    </div>

    <script>
        /**
         * ฟังก์ชันสำหรับสลับการมองเห็นรหัสผ่าน
         */
        function togglePasswordVisibility(inputId, iconId) {
            const passwordInput = document.getElementById(inputId);
            const toggleIcon = document.getElementById(iconId);

            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.classList.remove('fa-eye');
                toggleIcon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleIcon.classList.remove('fa-eye-slash');
                toggleIcon.classList.add('fa-eye');
            }
        }

        /**
         * ⭐ NEW: ฟังก์ชันเพื่อควบคุมการแสดงผลของช่องรหัสนิสิต
         */
        function toggleStudentIdField() {
            const membershipSelect = document.getElementById('membership_type');
            const studentIdField = document.getElementById('studentIdField');
            const studentIdInput = studentIdField.querySelector('input[name="student_id"]');

            if (membershipSelect.value === 'นิสิต') {
                // แสดงช่องกรอกรหัสนิสิตและทำให้เป็น required
                studentIdField.style.display = 'block';
                studentIdInput.setAttribute('required', 'required');
                studentIdInput.setAttribute('placeholder', 'รหัสนิสิต (ต้องระบุ)');

            } else {
                // ซ่อนช่องกรอกรหัสนิสิต
                studentIdField.style.display = 'none';
                // ลบ required เพื่อให้สามารถส่งฟอร์มได้
                studentIdInput.removeAttribute('required');
                // ล้างค่าเมื่อซ่อน
                studentIdInput.value = '';
            }
        }

        // เรียกใช้ฟังก์ชันครั้งแรกเมื่อโหลดหน้า เพื่อซ่อนช่องรหัสนิสิตถ้าไม่ได้เลือกค่าเริ่มต้น
        document.addEventListener('DOMContentLoaded', toggleStudentIdField);
        // ⭐ END NEW JAVASCRIPT
    </script>
</body>

</html>