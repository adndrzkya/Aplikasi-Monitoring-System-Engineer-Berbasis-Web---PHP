<?php
session_start();
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pilih Peran - Website Monitoring</title>
    <link rel="stylesheet" href="styles.css"> <!-- Opsional jika ada -->
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(to right, #1e3c72, #2a5298);
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            position: relative;
        }
        .header {
            position: absolute;
            top: 20px;
            left: 20px;
            display: flex;
            align-items: center;
        }
        .header img {
            width: 60px;
            margin-right: 15px;
        }
        .header .company-name {
            font-size: 24px;
            font-weight: bold;
            color: white;
        }
        .header .website-title {
            font-size: 16px;
            color: white;
        }
        .role-selection {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
            text-align: center;
            max-width: 400px;
            width: 100%;
        }
        .role-selection h2 {
            margin-bottom: 10px;
            color: #333;
        }
        .role-selection p {
            margin-bottom: 20px;
            color: #666;
        }
        .role-options {
            display: flex;
            justify-content: space-between;
            gap: 20px;
        }
        .role-options a {
            flex: 1;
            text-decoration: none;
            color: #333;
            background: #fff;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: 0.3s ease-in-out;
            display: flex;
            flex-direction: column;
            align-items: center;
            font-weight: bold;
        }
        .role-options a:hover {
            background: #f0f0f0;
            transform: scale(1.05);
        }
        .role-icon img {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    <div class="header">
        <img src="https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRmLrq31bx_jlhGI0TjAHvdIesFKO8Kh02drQ&s" alt="Logo">
        <div>
            <div class="company-name">PT. Binareka Tatamandiri</div>
            <div class="website-title">Website Monitoring</div>
        </div>
    </div>

    <div class="role-selection">
        <h2>Pilih Peran</h2>
        <p>Silakan pilih peran Anda untuk melanjutkan ke halaman login</p>
        <div class="role-options">
            <a href="pm/loginpm.php?role=pm">
                <div class="role-icon">
                    <img src="https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQiNVzRe-GD_chrZA09Rlyx7Ka2h-fPgM0keJ20Krkd8fCVSAHMGDxzEF9D-XJLPpiWysY&usqp=CAU" alt="Project Manager">
                </div>
                Project Manager
            </a>
            <a href="systemengineer/loginse.php?role=engineer">
                <div class="role-icon">
                    <img src="https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQiNVzRe-GD_chrZA09Rlyx7Ka2h-fPgM0keJ20Krkd8fCVSAHMGDxzEF9D-XJLPpiWysY&usqp=CAU" alt="System Engineer">
                </div>
                System Engineer
            </a>
        </div>
    </div>
</body>
</html>
