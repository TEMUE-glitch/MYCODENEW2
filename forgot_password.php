<?php
// Include database connection
include("db_connect.php"); 

session_start(); // Start session to temporarily store the user ID

$message = ""; 
$email = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $_POST['email'] ?? '';
    $rawCode = $_POST['security_code'] ?? '';

    if (empty($email) || empty($rawCode)) {
        $message = "Please enter both your email and security code.";
    } else {
        // 1. Fetch user data using the email address
        // Note: You must have an 'email' column in your 'users' table.
        $stmt = $conn->prepare("SELECT id, security_code FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            $hashedCode = $user['security_code'];
            
            // 2. Verify the raw code against the hashed code
            if (password_verify($rawCode, $hashedCode)) {
                // Code is correct! Store the user ID in the session temporarily.
                $_SESSION['reset_user_id'] = $user['id'];
                
                // Immediately redirect to the final password reset form
                header("Location: reset_password_final.php");
                exit();

            } else {
                // Generic error message to prevent revealing which piece of info was wrong
                $message = "Invalid email or security code.";
            }
        } else {
            // Prevent user enumeration by giving a generic message
            $message = "Invalid email or security code.";
        }

        $stmt->close();
    }
    
    if (isset($conn)) {
        $conn->close();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <title>Forgot Password - Verification</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* Re-use your mainform-section styles from login.php */
        .mainform-section {
        background-image: url('pictures & videos/schoolbg.jpg'); 
        background-repeat: no-repeat;
        background-size: cover;
        background-attachment: fixed;
        background-position: center center;
        min-height: 100vh;
        display: flex;
        justify-content: center;
        align-items: center;
        padding: 60px 15px;
    }

        form {
            background-color: rgba(255, 255, 255, 0.75); 
            border-radius: 25px;                         
            border: 1px solid rgba(255, 255, 255, 0.4);  
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);   
            z-index: 2;
            position: relative;
            width: 100%;
            max-width: 600px;
        }
    </style>
</head>
<body>
<main>
    <div class="mainform-section">
        <form class="shadow-lg" method="POST" action="forgot_password.php">
            <h4 class="text-center mb-4">Password Reset Verification</h4>
            <p class="text-center text-secondary">Enter your email address and security code to proceed.</p>

            <?php if (!empty($message)): ?>
                <div class="alert alert-danger text-center" role="alert">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                <input type="email" class="form-control" name="email" placeholder="Email Address" required value="<?= htmlspecialchars($email) ?>">
            </div>

            <div class="mb-3 input-group">
                <span class="input-group-text"><i class="fas fa-key"></i></span>
                <input type="password" class="form-control" name="security_code" placeholder="Security Code/Secret Answer" required>
            </div>

            <button type="submit" class="btn btn-primary w-100 btn-bold"><strong>VERIFY</strong></button>

            <div class="text-center mt-3">
                <a href="login.php" class="text-decoration-none fw-bold"><i class="fas fa-chevron-left"></i> Back to Login</a>
            </div>
        </form>
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>