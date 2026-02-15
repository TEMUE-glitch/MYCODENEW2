<?php
session_start();
include("db_connect.php"); 

$modalMessage = "";
$modalType = "danger";
$redirectToLogin = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $firstname = $_POST['firstname'] ?? '';
    $middle_initial = $_POST['middle_initial'] ?? ''; 
    $lastname = $_POST['lastname'] ?? '';
    $username = $_POST['username'] ?? '';
    $email = $_POST['email'] ?? '';
    $address = $_POST['address'] ?? '';
    $phone_number = $_POST['phone_number'] ?? '';
    $grade_section = $_POST['grade_section'] ?? ''; // *** NEW: Catch Grade & Section ***
    
    // Position is hardcoded to "Student"
    $position = "Student"; 
    
    $rawPassword = $_POST['password'] ?? '';
    $password = password_hash($rawPassword, PASSWORD_DEFAULT);

    // Re-check for required fields (Added grade_section)
    if (empty($firstname) || empty($lastname) || empty($username) || empty($email) || empty($address) || empty($phone_number) || empty($grade_section) || empty($rawPassword)) {
        $modalMessage = "All fields except M.I. are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $modalMessage = "Invalid email format.";
    } elseif (!preg_match('/^09[0-9]{9}$/', $phone_number)) { 
        $modalMessage = "Invalid phone number. It must start with '09' and be 11 digits long.";
    } elseif (strlen($rawPassword) < 8) {
        $modalMessage = "Password must be at least 8 characters long.";
    } else {
        // 1. Check if username or email already exists
        $stmt_check = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        if ($stmt_check === false) {
            $modalMessage = "Database error (check SELECT query): " . $conn->error; 
        } else {
            $stmt_check->bind_param("ss", $username, $email);
            $stmt_check->execute();
            $stmt_check->store_result();

            if ($stmt_check->num_rows > 0) {
                $modalMessage = "Username or email already exists.";
            } else {
                $stmt_check->close();
                
                // 2. INSERT into database (*** NEW: Added grade_section to query ***)
                $stmt_insert = $conn->prepare("INSERT INTO users (first_name, middle_initial, last_name, username, email, address, phone_number, position, grade_section, password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                if ($stmt_insert === false) {
                    $modalMessage = "Database error (check INSERT query): " . $conn->error;
                } else {
                    // *** NEW: Bind 10 string parameters (ssssssssss) ***
                    $stmt_insert->bind_param("ssssssssss", $firstname, $middle_initial, $lastname, $username, $email, $address, $phone_number, $position, $grade_section, $password);

                    if ($stmt_insert->execute()) {
                        $modalMessage = "Registration successful. Redirecting to login...";
                        $modalType = "success";
                        $redirectToLogin = true;
                    } else {
                        $modalMessage = "Registration failed. Please try again. Error: " . $stmt_insert->error;
                    }
                }
            }
    
            if (isset($stmt_check) && $stmt_check instanceof mysqli_stmt) {
                $stmt_check->close();
            }
            if (isset($stmt_insert) && $stmt_insert instanceof mysqli_stmt) {
                $stmt_insert->close();
            }
        }
    }

    if ($conn) {
        // Connection closed automatically
    }
}
?>

