<?php
include("db_connect.php");
session_start();

// Check if user is logged in
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];

// 3. Fetch user's email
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

$error_msg = '';
$success_msg = '';

// Function to log actions to the audit_logs table
function log_audit_action($conn, $user, $action, $table_name, $changes) {
    $stmt = $conn->prepare("INSERT INTO audit_logs (user, action, table_name, changes) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $user, $action, $table_name, $changes);
    $stmt->execute();
    $stmt->close();
}

// Handle POST request for updating the admin's profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $edited_username = trim($_POST['edit_username'] ?? '');
    $edited_email = trim($_POST['edit_email'] ?? '');
    $edited_password = $_POST['edit_password'] ?? '';

    // Basic validation
    if (empty($edited_username) || empty($edited_email)) {
        echo json_encode(['status' => 'error', 'message' => 'Username and email are required.']);
        exit();
    }
    if (!filter_var($edited_email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid email format.']);
        exit();
    }

    // Get current details before the update for the log
    $stmt_current = $conn->prepare("SELECT username, email FROM users WHERE id = ?");
    $stmt_current->bind_param("i", $_SESSION['user_id']);
    $stmt_current->execute();
    $result_current = $stmt_current->get_result();
    $current_details = $result_current->fetch_assoc();
    $stmt_current->close();

    // Check if the username or email already exists for another user (not the current one)
    $stmt_check = $conn->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
    $stmt_check->bind_param("ssi", $edited_username, $edited_email, $_SESSION['user_id']);
    $stmt_check->execute();
    $stmt_check->store_result();
    if ($stmt_check->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Username or email is already in use by another account.']);
        exit();
    }
    $stmt_check->close();

    // Prepare and execute the update query
    $changes_log = "Updated admin profile (ID: {$_SESSION['user_id']}). ";
    $is_updated = false;

    if (!empty($edited_password)) {
        // Update with new password
        $hashed_password = password_hash($edited_password, PASSWORD_DEFAULT);
        $stmt_update = $conn->prepare("UPDATE users SET username = ?, email = ?, password = ? WHERE id = ?");
        $stmt_update->bind_param("sssi", $edited_username, $edited_email, $hashed_password, $_SESSION['user_id']);
        $changes_log .= "Password changed. ";
        $is_updated = true;
    } else {
        // Update without changing password
        $stmt_update = $conn->prepare("UPDATE users SET username = ?, email = ? WHERE id = ?");
        $stmt_update->bind_param("ssi", $edited_username, $edited_email, $_SESSION['user_id']);
    }

    // Check for changes in username or email
    if ($current_details['username'] !== $edited_username) {
        $changes_log .= "Username changed from '" . $current_details['username'] . "' to '" . $edited_username . "'. ";
        $is_updated = true;
    }
    if ($current_details['email'] !== $edited_email) {
        $changes_log .= "Email changed from '" . $current_details['email'] . "' to '" . $edited_email . "'. ";
        $is_updated = true;
    }

    if ($stmt_update->execute()) {
        // Update session username to reflect the change
        $_SESSION['username'] = $edited_username;
        if ($is_updated) {
            log_audit_action($conn, $username, 'Updated', 'users', $changes_log);
        }
        echo json_encode(['status' => 'success', 'message' => 'Profile updated successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Error updating profile: ' . $stmt_update->error]);
    }
    $stmt_update->close();
    exit();
}

// Fetch current admin details for display
$stmt_admin = $conn->prepare("SELECT id, username, email, created_at FROM users WHERE username = ? AND position = 'admin' LIMIT 1");
$stmt_admin->bind_param("s", $username);
$stmt_admin->execute();
$result_admin = $stmt_admin->get_result();
$admin_data = $result_admin->fetch_assoc();
$stmt_admin->close();

// Set user_id in session for the update logic
$_SESSION['user_id'] = $admin_data['id'];
?>
<!doctype html>
<html lang="en">
<head>
    <title>TVL-Inventory X - Admin Profile</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
    <link rel="stylesheet" href="UserAdmin-admin.css">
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
        <a href="Dashboard-admin.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>

        <div class="dropdown">
            <a href="#" class="dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#inventoryDropdown" aria-expanded="false">
                <i class="fas fa-box"></i> Manage Inventory
            </a>
            <ul id="inventoryDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="Equipment-admin.php">Equipment</a></li>
                <li><a class="dropdown-item" href="Category-admin.php">Add Category</a></li>
            </ul>
        </div>

        <div class="dropdown">
            <a href="#" class="dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#equipmentDropdown" aria-expanded="false">
                <i class="fa-solid fa-right-left"></i> Manage Borrowed and <br>Return Equipment
            </a>
            <ul id="equipmentDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="BorrowE-admin.php">Borrow Equipments</a></li>
                <li><a class="dropdown-item" href="ReturnE-admin.php">Return Equipments</a></li>
            </ul>
        </div>

        <div class="dropdown">
            <a href="#" class="dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#reportsDropdown" aria-expanded="false">
                <i class="fas fa-file-alt"></i> Manage Reports
            </a>
            <ul id="reportsDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="EquipReport-admin.php">Equipment Reports</a></li>
                <li><a class="dropdown-item" href="BorrowReport-admin.php">Borrowed Reports</a></li>
                <li><a class="dropdown-item" href="ReturnReport-admin.php">Return Reports</a></li>
            </ul>
        </div>

                <div class="dropdown">
            <a href="#" class="dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#userSettingsDropdown" aria-expanded="false">
                <i class="fas fa-users"></i> User Settings
            </a>
            <ul id="userSettingsDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="UserAdmin-admin.php">Admin</a></li>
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
                                <img src="pictures & videos/shanle.png" class="img-fluid rounded-circle mb-2" alt="Front-End Developer" width="120" height="120">
                                <h6 class="fw-bold mt-2">Shanlee June Mabazza</h6>
                                <p class="text-muted mb-1">Front-End Developer</p>
                            </div>
                            <div class="col-md-4">
                                <img src="pictures & videos/julss.png" class="img-fluid rounded-circle mb-2" alt="Back-End Developer" width="120" height="120">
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
                                <small class="text-muted">Role: Admin</small>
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
                        <span class="visually-hidden">Logging out...</span>
                    </div>
                    <p class="mt-3 mb-0 fw-bold text-dark">Logging out...</p>
                </div>
            </div>
        </div>
        <div class="main-section">
            <h2 class="mb-4 text-black">My Admin Profile</h2>
            <div class="card p-4">
                <?php if ($admin_data) : ?>
                    <div class="d-flex align-items-center mb-4">
                        <img src="pictures & videos/user-profile.png" alt="Profile Icon" style="width: 80px; height: 80px; border-radius: 50%;" class="me-4">
                        <div>
                            <h5 class="card-title text-black mb-1"><?php echo htmlspecialchars($admin_data['username']); ?></h5>
                            <p class="text-muted mb-0"><?php echo htmlspecialchars($admin_data['email']); ?></p>
                            <small class="text-muted">Account Created: <?php echo date('M d, Y', strtotime($admin_data['created_at'])); ?></small>
                        </div>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-end">
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#editAdminModal" data-id="<?php echo $admin_data['id']; ?>" data-username="<?php echo htmlspecialchars($admin_data['username']); ?>" data-email="<?php echo htmlspecialchars($admin_data['email']); ?>">
                            <i class="fas fa-user-edit me-2"></i>Edit Profile
                        </button>
                    </div>
                <?php else : ?>
                    <div class="alert alert-danger text-center">Admin account not found.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editAdminModal" tabindex="-1" aria-labelledby="editAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header ">
                    <h5 class="modal-title text-black" id="editAdminModalLabel">Edit My Profile</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="editAlertContainer"></div>
                    <form id="editAdminForm">
                        <input type="hidden" id="edit-id" name="edit_admin_id">
                        <div class="mb-3">
                            <label for="edit-username" class="form-label text-black">Username</label>
                            <input type="text" class="form-control" id="edit-username" name="edit_username" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit-email" class="form-label text-black">Email</label>
                            <input type="email" class="form-control" id="edit-email" name="edit_email" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit-password" class="form-label text-black">New Password (optional)</label>
                            <input type="password" class="form-control" id="edit-password" name="edit_password">
                            <small class="form-text text-muted">Leave blank to keep your current password.</small>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="saveAdminChangesBtn">Save Changes</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // General dropdown and logout logic
            var dropdowns = document.querySelectorAll('.dropdown-toggle');
            var dashboardLink = document.querySelector('.sidebar a.active');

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

            document.getElementById("confirmLogoutBtn").addEventListener("click", function () {
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500);
            });

            // Handle edit profile modal and form submission
            const editAdminModal = document.getElementById('editAdminModal');
            editAdminModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                const username = button.getAttribute('data-username');
                const email = button.getAttribute('data-email');
                const modalUsernameInput = editAdminModal.querySelector('#edit-username');
                const modalEmailInput = editAdminModal.querySelector('#edit-email');

                modalUsernameInput.value = username;
                modalEmailInput.value = email;
            });

            document.getElementById('saveAdminChangesBtn').addEventListener('click', function (event) {
                event.preventDefault();

                const form = document.getElementById('editAdminForm');
                const formData = new FormData(form);
                formData.append('action', 'edit');

                const alertContainer = document.getElementById('editAlertContainer');
                alertContainer.innerHTML = '';

                fetch('UserAdmin-admin.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            alertContainer.innerHTML = `<div class="alert alert-success">${data.message}</div>`;
                            setTimeout(() => {
                                var modal = bootstrap.Modal.getInstance(editAdminModal);
                                modal.hide();
                                location.reload();
                            }, 1000);
                        } else {
                            alertContainer.innerHTML = `<div class="alert alert-danger">${data.message}</div>`;
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alertContainer.innerHTML = `<div class="alert alert-danger">An unexpected error occurred. Please try again.</div>`;
                    });
            });
        });
    </script>
</body>
</html>