<?php
include("db_connect.php"); 
session_start();
// Set HTTP header for JSON response
header('Content-Type: application/json');
// Basic security check (admin must be logged in)
if (!isset($_SESSION['username'])) {
    http_response_code(401); // Unauthorized
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access.']);
    exit();
}
// Check for the required ID parameter
if (!isset($_GET['borrower_id']) || empty(trim($_GET['borrower_id']))) {
    http_response_code(400); // Bad Request
    echo json_encode(['status' => 'error', 'message' => 'Borrower ID is required.']);
    exit();
}
$borrowerId = trim($_GET['borrower_id']);
// Check if the connection object is valid (in case db_connect.php failed silently)
if (!isset($conn) || $conn->connect_error) {
    $error_msg = isset($conn) ? $conn->connect_error : 'Connection object not initialized.';
    error_log("Borrower search error: DB Connection Failed - " . $error_msg);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'System Error: Database connection failed. Check server logs.']);
    exit();
}
// SQL to fetch the LATEST transaction details (using MAX(id) for the latest row)
$sql = "
    SELECT 
        borrower_first_name, 
        borrower_last_name, 
        borrower_grade_section
    FROM borrow_transactions
    WHERE borrow_transaction_id = (
        SELECT MAX(borrow_transaction_id) 
        FROM borrow_transactions 
        WHERE borrower_id = ?
    ) AND borrower_id = ?
";

$resultData = ['status' => 'not_found', 'message' => 'No previous transaction found for this ID.'];
$stmt = null;
// Try to prepare the statement
$stmt = $conn->prepare($sql);
if ($stmt === false) {
    // This catches SQL syntax errors or table name errors
    $error_msg = 'SQL Prepare Failed: ' . $conn->error . ' | Query: ' . $sql;
    error_log("Borrower search error: " . $error_msg);
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Database Prepare Error. Check server logs for detailed SQL message.']);
    exit();
}
// Try to bind and execute
try {
    $stmt->bind_param("ss", $borrowerId, $borrowerId);
    
    if (!$stmt->execute()) {
        // This catches errors during execution (e.g., connectivity issues)
        $error_msg = 'SQL Execute Failed: ' . $stmt->error;
        error_log("Borrower search error: " . $error_msg);
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Database Execute Error. Check server logs.']);
        exit();
    }
    $result = $stmt->get_result();
    if ($result && $row = $result->fetch_assoc()) {
        // Data found, send back the details
        $resultData = [
            'status' => 'success',
            'message' => 'Details found from previous transaction.',
            'details' => [
                'borrower_first_name' => htmlspecialchars($row['borrower_first_name']),
                'borrower_last_name' => htmlspecialchars($row['borrower_last_name']),
                'grade_section' => htmlspecialchars($row['borrower_grade_section']),
            ]
        ];
    }
} catch (Exception $e) {
    // General PHP/runtime errors (less likely now, but kept as a fallback)
    error_log("Borrower search error: General Exception - " . $e->getMessage());
    http_response_code(500);
    $resultData = ['status' => 'error', 'message' => 'Database error during search (General Exception). Check server logs.'];
} finally {
    if ($stmt) {
        $stmt->close();
    }
    // Close the connection
    if (isset($conn)) {
        $conn->close();
    }
}
echo json_encode($resultData);
?>