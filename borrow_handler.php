<?php
include("db_connect.php");
session_start();

header('Content-Type: application/json');

// Get the current logged-in admin username (used for borrowed_by_admin_id)
$admin_username = $_SESSION['username'] ?? 'SYSTEM';

// Check for session/login (basic security check)
if ($admin_username === 'SYSTEM') {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized access. Please log in.']);
    exit();
}

if (isset($_GET['action']) && $_GET['action'] === 'fetch_borrower_details' && isset($_GET['borrower_id'])) {
    header('Content-Type: application/json');
    
    $borrower_id = trim($_GET['borrower_id']); 

    if (empty($borrower_id)) {
        echo json_encode(['status' => 'error', 'message' => 'Borrower ID is required.']);
        exit;
    }

    // --- START CHANGE 1: ADD borrower_middle_initial TO SELECT ---
    $sql = "
        SELECT 
            borrower_first_name, 
            borrower_middle_initial, 
            borrower_last_name, 
            borrower_subject, 
            borrower_grade_section, 
            subject_teacher
        FROM borrow_transactions
        WHERE borrower_id = ?
        ORDER BY borrow_date DESC, transaction_id DESC
        LIMIT 1
    ";
    // --- END CHANGE 1 ---
    
    $stmt = $conn->prepare($sql);
    
    if (!$stmt) {
         echo json_encode(['status' => 'error', 'message' => 'Database prepare error: ' . $conn->error]);
         exit;
    }
    
    $stmt->bind_param("s", $borrower_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $data = $result->fetch_assoc();
        echo json_encode(['status' => 'success', 'data' => $data]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'No record found']);
    }

    $stmt->close();
    exit;
}

// ======================================================
// === Handle GET requests (e.g., fetching request details)
// ======================================================
if ($_SERVER["REQUEST_METHOD"] == "GET" && isset($_GET['action']) && $_GET['action'] == 'fetch_request_details' && isset($_GET['request_id'])) {
    $request_id = (int)$_GET['request_id'];
    
    // Fetch request details and associated equipment info
    $sql_request_items = "
        SELECT 
            br.borrower_id, br.borrower_name, br.subject, br.grade_section, br.subject_teacher, 
            br.date_requested, br.expected_return_date, br.equipment_id,
            e.equipment_name, br.quantity_requested
        FROM borrow_requests br
        JOIN equipment e ON br.equipment_id = e.id
        WHERE br.id = ? AND br.status = 'pending'";

    $stmt = $conn->prepare($sql_request_items);
    $stmt->bind_param("i", $request_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Request not found or already processed.']);
        exit();
    }

    $request_details = null;
    $items = [];
    $name_parts = [];

    while ($row = $result->fetch_assoc()) {
        // Only set details once
        if ($request_details === null) {
            $request_details = [
                'borrower_id' => $row['borrower_id'],
                'borrower_name' => $row['borrower_name'],
                'subject' => $row['subject'],
                'grade_section' => $row['grade_section'],
                'subject_teacher' => $row['subject_teacher'],
                'date_requested' => $row['date_requested'],
                'expected_return_date' => $row['expected_return_date']
            ];
            // Attempt to split the full name into first and last for the transaction table later
            $name_parts = explode(' ', $row['borrower_name']);
        }
        
        // Get available stock for this equipment
        $sql_available = "SELECT COUNT(*) as count FROM individual_equipment_items WHERE equipment_id = ? AND status = 'available'";
        $stmt_available = $conn->prepare($sql_available);
        $stmt_available->bind_param("i", $row['equipment_id']);
        $stmt_available->execute();
        $available_stock = $stmt_available->get_result()->fetch_assoc()['count'];
        $stmt_available->close();

        $items[] = [
            'equipment_id' => $row['equipment_id'],
            'equipment_name' => $row['equipment_name'],
            'quantity_requested' => (int)$row['quantity_requested'],
            'available_stock' => (int)$available_stock
        ];
    }
    $stmt->close();
    
    // Add split names to the details for the modal review
    $request_details['borrower_first_name'] = $name_parts[0] ?? '';
    $request_details['borrower_last_name'] = end($name_parts) ?? '';
    // NOTE: Middle Initial cannot be accurately determined from borrower_name, so it is omitted here.
    
    echo json_encode(['status' => 'success', 'data' => ['details' => $request_details, 'items' => $items]]);
    exit();
}

