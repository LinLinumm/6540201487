<?php
session_start();
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}
include 'db_connect.php';

$message = "";
$room_id_to_edit = "";
$room_id = ""; // Initialise $room_id for form
$room_name = ""; // Initialise $room_name for form
$capacity = ""; // New: Initialise $capacity for form

// Check if a room ID is passed for editing
if (isset($_GET['id'])) {
    $room_id_to_edit = $_GET['id'];
    // Modified SQL to select capacity
    $sql = "SELECT room_id, room_name, capacity FROM study_rooms WHERE room_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $room_id_to_edit);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $room_id = $row['room_id'];
            $room_name = $row['room_name'];
            $capacity = $row['capacity']; // New: Fetch capacity
        } else {
            $message = "ไม่พบข้อมูลห้องที่ต้องการแก้ไข";
        }
        $stmt->close();
    }
}

// Handle form submission for updating data
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $original_room_id = $_POST['original_room_id'];
    $new_room_id = $_POST['new_room_id'];
    $new_room_name = $_POST['new_room_name'];
    $new_capacity = $_POST['new_capacity']; // New: Get the new capacity

    // Check if new_capacity is empty (allowing NULL as per database structure)
    if (empty($new_capacity) && $new_capacity !== '0') {
        $new_capacity = NULL; // Set to NULL for the database
    }

    // Update room_id, room_name, and capacity
    // Note: The database structure allows capacity to be NULL, which is tricky with mysqli::bind_param.
    // We'll use a dynamic approach to handle the NULL capacity.

    if ($new_capacity === NULL) {
        // Case 1: Set capacity to NULL
        $sql = "UPDATE study_rooms SET room_id = ?, room_name = ?, capacity = NULL WHERE room_id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("sss", $new_room_id, $new_room_name, $original_room_id);
        }
    } else {
        // Case 2: Set capacity to an integer value
        $new_capacity_int = (int)$new_capacity;
        $sql = "UPDATE study_rooms SET room_id = ?, room_name = ?, capacity = ? WHERE room_id = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("ssis", $new_room_id, $new_room_name, $new_capacity_int, $original_room_id);
        }
    }

    if (isset($stmt) && $stmt) {
        if ($stmt->execute()) {
            $message = "อัปเดตข้อมูลห้องสำเร็จ!";
            header("Location: admin_manage_rooms.php?message=" . urlencode($message));
            exit();
        } else {
            $message = "เกิดข้อผิดพลาดในการอัปเดต: " . $conn->error;
        }
        $stmt->close();
    } else {
        $message = "เกิดข้อผิดพลาดในการเตรียมคำสั่งอัปเดต: " . $conn->error;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <title>แก้ไขข้อมูลห้อง</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            padding: 20px;
        }

        .container {
            max-width: 600px;
            margin: auto;
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }

        h2 {
            text-align: center;
            color: #333;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .form-group input {
            width: 100%;
            padding: 8px;
            box-sizing: border-box;
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        .button {
            width: 100%;
            padding: 10px;
            background-color: #007bff;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }

        .button:hover {
            background-color: #0056b3;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #007bff;
            text-decoration: none;
        }
    </style>
</head>

<body>
    <div class="container">
        <h2>แก้ไขข้อมูลห้องศึกษา</h2>
        <?php if (!empty($message)): ?>
            <div style="padding: 10px; background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; border-radius: 5px; text-align: center; margin-bottom: 20px;">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        <form action="admin_edit_room.php" method="post" onsubmit="return confirm('คุณยืนยันที่จะแก้ไขข้อมูลห้องนี้ใช่หรือไม่?');">
            <input type="hidden" name="original_room_id" value="<?= htmlspecialchars($room_id) ?>">
            <div class="form-group">
                <label for="new_room_id">รหัสห้อง:</label>
                <input type="text" id="new_room_id" name="new_room_id" value="<?= htmlspecialchars($room_id) ?>" readonly>
            </div>
            <div class="form-group">
                <label for="new_room_name">ชื่อห้อง:</label>
                <input type="text" id="new_room_name" name="new_room_name" value="<?= htmlspecialchars($room_name) ?>" required>
            </div>
            <div class="form-group">
                <label for="new_capacity">ความจุ (คน) (เว้นว่างหากไม่ระบุ):</label>
                <input type="number" id="new_capacity" name="new_capacity" value="<?= htmlspecialchars($capacity) ?>" min="1" step="1">
            </div>
            <button type="submit" class="button">บันทึกการแก้ไข</button>
        </form>
        <a href="admin_manage_rooms.php" class="back-link">ยกเลิกและกลับ</a>
    </div>
</body>

</html>