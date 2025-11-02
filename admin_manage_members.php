<?php
session_start();
date_default_timezone_set('Asia/Bangkok');

// ตรวจสอบว่าผู้ใช้เป็น Admin หรือไม่
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// ตรวจสอบว่าไฟล์ db_connect.php มีอยู่จริง (สมมติว่าไฟล์นี้มีข้อมูลเชื่อมต่อฐานข้อมูลที่ถูกต้อง)
if (!file_exists('db_connect.php')) {
    // หากไม่มีไฟล์ db_connect.php ให้ทำการเชื่อมต่อฐานข้อมูลโดยตรง (ตามตัวอย่างที่มักใช้)
    $servername = "localhost";
    $username = "Project";
    $password = "6540201487";
    $dbname = "project";
    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        die("การเชื่อมต่อฐานข้อมูลล้มเหลว: " . $conn->connect_error);
    }
} else {
    include 'db_connect.php';
}


$admin_name = 'Admin';
if (isset($_SESSION['user_email'])) {
    $email = $_SESSION['user_email'];
    // ใช้ตาราง librarystaff หรือตารางที่เก็บข้อมูลแอดมิน
    $sql = "SELECT first_name, last_name FROM librarystaff WHERE email = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $admin_name = $row['first_name'] . ' ' . $row['last_name'];
        }
        $stmt->close();
    }
}

$message = "";
$error_message = "";
$success_message = "";

// ----------------------------------------------------
// ⭐ LOGIC: การจัดการการอัปเดตสถานะสมาชิก (แก้ไขให้รองรับ deactivation_reason)
// ----------------------------------------------------
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'update_status') {
    $member_id_to_update = $_POST['member_id'];
    $new_status = $_POST['new_status'] == 'Y' ? 'Y' : 'N'; // ป้องกันค่าที่ไม่ถูกต้อง

    $stmt_update = null;
    $reason = "";

    if ($new_status == 'Y') {
        // 🚀 NEW: การเปิดใช้งาน (Y) - ต้องล้าง deactivation_reason
        $sql_update = "UPDATE member SET is_active = 'Y', deactivation_reason = NULL WHERE Email = ?";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("s", $member_id_to_update);
    } else {
        // 🚀 NEW: การหมดสภาพสมาชิก (N) - กำหนด deactivation_reason เป็นค่าเริ่มต้น
        // เนื่องจากฟอร์มไม่มีช่องให้กรอกสาเหตุ เราจะกำหนดให้เป็นค่าเริ่มต้น
        $reason = "ดำเนินการโดยเจ้าหน้าที่ผ่านหน้า Admin";
        $sql_update = "UPDATE member SET is_active = 'N', deactivation_reason = ? WHERE Email = ?";
        $stmt_update = $conn->prepare($sql_update);
        $stmt_update->bind_param("ss", $reason, $member_id_to_update);
    }


    if ($stmt_update) {
        if ($stmt_update->execute()) {
            $status_text = $new_status == 'Y' ? 'ใช้งานได้' : 'หมดสภาพสมาชิก';
            $success_message = "อัปเดตสถานะสมาชิก **{$member_id_to_update}** เป็น **{$status_text}** เรียบร้อยแล้ว";
            if ($new_status == 'N') {
                // แจ้งสาเหตุที่ถูกตั้งค่าเริ่มต้น
                $success_message .= " (ระบบตั้งสาเหตุเป็น: **{$reason}**)";
            }
        } else {
            $error_message = "ข้อผิดพลาดในการอัปเดตสถานะ: " . $stmt_update->error;
        }
        $stmt_update->close();
    } else {
        $error_message = "ข้อผิดพลาดในการเตรียมคำสั่ง: " . $conn->error;
    }
}


// ----------------------------------------------------
// ⭐ LOGIC: ดึงข้อมูลสมาชิกทั้งหมด (แก้ไขเพื่อดึง deactivation_reason)
// ----------------------------------------------------
$members = [];
// ✅ FIX: แก้ไข SQL Query ให้ดึงคอลัมน์ deactivation_reason และ mt.membership_type
$sql_members = "SELECT 
                    m.Email, 
                    m.student_id, 
                    m.name_prefix, 
                    m.first_name, 
                    m.last_name, 
                    m.is_active,
                    m.deactivation_reason, /* <--- NEW: เพิ่ม deactivation_reason */
                    mt.membership_type,  
                    c.faculty_name
                FROM member m
                LEFT JOIN membership_types mt ON m.membership_id = mt.membership_id
                LEFT JOIN colleges c ON m.faculty_id = c.faculty_id
                ORDER BY m.first_name ASC";

$result_members = $conn->query($sql_members);

