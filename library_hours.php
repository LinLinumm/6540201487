<?php
// Database connection details
$servername = "localhost";
$username = "Project";
$password = "6540201487";
$dbname = "project";

// Create a new database connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check for a connection error
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// SQL query to fetch library hours
$sql = "SELECT start_date, end_date, open_time, close_time FROM library_hours ORDER BY start_date";
$result = $conn->query($sql);
?>

<!DOCTYPE html>
<html lang="th">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>วันและเวลาเปิด-ปิดห้องสมุด</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 0;
        }

        .header {
            background-color: #004d40;
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            margin: 0;
            font-size: 24px;
        }

        .header .user-info {
            display: flex;
            align-items: center;
        }

        .header .user-info .username {
            margin-right: 20px;
            font-weight: bold;
        }

        .header .user-info a {
            color: white;
            text-decoration: none;
            font-size: 16px;
            margin-left: 20px;
        }

        .header .dropdown {
            position: relative;
            display: inline-block;
        }

        .header .dropbtn {
            background-color: #004d40;
            color: white;
            padding: 10px 15px;
            border: none;
            cursor: pointer;
            font-size: 16px;
            border-radius: 5px;
        }

        .header .dropdown-content {
            display: none;
            position: absolute;
            background-color: #f9f9f9;
            min-width: 160px;
            box-shadow: 0px 8px 16px 0px rgba(0, 0, 0, 0.2);
            z-index: 1;
            right: 0;
            border-radius: 5px;
            overflow: hidden;
        }

        .header .dropdown-content a {
            color: black;
            padding: 12px 16px;
            text-decoration: none;
            display: block;
        }

        .header .dropdown-content a:hover {
            background-color: #f1f1f1;
        }

        .header .dropdown-content.show {
            display: block;
        }

        .container {
            max-width: 800px;
            margin: 20px auto;
            padding: 20px;
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }

        .info-card {
            background-color: #e0f7fa;
            border: 1px solid #b2ebf2;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            margin-bottom: 20px;
        }

        .info-card h2 {
            margin-top: 0;
            color: #00796b;
        }

        .info-card p {
            margin: 5px 0;
            color: #333;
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
    <div class="header">
        <h1>ระบบการจองห้องศึกษาด้วยตนเองของห้องสมุดมหาวิทยาลัย</h1>
        <div class="user-info">
            <div class="dropdown">
                <a href="#" class="dropbtn" onclick="toggleDropdown()">เมนู &#9662;</a>
                <div id="dropdownContent" class="dropdown-content">
                    <a href="login.php">เข้าสู่ระบบ</a>
                    <a href="index.php">หน้าหลัก</a>
                    <a href="library_hours.php">ตรวจสอบวันและเวลาทำการ</a>


                </div>
            </div>

        </div>

    </div>

    <div class="container">
        <h2>วันและเวลาเปิด-ปิดห้องสมุด</h2>
        <div class="info-card">
            <?php if ($result && $result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <p><strong>ช่วงเวลา:</strong> <?= htmlspecialchars($row['start_date']) ?> ถึง <?= htmlspecialchars($row['end_date']) ?></p>
                    <p><strong>เวลาทำการ:</strong> <?= htmlspecialchars(substr($row['open_time'], 0, 5)) ?> น. - <?= htmlspecialchars(substr($row['close_time'], 0, 5)) ?> น.</p>
                <?php endwhile; ?>
            <?php else: ?>

                <h2>วันและเวลาเปิด-ปิดห้องสมุด</h2>

                <p><strong>วันจันทร์ - ศุกร์:</strong> 09:00 - 21:00 น.</p>
                <p><strong>วันเสาร์ - อาทิตย์:</strong> 10:00 - 18:00 น.</p>

        </div>
    <?php endif; ?>
    </div>
    <a href="index.php" class="back-link">กลับสู่หน้าหลัก</a>
    </div>

    <script>
        function toggleDropdown() {
            document.getElementById("dropdownContent").classList.toggle("show");
        }
        window.onclick = function(event) {
            if (!event.target.matches('.dropbtn')) {
                var dropdowns = document.getElementsByClassName("dropdown-content");
                for (var i = 0; i < dropdowns.length; i++) {
                    var openDropdown = dropdowns[i];
                    if (openDropdown.classList.contains('show')) {
                        openDropdown.classList.remove('show');
                    }
                }
            }
        }
    </script>
</body>

</html>