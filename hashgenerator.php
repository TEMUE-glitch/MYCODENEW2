<?php
$raw_password = 'Superadmin123'; // Choose a temporary password
$hashed_password = password_hash($raw_password, PASSWORD_DEFAULT);
echo "Hashed Password: " . $hashed_password;
?>