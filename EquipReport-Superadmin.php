<?php
include("db_connect.php");
session_start();

// Check if user is logged in using username and role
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

// --- Pagination Variables ---
$records_per_page = 12; // Set the limit for records per page

// Get current page number from URL, default to 1 if not set or invalid
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) { // Ensure page number is at least 1
    $current_page = 1;
}

// Calculate the OFFSET for the SQL query
$offset = ($current_page - 1) * $records_per_page;

// --- Filter Variables (UPDATED) ---
$category_filter = $_GET['category'] ?? 'all';
$search_query = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = $_GET['status'] ?? 'all';          // NEW
$condition_filter = $_GET['condition'] ?? 'all';    // NEW
$date_from = $_GET['date_from'] ?? '';              // NEW
$date_to = $_GET['date_to'] ?? '';                  // NEW


$where_clauses = ["c.is_archived = 0"];
$params = [];
$types = '';

// 1. Category Filter
if ($category_filter !== 'all') {
    $where_clauses[] = "c.id = ?";
    $types .= "i";
    $params[] = &$category_filter;
}

// 2. Status Filter (NEW)
if ($status_filter !== 'all') {
    $where_clauses[] = "iei.status = ?";
    $types .= "s";
    $params[] = &$status_filter;
}

// 3. Condition Filter (NEW)
if ($condition_filter !== 'all') {
    $where_clauses[] = "iei.item_condition = ?";
    $types .= "s";
    $params[] = &$condition_filter;
}

// 4. Date Range Filter (NEW) - uses e.created_at as the Date Acquired field
if (!empty($date_from)) {
    $where_clauses[] = "DATE(e.created_at) >= ?";
    $types .= "s";
    $params[] = &$date_from;
}

if (!empty($date_to)) {
    $where_clauses[] = "DATE(e.created_at) <= ?";
    $types .= "s";
    $params[] = &$date_to;
}

// 5. Search Query
if (!empty($search_query)) {
    $search_param = '%' . $search_query . '%';
    $where_clauses[] = "(e.equipment_name LIKE ? OR iei.unique_item_code LIKE ?)";
    $types .= "ss";
    $params[] = &$search_param;
    $params[] = &$search_param;
}

$where_clause_str = "WHERE " . implode(" AND ", $where_clauses);

// --- Get Total Records for Pagination (UPDATED TO USE ALL FILTERS) ---
$sql_count_equipment = "
    SELECT COUNT(*) AS total_records 
    FROM equipment e
    JOIN individual_equipment_items iei ON e.id = iei.equipment_id
    JOIN categories c ON e.equipment_code LIKE CONCAT(c.category_prefix, '%')
    " . $where_clause_str;

// Copy parameters for COUNT query (excluding pagination params)
$count_params = $params;
$count_types = $types;

$stmt_count = $conn->prepare($sql_count_equipment);
// This uses the splat operator (...) for dynamic binding
if (!empty($count_params)) {
    $bind_args_count = array_merge([$count_types], $count_params);
    call_user_func_array([$stmt_count, 'bind_param'], $bind_args_count);
}
$stmt_count->execute();
$total_records = $stmt_count->get_result()->fetch_assoc()['total_records'];
$stmt_count->close();

$total_pages = ceil($total_records / $records_per_page);

// --- Fetch Equipment Data for the current page (UPDATED TO USE ALL FILTERS) ---
$sql_equipment = "
    SELECT
        e.equipment_name,
        e.description,
        e.created_at AS date_acquired,
        iei.unique_item_code,
        iei.status,
        iei.item_condition
    FROM
        equipment e
    JOIN 
        individual_equipment_items iei ON e.id = iei.equipment_id
    JOIN 
        categories c ON e.equipment_code LIKE CONCAT(c.category_prefix, '%')
    " . $where_clause_str . "
    ORDER BY
        e.equipment_name, iei.unique_item_code ASC
    LIMIT ? OFFSET ?";

// Add pagination parameters to the main query's binding arrays
$types .= "ii";
$params[] = &$records_per_page;
$params[] = &$offset;

