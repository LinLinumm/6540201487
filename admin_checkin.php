<?php
session_start();
// ตรวจสอบว่าผู้ใช้เป็น Admin หรือไม่
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// ⬅️ NEW: ตั้งค่า Time Zone ให้ถูกต้อง
date_default_timezone_set('Asia/Bangkok');

include 'db_connect.php';

$admin_name = 'Admin';
if (isset($_SESSION['user_email'])) {
    $email = $_SESSION['user_email'];
    $sql = "SELECT first_name, last_name FROM librarystaff WHERE Email = ?";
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
$reservation_found = null;
$error_message = "";
$success_message = "";
$successful_checkins = 0;
$success_student_ids = [];

// 🟢 NEW: ตัวแปรสำหรับเก็บรายละเอียดการเช็คอินที่สำเร็จ เพื่อแสดงผลลัพธ์และนับถอยหลัง
$checkin_success_details = null;

// Handle search form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['search_query'])) {
    $search_query = $_POST['search_query'];
    if (!empty($search_query)) {
        // ✅ แก้ไข: เพิ่มเงื่อนไข r.cancel_status = 'Active' เพื่อดึงเฉพาะการจองที่ยังไม่เสร็จสิ้น/ยกเลิก
        $sql = "SELECT
                    r.reservation_id,
                    r.room_id AS rid,
                    r.booking_date,
                    r.booking_time,
                    r.checkout_time,
                    r.cancel_status AS status, 
                    r.Email AS member_email,   
                    m.student_id,              
                    sr.room_name,
                    sr.capacity,
                    m.name_prefix,
                    m.first_name,
                    m.last_name,
                    r.checkin_time,
                    r.checkin_date,
                    r.checkin_completed_at, -- ⭐ ADDED: ดึงสถานะการเช็คอินที่สมบูรณ์มาแสดง
                    (SELECT COUNT(rb.reservation_id) FROM roombookings rb WHERE rb.reservation_id = r.reservation_id) AS checked_in_count
                FROM
                    reservations r
                JOIN
                    study_rooms sr ON r.room_id = sr.room_id
                JOIN
                    member m ON r.Email = m.Email 
                WHERE
                    r.cancel_status = 'Active' AND  -- ⭐ เพิ่มเงื่อนไขนี้
                    (r.reservation_id = ? OR m.student_id = ? OR sr.room_id = ? OR sr.room_name LIKE ?) 
                ORDER BY r.booking_date DESC, r.booking_time DESC
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $search_room_like = "%" . $search_query . "%";
            // 4 พารามิเตอร์: รหัสการจอง, รหัสนิสิต, หมายเลขห้อง, ชื่อห้อง LIKE
            $stmt->bind_param("ssss", $search_query, $search_query, $search_query, $search_room_like);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $reservation_found = $result->fetch_assoc();
                $reservation_found['user_name'] = $reservation_found['name_prefix'] . $reservation_found['first_name'] . ' ' . $reservation_found['last_name'];

                // ⭐ แก้ไข: ปรับปรุงตรรกะการแสดงผลวันที่/เวลาจอง
                $booking_date_raw = $reservation_found['booking_date'];
                $booking_time_raw = $reservation_found['booking_time'];
                $checkin_date_raw = $reservation_found['checkin_date'];
                $checkin_time_raw = $reservation_found['checkin_time'];

                if ($booking_date_raw == '0000-00-00' && $booking_time_raw == '00:00:00') {
                    // ถ้าวันที่/เวลาจองว่างทั้งคู่ (ไม่มีการจองล่วงหน้า)
                    if ($checkin_date_raw != '0000-00-00' && $checkin_time_raw != '00:00:00') {
                        // ใช้ วันที่/เวลาเช็คอิน แทน พร้อมป้ายใหม่
                        $reservation_found['display_booking_info'] = htmlspecialchars($checkin_date_raw) . " / " . htmlspecialchars($checkin_time_raw) . " น. <span style='color: orange; font-weight: bold;'>(บันทึกการเริ่มต้นใช้งานในระบบ)</span>";
                    } else {
                        // ถ้าไม่มีข้อมูลเช็คอินด้วย ให้แสดงข้อความ 0000-00-00 ตามเดิม
                        $reservation_found['display_booking_info'] = "<span style='color: red;'>0000-00-00 / 00:00:00 น. (ข้อมูลไม่สมบูรณ์)</span>";
                    }
                } else {
                    // ถ้ามีข้อมูลวันที่/เวลาจอง ให้แสดงตามปกติ
                    $reservation_found['display_booking_info'] = htmlspecialchars($booking_date_raw) . " / " . htmlspecialchars($booking_time_raw) . " น. <span style='color: blue; font-weight: bold;'>(วันที่/เวลาที่จอง)</span>";
                }
                // ⭐ END FIX

            } else {
                $error_message = "ไม่พบการจองที่ตรงกับข้อมูลที่ค้นหา **หรือ** การจองนั้นสิ้นสุด/ถูกยกเลิกไปแล้ว (กรุณาค้นหาเฉพาะการจองที่รอเช็คอินหรือกำลังใช้งาน)";
            }
            $stmt->close();
        } else {
            $error_message = "ข้อผิดพลาดในการเตรียมคำสั่งค้นหา: " . $conn->error;
        }
    } else {
        $error_message = "กรุณากรอกข้อมูลที่ต้องการค้นหา";
    }
}

