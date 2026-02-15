<?php
include("db_connect.php"); // Make sure db_connect.php establishes $conn

session_start();

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['form_type'])) {
    if (!isset($_SESSION['user_id'])) {
        // Redirect or show error if user is not logged in
        header("Location: login.php");
        exit();
    }
    $userId = $_SESSION['user_id'];

    switch ($_POST['form_type']) {
        case 'ingredients':
            $ingredient_name = $_POST['ingredient_name'];
            $unit_price = $_POST['unit_price'];

            $sql = "INSERT INTO ingredients (teacher_id, ingredient_name, unit_price) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("isd", $userId, $ingredient_name, $unit_price);
            $stmt->execute();
            $stmt->close();
            break;
        case 'tools':
            $item_name = $_POST['item_name'];
            $sql = "INSERT INTO tools_and_equipment (teacher_id, item_name) VALUES (?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("is", $userId, $item_name);
            $stmt->execute();
            $stmt->close();
            break;
        case 'members':
            $member_name = $_POST['member_name'];
            $sql = "INSERT INTO members (teacher_id, member_name) VALUES (?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("is", $userId, $member_name);
            $stmt->execute();
            $stmt->close();
            break;
        case 'dates':
            $practicum_date = $_POST['practicum_date'];
            $description = $_POST['description'];
            $sql = "INSERT INTO practicum_dates (teacher_id, practicum_date, description) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("iss", $userId, $practicum_date, $description);
            $stmt->execute();
            $stmt->close();
            break;
    }
    header("Location: Teacher.php"); // Redirect to the same page to prevent form resubmission
    exit();
}

// Check if user is logged in using username and role
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];

// Fetch user's email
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

// Fetch user's ID and store it in the session
$userId = null;
$sqlUserId = "SELECT id FROM users WHERE username = ?";
$stmtId = $conn->prepare($sqlUserId);
$stmtId->bind_param("s", $username);
$stmtId->execute();
$resultId = $stmtId->get_result();
if ($resultId && $rowId = $resultId->fetch_assoc()) {
    $userId = $rowId['id'];
    $_SESSION['user_id'] = $userId;
}
$stmtId->close();

?>
<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Dashboard</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />
    <link rel="stylesheet" href="css/teacher.css">
    <style>
        .sidebar-link.active {
            color: #fff;
            background-color: #007bff;
        }

        .user-email {
            font-size: 0.8em;
            color: #adb5bd;
        }

        .dashboard-container {
            padding: 2rem;
            min-height: calc(100vh - 56px);
            /* Adjust based on your header height */
            background-color: #f8f9fa;
        }
    </style>
</head>

