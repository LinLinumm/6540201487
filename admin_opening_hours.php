<?php
session_start();
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}
include 'db_connect.php';

$admin_name = 'Admin';
if (isset($_SESSION['user_email'])) {
    $email = $_SESSION['user_email'];
    // 💡 NEW: ควรดึง first_name, last_name เพื่อให้แสดงผลสอดคล้องกับหน้าอื่น
    // ใช้ Name ตามโค้ดเดิม แต่ถ้าฐานข้อมูลมี Name จะใช้ Name ถ้าไม่มีจะใช้ first_name/last_name
    // เนื่องจากไม่เห็นตาราง librarystaff แต่โค้ดเดิมใช้ Name จึงใช้ Name ต่อไป
    $sql = "SELECT Name FROM librarystaff WHERE email = ?";
    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $admin_name = $row['Name'];
        }
        $stmt->close();
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการวันเปิด-ปิด/เวลาทำการ - Admin</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* CSS สำหรับหน้ารวม Admin (นำมาจาก admin_check_rooms.php) */
        body {
            font-family: 'Tahoma', sans-serif;
            background-color: #f4f7f9;
            color: #333;
            margin: 0;
            padding: 0;
        }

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
            /* เพิ่มระยะห่างจากเมนู */
        }

        .menu {
            position: relative;
        }

        .hamburger-icon {
            display: none;
            /* ซ่อนสำหรับ desktop */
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
            /* NEW: ป้องกันเมนูตกบรรทัด */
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

        .container {
            padding: 30px;
            max-width: 1200px;
            margin: 20px auto;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }

        /* สไตล์เฉพาะสำหรับ admin_opening_hours.php */
        .info-card {
            background-color: #e3f2fd;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border-left: 5px solid #1e88e5;
        }

        .info-card h2 {
            color: #1565c0;
            margin-top: 0;
            border-bottom: 1px solid #90caf9;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }

        /* Responsive */
        @media (max-width: 768px) {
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
        <h1><i class="fas fa-desktop"></i> วันและเวลาเปิด-ปิดห้องสมุด </h1>
        <div class="menu">
            <span class="user-info"></span>
            <i class="fas fa-bars hamburger-icon" onclick="toggleMenu()"></i>
            <ul class="menu-links" id="menuLinks">
                <li><a href="admin_dashboard.php"><i class="fas fa-home"></i> หน้าหลัก</a></li>
                <li><a href="admin_checkin_new.php"><i class="fas fa-sign-in-alt"></i> เช็คอิน/เช็คเอาท์</a></li>
                <li><a href="admin_check_rooms.php"><i class="fas fa-door-open"></i> สถานะห้อง</a></li>
                <li><a href="admin_room_reports.php"><i class="fas fa-chart-line"></i> รายงาน</a></li>
                <li><a href="admin_manage_rooms.php"><i class="fas fa-tasks"></i> จัดการห้อง</a></li>
                <li><a href="admin_opening_hours.php" class="active"><i class="fas fa-clock"></i> เวลาทำการ</a></li>
                <li><a href="admin_manage_members.php"><i class="fas fa-users-cog"></i> จัดการสมาชิก</a></li>
                <li class="logout"><a href="logout.php"><i class="fas fa-sign-out-alt"></i> ออกจากระบบ</a></li>
            </ul>
        </div>
    </div>
    <div class="container">
        <h2 style="border-bottom: 2px solid #1e88e5; padding-bottom: 10px; margin-top: 0; color: #1e88e5;"><i class="fas fa-hourglass-half"></i> จัดการวันเปิด-ปิด/เวลาทำการ</h2>

        <div class="info-card">
            <h2>วันและเวลาเปิด-ปิดห้องสมุด</h2>
            <p><strong>วันจันทร์ - ศุกร์:</strong> 09:00 - 21:00 น.</p>
            <p><strong>วันเสาร์ - อาทิตย์:</strong> 10:00 - 18:00 น.</p>
        </div>
    </div>

    <script>
        function toggleMenu() {
            // ✅ แก้ไข ID เป็น 'menuLinks'
            const menuLinks = document.getElementById('menuLinks');
            if (menuLinks) {
                menuLinks.classList.toggle('show');
            }
        }
        window.onclick = function(event) {
            if (!event.target.matches('.hamburger-icon') && !event.target.closest('.menu')) {
                // ✅ แก้ไข ID เป็น 'menuLinks'
                var dropdown = document.getElementById('menuLinks');
                if (dropdown && dropdown.classList.contains('show')) {
                    dropdown.classList.remove('show');
                }
            }
        }
    </script>
</body>

</html>