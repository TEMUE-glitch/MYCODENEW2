<?php
session_start(); 

include("db_connect.php"); 

$modalMessage = ""; 
$loginSuccess = false; 
$redirectUrl = ""; 

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username'] ?? ''); 
    $rawPassword = $_POST['password'] ?? '';

    // 1. Input Validation
    if (empty($username) || empty($rawPassword)) {
        $modalMessage = "Please enter both username and password.";
    } else {
        // 2. Fetch User
        // *** CHANGE 1: Added 'account_status' to the SELECT query ***
        // 1. Fetch User (Notice we added requires_password_change here)
    // 1. Fetch User (Notice we added requires_password_change here)
    $stmt = $conn->prepare("SELECT id, username, password, position, account_status, requires_password_change FROM users WHERE username = ?");
    
    if ($stmt === false) {
        $modalMessage = "A system error occurred. Please try again later.";
    } else {
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // 2. Verify Password
            if (password_verify($rawPassword, $user['password'])) {
                
                // 3. Check if account is inactive
                if (isset($user['account_status']) && $user['account_status'] === 'inactive') {
                    $modalMessage = "Your account has been deactivated. Please contact the Super Admin.";
                } else {
                    // 4. Login Successful! Set standard session variables
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['position'] = $user['position']; 
                    
                    // ==========================================
                    // 5. CHECK FOR PASSWORD CHANGE REQUIREMENT
                    // ==========================================
                    if (isset($user['requires_password_change']) && $user['requires_password_change'] == 1) {
                        $_SESSION['must_change_password'] = true; 
                    }
                    // ==========================================
                    
                    // 6. RESTORED LOADING SCREEN LOGIC
                    $loginSuccess = true;
                    $role = strtolower(trim($user['position'])); 
                    
                    if ($role === 'super-admin') {
                        $redirectUrl = "Dashboard-Superadmin.php"; 
                    } elseif ($role === 'admin') { 
                        $redirectUrl = "Dashboard-admin.php"; 
                    } else {
                        $redirectUrl = "StudentBorrow.php"; 
                    }
                }

            } else {
                $modalMessage = "Incorrect password.";
            }
        } else {
            $modalMessage = "Username not found.";
        }
        $stmt->close();
    }
    }

    if (isset($conn)) {
        $conn->close();
    }
}
?>

<!doctype html>
<html lang="en">
<head>
    <title>TVL-Inventory X - Login</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

    <style>
        html, body {
            height: 100%;
            margin: 0;
            font-family: 'Roboto', sans-serif;
            background-color: #fff;
            overflow-x: hidden;
        }

        /* Split Screen Container */
        .split-screen {
            display: flex;
            height: 100vh;
        }

        /* Left Side: Form Area */
        .left-side {
            width: 100%;
            display: flex;
            justify-content: center;
            align-items: center;
            background-color: white;
            padding: 2rem;
        }

        /* Right Side: Image Area */
        .right-side {
            display: none; /* Hidden on mobile */
            background: url('pictures & videos/schoolbg.jpg') center center/cover no-repeat;
            position: relative;
        }

        /* Overlay to make text pop over the school image */
        .right-side-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(13, 110, 253, 0.4); /* Blue tint overlay */
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 3rem;
        }

        .welcome-text {
            color: white;
            font-weight: 800;
            text-shadow: 2px 2px 8px rgba(0,0,0,0.7);
        }

        @media (min-width: 768px) {
            .left-side { width: 45%; }
            .right-side { display: block; width: 55%; }
        }
        @media (min-width: 992px) {
            .left-side { width: 35%; }
            .right-side { display: block; width: 65%; }
        }

        /* Form Styling */
        form {
            width: 100%;
            max-width: 380px;
        }

        .line {
            border: 0;
            height: 2px;
            background-color: #007bff;
            margin: 25px 0;
        }

        .input-group-text {
            background-color: #f8f9fa;
            border-right: none;
            color: #007bff;
        }

        .form-control {
            border-left: none;
        }

        .form-control:focus {
            box-shadow: none;
            border-color: #ced4da;
        }

        .input-group:focus-within {
            box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.25);
            border-radius: 0.375rem;
        }

        .btn-primary {
            background-color: #007bff;
            border-color: #007bff;
            padding: 12px;
            border-radius: 8px;
        }

        .btn-primary:hover {
            background-color: #0056b3;
            border-color: #0056b3;
        }

        .password-toggle {
            cursor: pointer;
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 100;
            color: #6c757d;
        }
    </style>
