<?php
include("db_connect.php");
session_start();


define('MAX_BORROW_PER_EQUIPMENT_TYPE', 5);

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];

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

$categories = [];
$sql_categories = "SELECT id, category_name, category_prefix FROM categories WHERE is_archived = 0 ORDER BY category_name ASC";
$result_categories = $conn->query($sql_categories);
if ($result_categories) {
    while ($row = $result_categories->fetch_assoc()) {
        $categories[] = $row;
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$limit = 5; 
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// --- Start of Equipment Fetching for Direct Borrow Display ---
$sql_count = "SELECT COUNT(*) AS total_count FROM equipment e WHERE e.is_achieved = 0";
$sql_available_equipment = "
    SELECT
        e.id AS equipment_id,
        e.equipment_code,
        e.equipment_name,
        e.description,
        e.unit,
        COALESCE(COUNT(iei.item_id), 0) AS available_quantity
    FROM
        equipment e
    LEFT JOIN
        individual_equipment_items iei ON e.id = iei.equipment_id AND iei.status = 'available'
    WHERE
        e.is_achieved = 0";

$categoryFilterPrefix = null;
if (isset($_GET['category']) && $_GET['category'] !== 'all') {
    $categoryFilterPrefix = $_GET['category'];
    // Assuming the category prefix is followed by a hyphen in the equipment code
    $sql_available_equipment .= " AND e.equipment_code LIKE CONCAT(?, '%')";
    $sql_count .= " AND e.equipment_code LIKE CONCAT(?, '%')";
}

$sql_available_equipment .= " GROUP BY e.id, e.equipment_code, e.equipment_name, e.description, e.unit ORDER BY e.equipment_name ASC LIMIT ? OFFSET ?";
$display_result = null;

if ($categoryFilterPrefix) {
    $stmt_count = $conn->prepare($sql_count);
    $stmt_count->bind_param("s", $categoryFilterPrefix);
    $stmt_count->execute();
    $total_items = $stmt_count->get_result()->fetch_assoc()['total_count'];
    $stmt_count->close();

    $stmt_for_display = $conn->prepare($sql_available_equipment);
    $stmt_for_display->bind_param("sii", $categoryFilterPrefix, $limit, $offset);
    $stmt_for_display->execute();
    $display_result = $stmt_for_display->get_result();
    $stmt_for_display->close();
} else {
    $total_items = $conn->query($sql_count)->fetch_assoc()['total_count'];
    $stmt_for_display = $conn->prepare($sql_available_equipment);
    $stmt_for_display->bind_param("ii", $limit, $offset);
    $stmt_for_display->execute();
    $display_result = $stmt_for_display->get_result();
    $stmt_for_display->close();
}

$total_pages = ceil($total_items / $limit);

$available_equipment = [];
if ($display_result) {
    while ($row = $display_result->fetch_assoc()) {
        $available_equipment[] = $row;
    }
}
// --- End of Equipment Fetching for Direct Borrow Display ---

// ===============================================
// === REQUEST MANAGEMENT FETCHING (NEW) =========
// ===============================================
$pending_requests = [];
// Select all necessary request details for display


// --- 3. FETCH DATA (GROUPED BY STUDENT) ---


// We fetch all pending requests, ordered by Student Name
$sql_pending = "SELECT br.*, e.equipment_name, e.image_path,
                (SELECT COUNT(*) FROM individual_equipment_items WHERE equipment_id = e.id AND status = 'available') as current_stock
                FROM borrow_requests br
                JOIN equipment e ON br.equipment_id = e.id
                WHERE br.status = 'pending'
                ORDER BY br.borrower_name ASC, br.date_requested ASC";
$result_pending = $conn->query($sql_pending);

// GROUPING LOGIC: Organize data by Borrower ID before displaying
$grouped_requests = [];
if ($result_pending->num_rows > 0) {
    while ($row = $result_pending->fetch_assoc()) {
        $pending_requests[] = $row; // <--- ADD THIS LINE HERE!
        
        $b_id = $row['borrower_id'];
        // If this student isn't in our list yet, add them
        if (!isset($grouped_requests[$b_id])) {
            $grouped_requests[$b_id] = [
                'name' => $row['borrower_name'],
                'section' => $row['grade_section'],
                'subject' => $row['subject'],
                'teacher' => $row['subject_teacher'],
                'date' => $row['date_requested'],
                'return' => $row['expected_return_date'],
                'items' => [] // Initialize empty list of items
            ];
        }
        // Add this request item to the student's list
        $grouped_requests[$b_id]['items'][] = $row;
    }
}
// Count pending requests for notification badge
$pending_count = count($pending_requests);

// Check for and unset session messages after displaying them
$borrow_status = $_SESSION['borrow_status'] ?? null;
$borrow_message = $_SESSION['borrow_message'] ?? null;
unset($_SESSION['borrow_status']);
unset($_SESSION['borrow_message']);

// Determine active tab for page reload
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'direct';
?>

<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Borrow Equipment</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
    <link rel="stylesheet" href="ReturnE-admin.css">
    <style>
        .borrow-section {
            display: flex;
            gap: 20px;
            margin-top: 20px;
        }
        .equipment-list, .borrower-details, .borrow-summary, .request-table-container {
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .equipment-list {
            flex: 1;
        }
        .borrower-details {
            flex: 1;
        }
        .borrow-summary {
            flex-basis: 100%;
            margin-top: 20px;
        }
        .selected-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #eee;
        }
        .selected-item:last-child {
            border-bottom: none;
        }
        .quantity-input {
            width: 70px;
        }
        #borrowedItemsTableBody tr td:last-child {
            white-space: nowrap;
        }
        .limit-warning {
            color: orange;
            font-weight: bold;
            margin-left: 10px;
        }
        .borrower-details-saved {
            background-color: #28a745 !important;
            border-color: #28a745 !important;
        }
        .table-responsive {
            max-height: 400px;
            overflow-y: auto;
        }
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
        /* Style for the dropend dropdown */
        .dropend .dropdown-menu {
            margin-top: 0;
        }
        .dropend .dropdown-toggle::after {
            vertical-align: middle;
        }
        .dropend .dropdown-toggle {
            display: flex;
            align-items: center;
        }
        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .quantity-controls .btn {
            padding: .25rem .5rem;
            line-height: 1;
        }
        .badge-notification {
            position: absolute;
            top: -5px;
            right: -10px;
            padding: 5px 10px;
            border-radius: 50%;
            background: red;
            color: white;
            font-size: 0.75rem;
        }

        .modal-custom-lg {

            max-width: 700px; 
        }
  
        #borrowerDetailsModal .row > div {
            padding-left: 10px;
            padding-right: 10px;
        }
    
        .modal-header.success {
            background-color: #d4edda;
            color: #155724;
            border-bottom: 1px solid #c3e6cb;
        }
        .modal-header.error {
            background-color: #f8d7da;
            color: #721c24;
            border-bottom: 1px solid #f5c6cb;
        }
        .modal-header.warning {
            background-color: #fff3cd;
            color: #856404;
            border-bottom: 1px solid #ffeeba;
        }
        .modal-header.info {
            background-color: #d1ecf1;
            color: #0c5460;
            border-bottom: 1px solid #bee5eb;
        }
        .modal-icon {
            font-size: 1.5rem;
            margin-right: 10px;
        }
          #alertModal {
        /* Bootstrap default z-index is around 1055. Setting it higher ensures it is always on top. */
        z-index: 1060 !important; 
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
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3 mb-0 fw-bold text-dark">Logging out...</p>
                </div>
            </div>
        </div>

        <div class="modal fade" id="alertModal" tabindex="-1" aria-labelledby="alertModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header" id="alertModalHeader">
                        <h5 class="modal-title" id="alertModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-black" id="alertModalBody">
                        </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="borrowerDetailsModal" tabindex="-1" aria-labelledby="borrowerDetailsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-custom-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="borrowerDetailsModalLabel">Borrower Details</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-3">
                            Enter the Borrower ID to search for previous transactions. If no record is found, please enter the name and grade details manually.
                        </p>
                        <hr class="mb-3 mt-0">
                        
                        <div class="mb-3">
                            <label for="modal_borrower_id" class="form-label text-black">Borrower's ID</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="modal_borrower_id" required>
                                <button class="btn btn-outline-secondary" type="button" id="searchBorrowerBtn">
                                    <i class="fas fa-search"></i> Search
                                </button>
                            </div>
                        </div>

                        <h6 class="fw-bold text-black mt-4 mb-3">Borrower Identity</h6>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                            <label for="modal_borrower_first_name" class="form-label text-black">First Name</label>
                            <input type="text" class="form-control" id="modal_borrower_first_name" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="modal_borrower_middle_initial" class="form-label text-black">Middle Initial (MI)</label>
                            <input type="text" class="form-control" id="modal_borrower_middle_initial" maxlength="1">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="modal_borrower_last_name" class="form-label text-black">Last Name</label>
                            <input type="text" class="form-control" id="modal_borrower_last_name" required>
                        </div>
                        </div>
                        <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal_borrower_grade_section" class="form-label text-black">Grade & Section</label>
                            <select class="form-select" id="modal_borrower_grade_section" required>
                                <option value="" selected disabled>Select Section</option>
                                <option value="Grade 12 Plato">Grade 12 Plato</option>
                                <option value="Grade 12 Aristotle">Grade 12 Aristotle</option>
                                <option value="Grade 11 Rizal">Grade 11 Rizal</option>
                                <option value="Grade 11 Luna">Grade 11 Luna</option>
                                <option value="Grade 11 Mabini">Grade 11 Mabini</option>
                                <option value="Grade 11 Bonifacio">Grade 11 Bonifacio</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal_borrower_subject" class="form-label text-black">Subject</label>
                            <select class="form-select" id="modal_borrower_subject" required>
                                <option value="" selected disabled>Select Subject</option>
                                <option value="Culinary">Culinary</option>
                                <option value="Agriculture">Agriculture</option>
                                <option value="Electronics">Electronics</option>
                                <option value="ICT">ICT</option>
                            </select>
                        </div>
                    </div>

                    <h6 class="fw-bold text-black mt-4 mb-3">Transaction Details</h6>
                    <div class="mb-3">
                        <label for="modal_subject_teacher" class="form-label text-black">Subject Teacher</label>
                        <select class="form-select" id="modal_subject_teacher" required>
                            <option value="" selected disabled>Select Teacher</option>
                            <option value="Ofelia E. Tara">Ofelia E. Tara</option>
                            <option value="Florence Pilotin">Florence Pilotin</option>
                            <option value="Farrah Kate Tagorda">Farrah Kate Tagorda</option>
                            <option value="Josen F. Puerto">Josen F. Puerto</option>
                            <option value="Marielle Ragasa">Marielle Ragasa</option>
                            <option value="Vilma P. Ruaro">Vilma P. Ruaro</option>
                        </select>
                    </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="modal_borrow_date" class="form-label text-black">Borrow Date</label>
                                <input type="date" class="form-control" id="modal_borrow_date" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="modal_return_date" class="form-label text-black">Expected Return Date</label>
                                <input type="date" class="form-control" id="modal_return_date" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="button" class="btn btn-primary" id="saveBorrowerDetailsBtn">Save Details</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="newBorrowerConfirmModal" tabindex="-1" aria-labelledby="newBorrowerConfirmModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="newBorrowerConfirmModalLabel">Confirm Clear</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-center">
                        <div class="mb-3">
                            <i class="fas fa-exclamation-triangle fa-4x text-warning"></i>
                        </div>
                        <p>Are you sure you want to clear the borrower's details?</p>
                        <p class="text-muted small">This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer justify-content-center">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger" id="confirmNewBorrowerBtn">Clear Details</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="requestDetailsModal" tabindex="-1" aria-labelledby="requestDetailsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-white text-black">
                        <h5 class="modal-title" id="requestDetailsModalLabel">Borrow Request Details</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body text-black">
                        <h6 class="fw-bold mb-3">Borrower Information</h6>
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <p><strong>Request ID:</strong> <span id="modal_req_id"></span></p>
                                <p><strong>Borrower:</strong> <span id="modal_req_name"></span></p>
                                <p><strong>Subject Teacher:</strong> <span id="modal_req_teacher"></span></p>
                            </div>
                            <div class="col-md-6">
                                <p><strong>Date Requested:</strong> <span id="modal_req_date"></span></p>
                                <p><strong>Expected Return:</strong> <span id="modal_req_return_date"></span></p>
                                <p><strong>Grade/Section:</strong> <span id="modal_req_section"></span></p>
                            </div>
                        </div>

                        <h6 class="fw-bold mb-3">Requested Items</h6>
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr>
                                    <th>Equipment Name</th>
                                    <th>Requested</th>
                                    <th style="width: 120px; color: #007bff;">Set Approved Qty</th> <th>Available Stock</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="modal_requested_items_body">
                                </tbody>
                        </table>
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-danger" id="rejectRequestBtn">Reject Request</button>
                        <div>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="button" class="btn btn-success" id="approveRequestBtn" disabled>Approve & Fulfill</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="main-section">
            <h2 class="mb-4 text-black">Borrow Equipment</h2>

            <ul class="nav nav-tabs mb-4" id="borrowAdminTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $active_tab == 'request' ? 'active' : ''; ?>" id="request-tab" data-bs-toggle="tab" data-bs-target="#request-management" type="button" role="tab" aria-controls="request-management" aria-selected="<?php echo $active_tab == 'request' ? 'true' : 'false'; ?>">
                        Request Management 
                        <?php if ($pending_count > 0): ?>
                            <span class="badge rounded-pill bg-danger ms-1"><?php echo $pending_count; ?></span>
                        <?php endif; ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link <?php echo $active_tab == 'direct' ? 'active' : ''; ?>" id="direct-tab" data-bs-toggle="tab" data-bs-target="#direct-borrowing" type="button" role="tab" aria-controls="direct-borrowing" aria-selected="<?php echo $active_tab == 'direct' ? 'true' : 'false'; ?>">
                        Direct Borrowing
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="borrowAdminTabsContent">

                <div class="tab-pane fade <?php echo $active_tab == 'request' ? 'show active' : ''; ?>" id="request-management" role="tabpanel" aria-labelledby="request-tab">
                    <div class="request-table-container">
                        <h4 class="mb-3 text-black">Pending Borrow Requests (<?php echo $pending_count; ?>)</h4>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th style="width: 25%;">Student Information</th>
                                <th style="width: 20%;">Borrow Details</th>
                                <th style="width: 40%;">Requested Items (Grouped)</th>
                                <th style="width: 15%;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            // 1. GROUP THE REQUESTS BY BORROWER ID
                            $grouped_requests = [];
                            if (!empty($pending_requests)) {
                                foreach ($pending_requests as $req) {
                                    $b_id = $req['borrower_id']; // Use ID to group unique students
                                    
                                    // If student not in list, add them
                                    if (!isset($grouped_requests[$b_id])) {
                                        $grouped_requests[$b_id] = [
                                            'details' => $req, // Store student info
                                            'items' => []      // List of items they want
                                        ];
                                    }
                                    // Add the item to this student's list
                                    $grouped_requests[$b_id]['items'][] = $req;
                                }
                            }
                            ?>

                            <?php if (!empty($grouped_requests)): ?>
                                <?php foreach ($grouped_requests as $student_id => $group): ?>
                                    <?php $student = $group['details']; ?>
                                    <tr>
                                        <td>
                                            <div class="fw-bold text-dark"><?php echo htmlspecialchars($student['borrower_name']); ?></div>
                                            <div class="small text-muted">
                                                <i class="fas fa-id-badge me-1"></i> <?php echo htmlspecialchars($student['grade_section']); ?>
                                            </div>
                                        </td>

                                        <td>
                                            <div class="small fw-bold text-primary"><?php echo htmlspecialchars($student['subject']); ?></div>
                                            <div class="small text-muted">Teacher: <?php echo htmlspecialchars($student['subject_teacher']); ?></div>
                                            <div class="mt-1 small text-secondary">
                                                <i class="far fa-calendar-alt me-1"></i> <?php echo date('M d', strtotime($student['date_requested'])); ?>
                                            </div>
                                        </td>

                                        <td colspan="2" class="p-0">
                                            <table class="table table-sm table-borderless mb-0">
                                                <?php foreach ($group['items'] as $item): ?>
                                                    <tr class="border-bottom">
                                                        <td class="ps-3" style="width: 60%;">
                                                            <div class="d-flex align-items-center">
                                                                <div class="fw-bold small me-2">
                                                                    <?php echo htmlspecialchars($item['equipment_name']); ?>
                                                                </div>
                                                                <span class="badge bg-primary rounded-pill">
                                                                    x<?php echo $item['quantity_requested']; ?>
                                                                </span>
                                                            </div>
                                                        </td>
                                                        
                                                        <td class="text-end pe-3">
                                                            <button class="btn btn-sm btn-info view-request-btn"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#requestDetailsModal"
                                                                    data-request-id="<?php echo $item['id']; ?>">
                                                                <i class="fas fa-edit text-white"></i> Review
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </table>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-center py-5 text-muted">
                                        <i class="fas fa-check-circle fa-2x text-success me-2"></i> 
                                        All pending requests have been processed!
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade <?php echo $active_tab == 'direct' ? 'show active' : ''; ?>" id="direct-borrowing" role="tabpanel" aria-labelledby="direct-tab">
                    <div class="borrow-section">
                        <div class="equipment-list flex-fill">
                            <h4 class="mb-3 text-black">Available Equipment (Direct Borrow)</h4>
                            <div class="d-flex justify-content-between mb-3">
                                <div class="input-group me-2">
                                    <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                                    <input type="text" id="equipmentSearchInput" class="form-control" placeholder="Search available equipment...">
                                </div>
                                <div class="dropend">
                                    <button class="btn btn-dark dropdown-toggle dropdown-toggle-split" type="button" id="categoryDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                        Category
                                    </button>
                                    <ul class="dropdown-menu" aria-labelledby="categoryDropdown">
                                        <li><a class="dropdown-item" href="BorrowE-admin.php?tab=direct&category=all" data-filter="all">All</a></li>
                                        <?php foreach ($categories as $category): ?>
                                        <li><a class="dropdown-item" href="BorrowE-admin.php?tab=direct&category=<?php echo htmlspecialchars($category['category_prefix']); ?>" data-filter="<?php echo htmlspecialchars($category['category_name']); ?>">
                                            <?php echo htmlspecialchars($category['category_name']); ?>
                                        </a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover" id="availableEquipmentTable">
                                    <thead class="table-light sticky-top">
                                        <tr>
                                            <th>Equipment Code</th>
                                            <th>Equipment Name</th>
                                            <th>Available</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($available_equipment)): ?>
                                        <?php foreach ($available_equipment as $eq): ?>
                                        <tr data-equipment-id="<?php echo $eq['equipment_id']; ?>" data-equipment-name="<?php echo htmlspecialchars($eq['equipment_name']); ?>" data-available-qty="<?php echo $eq['available_quantity']; ?>" data-original-qty="<?php echo $eq['available_quantity']; ?>">
                                            <td><?php echo htmlspecialchars($eq['equipment_code']); ?></td>
                                            <td><?php echo htmlspecialchars($eq['equipment_name']); ?></td>
                                            <td><span class="available-qty-display"><?php echo $eq['available_quantity']; ?></span></td>
                                            <td>
                                                <button class="btn btn-sm btn-success add-to-borrow-btn" <?php echo ($eq['available_quantity'] == 0) ? 'disabled' : ''; ?>>
                                                    <i class="fas fa-plus"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center">No available equipment found.</td>
                                        </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <nav aria-label="Page navigation">
                                <ul class="pagination pagination-sm justify-content-center mt-3">
                                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?tab=direct&page=<?php echo $page - 1; ?><?php echo isset($_GET['category']) ? '&category=' . urlencode($_GET['category']) : ''; ?>" aria-label="Previous">
                                            <span aria-hidden="true">&laquo;</span>
                                        </a>
                                    </li>
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $page === $i ? 'active' : ''; ?>">
                                            <a class="page-link" href="?tab=direct&page=<?php echo $i; ?><?php echo isset($_GET['category']) ? '&category=' . urlencode($_GET['category']) : ''; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?tab=direct&page=<?php echo $page + 1; ?><?php echo isset($_GET['category']) ? '&category=' . urlencode($_GET['category']) : ''; ?>" aria-label="Next">
                                            <span aria-hidden="true">&raquo;</span>
                                        </a>
                                    </li>
                                </ul
                            </nav>
                        </div>

                        <div class="borrower-details flex-fill">
                            <div class="card p-3 h-100 d-flex flex-column">
                                <h4 class="card-title text-black">Borrower Details</h4>
                                <div id="borrowerDetailsDisplay" class="mb-3">
                                    <p class="text-muted">No borrower details entered yet.</p>
                                </div>
                                <div class="d-flex gap-2 mt-auto">
                                    <button type="button" class="btn btn-primary flex-grow-1" id="borrowerDetailsBtn" data-bs-toggle="modal" data-bs-target="#borrowerDetailsModal">
                                        <i class="fas fa-user-plus me-2"></i> Enter Borrower Details
                                    </button>
                                    <button type="button" class="btn btn-danger btn-sm" id="newBorrowerBtn" style="display: none;" data-bs-toggle="modal" data-bs-target="#newBorrowerConfirmModal">
                                        <i class="fas fa-undo"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="borrow-summary mt-4">
                        <h4 class="mb-3 text-black">Summary of Items to Borrow</h4>
                        <div class="table-responsive">
                            <table class="table table-bordered" id="borrowedItemsTable">
                                <thead class="table-light">
                                    <tr>
                                        <th>Equipment Name</th>
                                        <th>Quantity</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="borrowedItemsTableBody">
                                    </tbody>
                            </table>
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-secondary" id="clearBorrowedItemsBtn">Clear All</button>
                            <button type="button" class="btn btn-success" id="submitBorrowBtn">Submit Borrow</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
    document.addEventListener("DOMContentLoaded", function() {

        // === General Alert Modal Handler (Replaced showToast) ===
        const alertModal = new bootstrap.Modal(document.getElementById('alertModal'));

        function showAlertModal(title, message, type) {
            const header = document.getElementById('alertModalHeader');
            const modalTitle = document.getElementById('alertModalLabel');
            const body = document.getElementById('alertModalBody');
            
            // Clear existing classes
            header.classList.remove('success', 'error', 'warning', 'info');
            
            let iconClass = '';
            let defaultTitle = title;
            let titlePrefix = '';
            
            if (type === 'success') {
                header.classList.add('success');
                iconClass = 'fas fa-check-circle text-success';
                titlePrefix = 'Success';
            } else if (type === 'error') {
                header.classList.add('error');
                iconClass = 'fas fa-times-circle text-danger';
                titlePrefix = 'Error';
            } else if (type === 'warning') {
                header.classList.add('warning');
                iconClass = 'fas fa-exclamation-triangle text-warning';
                titlePrefix = 'Warning';
            } else if (type === 'info') {
                header.classList.add('info');
                iconClass = 'fas fa-info-circle text-info';
                titlePrefix = 'Info';
            } else {
                 // Default to primary blue for unclassified alerts
                header.classList.add('info');
                iconClass = 'fas fa-info-circle text-primary';
                titlePrefix = 'Alert';
            }

            modalTitle.innerHTML = `<i class="${iconClass} modal-icon"></i> ${defaultTitle || titlePrefix}`;
            body.innerHTML = `<p class="lead">${message}</p>`;

            alertModal.show();
        }

         // === New Borrower Search Feature (AJAX) ===
        const searchBorrowerBtn = document.getElementById('searchBorrowerBtn');
        const borrowerIdInput = document.getElementById('modal_borrower_id');
        const firstNameInput = document.getElementById('modal_borrower_first_name');
        const lastNameInput = document.getElementById('modal_borrower_last_name');
        const gradeSectionInput = document.getElementById('modal_borrower_grade_section');

        async function searchBorrower(borrowerId) {
            if (!borrowerId) {
                showAlertModal('Input Required', "Please enter a Borrower's ID to search.", 'warning');
                return;
            }

            // Optional: Disable button/show loading state
            searchBorrowerBtn.disabled = true;
            searchBorrowerBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Searching...';

            try {
                // Use jQuery for AJAX for consistency with the existing script structure
                const result = await $.ajax({
                    url: 'search_borrower.php', // The new handler file
                    type: 'GET',
                    data: { borrower_id: borrowerId },
                    dataType: 'json'
                });

                if (result.status === 'success') {
                    // Success: Pre-fill the fields
                    firstNameInput.value = result.details.borrower_first_name || '';
                    lastNameInput.value = result.details.borrower_last_name || '';
                    gradeSectionInput.value = result.details.grade_section || '';
                    // Clear the variable fields
                    document.getElementById('modal_borrower_subject').value = '';
                    document.getElementById('modal_subject_teacher').value = '';

                    showAlertModal('Details Found', result.message, 'success');
                } else if (result.status === 'not_found') {
                    // Not Found: Clear name/section fields but keep the ID
                    firstNameInput.value = '';
                    lastNameInput.value = '';
                    gradeSectionInput.value = '';
                    showAlertModal('No Record', result.message, 'info');
                } else {
                    // Error
                    showAlertModal('Error', result.message || 'An unknown error occurred during search.', 'error');
                }

            } catch (error) {
                console.error('Search error:', error);
                // Handle HTTP errors, e.g., 404, 500, or parse error
                const errorMessage = error.responseJSON ? error.responseJSON.message : 'System error during search. Check console.';
                showAlertModal('System Error', errorMessage, 'error');
            } finally {
                // Re-enable button
                searchBorrowerBtn.disabled = false;
                searchBorrowerBtn.innerHTML = '<i class="fas fa-search"></i> Search';
            }
        }

        searchBorrowerBtn.addEventListener('click', function() {
            searchBorrower(borrowerIdInput.value.trim());
        });

        // Optional: Trigger search on 'Enter' key press in the ID field
        borrowerIdInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault(); // Prevent form submission if it were a form
                searchBorrower(borrowerIdInput.value.trim());
            }
        });

        // The previous `showSubmissionModal` is now `showAlertModal`

        // === Form and Data Elements ===
        const availableEquipmentTable = document.getElementById('availableEquipmentTable');
        const borrowedItemsTableBody = document.getElementById('borrowedItemsTableBody');
        const clearBorrowedItemsBtn = document.getElementById('clearBorrowedItemsBtn');
        const submitBorrowBtn = document.getElementById('submitBorrowBtn');
        const equipmentSearchInput = document.getElementById('equipmentSearchInput');

        const borrowerDetailsBtn = document.getElementById('borrowerDetailsBtn');
        const newBorrowerBtn = document.getElementById('newBorrowerBtn');
        const newBorrowerConfirmModal = new bootstrap.Modal(document.getElementById('newBorrowerConfirmModal'));
        const confirmNewBorrowerBtn = document.getElementById('confirmNewBorrowerBtn');
        const borrowerDetailsModal = new bootstrap.Modal(document.getElementById('borrowerDetailsModal'));
        const saveBorrowerDetailsBtn = document.getElementById('saveBorrowerDetailsBtn');
        const borrowerDetailsDisplay = document.getElementById('borrowerDetailsDisplay');
        const csrfToken = "<?php echo $csrf_token; ?>";
        const currentAdminUser = "<?php echo htmlspecialchars($username); ?>";

        let borrowedItems = {};
        let borrowerDetails = {};
        
        const borrowerInputsMap = {
        'modal_borrower_id': 'borrower_id',
        'modal_borrower_first_name': 'borrower_first_name',
        'modal_borrower_middle_initial': 'borrower_middle_initial', // <--- ADDED
        'modal_borrower_last_name': 'borrower_last_name',
        'modal_borrower_subject': 'subject',
        'modal_borrower_grade_section': 'grade_section',
        'modal_subject_teacher': 'subject_teacher',
        'modal_borrow_date': 'date_borrowed',
        'modal_return_date': 'expected_return_date'
    };

        // === Initialization ===
        function initializeData() {
            // Check current active tab on load
            const activeTab = new URLSearchParams(window.location.search).get('tab') || 'direct';
            // Only load local storage data for the Direct Borrowing tab
            if (activeTab === 'direct') {
                borrowedItems = JSON.parse(localStorage.getItem('borrowedItems')) || {};
                borrowerDetails = JSON.parse(localStorage.getItem('borrowerDetails')) || {};
                updateBorrowedItemsTable();
                setBorrowerDetailsDisplay();
            } else {
                // Clear local storage data if switching away from the direct tab
                localStorage.removeItem('borrowedItems');
                localStorage.removeItem('borrowerDetails');
            }
            
            // Add event listener to update URL on tab change
            const tabs = document.querySelectorAll('#borrowAdminTabs button');
            tabs.forEach(tab => {
                tab.addEventListener('shown.bs.tab', function (event) {
                    const tabId = event.target.getAttribute('data-bs-target').substring(1); // e.g., 'direct-borrowing'
                    const tabName = tabId === 'direct-borrowing' ? 'direct' : 'request';
                    const newUrl = new URL(window.location.href);
                    newUrl.searchParams.set('tab', tabName);
                    // Use replaceState to change URL without reloading the page
                    window.history.replaceState(null, '', newUrl.toString());
                    
                    // Re-initialize data for the direct borrow tab if switching to it
                    if (tabName === 'direct') {
                        // Reload data from local storage for Direct Borrow tab
                        borrowedItems = JSON.parse(localStorage.getItem('borrowedItems')) || {};
                        borrowerDetails = JSON.parse(localStorage.getItem('borrowerDetails')) || {};
                        updateBorrowedItemsTable();
                        setBorrowerDetailsDisplay();
                    } else {
                         // Clear local storage data if switching away from the direct tab
                        localStorage.removeItem('borrowedItems');
                        localStorage.removeItem('borrowerDetails');
                    }
                });
            });
        }
        initializeData();

        // === Helper Functions for Direct Borrowing ===
        function updateAvailableQuantityDisplay(id, newQty) {
            const availableRow = availableEquipmentTable.querySelector(`tr[data-equipment-id="${id}"]`);
            if (availableRow) {
                const displaySpan = availableRow.querySelector('.available-qty-display');
                displaySpan.textContent = newQty;
                availableRow.dataset.availableQty = newQty;
                const addButton = availableRow.querySelector('.add-to-borrow-btn');
                if (newQty <= 0) {
                    addButton.disabled = true;
                } else {
                    addButton.disabled = false;
                }
            }
        }

        function updateBorrowedItemsTable() {
            borrowedItemsTableBody.innerHTML = '';
            let hasItems = false;
            for (const id in borrowedItems) {
                hasItems = true;
                const item = borrowedItems[id];
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${item.name}</td>
                    <td>
                        <div class="quantity-controls">
                            <button type="button" class="btn btn-sm btn-outline-secondary minus-btn" data-equipment-id="${id}"><i class="fas fa-minus"></i></button>
                            <input type="number" class="form-control quantity-input" value="${item.quantity}" min="1" max="${item.original_available_quantity}" data-equipment-id="${id}" style="width: 70px;">
                            <button type="button" class="btn btn-sm btn-outline-secondary plus-btn" data-equipment-id="${id}"><i class="fas fa-plus"></i></button>
                        </div>
                    </td>
                    <td>
                        <button type="button" class="btn btn-danger btn-sm remove-item-btn" data-equipment-id="${id}"><i class="fas fa-trash"></i> Remove</button>
                    </td>
                `;
                borrowedItemsTableBody.appendChild(row);
            }

            if (!hasItems) {
                borrowedItemsTableBody.innerHTML = '<tr><td colspan="3" class="text-center">No items selected yet.</td></tr>';
                submitBorrowBtn.disabled = true;
                clearBorrowedItemsBtn.disabled = true;
            } else {
                submitBorrowBtn.disabled = false;
                clearBorrowedItemsBtn.disabled = false;
            }

            localStorage.setItem('borrowedItems', JSON.stringify(borrowedItems));
        }

        function setBorrowerDetailsDisplay() {
            if (Object.keys(borrowerDetails).length > 0) {
                const borrowerFullName = `${borrowerDetails.borrower_first_name} ${borrowerDetails.borrower_last_name}`;
                const displayHTML = `
                    <p><strong>Borrower ID:</strong> ${borrowerDetails.borrower_id}</p>
                    <p><strong>Name:</strong> ${borrowerFullName}</p>
                    <p><strong>Subject:</strong> ${borrowerDetails.subject}</p>
                    <p><strong>Grade & Section:</strong> ${borrowerDetails.grade_section}</p>
                    <p><strong>Subject Teacher:</strong> ${borrowerDetails.subject_teacher}</p>
                    <p><strong>Borrow Date:</strong> ${borrowerDetails.date_borrowed}</p>
                    <p><strong>Expected Return Date:</strong> ${borrowerDetails.expected_return_date}</p>
                `;
                borrowerDetailsDisplay.innerHTML = displayHTML;
                borrowerDetailsBtn.innerHTML = '<i class="fas fa-check-circle me-2"></i> Edit Borrower Details';
                borrowerDetailsBtn.classList.remove('btn-primary');
                borrowerDetailsBtn.classList.add('borrower-details-saved');
                newBorrowerBtn.style.display = 'block';
            } else {
                borrowerDetailsDisplay.innerHTML = `<p class="text-muted">No borrower details entered yet.</p>`;
                borrowerDetailsBtn.innerHTML = '<i class="fas fa-user-plus me-2"></i> Enter Borrower Details';
                borrowerDetailsBtn.classList.remove('borrower-details-saved');
                borrowerDetailsBtn.classList.add('btn-primary');
                newBorrowerBtn.style.display = 'none';
            }
        }

        function clearAllData() {
            // Reset borrower details
            borrowerDetails = {};
            localStorage.removeItem('borrowerDetails');
            setBorrowerDetailsDisplay();
            
            // Reset borrowed items
            for (const id in borrowedItems) {
                const item = borrowedItems[id];
                // Find the original row to reset the display quantity
                const originalRow = availableEquipmentTable.querySelector(`tr[data-equipment-id="${id}"]`);
                if(originalRow) {
                     updateAvailableQuantityDisplay(id, parseInt(originalRow.dataset.originalQty));
                }
            }
            borrowedItems = {};
            updateBorrowedItemsTable();
            localStorage.removeItem('borrowedItems');
        }

        // === Direct Borrowing Event Listeners ===
        availableEquipmentTable.addEventListener('click', function(event) {
            if (event.target.closest('.add-to-borrow-btn')) {
                const row = event.target.closest('tr');
                const id = row.dataset.equipmentId;
                const name = row.dataset.equipmentName;
                const original_available_qty = parseInt(row.dataset.originalQty);
                let currentQuantity = borrowedItems[id] ? borrowedItems[id].quantity : 0;
                
                if (currentQuantity < original_available_qty) {
                    currentQuantity++;
                    if (borrowedItems[id]) {
                        borrowedItems[id].quantity = currentQuantity;
                    } else {
                        borrowedItems[id] = { 
                            id: id, 
                            name: name, 
                            quantity: 1, 
                            // Store original available qty for validation
                            original_available_quantity: original_available_qty 
                        };
                    }
                    updateBorrowedItemsTable();
                    updateAvailableQuantityDisplay(id, original_available_qty - currentQuantity);
                } else {
                    showAlertModal('Insufficient Stock', 'You have already selected all available items.', 'warning');
                }
            }
        });

        borrowedItemsTableBody.addEventListener('click', function(event) {
            const target = event.target.closest('button');
            if (!target) return;

            const id = target.dataset.equipmentId;
            if (!borrowedItems[id]) return;

            const item = borrowedItems[id];
            const oldQuantity = item.quantity;
            let newQuantity = oldQuantity;
            
            if (target.classList.contains('minus-btn')) {
                newQuantity = Math.max(1, oldQuantity - 1);
            } else if (target.classList.contains('plus-btn')) {
                if (oldQuantity < item.original_available_quantity) {
                    newQuantity = oldQuantity + 1;
                } else {
                    showAlertModal('Max Quantity Reached', `You cannot borrow more than the available stock for this item.`, 'warning');
                }
            } else if (target.classList.contains('remove-item-btn')) {
                // When removing, restore the original quantity
                updateAvailableQuantityDisplay(id, parseInt(item.original_available_quantity));
                delete borrowedItems[id];
                updateBorrowedItemsTable();
                return;
            }

            if (newQuantity !== oldQuantity) {
                item.quantity = newQuantity;
                updateBorrowedItemsTable();
                updateAvailableQuantityDisplay(id, item.original_available_quantity - newQuantity);
            }
        });

        borrowedItemsTableBody.addEventListener('input', function(event) {
            if (event.target.classList.contains('quantity-input')) {
                const input = event.target;
                const id = input.dataset.equipmentId;
                const item = borrowedItems[id];
                const oldQuantity = item.quantity;
                let newQuantity = parseInt(input.value);

                if (isNaN(newQuantity) || newQuantity < 1) {
                    newQuantity = 1;
                } else if (newQuantity > item.original_available_quantity) {
                    newQuantity = item.original_available_quantity;
                    showAlertModal('Max Quantity Reached', `You cannot borrow more than the available stock.`, 'warning');
                }
                
                if (newQuantity !== oldQuantity) {
                    item.quantity = newQuantity;
                    updateBorrowedItemsTable();
                    updateAvailableQuantityDisplay(id, item.original_available_quantity - newQuantity);
                }
            }
        });

        clearBorrowedItemsBtn.addEventListener('click', function() {
            clearAllData();
            showAlertModal('Cleared', 'All items and borrower details have been cleared.', 'success');
        });

        equipmentSearchInput.addEventListener('keyup', function() {
            const filter = equipmentSearchInput.value.toLowerCase();
            const rows = availableEquipmentTable.querySelectorAll('tbody tr');
            rows.forEach(row => {
                const equipmentName = row.cells[1].textContent.toLowerCase();
                const equipmentCode = row.cells[0].textContent.toLowerCase();
                if (equipmentName.includes(filter) || equipmentCode.includes(filter)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });

        saveBorrowerDetailsBtn.addEventListener('click', function() {
            const borrowDateInput = document.getElementById('modal_borrow_date');
            const returnDateInput = document.getElementById('modal_return_date');
            const borrowDate = new Date(borrowDateInput.value);
            const returnDate = new Date(returnDateInput.value);

            let isValid = true;
            let tempDetails = {};
            for (const modalId in borrowerInputsMap) {
                const input = document.getElementById(modalId);
                if (!input.value) {
                    isValid = false;
                    break;
                }
                // Store all inputs as they are needed for the UI display/modal repopulation
                tempDetails[borrowerInputsMap[modalId]] = input.value;
            }
            
            // Check validity again
            if (!isValid) {
                showAlertModal('Missing Information', 'Please fill out all borrower details.', 'error');
                return;
            }

            if (returnDate < borrowDate) {
                showAlertModal('Invalid Dates', 'The expected return date cannot be before the borrow date.', 'error');
                return;
            }

            borrowerDetails = tempDetails;
            localStorage.setItem('borrowerDetails', JSON.stringify(borrowerDetails));
            setBorrowerDetailsDisplay();
            borrowerDetailsModal.hide();
            showAlertModal('Success', 'Borrower details have been successfully saved.', 'success');
        });

        borrowerDetailsModal._element.addEventListener('show.bs.modal', function () { 
        if (Object.keys(borrowerDetails).length > 0) {
            // Populate inputs from saved details
            document.getElementById('modal_borrower_id').value = borrowerDetails.borrower_id || '';
            document.getElementById('modal_borrower_first_name').value = borrowerDetails.borrower_first_name || '';
            document.getElementById('modal_borrower_middle_initial').value = borrowerDetails.borrower_middle_initial || ''; // <--- ADDED
            document.getElementById('modal_borrower_last_name').value = borrowerDetails.borrower_last_name || '';
            document.getElementById('modal_borrower_subject').value = borrowerDetails.subject || '';
            document.getElementById('modal_borrower_grade_section').value = borrowerDetails.grade_section || '';
            document.getElementById('modal_subject_teacher').value = borrowerDetails.subject_teacher || '';
            document.getElementById('modal_borrow_date').value = borrowerDetails.date_borrowed || '';
            document.getElementById('modal_return_date').value = borrowerDetails.expected_return_date || '';
        } else {
            // Clear inputs if no saved details
            document.getElementById('modal_borrower_id').value = '';
            document.getElementById('modal_borrower_first_name').value = '';
            document.getElementById('modal_borrower_middle_initial').value = ''; // <--- ADDED
            document.getElementById('modal_borrower_last_name').value = '';
            document.getElementById('modal_borrower_subject').value = '';
            document.getElementById('modal_borrower_grade_section').value = '';
            document.getElementById('modal_subject_teacher').value = '';
            document.getElementById('modal_borrow_date').value = new Date().toISOString().slice(0, 10);
            document.getElementById('modal_return_date').value = '';
        }
    });

        confirmNewBorrowerBtn.addEventListener('click', function() {
            borrowerDetails = {};
            localStorage.removeItem('borrowerDetails');
            setBorrowerDetailsDisplay();
            newBorrowerConfirmModal.hide();
            showAlertModal('Cleared', 'Borrower details have been cleared.', 'success');
        });
        
        // Final submission for DIRECT BORROWING
        submitBorrowBtn.addEventListener('click', async function() {
            if (Object.keys(borrowerDetails).length === 0) {
                showAlertModal('Missing Details', 'Please enter the borrower\'s details first.', 'warning');
                return;
            }
            if (Object.keys(borrowedItems).length === 0) {
                showAlertModal('No Items Selected', 'Please add at least one item to borrow.', 'warning');
                return;
            }
            
            submitBorrowBtn.disabled = true;

            // Prepare the data structure for the backend handler, mapping JS keys to DB column names
            const borrowData = {
                action: 'direct_borrow', // New action type
                admin_username: currentAdminUser,
               borrower_details: {
                        borrower_id: borrowerDetails.borrower_id,
                        borrower_first_name: borrowerDetails.borrower_first_name,
                        borrower_middle_initial: borrowerDetails.borrower_middle_initial, // <--- ADDED THIS LINE
                        borrower_last_name: borrowerDetails.borrower_last_name,
                        // Mapping to DB column names:
                        borrower_subject: borrowerDetails.subject,
                        borrower_grade_section: borrowerDetails.grade_section,
                        subject_teacher: borrowerDetails.subject_teacher,
                        borrow_date: borrowerDetails.date_borrowed,
                        return_date: borrowerDetails.expected_return_date,
                    },
                borrowed_items: Object.values(borrowedItems).map(item => ({ equipment_id: item.id, quantity: item.quantity })),
                csrf_token: csrfToken
            };

            try {
                const response = await fetch('borrow_handler.php', { // Target the new handler file
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(borrowData),
                });

                const result = await response.json();
                
                // --- MODIFIED TO USE NEW ALERT MODAL ---
                // Renamed from showSubmissionModal to showAlertModal
                showAlertModal(result.status === 'success' ? 'Transaction Successful' : 'Transaction Failed', result.message, result.status);
                // --- END MODIFICATION ---
                
                if (result.status === 'success') {
                    clearAllData();
                    // Reload the page to refresh the available equipment list and request count
                    // Delaying the reload ensures the admin has time to read the modal
                    // NOTE: This relies on the modal being dismissed, or the reload will happen anyway after 3 seconds.
                    setTimeout(() => window.location.reload(), 3000); 
                }
            } catch (error) {
                console.error('Error:', error);
                // Still show the modal for system errors
                showAlertModal('System Error', 'A system error occurred. Please check the network and try again.', 'error');
            } finally {
                submitBorrowBtn.disabled = false;
            }
        });

        // ===============================================
        // === REQUEST MANAGEMENT HANDLERS (NEW) =========
        // ===============================================

        const requestDetailsModal = new bootstrap.Modal(document.getElementById('requestDetailsModal'));
        let activeRequestId = null;

        // AJAX function to fetch request details for the modal
        async function fetchRequestDetails(requestId) {
            try {
                const response = await fetch(`borrow_handler.php?action=fetch_request_details&request_id=${requestId}`);
                const result = await response.json();

                if (result.status === 'success') {
                    return result.data;
                } else {
                    showAlertModal('Fetch Error', result.message, 'error');
                    return null;
                }
            } catch (error) {
                console.error('Error fetching request details:', error);
                showAlertModal('System Error', 'Could not retrieve request details.', 'error');
                return null;
            }
        }
        
        // Event listener to show Request Details Modal
        document.querySelectorAll('.view-request-btn').forEach(button => {
            button.addEventListener('click', async function() {
                activeRequestId = this.getAttribute('data-request-id');
                // Get the data which includes borrower info and item availability check
                const responseData = await fetchRequestDetails(activeRequestId);

                if (responseData) {
                    const requestData = responseData.details;
                    
                    // Populate Borrower Details
                    document.getElementById('modal_req_id').textContent = activeRequestId;
                    document.getElementById('modal_req_name').textContent = requestData.borrower_name;
                    document.getElementById('modal_req_teacher').textContent = requestData.subject_teacher;
                    document.getElementById('modal_req_date').textContent = requestData.date_requested;
                    document.getElementById('modal_req_return_date').textContent = requestData.expected_return_date;
                    document.getElementById('modal_req_section').textContent = requestData.grade_section;

                    // Populate Requested Items Table
                    const itemsBody = document.getElementById('modal_requested_items_body');
                    itemsBody.innerHTML = '';
                    let canApprove = true;

                   responseData.items.forEach(item => {
                        const row = document.createElement('tr');
                        
                        // Logic: The absolute maximum they can approve is the requested amount OR the available stock (whichever is lower)
                        const maxAllowed = Math.min(item.quantity_requested, item.available_stock);
                        
                        let statusClass = 'table-success'; 
                        let statusText = 'Available';

                        if (item.available_stock <= 0) {
                            statusClass = 'table-danger'; 
                            statusText = 'No Stock';
                        } else if (item.quantity_requested > item.available_stock) {
                            statusClass = 'table-warning'; 
                            statusText = 'Partial Stock';
                        }

                        row.className = statusClass;
                        // *** FIX: max attribute changed to maxAllowed ***
                        row.innerHTML = `
                            <td>${item.equipment_name}</td>
                            <td>${item.quantity_requested}</td>
                            <td>
                                <input type="number" 
                                    class="form-control form-control-sm fulfillment-qty" 
                                    data-equipment-id="${item.equipment_id}" 
                                    value="${maxAllowed}" 
                                    min="0" 
                                    max="${maxAllowed}" 
                                    style="width: 80px; border: 1px solid #007bff; font-weight: bold;"
                                    oninput="if(this.value > ${maxAllowed}) this.value = ${maxAllowed}; if(this.value < 0) this.value = 0;">
                            </td>
                            <td>${item.available_stock}</td>
                            <td><span class="badge bg-${statusClass === 'table-danger' ? 'danger' : (statusClass === 'table-warning' ? 'warning' : 'success')}">${statusText}</span></td>
                        `;
                        itemsBody.appendChild(row);
                    });

                    // Update Approve Button State
                    const approveBtn = document.getElementById('approveRequestBtn');
                    const rejectBtn = document.getElementById('rejectRequestBtn');
                    approveBtn.disabled = !canApprove;
                    rejectBtn.disabled = false; // Always allow rejection
                    approveBtn.textContent = canApprove ? 'Approve & Fulfill' : 'Cannot Approve (Low Stock)';
                } else {
                     // If fetch failed, disable both buttons to prevent action
                    document.getElementById('approveRequestBtn').disabled = true;
                    document.getElementById('rejectRequestBtn').disabled = true;
                }
            });
        });

        // Event listener for Approve & Fulfill button
        /* NEW CODE - Replace the approveRequestBtn listener with this */
       // --- FIND THIS SECTION IN YOUR JS AND REPLACE IT ---
document.getElementById('approveRequestBtn').addEventListener('click', async function() {
    if (!activeRequestId) return;

    // 1. COLLECT THE QUANTITY YOU TYPED
    const fulfillmentItems = [];
    document.querySelectorAll('.fulfillment-qty').forEach(input => {
        fulfillmentItems.push({
            equipment_id: input.getAttribute('data-equipment-id'),
            quantity: parseInt(input.value) // This grabs your custom number!
        });
    });

    // 2. DISABLE BUTTON
    this.disabled = true;

    // 3. SEND DATA TO BACKEND
    const actionData = {
        action: 'fulfill_request',
        request_id: activeRequestId,
        admin_username: currentAdminUser,
        items: fulfillmentItems, // Sending the custom quantity here
        csrf_token: csrfToken
    };

    // 4. PERFORM ACTION
    const success = await handleRequestAction(actionData, 'Fulfillment Approval');
    
    if (success) {
        requestDetailsModal.hide();
        setTimeout(() => window.location.reload(), 1000); 
    } else {
        this.disabled = false;
    }
});

        // Event listener for Reject Request button
        document.getElementById('rejectRequestBtn').addEventListener('click', async function() {
            if (!activeRequestId) return;
            
            this.disabled = true;

            const actionData = {
                action: 'reject_request',
                request_id: activeRequestId,
                admin_username: currentAdminUser,
                csrf_token: csrfToken
            };

            const success = await handleRequestAction(actionData, 'Rejection');
            
            if (success) {
                requestDetailsModal.hide();
                // Reload the page to refresh the pending list
                setTimeout(() => window.location.reload(), 200); 
            } else {
                this.disabled = false;
            }
        });

        // General function to handle request actions
        async function handleRequestAction(data, actionName) {
            try {
                const response = await fetch('borrow_handler.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(data),
                });

                const result = await response.json();

                if (result.status === 'success') {
                    showAlertModal(actionName + ' Success!', result.message, 'success');
                    return true;
                } else {
                    showAlertModal(actionName + ' Error', result.message, 'error');
                    return false;
                }
            } catch (error) {
                console.error(`Error during ${actionName}:`, error);
                showAlertModal('System Error', `An unexpected error occurred during ${actionName}. Please try again.`, 'error');
                return false;
            }
        }


        // Logout functionality
        const logoutModal = new bootstrap.Modal(document.getElementById('staticBackdrop'));
        const confirmLogoutBtn = document.getElementById('confirmLogoutBtn');
        const loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));

        if (confirmLogoutBtn) {
            confirmLogoutBtn.addEventListener('click', function() {
                logoutModal.hide();
                loadingModal.show();
                // Clear all local data on logout for security and clean session reset
                localStorage.removeItem('borrowedItems');
                localStorage.removeItem('borrowerDetails');
                setTimeout(() => {
                    window.location.href = 'logout.php';
                }, 1000);
            });
        }
    });
    </script>
</body>
</html>