// Handle checkin form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['checkin_submit'])) {
    $reservation_id = (int)$_POST['reservation_id'];
    $room_id = (int)$_POST['room_id'];
    $capacity = (int)$_POST['capacity']; // ⭐ NEW: ดึงค่า capacity จากฟอร์ม
    $student_ids = $_POST['student_ids'];

    $valid_student_ids = array_filter($student_ids); // กรองค่าว่างออก
    $unique_student_ids = array_unique($valid_student_ids); // กรองค่าซ้ำออก

    // ⭐ NEW VALIDATION 1: ต้องกรอกรหัสนิสิตให้ครบตามจำนวนความจุ
    if (count($valid_student_ids) != $capacity) {
        $error_message = "ต้องกรอกรหัสนิสิตให้ครบจำนวน " . $capacity . " คน ตามความจุของห้อง (กรอกมาแล้ว " . count($valid_student_ids) . " คน)";
    }
    // ⭐ NEW VALIDATION 2: ตรวจสอบว่ามีการส่งรหัสนิสิตซ้ำกันมาหรือไม่
    elseif (count($valid_student_ids) != count($unique_student_ids)) {
        $error_message = "มีรหัสนิสิตซ้ำกันในกลุ่มผู้เช็คอิน กรุณาตรวจสอบอีกครั้ง";
    } else {
        // 2. ตรวจสอบสถานะการจองอีกครั้ง
        // ✅ MODIFIED SQL: เพิ่มการนับ roombookings เพื่อเช็คสถานะการเช็คอินที่แม่นยำขึ้น
        $sql_check_status = "SELECT 
                                r.Email, cancel_status AS status, booking_date, booking_time, checkout_time, checkin_date,
                                (SELECT COUNT(rb.reservation_id) FROM roombookings rb WHERE rb.reservation_id = r.reservation_id) AS checked_in_count
                            FROM reservations r WHERE r.reservation_id = ?";
        $stmt_status = $conn->prepare($sql_check_status);
        $stmt_status->bind_param("i", $reservation_id);
        $stmt_status->execute();
        $result_status = $stmt_status->get_result();
        $current_reservation = $result_status->fetch_assoc();
        $stmt_status->close();

        // ⬅️ MODIFIED LOGIC: ต้องเป็น 'Active' และยังไม่มีข้อมูลใน roombookings (checked_in_count == 0) เท่านั้นถึงจะเช็คอินได้
        if ($current_reservation && $current_reservation['status'] == 'Active' && $current_reservation['checked_in_count'] == 0) {

            $max_capacity = $capacity;

            // ใช้ $unique_student_ids สำหรับการวนลูป
            $failed_checkins = [];
            foreach ($unique_student_ids as $sid) {
                // 3. ตรวจสอบว่ารหัสนิสิตเป็นสมาชิกหรือไม่ และสามารถเช็คอินได้หรือไม่ (ไม่ได้อยู่ในห้องอื่น)
                $sql_member_check = "SELECT
                                        m.Email,
                                        (SELECT COUNT(reservation_id) FROM roombookings WHERE student_id = ?) AS is_in_room
                                    FROM
                                        member m
                                    WHERE
                                        m.student_id = ?";
                $stmt_member = $conn->prepare($sql_member_check);
                $stmt_member->bind_param("ss", $sid, $sid);
                $stmt_member->execute();
                $result_member = $stmt_member->get_result();

                if ($result_member->num_rows > 0) {
                    $member_row = $result_member->fetch_assoc();
                    if ($member_row['is_in_room'] == 0) {
                        // 4. บันทึกการเช็คอินลงในตาราง roombookings (สำหรับนิสิตแต่ละคน)
                        $usage_time_only = date("H:i:s");
                        $usage_date_only = date("Y-m-d");

                        $sql_booking = "INSERT INTO roombookings (student_id, usage_time, usage_date, reservation_id, Email, room_id)
                                        VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt_booking = $conn->prepare($sql_booking);
                        if ($stmt_booking) {
                            // ❗ NOTE: ใช้ Email ของนิสิตแต่ละคนในการ insert (ซึ่งถูก fetch มาจาก $member_row['Email'])
                            $stmt_booking->bind_param("sssisi", $sid, $usage_time_only, $usage_date_only, $reservation_id, $member_row['Email'], $room_id);
                            if ($stmt_booking->execute()) {
                                $successful_checkins++;
                                $success_student_ids[] = $sid;
                            } else {
                                $failed_checkins[] = "ไม่สามารถบันทึกการใช้งานของ $sid ได้: " . $stmt_booking->error;
                            }
                            $stmt_booking->close();
                        } else {
                            $failed_checkins[] = "ข้อผิดพลาดในการเตรียมคำสั่งบันทึกการใช้งาน: " . $conn->error;
                        }
                    } else {
                        $failed_checkins[] = "รหัสนิสิต $sid กำลังใช้งานห้องอื่นอยู่";
                    }
                } else {
                    $failed_checkins[] = "ไม่พบรหัสนิสิต $sid ในระบบสมาชิก";
                }
                $stmt_member->close();

                // ตรวจสอบว่าเช็คอินเต็มจำนวนที่นั่งแล้วหรือไม่ (ตามหลักการแล้วจะไม่จำเป็นเพราะตรวจสอบจำนวนก่อนวนลูปแล้ว)
                if ($successful_checkins >= $max_capacity) {
                    break; // ออกจากลูปถ้าเช็คอินเต็มแล้ว
                }
            }

            // 5. อัปเดตสถานะการจองหลัก (reservations)
            if ($successful_checkins > 0) {
                $checkin_time_only = date("H:i:s"); // เก็บแค่เวลาเพื่อแสดงผล
                $checkin_date_only = date("Y-m-d"); // เก็บแค่วันที่
                // ⭐ NEW: Full timestamp เพื่ออัปเดตสถานะการเช็คอินที่สมบูรณ์ (เชื่อมโยงกับ index.php)
                $checkin_completed_at = date("Y-m-d H:i:s");

                // ❗ MODIFIED SQL: เพิ่มการอัปเดต checkin_completed_at
                $sql_update_res = "UPDATE reservations SET checkin_date = ?, checkin_time = ?, checkin_completed_at = ? WHERE reservation_id = ?";
                $stmt_update_res = $conn->prepare($sql_update_res);
                $stmt_update_res->bind_param("sssi", $checkin_date_only, $checkin_time_only, $checkin_completed_at, $reservation_id);
                if ($stmt_update_res->execute()) {

                    // 🟢 NEW: Fetch details for countdown display
                    $sql_fetch_success = "SELECT 
                                            r.reservation_id, r.checkout_time, r.checkin_date, r.checkin_time, r.Email,
                                            r.checkin_completed_at, -- ⭐ ADDED: เพิ่ม checkin_completed_at เข้ามาในการดึงข้อมูล
                                            sr.room_name, sr.capacity, 
                                            m.name_prefix, m.first_name, m.last_name
                                        FROM reservations r 
                                        JOIN study_rooms sr ON r.room_id = sr.room_id
                                        JOIN member m ON r.Email = m.Email 
                                        WHERE r.reservation_id = ?";
                    $stmt_fetch_success = $conn->prepare($sql_fetch_success);
                    $stmt_fetch_success->bind_param("i", $reservation_id);
                    $stmt_fetch_success->execute();
                    $checkin_success_details = $stmt_fetch_success->get_result()->fetch_assoc();
                    $stmt_fetch_success->close();

                    if ($checkin_success_details) {
                        // เตรียมข้อมูลสำหรับแสดงผล
                        $checkin_success_details['full_name'] = $checkin_success_details['name_prefix'] . $checkin_success_details['first_name'] . ' ' . $checkin_success_details['last_name'];
                        $checkin_success_details['checked_in_students'] = $success_student_ids;
                        // ❗ ใช้ checkout_time จากการจอง (ไม่ได้มี checkout_date)
                        // ต้องใช้ checkout_time ร่วมกับวันที่ปัจจุบัน (หรือวันที่ checkin)
                        $checkout_date = $checkin_success_details['checkin_date'];
                        $checkin_success_details['checkout_datetime_str'] = $checkout_date . ' ' . $checkin_success_details['checkout_time'];
                    }


                    $success_message = "เช็คอินสำเร็จ! จำนวน $successful_checkins คน";
                    if (!empty($failed_checkins)) {
                        $success_message .= ". แต่มีข้อผิดพลาดบางส่วน: " . implode(", ", $failed_checkins);
                    }
                } else {
                    $error_message = "เช็คอินสำเร็จ แต่ไม่สามารถอัปเดตสถานะการจองหลักได้: " . $stmt_update_res->error;
                }
                $stmt_update_res->close();
            } else {
                // กรณีที่กรอกครบ แต่มีปัญหาในการเช็คอินทุกคน (เช่น ทุกคนอยู่ในห้องอื่น)
                $error_message = "ไม่สามารถเช็คอินได้เลย: " . implode(", ", $failed_checkins);
            }
        } else {
            $error_message = "สถานะการจองไม่ถูกต้อง (การจองนี้ **ทำการเช็คอินไปแล้ว**, เช็คเอาท์แล้ว, หรือถูกยกเลิก)";
        }
    }
}

