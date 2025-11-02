<?php
session_start();
// ตรวจสอบว่าผู้ใช้เป็น Admin หรือไม่
if (!isset($_SESSION['user_type']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// ⬅️ NEW: ตั้งค่า Time Zone ให้ถูกต้อง
date_default_timezone_set('Asia/Bangkok');

// ตรวจสอบว่าไฟล์ db_connect.php มีอยู่จริง
if (!file_exists('db_connect.php')) {
    // หากไม่มีไฟล์ db_connect.php ให้ทำการเชื่อมต่อฐานข้อมูลโดยตรง (ตามตัวอย่างที่มักใช้)
    $servername = "localhost";
    $username = "Project";
    $password = "6540201487";
    $dbname = "project";
    // ✅ ถูกต้องตามฐานข้อมูล: $conn = new mysqli()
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
    // ✅ ถูกต้องตามฐานข้อมูล: ตาราง librarystaff, คอลัมน์ first_name, last_name, Email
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
$successful_checkin_emails = [];
$checkin_success_details = null;

// ⭐ LOGIC START: รวมการจัดการค้นหาจาก GET และ POST
$search_query = null;
$fetch_data = false;

// 1. ตรวจสอบค่าที่ส่งมาทาง URL (GET) จาก admin_check_rooms.php 
// 💡 การดำเนินการนี้จะทำแค่การค้นหาข้อมูล **ไม่ทำ Check-in ทันที**
if (isset($_GET['reservation_id']) && is_numeric($_GET['reservation_id'])) {
    $search_query = (int)$_GET['reservation_id'];
    $fetch_data = true;
}
// 2. ตรวจสอบค่าที่ส่งมาจากฟอร์มค้นหา (POST)
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['search_query'])) {
    $search_query = $_POST['search_query'];
    $fetch_data = true;
}

// ⭐ ดำเนินการค้นหาเมื่อมี $search_query
if ($fetch_data && !empty($search_query)) {
    // ✅ ถูกต้องตามฐานข้อมูล: ตาราง reservations, study_rooms, member
    // ✅ ถูกต้องตามฐานข้อมูล: คอลัมน์ r.Email, r.member_emails, m.student_id, sr.room_name, m.name_prefix, m.first_name, m.last_name
    $sql = "SELECT
                r.reservation_id,
                r.room_id AS rid,
                r.booking_date,
                r.booking_time,
                r.checkout_time,
                r.cancel_status AS status, 
                r.Email AS member_email,   
                r.member_emails, /* 🚀 ดึงฟิลด์ member_emails ที่บันทึกจาก reserve.php */
                m.student_id,              
                sr.room_name,
                sr.capacity,
                m.name_prefix,
                m.first_name,
                m.last_name,
                r.checkin_time,
                r.checkin_date,
                r.checkin_completed_at, 
                (SELECT COUNT(rb.reservation_id) FROM roombookings rb WHERE rb.reservation_id = r.reservation_id) AS checked_in_count
            FROM
                reservations r
            JOIN
                study_rooms sr ON r.room_id = sr.room_id
            JOIN
                member m ON r.Email = m.Email 
            WHERE
                r.cancel_status = 'Active' AND 
                (r.reservation_id = ? OR m.student_id = ? OR sr.room_id = ? OR sr.room_name LIKE ? OR r.Email = ?) 
            ORDER BY r.booking_date DESC, r.booking_time DESC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $search_room_like = "%" . $search_query . "%";
        $stmt->bind_param("sssss", $search_query, $search_query, $search_query, $search_room_like, $search_query);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $reservation_found = $result->fetch_assoc();
            // ✅ ถูกต้อง: การต่อชื่อและคำนำหน้า
            $reservation_found['user_name'] = $reservation_found['name_prefix'] . $reservation_found['first_name'] . ' ' . $reservation_found['last_name'];

            // 🚀 ส่วนหัวใจของการแสดงอีเมลทั้งหมด
            $reservation_found['all_emails_list'] = [];

            // 1. เพิ่มอีเมลผู้จองหลัก
            if (!empty($reservation_found['member_email'])) {
                $reservation_found['all_emails_list'][] = trim($reservation_found['member_email']);
            }

            // 2. เพิ่มอีเมลผู้ร่วมใช้ (แยกจาก CSV)
            if (!empty($reservation_found['member_emails'])) {
                $group_emails_raw = array_map('trim', explode(',', $reservation_found['member_emails']));
                // ตรวจสอบความซ้ำซ้อนกับอีเมลผู้จองหลัก และกรองค่าว่าง
                foreach ($group_emails_raw as $g_email) {
                    if (!empty($g_email) && !in_array($g_email, $reservation_found['all_emails_list'])) {
                        $reservation_found['all_emails_list'][] = $g_email;
                    }
                }
            }

            // 3. เพิ่มช่องว่าง (Empty Slots) เพื่อให้แอดมินสามารถกรอกเพิ่มได้จนถึง Capacity
            $current_emails_count = count($reservation_found['all_emails_list']);
            $capacity = (int)$reservation_found['capacity'];
            $empty_slots_to_add = $capacity - $current_emails_count;
            if ($empty_slots_to_add > 0) {
                // 💡 เติมเต็มจำนวนช่องว่างด้วยการวนลูป
                for ($i = $current_emails_count; $i < $capacity; $i++) {
                    // ตรวจสอบว่ายังมีช่องว่างให้เพิ่มหรือไม่
                    if (!isset($reservation_found['all_emails_list'][$i])) {
                        $reservation_found['all_emails_list'][$i] = '';
                    }
                }
            }
            // 🚀 สิ้นสุดส่วนที่เพิ่ม

            $booking_date_raw = $reservation_found['booking_date'];
            $booking_time_raw = $reservation_found['booking_time'];
            $checkin_date_raw = $reservation_found['checkin_date'];
            $checkin_time_raw = $reservation_found['checkin_time'];

            if ($booking_date_raw == '0000-00-00' && $booking_time_raw == '00:00:00') {
                if ($checkin_date_raw != '0000-00-00' && $checkin_time_raw != '00:00:00') {
                    $reservation_found['display_booking_info'] = htmlspecialchars($checkin_date_raw) . " / " . htmlspecialchars($checkin_time_raw) . " น. <span style='color: orange; font-weight: bold;'>(บันทึกการเริ่มต้นใช้งานในระบบ)</span>";
                } else {
                    $reservation_found['display_booking_info'] = "<span style='color: red;'>0000-00-00 / 00:00:00 น. (ข้อมูลไม่สมบูรณ์)</span>";
                }
            } else {
                $reservation_found['display_booking_info'] = htmlspecialchars($booking_date_raw) . " / " . htmlspecialchars($booking_time_raw) . " น. <span style='color: blue; font-weight: bold;'>(วันที่/เวลาที่จอง)</span>";
            }
        } else {
            $error_message = "ไม่พบการจองที่ตรงกับข้อมูลที่ค้นหา **หรือ** การจองนั้นสิ้นสุด/ถูกยกเลิกไปแล้ว (กรุณาค้นหาเฉพาะการจองที่รอเช็คอินหรือกำลังใช้งาน)";
        }
        $stmt->close();
    } else {
        $error_message = "ข้อผิดพลาดในการเตรียมคำสั่งค้นหา: " . $conn->error;
    }
}
// ⭐ LOGIC END


