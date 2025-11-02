<?php
session_start();
// ตรวจสอบการส่งข้อมูลแบบ POST
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // รวมไฟล์เชื่อมต่อฐานข้อมูล
    include 'db_connect.php';

    $email = $_POST['email'];
    $password_input = $_POST['password'];
    $error_message = "";

    // Check if the form submitted is for registration
    if (isset($_POST['register'])) {
        $title = $_POST['title'];
        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $student_id = $_POST['student_id'];
        $status = $_POST['status'];

        // Prepare the SQL query to insert new member
        $sql_register = "INSERT INTO member (Title, FirstName, LastName, StudentID, Status, Email, Password) VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt_register = $conn->prepare($sql_register);

        // Check if the statement was prepared successfully
        if ($stmt_register) {
            $stmt_register->bind_param("sssssss", $title, $first_name, $last_name, $student_id, $status, $email, $password_input);

            if ($stmt_register->execute()) {
                $_SESSION['user_email'] = $email;
                $_SESSION['user_type'] = 'member';
                header("Location: member.php");
                exit();
            } else {
                $error_message = "การลงทะเบียนล้มเหลว: " . $stmt_register->error;
            }
            $stmt_register->close();
        } else {
            $error_message = "การลงทะเบียนล้มเหลว (เกิดข้อผิดพลาดในการเตรียมคำสั่ง): " . $conn->error;
        }
    } else { // Handle the login form submission
        // 1. ตรวจสอบข้อมูลในตาราง 'member' ก่อน
        $sql_member = "SELECT * FROM member WHERE Email = ?";
        $stmt_member = $conn->prepare($sql_member);

        if ($stmt_member) {
            $stmt_member->bind_param("s", $email);
            $stmt_member->execute();
            $result_member = $stmt_member->get_result();

            if ($result_member->num_rows > 0) {
                // เข้าสู่ระบบสำเร็จสำหรับสมาชิก
                $row = $result_member->fetch_assoc();

                $isPasswordCorrect = password_verify($password_input, $row["Password"]);

                if ($isPasswordCorrect) {
                    $_SESSION['user_email'] = $row['Email'];
                    $_SESSION['user_type'] = 'member';
                    header("Location: member.php");
                    exit();
                } else {
                    // $error_message = "อีเมลหรึอรหัสผ่านไม่ถูกต้อง";
                    $error_message = $email . $password_input;
                }
            } else {
                // 2. ถ้าไม่พบในตาราง 'member' ให้ตรวจสอบในตาราง 'librarystaff'
                $sql_admin = "SELECT * FROM librarystaff WHERE email = ?";
                $stmt_admin = $conn->prepare($sql_admin);

                if ($stmt_admin) {
                    $stmt_admin->bind_param("s", $email);
                    $stmt_admin->execute();
                    $result_admin = $stmt_admin->get_result();

                    if ($result_admin->num_rows > 0) {
                        $admin = $result_admin->fetch_assoc();

                        $isPasswordCorrect = password_verify($password_input, $admin["password"]);

                        if ($isPasswordCorrect) {
                            // เข้าสู่ระบบสำเร็จสำหรับเจ้าหน้าที่
                            $_SESSION['user_email'] = $email;
                            $_SESSION['user_type'] = 'admin';
                            header("Location: admin_dashboard.php");
                            exit();
                        } else {
                            $error_message = "อีเมลหรึอรหัสผ่านไม่ถูกต้อง";
                        }
                    } else {
                        // ไม่พบข้อมูลผู้ใช้ทั้งสองตาราง
                        $error_message = "อีเมลหรือรหัสผ่านไม่ถูกต้อง";
                    }
                    $stmt_admin->close();
                } else {
                    $error_message = "การเข้าสู่ระบบล้มเหลว (เกิดข้อผิดพลาดในการเตรียมคำสั่งสำหรับเจ้าหน้าที่): " . $conn->error;
                }
            }
            $stmt_member->close();
        } else {
            $error_message = "การเข้าสู่ระบบล้มเหลว (เกิดข้อผิดพลาดในการเตรียมคำสั่งสำหรับสมาชิก): " . $conn->error;
        }
    }
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        /* === โค้ด CSS ที่ได้รับการปรับปรุงเพื่อความทันสมัย === */
        :root {
            --primary-color: #00796b;
            /* สีเขียวเข้ม (คล้าย Header ใน index.php) */
            --secondary-color: #26a69a;
            /* สีเขียวอ่อน/ฟ้า */
            --background-color: #e0f2f1;
            /* สีพื้นหลังอ่อนๆ */
            --error-color: #d32f2f;
            /* สีแดงสำหรับข้อผิดพลาด */
            --shadow-light: 0 4px 10px rgba(0, 0, 0, 0.1);
            --shadow-focus: 0 0 0 3px rgba(0, 121, 107, 0.2);
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
            background-color: var(--background-color);
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            /* เพิ่มพื้นหลังเป็น gradient เพื่อความสวยงาม */
            background: linear-gradient(135deg, var(--background-color) 0%, #b2dfdb 100%);
        }

        .login-box {
            background-color: #fff;
            padding: 40px;
            /* เพิ่ม padding */
            border-radius: 12px;
            /* โค้งมนมากขึ้น */
            box-shadow: var(--shadow-light);
            /* ใช้ตัวแปร shadow */
            width: 100%;
            max-width: 380px;
            /* เพิ่มขนาดกล่องเล็กน้อย */
            text-align: center;
            transition: all 0.3s ease;
        }

        /* เมื่อเมาส์ชี้ให้เกิดมิติ */
        .login-box:hover {
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
        }

        .login-box h2 {
            margin-bottom: 30px;
            color: var(--primary-color);
            font-size: 1.8em;
            font-weight: 600;
        }

        .input-container {
            position: relative;
            margin-bottom: 20px;
            /* เพิ่มระยะห่าง */
        }

        .login-box input {
            width: 100%;
            padding: 12px 15px;
            /* เพิ่ม padding */
            padding-right: 40px;
            /* เว้นที่ว่างสำหรับ icon */
            box-sizing: border-box;
            border: 1px solid #ccc;
            border-radius: 8px;
            /* โค้งมนมากขึ้น */
            font-size: 16px;
            transition: border-color 0.3s, box-shadow 0.3s;
        }

        .login-box input:focus {
            border-color: var(--secondary-color);
            outline: none;
            box-shadow: var(--shadow-focus);
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #999;
            transition: color 0.3s;
        }

        .toggle-password:hover {
            color: var(--primary-color);
        }

        .login-box button {
            width: 100%;
            padding: 12px;
            background-color: var(--primary-color);
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.1em;
            font-weight: bold;
            transition: background-color 0.3s, transform 0.1s;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }

        .login-box button:hover {
            background-color: #004d40;
            /* เข้มขึ้นเมื่อ hover */
            transform: translateY(-1px);
        }

        .login-box button:active {
            transform: translateY(0);
        }

        .error-message {
            color: var(--error-color);
            background-color: #ffebee;
            padding: 10px;
            border-radius: 4px;
            margin-bottom: 15px;
            border-left: 5px solid var(--error-color);
            font-weight: 500;
        }

        .toggle-link {
            display: block;
            margin-top: 20px;
            color: var(--secondary-color);
            text-decoration: none;
            font-size: 1em;
            transition: color 0.3s;
        }

        .toggle-link:hover {
            color: var(--primary-color);
            text-decoration: underline;
        }

        /* === สิ้นสุดโค้ด CSS ที่ได้รับการปรับปรุง === */
    </style>
</head>

<body>
    <div class="login-box" id="loginForm">
        <h2>เข้าสู่ระบบ</h2>
        <?php if (isset($error_message) && !isset($_POST['register'])): ?>
            <p class="error-message"><?= htmlspecialchars($error_message) ?></p>
        <?php endif; ?>
        <form action="login.php" method="POST">
            <div class="input-container">
                <input type="email" name="email" placeholder="อีเมล" required>
            </div>
            <div class="input-container">
                <input type="password" name="password" id="loginPassword" placeholder="รหัสผ่าน" required>
                <i class="far fa-eye toggle-password" onclick="togglePasswordVisibility('loginPassword')"></i>
            </div>
            <button type="submit">เข้าสู่ระบบ</button>
        </form>
        <a href="register.php" class="toggle-link">สมัครสมาชิกที่นี่</a>
        <a href="forgot_password.php" class="toggle-link">ลึมรหัสผ่าน</a>
    </div>

    <script>
        function togglePasswordVisibility(passwordId) {
            const passwordInput = document.getElementById(passwordId);
            const toggleIcon = passwordInput.nextElementSibling;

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
    </script>
</body>

</html>