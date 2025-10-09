<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

include 'db_connect.php';

// Check if room_id and room_name are passed from the previous page
if (!isset($_GET['room_id']) || !isset($_GET['room_name'])) {
    header("Location: index.php");
    exit();
}

$room_id = $_GET['room_id'];
$room_name = $_GET['room_name'];
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get student_id from the member table using the user's email from the session
    $user_email = $_SESSION['user_email'];
    $sql_student_id = "SELECT StudentID FROM member WHERE Email = ?";
    $stmt_student_id = $conn->prepare($sql_student_id);

    if ($stmt_student_id === false) {
        $message = "Database error: Failed to prepare statement to find student ID. " . $conn->error;
    } else {
        $stmt_student_id->bind_param("s", $user_email);
        $stmt_student_id->execute();
        $result_student_id = $stmt_student_id->get_result();

        if ($result_student_id->num_rows > 0) {
            $row = $result_student_id->fetch_assoc();
            $student_id = $row['StudentID'];

            // Retrieve other booking details from the form
            $booking_date = isset($_POST['booking_date']) ? $_POST['booking_date'] : '';
            $booking_time_start = isset($_POST['booking_time']) ? $_POST['booking_time'] : '';
            $duration = isset($_POST['duration']) ? $_POST['duration'] : '';

            if (empty($booking_date) || empty($booking_time_start) || empty($duration)) {
                $message = "กรุณากรอกข้อมูลวันที่และเวลาให้ครบถ้วน";
            } else {
                // Convert booking date and time to a DateTime object
                $start_datetime = new DateTime($booking_date . ' ' . $booking_time_start);
                $end_datetime = clone $start_datetime;
                $end_datetime->modify("+$duration hours");

                // Check library opening hours
                $day_of_week = $start_datetime->format('N'); // 1 (Mon) to 7 (Sun)
                $is_weekday = ($day_of_week >= 1 && $day_of_week <= 5);
                $is_weekend = ($day_of_week >= 6 && $day_of_week <= 7);
                $open_time = $is_weekday ? '09:00:00' : '10:00:00';
                $close_time = $is_weekday ? '21:00:00' : '18:00:00';

                if ($start_datetime->format('H:i:s') < $open_time || $end_datetime->format('H:i:s') > $close_time) {
                    $message = "เวลาที่จองอยู่นอกเวลาทำการของห้องสมุด";
                } else {
                    // Check for existing reservations that overlap with the new booking
                    $sql_check_overlap = "SELECT * FROM reservations WHERE room_id = ? AND booking_date = ? AND (
                                        (booking_time < ? AND end_time > ?) OR
                                        (booking_time >= ? AND booking_time < ?)
                                    )";
                    $stmt_overlap = $conn->prepare($sql_check_overlap);

                    if ($stmt_overlap === false) {
                        $message = "Database error: Failed to prepare statement for overlap check. " . $conn->error;
                    } else {
                        $stmt_overlap->bind_param(
                            "ssssss",
                            $room_id,
                            $booking_date,
                            $end_datetime->format('H:i:s'),
                            $start_datetime->format('H:i:s'),
                            $start_datetime->format('H:i:s'),
                            $end_datetime->format('H:i:s')
                        );
                        $stmt_overlap->execute();
                        $result_overlap = $stmt_overlap->get_result();

                        if ($result_overlap->num_rows > 0) {
                            $message = "ห้องนี้ถูกจองในช่วงเวลาที่คุณเลือกแล้ว กรุณาเลือกเวลาอื่น";
                        } else {
                            // If no overlap, proceed with the booking
                            $sql_book = "INSERT INTO reservations (student_id, room_id, booking_date, booking_time, end_time) VALUES (?, ?, ?, ?, ?)";
                            $stmt_book = $conn->prepare($sql_book);

                            if ($stmt_book === false) {
                                $message = "Database error: Failed to prepare statement for booking. " . $conn->error;
                            } else {
                                $stmt_book->bind_param(
                                    "sssss",
                                    $student_id,
                                    $room_id,
                                    $booking_date,
                                    $start_datetime->format('H:i:s'),
                                    $end_datetime->format('H:i:s')
                                );

                                if ($stmt_book->execute()) {
                                    $message = "การจองสำเร็จ! กรุณาเช็คอินที่ห้องสมุด";
                                    header("Location: booking_success.php?room_name=" . urlencode($room_name) . "&date=" . $booking_date . "&time=" . urlencode($start_datetime->format('H:i')) . "&duration=" . $duration);
                                    exit();
                                } else {
                                    $message = "เกิดข้อผิดพลาดในการจอง: " . $stmt_book->error;
                                }
                                $stmt_book->close();
                            }
                        }
                        $stmt_overlap->close();
                    }
                }
            }
        } else {
            $message = "ไม่พบข้อมูลผู้ใช้ กรุณาเข้าสู่ระบบใหม่";
        }
        $stmt_student_id->close();
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จองห้อง: <?= htmlspecialchars($room_name) ?></title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }

        .booking-container {
            background-color: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 500px;
        }

        .booking-container h2 {
            text-align: center;
            color: #333;
            margin-bottom: 20px;
        }

        .booking-container h3 {
            text-align: center;
            color: #00796b;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #555;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 10px;
            box-sizing: border-box;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 16px;
        }

        .button-group {
            display: flex;
            justify-content: space-between;
            margin-top: 20px;
        }

        .button {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            font-size: 16px;
            text-align: center;
            transition: background-color 0.3s ease;
        }

        .confirm-button {
            background-color: #00796b;
            color: white;
        }

        .confirm-button:hover {
            background-color: #004d40;
        }

        .cancel-button {
            background-color: #e0e0e0;
            color: #333;
        }

        .cancel-button:hover {
            background-color: #bdbdbd;
        }

        .message {
            margin-top: 15px;
            padding: 10px;
            border-radius: 5px;
            text-align: center;
        }

        .message.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
    </style>
</head>

<body>
    <div class="booking-container">
        <h2>จองห้อง</h2>
        <h3>ห้อง: <?= htmlspecialchars($room_name) ?></h3>

        <?php if (!empty($message)): ?>
            <p class="message <?= strpos($message, 'สำเร็จ') !== false ? 'success' : 'error' ?>"><?= htmlspecialchars($message) ?></p>
        <?php endif; ?>

        <form action="book_room.php?room_id=<?= htmlspecialchars($room_id) ?>&room_name=<?= urlencode($room_name) ?>" method="post">
            <div class="form-group">
                <label for="booking_date">วันที่:</label>
                <input type="date" id="booking_date" name="booking_date" required>
            </div>
            <div class="form-group">
                <label for="booking_time">เวลาเริ่มต้น:</label>
                <input type="time" id="booking_time" name="booking_time" required>
            </div>
            <div class="form-group">
                <label for="duration">ระยะเวลา:</label>
                <select id="duration" name="duration" required>
                    <option value="1">1 ชั่วโมง</option>
                    <option value="2">2 ชั่วโมง</option>
                    <option value="3">3 ชั่วโมง</option>
                </select>
            </div>
            <div class="button-group">
                <button type="submit" class="button confirm-button">ยืนยันการจอง</button>
                <a href="index.php" class="button cancel-button">ยกเลิก</a>
            </div>
        </form>
    </div>
</body>

</html>