// Handle checkin form submission (POST request with checkin_submit)
// 💡 นี่คือส่วนที่ Check-in จริงจะเกิดขึ้น
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['checkin_submit'])) {
    $reservation_id = (int)$_POST['reservation_id'];
    $room_id = (int)$_POST['room_id'];
    $capacity = (int)$_POST['capacity'];

    // ✅ โค้ดส่วนนี้รองรับการรับค่าแบบ Array จากฟอร์มที่แก้ไขแล้ว
    $member_emails = $_POST['member_emails'];

    // กรองอีเมลที่เป็นค่าว่างออก และตรวจสอบอีเมลซ้ำ
    $valid_member_emails = array_filter($member_emails);
    $unique_member_emails = array_unique($valid_member_emails);

    if (empty($valid_member_emails)) {
        $error_message = "ต้องกรอก Email ของผู้จองหลักอย่างน้อย 1 คน";
    } elseif (count($valid_member_emails) != count($unique_member_emails)) {
        $error_message = "มี Email ซ้ำกันในกลุ่มผู้เช็คอิน กรุณาตรวจสอบอีกครั้ง";
    } else {
        // 2. ตรวจสอบสถานะการจองอีกครั้ง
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

        if ($current_reservation && $current_reservation['status'] == 'Active' && $current_reservation['checked_in_count'] == 0) {

            $max_capacity = $capacity;

            $failed_checkins = [];
            $successful_checkin_emails = [];

            foreach ($unique_member_emails as $email) {
                // 3. ตรวจสอบว่า Email เป็นสมาชิกหรือไม่ และสามารถเช็คอินได้หรือไม่ (ไม่ได้อยู่ในห้องอื่น)
                // ✅ ถูกต้องตามฐานข้อมูล: ตาราง member, คอลัมน์ student_id, Email
                $sql_member_check = "SELECT
                                        m.student_id, 
                                        (SELECT COUNT(reservation_id) FROM roombookings WHERE Email = ?) AS is_in_room 
                                    FROM
                                        member m
                                    WHERE
                                        m.Email = ?";
                $stmt_member = $conn->prepare($sql_member_check);
                $stmt_member->bind_param("ss", $email, $email);
                $stmt_member->execute();
                $result_member = $stmt_member->get_result();

                if ($result_member->num_rows > 0) {
                    $member_row = $result_member->fetch_assoc();
                    $student_id_for_booking = $member_row['student_id'];

                    if ($member_row['is_in_room'] == 0) {
                        // 4. บันทึกการเช็คอินลงในตาราง roombookings (สำหรับนิสิตแต่ละคน)
                        // ✅ ถูกต้องตามฐานข้อมูล: ตาราง roombookings, คอลัมน์ student_id, reservation_id, Email, room_id
                        $usage_time_only = date("H:i:s");
                        $usage_date_only = date("Y-m-d");

                        $sql_booking = "INSERT INTO roombookings (student_id, usage_time, usage_date, reservation_id, Email, room_id)
                                        VALUES (?, ?, ?, ?, ?, ?)";
                        $stmt_booking = $conn->prepare($sql_booking);
                        if ($stmt_booking) {
                            $stmt_booking->bind_param("sssisi", $student_id_for_booking, $usage_time_only, $usage_date_only, $reservation_id, $email, $room_id);
                            if ($stmt_booking->execute()) {
                                $successful_checkins++;
                                $successful_checkin_emails[] = $email;
                            } else {
                                $failed_checkins[] = "ไม่สามารถบันทึกการใช้งานของ $email ได้: " . $stmt_booking->error;
                            }
                            $stmt_booking->close();
                        } else {
                            $failed_checkins[] = "ข้อผิดพลาดในการเตรียมคำสั่งบันทึกการใช้งาน: " . $conn->error;
                        }
                    } else {
                        $failed_checkins[] = "Email $email กำลังใช้งานห้องอื่นอยู่";
                    }
                } else {
                    $failed_checkins[] = "ไม่พบ Email $email ในระบบสมาชิก";
                }
                $stmt_member->close();

                if ($successful_checkins >= $max_capacity) {
                    break;
                }
            }

            // 5. อัปเดตสถานะการจองหลัก (reservations)
            if ($successful_checkins > 0) {
                $checkin_time_only = date("H:i:s");
                $checkin_date_only = date("Y-m-d");
                $checkin_completed_at = date("Y-m-d H:i:s");

                // 🚀 NEW: อัปเดต member_emails ในตาราง reservations ด้วยอีเมลที่ถูกแก้ไขแล้ว
                $updated_member_emails_csv = implode(', ', $successful_checkin_emails);

                // ✅ ถูกต้องตามฐานข้อมูล: ตาราง reservations, คอลัมน์ member_emails
                $sql_update_res = "UPDATE reservations SET checkin_date = ?, checkin_time = ?, checkin_completed_at = ?, member_emails = ? WHERE reservation_id = ?";
                $stmt_update_res = $conn->prepare($sql_update_res);
                $stmt_update_res->bind_param("ssssi", $checkin_date_only, $checkin_time_only, $checkin_completed_at, $updated_member_emails_csv, $reservation_id);
                if ($stmt_update_res->execute()) {

                    // ✅ ถูกต้องตามฐานข้อมูล: การดึงข้อมูลผู้จองหลัก
                    $sql_fetch_success = "SELECT 
                                            r.reservation_id, r.checkout_time, r.checkin_date, r.checkin_time, r.Email,
                                            r.checkin_completed_at, 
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
                        // ✅ ถูกต้อง: การต่อชื่อและคำนำหน้า
                        $checkin_success_details['full_name'] = $checkin_success_details['name_prefix'] . $checkin_success_details['first_name'] . ' ' . $checkin_success_details['last_name'];
                        $checkin_success_details['checked_in_emails'] = $successful_checkin_emails;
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
    $sql_res = "SELECT room_id, cancel_status AS status, checkin_date, (SELECT COUNT(rb.reservation_id) FROM roombookings rb WHERE rb.reservation_id = r.reservation_id) AS checked_in_count FROM reservations r WHERE r.reservation_id = ?";
    $stmt_res = $conn->prepare($sql_res);
    $stmt_res->bind_param("i", $reservation_id);
    $stmt_res->execute();
    $result_res = $stmt_res->get_result();
    $reservation = $result_res->fetch_assoc();
    $stmt_res->close();

    if ($reservation && $reservation['status'] === 'Active' && $reservation['checked_in_count'] > 0) {
        $checkout_time_only = date("H:i:s");
        $room_id = $reservation['room_id'];

        // 2. ลบข้อมูลจาก roombookings (ผู้ใช้ทุกคนที่เช็คอินในห้องนี้)
        // ✅ ถูกต้องตามฐานข้อมูล: ตาราง roombookings
        $sql_delete_bookings = "DELETE FROM roombookings WHERE reservation_id = ?";
        $stmt_delete = $conn->prepare($sql_delete_bookings);
        $stmt_delete->bind_param("i", $reservation_id);
        $stmt_delete->execute();
        $stmt_delete->close();

        // 3. อัปเดตสถานะการจองหลักเป็น 'Cancelled'
        $sql_update_res = "UPDATE reservations SET cancel_status = 'Cancelled', checkout_time = ? WHERE reservation_id = ?";
        $stmt_update_res = $conn->prepare($sql_update_res);
        $stmt_update_res->bind_param("si", $checkout_time_only, $reservation_id);
        if ($stmt_update_res->execute()) {
            $success_message = "เช็คเอาท์สำเร็จสำหรับรหัสการจอง: " . $reservation_id;
        } else {
            $error_message = "เกิดข้อผิดพลาดในการอัปเดตสถานะการเช็คเอาท์: " . $stmt_update_res->error;
        }
        $stmt_update_res->close();
    } elseif ($reservation && $reservation['status'] === 'Active' && $reservation['checked_in_count'] == 0) {
        // 4. กรณีที่ Admin กดปุ่ม "สิ้นสุดการจอง" สำหรับการจองที่หมดเวลาและยังไม่ได้เช็คอิน (ล้างสถานะ)
        $checkout_time_only = date("H:i:s");
        $sql_update_res = "UPDATE reservations SET cancel_status = 'Cancelled', checkout_time = ? WHERE reservation_id = ?";
        $stmt_update_res = $conn->prepare($sql_update_res);
        $stmt_update_res->bind_param("si", $checkout_time_only, $reservation_id);
        if ($stmt_update_res->execute()) {
            $success_message = "การจอง $reservation_id ถูกสิ้นสุดและทำความสะอาดแล้ว";
        } else {
            $error_message = "เกิดข้อผิดพลาดในการอัปเดตสถานะการสิ้นสุดการจอง: " . $stmt_update_res->error;
        }
        $stmt_update_res->close();
    } else {
        $error_message = "ไม่สามารถดำเนินการ Check-out ได้: การจองไม่ Active หรือไม่พบข้อมูล.";
    }
}
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Check-in/Check-out ห้องประชุม</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* NEW STYLES: ใช้สไตล์เดียวกับ admin_check_rooms.php เพื่อความสวยงาม */
        body {
            font-family: 'Tahoma', sans-serif;
            background-color: #f4f7f9;
            color: #333;
            line-height: 1.6;
            margin: 0;
            padding: 0;
        }

        /* ⭐ START: Header Style ⭐ */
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
            /* ป้องกันข้อความเมนูตกบรรทัด */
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

        /* ⭐ END: Header Style ⭐ */

        .container {
            max-width: 850px;
            /* ขยายความกว้างเล็กน้อยเพื่อให้ดูดีขึ้น */
            margin: 30px auto;
            padding: 20px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            /* ปรับให้สวยขึ้น */
        }

        .page-header {
            text-align: center;
            margin-bottom: 25px;
            border-bottom: 3px solid #1e88e5;
            padding-bottom: 15px;
        }

        .page-header h1 {
            color: #1e88e5;
            font-size: 28px;
        }

        /* ------------------------------------------------------------------ */
        /* Search Form & Result Card Styles (ปรับปรุงใหม่ให้ดูดี)             */
        /* ------------------------------------------------------------------ */
        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
        }

        .search-form input[type="text"] {
            flex-grow: 1;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 6px;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        .search-form input[type="text"]:focus {
            border-color: #1e88e5;
            outline: none;
        }

        .search-form button {
            padding: 12px 20px;
            background-color: #28a745;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            transition: background-color 0.3s;
        }

        .search-form button:hover {
            background-color: #218838;
        }

        /* Alert Messages */
        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
            font-weight: bold;
            display: flex;
            align-items: center;
        }

        .alert i {
            margin-right: 10px;
            font-size: 1.2em;
        }

        .alert-error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        /* Result Card (Container for reservation details) */
        .result-card {
            border: 1px solid #eee;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            background-color: #fafafa;
        }

        .result-card h2 {
            margin-top: 0;
            color: #1e88e5;
            border-bottom: 2px solid #1e88e5;
            padding-bottom: 10px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .result-card h2 span {
            font-size: 0.8em;
            background-color: #28a745;
            color: white;
            padding: 5px 10px;
            border-radius: 4px;
        }

        .info-group {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 15px;
            padding: 10px;
            border-bottom: 1px dashed #ddd;
        }

        .info-item {
            flex: 1 1 45%;
            /* 2 คอลัมน์สำหรับหน้าจอใหญ่ */
            min-width: 250px;
        }

        .info-item strong {
            display: block;
            color: #555;
            font-size: 0.9em;
            margin-bottom: 3px;
        }

        .info-item span {
            font-size: 1em;
            color: #333;
        }

        /* Member List / Check-in Form Style */
        .member-list-container {
            margin-top: 20px;
            padding: 15px;
            border: 1px solid #ccc;
            border-radius: 6px;
            background-color: #fff;
        }

        .member-list-container h3 {
            margin-top: 0;
            color: #1e88e5;
            font-size: 1.2em;
            margin-bottom: 15px;
        }

        .member-list-item {
            display: flex;
            gap: 10px;
            margin-bottom: 10px;
            align-items: center;
        }

        .member-list-item i {
            color: #1e88e5;
            font-size: 1.1em;
        }

        .member-list-item input[type="email"] {
            flex-grow: 1;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }

        /* ✅ NEW CSS: ปรับสไตล์สำหรับช่องที่ไม่สามารถแก้ไขได้ (readonly) */
        .member-list-item input[type="email"]:disabled,
        .member-list-item input[type="email"][readonly] {
            background-color: #e9ecef;
            color: #495057;
            cursor: not-allowed;
        }

        .checkin-button-group {
            margin-top: 20px;
            display: flex;
            gap: 10px;
        }

        .btn-checkin-submit {
            padding: 12px 20px;
            background-color: #28a745;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: background-color 0.3s;
            flex-grow: 1;
        }

        .btn-checkin-submit:hover {
            background-color: #218838;
        }

        .btn-checkout-link {
            padding: 12px 20px;
            background-color: #dc3545;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
            transition: background-color 0.3s;
            text-align: center;
            text-decoration: none;
            flex-grow: 1;
        }

        .btn-checkout-link:hover {
            background-color: #c82333;
        }

        .countdown {
            padding: 10px;
            background-color: #fff3cd;
            color: #856404;
            border: 1px solid #ffeeba;
            border-radius: 4px;
            text-align: center;
            font-weight: bold;
            margin-top: 15px;
        }

        /* Countdown Success */
        .countdown-success {
            background-color: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
            font-size: 1.1em;
        }

        /* Responsive CSS */
        @media (max-width: 768px) {
            .container {
                margin: 15px;
                padding: 15px;
            }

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

            .search-form {
                flex-direction: column;
            }

            .info-item {
                flex-basis: 100%;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <h1><i class="fas fa-desktop"></i> บันทึกข้อมูลเช็คอิน</h1>
        <div class="user-info">

        </div>
        <div class="menu">
            <i class="fas fa-bars hamburger-icon" onclick="toggleMenu()"></i>
            <ul class="menu-links" id="menuLinks">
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
        <div class="page-header">
            <h1><i class="fas fa-sign-in-alt"></i> ระบบเช็คอิน/เช็คเอาท์ห้องประชุม</h1>
            <p>กรุณาค้นหาด้วย **รหัสการจอง**, **รหัสนิสิตผู้จอง**, หรือ **อีเมล**</p>
        </div>

        <form method="POST" action="admin_checkin_new.php" class="search-form">
            <input type="text" name="search_query" placeholder="รหัสการจอง / รหัสนิสิต / อีเมล" required
                value="<?php echo htmlspecialchars($search_query ?? ''); ?>">
            <button type="submit"><i class="fas fa-search"></i> ค้นหา</button>
        </form>

        <?php
        // Display messages
        if (!empty($error_message)) {
            echo "<div class='alert alert-error'><i class='fas fa-times-circle'></i>" . htmlspecialchars($error_message) . "</div>";
        } elseif (!empty($success_message)) {
            echo "<div class='alert alert-success'><i class='fas fa-check-circle'></i>" . htmlspecialchars($success_message) . "</div>";
        }

        // Display successful check-in details (Check-in receipt)
        if ($checkin_success_details):
            $res = $checkin_success_details;
        ?>
            <div class="result-card">
                <h2><i class="fas fa-clipboard-check"></i> เช็คอินสำเร็จ!</h2>

                <div class="info-group">
                    <div class="info-item">
                        <strong>รหัสการจอง:</strong>
                        <span><?php echo htmlspecialchars($res['reservation_id']); ?></span>
                    </div>
                    <div class="info-item">
                        <strong>ห้องประชุม:</strong>
                        <span><?php echo htmlspecialchars($res['room_name']); ?> (จุ <?php echo htmlspecialchars($res['capacity']); ?> คน)</span>
                    </div>
                    <div class="info-item">
                        <strong>ผู้จองหลัก:</strong>
                        <span><?php echo htmlspecialchars($res['full_name']); ?> (<?php echo htmlspecialchars($res['Email']); ?>)</span>
                    </div>
                    <div class="info-item">
                        <strong>เวลาเริ่มต้นใช้งาน:</strong>
                        <span><?php echo htmlspecialchars($res['checkin_date']); ?> / <?php echo htmlspecialchars($res['checkin_time']); ?> น.</span>
                    </div>
                    <div class="info-item">
                        <strong>เวลาสิ้นสุดการใช้งาน (โดยประมาณ):</strong>
                        <span><?php echo htmlspecialchars($res['checkout_time']); ?> น.</span>
                    </div>
                    <div class="info-item">
                        <strong>จำนวนผู้เช็คอิน:</strong>
                        <span style="font-weight: bold; color: #28a745;"><?php echo count($res['checked_in_emails']); ?> คน</span>
                    </div>
                </div>

                <div class="member-list-container">
                    <h3><i class="fas fa-users"></i> รายชื่อ Email ผู้ที่เช็คอินแล้ว</h3>
                    <?php foreach ($res['checked_in_emails'] as $email): ?>
                        <div class="member-list-item">
                            <i class="fas fa-user-check"></i>
                            <span><?php echo htmlspecialchars($email); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="countdown-success countdown" id="countdown-success"
                    data-checkout-time="<?php echo htmlspecialchars($res['checkout_datetime_str']); ?>">
                    กำลังนับถอยหลัง...
                </div>
            </div>

        <?php
        // Display reservation details for check-in/check-out
        elseif ($reservation_found):
            $res = $reservation_found;
            $is_checked_in = $res['checked_in_count'] > 0;

            // 💡 กำหนดวันที่สำหรับใช้ในการนับถอยหลัง: ใช้ checkin_date (ถ้ามีการเช็คอินแล้ว) หรือ booking_date (ถ้าเป็นการจองปกติ)
            $countdown_date = $is_checked_in ? $res['checkin_date'] : $res['booking_date'];
            $countdown_time = $res['checkout_time']; // ใช้ checkout_time เสมอ
            $checkout_datetime_str = htmlspecialchars($countdown_date . ' ' . $countdown_time);

            // 💡 หากมีการเช็คอินแล้ว จะใช้เวลาเช็คอินจริงในการคำนวณเวลาสิ้นสุด
            if ($is_checked_in && $res['checkin_completed_at'] != '0000-00-00 00:00:00') {
                // ใช้ checkin_date และ checkin_time ที่ถูกบันทึกไว้ใน DB เพื่อให้เวลาหมดถูกต้อง
                $checkout_datetime_str = htmlspecialchars($res['checkin_date'] . ' ' . $res['checkout_time']);
            }
        ?>
            <div class="result-card">
                <h2>
                    <i class="fas fa-door-open"></i> ข้อมูลการจอง #<?php echo htmlspecialchars($res['reservation_id']); ?>
                    <?php if ($is_checked_in): ?>
                        <span style="background-color: #28a745;">กำลังใช้งาน</span>
                    <?php else: ?>
                        <span style="background-color: #ffc107; color: #333;">รอเช็คอิน</span>
                    <?php endif; ?>
                </h2>

                <div class="info-group">
                    <div class="info-item">
                        <strong>ห้องประชุม:</strong>
                        <span><?php echo htmlspecialchars($res['room_name']); ?> (รหัส: <?php echo htmlspecialchars($res['rid']); ?>)</span>
                    </div>
                    <div class="info-item">
                        <strong>ความจุ:</strong>
                        <span><?php echo htmlspecialchars($res['capacity']); ?> คน</span>
                    </div>
                    <div class="info-item">
                        <strong>ผู้จองหลัก (Email):</strong>
                        <span><?php echo htmlspecialchars($res['user_name']); ?> (<?php echo htmlspecialchars($res['member_email']); ?>)</span>
                    </div>
                    <div class="info-item">
                        <strong>วันที่/เวลาจอง:</strong>
                        <span><?php echo $res['display_booking_info']; ?></span>
                    </div>
                    <div class="info-item">
                        <strong>เวลาเช็คเอาท์ (โดยประมาณ):</strong>
                        <span><?php echo htmlspecialchars($res['checkout_time']); ?> น.</span>
                    </div>
                    <?php if ($is_checked_in): ?>
                        <div class="info-item">
                            <strong>เวลาเช็คอินจริง:</strong>
                            <span><?php echo htmlspecialchars($res['checkin_date']); ?> / <?php echo htmlspecialchars($res['checkin_time']); ?> น.</span>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!$is_checked_in): ?>
                    <form method="POST" action="admin_checkin_new.php" class="checkin-form">
                        <input type="hidden" name="reservation_id" value="<?php echo htmlspecialchars($res['reservation_id']); ?>">
                        <input type="hidden" name="room_id" value="<?php echo htmlspecialchars($res['rid']); ?>">
                        <input type="hidden" name="capacity" value="<?php echo htmlspecialchars($res['capacity']); ?>">

                        <div class="member-list-container">
                            <h3><i class="fas fa-users"></i> กรอก Email ผู้ร่วมใช้ (สูงสุด <?php echo htmlspecialchars($res['capacity']); ?> คน)</h3>

                            <?php
                            // 💡 แสดงช่องกรอกอีเมลทั้งหมดตามความจุห้อง
                            foreach ($res['all_emails_list'] as $index => $email):
                                $is_primary = $index === 0;
                            ?>
                                <div class="member-list-item">
                                    <i class="<?php echo $is_primary ? 'fas fa-user-cog' : 'fas fa-user'; ?>"></i>
                                    <input type="email" name="member_emails[]"
                                        placeholder="<?php echo $is_primary ? 'Email ผู้จองหลัก (จำเป็น)' : 'Email สมาชิกคนที่ ' . ($index + 1); ?>"
                                        value="<?php echo htmlspecialchars($email); ?>"
                                        <?php echo $is_primary ? 'required readonly' : ''; ?>>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="checkin-button-group">
                            <button type="submit" name="checkin_submit" class="btn-checkin-submit"><i class="fas fa-sign-in-alt"></i> ยืนยันการเช็คอิน</button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="member-list-container">
                        <h3><i class="fas fa-user-check"></i> การใช้งานห้อง</h3>
                        <div class="member-list-item">
                            <i class="fas fa-info-circle" style="color: orange;"></i> <span>ห้องนี้ถูกเช็คอินแล้วโดย: **<?php echo htmlspecialchars($res['member_email']); ?>** และผู้ร่วมใช้ <?php echo (int)$res['checked_in_count'] - 1; ?> คน</span>
                        </div>
                    </div>

                    <div class="countdown" id="countdown-active" data-checkout-time="<?php echo $checkout_datetime_str; ?>">
                        กำลังนับถอยหลัง...
                    </div>

                    <div class="checkin-button-group">
                        <a href="admin_checkin_new.php?checkout_id=<?php echo htmlspecialchars($res['reservation_id']); ?>"
                            onclick="return confirm('คุณต้องการยืนยันการเช็คเอาท์ (สิ้นสุดการจอง) สำหรับห้องนี้หรือไม่? การกระทำนี้ไม่สามารถยกเลิกได้');"
                            class="btn-checkout-link">
                            <i class="fas fa-sign-out-alt"></i> ยืนยันการเช็คเอาท์
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <script>
            function toggleMenu() {
                // ✅ ใช้ ID 'menuLinks' ที่เพิ่มเข้ามา
                const menuLinks = document.getElementById('menuLinks');
                if (menuLinks) {
                    menuLinks.classList.toggle('show');
                }
            }
            // เพิ่ม window.onclick เพื่อปิดเมนู Responsive เมื่อคลิกนอกเมนู
            window.onclick = function(event) {
                if (!event.target.matches('.hamburger-icon') && !event.target.closest('.menu')) {
                    var dropdown = document.getElementById('menuLinks');
                    if (dropdown && dropdown.classList.contains('show')) {
                        dropdown.classList.remove('show');
                    }
                }
            }

            function startCountdown(checkoutTimeStr, elementId) {
                const countdownElement = document.getElementById(elementId);

                if (!checkoutTimeStr || !countdownElement) {
                    return;
                }

                // 💡 แก้ไขการจัดการวันที่/เวลาเพื่อความแม่นยำ
                const checkoutTimestamp = new Date(checkoutTimeStr).getTime();

                if (isNaN(checkoutTimestamp)) {
                    countdownElement.innerHTML = "<i class='fas fa-exclamation-circle'></i> ข้อมูลเวลาไม่สมบูรณ์";
                    return;
                }

                const countdownInterval = setInterval(function() {
                    const now = new Date().getTime();
                    let timeLeft = checkoutTimestamp - now;

                    if (timeLeft <= 0) {
                        clearInterval(countdownInterval);
                        countdownElement.innerHTML = "<i class='fas fa-exclamation-circle'></i> หมดเวลาการใช้ห้อง";
                        countdownElement.style.backgroundColor = '#f8d7da';
                        countdownElement.style.color = '#c62828';
                    } else {
                        const msInHour = 1000 * 60 * 60;
                        const msInMinute = 1000 * 60;
                        const msInSecond = 1000;

                        const hours = Math.floor(timeLeft / msInHour);
                        const minutes = Math.floor((timeLeft % msInHour) / msInMinute);
                        const seconds = Math.floor((timeLeft % msInMinute) / msInSecond);

                        countdownElement.innerHTML = `<i class='fas fa-hourglass-half'></i> เหลือเวลา: ${hours} ชม. ${minutes} น. ${seconds} วินาที`;
                    }
                }, 1000);
            }

            document.addEventListener('DOMContentLoaded', function() {
                // สำหรับหน้าแสดงผลลัพธ์การค้นหา
                const activeCountdownElement = document.getElementById('countdown-active');
                if (activeCountdownElement) {
                    const checkoutTimeStr = activeCountdownElement.getAttribute('data-checkout-time');
                    startCountdown(checkoutTimeStr, 'countdown-active');
                }

                // สำหรับหน้าแสดงผลลัพธ์การเช็คอินสำเร็จ
                const successCountdownElement = document.getElementById('countdown-success');
                if (successCountdownElement) {
                    const checkoutTimeStr = successCountdownElement.getAttribute('data-checkout-time');
                    startCountdown(checkoutTimeStr, 'countdown-success');
                }
            });
        </script>
    </div>
</body>

</html>
<?php
if (isset($conn)) {
    $conn->close();
}
?>