<body>
    <header>
        <nav class="navbar navbar-expand-lg navbar-light bg-light">
            <div class="container-fluid">
                <a class="navbar-brand" href="#">TVL-Inventory X</a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse justify-content-end" id="navbarNav">
                    <ul class="navbar-nav">
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <?php echo htmlspecialchars($username); ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                                <li><a class="dropdown-item" href="#">Profile</a></li>
                                <li>
                                    <hr class="dropdown-divider">
                                </li>
                                <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#logoutModal">Logout</a></li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
    </header>

    <div class="container-fluid">
        <div class="row">
            <nav id="sidebar" class="col-md-3 col-lg-2 d-md-block bg-light sidebar collapse">
                <div class="position-sticky pt-3">
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" aria-current="page" href="Teacher.php">
                                <i class="fas fa-home"></i> Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link sidebar-link" href="#" data-bs-toggle="collapse" data-bs-target="#inventoryMenu" aria-expanded="false" aria-controls="inventoryMenu">
                                <i class="fas fa-box-open"></i> Inventory
                            </a>
                            <div class="collapse" id="inventoryMenu">
                                <ul class="btn-toggle-nav list-unstyled fw-normal pb-1 small">
                                    <li><a href="pages/view_items.php" class="nav-link">View Items</a></li>
                                    <li><a href="pages/borrow_items.php" class="nav-link">Borrow Items</a></li>
                                    <li><a href="pages/return_items.php" class="nav-link">Return Items</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link sidebar-link" href="#" data-bs-toggle="collapse" data-bs-target="#reportsMenu" aria-expanded="false" aria-controls="reportsMenu">
                                <i class="fas fa-chart-bar"></i> Reports
                            </a>
                            <div class="collapse" id="reportsMenu">
                                <ul class="btn-toggle-nav list-unstyled fw-normal pb-1 small">
                                    <li><a href="pages/item_history.php" class="nav-link">Item History</a></li>
                                    <li><a href="pages/borrowing_history.php" class="nav-link">Borrowing History</a></li>
                                </ul>
                            </div>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link sidebar-link" href="pages/user_management.php">
                                <i class="fas fa-users"></i> User Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link sidebar-link" href="pages/settings.php">
                                <i class="fas fa-cogs"></i> Settings
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="dashboard-container">
                    <h1 class="display-4">Welcome back, <?php echo htmlspecialchars($username); ?>!</h1>
                    <p class="lead">This is your teacher dashboard. You are logged in as a teacher.</p>
                    <p class="user-email">Email: <?php echo htmlspecialchars($userEmail); ?></p>

                    <hr class="my-4">

                    <div class="card my-4">
                        <div class="card-header">
                            Add Ingredients
                        </div>
                        <div class="card-body">
                            <form action="" method="post">
                                <input type="hidden" name="form_type" value="ingredients">
                                <div class="mb-3">
                                    <label for="ingredient_name" class="form-label">Ingredient Name</label>
                                    <input type="text" class="form-control" id="ingredient_name" name="ingredient_name" required>
                                </div>
                                <div class="mb-3">
                                    <label for="unit_price" class="form-label">Unit Price</label>
                                    <input type="number" step="0.01" class="form-control" id="unit_price" name="unit_price" required>
                                </div>
                                <button type="submit" class="btn btn-primary">Add Ingredient</button>
                            </form>
                        </div>
                    </div>

                    <div class="card my-4">
                        <div class="card-header">
                            Ingredients List
                        </div>
                        <div class="card-body">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Ingredient</th>
                                        <th>Unit Price</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if ($userId) {
                                        $sql = "SELECT ingredient_name, unit_price FROM ingredients WHERE teacher_id = ?";
                                        $stmt = $conn->prepare($sql);
                                        $stmt->bind_param("i", $userId);
                                        $stmt->execute();
                                        $result = $stmt->get_result();
                                        while ($row = $result->fetch_assoc()) {
                                            echo "<tr><td>" . htmlspecialchars($row['ingredient_name']) . "</td><td>₱" . htmlspecialchars($row['unit_price']) . "</td></tr>";
                                        }
                                        $stmt->close();
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="card my-4">
                        <div class="card-header">
                            Add Tools and Equipment
                        </div>
                        <div class="card-body">
                            <form action="" method="post">
                                <input type="hidden" name="form_type" value="tools">
                                <div class="mb-3">
                                    <label for="item_name" class="form-label">Item Name</label>
                                    <input type="text" class="form-control" id="item_name" name="item_name" required>
                                </div>
                                <button type="submit" class="btn btn-primary">Add Tool/Equipment</button>
                            </form>
                        </div>
                    </div>

                    <div class="card my-4">
                        <div class="card-header">
                            Tools and Equipment
                        </div>
                        <div class="card-body">
                            <ul class="list-group">
                                <?php
                                if ($userId) {
                                    $sql = "SELECT item_name FROM tools_and_equipment WHERE teacher_id = ?";
                                    $stmt = $conn->prepare($sql);
                                    $stmt->bind_param("i", $userId);
                                    $stmt->execute();
                                    $result = $stmt->get_result();
                                    while ($row = $result->fetch_assoc()) {
                                        echo "<li class='list-group-item'>" . htmlspecialchars($row['item_name']) . "</li>";
                                    }
                                    $stmt->close();
                                }
                                ?>
                            </ul>
                        </div>
                    </div>

                    <div class="card my-4">
                        <div class="card-header">
                            Add Member
                        </div>
                        <div class="card-body">
                            <form action="" method="post">
                                <input type="hidden" name="form_type" value="members">
                                <div class="mb-3">
                                    <label for="member_name" class="form-label">Member Name</label>
                                    <input type="text" class="form-control" id="member_name" name="member_name" required>
                                </div>
                                <button type="submit" class="btn btn-primary">Add Member</button>
                            </form>
                        </div>
                    </div>

                    <div class="card my-4">
                        <div class="card-header">
                            Members
                        </div>
                        <div class="card-body">
                            <ul class="list-group">
                                <?php
                                if ($userId) {
                                    $sql = "SELECT member_name FROM members WHERE teacher_id = ?";
                                    $stmt = $conn->prepare($sql);
                                    $stmt->bind_param("i", $userId);
                                    $stmt->execute();
                                    $result = $stmt->get_result();
                                    while ($row = $result->fetch_assoc()) {
                                        echo "<li class='list-group-item'>" . htmlspecialchars($row['member_name']) . "</li>";
                                    }
                                    $stmt->close();
                                }
                                ?>
                            </ul>
                        </div>
                    </div>

                    <div class="card my-4">
                        <div class="card-header">
                            Add Practicum Date
                        </div>
                        <div class="card-body">
                            <form action="" method="post">
                                <input type="hidden" name="form_type" value="dates">
                                <div class="mb-3">
                                    <label for="practicum_date" class="form-label">Date</label>
                                    <input type="date" class="form-control" id="practicum_date" name="practicum_date" required>
                                </div>
                                <div class="mb-3">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary">Add Practicum Date</button>
                            </form>
                        </div>
                    </div>

                    <div class="card my-4">
                        <div class="card-header">
                            Practicum Dates
                        </div>
                        <div class="card-body">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Description</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    if ($userId) {
                                        $sql = "SELECT practicum_date, description FROM practicum_dates WHERE teacher_id = ?";
                                        $stmt = $conn->prepare($sql);
                                        $stmt->bind_param("i", $userId);
                                        $stmt->execute();
                                        $result = $stmt->get_result();
                                        while ($row = $result->fetch_assoc()) {
                                            echo "<tr><td>" . htmlspecialchars($row['practicum_date']) . "</td><td>" . htmlspecialchars($row['description']) . "</td></tr>";
                                        }
                                        $stmt->close();
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <div class="modal fade" id="logoutModal" tabindex="-1" aria-labelledby="logoutModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="logoutModalLabel">Confirm Logout</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    Are you sure you want to log out?
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="confirmLogoutBtn">Logout</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="loadingModal" tabindex="-1" aria-labelledby="loadingModalLabel" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Logging out...</p>
                </div>
            </div>
        </div>
    </div>


    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" integrity="sha384-I7E8V2J336z7N3qU32U5N7oN7A5z5F7K5V6G7S2yQ7Q7pA4w6p5f5V5V6A6N6E6T6v4w7p5p6z7V7t7b7u6p7f7" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.min.js" integrity="sha384-BB9i+R31z7Q7p2zV4w7V4h6B2g6S2y6d6V6Q6f6V6Q6f6V6Q6f6V6Q6f6V6Q6f6V6Q6f6V6Q6f6V6Q6f6" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL" crossorigin="anonymous"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var dropdowns = document.querySelectorAll('.dropdown-toggle');
            var dashboardLink = document.querySelector('.sidebar a.active');

            dashboardLink.addEventListener('click', function() {
                document.querySelectorAll('.collapse').forEach(el => el.classList.remove('show'));
            });

            dropdowns.forEach(function(dropdown) {
                dropdown.addEventListener('click', function() {
                    var target = this.getAttribute('data-bs-target');
                    document.querySelectorAll('.collapse').forEach(el => {
                        if (el !== document.querySelector(target)) {
                            el.classList.remove('show');
                        }
                    });
                });
            });
            document.getElementById("confirmLogoutBtn").addEventListener("click", function() {
                // Show the loading modal
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();

                // Redirect after a delay (simulate logout process)
                setTimeout(function() {
                    window.location.href = "logout.php";
                }, 1500); // 1.5 seconds delay
            });
        });
    </script>

</body>

</html>