// Handle checkout action
if (isset($_GET['checkout_id'])) {
    $reservation_id = (int)$_GET['checkout_id'];

    // 1. ดึงข้อมูลการจอง
    $sql_res = "SELECT 
                    room_id, cancel_status AS status, checkin_date,
                    (SELECT COUNT(rb.reservation_id) FROM roombookings rb WHERE rb.reservation_id = r.reservation_id) AS checked_in_count
                FROM reservations r WHERE r.reservation_id = ?";
    $stmt_res = $conn->prepare($sql_res);
    $stmt_res->bind_param("i", $reservation_id);
    $stmt_res->execute();
    $result_res = $stmt_res->get_result();
    $reservation = $result_res->fetch_assoc();
    $stmt_res->close();

    // ⬅️ MODIFIED LOGIC: ต้องเป็น 'Active' และมีข้อมูลใน roombookings (checked_in_count > 0) ถึงจะเช็คเอาท์ได้
    if ($reservation && $reservation['status'] === 'Active' && $reservation['checked_in_count'] > 0) {
        $checkout_time_only = date("H:i:s"); // เวลาเช็คเอาท์
        $room_id = $reservation['room_id'];

        // 2. ลบข้อมูลจาก roombookings (ผู้ใช้ทุกคนที่เช็คอินในห้องนี้)
        $sql_delete_bookings = "DELETE FROM roombookings WHERE reservation_id = ?";
        $stmt_delete = $conn->prepare($sql_delete_bookings);
        $stmt_delete->bind_param("i", $reservation_id);
        $stmt_delete->execute();
        $stmt_delete->close();

        // 3. อัปเดตสถานะการจองหลักเป็น 'Cancelled'
        // ใช้ 'Cancelled' เพื่อหมายถึง 'เสร็จสิ้น/ยกเลิก' ตาม enum ในฐานข้อมูล
        // ❗ NOTE: ในการเช็คเอาท์ ควรบันทึก checkout_time ที่เป็นเวลาปัจจุบัน (ไม่ใช่เวลาที่จองไว้)
        $sql_update_res = "UPDATE reservations SET cancel_status = 'Cancelled', checkout_time = ? WHERE reservation_id = ?";
        $stmt_update_res = $conn->prepare($sql_update_res);
        $stmt_update_res->bind_param("si", $checkout_time_only, $reservation_id);

        if ($stmt_update_res->execute()) {
            $success_message = "เช็คเอาท์สำเร็จสำหรับรหัสการจอง: " . $reservation_id;
        } else {
            $error_message = "เกิดข้อผิดพลาดในการอัปเดตสถานะการเช็คเอาท์: " . $stmt_update_res->error;
        }
        $stmt_update_res->close();
    } else {
        $error_message = "ไม่พบการจองที่กำลังใช้งาน หรือสถานะไม่ถูกต้องสำหรับเช็คเอาท์ (อาจยังไม่ได้เช็คอิน)";
    }
}

