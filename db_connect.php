<?php
// db_connect.php

$servername = "localhost";
$username = "Project"; // แก้ไขตามชื่อผู้ใช้ฐานข้อมูลของคุณ
$password = "6540201487"; // แก้ไขตามรหัสผ่านฐานข้อมูลของคุณ
$dbname = "project"; // แก้ไขตามชื่อฐานข้อมูลของคุณ

// สร้างการเชื่อมต่อ
$conn = new mysqli($servername, $username, $password, $dbname);

// ตรวจสอบการเชื่อมต่อ
if ($conn->connect_error) {
    die("การเชื่อมต่อล้มเหลว: " . $conn->connect_error);
}
