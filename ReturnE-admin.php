<?php
include("db_connect.php");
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

// Generate CSRF token for the form
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Handle Equipment Return Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['return_equipment'])) {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        $_SESSION['return_status'] = 'error';
        $_SESSION['return_message'] = 'Invalid request. Please try again.';
        header("Location: ReturnE-admin.php");
        exit();
    }
    
    $borrow_transaction_id = $_POST['transaction_id'];
    $returned_items = json_decode($_POST['returned_items'], true);

    $conn->begin_transaction();

    try {
        foreach ($returned_items as $item) {
            $individual_item_id = $item['item_id'];
            $condition = $item['condition']; // 'Good', 'Damaged', or 'Lost'

            // --- START: FIX APPLIED HERE ---
            
            // 1. DETERMINE NEW STATUS FOR INVENTORY
            // Logic:
            // - Good    -> available
            // - Damaged -> maintenance (This HIDES it from the borrow list)
            // - Lost    -> lost (This HIDES it from the borrow list)
            $new_status = 'available'; 
            $new_condition = 'Good';

            if ($condition === 'Damaged') {
                $new_status = 'maintenance'; 
                $new_condition = 'Damaged';
            } elseif ($condition === 'Lost' || $condition === 'Missing') {
                $new_status = 'lost';
                $new_condition = 'Lost';
            } elseif ($condition === 'Good') {
                $new_status = 'available';
                $new_condition = 'Good';
            }

            // 2. UPDATE MAIN INVENTORY (individual_equipment_items)
            // Updates 'status' to block borrowing, and 'item_condition' for reports
            $stmt_update_item_status = $conn->prepare("UPDATE individual_equipment_items SET status = ?, item_condition = ? WHERE item_id = ?");
            if (!$stmt_update_item_status) {
                throw new Exception("Prepare inventory failed: " . $conn->error);
            }
            $stmt_update_item_status->bind_param("ssi", $new_status, $new_condition, $individual_item_id);
             if (!$stmt_update_item_status->execute()) {
                throw new Exception("Execute inventory failed: " . $stmt_update_item_status->error);
            }
            $stmt_update_item_status->close();
            
            // 3. UPDATE TRANSACTION HISTORY (borrowed_items)
            // CORRECTED: Removed 'returned_at' because your table doesn't have it.
            $stmt_update_borrowed_item = $conn->prepare("UPDATE borrowed_items SET is_returned = 1, return_condition = ? WHERE borrow_transaction_id = ? AND individual_item_id = ?");

            if (!$stmt_update_borrowed_item) {
                throw new Exception("Prepare history failed: " . $conn->error);
            }
            $stmt_update_borrowed_item->bind_param("sii", $condition, $borrow_transaction_id, $individual_item_id); 
            if (!$stmt_update_borrowed_item->execute()) {
                throw new Exception("Execute history failed: " . $stmt_update_borrowed_item->error);
            }
            $stmt_update_borrowed_item->close();
            
            // --- END: FIX APPLIED ---
        }

        // Check if all items in the transaction are now returned
        $stmt_check_all_returned = $conn->prepare("SELECT COUNT(*) FROM borrowed_items WHERE borrow_transaction_id = ? AND is_returned = 0");
        if (!$stmt_check_all_returned) {
            throw new Exception("Prepare statement failed: " . $conn->error);
        }
        $stmt_check_all_returned->bind_param("i", $borrow_transaction_id);
        if (!$stmt_check_all_returned->execute()) {
            throw new Exception("Execute statement failed: " . $stmt_check_all_returned->error);
        }
        $result_check = $stmt_check_all_returned->get_result();
        $row = $result_check->fetch_assoc();
        $not_returned_count = $row['COUNT(*)'];
        $stmt_check_all_returned->close();
        
        if ($not_returned_count == 0) {
            // Update the main transaction status to 'returned'
            // NOTE: This table (borrow_transactions) DOES have returned_at, so we keep it here.
            $stmt_update_transaction = $conn->prepare("UPDATE borrow_transactions SET transaction_status = 'returned', returned_at = NOW() WHERE borrow_transaction_id = ?");
            if (!$stmt_update_transaction) {
                throw new Exception("Prepare statement failed: " . $conn->error);
            }
            $stmt_update_transaction->bind_param("i", $borrow_transaction_id);
            if (!$stmt_update_transaction->execute()) {
                throw new Exception("Execute statement failed: " . $stmt_update_transaction->error);
            }
            $stmt_update_transaction->close();
        } else {
            // Update the main transaction status to 'partially_returned'
            $stmt_update_transaction = $conn->prepare("UPDATE borrow_transactions SET transaction_status = 'partially_returned' WHERE borrow_transaction_id = ?");
            if (!$stmt_update_transaction) {
                throw new Exception("Prepare statement failed: " . $conn->error);
            }
            $stmt_update_transaction->bind_param("i", $borrow_transaction_id);
            if (!$stmt_update_transaction->execute()) {
                throw new Exception("Execute statement failed: " . $stmt_update_transaction->error);
            }
            $stmt_update_transaction->close();
        }

        $conn->commit();
        $_SESSION['return_status'] = 'success';
        $_SESSION['return_message'] = 'Equipment successfully returned!';

    } catch (Exception $e) {
        $conn->rollback();
        error_log("Error returning equipment: " . $e->getMessage());
        $_SESSION['return_status'] = 'error';
        $_SESSION['return_message'] = 'Operation failed. Error: ' . $e->getMessage();
    }
    header("Location: ReturnE-admin.php");
    exit();
}

