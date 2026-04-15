<?php
session_start();
session_unset(); 
session_destroy();

// arahkan ke halaman loginpm
header("Location: loginpm.php");
exit();
?>
