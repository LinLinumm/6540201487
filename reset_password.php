<?php
session_start();
include 'db_connect.php'; // ไฟล์เชื่อมต่อฐานข้อมูล

$step = $_GET['step'] ?? 'otp_verify'; // กำหนด step เริ่มต้น
$message = "";
$reset_email = $_SESSION['reset_email'] ?? ''; // ดึงอีเมลจาก session

// หากไม่มีอีเมลใน session ให้กลับไปหน้าขอ OTP
if (empty($reset_email) && $step !== 'forgot_password') {
    header("Location: forgot_password.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if ($step == 'otp_verify' && isset($_POST['otp_code'])) {
        $otp_code = trim($_POST['otp_code']);

        // 1. ตรวจสอบ OTP และเวลาหมดอายุ
        $sql = "SELECT otp_expiry FROM member WHERE Email = ? AND otp_code = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $reset_email, $otp_code);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $expiry_time = strtotime($row['otp_expiry']);
            $current_time = time();

            if ($current_time < $expiry_time) {
                // OTP ถูกต้องและยังไม่หมดอายุ: ไปขั้นตอนเปลี่ยนรหัสผ่าน
                $step = 'set_password';
            } else {
                $message = "รหัส OTP หมดอายุแล้ว กรุณาลองส่ง OTP ใหม่อีกครั้ง";
            }
        } else {
            $message = "รหัส OTP ไม่ถูกต้อง กรุณาตรวจสอบรหัสอีกครั้ง";
        }
    } elseif ($step == 'set_password' && isset($_POST['new_password'])) {
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        if ($new_password !== $confirm_password) {
            $message = "รหัสผ่านใหม่และการยืนยันไม่ตรงกัน";
        } elseif (strlen($new_password) < 6) {
            $message = "รหัสผ่านต้องมีความยาวอย่างน้อย 6 ตัวอักษร";
        } else {
            // 2. อัปเดตรหัสผ่านใหม่และล้างข้อมูล OTP
            // *** สำคัญ: ควรมีการ hash รหัสผ่านก่อนบันทึกจริง เช่น: $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT); // ในตัวอย่างนี้ ใช้เป็นรหัสผ่านเดิม (ไม่แนะนำให้ทำจริง)

            $sql_update = "UPDATE member SET Password = ?, otp_code = NULL, otp_expiry = NULL WHERE Email = ?";
            $stmt_update = $conn->prepare($sql_update);
            $stmt_update->bind_param("ss", $hashed_password, $reset_email);

            if ($stmt_update->execute()) {
                // รีเซ็ตสำเร็จ
                unset($_SESSION['reset_email']); // ล้าง session
                $message = "เปลี่ยนรหัสผ่านสำเร็จแล้ว! คุณสามารถเข้าสู่ระบบได้ทันที";
                $step = 'completed';
            } else {
                $message = "เกิดข้อผิดพลาดในการบันทึกรหัสผ่าน: " . $conn->error;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>รีเซ็ตรหัสผ่าน</title>
    <style>
        .login-box {
            max-width: 400px;
            margin: 50px auto;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            background-color: white;
        }

        .login-box h2 {
            text-align: center;
            color: #006400;
            margin-bottom: 25px;
        }

        .login-box input[type="text"],
        .login-box input[type="password"] {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box;
        }

        .login-box button {
            width: 100%;
            padding: 12px;
            background-color: #FFD700;
            color: #333;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
        }

        .login-box button:hover {
            background-color: #e6c500;
        }

        .message {
            text-align: center;
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 4px;
        }

        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .success-message {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .toggle-link {
            display: block;
            text-align: center;
            margin-top: 15px;
            color: #006400;
            text-decoration: none;
        }

        .note {
            font-size: 0.9em;
            color: #555;
            text-align: center;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>
    <div class="login-box">

        <?php if (!empty($message)): ?>
            <p class="message <?= strpos($message, 'สำเร็จ') !== false ? 'success-message' : 'error-message' ?>"><?= htmlspecialchars($message) ?></p>
        <?php endif; ?>

        <?php if ($step == 'otp_verify'): ?>
            <h2>ขั้นตอนที่ 1: ตรวจสอบ OTP</h2>
            <p class="note">เราได้ส่งรหัส 6 หลักไปยังอีเมล <b><?= htmlspecialchars($reset_email) ?></b> ของคุณแล้ว</p>
            <form action="reset_password.php?step=otp_verify" method="POST">
                <input type="text" name="otp_code" placeholder="กรอกรหัส OTP ที่ได้รับ" maxlength="6" required>
                <button type="submit">ยืนยันรหัส OTP</button>
            </form>
            <a href="forgot_password.php" class="toggle-link">ส่ง OTP ใหม่อีกครั้ง</a>

        <?php elseif ($step == 'set_password'): ?>
            <h2>ขั้นตอนที่ 2: ตั้งรหัสผ่านใหม่</h2>
            <p class="note">ตั้งรหัสผ่านใหม่สำหรับอีเมล <b><?= htmlspecialchars($reset_email) ?></b></p>
            <form action="reset_password.php?step=set_password" method="POST">
                <input type="password" name="new_password" placeholder="รหัสผ่านใหม่" required>
                <input type="password" name="confirm_password" placeholder="ยืนยันรหัสผ่านใหม่" required>
                <button type="submit">บันทึกรหัสผ่านใหม่</button>
            </form>

        <?php elseif ($step == 'completed'): ?>
            <h2>รีเซ็ตรหัสผ่านสำเร็จ</h2>
            <a href="login.php" class="toggle-link" style="background-color: #006400; color: white; padding: 10px; border-radius: 4px;">เข้าสู่ระบบ</a>

        <?php endif; ?>

    </div>
</body>

</html>