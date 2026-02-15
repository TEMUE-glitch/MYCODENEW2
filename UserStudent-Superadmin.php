<?php
include("db_connect.php"); // Make sure db_connect.php establishes $conn
session_start();

// 1. SECURITY CHECK: Only Super-Admin can access this page
if (!isset($_SESSION['username']) || strtolower($_SESSION['position']) !== 'super-admin') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$modalMessage = '';
$modalType = 'danger';

// Re-establish connection for audit logging if it was closed previously
if (!$conn->ping()) {
    $conn = new mysqli($servername, $dbusername, $dbpassword, $dbname);
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
}

// Function to log actions to the audit_logs table (MUST BE DEFINED HERE)
function log_audit_action($conn, $user, $action, $table_name, $changes) {
    // Assuming you have an audit_logs table set up
    $stmt = $conn->prepare("INSERT INTO audit_logs (user, action, table_name, changes) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $user, $action, $table_name, $changes);
    $stmt->execute();
    $stmt->close();
}

// 2. HANDLE POST REQUESTS (Including EDIT/UPDATE)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Re-establish connection for POST request handling
    if (!$conn->ping()) {
        $conn = new mysqli($servername, $dbusername, $dbpassword, $dbname);
    }

    if ($action === 'edit_student') {
        $student_id = $_POST['edit_student_id'] ?? 0;
        $firstname = trim($_POST['edit_firstname'] ?? '');
        $lastname = trim($_POST['edit_lastname'] ?? '');
        $new_username = trim($_POST['edit_username'] ?? '');
        $email = trim($_POST['edit_email'] ?? '');
        $address = trim($_POST['edit_address'] ?? '');
        $phone_number = trim($_POST['edit_phone_number'] ?? '');

        // Basic Validation
        if (empty($firstname) || empty($lastname) || empty($new_username) || empty($email)) {
            $modalMessage = "All required fields must be filled.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $modalMessage = "Invalid email format.";
        } else {
            // Check for duplicate username or email that is NOT the current user
            $stmt_check = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
            $stmt_check->bind_param("ssi", $new_username, $email, $student_id);
            $stmt_check->execute();
            $stmt_check->store_result();
            
            if ($stmt_check->num_rows > 0) {
                $modalMessage = "Username or email is already in use by another user.";
            } else {
                // Perform the UPDATE
                $stmt_update = $conn->prepare("UPDATE users SET first_name=?, last_name=?, username=?, email=?, address=?, phone_number=? WHERE id=? AND position='student'");
                $stmt_update->bind_param("ssssssi", $firstname, $lastname, $new_username, $email, $address, $phone_number, $student_id);

                if ($stmt_update->execute()) {
                    $modalMessage = "Student account ID {$student_id} details updated successfully.";
                    $modalType = 'success';
                    log_audit_action($conn, $username, 'Updated', 'users', "Updated student details for ID: {$student_id}");
                } else {
                    $modalMessage = "Database error: Could not update student account details. Error: " . $stmt_update->error;
                }
                $stmt_update->close();
            }
            $stmt_check->close();
        }
    }
    // Implement other actions (reset_password, activate/deactivate) here later
}

// 3. FETCH DATA: Get all 'student' users for the table display
// Re-establish connection before fetching data
if (!$conn->ping()) {
    $conn = new mysqli($servername, $dbusername, $dbpassword, $dbname);
}

$student_users = [];
$sql_fetch = "SELECT id, first_name, last_name, username, email, phone_number, created_at, is_active, address FROM users WHERE position = 'student' ORDER BY created_at DESC";
$result_fetch = $conn->query($sql_fetch);

if ($result_fetch) {
    while ($row = $result_fetch->fetch_assoc()) {
        $row['is_active'] = $row['is_active'] ?? 1; // Default to active if column is not set
        $student_users[] = $row;
    }
} else {
    error_log("Error fetching student users: " . $conn->error);
}

// 4. Fetch user's email (for the profile settings modal)
$userEmail = '';
$sqlEmail = "SELECT email FROM users WHERE username = ?";
$stmt = $conn->prepare($sqlEmail);
$stmt->bind_param("s", $username);
$stmt->execute();
$resultEmail = $stmt->get_result();

