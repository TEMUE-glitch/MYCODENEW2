<?php
include("db_connect.php");
session_start();

// 1. SECURITY CHECK: Only Super-Admin can access this page
if (!isset($_SESSION['username']) || strtolower($_SESSION['position']) !== 'super-admin') {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$modalMessage = '';
$modalType = 'danger';

// Function to log actions to the audit_logs table
function log_audit_action($conn, $user, $action, $table_name, $changes) {
    // Assuming you have an audit_logs table set up
    $stmt = $conn->prepare("INSERT INTO audit_logs (user, action, table_name, changes) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $user, $action, $table_name, $changes);
    $stmt->execute();
    $stmt->close();
}

// 2. HANDLE POST REQUEST: ADD NEW ADMIN (FIXED: Added account_status and middle_initial)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_admin') {
    $firstname = trim($_POST['firstname'] ?? '');
    $middle_initial = trim($_POST['middle_initial'] ?? ''); // <-- ADDED: Collect Middle Initial
    $lastname = trim($_POST['lastname'] ?? '');
    $new_username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $rawPassword = $_POST['password'] ?? '';
    
    // Position is fixed to 'admin', status defaults to 'active'
    $position = 'admin';
    $status = 'active'; // The default status for new accounts

    // Validation (Updated to include middle_initial)
    if (empty($firstname) || empty($middle_initial) || empty($lastname) || empty($new_username) || empty($email) || empty($rawPassword)) {
        $modalMessage = "All required fields must be filled.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $modalMessage = "Invalid email format.";
    } elseif (strlen($rawPassword) < 8 || !preg_match('/[A-Z]/', $rawPassword) || !preg_match('/[0-9]/', $rawPassword) || !preg_match('/[^a-zA-Z0-9]/', $rawPassword)) {
        $modalMessage = "Password does not meet the requirements.";
    } else {
        // Check for existing username or email
        $stmt_check = $conn->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt_check->bind_param("ss", $new_username, $email);
        $stmt_check->execute();
        $stmt_check->store_result();
        
        if ($stmt_check->num_rows > 0) {
            $modalMessage = "Username or email is already in use.";
        } else {
            // Insert new Admin: NOW INCLUDES 'middle_initial' and 'account_status'
           // Insert new Admin (includes 'requires_password_change' flag)
            $hashed_password = password_hash($rawPassword, PASSWORD_DEFAULT);
            $requires_change = 1; // 1 means they MUST change it
            $stmt_insert = $conn->prepare("INSERT INTO users (first_name, middle_initial, last_name, username, email, address, phone_number, position, account_status, requires_password_change, password) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"); 
            $stmt_insert->bind_param("sssssssssis", $firstname, $middle_initial, $lastname, $new_username, $email, $address, $phone_number, $position, $status, $requires_change, $hashed_password);

            if ($stmt_insert->execute()) {
                $modalMessage = "New Admin account for {$new_username} created successfully.";
                $modalType = 'success';
                // Log action
                log_audit_action($conn, $username, 'Created', 'users', "Created new admin account: ID {$stmt_insert->insert_id}, Username: {$new_username}");
            } else {
                $modalMessage = "Database error: Could not create Admin account.";
            }
            $stmt_insert->close();
        }
        $stmt_check->close();
    }
}

// 3. HANDLE POST REQUEST: EDIT ADMIN (Updated to include middle_initial)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_admin') {
    $admin_id = intval($_POST['edit_id'] ?? 0);
    $firstname = trim($_POST['edit_firstname'] ?? '');
    $middle_initial = trim($_POST['edit_middle_initial'] ?? ''); // <-- ADDED: Collect Middle Initial
    $lastname = trim($_POST['edit_lastname'] ?? '');
    $email = trim($_POST['edit_email'] ?? '');
    $address = trim($_POST['edit_address'] ?? '');
    $phone_number = trim($_POST['edit_phone_number'] ?? '');
    $rawPassword = $_POST['edit_password'] ?? ''; 

    if ($admin_id === 0) {
        $modalMessage = "Invalid Admin ID provided for update.";
    } elseif (empty($firstname) || empty($middle_initial) || empty($lastname) || empty($email) || empty($address)) { // <-- UPDATED empty check
        $modalMessage = "All required fields must be filled.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $modalMessage = "Invalid email format.";
    } elseif (!empty($rawPassword) && (strlen($rawPassword) < 8 || !preg_match('/[A-Z]/', $rawPassword) || !preg_match('/[0-9]/', $rawPassword) || !preg_match('/[^a-zA-Z0-9]/', $rawPassword))) {
        $modalMessage = "New password does not meet the requirements.";
    } else {
        // Fetch old data for logging and comparison
        $stmt_old = $conn->prepare("SELECT first_name, middle_initial, last_name, email, address, phone_number FROM users WHERE id = ?"); // <-- UPDATED SELECT
        $stmt_old->bind_param("i", $admin_id);
        $stmt_old->execute();
        $result_old = $stmt_old->get_result();
        $old_data = $result_old->fetch_assoc();
        $stmt_old->close();

        $update_fields = [];
        $params = [];
        $types = "";
        $changes_log = [];

        // Check and prepare updates for name, email, address, phone
        $fields_to_check = [
            'first_name' => $firstname, 
            'middle_initial' => $middle_initial, // <-- ADDED: Check Middle Initial
            'last_name' => $lastname, 
            'email' => $email,
            'address' => $address, 
            'phone_number' => $phone_number
        ];
        foreach ($fields_to_check as $db_field => $new_value) {
            if ($new_value !== $old_data[$db_field]) {
                $update_fields[] = "{$db_field} = ?";
                $params[] = $new_value;
                $types .= "s";
                $changes_log[] = "{$db_field}: {$old_data[$db_field]} -> {$new_value}";
            }
        }
        
        // Handle optional password update
        if (!empty($rawPassword)) {
            $hashed_password = password_hash($rawPassword, PASSWORD_DEFAULT);
            $update_fields[] = "password = ?";
            $params[] = $hashed_password;
            $types .= "s";
            $changes_log[] = "password: changed";
        }

        if (empty($update_fields)) {
            $modalMessage = "No changes detected for Admin ID: {$admin_id}.";
            $modalType = 'warning';
        } else {
            // Append ID to the parameters list
            $params[] = $admin_id;
            $types .= "i";
            
            $sql_update = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE id = ?";
            $stmt_update = $conn->prepare($sql_update);
            
            // This is required for binding a variable number of parameters
            $bind_params = array_merge([$types], $params);
            $stmt_update->bind_param(...$bind_params);

            if ($stmt_update->execute()) {
                $modalMessage = "Admin ID: {$admin_id} updated successfully.";
                $modalType = 'success';
                // Log action
                log_audit_action($conn, $username, 'Updated', 'users', "Admin ID {$admin_id} details updated. Changes: " . implode(', ', $changes_log));
            } else {
                $modalMessage = "Database error: Could not update Admin ID: {$admin_id}.";
            }
            $stmt_update->close();
        }
    }
}

