<?php
session_start();
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}
include 'db_connect.php';

// ตั้งค่าเริ่มต้น หากไม่พบชื่อ จะแสดงอีเมลเป็นชื่อแทน
$admin_name = 'ผู้ใช้งาน';

if (isset($_SESSION['user_email'])) {
    $email = $_SESSION['user_email'];

    // *** แก้ไข: เปลี่ยน SQL ให้ดึง first_name และ last_name ตามคำขอ (ต้องมีคอลัมน์เหล่านี้ในตาราง librarystaff) ***
    $sql = "SELECT first_name, last_name FROM librarystaff WHERE email = ?";
    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            // รวม first_name และ last_name เข้าด้วยกัน โดยมีการตรวจสอบ Null เพื่อป้องกันข้อผิดพลาด
            $first_name = $row['first_name'] ?? '';
            $last_name = $row['last_name'] ?? '';

            $full_name = trim($first_name . ' ' . $last_name);

            // หากชื่อเต็มว่างเปล่า ให้ใช้อีเมลเป็นชื่อแทน
            $admin_name = !empty($full_name) ? $full_name : $email;
        } else {
            // หากไม่พบข้อมูล ให้ใช้อีเมลเป็นชื่อแทน
            $admin_name = $email;
        }
        $stmt->close();
    } else {
        // หากมีข้อผิดพลาดในการเตรียมคำสั่ง SQL ให้ใช้อีเมลเป็นชื่อแทน
        $admin_name = $email;
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <title>Dashboard เจ้าหน้าที่</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f4f4f4;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        .header {
            background-color: #007bff;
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

        /* Horizontal Navigation Bar */
        .nav-links {
            margin-right: 30px;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 0 10px;
            transition: color 0.2s;
            font-size: 16px;
        }

        .nav-links a:hover {
            color: #d4d4d4;
        }

        /* Dashboard specific styling */
        h2 {
            color: #333;
            border-bottom: 2px solid #ddd;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }

        .dashboard-card {
            background-color: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
            transition: transform 0.2s;
            text-decoration: none;
            color: #333;
        }

        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 6px 10px rgba(0, 0, 0, 0.15);
        }

        .dashboard-card i {
            font-size: 40px;
            color: #007bff;
            margin-bottom: 10px;
        }

        .dashboard-card h3 {
            margin: 0;
            font-size: 20px;
        }

        /* End Dashboard specific styling */
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>

<body>
    <div class="header">
        <h1>Admin </h1>
        <div class="user-info">


            <div style="margin-right: 10px;">ยินดีต้อนรับ: <strong><?= htmlspecialchars($admin_name) ?></strong></div>

            <a href="admin_logout.php" style="color: white; text-decoration: none; margin-left: 15px;">ออกจากระบบ</a>
        </div>
    </div>

    <div class="container">
        <h2>หน้าหลัก</h2>

        <div class="dashboard-grid">
            <a href="admin_check_rooms.php" class="dashboard-card">
                <i class="fas fa-search"></i>
                <h3>ตรวจสอบห้อง</h3>
            </a>
            <a href="admin_room_reports.php" class="dashboard-card">
                <i class="fas fa-chart-line"></i>
                <h3>รายงาน</h3>
            </a>
            <a href="admin_manage_rooms.php" class="dashboard-card">
                <i class="fas fa-tasks"></i>
                <h3>จัดการห้อง</h3>
            </a>
            <a href="admin_manage_members.php" class="dashboard-card">
                <i class="fas fa-users-cog"></i>
                <h3>จัดการสมาชิก</h3>
            </a>
            <a href="admin_opening_hours.php" class="dashboard-card">
                <i class="fas fa-clock"></i>
                <h3>วันเปิด-ปิด และเวลาทำการ</h3>
            </a>
            <a href="admin_checkin_new.php" class="dashboard-card">
                <i class="fas fa-sign-in-alt"></i>
                <h3>เช็คอิน</h3>
            </a>
        </div>
    </div>
</body>

</html>