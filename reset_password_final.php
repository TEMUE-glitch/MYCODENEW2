<?php
// Include database connection
include("db_connect.php"); 

session_start();

// Ensure the user was authenticated in the previous step
if (!isset($_SESSION['reset_user_id'])) {
    // If no ID is in the session, they must go back to verify
    header("Location: forgot_password.php");
    exit();
}

$user_id = $_SESSION['reset_user_id'];
$message = "";
$is_success = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (empty($newPassword) || empty($confirmPassword)) {
        $message = "Please fill in both password fields.";
    } elseif ($newPassword !== $confirmPassword) {
        $message = "The new password and confirmation password do not match.";
    } else {
        // 1. Hash the new password securely
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

        // 2. Update the password in the database
        $update_stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
        $update_stmt->bind_param("si", $hashedPassword, $user_id);

        if ($update_stmt->execute()) {
            $message = "Your password has been successfully reset! You can now log in.";
            $is_success = true;
            // 3. Clear the temporary session variable for security
            unset($_SESSION['reset_user_id']); 
        } else {
            $message = "An error occurred while updating your password. Please try again.";
        }
        $update_stmt->close();
    }
}

if (isset($conn)) {
    $conn->close();
}
?>

<!doctype html>
<html lang="en">
<head>
    <title>Reset Password - Final</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Re-use your mainform-section styles from login.php */
        .mainform-section {
            background-image: url('pictures & videos/468323634_122129780420490376_8883633923223321804_n.jpg'); 
            background-repeat: no-repeat;
            background-size: cover;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        form {
            background-color: #ffffff;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 5px 15px rgba(0, 123, 255, 0.1);
            max-width: 450px; 
            width: 100%;
        }
    </style>
</head>
<body>
<main>
    <div class="mainform-section">
        <form class="shadow-lg" method="POST" action="reset_password_final.php">
            <h4 class="text-center mb-4">Set New Password</h4>

            <?php if (!empty($message)): ?>
                <div class="alert alert-<?= $is_success ? 'success' : 'danger' ?> text-center" role="alert">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php if (!$is_success): ?>
                <div class="mb-3 input-group">
                    <span class="input-group-text"><i class="fas fa-key"></i></span>
                    <input type="password" class="form-control" name="new_password" placeholder="New Password" required>
                </div>
                
                <div class="mb-3 input-group">
                    <span class="input-group-text"><i class="fas fa-key"></i></span>
                    <input type="password" class="form-control" name="confirm_password" placeholder="Confirm New Password" required>
                </div>

                <button type="submit" class="btn btn-primary w-100 btn-bold"><strong>RESET PASSWORD</strong></button>
            <?php endif; ?>
            
            <div class="text-center mt-3">
                <a href="login.php" class="text-decoration-none fw-bold">Return to Login</a>
            </div>
        </form>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>