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
// NEW FUNCTION: Formats the raw audit log changes string into a readable list
// -------------------------------------------------------------------------
function format_changes_to_list($changes) {
    $changes = htmlspecialchars($changes);
    // Split the string into individual change entries by comma
    $change_entries = explode(',', $changes);
    // Added style for wrapping long text
    $output = '<dl class="mb-0 small changes-list" style="white-space: normal;">'; 

    foreach ($change_entries as $entry) {
        $entry = trim($entry);
        if (empty($entry)) continue;

        // 1. Try to detect update format (Key: old_value -> new_value)
        if (preg_match('/^(.+?):\s*(.+?)\s*->\s*(.+)$/i', $entry, $matches)) {
            // Matches[1] = Key, Matches[2] = Old Value, Matches[3] = New Value
            $key = trim(str_ireplace(['updated equipment: ', 'created equipment: '], '', $matches[1]));
            $old_value = trim($matches[2]);
            $new_value = trim($matches[3]);
            
            // Clean up: remove the ID part from the key if present
            $key = preg_replace('/\s*\(ID:.*?\)$/', '', $key);

            $output .= "<dt class='fw-bold text-success'>{$key}</dt>";
            $output .= "<dd>Old: <span class='text-danger'>{$old_value}</span> / New: <span class='text-primary'>{$new_value}</span></dd>";

        // 2. Try to detect simple assignment format (Key=Value or Key: Value)
        } else if (strpos($entry, '=') !== false) {
            list($key, $value) = explode('=', $entry, 2);
            $key = trim(str_ireplace(['updated equipment: ', 'created equipment: '], '', $key));
            $value = trim($value);
            $output .= "<dt class='fw-bold'>{$key}</dt>";
            $output .= "<dd>{$value}</dd>";
        } else if (strpos($entry, ':') !== false) {
             list($key, $value) = explode(':', $entry, 2);
             $key = trim(str_ireplace(['updated equipment: ', 'created equipment: '], '', $key));
             $value = trim($value);
             $output .= "<dt class='fw-bold'>{$key}</dt>";
             $output .= "<dd>{$value}</dd>";
             
        } else {
            // 3. Fallback for unparseable entry (e.g., a simple comment or ID)
            $output .= "<dd class='fst-italic'>".nl2br($entry)."</dd>";
        }
    }

    $output .= '</dl>';
    // If the original string was mostly a descriptive sentence without list format, fall back to simple text.
    if (str_word_count($changes) > 5 && strpos($changes, ',') === false && strpos($changes, ':') === false && strpos($changes, '=') === false) {
        return nl2br($changes);
    }
    return $output;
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

// --- Pagination Variables (Search removed) ---
$limit = 12; // Number of records per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Count total records for pagination (Simplified: NO search)
$countSql = "SELECT COUNT(*) AS total FROM audit_logs";
$countStmt = $conn->prepare($countSql);
// No search parameters needed
$countStmt->execute();
$countResult = $countStmt->get_result();
$totalRecords = $countResult->fetch_assoc()['total'];
$countStmt->close();
$totalPages = ceil($totalRecords / $limit);

// Fetch audit logs with limit and offset (Simplified: NO search)
// We select 'id' to use as a unique identifier for the collapse component
$sql_logs = "SELECT id, timestamp, user, action, table_name, changes FROM audit_logs";
$sql_logs .= " ORDER BY timestamp DESC LIMIT ? OFFSET ?";

$params_fetch = [&$limit, &$offset];
$types_fetch = "ii";

$stmt_logs = $conn->prepare($sql_logs);
$stmt_logs->bind_param($types_fetch, ...$params_fetch);
$stmt_logs->execute();
$result_logs = $stmt_logs->get_result();
$conn->close();

?>
<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Audit Log</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />

    <style>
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
    width: 80vw;
    height: 100vh;
    background-color: rgb(150, 144, 144);
    box-sizing: border-box;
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

.header .menu {
    color: white;
    cursor: pointer;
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
    height: calc(100vh - 120px);
    color: white;
    overflow-y: auto;
}

.sidebar .logo-container img {
    width: 60%;
    border-radius: 10px;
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

/* Styles for the new collapsible 'Changes' column */
.main-section table td {
    word-break: break-word; 
}
.main-section table .changes-list {
    margin-bottom: 0;
    padding: 0;
}
.main-section table dt {
    font-weight: bold;
    font-size: 0.85rem;
    color: #495057; 
    margin-top: 5px;
    text-transform: capitalize;
}
.main-section table dd {
    margin-left: 10px;
    margin-bottom: 3px;
    font-size: 0.8rem;
    padding-left: 5px;
    border-left: 2px solid #ccc;
    color: #212529; 
}

/* Style for the toggle button and icon */
.main-section table .btn-outline-secondary {
    border-color: #ced4da;
    color: #495057;
}
.main-section table .btn-outline-secondary:hover {
    background-color: #e9ecef;
}
.toggle-icon {
    transition: transform 0.2s ease;
}
.collapsed .toggle-icon {
    transform: rotate(0deg);
}
.collapse.show .toggle-icon {
    transform: rotate(90deg);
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
            <h2 class="mb-4 text-black">Activity Logs</h2>
            <?php if ($result_logs->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Timestamp</th>
                                <th>User</th>
                                <th>Action</th>
                                <th>Table Name</th>
                                <th>Changes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $result_logs->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo date('Y-m-d H:i:s', strtotime($row['timestamp'])); ?></td>
                                <td><?php echo htmlspecialchars($row['user']); ?></td>
                                <td><?php echo htmlspecialchars($row['action']); ?></td>
                                <td><?php echo htmlspecialchars($row['table_name']); ?></td>
                                <td>
                                    <?php
                                    $log_id = $row['id'];
                                    $changes_html = format_changes_to_list($row['changes']);
                                    $summary = htmlspecialchars($row['action']) . " on " . htmlspecialchars($row['table_name']);
                                    ?>
                                    <button class="btn btn-sm btn-outline-secondary w-100 text-start collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#logDetails_<?php echo $log_id; ?>" aria-expanded="false" aria-controls="logDetails_<?php echo $log_id; ?>">
                                        <i class="fas fa-caret-right me-2 toggle-icon"></i>
                                        <span class="fw-bold"><?php echo $summary; ?></span>
                                    </button>
                                    <div class="collapse mt-2" id="logDetails_<?php echo $log_id; ?>">
                                        <?php echo $changes_html; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>

                <div class="pagination-container mt-3">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1) : ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?>">Previous</a>
                            </li>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $totalPages; $i++) : ?>
                            <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages) : ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?>">Next</a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </div>
            <?php else: ?>
                <div class="alert alert-info text-center" role="alert">
                    No activity logs found.
                </div>
            <?php endif; ?>
        </div>

    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
        integrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous"></script>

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

            // --- Toggle Icon Rotation Logic ---
            document.querySelectorAll('.btn[data-bs-toggle="collapse"]').forEach(button => {
                button.addEventListener('click', function() {
                    // Check the target collapse element to see if it's currently being shown or hidden
                    const targetId = this.getAttribute('data-bs-target');
                    const targetEl = document.querySelector(targetId);
                    const icon = this.querySelector('.toggle-icon');

                    // Bootstrap adds/removes 'collapsed' class AFTER the click event, 
                    // but before the transition starts. We check if the target has 'show'.
                    if (targetEl.classList.contains('show')) {
                        // Collapse is currently open, so it's about to close -> rotate icon back
                        icon.style.transform = 'rotate(0deg)';
                    } else {
                        // Collapse is currently closed (or closing), so it's about to open -> rotate icon
                        icon.style.transform = 'rotate(90deg)';
                    }
                });
            });
            // --- End Toggle Icon Logic ---
});
    </script>

</body>

</html>