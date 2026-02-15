<?php
// fetch_borrower_details.php
include("db_connect.php"); // Assuming this file establishes $conn
session_start();

// Security check: Only allow access if an admin is logged in
if (!isset($_SESSION['username'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !isset($_GET['borrower_id'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method or missing ID.']);
    exit();
}

$borrowerId = $_GET['borrower_id'];

// SQL to fetch the *most recent* non-returned transaction details for the borrower_id
// We use a subquery to find the latest transaction ID for the given borrower_id
$sql = "
    SELECT 
        borrower_id, 
        borrower_first_name, 
        borrower_last_name, 
        borrower_subject, 
        borrower_grade_section, 
        subject_teacher 
    FROM borrow_transactions 
    WHERE borrower_id = ? 
    ORDER BY transaction_datetime DESC 
    LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log("Prepare failed: " . $conn->error);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database statement preparation failed.']);
    exit();
}

$stmt->bind_param("s", $borrowerId);
$stmt->execute();
$result = $stmt->get_result();

if ($result && $row = $result->fetch_assoc()) {
    echo json_encode(['status' => 'success', 'data' => $row]);
} else {
    // Borrower not found in past transactions
    echo json_encode(['status' => 'not_found', 'message' => 'Borrower ID not found in past records.']);
}

$stmt->close();
$conn->close();
?>