// ======================================================
// === Handle POST requests (direct borrow, fulfill, reject)
// ======================================================
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $data = json_decode(file_get_contents('php://input'), true);

    // Basic validation
    if (!isset($data['action']) || $data['csrf_token'] !== ($_SESSION['csrf_token'] ?? null)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid request or CSRF token mismatch.']);
        exit();
    }

    $action = $data['action'];
    
    // Fetch Admin's numeric ID using the session username
    $sql_admin_id = "SELECT id FROM users WHERE username = ?";
    $stmt_admin = $conn->prepare($sql_admin_id);
    
    if (!$stmt_admin) {
         throw new Exception('Database error: Failed to prepare admin ID query: ' . $conn->error);
    }
    
    $stmt_admin->bind_param("s", $admin_username); 
    $stmt_admin->execute();
    $result_admin = $stmt_admin->get_result();
    $admin_row = $result_admin->fetch_assoc();
    $admin_id = $admin_row['id'] ?? null;
    $stmt_admin->close();

    if (is_null($admin_id)) {
        throw new Exception("System Error: Administrator user ('{$admin_username}') not found in the users table. Cannot complete transaction.");
    }
    
    $conn->begin_transaction();

    try {
        // --- 1. DIRECT BORROW ---
        if ($action === 'direct_borrow') {
            $details = $data['borrower_details'];
            $items = $data['borrowed_items'];

            if (empty($items)) throw new Exception('No items selected for direct borrow.');

            // --- START CHANGE 2: ADD borrower_middle_initial TO DIRECT BORROW INSERT ---
            $sql_transaction = "
                INSERT INTO borrow_transactions 
                (borrower_id, borrower_first_name, borrower_middle_initial, borrower_last_name, borrower_subject, borrower_grade_section, subject_teacher, borrow_date, return_date, borrowed_by_admin_id, transaction_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved')";

            $stmt_trans = $conn->prepare($sql_transaction);
            
            // Use 'sssssssssi' (10 parameters + 1 int for admin_id)
            $stmt_trans->bind_param("sssssssssi", 
                $details['borrower_id'], 
                $details['borrower_first_name'], 
                $details['borrower_middle_initial'], // <--- NEW PARAMETER
                $details['borrower_last_name'], 
                $details['borrower_subject'], 
                $details['borrower_grade_section'], 
                $details['subject_teacher'], 
                $details['borrow_date'], 
                $details['return_date'], 
                $admin_id 
            );
            // --- END CHANGE 2 ---

            $stmt_trans->execute();
            $borrow_transaction_id = $conn->insert_id;
            $stmt_trans->close();

            // Handle individual items
            foreach ($items as $item) {
                $equipment_id = (int)$item['equipment_id'];
                $quantity = (int)$item['quantity'];

                // Select the specific, available item codes to be borrowed (limit by quantity)
                $sql_get_items = "
                    SELECT unique_item_code, item_id FROM individual_equipment_items 
                    WHERE equipment_id = ? AND status = 'available' 
                    ORDER BY item_id ASC 
                    LIMIT ?";
                $stmt_get_items = $conn->prepare($sql_get_items);
                $stmt_get_items->bind_param("ii", $equipment_id, $quantity);
                $stmt_get_items->execute();
                $result_get_items = $stmt_get_items->get_result();
                $stmt_get_items->close();

                if ($result_get_items->num_rows < $quantity) {
                    throw new Exception("Not enough available stock found for Equipment ID: $equipment_id");
                }

                $sql_update_status = "UPDATE individual_equipment_items SET status = 'borrowed' WHERE item_id = ?";
                $sql_insert_borrowed = "INSERT INTO borrowed_items (borrow_transaction_id, individual_item_id, is_returned) VALUES (?, ?, 0)";

                $stmt_update_status = $conn->prepare($sql_update_status);
                $stmt_insert_borrowed = $conn->prepare($sql_insert_borrowed);
                
                while ($row_item = $result_get_items->fetch_assoc()) {
                    $item_id = $row_item['item_id'];
                    
                    // 1. Update status
                    $stmt_update_status->bind_param("i", $item_id);
                    $stmt_update_status->execute();
                    
                    // 2. Insert into borrowed_items
                    $stmt_insert_borrowed->bind_param("ii", $borrow_transaction_id, $item_id);
                    $stmt_insert_borrowed->execute();
                }

                $stmt_update_status->close();
                $stmt_insert_borrowed->close();
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Direct borrow transaction successfully recorded.']);
            exit();
        }

        // --- 2. FULFILL REQUEST (APPROVE) ---
        // --- 2. FULFILL REQUEST (APPROVE WITH PARTIAL QUANTITY) ---
if ($action === 'fulfill_request') {
    $request_id = (int)$data['request_id'];
    
    // Get the custom quantity sent from the Admin Dashboard
    // Since we handle 1 request ID at a time, we take the first item
    $submitted_items = $data['items']; 
    $approved_qty = (int)$submitted_items[0]['quantity']; 

    // 1. Fetch Request Details (Header Info)
    $sql_fetch = "
        SELECT 
            br.borrower_id, br.borrower_name, br.subject, br.grade_section, br.subject_teacher, 
            br.date_requested, br.expected_return_date, br.equipment_id, br.quantity_requested
        FROM borrow_requests br
        WHERE br.id = ? AND br.status = 'pending'";

    $stmt_fetch = $conn->prepare($sql_fetch);
    $stmt_fetch->bind_param("i", $request_id);
    $stmt_fetch->execute();
    $result_fetch = $stmt_fetch->get_result();

    if ($result_fetch->num_rows === 0) {
        throw new Exception("Request ID $request_id not found or already processed.");
    }
    
    // Get the original details
    $details = $result_fetch->fetch_assoc();
    $equipment_id = $details['equipment_id'];
    
    // 2. VALIDATION: Check Stock for the NEW Approved Quantity
    $sql_get_items = "
        SELECT item_id FROM individual_equipment_items 
        WHERE equipment_id = ? AND status = 'available' 
        ORDER BY item_id ASC 
        LIMIT ?";
    $stmt_get_items = $conn->prepare($sql_get_items);
    $stmt_get_items->bind_param("ii", $equipment_id, $approved_qty);
    $stmt_get_items->execute();
    $result_get_items = $stmt_get_items->get_result();
    $stmt_get_items->close();

    if ($result_get_items->num_rows < $approved_qty) {
        throw new Exception("Insufficient stock. You tried to approve $approved_qty, but only {$result_get_items->num_rows} are available.");
    }

    // 3. Create Transaction Record

    // FETCH REAL NAME DETAILS FROM USERS TABLE
    // We do this to ensure we get the correct Middle Initial and accurate spelling
    $sql_user_lookup = "SELECT first_name, middle_initial, last_name FROM users WHERE id = ?";
    $stmt_user_lookup = $conn->prepare($sql_user_lookup);
    $stmt_user_lookup->bind_param("i", $details['borrower_id']);
    $stmt_user_lookup->execute();
    $res_user_lookup = $stmt_user_lookup->get_result();

    // Default values in case user not found (fallback)
    $u_first = 'Unknown';
    $u_mi = '';
    $u_last = 'Unknown';

    if ($row_user = $res_user_lookup->fetch_assoc()) {
        $u_first = $row_user['first_name'];
        $u_mi = $row_user['middle_initial']; // Get the real MI
        $u_last = $row_user['last_name'];
    }
    $stmt_user_lookup->close();

    $sql_transaction = "
        INSERT INTO borrow_transactions 
        (borrower_id, borrower_first_name, borrower_middle_initial, borrower_last_name, borrower_subject, borrower_grade_section, subject_teacher, borrow_date, return_date, borrowed_by_admin_id, transaction_status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'fulfilled')";

    $stmt_trans = $conn->prepare($sql_transaction);
    $stmt_trans->bind_param("sssssssssi", 
        $details['borrower_id'], $u_first, $u_mi, $u_last, 
        $details['subject'], $details['grade_section'], $details['subject_teacher'], 
        $details['date_requested'], $details['expected_return_date'], $admin_id
    );
    $stmt_trans->execute();
    $borrow_transaction_id = $conn->insert_id;
    $stmt_trans->close();

    // 4. Assign Items & Update Status
    $sql_update_status = "UPDATE individual_equipment_items SET status = 'borrowed' WHERE item_id = ?";
    $sql_insert_borrowed = "INSERT INTO borrowed_items (borrow_transaction_id, individual_item_id, is_returned) VALUES (?, ?, 0)";

    $stmt_update_status = $conn->prepare($sql_update_status);
    $stmt_insert_borrowed = $conn->prepare($sql_insert_borrowed);
    
    while ($row_item = $result_get_items->fetch_assoc()) {
        $item_id = $row_item['item_id'];
        
        // Update item status
        $stmt_update_status->bind_param("i", $item_id);
        $stmt_update_status->execute();
        
        // Link to transaction
        $stmt_insert_borrowed->bind_param("ii", $borrow_transaction_id, $item_id);
        $stmt_insert_borrowed->execute();
    }

    $stmt_update_status->close();
    $stmt_insert_borrowed->close();

    // 5. Update Request Status AND Quantity
    // We update 'quantity_requested' to match what was actually given, so history is accurate.
    $sql_update_request = "UPDATE borrow_requests SET status = 'fulfilled', quantity_requested = ? WHERE id = ?";
    $stmt_update_request = $conn->prepare($sql_update_request);
    $stmt_update_request->bind_param("ii", $approved_qty, $request_id);
    $stmt_update_request->execute();
    $stmt_update_request->close();

    $conn->commit();
    echo json_encode(['status' => 'success', 'message' => "Successfully approved $approved_qty item(s)."]);
    exit();
}

        // --- 3. REJECT REQUEST ---
        if ($action === 'reject_request') {
            $request_id = (int)$data['request_id'];

            // Simply update the status in the borrow_requests table
            $sql_reject = "UPDATE borrow_requests SET status = 'rejected' WHERE id = ? AND status = 'pending'";
            $stmt_reject = $conn->prepare($sql_reject);
            $stmt_reject->bind_param("i", $request_id);
            $stmt_reject->execute();
            $rows_affected = $stmt_reject->affected_rows;
            $stmt_reject->close();

            if ($rows_affected === 0) {
                throw new Exception("Request ID $request_id was not pending or could not be found.");
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Borrow request successfully rejected.']);
            exit();
        }

        // --- UNKNOWN ACTION ---
        throw new Exception('Unknown action specified.');

    } catch (Exception $e) {
        $conn->rollback();
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Transaction failed: ' . $e->getMessage()]); 
        exit();
    }
}
?>