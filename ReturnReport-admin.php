<?php
include("db_connect.php"); // Make sure db_connect.php establishes $conn

session_start();

// Check if user is logged in using username and role
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];

// -------------------------------------------------------------------------
// NEW FUNCTION: Fetch detailed equipment list for a specific transaction
// -------------------------------------------------------------------------
function fetch_returned_equipment_details($conn, $transaction_id) {
    $sql_details = "
        SELECT
            e.equipment_name,
            e.equipment_code,       /* CORRECTED: Now fetching equipment_code from the 'equipment' table (e) */
            bi.return_condition
        FROM
            borrowed_items bi
        JOIN
            individual_equipment_items iei ON bi.individual_item_id = iei.item_id
        JOIN
            equipment e ON iei.equipment_id = e.id
        WHERE
            bi.borrow_transaction_id = ? AND bi.is_returned = 1
        ORDER BY
            e.equipment_name ASC
    ";

    $stmt_details = $conn->prepare($sql_details);
    if (!$stmt_details) {
        error_log("Prepare failed for fetch_returned_equipment_details: " . $conn->error);
        return [];
    }

    $stmt_details->bind_param("i", $transaction_id);
    $stmt_details->execute();
    $result_details = $stmt_details->get_result();

    $details = [];
    while ($row = $result_details->fetch_assoc()) {
        $details[] = $row;
    }
    $stmt_details->close();
    return $details;
}

// -------------------------------------------------------------------------
// NEW AJAX ENDPOINT: Handle request for equipment details
// -------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] == 'get_return_details' && isset($_GET['transaction_id'])) {
    header('Content-Type: application/json');
    $transaction_id = (int)$_GET['transaction_id'];

    if ($transaction_id > 0) {
        $details = fetch_returned_equipment_details($conn, $transaction_id);
        echo json_encode(['success' => true, 'details' => $details]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid transaction ID.']);
    }
    exit();
}
// -------------------------------------------------------------------------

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

// --- Pagination Variables ---
$records_per_page = 10; // Set the limit for records per page

// Get current page number from URL, default to 1 if not set or invalid
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) { // Ensure page number is at least 1
    $current_page = 1;
}

// Calculate the OFFSET for the SQL query
$offset = ($current_page - 1) * $records_per_page;

// --- Search Logic ---
$search_query = isset($_GET['search']) ? $_GET['search'] : '';

$where_clauses = ["bt.transaction_status IN ('returned', 'partially_returned')"]; // Filter for returned transactions
$params = [];
$types = '';

if (!empty($search_query)) {
    $search_param = '%' . $search_query . '%';
    $where_clauses[] = "(bt.borrower_first_name LIKE ? OR bt.borrower_last_name LIKE ?)";
    $types .= "ss";
    $params[] = &$search_param;
    $params[] = &$search_param;
}

$where_clause_str = "WHERE " . implode(" AND ", $where_clauses);

// --- Get Total Records for Pagination ---
$sql_count = "
    SELECT COUNT(DISTINCT bt.borrow_transaction_id) AS total_records
    FROM borrow_transactions bt
    " . $where_clause_str;

$stmt_count = $conn->prepare($sql_count);
if (!empty($params)) {
    $stmt_count->bind_param($types, ...$params);
}
$stmt_count->execute();
$total_records = $stmt_count->get_result()->fetch_assoc()['total_records'];
$stmt_count->close();

$total_pages = ceil($total_records / $records_per_page);

// --- Fetch Return Data for the current page ---
// NOTE: We remove GROUP_CONCAT here because we now use a dedicated modal for details
$sql_fetch = "
    SELECT
        bt.`borrow_transaction_id`,
        bt.borrower_first_name,
        bt.borrower_last_name,
        bt.borrower_subject,
        bt.borrower_grade_section,
        bt.returned_at
    FROM
        borrow_transactions bt
    " . $where_clause_str . "
    AND bt.borrow_transaction_id IN (SELECT DISTINCT borrow_transaction_id FROM borrowed_items WHERE is_returned = 1)
    ORDER BY
        bt.returned_at DESC
    LIMIT ? OFFSET ?";