$stmt_equipment = $conn->prepare($sql_equipment);

if (!empty($params)) {
    // This uses the splat operator (...) for dynamic binding
    $bind_args_main = array_merge([$types], $params);
    call_user_func_array([$stmt_equipment, 'bind_param'], $bind_args_main);
}
$stmt_equipment->execute();
$equipment_data = $stmt_equipment->get_result();
$stmt_equipment->close();


// --- Fetch all categories for the dropdown filter ---
$categories = [];
$sql_categories = "SELECT id, category_name FROM categories WHERE is_archived = 0 ORDER BY category_name ASC";
$result_categories = $conn->query($sql_categories);
while ($row = $result_categories->fetch_assoc()) {
    $categories[] = $row;
}
?>

<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Equipment Report</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
    <link rel="stylesheet" href="EquipReport-admin.css">
    <style>
        .table-responsive {
            max-height: 70vh;
            overflow-y: auto;
        }
        .dropdown {
            position: relative;
            z-index: 2000; 
        }

        .dropdown-menu {
            background-color: white !important;
            z-index: 2001; 
        }
        .dropdown-menu .dropdown-header, .dropdown-menu label {
             color: black !important;
        }

        /* --- Print-Specific Styles (UPDATED FOR FULL CENTERING) --- */
        /* --- HIGH-QUALITY PRINT STYLES --- */
        @media print {
            /* 1. Reset Body and remove scrollbars */
            html, body {
                height: auto !important;
                overflow: visible !important;
                background-color: #fff !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            /* 2. Hide all digital UI elements */
            .sidebar, .header, .modal-backdrop, .btn, form, nav, .d-print-none {
                display: none !important;
            }

            /* 3. Force main content to use the whole paper */
            .main-content, .main-section {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                overflow: visible !important;
                background-color: transparent !important;
            }

            /* 4. STRIP THE "MODAL" CARD STYLING */
            .card {
                border: none !important;
                box-shadow: none !important;
                background-color: transparent !important;
                padding: 0 !important;
                border-radius: 0 !important;
                margin: 0 !important;
            }

            /* 5. Fix table container scrolling */
            .table-responsive {
                max-height: none !important; 
                overflow: visible !important; 
                border: none !important;
            }
            
            /* 6. Formal Print Title and Header Box */
            .print-header-box {
                display: block !important; 
                border: 1px solid #000;
                padding: 10px;
                margin-bottom: 20px;
                font-size: 10pt;
                text-align: center !important; 
            }
            .print-header-box .row, .print-header-box .col-6 {
                 text-align: center !important; 
            }
            
            /* 7. Formal Table Styling */
            table {
                border-collapse: collapse !important;
                width: 100% !important;
                font-size: 10pt !important;
                margin-bottom: 30px !important;
            }
            table, th, td {
                border: 1px solid #000 !important;
                padding: 8px !important;
                color: #000 !important;
                text-align: center !important; 
            }
            thead th {
                background-color: #f0f0f0 !important; 
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                color: #000 !important;
                font-weight: bold !important;
            }
            
            /* 8. Make sure Signature prints perfectly */
            .report-footer {
                display: block !important;
                page-break-inside: avoid;
            }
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
            <div>
                <h2 class="mb-4 text-black d-none d-print-block text-center fw-bold">TVL Equipment Inventory Report</h2>
                <h2 class="mb-4 text-black d-print-none">Equipment Report</h2>

                <div class="print-header-box d-none d-print-block mb-3">
                    <div class="row">
                        <div class="col-6">
                            <p class="mb-1"><strong>NAME OF STAFF:</strong> <?php echo htmlspecialchars($username); ?></p>
                            <p class="mb-1"><strong>EMAIL:</strong> <?php echo htmlspecialchars($userEmail); ?></p>
                        </div>
                        <div class="col-6">
                            <p class="mb-1"><strong>DEPARTMENT:</strong> TVL-LABORATORY</p>
                            <p class="mb-1"><strong>DATE GENERATED:</strong> <?php echo date('M d, Y'); ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="card p-3 mb-4 rounded-4 shadow" style="background-color: white;">
                    <form id="filterForm" method="GET" action="EquipReport-Superadmin.php">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap">
                            <div class="input-group mb-2" style="width: 300px;">
                                <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                                <input type="text" id="equipmentSearch" name="search" class="form-control" placeholder="Search by name or code..." value="<?php echo htmlspecialchars($search_query); ?>">
                                <input type="hidden" name="page" value="<?php echo htmlspecialchars($current_page); ?>"> 
                            </div>
                            
                            <div class="d-flex flex-wrap gap-2 justify-content-end">
                                
                            <div class="dropdown me-2" data-bs-auto-close="outside"> 
                            <button class="btn btn-secondary dropdown-toggle mb-2" type="button" id="compactFiltersDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-filter me-1"></i> Filters
                            </button>
                            <div class="dropdown-menu dropdown-menu-end p-3" aria-labelledby="compactFiltersDropdown" style="min-width: 300px;">
                                
                                
                                <div class="mb-2">
                                    <label for="dateFromFilter" class="form-label mb-0 small">From Date</label>
                                    <input type="date" id="dateFromFilter" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>">
                                </div>
                                <div class="mb-2">
                                    <label for="dateToFilter" class="form-label mb-0 small">To</label>
                                    <input type="date" id="dateToFilter" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>">
                                </div>
                                </div>
                        </div>    

                                <div>
                                    <select id="categoryFilter" name="category" class="form-select mb-2">
                                        <option value="all">All Categories</option>
                                        <?php foreach ($categories as $cat) : ?>
                                            <option value="<?php echo htmlspecialchars($cat['id']); ?>" <?php echo $category_filter == $cat['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($cat['category_name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div>
                                    <select id="statusFilter" name="status" class="form-select mb-2">
                                        <option value="all">All Statuses</option>
                                        <option value="available" <?php echo $status_filter == 'available' ? 'selected' : ''; ?>>Available</option>
                                        <option value="borrowed" <?php echo $status_filter == 'borrowed' ? 'selected' : ''; ?>>Borrowed</option>
                                        <option value="maintenance" <?php echo $status_filter == 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                        <option value="faulty" <?php echo $status_filter == 'faulty' ? 'selected' : ''; ?>>Faulty</option>
                                    </select>
                                </div>

                                <div>
                                    <select id="conditionFilter" name="condition" class="form-select mb-2">
                                        <option value="all">All Conditions</option>
                                        <option value="good" <?php echo $condition_filter == 'good' ? 'selected' : ''; ?>>Good</option>
                                        <option value="damaged" <?php echo $condition_filter == 'damaged' ? 'selected' : ''; ?>>Damaged</option>
                                        <option value="lost" <?php echo $condition_filter == 'lost' ? 'selected' : ''; ?>>Lost</option>
                                    </select>
                                </div>
                                
                                <button type="submit" class="btn btn-primary mb-2 d-none" id="applyFiltersBtn">Apply Filters</button>

                                <button type="button" class="btn btn-info text-white mb-2" data-bs-toggle="modal" data-bs-target="#printModal">
                                    <i class="fas fa-print"></i> Print Report
                                </button>
                                
                                <button type="button" class="btn btn-success mb-2" onclick="exportToExcel('equipmentTable', 'Equipment-Report')"><i class="fas fa-file-excel"></i> Export to Excel</button>
                            </div>
                        </div>
                    </form>
                    
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover" id="equipmentTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Unique Code</th>
                                    <th>Equipment Name</th>
                                    <th>Date Acquired</th>
                                    <th class="col-description">Description</th> 
                                    <th>Status</th>
                                    <th>Condition</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($equipment_data->num_rows > 0) : ?>
                                    <?php while ($row = $equipment_data->fetch_assoc()) : ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($row['unique_item_code']); ?></td>
                                            <td><?php echo htmlspecialchars($row['equipment_name']); ?></td>
                                            <td><?php echo date('M d, Y', strtotime($row['date_acquired'])); ?></td>
                                            <td class="col-description"><?php echo htmlspecialchars($row['description']); ?></td> 
                                            <td>
                                                <?php
                                                $status_class = '';
                                                switch ($row['status']) {
                                                    case 'available':
                                                        $status_class = 'bg-success';
                                                        break;
                                                    case 'borrowed':
                                                        $status_class = 'bg-warning text-dark';
                                                        break;
                                                    case 'maintenance':
                                                        $status_class = 'bg-info';
                                                        break;
                                                    case 'faulty':
                                                        $status_class = 'bg-danger';
                                                        break;
                                                    default:
                                                        $status_class = 'bg-secondary';
                                                        break;
                                                }
                                                ?>
                                                <span class="badge <?php echo $status_class; ?>"><?php echo htmlspecialchars(ucfirst($row['status'])); ?></span>
                                            </td>
                                            <td><?php echo htmlspecialchars(ucfirst($row['item_condition'])); ?></td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else : ?>
                                    <tr>
                                        <td colspan="6" class="text-center">No equipment records found matching the filters.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <nav aria-label="Page navigation">
                        <ul class="pagination justify-content-center mt-3">
                            <li class="page-item <?php echo $current_page <= 1 ? 'disabled' : ''; ?>">
                                <?php 
                                // Create base URL query string including all filters
                                $base_query = "&category=" . urlencode($category_filter) 
                                            . "&search=" . urlencode($search_query)
                                            . "&status=" . urlencode($status_filter)
                                            . "&condition=" . urlencode($condition_filter)
                                            . "&date_from=" . urlencode($date_from)
                                            . "&date_to=" . urlencode($date_to);
                                ?>
                                <a class="page-link" href="?page=<?php echo $current_page - 1; ?><?php echo $base_query; ?>" aria-label="Previous">
                                    <span aria-hidden="true">&laquo;</span>
                                </a>
                            </li>
                            <?php for ($i = 1; $i <= $total_pages; $i++) : ?>
                                <li class="page-item <?php echo $current_page === $i ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?><?php echo $base_query; ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            <li class="page-item <?php echo $current_page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $current_page + 1; ?><?php echo $base_query; ?>" aria-label="Next">
                                    <span aria-hidden="true">&raquo;</span>
                                </a>
                            </li>
                        </ul>
                    </nav>

                    <div class="report-footer mt-5 pt-4 d-none d-print-block text-black" style="page-break-inside: avoid;">
                        
                        <div style="float: right; width: 300px; text-align: center; margin-top: 30px; margin-right: 30px;">
                            <p style="text-align: left; margin-bottom: 50px;">Prepared by:</p>
                            <h6 style="font-weight: bold; margin-bottom: 0; text-transform: uppercase;">
                                <u id="preparedByNameDisplay"><?php echo htmlspecialchars($username); ?></u>
                            </h6>
                            <p style="font-size: 14px; margin-top: 5px;">Signature over printed name</p>
                        </div>
                        
                        <div style="clear: both;"></div>

                        <div class="text-center mt-5 pt-3" style="border-top: 1px solid #ccc; font-size: 10pt;">
                            <p class="mb-1">*** END OF REPORT ***</p>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="printModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-info text-white border-0">
                    <h5 class="modal-title"><i class="fas fa-print me-2"></i> Print Options</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-dark p-4">
                    <label class="form-label fw-bold text-muted small text-uppercase">Prepared by:</label>
                    <input type="text" id="preparedByInput" class="form-control fw-bold" value="<?php echo htmlspecialchars($username); ?>">
                    <small class="text-muted mt-2 d-block" style="font-size: 0.8rem;">Change this name if another admin prepared this report.</small>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-secondary btn-sm px-3 rounded-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-info text-white btn-sm px-3 rounded-pill fw-bold" onclick="executePrint()">
                        <i class="fas fa-print me-1"></i> Print Now
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
// Function to update the name and trigger the print dialog
        function executePrint() {
            // 1. Get the typed name from the input box
            var customName = document.getElementById('preparedByInput').value;
            
            // 2. Inject it into the signature line on the document
            document.getElementById('preparedByNameDisplay').innerText = customName;
            
            // 3. Close the modal so it doesn't get in the way
            var printModalEl = document.getElementById('printModal');
            var printModal = bootstrap.Modal.getInstance(printModalEl);
            printModal.hide();
            
            // 4. Wait a tiny fraction of a second for the modal to vanish, then Print!
            setTimeout(function() {
                window.print();
            }, 300);
        }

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
            
            const filterForm = document.getElementById('filterForm');
            const pageInput = document.querySelector('#filterForm input[name="page"]');

            // Function to apply filters by submitting the form (resets page to 1)
            function applyFilters(event) {
                if (event) {
                    event.preventDefault(); // Only prevent default submit on Enter/Button click, not on change events
                }
                // Always reset page to 1 when a filter changes or a search is initiated
                pageInput.value = 1;
                filterForm.submit();
            }

            // Function to apply search on Enter or clear/blur
            function applySearch(event) {
                // If it's a keypress and not the Enter key, do nothing.
                if (event.type === 'keypress' && event.key !== 'Enter') {
                    return;
                }

                // If it's a blur event and the field is not empty, do nothing.
                if (event.type === 'blur' && this.value !== '') {
                    return;
                }
                
                // For Enter key or empty blur/change, submit the form
                applyFilters();
            }

            // --- Filter Handlers ---
            
            // Search Bar
            document.getElementById('equipmentSearch').addEventListener('keypress', applySearch);
            document.getElementById('equipmentSearch').addEventListener('blur', applySearch);


            // Dropdown filters (Category, Status, Condition)
            document.getElementById('categoryFilter').addEventListener('change', applyFilters);
            document.getElementById('statusFilter').addEventListener('change', applyFilters);
            document.getElementById('conditionFilter').addEventListener('change', applyFilters);
            
            // Date filters
            document.getElementById('dateFromFilter').addEventListener('change', applyFilters);
            document.getElementById('dateToFilter').addEventListener('change', applyFilters);


            // --- Existing Modal and Sidebar Logic ---
            var dropdowns = document.querySelectorAll('.dropdown-toggle');
            var dashboardLink = document.querySelector('.sidebar a[href="Dashboard-Superadmin.php"]'); 

            if (dashboardLink) {
                 dashboardLink.addEventListener('click', function () {
                    // This logic seems incorrect based on your HTML structure. 
                    // Let's assume you want to ensure the reports dropdown is shown/hidden correctly.
                 });
            }

            // Update active state based on current page
            document.querySelectorAll('.sidebar a').forEach(link => {
                if (link.href === window.location.href.split("?")[0]) {
                    document.querySelectorAll('.sidebar a').forEach(l => l.classList.remove('active'));
                    link.classList.add('active');
                }
            });

            dropdowns.forEach(function (dropdown) {
                dropdown.addEventListener('click', function () {
                    var target = this.getAttribute('data-bs-target');
                    document.querySelectorAll('.collapse').forEach(el => {
                        if (el !== document.querySelector(target) && el.id !== 'reportsDropdown') {
                            el.classList.remove('show');
                        }
                    });
                });
            });
            
            // Logout logic
            document.getElementById("confirmLogoutBtn").addEventListener("click", function () {
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500); 
            });
            
            // --- Export to Excel function (Existing) ---
            window.exportToExcel = function(tableID, filename = '') {
                var downloadLink;
                var dataType = 'application/vnd.ms-excel';
                var tableSelect = document.getElementById(tableID);
                
                // IMPORTANT: Use the outerHTML for export
                var tableHTML = tableSelect.outerHTML.replace(/ /g, '%20');
                
                filename = filename ? filename + '.xls' : 'equipment_report.xls';
                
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
        });
    </script>
</body>
</html>