<?php
session_start();
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}
include 'db_connect.php';

$message = "";

// Handle form submission for adding a new room
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Check if all required fields are set
    // Added 'capacity' to the check
    if (isset($_POST['room_id']) && isset($_POST['room_name']) && isset($_POST['capacity'])) {
        $room_id = $_POST['room_id'];
        $room_name = $_POST['room_name'];
        $capacity = $_POST['capacity']; // New: Get the capacity

        // Check if capacity is empty (allowing NULL as per database structure)
        if (empty($capacity) && $capacity !== '0') {
            $capacity = NULL; // Set to NULL for the database
        }

        // Modified SQL query to insert room_id, room_name, and capacity
        $sql = "INSERT INTO study_rooms (room_id, room_name, capacity) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            // Modified bind_param to include capacity. 's' for room_id and room_name, 'i' for capacity (integer/NULL).
            // We use bind_param's capability to handle NULL for integers by providing the type 'i' and the variable.
            // However, PHP's PDO/mysqli often requires a separate check for NULL binding. For mysqli prepared statements,
            // a simple trick for nullable integer columns is to use 'i' and let the database handle NULL if the variable is NULL.
            // If capacity is not NULL, 'i' is correct. If it is NULL, using bind_param for mysqli can be tricky.
            // For simplicity and common use with integer or NULL, we'll cast it to an integer or use NULL, and use 'i' if not NULL, or adjust the query/binding if NULL is required.

            // Standard mysqli bind_param doesn't easily support binding NULL with 'i' type. 
            // The existing 'study_rooms' structure shows capacity as INT, which is nullable.
            // Since the original code used 'ss' and only room_id/name, let's keep the simplest working approach for nullable capacity:

            if ($capacity === NULL) {
                // Option 1: Reconstruct the query if capacity is NULL to avoid complex binding
                $sql_null = "INSERT INTO study_rooms (room_id, room_name, capacity) VALUES (?, ?, NULL)";
                $stmt_null = $conn->prepare($sql_null);
                $stmt_null->bind_param("ss", $room_id, $room_name);
                $execute_success = $stmt_null->execute();
                $stmt_null->close();
            } else {
                // Option 2: Use the standard query if capacity has a value
                $capacity_int = (int)$capacity; // Ensure it's an integer for binding
                $stmt->bind_param("ssi", $room_id, $room_name, $capacity_int);
                $execute_success = $stmt->execute();
                $stmt->close();
            }

            if ($execute_success) {
                $message = "เพิ่มข้อมูลห้องสำเร็จ!";
                // Redirect back to the main management page with a success message
                header("Location: admin_manage_rooms.php?message=" . urlencode($message));
                exit();
            } else {
                // Handle database execution error
                $error_message = isset($stmt_null) ? $stmt_null->error : $stmt->error;
                $message = "เกิดข้อผิดพลาดในการเพิ่ม: " . $error_message;
            }
        } else {
            // Handle prepared statement error
            $message = "เกิดข้อผิดพลาดในการเตรียมคำสั่งเพิ่ม: " . $conn->error;
        }
    } else {
        // Handle missing form data
        $message = "กรุณากรอกข้อมูลให้ครบถ้วน!";
    }
}
$conn->close(); // Close the database connection at the end of the script
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <title>เพิ่มห้องใหม่</title>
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
            background-color: #5cb85c;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }

        .button:hover {
            background-color: #4cae4c;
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
        <h2>เพิ่มห้องศึกษาใหม่</h2>
        <?php if (!empty($message)): ?>
            <div style="padding: 10px; background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; border-radius: 5px; margin-bottom: 15px;">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        <form action="admin_add_room.php" method="post" onsubmit="return confirm('คุณยืนยันที่จะเพิ่มห้องนี้ใช่หรือไม่?');">
            <div class="form-group">
                <label for="room_id">รหัสห้อง:</label>
                <input type="text" id="room_id" name="room_id" required>
            </div>
            <div class="form-group">
                <label for="room_name">ชื่อห้อง:</label>
                <input type="text" id="room_name" name="room_name" required>
            </div>
            <div class="form-group">
                <label for="capacity">ความจุ (คน) :</label>
                <input type="number" id="capacity" name="capacity" min="1" step="1">
            </div>
            <button type="submit" class="button">บันทึก</button>
        </form>
        <a href="admin_manage_rooms.php" class="back-link">ยกเลิกและกลับ</a>
    </div>
</body>

</html>