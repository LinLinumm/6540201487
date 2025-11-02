<?php
session_start();
// ตรวจสอบว่าผู้ใช้เป็น Admin หรือไม่
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}
include 'db_connect.php';

$admin_name = 'Admin';
if (isset($_SESSION['user_email'])) {
    $email = $_SESSION['user_email'];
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

// Handle delete action via GET
$message = "";
if (isset($_GET['delete_id'])) {
    $room_id_to_delete = $_GET['delete_id'];
    $sql = "DELETE FROM study_rooms WHERE room_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $room_id_to_delete);
        if ($stmt->execute()) {
            $message = "ลบข้อมูลห้องสำเร็จ!";
        } else {
            $message = "เกิดข้อผิดพลาดในการลบข้อมูลห้อง: " . $stmt->error;
        }
        $stmt->close();
    }
}

// Fetch all rooms
$sql_rooms = "SELECT room_id, room_name, capacity FROM study_rooms ORDER BY room_id";
$result_rooms = $conn->query($sql_rooms);
$rooms = [];
if ($result_rooms->num_rows > 0) {
    $rooms = $result_rooms->fetch_all(MYSQLI_ASSOC);
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการห้องศึกษา - Admin</title>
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

        /* สไตล์สำหรับข้อความแจ้งเตือน */
        .message.success {
            background-color: #e8f5e9;
            color: #2e7d32;
            padding: 15px;
            margin-bottom: 20px;
            border-left: 5px solid #4caf50;
            border-radius: 4px;
        }

        .message.error {
            background-color: #ffebee;
            color: #c62828;
            padding: 15px;
            margin-bottom: 20px;
            border-left: 5px solid #f44336;
            border-radius: 4px;
        }

        /* สไตล์เฉพาะสำหรับ admin_manage_rooms.php */
        .add-button {
            background-color: #4caf50;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            text-decoration: none;
            display: inline-block;
            margin-bottom: 20px;
            transition: background-color 0.3s;
        }

        .add-button:hover {
            background-color: #388e3c;
        }

        .room-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .room-table th,
        .room-table td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: left;
        }

        .room-table th {
            background-color: #1e88e5;
            color: white;
            font-weight: bold;
        }

        .room-table tr:nth-child(even) {
            background-color: #f5f5f5;
        }

        .room-table tr:hover {
            background-color: #e0f7fa;
        }

        .button-group a {
            padding: 8px 12px;
            border-radius: 4px;
            text-decoration: none;
            color: white;
            margin-right: 5px;
            transition: background-color 0.3s;
        }

        .edit-button {
            background-color: #ff9800;
        }

        .edit-button:hover {
            background-color: #f57c00;
        }

        .delete-button {
            background-color: #f44336;
        }

        .delete-button:hover {
            background-color: #d32f2f;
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
        <h1><i class="fas fa-tasks"></i> จัดการห้องศึกษา</h1>
        <div class="user-info">
            ยินดีต้อนรับ, <?= htmlspecialchars($admin_name) ?>
        </div>
        <div class="menu">
            <i class="fas fa-bars hamburger-icon" onclick="toggleMenu()"></i>
            <ul class="menu-links" id="menu-links">
                <li><a href="admin_dashboard.php"><i class="fas fa-home"></i> หน้าหลัก</a></li>
                <li><a href="admin_checkin_new.php"><i class="fas fa-sign-in-alt"></i> เช็คอิน</a></li>
                <li><a href="admin_check_rooms.php"><i class="fas fa-door-open"></i> สถานะห้อง</a></li>
                <li><a href="admin_room_reports.php"><i class="fas fa-chart-line"></i> รายงาน</a></li>
                <li><a href="admin_manage_rooms.php" class="active"><i class="fas fa-tasks"></i> จัดการห้อง</a></li>
                <li><a href="admin_opening_hours.php"><i class="fas fa-clock"></i> เวลาทำการ</a></li>
                <li class="logout"><a href="logout.php"><i class="fas fa-sign-out-alt"></i> ออกจากระบบ</a></li>
            </ul>
        </div>
    </div>

    <div class="container">
        <h2 style="border-bottom: 2px solid #1e88e5; padding-bottom: 10px; margin-top: 0; color: #1e88e5;"><i class="fas fa-list"></i> รายการห้องศึกษา</h2>
        <?php if ($message): ?>
            <div class="message success">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <a href="admin_add_room.php" class="add-button"><i class="fas fa-plus"></i> เพิ่มห้องใหม่</a>

        <table class="room-table">
            <thead>
                <tr>
                    <th style="width: 10%;">ID</th>
                    <th style="width: 20%;">ความจุ (คน)</th>
                    <th style="width: 50%;">ชื่อห้อง</th>
                    <th style="width: 20%;">การดำเนินการ</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($rooms)): ?>
                    <?php foreach ($rooms as $room): ?>
                        <tr>
                            <td><?= htmlspecialchars($room['room_id']) ?></td>
                            <td><?= htmlspecialchars($room['capacity']) ?></td>
                            <td><?= htmlspecialchars($room['room_name']) ?></td>
                            <td class="button-group">
                                <a href="admin_edit_room.php?id=<?= htmlspecialchars($room['room_id']) ?>
" class="edit-button">แก้ไข</a>
                                <a href="admin_manage_rooms.php?delete_id=<?= htmlspecialchars($room['room_id']) ?>" class="delete-button" onclick="return confirm('คุณต้องการลบห้องนี้ใช่หรือไม่?');">ลบ</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" style="text-align: center;">ไม่มีข้อมูลห้องศึกษา</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <script>
        function toggleMenu() {
            document.getElementById("menu-links").classList.toggle("show");
        }
        window.onclick = function(event) {
            if (!event.target.matches('.hamburger-icon') && !event.target.closest('.menu')) {
                var dropdowns = document.getElementsByClassName("menu-links");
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