// 4. HANDLE POST REQUEST: TOGGLE ADMIN STATUS (Restored Block)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    $admin_id = intval($_POST['toggle_id'] ?? 0);
    $current_status = trim($_POST['current_status'] ?? '');
    
    if ($admin_id === 0 || !in_array($current_status, ['active', 'inactive'])) {
        $modalMessage = "Invalid request for status change.";
    } else {
        // Determine the new status (Toggle)
        $new_status = ($current_status === 'active') ? 'inactive' : 'active';
        $action_word = ($new_status === 'inactive') ? 'Deactivated' : 'Activated';

        // Update the database
        $sql_toggle = "UPDATE users SET account_status = ? WHERE id = ?";
        $stmt_toggle = $conn->prepare($sql_toggle);
        $stmt_toggle->bind_param("si", $new_status, $admin_id);
        
        if ($stmt_toggle->execute()) {
            $modalMessage = "Admin ID: {$admin_id} account has been successfully {$action_word}. New Status: {$new_status}.";
            $modalType = 'success';
            // Log action
            log_audit_action($conn, $username, $action_word, 'users', "Admin ID {$admin_id} account status changed from {$current_status} to {$new_status}");
        } else {
            $modalMessage = "Database error: Could not change status for Admin ID: {$admin_id}.";
        }
        $stmt_toggle->close();
    }
}


