<?php
$host = 'localhost';
$user = 'root';
$pass = ''; // Replace with your database password if you have one
$dbname = 'binareka';

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die('Connection failed: ' . $conn->connect_error);
}
?>