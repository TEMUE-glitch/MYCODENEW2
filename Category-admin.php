<?php
include("db_connect.php"); // Make sure db_connect.php establishes $conn

session_start();

// Check if user is logged in using username and role
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];

// Quick Fix: Fetch pending count for the sidebar notification
$sql_pending_count = "SELECT COUNT(*) AS total FROM borrow_requests WHERE status = 'pending'";
$result_pending = $conn->query($sql_pending_count);
$pending_count = ($result_pending) ? $result_pending->fetch_assoc()['total'] : 0;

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

// Function to log actions to the audit_logs table
function log_audit_action($conn, $user, $action, $table_name, $changes) {
    $stmt = $conn->prepare("INSERT INTO audit_logs (user, action, table_name, changes) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $user, $action, $table_name, $changes);
    $stmt->execute();
    $stmt->close();
}

// Handle Add Category Form Submission
if (isset($_POST['add_category'])) {
    $category_name = trim($_POST['category_name']);
    $category_prefix = trim(strtoupper($_POST['category_prefix'])); // Convert prefix to uppercase

    if (empty($category_name) || empty($category_prefix)) {
        header("Location: Category-admin.php?status=empty_fields");
        exit();
    }

    // New validation for category_prefix (Equipment Code)
    // Policy 1: Code must be 4 characters.
    // Policy 2: Code must have no numbers.
    // Policy 3: Code must have no symbols.
    if (strlen($category_prefix) !== 4 || !ctype_alpha($category_prefix)) {
        header("Location: Category-admin.php?status=invalid_code");
        exit();
    }

    // Check if category name or prefix already exists and is not archived
    $stmt_check = $conn->prepare("SELECT COUNT(*) FROM categories WHERE (category_name = ? OR category_prefix = ?) AND is_archived = 0");
    $stmt_check->bind_param("ss", $category_name, $category_prefix);
    $stmt_check->execute();
    $stmt_check->bind_result($count);
    $stmt_check->fetch();
    $stmt_check->close();

    if ($count > 0) {
        header("Location: Category-admin.php?status=exists");
        exit();
    }

    $stmt = $conn->prepare("INSERT INTO categories (category_name, category_prefix, is_archived) VALUES (?, ?, 0)");
    $stmt->bind_param("ss", $category_name, $category_prefix);

    if ($stmt->execute()) {
        $changes = "Name=$category_name, Prefix=$category_prefix";
        log_audit_action($conn, $username, 'Created', 'categories', "Created new category: $category_name. $changes");
        header("Location: Category-admin.php?status=success");
        exit();
    } else {
        // Log the actual error for debugging: error_log("Error adding category: " . $stmt->error);
        header("Location: Category-admin.php?status=error");
        exit();
    }
    $stmt->close();
}

// Handle Archive Category
if (isset($_GET['archive_id'])) {
    $archive_id = $_GET['archive_id'];

    // Get category details before archiving for the log
    $stmt_details = $conn->prepare("SELECT category_name, category_prefix FROM categories WHERE id = ?");
    $stmt_details->bind_param("i", $archive_id);
    $stmt_details->execute();
    $result_details = $stmt_details->get_result();
    $category_details = $result_details->fetch_assoc();
    $stmt_details->close();

    // Update the category to set is_archived to 1
    $stmt = $conn->prepare("UPDATE categories SET is_archived = 1 WHERE id = ?");
    $stmt->bind_param("i", $archive_id);

    if ($stmt->execute()) {
        log_audit_action($conn, $username, 'Archived', 'categories', "Archived category: " . $category_details['category_name'] . " (" . $category_details['category_prefix'] . ")");
        header("Location: Category-admin.php?status=archived");
        exit();
    } else {
        // Log the actual error: error_log("Error archiving category: " . $stmt->error);
        header("Location: Category-admin.php?status=archive_error");
        exit();
    }
    $stmt->close();
}

// Handle Unarchive Category
if (isset($_GET['unarchive_id'])) {
    $unarchive_id = $_GET['unarchive_id'];

    // Get category details before unarchiving for the log
    $stmt_details = $conn->prepare("SELECT category_name, category_prefix FROM categories WHERE id = ?");
    $stmt_details->bind_param("i", $unarchive_id);
    $stmt_details->execute();
    $result_details = $stmt_details->get_result();
    $category_details = $result_details->fetch_assoc();
    $stmt_details->close();

    // Update the category to set is_archived to 0
    $stmt = $conn->prepare("UPDATE categories SET is_archived = 0 WHERE id = ?");
    $stmt->bind_param("i", $unarchive_id);

    if ($stmt->execute()) {
        log_audit_action($conn, $username, 'Unarchived', 'categories', "Unarchived category: " . $category_details['category_name'] . " (" . $category_details['category_prefix'] . ")");
        header("Location: Category-admin.php?status=unarchived");
        exit();
    } else {
        // Log the actual error: error_log("Error unarchiving category: " . $stmt->error);
        header("Location: Category-admin.php?status=unarchive_error");
        exit();
    }
    $stmt->close();
}

// Handle Update Category (Edit)
if (isset($_POST['edit_category'])) {
    $id = $_POST['edit_id'];
    $new_category_name = trim($_POST['edit_category_name']);
    $new_category_prefix = trim(strtoupper($_POST['edit_category_prefix']));

    if (empty($new_category_name) || empty($new_category_prefix)) {
        header("Location: Category-admin.php?status=empty_fields");
        exit();
    }

    // Get current details before the update for the log
    $stmt_current = $conn->prepare("SELECT category_name, category_prefix FROM categories WHERE id = ?");
    $stmt_current->bind_param("i", $id);
    $stmt_current->execute();
    $result_current = $stmt_current->get_result();
    $current_details = $result_current->fetch_assoc();
    $stmt_current->close();

    // Check for uniqueness during update, excluding the current category being edited and not archived
    $stmt_check_update = $conn->prepare("SELECT COUNT(*) FROM categories WHERE (category_name = ? OR category_prefix = ?) AND id != ? AND is_archived = 0");
    $stmt_check_update->bind_param("ssi", $new_category_name, $new_category_prefix, $id);
    $stmt_check_update->execute();
    $stmt_check_update->bind_result($count_update);
    $stmt_check_update->fetch();
    $stmt_check_update->close();

    if ($count_update > 0) {
        header("Location: Category-admin.php?status=exists"); // Or a more specific 'update_exists'
        exit();
    }

    $stmt = $conn->prepare("UPDATE categories SET category_name = ?, category_prefix = ? WHERE id = ?");
    $stmt->bind_param("ssi", $new_category_name, $new_category_prefix, $id);

    if ($stmt->execute()) {
        // Prepare detailed changes for the log
        $changes_log = "";
        if ($current_details['category_name'] !== $new_category_name) {
            $changes_log .= "category_name='" . $current_details['category_name'] . "' -> '" . $new_category_name . "'";
        }
        if ($current_details['category_prefix'] !== $new_category_prefix) {
            if (!empty($changes_log)) {
                $changes_log .= ", ";
            }
            $changes_log .= "category_prefix='" . $current_details['category_prefix'] . "' -> '" . $new_category_prefix . "'";
        }
        
        log_audit_action($conn, $username, 'Updated', 'categories', "Updated category: " . $new_category_name . ". Changes: " . $changes_log);
        header("Location: Category-admin.php?status=updated");
        exit();
    } else {
        // Log the actual error: error_log("Error updating category: " . $stmt->error);
        header("Location: Category-admin.php?status=update_error");
        exit();
    }
    $stmt->close();
}

// ===============================================
// === PAGINATION LOGIC ==========================
// ===============================================
$limit = 8; // Number of entries to show in a page.

// Pagination for Active Categories
$active_page = isset($_GET['active_page']) ? (int)$_GET['active_page'] : 1;
$active_offset = ($active_page - 1) * $limit;
$sql_active_total = "SELECT COUNT(*) FROM categories WHERE is_archived = 0";
$result_active_total = $conn->query($sql_active_total);
$total_active_categories = $result_active_total->fetch_row()[0];
$total_active_pages = ceil($total_active_categories / $limit);
$sql_active_categories = "SELECT * FROM categories WHERE is_archived = 0 ORDER BY category_name ASC LIMIT ? OFFSET ?";
$stmt_active_categories = $conn->prepare($sql_active_categories);
$stmt_active_categories->bind_param("ii", $limit, $active_offset);
$stmt_active_categories->execute();
$result_active_categories = $stmt_active_categories->get_result();

// Pagination for Archived Categories
$archived_page = isset($_GET['archived_page']) ? (int)$_GET['archived_page'] : 1;
$archived_offset = ($archived_page - 1) * $limit;
$sql_archived_total = "SELECT COUNT(*) FROM categories WHERE is_archived = 1";
$result_archived_total = $conn->query($sql_archived_total);
$total_archived_categories = $result_archived_total->fetch_row()[0];
$total_archived_pages = ceil($total_archived_categories / $limit);
$sql_archived_categories = "SELECT * FROM categories WHERE is_archived = 1 ORDER BY category_name ASC LIMIT ? OFFSET ?";
$stmt_archived_categories = $conn->prepare($sql_archived_categories);
$stmt_archived_categories->bind_param("ii", $limit, $archived_offset);
$stmt_archived_categories->execute();
$result_archived_categories = $stmt_archived_categories->get_result();


?>
<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Manage Categories</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />

    <style>
        body {
            background-color: rgb(150, 144, 144); /* Changed to match main-content for unified background */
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
            width: 70px; /* Adjusted from 40px for larger display */
            height: 70px; /* Adjusted from 40px for larger display */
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
            color: #28a745; /* Green color for online status */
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
            transition: background-color 0.3s ease, padding-left 0.3s ease;
        }
        .sidebar a i {
            font-size: 22px;
        }
        .sidebar a:hover {
            background-color: #3a3a3a;
            padding-left: 30px;
        }
        .main-content {
            margin-left: 20vw;
            padding: 20px;
            width: calc(100vw - 20vw); /* Adjusted width to fit the remaining space */
            height: 100vh;
            background-color: rgb(150, 144, 144);
            box-sizing: border-box;
            overflow-y: auto; /* Allow scrolling for main content */
        }
        .header {
            background-color: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        .header .icons {
            display: flex;
            gap: 15px;
            margin-left: auto;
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
        .header .profile {
            display: flex;
            align-items: center;
            margin-left: 20px;
            gap: 10px;
            color: white;
        }
        .header .profile img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            transition: transform 0.2s ease, color 0.3s ease;
        }
        .header .profile img:hover {
            transform: translateY(-5px);
            color: #ffffff;
        }
        .main-section {
            background-color: #edebeb;
            border-radius: 10px;
            padding: 20px;
            height: calc(92vh - 50px); /* Adjusted height for more content space */
            color: black; /* Changed to black for content visibility */
            overflow-y: auto; /* Allow scrolling for main section content */
        }
        .modal-body {
            color: black;
        }
        .modal-header .modal-title {
            color: black;
        }
        .status-indicator {
            width: 10px;
            height: 10px;
            display: inline-block;
        }
        .table {
            color: black; /* Ensure table text is black */
        }
        .table thead th {
            background-color: #e2e6ea; /* Light grey for table header */
        
        }
        .table tbody tr:hover {
            background-color: #f2f2f2; /* Lighter on hover */
        }
        /* Pagination Styling */
        .pagination .page-item .page-link {
            color: black;
        }
        .pagination .page-item.active .page-link {
            background-color: #0d6efd;
            border-color: #0d6efd;
            color: white;
        }
        .pagination .page-item.disabled .page-link {
            color: #6c757d;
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
            <a href="#" class="dropdown-toggle d-flex align-items-center justify-content-between" data-bs-toggle="collapse" data-bs-target="#equipmentDropdown" aria-expanded="false">
                <span><i class="fa-solid fa-right-left"></i> Manage Borrowed and <br>Return Equipment</span>
                <?php if ($pending_count > 0): ?>
                    <span class="badge bg-danger ms-2"><?php echo $pending_count; ?></span>
                <?php endif; ?>
            </a>
            
            <ul id="equipmentDropdown" class="collapse list-unstyled">
                <li><a class="dropdown-item" href="BorrowE-admin.php?tab=request">Borrow Equipments 
                    <?php if ($pending_count > 0): ?>
                        <span class="badge bg-danger ms-2"><?php echo $pending_count; ?></span>
                    <?php endif; ?>
                </a></li>
                <li><a class="dropdown-item" href="ReturnE-admin.php">Return Equipments</a></li>
            </ul>
        </div>

         <a href="#" data-bs-toggle="modal" data-bs-target="#staticBackdrop"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </div>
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
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3 mb-0 fw-bold text-dark">Logging out...</p>
                </div>
            </div>
        </div>

        <div class="main-section">
            <h2 class="mb-4 text-black">Category</h2>
            <div class="row">
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header bg-dark text-white"> Add New Category
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <div class="mb-3">
                        <label for="category_name" class="form-label">Category Name</label>
                        <input type="text" class="form-control" id="category_name" name="category_name" required>
                    </div>
                    <div class="mb-3">
                        <label for="category_prefix" class="form-label">Equipment Code </label>
                        <input type="text" class="form-control" id="category_prefix" name="category_prefix" maxlength="10" required>
                    </div>
                    <div class="validation-feedback">
                        <div class="form-text">Converted to uppercase.</div>
                        <div class="text-danger" id="length-feedback"><i class="fa-solid fa-times"></i> Code must be 4 characters.</div>
                        <div class="text-danger" id="numbers-feedback"><i class="fa-solid fa-times"></i> No numbers.</div>
                        <div class="text-danger" id="symbols-feedback"><i class="fa-solid fa-times"></i> No special characters.</div>
                    </div>
                    <button type="submit" name="add_category" class="btn btn-dark mt-3">Add Category</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header bg-dark text-white"> Active Categories
            </div>
            <div class="card-body">
                <div class="table-responsive">
                            <table class="table table-bordered table-striped" id="categoryTable">
                                <thead>
                                    <tr>
                                        <th>Category Name</th>
                                        <th>Category Code</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if ($result_active_categories->num_rows > 0): ?>
                                    <?php while ($row = $result_active_categories->fetch_assoc()): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($row['category_name']); ?></td>
                                            <td><?php echo htmlspecialchars($row['category_prefix']); ?></td>
                                            <td class="text-center">
                                                <button class="btn btn-sm btn-primary me-1" data-bs-toggle="modal" data-bs-target="#editCategoryModal<?php echo $row['id']; ?>"> <i class="fas fa-edit"></i> 
                                                </button>
                                                <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#archiveCategoryModal<?php echo $row['id']; ?>"> <i class="fas fa-archive"></i> 
                                                </button>
                                            </td>
                                        </tr>

                                        <div class="modal fade" id="editCategoryModal<?php echo $row['id']; ?>" tabindex="-1">
                                            <div class="modal-dialog modal-dialog-centered">
                                                <form method="POST" action="">
                                                    <input type="hidden" name="edit_id" value="<?php echo $row['id']; ?>">
                                                    <div class="modal-content">
                                                        <div class="modal-header bg-primary text-white">
                                                            <h5 class="modal-title text-white">Edit Category</h5>
                                                        </div>
                                                        <div class="modal-body text-dark">
                                                            <div class="mb-3">
                                                                <label class="form-label">Category Name</label>
                                                                <input type="text" name="edit_category_name" class="form-control" value="<?php echo htmlspecialchars($row['category_name']); ?>" required>
                                                            </div>
                                                            <div class="mb-3">
                                                                <label class="form-label">Category Prefix</label>
                                                                <input type="text" name="edit_category_prefix" class="form-control" value="<?php echo htmlspecialchars($row['category_prefix']); ?>" maxlength="10" required>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" name="edit_category" class="btn btn-primary">Save Changes</button>
                                                        </div>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>

                                        <div class="modal fade" id="archiveCategoryModal<?php echo $row['id']; ?>" tabindex="-1"> <div class="modal-dialog modal-dialog-centered">
                                                <form method="GET" action="">
                                                    <input type="hidden" name="archive_id" value="<?php echo $row['id']; ?>"> <div class="modal-content">
                                                        <div class="modal-header bg-danger"> <h5 class="modal-title text-white">Archive Category</h5> </div>
                                                        <div class="modal-body text-dark">
                                                            Are you sure you want to archive the category: <strong><?php echo htmlspecialchars($row['category_name']); ?> (<?php echo htmlspecialchars($row['category_prefix']); ?>)</strong>?
                                                            <br><br>
                                                            Archiving a category will **NOT** automatically update existing equipment that uses this category. It will simply hide it from the active list.
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                            <button type="submit" class="btn btn-danger">Archive</button> </div>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>

                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center">No active categories found. Add a new one above!</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                 <nav aria-label="Page navigation">
                    <ul class="pagination pagination-sm  justify-content-center mt-3">
                        <li class="page-item <?php echo $active_page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?active_page=<?php echo $active_page - 1; ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        <?php for ($i = 1; $i <= $total_active_pages; $i++): ?>
                            <li class="page-item <?php echo $active_page === $i ? 'active' : ''; ?>">
                                <a class="page-link" href="?active_page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $active_page >= $total_active_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?active_page=<?php echo $active_page + 1; ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        </div>

        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-dark text-white"> Archived Categories
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                                <table class="table table-bordered table-striped" id="archivedCategoryTable">
                                    <thead>
                                        <tr>
                                            <th>Category Name</th>
                                            <th>Category Code</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($result_archived_categories->num_rows > 0): ?>
                                            <?php while ($row = $result_archived_categories->fetch_assoc()): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($row['category_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($row['category_prefix']); ?></td>
                                                    <td class="text-center">
                                                        <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#unarchiveCategoryModal<?php echo $row['id']; ?>"> <i class="fas fa-box-open"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                
                                                <div class="modal fade" id="unarchiveCategoryModal<?php echo $row['id']; ?>" tabindex="-1"> 
                                                    <div class="modal-dialog modal-dialog-centered">
                                                        <form method="GET" action="">
                                                            <input type="hidden" name="unarchive_id" value="<?php echo $row['id']; ?>"> 
                                                            <div class="modal-content">
                                                                <div class="modal-header bg-success"> 
                                                                    <h5 class="modal-title text-white">Unarchive Category</h5> 
                                                                </div>
                                                                <div class="modal-body text-dark">
                                                                    Are you sure you want to unarchive the category: <strong><?php echo htmlspecialchars($row['category_name']); ?> (<?php echo htmlspecialchars($row['category_prefix']); ?>)</strong>?
                                                                </div>
                                                                <div class="modal-footer">
                                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                    <button type="submit" class="btn btn-success">Unarchive</button> 
                                                                </div>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="3" class="text-center">No archived categories found.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                         <nav aria-label="Archived Page navigation">
                            <ul class="pagination pagination-sm  justify-content-center mt-3">
                                <li class="page-item <?php echo $archived_page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?archived_page=<?php echo $archived_page - 1; ?>" aria-label="Previous">
                                        <span aria-hidden="true">&laquo;</span>
                                    </a>
                                </li>
                                <?php for ($i = 1; $i <= $total_archived_pages; $i++): ?>
                                    <li class="page-item <?php echo $archived_page === $i ? 'active' : ''; ?>">
                                        <a class="page-link" href="?archived_page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?php echo $archived_page >= $total_archived_pages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?archived_page=<?php echo $archived_page + 1; ?>" aria-label="Next">
                                        <span aria-hidden="true">&raquo;</span>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                </div>
            </div>

        <div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1055">
            <div id="liveToast" class="toast align-items-center text-white border-0" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body" id="toastMessage">
                        Category added successfully!
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
            </div>
        </div>

    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
        integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.min.js"
        integrity="sha384-BBtl+eGJRgqQAUMxJ7pMwbEyER4l1g+O15P+16Ep7Q9Q+zqX6gSbd85u4mG4QzX+" crossorigin="anonymous"></script>

    <script>
        
          document.addEventListener('DOMContentLoaded', function () {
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
              document.getElementById("confirmLogoutBtn").addEventListener("click", function () {
                // Show the loading modal
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();

                // Redirect after a delay (simulate logout process)
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500); // 1.5 seconds delay
            });

             // Toast notification handling
            const urlParams = new URLSearchParams(window.location.search);
            const status = urlParams.get('status');
            if (status) {
                const toastEl = document.getElementById('liveToast');
                const toastMsg = document.getElementById('toastMessage');
                let toastBgClass = 'bg-success';
                let message = 'Operation successful!';

                switch (status) {
                    case 'success':
                        message = 'Category added successfully!';
                        break;
                    case 'updated':
                        toastBgClass = 'bg-primary';
                        message = 'Category updated successfully!';
                        break;
                    case 'archived': // New status for archiving
                        toastBgClass = 'bg-warning text-dark';
                        message = 'Category archived successfully!';
                        break;
                    case 'unarchived': // New status for unarchiving
                        toastBgClass = 'bg-success';
                        message = 'Category unarchived successfully!';
                        break;
                    case 'empty_fields':
                        toastBgClass = 'bg-danger';
                        message = 'Please fill in all fields.';
                        break;
                    case 'exists':
                        toastBgClass = 'bg-danger';
                        message = 'Category name or prefix already exists!';
                        break;
                    case 'invalid_code':
                        toastBgClass = 'bg-danger';
                        message = 'Equipment code must be 4 characters and contain only letters.';
                        break;
                    case 'error':
                    case 'update_error':
                    case 'archive_error': // New error status for archiving
                    case 'unarchive_error': // New error status for unarchiving
                        toastBgClass = 'bg-danger';
                        message = 'Operation failed!';
                        break;
                }

                toastEl.className = `toast align-items-center text-white border-0 ${toastBgClass}`;
                if (toastBgClass.includes('text-dark')) {
                    toastEl.classList.remove('text-white');
                    toastEl.classList.add('text-dark');
                } else {
                     toastEl.classList.remove('text-dark');
                    toastEl.classList.add('text-white');
                }
                toastMsg.textContent = message;

                const toast = new bootstrap.Toast(toastEl);
                toast.show();
                window.history.replaceState({}, document.title, window.location.pathname);
            }

});
// Real-time validation for equipment code
        const codeInput = document.getElementById('category_prefix');
        const lengthFeedback = document.getElementById('length-feedback');
        const numbersFeedback = document.getElementById('numbers-feedback');
        const symbolsFeedback = document.getElementById('symbols-feedback');

        codeInput.addEventListener('input', function() {
            const value = this.value.toUpperCase();
            this.value = value;
            
            // Check length
            if (value.length === 4) {
                lengthFeedback.innerHTML = '<i class="fa-solid fa-check"></i> Code must be 4 characters.';
                lengthFeedback.classList.remove('text-danger');
                lengthFeedback.classList.add('text-success');
            } else {
                lengthFeedback.innerHTML = '<i class="fa-solid fa-times"></i> Code must be 4 characters.';
                lengthFeedback.classList.remove('text-success');
                lengthFeedback.classList.add('text-danger');
            }
            
            // Check for numbers
            if (!/\d/.test(value)) {
                numbersFeedback.innerHTML = '<i class="fa-solid fa-check"></i> No numbers.';
                numbersFeedback.classList.remove('text-danger');
                numbersFeedback.classList.add('text-success');
            } else {
                numbersFeedback.innerHTML = '<i class="fa-solid fa-times"></i> No numbers.';
                numbersFeedback.classList.remove('text-success');
                numbersFeedback.classList.add('text-danger');
            }
            
            // Check for symbols
            if (/^[a-zA-Z]+$/.test(value) || value.length === 0) {
                symbolsFeedback.innerHTML = '<i class="fa-solid fa-check"></i> No special characters.';
                symbolsFeedback.classList.remove('text-danger');
                symbolsFeedback.classList.add('text-success');
            } else {
                symbolsFeedback.innerHTML = '<i class="fa-solid fa-times"></i> No special characters.';
                symbolsFeedback.classList.remove('text-success');
                symbolsFeedback.classList.add('text-danger');
            }
        });

    </script>

</body>

</html>