if ($resultEmail && $rowEmail = $resultEmail->fetch_assoc()) {
    $userEmail = $rowEmail['email'];
} else {
    error_log("Error fetching user email: " . $conn->error);
}
$stmt->close();

// 5. Cleanup connection
if ($conn) {
    $conn->close();
}
?>
<!doctype html>
<html lang="en">
<head>
    <title>TVL-Inventory X - Manage Students</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
    <style>
        /* CSS COPIED FROM Dashboard-Superadmin.php */
        body {
            background-color: black;
            color: white;
            display: flex;
            height: 100vh;
            margin: 0;
            overflow: hidden;
            font-family: Arial, sans-serif;
        }

        .profile-section {
            display: flex;
            align-items: center;
            padding: 20px;
            margin-bottom: 30px;
            border-radius: 10px;
        }

        .profile-section img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: 15px;
            object-fit: cover;
        }

        .profile-info {
            color: white;
        }

        .profile-info .name {
            font-size: 16px;
            font-weight: bold;
        }

        .profile-info .status {
            font-size: 12px;
            color: #28a745;
            /* Green color for online status */
        }

        .sidebar {
            width: 20vw;
            height: 100vh;
            background-color: rgb(45, 45, 45);
            position: fixed;
            top: 0;
            left: 0;
            display: flex;
            flex-direction: column;
            padding-top: 20px;
            transition: all 0.3s ease-in-out;
        }

        .sidebar .logo-container {
            display: flex;
            justify-content: center;
            margin-bottom: 30px;
        }

        .sidebar .logo-container img {
            width: 60%;
            border-radius: 10px;
        }

        .sidebar a {
            text-decoration: none;
            color: white;
            font-size: 14px;
            padding: 15px;
            text-align: left;
            margin-bottom: 10px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: background-color 0.3s ease;
        }
        
        /* Active link style adjusted for sidebar structure */
        .sidebar a.active {
            background-color: #3a3a3a; /* Subtle difference for active state */
        }

        .sidebar a i {
            font-size: 22px;
        }

        .sidebar a:hover {
            background-color: #3a3a3a;
        }
        
        .list-unstyled { padding-left: 0; }
        .list-unstyled li a { padding-left: 30px; }
        .dropdown-toggle { text-align: left; width: 100%; border: none; background: none; }
        .dropdown-item.active { background-color: #007bff; }

        .main-content {
            margin-left: 20vw;
            padding: 20px;
            width: 80vw;
            height: 100vh;
            background-color: rgb(150, 144, 144);
            box-sizing: border-box;
        }

        .header {
            background-color: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
            display: flex;
            justify-content: flex-end; /* Only show items on the right */
            align-items: center;
            padding: 10px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .header .icons {
            display: flex;
            gap: 15px;
        }

        .header .icons i {
            font-size: 20px;
            cursor: pointer;
            transition: transform 0.2s ease, color 0.3s ease;
        }

        .header .icons i:hover {
            transform: translateY(-5px);
            color: #ffffff;
        }

        .main-section {
            background-color: #edebeb;
            border-radius: 10px;
            padding: 20px;
            /* Adjusted height to give more vertical space */
            height: calc(100vh - 120px);
            color: white;
            overflow-y: auto;
        }
        
        .modal-body {
            color: black;
        }

        .modal-header .modal-title {
            color: black;
        }
        
        /* Specific styles for the table content on this page */
        .main-section h2, .main-section h5, .main-section label, .main-section table th, .main-section table td {
            color: black; 
        }
        .data-table { 
            overflow-x: auto; 
        }
        .status-badge { 
            font-weight: bold; 
        }

    </style>
</head>

<body>
    <div class="sidebar">
        <div class="profile-section d-flex align-items-center">
            <img src="pictures & videos/user-profile.png" alt="Profile Logo" class="me-3" style="width: 70px; height: 70px;">
            <div class="profile-info">
                <div class="name">
                    <?php echo htmlspecialchars($username); ?>
                </div>
                <div class="status d-flex align-items-center">
                    <span class="status-indicator bg-success rounded-circle me-2"></span>
                    <span>Online</span>
                </div>
            </div>
        </div>
        <hr style="border-color: white; margin-top: 10px;">
        
        <a href="Dashboard-Superadmin.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>

        <div class="dropdown">
            <a href="#" class="dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#reportsDropdown" aria-expanded="false">
                <i class="fas fa-file-alt"></i> Manage Reports
            </a>
            <ul id="reportsDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="EquipReport-Superadmin.php">Equipment Reports</a></li>
                <li><a class="dropdown-item" href="BorrowReport-Superadmin.php">Borrowed Reports</a></li>
                <li><a class="dropdown-item" href="ReturnReport-Superadmin.php">Return Reports</a></li>
            </ul>
        </div>

        <div class="dropdown">
            <a href="#" class="dropdown-toggle active" data-bs-toggle="collapse" data-bs-target="#userSettingsDropdown" aria-expanded="true">
                <i class="fas fa-users"></i> User Settings
            </a>
            <ul id="userSettingsDropdown" class="collapse list-unstyled show">
                <li><a class="dropdown-item active" href="UserStudent-Superadmin.php">Manage Students</a></li>
                <li><a class="dropdown-item" href="UserAdmin-Superadmin.php">Manage Admins</a></li>
                <li><a class="dropdown-item" href="UserSuperAdmin-Mgmt.php">Super-Admin Access</a></li>
            </ul>
        </div>

        <div class="dropdown">
            <a href="#" class="dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#auditLogsDropdown" aria-expanded="false">
                <i class="fas fa-clipboard-list"></i> Audit Logs
            </a>
            <ul id="auditLogsDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="ActLog-admin.php">Activity Log</a></li>
            </ul>
        </div>

        <a href="#" data-bs-toggle="modal" data-bs-target="#staticBackdrop"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>

    <div class="main-content">
        <div class="header">
             <div class="icons">
                <div class="dropdown">
                    <button class="btn dropdown-toggle text-white" type="button" id="adminDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="background: none; border: none; padding: 0;">
                        <?php echo htmlspecialchars($username); ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="adminDropdown">
                        <li>
                            <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#profileSettingsModal">
                                <i class="fas fa-cogs me-2"></i> Settings
                            </a>
                        </li>
                         <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li>
                            <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#infoModal">
                                <i class="fa-solid fa-circle-info me-2"></i> About
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
        
        <div class="modal fade" id="staticBackdrop" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-light text-black">
                        <h1 class="modal-title fs-5">Logged out?</h1>
                    </div>
                    <div class="modal-body text-dark">
                        Are you sure you want to log out?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button id="confirmLogoutBtn" class="btn btn-danger">Log out</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="loadingModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content d-flex flex-column align-items-center justify-content-center p-4">
                    <div class="spinner-border text-danger" style="width: 3rem; height: 3rem;" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3 mb-0 fw-bold text-dark">Logging out...</p>
                </div>
            </div>
        </div>
        
        <div class="modal fade" id="profileSettingsModal" tabindex="-1" aria-labelledby="profileSettingsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4">
                    <div class="modal-header">
                        <h5 class="modal-title text-black" id="profileSettingsModalLabel">User Information and Settings</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-black">
                        <div class="d-flex align-items-center mb-3">
                            <img src="pictures & videos/user-profile.png" alt="User Profile" class="me-3" style="width: 60px; height: 60px; border-radius: 50%;">
                            <div>
                                <h6 class="fw-bold mb-0">Username: <?php echo htmlspecialchars($username); ?></h6>
                                <small class="text-muted">Role: Super-Admin</small>
                            </div>
                        </div>
                        <hr>
                        <p class="fw-bold">Account Details:</p>
                        <div class="row">
                            <div class="col-12 mb-2">
                                <label for="emailInput" class="form-label">Email Address</label>
                                <input type="email" class="form-control" id="emailInput" value="<?php echo htmlspecialchars($userEmail); ?>" disabled>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="modal fade" id="infoModal" tabindex="-1" aria-labelledby="infoModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content rounded-4">
                    <div class="modal-header">
                        <h5 class="modal-title text-black" id="infoModalLabel">About the Development Team</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row text-center">
                            <div class="col-md-4">
                                <img src="pictures & videos/shanle.png" class="img-fluid rounded-circle mb-2" alt="Back-End Developer" width="120" height="120">
                                <h6 class="fw-bold mt-2">Shanlee June Mabazza</h6>
                                <p class="text-muted mb-1">Front-End Developer</p>
                            </div>

                            <div class="col-md-4">
                                <img src="pictures & videos/julss.png" class="img-fluid rounded-circle mb-2" alt="Front-End Developer" width="120" height="120">
                                <h6 class="fw-bold mt-2">Julius Resmed Q. Aberin</h6>
                                <p class="text-muted mb-1">Back-End Developer</p>
                            </div>

                            <div class="col-md-4">
                                <img src="pictures & videos/roc.jpg" class="img-fluid rounded-circle mb-2" alt="Documentation" width="120" height="120">
                                <h6 class="fw-bold mt-2">Johnella Roc</h6>
                                <p class="text-muted mb-1">Documentation</p>
                            </div>
                        </div>
                        <hr>
                        <div class="mt-3 px-2">
                            <p class="text-center text-black">
                                <strong>TVL Equipment Management System</strong> is a comprehensive platform designed to track, manage, and monitor all equipment inventory for Technical-Vocational-Livelihood departments. This system provides secure login, inventory operations, and real-time tracking to help schools maintain accurate records and streamline equipment handling.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>


        <div class="main-section py-4">
            <h2 class="mb-4 text-black">Student User Management</h2>
            <div class="card p-4 shadow rounded-4" style="background-color: white; border: none;">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="card-title text-black mb-0">List of Registered Students (<?php echo count($student_users); ?>)</h5>
                </div>
                <hr>
                
                <div class="data-table">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Joined</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($student_users)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted">No student accounts found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($student_users as $student): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($student['id']); ?></td>
                                        <td><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></td>
                                        <td><?php echo htmlspecialchars($student['username']); ?></td>
                                        <td><?php echo htmlspecialchars($student['email']); ?></td>
                                        <td><?php echo htmlspecialchars($student['phone_number']); ?></td>
                                        <td><?php echo date('Y-m-d', strtotime($student['created_at'])); ?></td>
                                        <td>
                                            <?php if ($student['is_active'] == 1): ?>
                                                <span class="badge bg-success status-badge">Active</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger status-badge">Deactivated</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-info edit-btn" title="Edit Student" 
                                                data-bs-toggle="modal" data-bs-target="#editStudentModal" 
                                                data-id="<?php echo $student['id']; ?>"
                                                data-firstname="<?php echo htmlspecialchars($student['first_name']); ?>"
                                                data-lastname="<?php echo htmlspecialchars($student['last_name']); ?>"
                                                data-username="<?php echo htmlspecialchars($student['username']); ?>"
                                                data-email="<?php echo htmlspecialchars($student['email']); ?>"
                                                data-address="<?php echo htmlspecialchars($student['address'] ?? ''); ?>"
                                                data-phone="<?php echo htmlspecialchars($student['phone_number']); ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm btn-warning" title="Reset Password"><i class="fas fa-key"></i></button>
                                            
                                            <?php if ($student['is_active'] == 1): ?>
                                                <button class="btn btn-sm btn-danger" title="Deactivate Account"><i class="fas fa-user-slash"></i></button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-success" title="Activate Account"><i class="fas fa-user-check"></i></button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editStudentModal" tabindex="-1" aria-labelledby="editStudentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content rounded-4">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="editStudentModalLabel"><i class="fas fa-edit me-2"></i> Edit Student Details</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form id="editStudentForm" method="POST" action="UserStudent-Superadmin.php">
                        <input type="hidden" name="action" value="edit_student">
                        <input type="hidden" name="edit_student_id" id="edit_student_id">

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="edit_firstname" class="form-label text-black">First Name</label>
                                <input type="text" class="form-control" id="edit_firstname" name="edit_firstname" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="edit_lastname" class="form-label text-black">Last Name</label>
                                <input type="text" class="form-control" id="edit_lastname" name="edit_lastname" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="edit_username" class="form-label text-black">Username</label>
                                <input type="text" class="form-control" id="edit_username" name="edit_username" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="edit_email" class="form-label text-black">Email Address</label>
                                <input type="email" class="form-control" id="edit_email" name="edit_email" required>
                            </div>
                        </div>
                         <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="edit_address" class="form-label text-black">Address</label>
                                <input type="text" class="form-control" id="edit_address" name="edit_address" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="edit_phone_number" class="form-label text-black">Phone Number (11 digits)</label>
                                <input type="tel" class="form-control" id="edit_phone_number" name="edit_phone_number" required maxlength="11" oninput="this.value=this.value.replace(/[^0-9]/g,'');">
                            </div>
                        </div>
                        <div class="text-end mt-3">
                            <button type="submit" class="btn btn-info"><i class="fas fa-save me-2"></i> Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (!empty($modalMessage)): ?>
    <div class="modal fade" id="feedbackModal" tabindex="-1" aria-labelledby="feedbackModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4">
                <div class="modal-header bg-<?= $modalType === 'success' ? 'success' : 'danger' ?> text-white">
                    <h5 class="modal-title" id="feedbackModalLabel"><?= $modalType === 'success' ? 'Success' : 'Error' ?></h5>
                </div>
                <div class="modal-body text-center text-black">
                    <?= htmlspecialchars($modalMessage) ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
             // Show feedback modal if PHP message exists
            <?php if (!empty($modalMessage)): ?>
                const feedbackModal = new bootstrap.Modal(document.getElementById('feedbackModal'));
                feedbackModal.show();
            <?php endif; ?>
            
            // JavaScript to populate the Edit Modal
            const editButtons = document.querySelectorAll('.edit-btn');
            
            editButtons.forEach(button => {
                button.addEventListener('click', function() {
                    document.getElementById('edit_student_id').value = this.dataset.id;
                    document.getElementById('edit_firstname').value = this.dataset.firstname;
                    document.getElementById('edit_lastname').value = this.dataset.lastname;
                    document.getElementById('edit_username').value = this.dataset.username;
                    document.getElementById('edit_email').value = this.dataset.email;
                    document.getElementById('edit_address').value = this.dataset.address;
                    document.getElementById('edit_phone_number').value = this.dataset.phone;
                });
            });

            // Input Validation/Formatting functions (reused from Sign-up)
            
            function handleNameInput(event) {
                let value = event.target.value;
                value = value.replace(/[^a-zA-Z\s]/g, ''); 
                if (value.length > 0) {
                    value = value.charAt(0).toUpperCase() + value.slice(1);
                }
                event.target.value = value;
            }
            document.getElementById('edit_firstname').addEventListener('input', handleNameInput);
            document.getElementById('edit_lastname').addEventListener('input', handleNameInput);

            function handleAddressInput(event) {
                let value = event.target.value.toLowerCase();
                value = value.replace(/(^|\s)\S/g, function(letter) {
                    return letter.toUpperCase();
                });
                event.target.value = value;
            }
            document.getElementById('edit_address').addEventListener('input', handleAddressInput);
            
            // Logout logic (Copied from Dashboard-Superadmin.php)
            document.getElementById("confirmLogoutBtn").addEventListener("click", function () {
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500);
            });
            
            // Dropdown control logic (Copied from Dashboard-Superadmin.php)
            var dropdowns = document.querySelectorAll('.dropdown-toggle');
            var manageStudentsLink = document.querySelector('.dropdown-item.active[href="UserStudent-Superadmin.php"]');

            if (manageStudentsLink) {
                 // Close other collapses when a main dropdown is clicked
                dropdowns.forEach(function (dropdown) {
                    dropdown.addEventListener('click', function () {
                        var target = this.getAttribute('data-bs-target');
                        document.querySelectorAll('.collapse').forEach(el => {
                            if (el !== document.querySelector(target)) {
                                el.classList.remove('show');
                            }
                        });
                    });
                });
            }
        });
    </script>
</body>
</html>