// Handle AJAX request to get borrowed items for a transaction
if (isset($_GET['action']) && $_GET['action'] == 'get_borrowed_items' && isset($_GET['transaction_id'])) {
    $transaction_id = intval($_GET['transaction_id']);
    
    $items = [];
    $sql = "
        SELECT 
            iei.item_id, 
            e.equipment_name, 
            iei.unique_item_code AS equipment_code,
            bi.is_returned
        FROM 
            borrowed_items bi
        JOIN 
            individual_equipment_items iei ON bi.individual_item_id = iei.item_id
        JOIN
            equipment e ON iei.equipment_id = e.id
        WHERE 
            bi.borrow_transaction_id = ?
        ORDER BY 
            e.equipment_name ASC
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $transaction_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }
    
    echo json_encode($items);
    exit();
}

// PAGINATION LOGIC
$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Fetch all transactions that are not yet fully returned
$search_query = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

$sql_count = "SELECT COUNT(*) AS total_count FROM borrow_transactions bt WHERE 1=1";
$sql_transactions = "
    SELECT
        bt.borrow_transaction_id,
        bt.borrower_first_name,
        bt.borrower_middle_initial,
        bt.borrower_last_name,
        bt.subject_teacher,
        bt.borrow_date,
        bt.return_date,
        bt.transaction_status,
        DATEDIFF(CURRENT_DATE(), bt.return_date) AS overdue_days
    FROM
        borrow_transactions bt
    WHERE 1=1
";

// Use arrays to dynamically build the query parameters
$params = [];
$types = '';

// Add search condition
if (!empty($search_query)) {
    $search_param = '%' . $search_query . '%';
    $sql_count .= " AND (bt.borrower_first_name LIKE ? OR bt.borrower_last_name LIKE ?)";
    $sql_transactions .= " AND (bt.borrower_first_name LIKE ? OR bt.borrower_last_name LIKE ?)";
    $types .= "ss";
    $params[] = &$search_param;
    $params[] = &$search_param;
}

// Add status filter
if ($status_filter === 'overdue') {
    $sql_count .= " AND bt.transaction_status != 'returned' AND DATEDIFF(CURRENT_DATE(), bt.return_date) > 0";
    $sql_transactions .= " AND bt.transaction_status != 'returned' AND DATEDIFF(CURRENT_DATE(), bt.return_date) > 0";
} else if ($status_filter !== 'all') {
    $sql_count .= " AND bt.transaction_status = ?";
    $sql_transactions .= " AND bt.transaction_status = ?";
    $types .= "s";
    $params[] = &$status_filter;
} else {
    // For 'all' filter, we show all non-returned transactions
    $sql_count .= " AND bt.transaction_status != 'returned'";
    $sql_transactions .= " AND bt.transaction_status != 'returned'";
}

$sql_transactions .= " ORDER BY bt.borrow_date DESC LIMIT ? OFFSET ?";

// Prepare and execute COUNT query
$stmt_count = $conn->prepare($sql_count);
// Dynamically bind parameters
if (!empty($params)) {
    $stmt_count->bind_param($types, ...$params);
}
$stmt_count->execute();
$total_items = $stmt_count->get_result()->fetch_assoc()['total_count'];
$stmt_count->close();

// Prepare and execute TRANSACTIONS query
$stmt_transactions = $conn->prepare($sql_transactions);
$types .= "ii";
$params[] = &$limit;
$params[] = &$offset;
// Dynamically bind parameters
if (!empty($params)) {
    $stmt_transactions->bind_param($types, ...$params);
}
$stmt_transactions->execute();
$transactions = $stmt_transactions->get_result();
$stmt_transactions->close();

