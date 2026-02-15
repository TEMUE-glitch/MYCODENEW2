<?php
include("db_connect.php"); // Make sure db_connect.php establishes $conn

session_start();

// Check if user is logged in using username and role
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];

// --- Dashboard Data Fetching ---

// 1. Fetch total CURRENTLY borrowed items (where they have not been returned)
$totalBorrowedItems = 0; // Default to 0
$sqlBorrowed = "SELECT COUNT(*) AS total_borrowed FROM borrowed_items WHERE is_returned = 0";
$resultBorrowed = $conn->query($sqlBorrowed);

if ($resultBorrowed) {
    $rowBorrowed = $resultBorrowed->fetch_assoc();
    $totalBorrowedItems = $rowBorrowed['total_borrowed'];
} else {
    error_log("Error fetching total borrowed items: " . $conn->error); // Log error
}

// 2. Fetch total pending items
// Assuming "pending" means the same as "currently borrowed" for this dashboard
$totalPendingItems = 0; // Default to 0
$sqlPending = "SELECT COUNT(*) AS total_pending FROM borrowed_items WHERE is_returned = 0";
$resultPending = $conn->query($sqlPending);

if ($resultPending) {
    $rowPending = $resultPending->fetch_assoc();
    $totalPendingItems = $rowPending['total_pending'];
} else {
    error_log("Error fetching total pending items: " . $conn->error); // Log error
}

// 3. Fetch data for Most Used Equipment Chart
$equipmentNames = [];
$borrowCounts = [];
// Adjust LIMIT as needed, e.g., LIMIT 10 for top 10 most used
$sqlMostUsed = "SELECT e.equipment_name, COUNT(bi.individual_item_id) AS borrow_count
                FROM borrowed_items bi
                JOIN individual_equipment_items iei ON bi.individual_item_id = iei.item_id
                JOIN equipment e ON iei.equipment_id = e.id
                GROUP BY e.equipment_name
                ORDER BY borrow_count DESC
                LIMIT 5";
$resultMostUsed = $conn->query($sqlMostUsed);

if ($resultMostUsed) {
    while ($rowMostUsed = $resultMostUsed->fetch_assoc()) {
        $equipmentNames[] = $rowMostUsed['equipment_name'];
        $borrowCounts[] = $rowMostUsed['borrow_count'];
    }
} else {
    error_log("Error fetching most used equipment: " . $conn->error); // Log error
}

// 4. Fetch Delayed/Overdue Items - MODIFIED TO GROUP BY BORROWER
$delayedItems = [];
$sqlDelayed = "SELECT bt.borrower_first_name, 
                      COUNT(bi.individual_item_id) AS overdue_count,
                      DATEDIFF(CURDATE(), MIN(bt.return_date)) AS longest_overdue_days
                FROM borrowed_items bi
                JOIN borrow_transactions bt ON bi.borrow_transaction_id = bt.borrow_transaction_id
                WHERE bi.is_returned = 0 AND bt.return_date < CURDATE()
                GROUP BY bt.borrower_first_name
                ORDER BY longest_overdue_days DESC, overdue_count DESC";

$resultDelayed = $conn->query($sqlDelayed);

if ($resultDelayed) {
    while ($rowDelayed = $resultDelayed->fetch_assoc()) {
        $delayedItems[] = $rowDelayed;
    }
} else {
    error_log("Error fetching delayed items (grouped): " . $conn->error);
}


// 5. Fetch user's email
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


// Encode data for JavaScript
$equipmentNamesJSON = json_encode($equipmentNames);
$borrowCountsJSON = json_encode($borrowCounts);

// Close the database connection
$conn->close();
?>