$conn->close();

// ✅ NEW STATUS VARIABLES BASED ON roombookings COUNT
$is_checked_in = ($reservation_found && $reservation_found['status'] === 'Active' && isset($reservation_found['checked_in_count']) && $reservation_found['checked_in_count'] > 0);
$is_reserved_not_checked_in = ($reservation_found && $reservation_found['status'] === 'Active' && isset($reservation_found['checked_in_count']) && $reservation_found['checked_in_count'] == 0);
$is_cancelled = ($reservation_found && $reservation_found['status'] === 'Cancelled'); // ใช้สถานะ Cancelled ใน DB
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ระบบเช็คอิน/เช็คเอาท์ - Admin</title>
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

        /* สไตล์เฉพาะที่อาจจำเป็นสำหรับ admin_checkin.php */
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

        .info-card {
            background-color: #e3f2fd;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
            border-left: 5px solid #1e88e5;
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

        /* สไตล์สำหรับส่วนเช็คอินโดยเฉพาะ */
        .search-form,
        .checkin-details {
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .search-form {
            background-color: #f9f9f9;
        }

        .checkin-details {
            background-color: #e8f5e9;
            border-left: 5px solid #4caf50;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }

        .form-group input[type="text"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
        }

        .checkin-button {
            background-color: #1e88e5;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            transition: background-color 0.3s;
        }

        .checkin-button:hover {
            background-color: #1565c0;
        }

        .checkout-button {
            background-color: #ff9800;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 16px;
            transition: background-color 0.3s;
            text-decoration: none;
            display: inline-block;
        }

        .checkout-button:hover {
            background-color: #f57c00;
        }

        /* 🟢 NEW: สไตล์สำหรับกล่องแสดงผลสำเร็จและการนับถอยหลัง */
        .checkin-success-box {
            background-color: #e8f5e9;
            border: 2px solid #4caf50;
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
            margin-bottom: 20px;
        }

        .checkin-success-box h3 {
            color: #2e7d32;
            margin-top: 0;
            font-size: 1.5em;
        }

        .checkin-info p {
            margin: 5px 0;
        }

        .countdown-timer-display {
            font-size: 1.8em;
            font-weight: bold;
            color: #d84315;
            margin-top: 15px;
            padding: 10px;
            background-color: #ffedb7;
            /* Light yellow/orange for attention */
            border-radius: 5px;
            border: 1px dashed #ff9800;
        }
    </style>
</head>

<body>
    <div class="header">
        <h1><i class="fas fa-sign-in-alt"></i> ระบบเช็คอิน/เช็คเอาท์</h1>
        <div class="user-info">
            ยินดีต้อนรับ, <?= htmlspecialchars($admin_name) ?>
        </div>
        <div class="menu">
            <i class="fas fa-bars hamburger-icon" onclick="toggleMenu()"></i>
            <ul class="menu-links" id="menu-links">
                <li><a href="admin_dashboard.php"><i class="fas fa-home"></i> หน้าหลัก</a></li>
                <li><a href="admin_checkin.php" class="active"><i class="fas fa-sign-in-alt"></i> เช็คอิน</a></li>
                <li><a href="admin_check_rooms.php"><i class="fas fa-door-open"></i> สถานะห้อง</a></li>
                <li><a href="admin_room_reports.php"><i class="fas fa-chart-line"></i> รายงาน</a></li>
                <li><a href="admin_manage_rooms.php"><i class="fas fa-tasks"></i> จัดการห้อง</a></li>
                <li><a href="admin_opening_hours.php"><i class="fas fa-clock"></i> เวลาทำการ</a></li>
                <li class="logout"><a href="logout.php"><i class="fas fa-sign-out-alt"></i> ออกจากระบบ</a></li>
            </ul>
        </div>
    </div>
    <div class="container">

        <h2 style="border-bottom: 2px solid #1e88e5; padding-bottom: 10px; color: #1e88e5;"><i class="fas fa-search"></i> ค้นหาการจอง/เช็คอิน</h2>
        <?php
        // Display messages
        if ($error_message) {
            echo '<div class="message error">' . htmlspecialchars($error_message) . '</div>';
        }

        // 🟢 NEW BLOCK: แสดงผลการเช็คอินที่สำเร็จพร้อมตัวนับถอยหลัง
        if ($checkin_success_details) {
            $checkout_timestamp = strtotime($checkin_success_details['checkout_datetime_str']) * 1000;
        ?>
            <div class="checkin-success-box">
                <h3><i class="fas fa-clipboard-check"></i> <?= htmlspecialchars($success_message) ?></h3>
                <div class="checkin-info">
                    <p><strong>ห้อง:</strong> <?= htmlspecialchars($checkin_success_details['room_name']) ?> (ความจุ <?= htmlspecialchars($checkin_success_details['capacity']) ?> คน)</p>
                    <p><strong>ผู้จองหลัก:</strong> <?= htmlspecialchars($checkin_success_details['full_name']) ?></p>
                    <p><strong>เวลาเช็คอิน (จริง):</strong> <?= htmlspecialchars($checkin_success_details['checkin_date']) ?> <?= htmlspecialchars($checkin_success_details['checkin_time']) ?> น.</p>
                    <p><strong>เวลาสิ้นสุด (ตามการจอง):</strong> <?= (new DateTime($checkin_success_details['checkout_datetime_str']))->format('H:i') ?> น. (<?= (new DateTime($checkin_success_details['checkout_datetime_str']))->format('Y-m-d') ?>)</p>
                    <p>
                        <strong>รหัสนิสิตที่เช็คอิน:</strong>
                        <span style="font-size: 0.9em;"><?= implode(', ', array_map('htmlspecialchars', $checkin_success_details['checked_in_students'])) ?></span>
                    </p>
                </div>

                <div class="countdown-timer-display" id="countdown-timer-success" data-timestamp="<?= $checkout_timestamp ?>">
                    กำลังเริ่มนับถอยหลัง...
                </div>

                <a href="admin_checkin.php?checkout_id=<?= htmlspecialchars($checkin_success_details['reservation_id']) ?>" class="checkout-button" style="margin-top: 15px;" onclick="return confirm('ยืนยันการเช็คเอาท์การจอง ID: <?= htmlspecialchars($checkin_success_details['reservation_id']) ?>?');">
                    <i class="fas fa-sign-out-alt"></i> บันทึกการเช็คเอาท์
                </a>
                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        startCountdown('countdown-timer-success');
                    });
                </script>
            </div>
        <?php
        } else {
            // แสดงข้อความสำเร็จทั่วไป หากไม่มีรายละเอียดการเช็คอินที่สมบูรณ์ (เช่น เช็คเอาท์สำเร็จ)
            if ($success_message) {
                echo '<div class="message success">' . htmlspecialchars($success_message) . '</div>';
            }
        }
        ?>
        <div class="search-form info-card">
            <form method="POST" action="admin_checkin.php">
                <div class="form-group" style="display: flex; gap: 10px; align-items: center;">
                    <label for="search_query" style="flex-shrink: 0;">รหัสการจอง/รหัสนิสิต/ชื่อห้อง/หมายเลขห้อง:</label>
                    <input type="text" name="search_query" id="search_query" placeholder="ระบุข้อมูลที่ต้องการค้นหา" required style="flex-grow: 1;">
                    <button type="submit" name="search_submit" class="checkin-button" style="flex-shrink: 0;">ค้นหา</button>
                </div>
            </form>
        </div>

        <?php if ($is_reserved_not_checked_in): ?>
            <h2 style="border-bottom: 2px solid #1e88e5; padding-bottom: 10px; color: #1e88e5;"><i class="fas fa-info-circle"></i> รายละเอียดการจองที่พบ (รอเช็คอิน)</h2>
            <div class="checkin-details">
                <p><strong>รหัสการจอง:</strong> <?= htmlspecialchars($reservation_found['reservation_id']) ?></p>
                <p><strong>ห้อง:</strong> <?= htmlspecialchars($reservation_found['room_name']) ?></p>
                <p><strong>ผู้จอง:</strong> <?= htmlspecialchars($reservation_found['user_name']) ?> (<?= htmlspecialchars($reservation_found['member_email']) ?>)</p>
                <p><strong>วันที่/เวลาจอง:</strong> <?= $reservation_found['display_booking_info'] ?></p>
                <p><strong>เวลาสิ้นสุด:</strong> <?= htmlspecialchars($reservation_found['checkout_time']) ?> น.</p>
                <p><strong>สถานะ:</strong> <span style="color: blue;">รอเช็คอิน</span></p>
                <p><strong>ความจุ:</strong> <?= htmlspecialchars($reservation_found['capacity']) ?> คน (รวมผู้จอง)</p>

                <hr style="margin: 15px 0;">

                <form method="POST" action="admin_checkin.php">
                    <input type="hidden" name="reservation_id" value="<?= htmlspecialchars($reservation_found['reservation_id']) ?>">
                    <input type="hidden" name="room_id" value="<?= htmlspecialchars($reservation_found['rid']) ?>">
                    <input type="hidden" name="capacity" value="<?= htmlspecialchars($reservation_found['capacity']) ?>"> <?php for ($i = 0; $i < $reservation_found['capacity']; $i++): ?>
                        <div class="form-group">
                            <label for="student_id_<?= $i ?>">รหัสนิสิตคนที่ <?= $i + 1 ?>:</label>
                            <input type="text" name="student_ids[]" id="student_id_<?= $i ?>" placeholder="รหัสนิสิต" required value="<?= $i == 0 ? htmlspecialchars($reservation_found['student_id']) : '' ?>">
                        </div>
                    <?php endfor; ?>
                    <button type="submit" name="checkin_submit" class="checkin-button">บันทึกการเช็คอิน</button>
                </form>
            </div>
        <?php elseif ($is_checked_in): ?>
            <h2 style="border-bottom: 2px solid #4caf50; padding-bottom: 10px; color: #4caf50;"><i class="fas fa-check-circle"></i> รายละเอียดการจองที่พบ (เช็คอินสำเร็จแล้ว)</h2>
            <div class="checkin-details" style="background-color: #e8f5e9; border-left: 5px solid #4caf50;">
                <?php
                // 🟢 NEW: เตรียมข้อมูลสำหรับตัวนับถอยหลังสำหรับห้องที่กำลังใช้งานอยู่
                // ต้องใช้ checkin_date (วันที่เริ่มใช้) ร่วมกับ checkout_time (เวลาที่จอง) เพื่อสร้าง DateTime ที่สมบูรณ์
                $checkout_datetime_str = $reservation_found['checkin_date'] . ' ' . $reservation_found['checkout_time'];
                $checkout_timestamp = strtotime($checkout_datetime_str) * 1000;
                $countdown_id = 'countdown-timer-search-' . htmlspecialchars($reservation_found['reservation_id']);
                ?>
                <p><strong>รหัสการจอง:</strong> <?= htmlspecialchars($reservation_found['reservation_id']) ?></p>
                <p><strong>ห้อง:</strong> <?= htmlspecialchars($reservation_found['room_name']) ?></p>
                <p><strong>ผู้จอง:</strong> <?= htmlspecialchars($reservation_found['user_name']) ?> (<?= htmlspecialchars($reservation_found['member_email']) ?>)</p>
                <p><strong>วันที่/เวลาที่จอง:</strong> <?= $reservation_found['display_booking_info'] ?></p>
                <p>
                    <strong>เวลาเริ่มต้น (เช็คอิน):</strong>
                    <?= htmlspecialchars($reservation_found['checkin_date']) ?> เวลา <?= htmlspecialchars($reservation_found['checkin_time']) ?> น.
                </p>
                <p><strong>เวลาสิ้นสุด (จองไว้):</strong> <?= htmlspecialchars($reservation_found['checkout_time']) ?> น.</p>
                <p><strong>สถานะ:</strong> <span style="color: #4caf50; font-weight: bold;">ทำการเช็คอินสำเร็จแล้ว</span></p>

                <div class="countdown-timer-display" id="<?= $countdown_id ?>" data-timestamp="<?= $checkout_timestamp ?>">
                    กำลังเริ่มนับถอยหลัง...
                </div>

                <hr style="margin: 15px 0;">

                <a href="admin_checkin.php?checkout_id=<?= htmlspecialchars($reservation_found['reservation_id']) ?>" class="checkout-button" onclick="return confirm('ยืนยันการเช็คเอาท์การจอง ID: <?= htmlspecialchars($reservation_found['reservation_id']) ?>?');">บันทึกการเช็คเอาท์</a>

                <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        startCountdown('<?= $countdown_id ?>');
                    });
                </script>
            </div>
        <?php elseif ($is_cancelled): ?>
            <div class="message error">
                <i class="fas fa-times-circle"></i> **การจองนี้ถูกยกเลิก/เสร็จสิ้นแล้ว**
            </div>
        <?php elseif ($reservation_found): ?>
            <div class="message success">
                <i class="fas fa-check-circle"></i> **การจองนี้เสร็จสิ้น/ถูกยกเลิกแล้ว** (เวลาสิ้นสุด: <?= htmlspecialchars($reservation_found['checkout_time']) ?> น.)
            </div>
        <?php endif; ?>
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

        // 🟢 NEW: JavaScript Function สำหรับนับถอยหลัง (ใช้ซ้ำได้ทั้งหน้า)
        function startCountdown(elementId) {
            const countdownElement = document.getElementById(elementId);
            if (!countdownElement) return;

            const checkoutTimestamp = parseInt(countdownElement.getAttribute('data-timestamp'));

            if (checkoutTimestamp > 0) {
                const countdownInterval = setInterval(function() {
                    const now = new Date().getTime();
                    let timeLeft = checkoutTimestamp - now;

                    if (timeLeft <= 0) {
                        clearInterval(countdownInterval);
                        countdownElement.innerHTML = "<i class=\"fas fa-exclamation-circle\"></i> หมดเวลาการใช้ห้อง";
                        countdownElement.style.backgroundColor = '#f8d7da';
                        countdownElement.style.color = '#c62828';
                    } else {
                        const msInHour = 1000 * 60 * 60;
                        const msInMinute = 1000 * 60;
                        const msInSecond = 1000;

                        const hours = Math.floor(timeLeft / msInHour);
                        const minutes = Math.floor((timeLeft % msInHour) / msInMinute);
                        const seconds = Math.floor((timeLeft % msInMinute) / msInSecond);

                        // แสดงผล
                        countdownElement.innerHTML = `<i class="fas fa-hourglass-half"></i> เหลือเวลา: ${hours} ชม. ${minutes} น. ${seconds} วินาที`;
                    }
                }, 1000);
            }
        }
        // สิ้นสุดฟังก์ชันนับถอยหลัง

        // ❗ NOTE: ไม่ต้องเรียกฟังก์ชันที่นี่ เพราะมีการเรียกใช้ในบล็อก PHP แล้ว (document.addEventListener('DOMContentLoaded', ...)
    </script>
</body>

</html>