</head>

<body>

<div class="split-screen">
    <div class="left-side">
        <form method="POST" action="login.php">
            <div class="d-flex justify-content-center mb-3">
                <img src="pictures & videos/BNHSLOGO1.png" alt="Logo" class="img-fluid" style="max-width: 90px;">
            </div>

            <div class="text-center mb-4">
                <h4 class="fw-bold text-dark">Welcome Back</h4>
                <p class="text-muted small">TVL Equipment Management System</p>
            </div>

            <hr class="line">

            <div class="mb-4">
                <label for="username" class="form-label fw-bold small text-muted text-uppercase">Username</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                    <input type="text" class="form-control form-control-lg" name="username" id="username" placeholder="Enter your username" required>
                </div>
            </div>

            <div class="mb-4 position-relative">
                <label for="password" class="form-label fw-bold small text-muted text-uppercase">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" class="form-control form-control-lg" name="password" id="password" placeholder="Enter your password" required>
                    <i class="fas fa-eye password-toggle" id="passwordToggle"></i>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 fw-bold fs-5 shadow-sm mt-2" id="livebtn">LOGIN</button>

            <div class="text-center mt-4 pt-2">
                <p class="text-muted">
                    Don't have an account? 
                    <a href="Sign-up.php" class="text-decoration-none text-primary fw-bold">Sign up</a>
                </p>
            </div>
        </form>
    </div>

    <div class="right-side">
        <div class="right-side-overlay">
            <h1 class="welcome-text display-3 mb-3">Bantay National High School</h1>
            <p class="text-white fs-4" style="text-shadow: 1px 1px 4px rgba(0,0,0,0.8);">Technical-Vocational-Livelihood<br>Equipment Management System</p>
        </div>
    </div>
</div>

<?php if (!empty($modalMessage)): ?>
<div class="modal fade" id="errorModal" tabindex="-1" aria-labelledby="errorModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white border-0">
                <h5 class="modal-title" id="errorModalLabel"><i class="fas fa-exclamation-circle me-2"></i> Error</h5>
            </div>
            <div class="modal-body text-center py-4 fw-bold text-dark">
                <?= htmlspecialchars($modalMessage) ?>
            </div>
            <div class="modal-footer border-0 justify-content-center">
                <a href="login.php" class="btn btn-outline-danger px-4 rounded-pill">Try Again</a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($loginSuccess)): ?>
<div class="modal fade" id="loadingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content text-center border-0 shadow">
            <div class="modal-body d-flex flex-column align-items-center justify-content-center py-5">
                <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-3 mb-0 fw-bold text-dark fs-5">Authenticating...</p>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const passwordInput = document.getElementById('password');
    const passwordToggle = document.getElementById('passwordToggle');

    passwordToggle.addEventListener('click', () => {
        const type = passwordInput.type === "password" ? "text" : "password";
        passwordInput.type = type;
        passwordToggle.classList.toggle('fa-eye');
        passwordToggle.classList.toggle('fa-eye-slash');
    });
</script>

<script>
    <?php if (!empty($modalMessage)): ?>
        const errorModal = new bootstrap.Modal(document.getElementById('errorModal'));
        errorModal.show();
    <?php endif; ?>

    <?php if (!empty($loginSuccess) && !empty($redirectUrl)): ?>
        const loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
        loadingModal.show();

        setTimeout(() => {
            window.location.href = "<?= $redirectUrl ?>";
        }, 1500); 
    <?php endif; ?>
</script>
</body>
</html>