// 5. FETCH DATA: Get all 'admin' users for the table display (FIXED: Added account_status and middle_initial)
$admin_users = [];
$sql_fetch = "SELECT id, first_name, middle_initial, last_name, username, email, phone_number, account_status, created_at FROM users WHERE position = 'admin' ORDER BY created_at DESC"; // <-- UPDATED SELECT
$result_fetch = $conn->query($sql_fetch);

if ($result_fetch) {
    while ($row = $result_fetch->fetch_assoc()) {
        $admin_users[] = $row;
    }
} else {
    error_log("Error fetching admin users: " . $conn->error);
}

// 6. Cleanup connection
$conn->close();
?>
<!doctype html>
<html lang="en">
<head>
    <title>TVL-Inventory X - Manage Admins</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
         <link rel="stylesheet" href="UserAdmin-admin.css">
         <style>
            /* Custom CSS to show status clearly */
            .status-active { color: #198754; font-weight: bold; } /* Green */
            .status-inactive { color: #dc3545; font-weight: bold; } /* Red */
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
        <a href="Dashboard-Superadmin.php" class="active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>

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
            <a href="#" class="dropdown-toggle" data-bs-toggle="collapse" data-bs-target="#userSettingsDropdown" aria-expanded="false">
                <i class="fas fa-users"></i> User Settings
            </a>
            <ul id="userSettingsDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="UserAdmin-Superadmin.php">Manage Admins</a></li>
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

        <div class="main-section">
            <h2 class="mb-4 text-black">Admin User Management</h2>
            <div class="card p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="card-title text-black mb-0">List of System Administrators (<?php echo count($admin_users); ?>)</h5>
                    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addAdminModal">
                        <i class="fas fa-user-plus me-2"></i> Add New Admin
                    </button>
                </div>
                <hr>
                
                <div class="data-table table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($admin_users)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted">No Admin accounts found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($admin_users as $admin): ?>
                                    <tr>
                                        <td data-id="<?php echo htmlspecialchars($admin['id']); ?>"><?php echo htmlspecialchars($admin['id']); ?></td>
                                        <td data-firstname="<?php echo htmlspecialchars($admin['first_name']); ?>" 
                                            data-middleinitial="<?php echo htmlspecialchars($admin['middle_initial'] ?? ''); ?>" data-lastname="<?php echo htmlspecialchars($admin['last_name']); ?>" 
                                            data-address="<?php echo htmlspecialchars($admin['address'] ?? ''); ?>">
                                            <?php 
                                                $fullName = htmlspecialchars($admin['first_name']);
                                                if (!empty($admin['middle_initial'])) {
                                                    $fullName .= ' ' . htmlspecialchars($admin['middle_initial']) . '.';
                                                }
                                                $fullName .= ' ' . htmlspecialchars($admin['last_name']);
                                                echo $fullName;
                                            ?>
                                        </td>
                                        <td data-username="<?php echo htmlspecialchars($admin['username']); ?>"><?php echo htmlspecialchars($admin['username']); ?></td>
                                        <td data-email="<?php echo htmlspecialchars($admin['email']); ?>"><?php echo htmlspecialchars($admin['email']); ?></td>
                                        <td data-phone="<?php echo htmlspecialchars($admin['phone_number']); ?>"><?php echo htmlspecialchars($admin['phone_number']); ?></td>
                                        <td class="<?php echo ($admin['account_status'] === 'active' ? 'status-active' : 'status-inactive'); ?>"
                                            data-status="<?php echo htmlspecialchars($admin['account_status']); ?>">
                                            <?php echo ucfirst(htmlspecialchars($admin['account_status'])); ?>
                                        </td>
                                        <td><?php echo date('Y-m-d', strtotime($admin['created_at'])); ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-info edit-admin-btn" 
                                                    title="Edit Admin"
                                                    data-id="<?php echo htmlspecialchars($admin['id']); ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editAdminModal">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm toggle-status-btn <?php echo ($admin['account_status'] === 'active' ? 'btn-danger' : 'btn-success'); ?>" 
                                                    title="<?php echo ($admin['account_status'] === 'active' ? 'Deactivate Account' : 'Activate Account'); ?>"
                                                    data-id="<?php echo htmlspecialchars($admin['id']); ?>"
                                                    data-username="<?php echo htmlspecialchars($admin['username']); ?>"
                                                    data-status="<?php echo htmlspecialchars($admin['account_status']); ?>"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#toggleStatusModal">
                                                <i class="fas fa-<?php echo ($admin['account_status'] === 'active' ? 'lock' : 'unlock'); ?>"></i>
                                            </button>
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

    <div class="modal fade" id="addAdminModal" tabindex="-1" aria-labelledby="addAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title text-white" id="addAdminModalLabel"><i class="fas fa-user-plus me-2"></i> Create New Administrator Account</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="addAdminAlertContainer"></div>
                    <form id="addAdminForm" method="POST">
                        <input type="hidden" name="action" value="add_admin">
                        <div class="row">
                            <div class="col-md-5 mb-3"> <label for="firstname" class="form-label text-black">First Name</label>
                                <input type="text" class="form-control" id="firstname" name="firstname" required>
                            </div>
                            <div class="col-md-2 mb-3"> <label for="middle_initial" class="form-label text-black">M.I.</label>
                                <input type="text" class="form-control" id="middle_initial" name="middle_initial" maxlength="2" required>
                            </div>
                            <div class="col-md-5 mb-3"> <label for="lastname" class="form-label text-black">Last Name</label>
                                <input type="text" class="form-control" id="lastname" name="lastname" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="username" class="form-label text-black">Username</label>
                                <input type="text" class="form-control" id="username" name="username" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="email" class="form-label text-black">Email Address</label>
                                <input type="email" class="form-control" id="email" name="email" required>
                            </div>
                        </div>
                         <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="address" class="form-label text-black">Address</label>
                                <input type="text" class="form-control" id="address" name="address" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="phone_number" class="form-label text-black">Phone Number (11 digits)</label>
                                <input type="tel" class="form-control" id="phone_number" name="phone_number" required maxlength="11" oninput="this.value=this.value.replace(/[^0-9]/g,'');">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="password" class="form-label text-black">Password</label>
                            <input type="password" class="form-control" id="password" name="password" required>
                            <small class="form-text text-muted">Must be 8+ characters, with uppercase, number, and special character.</small>
                        </div>
                        <div class="text-end">
                            <button type="submit" class="btn btn-success"><i class="fas fa-save me-2"></i> Create Admin</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <div class="modal fade" id="editAdminModal" tabindex="-1" aria-labelledby="editAdminModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title text-white" id="editAdminModalLabel"><i class="fas fa-edit me-2"></i> Edit Administrator Account: <span id="editAdminUsername"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="editAdminAlertContainer"></div>
                    <form id="editAdminForm" method="POST">
                        <input type="hidden" name="action" value="edit_admin">
                        <input type="hidden" name="edit_id" id="edit_id">

                        <div class="row">
                            <div class="col-md-5 mb-3"> <label for="edit_firstname" class="form-label text-black">First Name</label>
                                <input type="text" class="form-control" id="edit_firstname" name="edit_firstname" required>
                            </div>
                            <div class="col-md-2 mb-3"> <label for="edit_middle_initial" class="form-label text-black">M.I.</label>
                                <input type="text" class="form-control" id="edit_middle_initial" name="edit_middle_initial" maxlength="2" required>
                            </div>
                            <div class="col-md-5 mb-3"> <label for="edit_lastname" class="form-label text-black">Last Name</label>
                                <input type="text" class="form-control" id="edit_lastname" name="edit_lastname" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="edit_email" class="form-label text-black">Email Address</label>
                                <input type="email" class="form-control" id="edit_email" name="edit_email" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="edit_phone_number" class="form-label text-black">Phone Number (11 digits)</label>
                                <input type="tel" class="form-control" id="edit_phone_number" name="edit_phone_number" required maxlength="11" oninput="this.value=this.value.replace(/[^0-9]/g,'');">
                            </div>
                        </div>
                         <div class="mb-3">
                            <label for="edit_address" class="form-label text-black">Address</label>
                            <input type="text" class="form-control" id="edit_address" name="edit_address" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_password" class="form-label text-black">New Password (Leave blank to keep current)</label>
                            <input type="password" class="form-control" id="edit_password" name="edit_password">
                            <small class="form-text text-muted">Must be 8+ characters, with uppercase, number, and special character.</small>
                        </div>
                        <div class="text-end">
                            <button type="submit" class="btn btn-info text-white"><i class="fas fa-save me-2"></i> Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="toggleStatusModal" tabindex="-1" aria-labelledby="toggleStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title" id="toggleStatusModalLabel"><i class="fas fa-exclamation-triangle me-2"></i> Account Status Change</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center text-black">
                    <p>Are you sure you want to <strong id="statusActionWord" class="text-danger">DEACTIVATE</strong> the account for Admin ID: <span id="toggleAdminId" class="fw-bold"></span> (<span id="toggleAdminUsername" class="fw-bold"></span>)?</p>
                    <p class="fst-italic text-muted">The admin will not be able to log in when the account is inactive.</p>
                    <form id="toggleStatusForm" method="POST">
                        <input type="hidden" name="action" value="toggle_status">
                        <input type="hidden" name="toggle_id" id="toggle_id">
                        <input type="hidden" name="current_status" id="current_status">
                    </form>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning" form="toggleStatusForm" id="confirmToggleButton">Confirm <span id="confirmActionWord">Deactivate</span></button>
                </div>
            </div>
        </div>
    </div>
    
    <?php if (!empty($modalMessage)): ?>
    <div class="modal fade" id="feedbackModal" tabindex="-1" aria-labelledby="feedbackModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-<?= $modalType === 'success' ? 'success' : ($modalType === 'warning' ? 'warning text-dark' : 'danger') ?> text-white">
                    <h5 class="modal-title" id="feedbackModalLabel"><?= $modalType === 'success' ? 'Success' : ($modalType === 'warning' ? 'Warning' : 'Error') ?></h5>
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
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // General dropdown and logout logic
            var dropdowns = document.querySelectorAll('.dropdown-toggle');
            var dashboardLink = document.querySelector('.sidebar a.active');

            dashboardLink.addEventListener('click', function () {
                document.querySelectorAll('.collapse').forEach(el => el.classList.remove('show'));
            });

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
            
            // Show feedback modal if PHP message exists
            <?php if (!empty($modalMessage)): ?>
                const feedbackModal = new bootstrap.Modal(document.getElementById('feedbackModal'));
                feedbackModal.show();
            <?php endif; ?>
            
            // Name input validation
            function handleNameInput(event) {
                let value = event.target.value;
                value = value.replace(/[^a-zA-Z\s]/g, ''); // Remove non-letters/non-spaces
                if (value.length > 0) {
                    value = value.charAt(0).toUpperCase() + value.slice(1);
                }
                event.target.value = value;
            }
            document.getElementById('firstname').addEventListener('input', handleNameInput);
            document.getElementById('lastname').addEventListener('input', handleNameInput);
            document.getElementById('edit_firstname').addEventListener('input', handleNameInput);
            document.getElementById('edit_lastname').addEventListener('input', handleNameInput);
            
            // Middle Initial input validation (Uppercase only)
            function handleMIInput(event) {
                let value = event.target.value;
                value = value.replace(/[^a-zA-Z]/g, ''); // Remove non-letters
                value = value.toUpperCase(); // Convert to uppercase
                event.target.value = value.slice(0, 2); // Limit to 2 characters
            }
            document.getElementById('middle_initial').addEventListener('input', handleMIInput);
            document.getElementById('edit_middle_initial').addEventListener('input', handleMIInput);

            // Address input validation (Title Case)
            function handleAddressInput(event) {
                let value = event.target.value.toLowerCase();
                value = value.replace(/(^|\s)\S/g, function(letter) {
                    return letter.toUpperCase();
                });
                event.target.value = value;
            }
            document.getElementById('address').addEventListener('input', handleAddressInput);
            document.getElementById('edit_address').addEventListener('input', handleAddressInput);


            document.getElementById("confirmLogoutBtn").addEventListener("click", function () {
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500);
            });

            // --- EDIT ADMIN MODAL LOGIC (Updated for middle_initial) ---
            const editModal = document.getElementById('editAdminModal');
            if (editModal) {
                editModal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    
                    // Find the row and data attributes
                    const row = button.closest('tr');
                    const id = button.getAttribute('data-id');

                    // Data retrieval (using data attributes from the table cells)
                    const firstname = row.querySelector('td[data-firstname]').getAttribute('data-firstname');
                    const middleinitial = row.querySelector('td[data-middleinitial]').getAttribute('data-middleinitial'); // <-- UPDATED
                    const lastname = row.querySelector('td[data-lastname]').getAttribute('data-lastname');
                    const username = row.querySelector('td[data-username]').getAttribute('data-username');
                    const email = row.querySelector('td[data-email]').getAttribute('data-email');
                    const phone = row.querySelector('td[data-phone]').getAttribute('data-phone');
                    // Address is also now stored in a data attribute on the name cell
                    const address = row.querySelector('td[data-address]').getAttribute('data-address');
                    
                    // Populate Modal Fields
                    this.querySelector('#editAdminUsername').textContent = username;
                    this.querySelector('#edit_id').value = id;
                    this.querySelector('#edit_firstname').value = firstname;
                    this.querySelector('#edit_middle_initial').value = middleinitial; // <-- UPDATED
                    this.querySelector('#edit_lastname').value = lastname;
                    this.querySelector('#edit_email').value = email;
                    this.querySelector('#edit_phone_number').value = phone;
                    this.querySelector('#edit_address').value = address;
                    this.querySelector('#edit_password').value = ''; // Always clear password field
                });
            }

            // --- TOGGLE STATUS MODAL LOGIC (Restored) ---
            const toggleModal = document.getElementById('toggleStatusModal');
            if (toggleModal) {
                toggleModal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    const id = button.getAttribute('data-id');
                    const status = button.getAttribute('data-status');
                    
                    // Find username
                    const row = button.closest('tr');
                    const username = row.querySelector('td[data-username]').getAttribute('data-username');

                    // Determine the action word and confirmation button style
                    const newStatusAction = (status === 'active' ? 'DEACTIVATE' : 'ACTIVATE');
                    const toggleButton = document.getElementById('confirmToggleButton');
                    
                    // Set modal text
                    document.getElementById('statusActionWord').textContent = newStatusAction;
                    document.getElementById('statusActionWord').classList.toggle('text-danger', newStatusAction === 'DEACTIVATE');
                    document.getElementById('statusActionWord').classList.toggle('text-success', newStatusAction === 'ACTIVATE');
                    document.getElementById('toggleAdminId').textContent = id;
                    document.getElementById('toggleAdminUsername').textContent = username;
                    document.getElementById('confirmActionWord').textContent = newStatusAction;
                    
                    // Set form hidden inputs
                    document.getElementById('toggle_id').value = id;
                    document.getElementById('current_status').value = status;
                    
                    // Adjust button color based on action
                    if (newStatusAction === 'DEACTIVATE') {
                        toggleButton.classList.remove('btn-success');
                        toggleButton.classList.add('btn-danger');
                    } else {
                        toggleButton.classList.remove('btn-danger');
                        toggleButton.classList.add('btn-success');
                    }
                });
            }
        });
    </script>
</body>
</html>