$total_pages = ceil($total_items / $limit);

// Check for and unset session messages after displaying them
$return_status = $_SESSION['return_status'] ?? null;
$return_message = $_SESSION['return_message'] ?? null;
unset($_SESSION['return_status']);
unset($_SESSION['return_message']);
?>
<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Return Equipment</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
    <link rel="stylesheet" href="ReturnE-admin.css">
    <style>
        .table-responsive {
            max-height: 600px;
            overflow-y: auto;
        }
        .overdue {
            color: red;
            font-weight: bold;
        }
        /* Custom styles for the Submission Result Modal (copied from BorrowE-admin.php) */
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
    </style>
</head>

<body>
    <div class="sidebar">
            <div class="profile-section d-flex align-items-center">
            <img src="pictures & videos/user-profile.png" class="me-3" style="width: 70px; height: 70px;">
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
                                <img src="pictures & videos/shanle.png" class="img-fluid rounded-circle mb-2" width="120" height="120">
                                <h6 class="fw-bold mt-2">Shanlee June Mabazza</h6>
                                <p class="text-muted mb-1">Front-End Developer</p>
                            </div>

                            <div class="col-md-4">
                                <img src="pictures & videos/julss.png" class="img-fluid rounded-circle mb-2" width="120" height="120">
                                <h6 class="fw-bold mt-2">Julius Resmed Q. Aberin</h6>
                                <p class="text-muted mb-1">Back-End Developer</p>
                            </div>

                            <div class="col-md-4">
                                <img src="pictures & videos/roc.jpg" class="img-fluid rounded-circle mb-2" width="120" height="120">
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
                    <div class="modal-body text-black text-center" id="alertModalBody">
                        </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal fade" id="viewItemsModal" tabindex="-1" aria-labelledby="viewItemsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="viewItemsModalLabel">Borrowed Items</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Equipment Code</th>
                                        <th>Equipment Name</th>
                                        <th>Status</th> </tr>
                                    </tr>
                                </thead>
                                <tbody id="viewItemsTableBody">
                                    </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="receiveEquipmentModal" tabindex="-1" aria-labelledby="receiveEquipmentModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="receiveEquipmentModalLabel">Receive Equipment</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form id="receiveEquipmentForm" method="POST" action="">
                        <input type="hidden" name="transaction_id" id="returnTransactionId">
                        <input type="hidden" name="returned_items" id="returnedItemsJson">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                        <div class="modal-body">
                            <p id="borrowerInfo"></p>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm">
                                    <thead>
                                        <tr>
                                            <th>Item ID</th>
                                            <th>Equipment Name</th>
                                            <th>Condition on Return</th>
                                            <th>Receive</th>
                                        </tr>
                                    </thead>
                                    <tbody id="receiveItemsTableBody">
                                        </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success" name="return_equipment" id="confirmReturnBtn">Confirm Return</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="main-section">
            <h2 class="mb-4 text-black">Return Equipment</h2>
            <div class="card p-3 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="input-group" style="width: 300px;">
                        <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                        <input type="text" id="transactionSearch" class="form-control" placeholder="Search borrower..." value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>
                    <div class="d-flex">
                        <a href="?status=all" class="btn btn-secondary me-2">All</a>
                        <a href="?status=overdue" class="btn btn-danger me-2">Overdue</a>
                        <a href="?status=completed" class="btn btn-primary me-2">Pending Return</a>
                        <a href="?status=partially_returned" class="btn btn-warning text-dark">Partially Returned</a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th>Borrower Name</th>
                                <th>Subject Teacher</th>
                                <th>Borrow Date</th>
                                <th>Expected Return Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($transactions->num_rows > 0): ?>
                            <?php while ($row = $transactions->fetch_assoc()): ?>
                            <?php 
                                // Logic to add dot if MI exists (e.g. " A.")
                                $mi = !empty($row['borrower_middle_initial']) ? ' ' . $row['borrower_middle_initial'] . '.' : ''; 
                                $fullName = $row['borrower_first_name'] . $mi . ' ' . $row['borrower_last_name'];
                            ?>
                            <tr data-transaction-id="<?php echo $row['borrow_transaction_id']; ?>" data-borrower-name="<?php echo htmlspecialchars($fullName); ?>">
                                <td><?php echo htmlspecialchars($fullName); ?></td>
                                <td><?php echo htmlspecialchars($row['subject_teacher']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($row['borrow_date'])); ?></td>
                                <td class="<?php echo ($row['overdue_days'] > 0) ? 'overdue' : ''; ?>">
                                    <?php echo date('M d, Y', strtotime($row['return_date'])); ?>
                                    <?php if ($row['overdue_days'] > 0): ?>
                                        <span class="badge bg-danger ms-2">Overdue by <?php echo $row['overdue_days']; ?> days</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                        // Initialize with a default class if status doesn't match
                                        $status_class = 'bg-secondary';
                                        $text_class = 'text-white';
                                        
                                        if ($row['transaction_status'] == 'completed') {
                                            $status_class = 'bg-primary'; // Dark blue, keeps text-white
                                        } else if ($row['transaction_status'] == 'partially_returned') {
                                            $status_class = 'bg-warning';
                                            $text_class = 'text-dark'; // FIX: Light yellow, use text-dark
                                        } else if ($row['transaction_status'] == 'returned') {
                                            $status_class = 'bg-success';
                                            $text_class = 'text-dark'; // FIX: Light green, use text-dark
                                        } else if ($row['transaction_status'] == 'Fulfilled' || $row['transaction_status'] == 'Approved') {
                                            $status_class = 'bg-info';
                                            $text_class = 'text-dark'; // FIX: Light cyan, use text-dark
                                        }
                                        // The final output now uses both classes to ensure correct text color
                                        echo "<span class='badge {$status_class} {$text_class}'>".htmlspecialchars(ucfirst($row['transaction_status']))."</span>";
                                    ?>
                                </td>
                                <td>
                                    <button class="btn btn-info btn-sm view-items-btn text-white" data-bs-toggle="modal" data-bs-target="#viewItemsModal"><i class="fas fa-eye"></i></button>
                                    <button class="btn btn-success btn-sm receive-items-btn" data-bs-toggle="modal" data-bs-target="#receiveEquipmentModal"><i class="fas fa-check"></i></button>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                            <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center">No outstanding borrow transactions found.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <nav aria-label="Page navigation">
                    <ul class="pagination justify-content-center mt-3">
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : ''; ?><?php echo isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : ''; ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $page === $i ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?><?php echo isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : ''; ?><?php echo isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : ''; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo isset($_GET['search']) ? '&search=' . urlencode($_GET['search']) : ''; ?><?php echo isset($_GET['status']) ? '&status=' . urlencode($_GET['status']) : ''; ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            
            // === General Alert Modal Handler (Copied from BorrowE-admin.php) ===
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
            // === END General Alert Modal Handler ===

            // --- OLD ALERT LOGIC REPLACED ---
            const phpStatus = <?php echo json_encode($return_status); ?>;
            const phpMessage = <?php echo json_encode($return_message); ?>;

            if (phpStatus && phpMessage) {
                // Call the new universal modal instead of the old statusModal
                showAlertModal((phpStatus === 'success') ? 'Transaction Successful' : 'Transaction Failed', phpMessage, phpStatus);
            }
            // --- END REPLACEMENT ---

            // View Items button handler (UPDATED with Status Badge)
            document.querySelectorAll('.view-items-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const transactionId = this.closest('tr').dataset.transactionId;
                    const viewItemsTableBody = document.getElementById('viewItemsTableBody');
                    
                    // UPDATE: Changed colspan to 3 because we added a Status column
                    viewItemsTableBody.innerHTML = '<tr><td colspan="3" class="text-center">Loading...</td></tr>';

                    $.ajax({
                        url: 'ReturnE-admin.php',
                        type: 'GET',
                        data: {
                            action: 'get_borrowed_items',
                            transaction_id: transactionId
                        },
                        dataType: 'json',
                        success: function(items) {
                            viewItemsTableBody.innerHTML = '';
                            if (items.length > 0) {
                                items.forEach(item => {
                                    // LOGIC: Check if item is returned (1) or not (0)
                                    let statusBadge = '';
                                    if (item.is_returned == 1) {
                                        statusBadge = '<span class="badge bg-success">Returned</span>';
                                    } else {
                                        statusBadge = '<span class="badge bg-warning text-dark">Still Borrowed</span>';
                                    }

                                    const row = `
                                        <tr>
                                            <td>${item.equipment_code}</td>
                                            <td>${item.equipment_name}</td>
                                            <td>${statusBadge}</td> 
                                        </tr>
                                    `;
                                    viewItemsTableBody.innerHTML += row;
                                });
                            } else {
                                // UPDATE: Changed colspan to 3
                                viewItemsTableBody.innerHTML = '<tr><td colspan="3" class="text-center">No items found for this transaction.</td></tr>';
                            }
                        },
                        error: function() {
                            showAlertModal('Error', 'Failed to load items for viewing.', 'error');
                            // UPDATE: Changed colspan to 3
                            viewItemsTableBody.innerHTML = '<tr><td colspan="3" class="text-center text-danger">Failed to load items.</td></tr>';
                        }
                    });
                });
            });

            // Receive Equipment button handler
            document.querySelectorAll('.receive-items-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const transactionId = this.closest('tr').dataset.transactionId;
                    const borrowerName = this.closest('tr').dataset.borrowerName;
                    const receiveItemsTableBody = document.getElementById('receiveItemsTableBody');
                    
                    document.getElementById('receiveEquipmentModalLabel').textContent = `Receive Equipment for ${borrowerName}`;
                    document.getElementById('returnTransactionId').value = transactionId;
                    
                    receiveItemsTableBody.innerHTML = '<tr><td colspan="4" class="text-center">Loading...</td></tr>';
                    
                    $.ajax({
                        url: 'ReturnE-admin.php',
                        type: 'GET',
                        data: {
                            action: 'get_borrowed_items',
                            transaction_id: transactionId
                        },
                        dataType: 'json',
                        success: function(items) {
                            receiveItemsTableBody.innerHTML = '';
                            if (items.length > 0) {
                                let hasItemsToReturn = false;
                                items.forEach(item => {
                                    // Only show items that are not yet returned
                                    if (item.is_returned == 0) {
                                        hasItemsToReturn = true;
                                        const row = `
                                            <tr data-item-id="${item.item_id}">
                                                <td>${item.item_id}</td>
                                                <td>${item.equipment_name}</td>
                                                <td>
                                                    <select class="form-select form-select-sm item-condition">
                                                        <option value="Good" selected>Good</option>
                                                        <option value="Damaged">Damaged</option>
                                                        <option value="Lost">Lost</option>
                                                    </select>
                                                </td>
                                                <td>
                                                    <div class="form-check d-flex justify-content-center">
                                                        <input class="form-check-input item-checkbox" type="checkbox" value="" checked>
                                                    </div>
                                                </td>
                                            </tr>
                                        `;
                                        receiveItemsTableBody.innerHTML += row;
                                    }
                                });
                                if (!hasItemsToReturn) {
                                    receiveItemsTableBody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">All items for this transaction have been returned.</td></tr>';
                                    $('#confirmReturnBtn').prop('disabled', true);
                                } else {
                                     $('#confirmReturnBtn').prop('disabled', false);
                                }
                            } else {
                                receiveItemsTableBody.innerHTML = '<tr><td colspan="4" class="text-center text-muted">No items found for this transaction.</td></tr>';
                                $('#confirmReturnBtn').prop('disabled', true);
                            }
                        },
                        error: function() {
                            showAlertModal('Error', 'Failed to load items for receiving.', 'error');
                            receiveItemsTableBody.innerHTML = '<tr><td colspan="4" class="text-center text-danger">Failed to load items.</td></tr>';
                            $('#confirmReturnBtn').prop('disabled', true);
                        }
                    });
                });
            });

            // Handle form submission for returning equipment
            $('#receiveEquipmentForm').on('submit', function(e) {
                const returnedItems = [];
                $('#receiveItemsTableBody tr').each(function() {
                    const row = $(this);
                    const checkbox = row.find('.item-checkbox');
                    if (checkbox.is(':checked')) {
                        returnedItems.push({
                            item_id: row.data('item-id'),
                            condition: row.find('.item-condition').val()
                        });
                    }
                });
                
                if (returnedItems.length === 0) {
                    e.preventDefault();
                    showAlertModal('Validation Error', 'Please select at least one item to return.', 'warning');
                    return;
                }
                
                $('#returnedItemsJson').val(JSON.stringify(returnedItems));
            });
            
            // Handle search
            $('#transactionSearch').on('keypress', function(e) {
                if (e.which === 13) {
                    const searchQuery = $(this).val();
                    const currentUrl = new URL(window.location.href);
                    currentUrl.searchParams.set('search', searchQuery);
                    // Reset page to 1 for new search
                    currentUrl.searchParams.set('page', 1);
                    window.location.href = currentUrl.toString();
                }
            });

            // Logout Confirmation Logic (re-used)
            document.getElementById("confirmLogoutBtn").addEventListener("click", function () {
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500);
            });
        });
    </script>
</body>
</html>