<?php
include 'db_connect.php';

header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

if (isset($_GET['reservation_id'])) {
    $reservation_id = $_GET['reservation_id'];

    $sql = "SELECT r.*, m.Name as student_name FROM reservations r LEFT JOIN member m ON r.student_id = m.StudentID WHERE r.reservation_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $reservation_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();

        $start_time = new DateTime($row['booking_date'] . ' ' . $row['booking_time']);
        $end_time = clone $start_time;
        $end_time->modify("+" . $row['duration'] . " hours");

        $response['success'] = true;
        $response['student_name'] = htmlspecialchars($row['student_name']);
        $response['booking_date'] = htmlspecialchars($row['booking_date']);
        $response['booking_time'] = htmlspecialchars($row['booking_time']);
        $response['end_time'] = htmlspecialchars($end_time->format('H:i:s'));
    } else {
        $response['message'] = "ไม่พบข้อมูลการจอง";
    }

    $stmt->close();
} else {
    $response['message'] = "ไม่พบ ID การจอง";
}

$conn->close();
echo json_encode($response);