<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Sign Up</title>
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

        .split-screen {
            display: flex;
            height: 100vh;
        }

        .left-side {
            width: 100%;
            display: flex;
            justify-content: center;
            background-color: white;
            overflow-y: auto;
            padding: 2rem;
        }

        .right-side {
            display: none; 
            background: url('pictures & videos/schoolbg.jpg') center center/cover no-repeat;
            position: relative;
        }

        .right-side-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(13, 110, 253, 0.4); 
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

        @media (min-width: 992px) {
            .left-side { width: 50%; }
            .right-side { display: block; width: 50%; }
        }

        form {
            width: 100%;
            max-width: 550px;
            margin: auto;
            padding-top: 20px;
            padding-bottom: 20px;
        }

        .line {
            border: 0;
            height: 2px;
            background-color: #007bff;
            margin: 20px 0;
        }

        .input-group-text {
            background-color: #f8f9fa;
            border-right: none;
            color: #007bff;
        }

        .form-control, .form-select {
            border-left: none;
        }

        .form-control:focus, .form-select:focus {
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
        <form id="signup-form" method="POST" action="Sign-up.php">
            <div class="d-flex justify-content-center mb-3">
                <img src="pictures & videos/BNHSLOGO1.png" alt="Logo" class="img-fluid" style="max-width: 80px;">
            </div>

            <div class="text-center mb-3">
                <h4 class="fw-bold text-dark">Student Registration</h4>
                <p class="text-muted small">Create your account to borrow equipment.</p>
            </div>

            <hr class="line">
            
            <div class="row g-3">
                <div class="col-md-5 mb-3">
                    <label for="firstname" class="form-label fw-bold small text-muted">First Name <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                        <input type="text" class="form-control" id="firstname" name="firstname" placeholder="First Name" required>
                    </div>
                </div>
                
                <div class="col-md-3 mb-3">
                    <label for="middle_initial" class="form-label fw-bold small text-muted">M.I. (Optional)</label>
                    <div class="input-group">
                        <input type="text" class="form-control rounded-start" id="middle_initial" name="middle_initial" placeholder="M.I." maxlength="1">
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <label for="lastname" class="form-label fw-bold small text-muted">Last Name <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="text" class="form-control rounded-start" id="lastname" name="lastname" placeholder="Last Name" required>
                    </div>
                </div>

                <div class="col-md-12 mb-3">
                    <label for="grade_section" class="form-label fw-bold small text-muted">Grade & Section <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-users"></i></span>
                        <select name="grade_section" id="grade_section" class="form-select" required>
                            <option value="" selected disabled>Select your Grade & Section</option>
                            <option value="Grade 11 Rizal">Grade 11 Rizal</option>
                            <option value="Grade 11 Luna">Grade 11 Luna</option>
                            <option value="Grade 11 Mabini">Grade 11 Mabini</option>
                            <option value="Grade 11 Bonifacio">Grade 11 Bonifacio</option>
                            <option value="Grade 12 Plato">Grade 12 Plato</option>
                            <option value="Grade 12 Aristotle">Grade 12 Aristotle</option>
                        </select>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="username" class="form-label fw-bold small text-muted">Username <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-id-badge"></i></span>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Choose a username" required>
                    </div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="email" class="form-label fw-bold small text-muted">Email Address <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input type="email" class="form-control" id="email" name="email" placeholder="name@example.com" required>
                    </div>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="phone_number" class="form-label fw-bold small text-muted">Phone Number <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-phone"></i></span>
                        <input type="tel" class="form-control" id="phone_number" name="phone_number" placeholder="e.g. 09123456789" required>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="address" class="form-label fw-bold small text-muted">Address <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-map-marker-alt"></i></span>
                        <input type="text" class="form-control" id="address" name="address" placeholder="Complete address" required>
                    </div>
                </div>
                
                <div class="col-12 mb-4 position-relative">
                    <label for="password" class="form-label fw-bold small text-muted">Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                         <span class="input-group-text"><i class="fas fa-lock"></i></span>
                         <input type="password" class="form-control" id="password" name="password" placeholder="At least 8 characters" minlength="8" required>
                         <i class="fas fa-eye password-toggle" id="passwordToggle"></i>
                    </div>
                </div>
                
            </div>
        
            <button type="submit" class="btn btn-primary w-100 fw-bold fs-5 mt-2" id="submitBtn">REGISTER</button>

            <div class="text-center mt-4">
                <p class="text-muted">Already have an account? <a href="login.php" class="text-decoration-none text-primary fw-bold">Login here</a></p>
            </div>
        </form>
    </div>

    <div class="right-side">
        <div class="right-side-overlay">
            <h1 class="welcome-text display-4 mb-3">Join with Us</h1>
            <p class="text-white fs-5" style="text-shadow: 1px 1px 4px rgba(0,0,0,0.8);">Request and track laboratory equipment seamlessly for your TVL classes.</p>
        </div>
    </div>
</div>

<?php if (!empty($modalMessage)): ?>
<div class="modal fade" id="feedbackModal" tabindex="-1" aria-labelledby="feedbackModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-<?= $modalType === 'success' ? 'success' : 'danger' ?> text-white border-0">
                <h5 class="modal-title" id="feedbackModalLabel"><i class="fas <?= $modalType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i> <?= $modalType === 'success' ? 'Success' : 'Error' ?></h5>
            </div>
            <div class="modal-body text-center py-4 fw-bold text-dark">
                <?= htmlspecialchars($modalMessage) ?>
            </div>
            <div class="modal-footer border-0 justify-content-center">
                <?php if (!$redirectToLogin): ?>
                    <button type="button" class="btn btn-outline-secondary px-4 rounded-pill" data-bs-dismiss="modal">Close</button>
                <?php else: ?>
                    <a href="login.php" class="btn btn-success px-4 rounded-pill">Go to Login</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($modalMessage)): ?>
<script>
    const feedbackModal = new bootstrap.Modal(document.getElementById('feedbackModal'));
    feedbackModal.show();
    <?php if ($redirectToLogin): ?>
    setTimeout(() => {
        window.location.href = "login.php";
    }, 3000);
    <?php endif; ?>
</script>
<?php endif; ?>

<script>
    function handleNameInput(event) {
        let value = event.target.value;
        value = value.replace(/[^a-zA-Z\s\.\-\']/g, ''); 
        if (value.length > 0) {
            value = value.charAt(0).toUpperCase() + value.slice(1);
        }
        event.target.value = value;
    }
    document.getElementById('firstname').addEventListener('input', handleNameInput);
    document.getElementById('lastname').addEventListener('input', handleNameInput);

    function handleMiddleInitialInput(event) {
        let value = event.target.value;
        value = value.replace(/[^a-zA-Z]/g, ''); 
        if (value.length > 1) {
            value = value.slice(0, 1);
        }
        event.target.value = value.toUpperCase();
    }
    document.getElementById('middle_initial').addEventListener('input', handleMiddleInitialInput);

    function handlePhoneNumberInput(event) {
        let value = event.target.value;
        value = value.replace(/[^0-9]/g, ''); 
        if (value.length > 11) {
            value = value.slice(0, 11);
        }
        const inputField = event.target;
        if (value.length >= 2 && !value.startsWith('09')) {
             inputField.classList.add('is-invalid');
        } else {
             inputField.classList.remove('is-invalid');
        }
        event.target.value = value;
    }
    document.getElementById('phone_number').addEventListener('input', handlePhoneNumberInput);

    function handleAddressInput(event) {
        let value = event.target.value;
        value = value.replace(/(^|\s)\S/g, function(letter) {
            return letter.toUpperCase();
        });
        event.target.value = value;
    }
    document.getElementById('address').addEventListener('input', handleAddressInput);

    const passwordInput = document.getElementById('password');
    const passwordToggle = document.getElementById('passwordToggle');
    passwordToggle.addEventListener('click', () => {
        const type = passwordInput.type === "password" ? "text" : "password";
        passwordInput.type = type;
        passwordToggle.classList.toggle('fa-eye');
        passwordToggle.classList.toggle('fa-eye-slash');
    });
</script>
</body>
</html>