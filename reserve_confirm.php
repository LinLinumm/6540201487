<?php
session_start();

// ตรวจสอบว่าผู้ใช้ได้เข้าสู่ระบบแล้วหรือไม่
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

$servername = "localhost";
$username = "Project";
$password = "6540201487"; // ใส่รหัสผ่านของฐานข้อมูลของคุณ
$dbname = "project";

// สร้างการเชื่อมต่อ
$conn = new mysqli($servername, $username, $password, $dbname);

// ตรวจสอบการเชื่อมต่อ
if ($conn->connect_error) {
    die("การเชื่อมต่อล้มเหลว: " . $conn->connect_error);
}

// ตรวจสอบว่ามีการส่ง room_id มาจากหน้า search_rooms.php หรือไม่
if (isset($_GET['room_id'])) {
    $room_id = $_GET['room_id'];
    $sql_room = "SELECT room_id, room_name FROM study_rooms WHERE room_id = ?";
    $stmt_room = $conn->prepare($sql_room);
    $stmt_room->bind_param("i", $room_id);
    $stmt_room->execute();
    $result_room = $stmt_room->get_result();

    if ($result_room->num_rows > 0) {
        $room_info = $result_room->fetch_assoc();
    } else {
        header("Location: search_rooms_new.php"); // ถ้าไม่พบห้อง ให้กลับไปหน้าค้นหา
        exit();
    }
} elseif (isset($_POST['confirm_booking'])) {
    // เมื่อกดปุ่ม "ยืนยันการจอง"
    $email = $_SESSION['user_email'];
    $room_id = $_POST['room_id'];
    $booking_date = $_POST['booking_date'];
    $start_time = $_POST['start_time'];
    $duration = $_POST['duration'];

    // คำนวณเวลาสิ้นสุดการจอง (end_time)
    $end_time = date('H:i:s', strtotime("+$duration hours", strtotime($start_time)));

    // บันทึกการจองลงในฐานข้อมูล
    // NOTE: คุณอาจต้องเพิ่มคอลัมน์ 'end_time' ในตาราง 'reservations' ของคุณด้วย
    $sql_insert = "INSERT INTO reservations (Email, room_id, checkin_date, checkin_time, checkout_time, cancel_status,booking_date,	booking_time) VALUES (?, ?, ?, ?, ?, 'Active',CURDATE(), CURTIME())";
    $stmt_insert = $conn->prepare($sql_insert);
    $stmt_insert->bind_param("sisss", $email, $room_id, $booking_date, $start_time, $end_time,);

    if ($stmt_insert->execute()) {
        header("Location: search_rooms_new.php?booked=true"); // กลับไปหน้าค้นหา
        exit();
    } else {
        echo "เกิดข้อผิดพลาดในการจอง: " . $conn->error;
    }
} else {
    header("Location: search_rooms_new.php"); // ถ้าไม่มีข้อมูลใดๆ ส่งมา ให้กลับไปหน้าค้นหา
    exit();
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ยืนยันการจอง</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }

        .confirm-card {
            background-color: #fff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            width: 400px;
            padding: 20px;
            text-align: center;
        }

        .confirm-card img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .confirm-card h2 {
            margin: 0;
        }

        .confirm-card p {
            margin: 5px 0 20px;
        }

        .confirm-card .buttons {
            display: flex;
            justify-content: space-around;
        }

        .confirm-card .buttons button {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1em;
        }

        .confirm-card .buttons .btn-reserve {
            background-color: #5cb85c;
            color: #fff;
        }

        .confirm-card .buttons .btn-back {
            background-color: #6c757d;
            color: #fff;
        }
    </style>
</head>

<body>
    <div class="confirm-card">
        <img src='images/<?= strtolower($room_info['room_name']) ?>.jpg' alt='ห้อง <?= $room_info['room_name'] ?>'>
        <h2>ชื่อห้อง: <?= htmlspecialchars($room_info['room_name']) ?></h2>
        <p>หมายเลขห้อง: <?= htmlspecialchars($room_info['room_id']) ?></p>
        <form action="reserve_confirm.php" method="POST">
            <input type="hidden" name="room_id" value="<?= htmlspecialchars($room_info['room_id']) ?>">

            <label for="booking_date">วันที่:</label>
            <input type="date" id="booking_date" name="booking_date" required>

            <label for="start_time">เวลาเริ่มต้น:</label>
            <input type="time" id="start_time" name="start_time" required>

            <label for="duration">ระยะเวลา (ชั่วโมง):</label>
            <select id="duration" name="duration" required>
                <option value="1">1 ชั่วโมง</option>
                <option value="2">2 ชั่วโมง</option>
                <option value="3">3 ชั่วโมง</option>
            </select>

            <div class="buttons">
                <button type="submit" name="confirm_booking" class="btn-reserve">ยืนยันการจอง</button>
                <button type="button" onclick="window.history.back();" class="btn-back">ย้อนกลับ</button>
            </div>
        </form>
    </div>
</body>

</html>