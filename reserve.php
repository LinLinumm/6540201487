<?php
session_start();

// ⬅️ NEW: ตั้งค่า Time Zone ให้ถูกต้อง
date_default_timezone_set('Asia/Bangkok');

// ตรวจสอบว่าผู้ใช้ได้เข้าสู่ระบบแล้วหรือไม่
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit();
}

// กำหนดการเชื่อมต่อฐานข้อมูล
$servername = "localhost";
$username = "Project";
$password = "6540201487";
$dbname = "project";

// สร้างการเชื่อมต่อ
$conn = new mysqli($servername, $username, $password, $dbname);

// ตรวจสอบการเชื่อมต่อ
if ($conn->connect_error) {
    die("การเชื่อมต่อล้มเหลว: " . $conn->connect_error);
}

// 1. ดึงข้อมูลผู้ใช้
$user_email = $_SESSION['user_email'];
$student_id = null;
$user_name = "ผู้ใช้งาน";

// 🚀 แก้ไข **(FIXED LINE 33):** เปลี่ยน active_status เป็น status และเพิ่ม deactivation_reason
$sql_user = "SELECT student_id, name_prefix, first_name, last_name, is_active, deactivation_reason FROM member WHERE Email = ?";
$stmt_user = $conn->prepare($sql_user);

// ตรวจสอบความล้มเหลวในการเตรียม (แก้ปัญหา Fatal Error)
if ($stmt_user === false) {
    die("Error preparing statement for user check: " . $conn->error);
}

$stmt_user->bind_param("s", $user_email);
$stmt_user->execute();
$result_user = $stmt_user->get_result();

// 🚀 แก้ไข: ตั้งค่าเริ่มต้นเป็น Disabled และกำหนดตัวแปรสาเหตุ
$user_status = 'Disabled';
$deactivation_reason = '';

if ($row_user = $result_user->fetch_assoc()) {
    $student_id = $row_user['student_id'];
    $user_name = trim($row_user['name_prefix'] . ' ' . $row_user['first_name'] . ' ' . $row_user['last_name']);
    // 🚀 แก้ไข: ดึงสถานะและสาเหตุ
    $user_status = $row_user['is_active'];
    $deactivation_reason = $row_user['deactivation_reason'];
}
$stmt_user->close();

$room_info = null;
$booking_successful = false;
$booking_duration = 0;
$final_checkout_time = null;
$error_message = null;
$info_message = null; // ข้อความแจ้งเตือนสถานะห้อง
$checkin_time_db = null;

// กำหนดค่าเริ่มต้นสำหรับช่อง input แยกวันที่และเวลาปัจจุบัน
$now = new DateTime();
$current_date_input_value = $now->format('Y-m-d');
$current_time_input_value = $now->format('H:i');
$room_id_to_fetch = isset($_GET['room_id']) ? $_GET['room_id'] : (isset($_POST['room_id']) ? $_POST['room_id'] : null);

// ดึงวันที่และเวลาที่ตั้งใจจะจองจาก search_rooms_new.php ผ่าน GET (ถ้ามี)
$intended_date_from_get = isset($_GET['initial_checkin_date']) ? $_GET['initial_checkin_date'] : null;
$intended_time_from_get = isset($_GET['initial_checkin_time']) ? $_GET['initial_checkin_time'] : null;

if ($intended_date_from_get) {
    try {
        $intended_dt = new DateTime($intended_date_from_get);
        if ($intended_dt >= new DateTime($now->format('Y-m-d'))) {
            $current_date_input_value = $intended_date_from_get;

            if ($intended_time_from_get && preg_match('/^\d{2}:\d{2}$/', $intended_time_from_get)) {
                $current_time_input_value = $intended_time_from_get;
            } else if ($intended_dt > new DateTime($now->format('Y-m-d'))) {
                $current_time_input_value = '09:00';
            }
        }
    } catch (Exception $e) {
        // หากรูปแบบวันที่ไม่ถูกต้อง ให้ใช้ค่า default ($now)
    }
}

// 🟢 NEW: ตรวจสอบสถานะผู้จองหลักทันทีที่โหลดหน้า และแสดงสาเหตุ
if ($user_status !== 'Y') {
    $reason_display = !empty($deactivation_reason) ? "<br>**สาเหตุ:** " . htmlspecialchars($deactivation_reason) : "";

    $error_message = "<i class='fas fa-exclamation-triangle'></i> **ไม่สามารถทำการจองได้!** บัญชีผู้ใช้หลักของคุณ (**" . htmlspecialchars($user_email) . "**) ถูกระงับการใช้งาน " . $reason_display;

    // ตั้งค่า $can_proceed เป็น false ถ้ามี POST
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_booking'])) {
        $can_proceed = false;
    }
}