// ตรวจสอบว่า $result_members ไม่ใช่ false ก่อนจะเข้าถึง num_rows
if ($result_members !== false) {
    if ($result_members->num_rows > 0) {
        while ($row = $result_members->fetch_assoc()) {
            $members[] = $row;
        }
    }
} else {
    // หาก Query ล้มเหลว ให้แสดงข้อผิดพลาดของ SQL
    $error_message = "❌ **ข้อผิดพลาดร้ายแรงของฐานข้อมูล (SQL Query Failed):** " . $conn->error . " กรุณาตรวจสอบว่าตาราง `member` มีคอลัมน์ `is_active` และ `deactivation_reason` หรือไม่";
}
// ----------------------------------------------------
// ⭐ END LOGIC
// ----------------------------------------------------
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - จัดการสมาชิก</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* Base styles (นำมาจาก admin_check_rooms.php เพื่อให้ Header เหมือนเดิม) */
        :root {
            --primary-color: #1e88e5;
            /* Blue */
            --primary-light: #42a5f5;
            --danger-color: #ff5252;
            --danger-dark: #ff1744;
            --success-color: #4CAF50;
            --success-dark: #45a049;
            --warning-color: #ff9800;
        }

        body {
            font-family: 'Tahoma', sans-serif;
            background-color: #f4f7f9;
            margin: 0;
            padding: 0;
            color: #333;
        }

        /* Header Style */
        .header {
            background-color: var(--primary-color);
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
        }

        .menu {
            position: relative;
        }

        .hamburger-icon {
            display: none;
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
        }

        .menu-links a:hover,
        .menu-links a.active {
            background-color: var(--primary-light);
        }

        .menu-links .logout a {
            background-color: var(--danger-color);
        }

        .menu-links .logout a:hover {
            background-color: var(--danger-dark);
        }

        /* Container and Content */
        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 30px;
            background-color: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        h2 {
            color: var(--primary-color);
            text-align: center;
            margin-bottom: 30px;
            font-size: 30px;
            border-bottom: 2px solid #e0e0e0;
            padding-bottom: 15px;
            font-weight: 700;
        }

        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 8px;
            font-weight: bold;
            text-align: center;
        }

        .alert-danger {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }

        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }

        /* Member Table Styles */
        .member-table-container {
            overflow-x: auto;
            /* ทำให้ตารางสามารถเลื่อนได้บนจอเล็ก */
        }

        .member-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .member-table th,
        .member-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
            font-size: 0.95em;
        }

        .member-table th {
            background-color: var(--primary-color);
            color: white;
            font-weight: bold;
            text-transform: uppercase;
        }

        .member-table tr:hover {
            background-color: #f1f8ff;
        }

        .member-table td:nth-child(1) {
            font-weight: bold;
            color: #555;
        }

        /* Status Badges */
        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 5px;
            font-weight: bold;
            font-size: 0.8em;
            text-transform: uppercase;
        }

        .status-active {
            background-color: #e6f7d9;
            color: var(--success-dark);
            border: 1px solid var(--success-color);
        }

        .status-inactive {
            background-color: #ffe0e0;
            color: var(--danger-dark);
            border: 1px solid var(--danger-color);
        }

        /* Action Form */
        .action-form {
            display: inline-flex;
            gap: 5px;
            align-items: center;
        }

        .action-form button {
            padding: 8px 12px;
            border: none;
            border-radius: 5px;
            color: white;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.3s;
        }

        .btn-toggle-active {
            background-color: var(--danger-color);
        }

        .btn-toggle-active:hover {
            background-color: var(--danger-dark);
        }

        .btn-toggle-inactive {
            background-color: var(--success-color);
        }

        .btn-toggle-inactive:hover {
            background-color: var(--success-dark);
        }


        /* Responsive adjustments */
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .menu {
                width: 100%;
            }

            .menu-links {
                display: none;
                flex-direction: column;
                gap: 5px;
                width: 100%;
                margin-top: 10px;
            }

            .menu-links a {
                padding: 10px 15px;
                border-bottom: 1px solid var(--primary-light);
            }

            .hamburger-icon {
                display: block;
                position: absolute;
                right: 20px;
                top: 20px;
                color: white;
            }

            .menu.open .menu-links {
                display: flex;
            }

            .container {
                margin: 15px 10px;
                padding: 20px;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <h1><i class="fas fa-users-cog"></i> Admin - จัดการสมาชิก</h1>
        <div class="menu" id="adminMenu">
            <span class="user-info"> </span>
            <div class="hamburger-icon" onclick="toggleMenu()">
                <i class="fas fa-bars"></i>
            </div>
            <ul class="menu-links">
                <li><a href="admin_dashboard.php"><i class="fas fa-home"></i> หน้าหลัก</a></li>
                <li><a href="admin_checkin_new.php" class="active"><i class="fas fa-sign-in-alt"></i> เช็คอิน/เช็คเอาท์</a></li>
                <li><a href="admin_check_rooms.php"><i class="fas fa-door-open"></i> สถานะห้อง</a></li>
                <li><a href="admin_room_reports.php"><i class="fas fa-chart-line"></i> รายงาน</a></li>
                <li><a href="admin_manage_rooms.php"><i class="fas fa-tasks"></i> จัดการห้อง</a></li>
                <li><a href="admin_opening_hours.php"><i class="fas fa-clock"></i> เวลาทำการ</a></li>
                <li><a href="admin_manage_members.php"><i class="fas fa-users-cog"></i> จัดการสมาชิก</a></li>
                <li class="logout"><a href="logout.php"><i class="fas fa-sign-out-alt"></i> ออกจากระบบ</a></li>
            </ul>
        </div>
    </div>

    <div class="container">
        <h2><i class="fas fa-address-card"></i> รายชื่อและสถานะสมาชิกทั้งหมด</h2>

        <?= $error_message ? "<div class='alert alert-danger'>$error_message</div>" : "" ?>
        <?= $success_message ? "<div class='alert alert-success'>$success_message</div>" : "" ?>

        <div class="member-table-container">
            <table class="member-table">
                <thead>
                    <tr>
                        <th>อีเมล</th>
                        <th>ชื่อ-สกุล</th>
                        <th>รหัสนิสิต</th>
                        <th>ประเภท</th>
                        <th>คณะ</th>
                        <th>สถานะสมาชิก</th>
                        <th>จัดการสถานะ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($members)): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; color: #999;">
                                <?php if ($result_members === false): ?>
                                    **ไม่สามารถดึงข้อมูลได้** (โปรดตรวจสอบข้อผิดพลาดด้านบน)
                                <?php else: ?>
                                    ไม่พบข้อมูลสมาชิกในระบบ
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($members as $member): ?>
                            <?php
                            $full_name = htmlspecialchars($member['name_prefix'] . $member['first_name'] . ' ' . $member['last_name']);
                            $student_id = htmlspecialchars($member['student_id'] ?? '-');

                            // 💡 ตรรกะการแสดงผลสถานะ: ถ้าไม่ใช่ 'N' ให้ถือว่าเป็น 'Y' (แก้ไขปัญหาที่สมาชิกทุกคนขึ้นว่าถูกระงับ)
                            $is_active_flag = (isset($member['is_active']) && $member['is_active'] === 'N') ? 'N' : 'Y';

                            $is_active = $is_active_flag; // ใช้ $is_active_flag ในการกำหนดตัวแปรที่เหลือ

                            $status_class = $is_active == 'Y' ? 'status-active' : 'status-inactive';

                            // ⭐ แก้ไข: ใช้ 'หมดสภาพสมาชิก'
                            $status_text = $is_active == 'Y' ? 'ใช้งานได้' : 'หมดสภาพสมาชิก';

                            $action_button_class = $is_active == 'Y' ? 'btn-toggle-active' : 'btn-toggle-inactive';

                            // ⭐ แก้ไข: ใช้ 'ดำเนินการหมดสภาพ' และ 'คืนสถานะสมาชิก'
                            $action_button_text = $is_active == 'Y' ? 'ดำเนินการหมดสภาพ' : 'คืนสถานะสมาชิก';

                            $toggle_status = $is_active == 'Y' ? 'N' : 'Y';
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($member['Email']) ?></td>
                                <td><?= $full_name ?></td>
                                <td><?= $student_id ?></td>
                                <td><?= htmlspecialchars($member['membership_type'] ?? 'ไม่ระบุ') ?></td>
                                <td><?= htmlspecialchars($member['faculty_name'] ?? '-') ?></td>
                                <td>
                                    <span class="status-badge <?= $status_class ?>"><?= $status_text ?></span>

                                    <?php if ($is_active == 'N' && !empty($member['deactivation_reason'])): ?>
                                        <br><small style="color: #888;">(เหตุผล: <?= htmlspecialchars($member['deactivation_reason']) ?>)</small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form method="POST" action="admin_manage_members.php" class="action-form" onsubmit="return confirm('ยืนยันการเปลี่ยนสถานะของ <?= $full_name ?> เป็น <?= $action_button_text ?>?');">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="member_id" value="<?= htmlspecialchars($member['Email']) ?>">
                                        <input type="hidden" name="new_status" value="<?= $toggle_status ?>">
                                        <button type="submit" class="<?= $action_button_class ?>">
                                            <i class="fas fa-exchange-alt"></i> <?= $action_button_text ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

    <script>
        function toggleMenu() {
            const menu = document.getElementById('adminMenu');
            menu.classList.toggle('open');
        }
    </script>
</body>

</html>
<?php
if (isset($conn)) {
    $conn->close();
}
?>