<?php
session_start();
// 1. นำเข้าไฟล์ PHPMailer (ต้องติดตั้ง PHPMailer ก่อนใช้งาน)
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

// ⭐ ปรับ path ให้ตรงกับตำแหน่งที่คุณติดตั้ง PHPMailer
require 'PHPMailer/Exception.php';
require 'PHPMailer/PHPMailer.php';
require 'PHPMailer/SMTP.php';
include 'db_connect.php'; // ไฟล์เชื่อมต่อฐานข้อมูลของคุณ

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['email'])) {
    $email = trim($_POST['email']);

    // 1. ตรวจสอบว่าอีเมลมีอยู่ในระบบหรือไม่
    $sql = "SELECT Email FROM member WHERE Email = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        // 2. สร้างรหัส OTP
        $otp = random_int(100000, 999999);
        // กำหนดเวลาหมดอายุ: 10 นาที นับจากตอนนี้
        $expiry_time = date("Y-m-d H:i:s", time() + (10 * 60));

        // 3. บันทึก/อัปเดต OTP และเวลาหมดอายุในฐานข้อมูล
        $sql_update = "UPDATE member SET otp_code = ?, otp_expiry = ? WHERE Email = ?";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("sss", $otp, $expiry_time, $email);
        $stmt_update->execute();

        // 4. ส่งอีเมล OTP
        $mail = new PHPMailer(true);
        try {
            // Server settings
            $mail->isSMTP();

            // ⭐⭐⭐⭐⭐ การตั้งค่าสำหรับแก้ปัญหา SSL (สำหรับ XAMPP/Localhost) ⭐⭐⭐⭐⭐
            // การตั้งค่านี้จะทำให้ PHPMailer ยอมรับใบรับรองที่ไม่ผ่านการตรวจสอบ
            // *** คำเตือน: ไม่ควรใช้ในการใช้งานจริงบน Production Server ***
            $mail->SMTPOptions = array(
                'ssl' => array(
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                )
            );
            // ⭐⭐⭐⭐⭐ End of SSL Fix ⭐⭐⭐⭐⭐

            $mail->Host       = 'smtp.gmail.com';     // ⭐ Host: ตรวจสอบอีกครั้งว่าถูกต้อง
            $mail->SMTPAuth   = true;
            $mail->Username   = 'thidarat.jan@ku.th'; // ⭐ อีเมลผู้ส่งจริง
            $mail->Password   = 'zoymlkcxhwntrukp'; // ⭐ รหัสผ่าน: สำหรับ Gmail ต้องใช้ App Password
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            // Recipients
            $sender_email = 'thidarat.jan@ku.th'; // ใช้อีเมลเดียวกับ $mail->Username
            $mail->setFrom($sender_email, 'ระบบจองห้องศึกษา');
            $mail->addAddress($email);

            // Content
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = 'รหัส OTP สำหรับการรีเซ็ตรหัสผ่าน';
            $mail->Body    = "<h1>รหัส OTP ของคุณคือ: <b>$otp</b></h1>"
                . "<p>รหัสนี้จะหมดอายุภายใน 10 นาที</p>"
                . "<p>หากคุณไม่ได้ร้องขอการรีเซ็ตรหัสผ่าน โปรดเพิกเฉยต่ออีเมลนี้</p>";

            $mail->send();

            // ส่งสำเร็จ: นำผู้ใช้ไปยังหน้าตรวจสอบ OTP
            $_SESSION['reset_email'] = $email; // เก็บอีเมลไว้ใน session ชั่วคราว
            header("Location: reset_password.php?step=otp_verify");
            exit();
        } catch (Exception $e) {
            // แสดงข้อผิดพลาดที่เกิดขึ้น
            $message = "เกิดข้อผิดพลาดในการส่ง OTP: {$mail->ErrorInfo}";
        }
    } else {
        $message = "ไม่พบอีเมลนี้ในระบบ กรุณาตรวจสอบอีเมลอีกครั้ง";
    }
}
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ลืมรหัสผ่าน</title>
    <link rel="stylesheet" href="style.css">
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

        .login-box input[type="email"],
        .login-box input[type="text"] {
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
    </style>
</head>

<body>
    <div class="login-box">
        <h2>ลืมรหัสผ่าน</h2>
        <?php if (!empty($message)): ?>
            <p class="message <?= strpos($message, 'ข้อผิดพลาด') !== false ? 'error-message' : 'success-message' ?>"><?= htmlspecialchars($message) ?></p>
        <?php endif; ?>

        <form action="forgot_password.php" method="POST">
            <input type="email" name="email" placeholder="กรอกอีเมลของคุณ" required>
            <button type="submit">ส่งรหัส OTP</button>
        </form>
        <a href="login.php" class="toggle-link">กลับสู่หน้าเข้าสู่ระบบ</a>
    </div>
</body>

</html>