// *************************************************************************
// ** 🟢 ส่วนการดึงและแสดงรายละเอียดการจองที่ Active ทั้งหมด (จากโจทย์ที่แล้ว) **
// *************************************************************************
$latest_checkout_datetime = null;
$booking_details_list = ""; // ตัวแปรสำหรับเก็บรายละเอียดการจองทั้งหมดที่ยัง Active
$summary_display_content = "<i class='fas fa-exclamation-triangle'></i> โปรดเลือก **วันที่**, **เวลา** และ **ระยะเวลา** เพื่อคำนวณช่วงเวลาการจอง";

if ($room_id_to_fetch) {
    // 1. ดึงข้อมูลห้องสำหรับแสดงผล และ **NEW: ดึง Capacity**
    $sql_room = "SELECT room_id, room_name, capacity FROM study_rooms WHERE room_id = ?";
    $stmt_room = $conn->prepare($sql_room);
    $stmt_room->bind_param("i", $room_id_to_fetch);
    $stmt_room->execute();
    $result_room = $stmt_room->get_result();

    if ($result_room->num_rows > 0) {
        $room_info = $result_room->fetch_assoc();
    }
    $stmt_room->close();

    // **NEW: กำหนดตัวแปรสำหรับ Capacity**
    $room_capacity = $room_info ? $room_info['capacity'] : 0;
    // ... (ส่วนโค้ดเดิม 2. ดึงรายการการจองทั้งหมดที่ยัง Active ...)
    // 2. ดึงรายการการจองทั้งหมดที่ยัง Active และยังไม่สิ้นสุด
    $sql_all_active_bookings = "SELECT 
                                    CONCAT(checkin_date, ' ', checkin_time) AS checkin_datetime, 
                                    checkout_time 
                                FROM 
                                    reservations 
                                WHERE 
                                    room_id = ? 
                                    AND cancel_status = 'active' 
                                    AND checkout_time > NOW() 
                                ORDER BY 
                                    checkin_datetime ASC";
    $stmt_all = $conn->prepare($sql_all_active_bookings);
    if ($stmt_all) {
        $stmt_all->bind_param("i", $room_id_to_fetch);
        $stmt_all->execute();
        $result_all = $stmt_all->get_result();

        if ($result_all->num_rows > 0) {
            // เริ่มต้นสร้างรายการ
            $booking_details_list .= "<ul style='padding-left: 0; margin-top: 10px; list-style-type: none;'>";
            while ($row = $result_all->fetch_assoc()) {
                $checkin_dt = new DateTime($row['checkin_datetime']);
                $checkout_dt = new DateTime($row['checkout_time']);

                // ค้นหาเวลาสิ้นสุดล่าสุดสำหรับกำหนดค่าเริ่มต้นในฟอร์ม
                if ($latest_checkout_datetime === null || $checkout_dt > $latest_checkout_datetime) {
                    $latest_checkout_datetime = $checkout_dt;
                }

                // 🌟 FORMATTING: แสดงผลรายละเอียดการจอง
                $booking_details_list .= "<li><i class='far fa-clock'></i> เริ่ม **" .
                    $checkin_dt->format('Y-m-d H:i') .
                    "** น. สิ้นสุด **" .
                    $checkout_dt->format('Y-m-d H:i') .
                    "** น.</li>";
            }
            $booking_details_list .= "</ul>";
        }
        $stmt_all->close();
    }
}
// ... (ส่วนโค้ดเดิม 3. ปรับค่าเริ่มต้นของฟอร์ม ...)
// 3. ปรับค่าเริ่มต้นของฟอร์ม (ถ้ามีการจองอยู่และยังไม่หมดเวลา)
if ($latest_checkout_datetime) {
    // กำหนดเวลาเริ่มต้นการจองใหม่ให้เป็นเวลาสิ้นสุดของการจองล่าสุด + 1 นาที buffer
    $latest_checkout_datetime->modify('+1 minute');

    // ตั้งค่า input form เป็นเวลาเริ่มต้นที่แนะนำ (Overrides everything else)
    $current_date_input_value = $latest_checkout_datetime->format('Y-m-d');
    $current_time_input_value = $latest_checkout_datetime->format('H:i');

    // สร้างข้อความแจ้งเตือนสถานะห้อง (กล่องสีเหลืองด้านบน)
    $info_message = "<i class='fas fa-info-circle'></i> **ห้องนี้มีการจองใช้งานอยู่แล้ว** รายละเอียดการจองที่ยัง Active:<br>" .
        $booking_details_list .
        "<br>เนื่องจากมีการจอง ห้องจะว่างจริงหลังรายการจองสุดท้ายสิ้นสุด เวลาเริ่มต้นที่แนะนำคือ **" .
        $latest_checkout_datetime->format('Y-m-d') .
        "** เวลา **" .
        $latest_checkout_datetime->format('H:i') .
        " น.** (วันที่และเวลาในฟอร์มถูกตั้งค่าอัตโนมัติ)";

    // ตั้งค่า Summary Display Content ตามที่ผู้ใช้ร้องขอ (สำหรับกล่อง Summary)
    $summary_display_content = "
        <p style='color: #856404; margin-bottom: 5px; font-weight: 700; border-bottom: 1px solid #ffeeba; padding-bottom: 5px; text-align: center;'>
            <i class='fas fa-calendar-check'></i> **สถานะ: ห้องไม่ว่าง (มีการจองแล้ว)**
        </p>
        <p style='margin-bottom: 5px; text-align: left; font-weight: 600;'>รายการจองที่ active:</p>
        <div style='text-align: left; margin-top: 5px; font-weight: normal; font-size: 15px;'>
            {$booking_details_list}
        </div>
        <p style='margin-top: 15px; font-weight: 700; color: #008C8C; border-top: 1px solid #e9f7f7; padding-top: 5px; text-align: center;'>
            <i class='fas fa-hand-point-right'></i> เวลาเริ่มต้นที่แนะนำ: **{$latest_checkout_datetime->format('Y-m-d H:i')} น.**
        </p>
    ";
}
// *************************************************************************