$stmt_fetch = $conn->prepare($sql_fetch);
$types .= "ii";
$params[] = &$records_per_page;
$params[] = &$offset;
if (!empty($params)) {
    // Rebind parameters dynamically
    $bind_params = [];
    foreach ($params as $key => $value) {
        $bind_params[$key] = &$params[$key];
    }
    // Only bind if there are parameters
    if (!empty($bind_params)) {
        $stmt_fetch->bind_param($types, ...$bind_params);
    }
} else {
     // If no search params, we still need to bind for LIMIT/OFFSET
    $stmt_fetch->bind_param("ii", $records_per_page, $offset);
}

$stmt_fetch->execute();
$return_data = $stmt_fetch->get_result();
$stmt_fetch->close();

?>
<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Return Report</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        xintegrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
    <link rel="stylesheet" href="EquipReport-admin.css">
    <style>
        .table-responsive {
            max-height: 70vh;
            overflow-y: auto;
        }
        /* Custom CSS to hide the column - KEPT for reference but the column structure changed */
        .hide-column {
            display: none;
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

        <div class="modal fade" id="returnDetailsModal" tabindex="-1" aria-labelledby="returnDetailsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header bg-info ">
                        <h5 class="modal-title text-white" id="returnDetailsModalLabel">Returned Equipment Details</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="fw-bold mb-3">Borrower: <span id="modalBorrowerName" class="fw-normal"></span></p>
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered">
                                <thead class="table-light">
                                    <tr>
                                        <th>Equipment Name</th>
                                        <th>Equipment Code</th>  <th>Return Condition</th>
                                    </tr>
                                </thead>
                                <tbody id="returnDetailsTableBody">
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
        <div class="main-section">
            <div>
                <h2 class="mb-4 text-black">Return Report</h2>
                <div class="card p-3 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="input-group" style="width: 300px;">
                            <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                            <input type="text" id="returnSearch" class="form-control" placeholder="Search by borrower name..." value="<?php echo htmlspecialchars($search_query); ?>">
                        </div>
                        <div class="d-flex">
                            <button class="btn btn-success me-2" onclick="exportToExcel('returnTable', 'Return-Report')"><i class="fas fa-file-excel"></i> Export to Excel</button>
                            </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" id="returnTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Borrower Name</th>
                                    <th>Subject</th>
                                    <th>Grade & Section</th>
                                    <th>Return Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($return_data->num_rows > 0) : ?>
                                    <?php while ($row = $return_data->fetch_assoc()) : ?>
                                        <tr>
                                            <td class="borrower-name"><?php echo htmlspecialchars($row['borrower_first_name']) . ' ' . htmlspecialchars($row['borrower_last_name']); ?></td>
                                            <td><?php echo htmlspecialchars($row['borrower_subject']); ?></td>
                                            <td><?php echo htmlspecialchars($row['borrower_grade_section']); ?></td>
                                            <td><?php echo htmlspecialchars(date('M d, Y', strtotime($row['returned_at']))); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-info view-details-btn text-white" 
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#returnDetailsModal"
                                                        data-transaction-id="<?php echo $row['borrow_transaction_id']; ?>"
                                                        data-borrower-name="<?php echo htmlspecialchars($row['borrower_first_name']) . ' ' . htmlspecialchars($row['borrower_last_name']); ?>">
                                                    <i class="fas fa-eye"></i> 
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else : ?>
                                    <tr>
                                        <td colspan="5" class="text-center">No return records found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center mt-3">
                            <li class="page-item <?php echo $current_page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>" aria-label="Previous">
                                    <span aria-hidden="true">&laquo;</span>
                                </a>
                            </li>
                            <?php for ($i = 1; $i <= $total_pages; $i++) : ?>
                                <li class="page-item <?php echo $current_page === $i ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search_query); ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?php echo $current_page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>" aria-label="Next">
                                    <span aria-hidden="true">&raquo;</span>
                                </a>
                            </li>
                        </ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        xintegrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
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
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500);
            });
            
            document.getElementById('returnSearch').addEventListener('keypress', function(event) {
                if (event.key === 'Enter') {
                    const searchValue = this.value;
                    const url = new URL(window.location.href);
                    url.searchParams.set('search', searchValue);
                    url.searchParams.set('page', 1);
                    window.location.href = url.toString();
                }
            });

            window.exportToExcel = function(tableID, filename = '') {
                var downloadLink;
                var dataType = 'application/vnd.ms-excel';
                var tableSelect = document.getElementById(tableID);
                
                // Exclude the last column (Actions) from the export
                var tableClone = tableSelect.cloneNode(true);
                tableClone.querySelectorAll('th:last-child, td:last-child').forEach(function(el) {
                    el.remove();
                });
                
                var tableHTML = tableClone.outerHTML.replace(/ /g, '%20');
                
                filename = filename ? filename + '.xls' : 'return_report.xls';
                
                downloadLink = document.createElement("a");
                document.body.appendChild(downloadLink);
                
                if (navigator.msSaveOrOpenBlob) {
                    var blob = new Blob(['\ufeff', tableHTML], {
                        type: dataType
                    });
                    navigator.msSaveOrOpenBlob(blob, filename);
                } else {
                    downloadLink.href = 'data:' + dataType + ', ' + tableHTML;
                    downloadLink.download = filename;
                    downloadLink.click();
                }
            };
            
            // --------------------------------------------------------------------------------
            // NEW JAVASCRIPT LOGIC FOR MODAL
            // --------------------------------------------------------------------------------
            const modalBody = document.getElementById('returnDetailsTableBody');
            const modalBorrowerNameSpan = document.getElementById('modalBorrowerName');
            const returnDetailsModal = document.getElementById('returnDetailsModal');

            returnDetailsModal.addEventListener('show.bs.modal', function (event) {
                // Get info from the button that triggered the modal
                const button = event.relatedTarget; 
                const transactionId = button.getAttribute('data-transaction-id');
                const borrowerName = button.getAttribute('data-borrower-name');

                // Update borrower name in the modal
                modalBorrowerNameSpan.textContent = borrowerName;

                // Clear previous content and show a loading indicator
                modalBody.innerHTML = `<tr><td colspan="3" class="text-center">
                    <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                    Loading equipment details...
                </td></tr>`;

                // Fetch the equipment details via AJAX
                $.ajax({
                    url: 'ReturnReport-admin.php', // Current file acts as the API endpoint
                    type: 'GET',
                    data: {
                        action: 'get_return_details',
                        transaction_id: transactionId
                    },
                    dataType: 'json',
                    success: function(response) {
                        modalBody.innerHTML = ''; // Clear loading indicator

                        if (response.success && response.details.length > 0) {
                            let htmlContent = '';
                            response.details.forEach(item => {
                                // Determine text color based on condition
                                let conditionClass = 'text-success'; 
                                if (item.return_condition && item.return_condition.toLowerCase().includes('damaged')) {
                                    conditionClass = 'text-danger fw-bold';
                                } else if (item.return_condition && item.return_condition.toLowerCase().includes('missing')) {
                                    conditionClass = 'text-warning fw-bold';
                                }

                                htmlContent += `
                                    <tr>
                                        <td>${item.equipment_name}</td>
                                        <td>${item.equipment_code}</td>  <td class="${conditionClass}">${item.return_condition || 'N/A'}</td>
                                    </tr>
                                `;
                            });
                            modalBody.innerHTML = htmlContent;
                        } else {
                            modalBody.innerHTML = `<tr><td colspan="3" class="text-center text-muted">No detailed equipment return records found for this transaction.</td></tr>`;
                        }
                    },
                    error: function() {
                        modalBody.innerHTML = `<tr><td colspan="3" class="text-center text-danger">Error fetching details. Please try again.</td></tr>`;
                    }
                });
            });
        });
    </script>
</body>

</html>