<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Dashboard</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        .sidebar a i {
            font-size: 22px;
        }

        .sidebar a:hover {
            background-color: #3a3a3a;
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

        .main-section {
            background-color: #edebeb;
            border-radius: 10px;
            padding: 20px;
            /* Adjusted height to give more vertical space */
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

        /* Style for chart title and labels */
        .card-body h5 {
            color: black;
            /* Make card titles black for readability */
        }

        /* Make canvas parent container flexible for better sizing */
        .col-md-12.col-lg-8 .card-body {
            display: flex;
            flex-direction: column;
            height: 100%;
        }

        /* Ensure canvas takes available space but can also define max-height */
        canvas {
            max-height: 400px;
            /* Adjust this value as needed for overall height */
            width: 100% !important;
            /* Ensure it respects parent width */
            height: auto !important;
            /* Allow height to adjust proportionally */
        }
        .scrollable-card-body {
            max-height: 350px; /* Adjust this value as needed */
            overflow-y: auto;
            /* Optional: Hide horizontal scrollbar if it appears */
            overflow-x: hidden;
        }


        .scrollable-card-body .list-group-item {
            background-color: transparent; 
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

        <div class="main-section py-4">
            <h2 class="mb-1 text-black">Dashboard</h2>
            <br>
            <div class="container">
                <div class="row g-4">

                    <div class="col-md-8 col-lg-4">
                        <div class="card shadow rounded-4 p-3 h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="me-3 text-dark bg-warning rounded-circle d-flex justify-content-center align-items-center" style="width: 60px; height: 60px;">
                                    <i class="fas fa-upload fa-lg"></i>
                                </div>
                                <div>
                                    <h4 class="fw-bold mb-1">
                                        <?php echo $totalBorrowedItems; ?>
                                    </h4>
                                    <p class="mb-0 text-muted">Borrowed Items</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-8 col-lg-4">
                        <div class="card shadow rounded-4 p-3 h-100">
                            <div class="card-body d-flex align-items-center">
                                <div class="me-3 text-white bg-danger rounded-circle d-flex justify-content-center align-items-center" style="width: 60px; height: 60px;">
                                    <i class="fas fa-rotate-left fa-lg"></i>
                                </div>
                                <div>
                                    <h4 class="fw-bold mb-1">
                                        <?php echo $totalPendingItems; ?>
                                    </h4>
                                    <p class="mb-0 text-muted">Pending Items</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-12 col-lg-8">
                        <div class="card shadow rounded-4 p-3 h-100">
                            <div class="card-body">
                                <h5 class="card-title text-black">Most Used Equipment</h5>
                                <canvas id="mostUsedEquipmentChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-12 col-lg-4">
                        <div class="card shadow rounded-4 p-3 h-100">
                            <div class="card-body scrollable-card-body"> 
                                <h5 class="card-title text-black">Delayed Return</h5>
                                <p class="text-danger fw-bold">Items overdue for return:</p>
                                <ul class="list-group list-group-flush mb-3">
                                    <?php if (!empty($delayedItems)) : ?>
                                        <?php foreach ($delayedItems as $item) : ?>
                                            <li class="list-group-item d-flex justify-content-between align-items-center text-black">
                                                <?php echo htmlspecialchars($item['borrower_first_name']); ?>
                                                (<?php echo htmlspecialchars($item['overdue_count']); ?> items)
                                                <span class="badge bg-danger rounded-pill">
                                                    <?php echo htmlspecialchars($item['longest_overdue_days']); ?> days
                                                </span>
                                            </li>
                                        <?php endforeach; ?>
                                    <?php else : ?>
                                        <li class="list-group-item d-flex justify-content-between align-items-center text-black">
                                            No overdue items.
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                    </div>
            </div>


        </div>

        <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.min.js"></script>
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

                // --- Chart.js Initialization ---
                // Retrieve data from PHP (JSON encoded arrays)
                var equipmentNames = <?php echo $equipmentNamesJSON; ?>;
                var borrowCounts = <?php echo $borrowCountsJSON; ?>;

                var ctx = document.getElementById('mostUsedEquipmentChart').getContext('2d');
                var mostUsedEquipmentChart = new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: equipmentNames,
                        datasets: [{
                            label: 'Number of Times Borrowed',
                            data: borrowCounts,
                            backgroundColor: [
                                'rgba(255, 99, 132, 0.6)',
                                'rgba(54, 162, 235, 0.6)',
                                'rgba(255, 206, 86, 0.6)',
                                'rgba(75, 192, 192, 0.6)',
                                'rgba(153, 102, 255, 0.6)',
                                'rgba(255, 159, 64, 0.6)'
                            ],
                            borderColor: [
                                'rgba(255, 99, 132, 1)',
                                'rgba(54, 162, 235, 1)',
                                'rgba(255, 206, 86, 1)',
                                'rgba(75, 192, 192, 1)',
                                'rgba(153, 102, 255, 1)',
                                'rgba(255, 159, 64, 1)'
                            ],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false, // Essential for controlling size with CSS
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    color: 'black',
                                    precision: 0
                                },
                                title: {
                                    display: true,
                                    text: 'Borrow Count',
                                    color: 'black'
                                }
                            },
                            x: {
                                ticks: {
                                    color: 'black'
                                },
                                title: {
                                    display: true,
                                    text: 'Equipment Name',
                                    color: 'black'
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                labels: {
                                    color: 'black'
                                }
                            },

                        }
                    }
                });
            });
        </script>
</body>

</html>