// ตรวจสอบการส่งข้อมูล POST เพื่อยืนยันการจอง
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_booking'])) {
    // โค้ดส่วนนี้เป็นตรรกะการประมวลผลการจอง

    $checkin_date_form = $_POST['checkin_date'];
    $checkin_time_form = $_POST['checkin_time'];

    // หากมีข้อผิดพลาดจากการตรวจสอบครั้งที่แล้ว ให้ใช้ค่าที่ผู้ใช้กรอกมา
    $current_date_input_value = $checkin_date_form;
    $current_time_input_value = $checkin_time_form;

    $email = $_SESSION['user_email'];
    $room_id = $_POST['room_id'];
    $booking_duration = intval($_POST['booking_duration']);
    // $can_proceed ถูกกำหนดจากด้านบนหากผู้จองหลักถูกระงับ
    if (!isset($can_proceed)) {
        $can_proceed = true;
    }


    // 🌟 NEW: รับและประมวลผล Group Members
    $group_members_input = isset($_POST['group_members_emails']) ? $_POST['group_members_emails'] : '';
    // แยกอีเมล และกรองช่องว่างหรือรายการว่าง
    $group_emails = array_filter(array_map('trim', explode(',', $group_members_input)));
    // จัดรูปแบบให้เป็น CSV ที่จะใช้ในการบันทึก
    $group_emails_input = implode(',', $group_emails);

    // รวมวันที่และเวลาจากฟอร์มเข้าด้วยกัน
    $checkin_datetime_string = $checkin_date_form . ' ' . $checkin_time_form . ':00';

    // ดึง capacity ของห้องอีกครั้ง (เพื่อความปลอดภัย)
    $sql_capacity = "SELECT capacity FROM study_rooms WHERE room_id = ?";
    $stmt_capacity = $conn->prepare($sql_capacity);
    $stmt_capacity->bind_param("i", $room_id);
    $stmt_capacity->execute();
    $result_capacity = $stmt_capacity->get_result();
    $room_capacity = 0;
    if ($row_capacity = $result_capacity->fetch_assoc()) {
        $room_capacity = $row_capacity['capacity'];
    }
    $stmt_capacity->close();

    if ($room_capacity == 0) {
        $error_message = "ไม่พบข้อมูลความจุของห้องนี้";
        $can_proceed = false;
    }


    // 🌟 NEW: 1. ตรวจสอบจำนวนคน (Capacity Check) และ Member Existence
    if ($can_proceed) {
        $total_users = 1; // ผู้จองหลัก
        $valid_group_members = [];

        // 1.1 ตรวจสอบรูปแบบอีเมล (อย่างง่าย) และความซ้ำซ้อน
        $all_emails = [$email];
        foreach ($group_emails as $g_email) {
            // ตรวจสอบรูปแบบอีเมล
            if (!filter_var($g_email, FILTER_VALIDATE_EMAIL)) {
                $error_message = "<i class='fas fa-exclamation-triangle'></i> **อีเมลผู้ร่วมใช้ห้องไม่ถูกต้อง:** รูปแบบอีเมล '{$g_email}' ไม่ถูกต้อง";
                $can_proceed = false;
                break;
            }
            // ตรวจสอบว่าซ้ำกับอีเมลผู้จองหลักหรืออีเมลอื่นที่กรอกมาแล้วหรือไม่
            if (in_array($g_email, $all_emails)) {
                $error_message = "<i class='fas fa-exclamation-triangle'></i> **อีเมลผู้ร่วมใช้ห้องซ้ำซ้อน:** อีเมล '{$g_email}' ถูกกรอกซ้ำ";
                $can_proceed = false;
                break;
            }
            $all_emails[] = $g_email;
            $valid_group_members[] = $g_email;
        }

        if ($can_proceed) {
            $total_users += count($valid_group_members);

            // 1.2 ตรวจสอบความจุ
            if ($total_users > $room_capacity) {
                $error_message = "<i class='fas fa-exclamation-triangle'></i> **จำนวนผู้ใช้เกินความจุ!** ห้องนี้รองรับได้สูงสุด **{$room_capacity}** คน แต่คุณระบุผู้ใช้ทั้งหมด **{$total_users}** คน (ผู้จอง 1 คน + ผู้ร่วมใช้ " . count($valid_group_members) . " คน)";
                $can_proceed = false;
            }
        }

        // 1.3 ตรวจสอบว่าอีเมลของผู้ใช้ทั้งหมดมีในฐานข้อมูล `member` หรือไม่
        if ($can_proceed) {
            $placeholders = str_repeat('?,', count($all_emails) - 1) . '?';

            // 🚀 แก้ไข: ดึง status และ deactivation_reason มาตรวจสอบ
            $sql_check_member = "SELECT Email, is_active, deactivation_reason FROM member WHERE Email IN ({$placeholders})";
            $stmt_check_member = $conn->prepare($sql_check_member);

            if ($stmt_check_member) {

                // 🟢 แก้ไข: ใช้ Reference เพื่อแก้ปัญหา Warning: bind_param()
                $types = str_repeat('s', count($all_emails));
                $params = [$types];

                // สร้างอาร์เรย์ของ Reference สำหรับค่าอีเมล
                $bind_names = $all_emails; // คัดลอกค่าอีเมล
                foreach ($bind_names as $key => $value) {
                    $params[] = &$bind_names[$key]; // ส่ง Reference ของแต่ละอีเมล
                }

                // เรียกใช้ bind_param ด้วยอาร์เรย์ของ Reference
                call_user_func_array([$stmt_check_member, 'bind_param'], $params);

                $stmt_check_member->execute();
                $result_check_member = $stmt_check_member->get_result();

                // 📌 โค้ดที่คุณต้องการตรวจสอบอยู่ตรงนี้
                if ($result_check_member->num_rows !== count($all_emails)) {
                    // หาว่าอีเมลใดที่ไม่มีในระบบ
                    $existing_emails = [];
                    while ($row = $result_check_member->fetch_assoc()) {
                        $existing_emails[] = $row['Email'];
                    }
                    $missing_emails = array_diff($all_emails, $existing_emails);

                    $error_message = "<i class='fas fa-exclamation-triangle'></i> **ไม่สามารถจองได้!** อีเมลต่อไปนี้ไม่พบในฐานข้อมูลสมาชิก: **" . implode(', ', array_map('htmlspecialchars', $missing_emails)) . "** โปรดตรวจสอบว่าทุกคนเป็นสมาชิกที่ถูกต้อง";
                    $can_proceed = false;
                } else {
                    // 🚀 NEW: ตรวจสอบ Status และแสดงสาเหตุของสมาชิกทั้งหมด
                    $disabled_members = [];
                    // ต้อง reset result pointer ก่อนถ้าต้องการใช้มันอีก
                    $result_check_member->data_seek(0);

                    while ($row = $result_check_member->fetch_assoc()) {
                        if ($row['is_active'] === 'N') { // ตรวจสอบ 'status'
                            $reason = !empty($row['deactivation_reason']) ? " (สาเหตุ: " . htmlspecialchars($row['deactivation_reason']) . ")" : "";
                            $disabled_members[] = htmlspecialchars($row['Email'])  . $reason;
                        }
                    }

                    if (!empty($disabled_members)) {
                        $error_message = "<i class='fas fa-exclamation-triangle'></i> **ไม่สามารถจองได้!** อีเมลต่อไปนี้ถูกดำเนินการหมดสภาพสมาชิกหรือมีสถานะไม่ถูกต้อง:<br>**" . implode(', ', $disabled_members) . "**<br>**โปรดทราบ:** สมาชิกที่ถูกดำเนินการหมดสภาพสมาชิกจะไม่สามารถร่วมการจองได้";
                        $can_proceed = false;
                    }
                }
                $stmt_check_member->close();
            } else {
                $error_message = "เกิดข้อผิดพลาดในการเตรียม SQL (Member Check): " . $conn->error;
                $can_proceed = false;
            }
        }
    }


    // 2. กำหนดและตรวจสอบเวลาเริ่มต้น (เดิมคือ 1)
    if ($can_proceed) {
        try {
            $start_datetime = new DateTime($checkin_datetime_string);
            $checkin_date_db = $start_datetime->format('Y-m-d');
            $checkin_time_part_db = $start_datetime->format('H:i:s');

            // 2.1 ตรวจสอบว่าเวลาเริ่มต้นที่เลือกไม่ได้เป็นอดีต
            $now_check = new DateTime();
            $now_check->modify('-1 minute');
            if ($start_datetime < $now_check) {
                $error_message = "เวลาเริ่มต้นการจองต้องเป็นเวลาปัจจุบันหรืออนาคตเท่านั้น (เลือกได้ย้อนหลังไม่เกิน 1 นาที)";
                $can_proceed = false;
            }
        } catch (Exception $e) {
            $error_message = "รูปแบบวันที่และเวลาเริ่มต้นไม่ถูกต้อง";
            $can_proceed = false;
        }
    }


    if ($can_proceed) {
        // 3. คำนวณเวลาสิ้นสุด (เดิมคือ 2)
        $end_datetime = clone $start_datetime;
        $end_datetime->modify("+{$booking_duration} hours");
        $checkout_time_db = $end_datetime->format('Y-m-d H:i:s');

        // 3.1 ตรวจสอบการจองล่วงหน้าไม่เกิน 7 วัน
        $max_future_date = new DateTime();
        $max_future_date->modify('+7 days');
        $max_future_date->setTime(23, 59, 59);

        if ($start_datetime > $max_future_date) {
            $error_message = "ไม่สามารถจองห้องล่วงหน้าเกิน 7 วันได้. วันที่จองสูงสุดคือ **" . $max_future_date->format('Y-m-d') . "**";
            $can_proceed = false;
        }

        // 🌟 NEW: 4. ตรวจสอบว่าผู้ใช้จองห้องอื่นในช่วงเวลาเดียวกันหรือไม่ (จำกัด 1 ห้องต่อผู้ใช้) (เดิมคือ 3)
        if ($can_proceed) {
            $start_dt_str = $start_datetime->format('Y-m-d H:i:s');
            $end_dt_str = $end_datetime->format('Y-m-d H:i:s');

            // ตรวจสอบเฉพาะผู้จองหลัก
            $sql_user_overlap = "SELECT room_id FROM reservations WHERE Email = ? /* 👈 Check user's email (จองหลัก) */
                                 AND cancel_status = 'active' 
                                 AND (
                                     ? > CONCAT(checkin_date, ' ', checkin_time) /* Proposed_End > Existing_Checkin */
                                     AND ? < checkout_time /* Proposed_Start < Existing_Checkout */
                                 ) LIMIT 1";
            $stmt_user_overlap = $conn->prepare($sql_user_overlap);

            if ($stmt_user_overlap) {
                $stmt_user_overlap->bind_param("sss", $email, $end_dt_str, $start_dt_str);
                $stmt_user_overlap->execute();
                $result_user_overlap = $stmt_user_overlap->get_result();

                if ($result_user_overlap->num_rows > 0) {
                    $row_user_overlap = $result_user_overlap->fetch_assoc();
                    $error_message = "<i class='fas fa-exclamation-triangle'></i> **ไม่สามารถจองได้!** คุณมีการจองห้องอื่นที่ยัง **active** ในช่วงเวลาที่เลือกอยู่แล้ว (ห้องหมายเลข **" . htmlspecialchars($row_user_overlap['room_id']) . "**)<br>ผู้ใช้งานไม่สามารถจองเกิน 1 ห้องพร้อมกันได้";
                    $can_proceed = false;
                }
                $stmt_user_overlap->close();
            } else {
                $error_message = "เกิดข้อผิดพลาดในการเตรียม SQL (User Overlap Check): " . $conn->error;
                $can_proceed = false;
            }
        }

        // 🌟 NEW: 5. ตรวจสอบว่าห้องว่างในช่วงเวลานั้นหรือไม่ (เดิมคือ 4)
        if ($can_proceed) {
            $start_dt_str = $start_datetime->format('Y-m-d H:i:s');
            $end_dt_str = $end_datetime->format('Y-m-d H:i:s');

            $sql_room_overlap = "SELECT reservation_id FROM reservations WHERE room_id = ? 
                                 AND cancel_status = 'active' 
                                 AND (
                                     ? > CONCAT(checkin_date, ' ', checkin_time) 
                                     AND ? < checkout_time
                                 ) LIMIT 1";

            $stmt_room_overlap = $conn->prepare($sql_room_overlap);
            if ($stmt_room_overlap) {
                $stmt_room_overlap->bind_param("iss", $room_id, $end_dt_str, $start_dt_str);
                $stmt_room_overlap->execute();
                $result_room_overlap = $stmt_room_overlap->get_result();

                if ($result_room_overlap->num_rows > 0) {
                    $error_message = "<i class='fas fa-exclamation-triangle'></i> **ไม่สามารถจองได้!** ห้องประชุมนี้ไม่ว่างในช่วงเวลาที่คุณเลือก";
                    $can_proceed = false;
                }
                $stmt_room_overlap->close();
            } else {
                $error_message = "เกิดข้อผิดพลาดในการเตรียม SQL (Room Overlap Check): " . $conn->error;
                $can_proceed = false;
            }
        }
    }

    // 6. บันทึกการจอง (ถ้าผ่านการตรวจสอบทั้งหมด) (เดิมคือ 5)
    if ($can_proceed) {

        // 🚀 ส่วนที่แก้ไข: เพิ่ม member_emails ใน INSERT และเพิ่ม placeholder
        $sql_insert = "INSERT INTO reservations (Email, room_id, checkin_date, checkin_time, checkout_time, member_emails, cancel_status) 
                       VALUES (?, ?, ?, ?, ?, ?, 'active')";

        $stmt_insert = $conn->prepare($sql_insert);
        if ($stmt_insert) {

            // 🚀 ส่วนที่แก้ไข: เพิ่ม $group_emails_input ใน bind_param (ชนิดข้อมูล 's' string)
            $stmt_insert->bind_param("sissss", $email, $room_id, $checkin_date_db, $checkin_time_part_db, $checkout_time_db, $group_emails_input);

            if ($stmt_insert->execute()) {
                $booking_successful = true;
                $booking_duration = intval($_POST['booking_duration']);
                $final_checkout_time = $end_datetime->format('Y-m-d H:i') . ' น.';

                // เตรียมข้อมูลสำหรับแสดงผลลัพธ์
                $current_date_input_value = $checkin_date_db;
                $current_time_input_value = substr($checkin_time_part_db, 0, 5);

                // ส่งอีเมลยืนยันการจอง (ถ้ามีโค้ดส่วนนี้)
            } else {
                $error_message = "เกิดข้อผิดพลาดในการบันทึกการจอง: " . $stmt_insert->error;
            }
            $stmt_insert->close();
        } else {
            $error_message = "เกิดข้อผิดพลาดในการเตรียมคำสั่งบันทึกการจอง: " . $conn->error;
        }
    }


    // 7. อัปเดต Summary Display
    if (!$booking_successful && $can_proceed) {
        // หากไม่สำเร็จด้วยเหตุผลอื่น ให้คำนวณ Summary ใหม่เพื่อแสดงในกล่อง
        $summary_display_content = "
            <p style='color: #856404; margin-bottom: 5px; font-weight: 700; border-bottom: 1px solid #ffeeba; padding-bottom: 5px; text-align: center;'>
                <i class='fas fa-calendar-check'></i> **เวลาการจองที่คุณเลือก**
            </p>
            <p style='text-align: left;'>
                <i class=\"fas fa-calendar-day\"></i> เริ่ม: **" . $start_datetime->format('Y-m-d') . "** เวลา **" . $start_datetime->format('H:i') . "** น.
                <br>
                <i class=\"fas fa-calendar-check\"></i> สิ้นสุด: **" . $end_datetime->format('Y-m-d') . "** เวลา **" . $end_datetime->format('H:i') . "** น.
                (รวม {$booking_duration} ชั่วโมง)
            </p>
        ";
    }
}
// *************************************************************************
// ** 🟢 สิ้นสุดส่วนการประมวลผลการจอง **
// *************************************************************************
?>
<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จองห้องประชุม - <?php echo htmlspecialchars($room_info ? $room_info['room_name'] : 'ห้องประชุม'); ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
    <style>
        /* ... (CSS styles เดิม) ... */
        body {
            font-family: 'Tahoma', sans-serif;
            background-color: #f4f4f4;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 900px;
            margin: 30px auto;
            padding: 20px;
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .header {
            text-align: center;
            margin-bottom: 25px;
            border-bottom: 3px solid #0056b3;
            padding-bottom: 15px;
        }

        h1 {
            color: #0056b3;
            font-size: 28px;
        }

        .room-details {
            background-color: #f8f8f8;
            padding: 15px;
            border-left: 5px solid #007bff;
            margin-bottom: 20px;
            border-radius: 4px;
        }

        .room-details h2 {
            color: #007bff;
            margin-top: 0;
            font-size: 22px;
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

        .form-group input[type="date"],
        .form-group input[type="time"],
        .form-group select,
        .form-group input[type="text"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
        }

        .form-group input[type="text"] {
            font-size: 14px;
        }

        .btn-confirm {
            background-color: #28a745;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            width: 100%;
            font-size: 18px;
            transition: background-color 0.3s;
        }

        .btn-confirm:hover {
            background-color: #218838;
        }

        .alert {
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid transparent;
            border-radius: 4px;
        }

        .alert-error {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }

        .alert-success {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
        }

        .alert-info {
            color: #0c5460;
            background-color: #d1ecf1;
            border-color: #bee5eb;
        }

        .booking-summary {
            background-color: #e9f7f7;
            border: 2px dashed #008C8C;
            padding: 15px;
            margin-top: 20px;
            border-radius: 6px;
            text-align: center;
        }

        .booking-summary p {
            margin: 0;
            padding: 5px 0;
            font-size: 16px;
            color: #333;
        }

        .booking-summary p i {
            color: #008C8C;
            margin-right: 5px;
        }

        /* Style for active booking list */
        .active-bookings {
            background-color: #fff3cd;
            border: 1px solid #ffeeba;
            color: #856404;
            padding: 15px;
            border-radius: 4px;
            margin-bottom: 20px;
        }

        .active-bookings ul {
            padding-left: 20px;
            margin-top: 10px;
        }

        .active-bookings li {
            margin-bottom: 5px;
            font-size: 14px;
        }

        .active-bookings i {
            color: #856404;
            margin-right: 5px;
        }

        /* Back Button */
        .btn-back {
            display: inline-block;
            background-color: #6c757d;
            color: white;
            padding: 8px 15px;
            border-radius: 4px;
            text-decoration: none;
            margin-bottom: 20px;
            transition: background-color 0.3s;
        }

        .btn-back:hover {
            background-color: #5a6268;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-calendar-alt"></i> ยืนยันการจองห้องประชุม</h1>
            <p>ผู้จอง: **<?php echo htmlspecialchars($user_name); ?>** (<?php echo htmlspecialchars($student_id); ?>)</p>
        </div>

        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <?php echo $error_message; ?>
            </div>
        <?php endif; ?>

        <?php if ($booking_successful): ?>
            <div class="alert alert-success">
                <h2><i class="fas fa-check-circle"></i> การจองสำเร็จ!</h2>
                <p>ห้อง: **<?php echo htmlspecialchars($room_info['room_name']); ?>** (ID: <?php echo htmlspecialchars($room_id); ?>)</p>
                <p>จำนวนชั่วโมง: **<?php echo htmlspecialchars($booking_duration); ?>** ชั่วโมง</p>
                <p>สิ้นสุดเวลา: **<?php echo htmlspecialchars($final_checkout_time); ?>**</p>
                <p>หมายเหตุ: ท่านสามารถเข้าใช้งานห้องได้หลังจากเวลาเริ่มต้นการจอง และต้องทำการ **Check-in** กับเจ้าหน้าที่ก่อนเข้าใช้งาน</p>
            </div>
            <a href="search_rooms_new.php" class="btn-back"><i class="fas fa-arrow-left"></i> กลับไปค้นหาห้อง</a>
        <?php elseif ($room_info && (!isset($can_proceed) || $can_proceed === true)): /* 🚀 แก้ไข: เพิ่มเงื่อนไขการแสดงฟอร์ม */ ?>

            <?php if ($info_message): ?>
                <div class="active-bookings">
                    <?php echo $info_message; ?>
                </div>
            <?php endif; ?>

            <div class="room-details">
                <h2><?php echo htmlspecialchars($room_info['room_name']); ?> (ID: <?php echo htmlspecialchars($room_info['room_id']); ?>)</h2>
                <p>ความจุสูงสุด: **<?php echo htmlspecialchars($room_capacity); ?>** คน</p>
            </div>

            <form action="reserve.php" method="post">
                <input type="hidden" name="room_id" value="<?php echo htmlspecialchars($room_id_to_fetch); ?>">

                <div class="form-group">
                    <label for="checkin_date"><i class="fas fa-calendar-day"></i> วันที่เริ่มต้นจอง:</label>
                    <input type="date" id="checkin_date" name="checkin_date"
                        value="<?php echo htmlspecialchars($current_date_input_value); ?>"
                        required min="<?php echo date('Y-m-d'); ?>">
                </div>

                <div class="form-group">
                    <label for="checkin_time"><i class="fas fa-clock"></i> เวลาเริ่มต้นจอง:</label>
                    <input type="time" id="checkin_time" name="checkin_time"
                        value="<?php echo htmlspecialchars($current_time_input_value); ?>"
                        required step="1800" min="09:00" max="21:00">
                </div>

                <div class="form-group">
                    <label for="booking_duration"><i class="fas fa-hourglass-half"></i> ระยะเวลาจอง (สูงสุด 3 ชั่วโมง):</label>
                    <select id="booking_duration" name="booking_duration" required>
                        <option value="1">1 ชั่วโมง</option>
                        <option value="2">2 ชั่วโมง</option>
                        <option value="3" selected>3 ชั่วโมง</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="group_members_emails"><i class="fas fa-envelope"></i> อีเมลผู้ร่วมใช้ห้อง (คั่นด้วยจุลภาค เช่น email1@e.com, email2@e.com):</label>
                    <p style="font-size: 12px; color: #777; margin-top: -10px; margin-bottom: 5px;">*กรุณากรอกเฉพาะอีเมลของสมาชิกคนอื่นที่ไม่ใช่ตัวคุณเอง (สูงสุด <?php echo htmlspecialchars($room_capacity - 1); ?> คน)</p>
                    <input type="text" id="group_members_emails" name="group_members_emails"
                        value="<?php echo isset($_POST['group_members_emails']) ? htmlspecialchars($_POST['group_members_emails']) : ''; ?>"
                        placeholder="เช่น: user2@example.com, user3@example.com">
                </div>
                <div class="booking-summary">
                    <div id="checkout_time_display">
                        <?php echo $summary_display_content; ?>
                    </div>
                </div>

                <button type="submit" name="confirm_booking" class="btn-confirm"><i class="fas fa-calendar-plus"></i> ยืนยันการจอง</button>
            </form>

            <a href="search_rooms_new.php" class="btn-back"><i class="fas fa-arrow-left"></i> ยกเลิกและกลับไปค้นหาห้อง</a>

        <?php else: ?>
            <div class="alert alert-error">
                <p>ไม่พบหมายเลขห้องที่ต้องการจอง หรือคุณไม่สามารถทำการจองได้</p>
            </div>
            <a href="search_rooms_new.php" class="btn-back"><i class="fas fa-arrow-left"></i> กลับไปค้นหาห้อง</a>
        <?php endif; ?>
    </div>

    <script>
        // Function to pad single digits with a leading zero
        function pad(number) {
            return number < 10 ? '0' + number : number;
        }

        // Function to calculate and display the end time
        function updateCheckoutTime() {
            const dateInput = document.getElementById('checkin_date');
            const timeInput = document.getElementById('checkin_time');
            const durationSelect = document.getElementById('booking_duration');
            const displayElement = document.getElementById('checkout_time_display');

            if (!dateInput.value || !timeInput.value || !durationSelect.value) {
                displayElement.innerHTML = `<i class="fas fa-exclamation-triangle"></i> โปรดเลือก **วันที่**, **เวลา** และ **ระยะเวลา** เพื่อคำนวณช่วงเวลาการจอง`;
                return;
            }

            const durationHours = parseInt(durationSelect.value);
            const checkinDateTimeStr = dateInput.value + 'T' + timeInput.value + ':00'; // Combine for DateTime object

            try {
                var startDateTime = new Date(checkinDateTimeStr);
            } catch (e) {
                displayElement.innerHTML = `<i class="fas fa-exclamation-triangle"></i> รูปแบบวันที่/เวลาไม่ถูกต้อง`;
                return;
            }

            // Calculate End Time
            var endDateTime = new Date(startDateTime.getTime() + (durationHours * 60 * 60 * 1000));

            // Start Time Formatting
            const start_date = startDateTime.getFullYear() + '-' + pad(startDateTime.getMonth() + 1) + '-' + pad(startDateTime.getDate());
            const start_time = pad(startDateTime.getHours()) + ':' + pad(startDateTime.getMinutes());

            // End Time Formatting
            const end_date = endDateTime.getFullYear() + '-' + pad(endDateTime.getMonth() + 1) + '-' + pad(endDateTime.getDate());
            const end_time = pad(endDateTime.getHours()) + ':' + pad(endDateTime.getMinutes());

            // Update Display
            displayElement.innerHTML = `
                <p style='color: #856404; margin-bottom: 5px; font-weight: 700; border-bottom: 1px solid #ffeeba; padding-bottom: 5px; text-align: center;'>
                    <i class="fas fa-calendar-check"></i> **เวลาการจองที่คุณเลือก**
                </p>
                <p style='text-align: left;'>
                    <i class="fas fa-calendar-day"></i> เริ่ม: **${start_date}** เวลา **${start_time}** น.
                    <br>
                    <i class="fas fa-calendar-check"></i> สิ้นสุด: **${end_date}** เวลา **${end_time}** น.
                    (รวม ${durationHours} ชั่วโมง)
                </p>
            `;
        }

        // Attach event listeners after the page loads
        document.addEventListener('DOMContentLoaded', () => {
            const dateInput = document.getElementById('checkin_date');
            const timeInput = document.getElementById('checkin_time');
            const durationSelect = document.getElementById('booking_duration');

            // 💡 เพิ่ม Event Listener ให้เรียกใช้การคำนวณเมื่อมีการเปลี่ยนแปลงค่าในฟอร์ม
            if (dateInput) dateInput.addEventListener('input', updateCheckoutTime);
            if (timeInput) timeInput.addEventListener('input', updateCheckoutTime);
            if (durationSelect) durationSelect.addEventListener('change', updateCheckoutTime);

            // คำนวณครั้งแรกเมื่อโหลดหน้า (ถ้ายังไม่มีการจอง active)
            if (!document.querySelector('.active-bookings')) {
                updateCheckoutTime();
            }
        });
    </script>
</body>

</html>