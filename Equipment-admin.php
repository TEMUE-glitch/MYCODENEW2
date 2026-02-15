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

// Function to log actions to the audit_logs table
function log_action($conn, $username, $action, $tableName, $changes) {
    // Make sure you have an 'audit_logs' table in your database with the specified columns.
    $stmt = $conn->prepare("INSERT INTO audit_logs (user, action, table_name, changes) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssss", $username, $action, $tableName, $changes);
        $stmt->execute();
        $stmt->close();
    } else {
        error_log("Failed to prepare audit log statement: " . $conn->error);
    }
}

// Handle AJAX request for individual items (MODIFIED FOR FULL VISIBILITY - FIX FOR STATUS DISPLAY)
if (isset($_GET['fetch_items']) && isset($_GET['equipment_id'])) {
    $equipment_id = $_GET['equipment_id'];

    $individual_items = [];
    // QUERY MODIFIED: Fetch ALL items, including archived ones, and the archive_reason
    $stmt = $conn->prepare("SELECT item_id, equipment_id, unique_item_code, status, item_condition, archive_reason FROM individual_equipment_items WHERE equipment_id = ?");
    $stmt->bind_param("i", $equipment_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $individual_items[] = $row;
    }
    $stmt->close();

    header('Content-Type: application/json');
    echo json_encode($individual_items);
    exit(); // Important: Stop script execution after sending JSON response
}

// --- NEW BLOCK: Handle AJAX Request for Individual Item REMOVAL List (Triggered by Quantity Reduction Redirect) ---
if (isset($_GET['fetch_removable_items']) && isset($_GET['equipment_id']) && isset($_GET['to_remove'])) {
    $equipment_id = $_GET['equipment_id'];
    $to_remove_count = (int)$_GET['to_remove'];
    
    // 1. Fetch all non-borrowed/non-archived items available for archiving/removal
    $removable_items = [];
    $stmt = $conn->prepare("SELECT item_id, unique_item_code, status, item_condition FROM individual_equipment_items WHERE equipment_id = ? AND status != 'borrowed' AND status != 'archived'");
    $stmt->bind_param("i", $equipment_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $removable_items[] = $row;
    }
    $stmt->close();

    header('Content-Type: application/json');
    echo json_encode(['items' => $removable_items, 'to_remove' => $to_remove_count]);
    exit();
}



// --- NEW BLOCK: Handle MULTIPLE Individual Item Archival SUBMISSION (Panel Compliant Multi-Select) ---
if (isset($_POST['archive_selected_items'])) {
    // Deserialize the JSON array of IDs from the hidden input field
    $selected_item_ids_json = $_POST['selected_item_ids_json'] ?? '[]';
    $selected_item_ids = json_decode($selected_item_ids_json, true);
    
    // Ensure selected_item_ids is a clean array of integers
    $selected_item_ids = array_filter(array_map('intval', $selected_item_ids));
    
    $archive_reason = trim($_POST['item_archive_reason'] ?? '');
    $equipment_id = (int)$_POST['equipment_id_for_archive'];
    
    if (empty($selected_item_ids) || empty($archive_reason) || $equipment_id === 0) {
        // THIS IS THE LINE THAT CAUSES THE ERROR MESSAGE
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Invalid selection or missing archive reason."));
        exit();
    }

    $conn->begin_transaction();
    
    try {
        $item_count = count($selected_item_ids);
        
        // 1. Prepare and execute the batch update for individual items
        $placeholders = implode(',', array_fill(0, $item_count, '?'));
        
        // Update items: set status=archived and set reason, only if they are not currently borrowed or already archived
        // NOTE: The status 'archived' is now supported by the ENUM column.
        $sql_update_items = "UPDATE individual_equipment_items SET status = 'archived', archive_reason = ? WHERE equipment_id = ? AND status NOT IN ('borrowed', 'archived') AND item_id IN ($placeholders)";
        $stmt_update_items = $conn->prepare($sql_update_items);

        // Bind parameters: 'si' for reason and equipment_id, then 'i' repeated for item_ids
        $types = 'si' . str_repeat('i', $item_count);
        $bind_params = [];
        $bind_params[] = $types;
        $bind_params[] = $archive_reason;
        $bind_params[] = $equipment_id;
        
        // Add item_ids by reference for call_user_func_array
        foreach ($selected_item_ids as $key => $value) {
            $bind_params[] = &$selected_item_ids[$key];
        }
        
        // Dynamically call bind_param
        call_user_func_array([$stmt_update_items, 'bind_param'], $bind_params);
        $stmt_update_items->execute();
        $archived_rows = $stmt_update_items->affected_rows;
        $stmt_update_items->close();
        
        if ($archived_rows > 0) {
            // 2. Update the main equipment total_quantity
            $stmt_update_qty = $conn->prepare("UPDATE equipment SET total_quantity = total_quantity - ? WHERE id = ? AND total_quantity >= ?");
            $stmt_update_qty->bind_param("iii", $archived_rows, $equipment_id, $archived_rows);
            $stmt_update_qty->execute();
            $stmt_update_qty->close();
            
            // 3. Log the action
            $changes = "Archived $archived_rows individual item(s) from equipment ID $equipment_id. Item IDs: " . implode(', ', $selected_item_ids) . ". Reason: " . htmlspecialchars($archive_reason) . ".";
            log_action($conn, $username, 'Batch Archived Items', 'individual_equipment_items', $changes);

            $conn->commit();
            // Redirect back, passing the equipment ID to automatically reopen the audit modal
            header("Location: Equipment-admin.php?status=batch_archived&count=" . $archived_rows . "&equipment_id=" . $equipment_id);
            exit();
        } else {
            $conn->rollback();
            header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Failed to archive items. Check if they are currently borrowed or already archived."));
            exit();
        }
        
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("Error batch archiving items: " . $e->getMessage());
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Database error during batch item archival."));
        exit();
    }
}
// --- END NEW BATCH ARCHIVE BLOCK ---

// --- NEW BLOCK: Handle Item Removal SUBMISSION from the Modal (Quantity Reduction) ---
if (isset($_POST['remove_selected_items'])) {
    $equipment_id = (int)$_POST['remove_equipment_id'];
    // Ensure selected_items is an array of integers
    $selected_items = array_map('intval', $_POST['selected_items'] ?? []);
    $required_removals = (int)$_POST['required_removals'];
    
    // Security and validation checks
    if (count($selected_items) != $required_removals || empty($selected_items)) {
        // Note: The total quantity was already reduced in the parent edit action. 
        // We must reverse that change before redirecting to prevent an incorrect count.
        $stmt_reverse = $conn->prepare("UPDATE equipment SET total_quantity = total_quantity + ? WHERE id = ?");
        $stmt_reverse->bind_param("ii", $required_removals, $equipment_id);
        $stmt_reverse->execute();
        $stmt_reverse->close();
        
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Selection mismatch or error. Quantity reduction reversed. You must select exactly $required_removals items to archive."));
        exit();
    }
    
    $conn->begin_transaction();
    
    try {
        // Create placeholders for the IN clause (?, ?, ?)
        $placeholders = implode(',', array_fill(0, count($selected_items), '?'));
        
        // Ensure the items belong to the correct equipment ID and are not borrowed, set status = 'archived'
        // NOTE: The status 'archived' is now supported by the ENUM column.
        $archive_reason_qty_reduction = "Archived due to quantity reduction by Admin.";
        $sql = "UPDATE individual_equipment_items SET status = 'archived', archive_reason = ? WHERE equipment_id = ? AND status != 'borrowed' AND item_id IN ($placeholders)";
        $stmt = $conn->prepare($sql);
        
        // Prepare types for bind_param: 'si' for reason and equipment_id, and 'i' repeated for each item_id
        $types = 'si' . str_repeat('i', count($selected_items));
        
        // The bind_param needs references, so we use an array
        $bind_params = [];
        $bind_params[] = $types;
        // The first two parameters are the reason and equipment_id
        $bind_params[] = $archive_reason_qty_reduction;
        $bind_params[] = $equipment_id; 
        
        // Add item_ids by reference
        foreach ($selected_items as $key => $value) {
            $bind_params[] = &$selected_items[$key];
        }
        
        // Call bind_param dynamically
        call_user_func_array([$stmt, 'bind_param'], $bind_params);
        $stmt->execute();
        $stmt->close();

        // Log the individual item removal
        $changes = "Archived " . count($selected_items) . " individual items from equipment ID " . htmlspecialchars($equipment_id) . " for quantity reduction. Item IDs: " . implode(', ', $selected_items) . ".";
        log_action($conn, $username, 'Archived Individual Items (Quantity Reduction)', 'individual_equipment_items', $changes);

        $conn->commit();
        header("Location: Equipment-admin.php?status=updated");
        exit();
        
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("Error removing individual items: " . $e->getMessage());
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Database error during item removal."));
        exit();
    }
}


// --- NEW BLOCK: Handle Individual Item Unarchival ---
if (isset($_POST['unarchive_item'])) {
    $item_id = (int)$_POST['unarchive_item_id'];
    $equipment_id = (int)$_POST['unarchive_equipment_id'];
    
    if ($item_id === 0 || $equipment_id === 0) {
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Invalid item or equipment ID for unarchival."));
        exit();
    }

    $conn->begin_transaction();

    try {
        // 1. Check if the item is archived and get its unique code
        $stmt_check = $conn->prepare("SELECT unique_item_code FROM individual_equipment_items WHERE item_id = ? AND equipment_id = ? AND status = 'archived'");
        $stmt_check->bind_param("ii", $item_id, $equipment_id);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        $item_row = $result_check->fetch_assoc();
        $stmt_check->close();

        if (!$item_row) {
            $conn->rollback();
            header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Item is not archived or does not exist under this equipment type."));
            exit();
        }
        $unique_item_code = $item_row['unique_item_code'];

        // 2. Update the item's status to 'available', clear archive reason, and reset condition
        $stmt_update_item = $conn->prepare("UPDATE individual_equipment_items SET status = 'available', archive_reason = NULL, item_condition = 'Good' WHERE item_id = ?");
        $stmt_update_item->bind_param("i", $item_id);
        $stmt_update_item->execute();
        $item_updated = $stmt_update_item->affected_rows;
        $stmt_update_item->close();

        // 3. Update the main equipment total_quantity
        $stmt_update_qty = $conn->prepare("UPDATE equipment SET total_quantity = total_quantity + 1 WHERE id = ?");
        $stmt_update_qty->bind_param("i", $equipment_id);
        $stmt_update_qty->execute();
        $qty_updated = $stmt_update_qty->affected_rows;
        $stmt_update_qty->close();

        if ($item_updated > 0 && $qty_updated > 0) {
            // 4. Log the action
            $changes = "Unarchived individual item ID $item_id (Code: $unique_item_code) for equipment ID $equipment_id. Status restored to 'available' and quantity increased.";
            log_action($conn, $username, 'Unarchived Individual Item', 'individual_equipment_items', $changes);

            $conn->commit();
            // Redirect back, passing the equipment ID to automatically reopen the audit modal
            header("Location: Equipment-admin.php?status=item_unarchived&equipment_id=" . $equipment_id);
            exit();
        } else {
            $conn->rollback();
            header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Failed to update item status or equipment quantity."));
            exit();
        }

    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("Error unarchiving individual item: " . $e->getMessage());
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Database error during individual item unarchival."));
        exit();
    }
}
// --- END NEW BLOCK ---


// --- NEW BATCH UNARCHIVE BLOCK (Handles the Checklist Feature) ---
if (isset($_POST['unarchive_selected_items'])) {
    // Deserialize the JSON array of IDs from the hidden input field
    $selected_item_ids_json = $_POST['selected_item_ids_json'] ?? '[]';
    $selected_item_ids = json_decode($selected_item_ids_json, true);
    
    // Ensure selected_item_ids is a clean array of integers
    $selected_item_ids = array_filter(array_map('intval', $selected_item_ids));
    
    $equipment_id = (int)$_POST['equipment_id_for_unarchive'];
    
    if (empty($selected_item_ids) || $equipment_id === 0) {
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Invalid selection or missing equipment ID for batch unarchival."));
        exit();
    }

    $conn->begin_transaction();
    
    try {
        $item_count = count($selected_item_ids);
        
        // 1. Prepare and execute the batch update for individual items
        $placeholders = implode(',', array_fill(0, $item_count, '?'));
        
        // Update items: set status='available', clear reason and reset condition, only if they are currently archived
        $sql_update_items = "UPDATE individual_equipment_items SET status = 'available', archive_reason = NULL, item_condition = 'Good' WHERE equipment_id = ? AND status = 'archived' AND item_id IN ($placeholders)";
        $stmt_update_items = $conn->prepare($sql_update_items);

        // Bind parameters: 'i' for equipment_id, then 'i' repeated for item_ids
        $types = 'i' . str_repeat('i', $item_count);
        $bind_params = [];
        $bind_params[] = $types;
        $bind_params[] = $equipment_id;
        
        // Add item_ids by reference for call_user_func_array
        foreach ($selected_item_ids as $key => $value) {
            $bind_params[] = &$selected_item_ids[$key];
        }
        
        // Dynamically call bind_param
        call_user_func_array([$stmt_update_items, 'bind_param'], $bind_params);
        $stmt_update_items->execute();
        $unarchived_rows = $stmt_update_items->affected_rows;
        $stmt_update_items->close();
        
        if ($unarchived_rows > 0) {
            // 2. Update the main equipment total_quantity
            $stmt_update_qty = $conn->prepare("UPDATE equipment SET total_quantity = total_quantity + ? WHERE id = ?");
            $stmt_update_qty->bind_param("ii", $unarchived_rows, $equipment_id);
            $stmt_update_qty->execute();
            $stmt_update_qty->close();
            
            // 3. Log the action
            $changes = "Batch unarchived $unarchived_rows individual item(s) to 'available' from equipment ID $equipment_id. Item IDs: " . implode(', ', $selected_item_ids) . ".";
            log_action($conn, $username, 'Batch Unarchived Items', 'individual_equipment_items', $changes);

            $conn->commit();
            // Redirect back, passing the equipment ID to automatically reopen the audit modal
            header("Location: Equipment-admin.php?status=batch_unarchived&count=" . $unarchived_rows . "&equipment_id=" . $equipment_id);
            exit();
        } else {
            $conn->rollback();
            header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Failed to unarchive items. Check if they are already available or the IDs were correct."));
            exit();
        }
        
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("Error batch unarchiving items: " . $e->getMessage());
        header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Database error during batch item unarchival."));
        exit();
    }
}
// --- END NEW BATCH UNARCHIVE BLOCK ---


// Fetch all active categories for dynamic dropdowns and filtering
$categories = [];
$sql_categories = "SELECT id, category_name, category_prefix FROM categories WHERE is_archived = 0 ORDER BY category_name ASC";
$result_categories = $conn->query($sql_categories);
if ($result_categories) {
    while ($row = $result_categories->fetch_assoc()) {
        $categories[] = $row;
    }
}

// Handle AJAX request for next equipment code (Suggestion: dynamic code generation)
if (isset($_GET['get_next_code']) && isset($_GET['category_prefix'])) {
    $category_prefix = $_GET['category_prefix'];

    $stmt_max_code = $conn->prepare("SELECT MAX(SUBSTRING_INDEX(equipment_code, '-', -1) * 1) AS max_num FROM equipment WHERE equipment_code LIKE ?");
    $like_prefix = $category_prefix . '-%';
    $stmt_max_code->bind_param("s", $like_prefix);
    $stmt_max_code->execute();
    $result_max_code = $stmt_max_code->get_result();
    $row_max_code = $result_max_code->fetch_assoc();
    $next_type_num = ($row_max_code['max_num'] ? $row_max_code['max_num'] : 0) + 1;
    $equipment_type_code = $category_prefix . '-' . str_pad($next_type_num, 3, '0', STR_PAD_LEFT);
    $stmt_max_code->close();

    header('Content-Type: application/json');
    echo json_encode(['next_code' => $equipment_type_code]);
    exit();
}


if (isset($_POST['add_equipment'])) {
    $category_prefix = $_POST['equipment_category_prefix'];
    $name = $_POST['equipment_name'];
    $description = $_POST['description'];
    $unit = $_POST['unit'];
    $material = $_POST['material'];
    $total_quantity = $_POST['quantity'];
    $equipment_type_code = $_POST['equipment_code'];

    // --- NEW: IMAGE UPLOAD LOGIC ---
    $image_path = ""; // Default empty
    if (isset($_FILES['equipment_image']) && $_FILES['equipment_image']['error'] == 0) {
        $target_dir = "uploads/";
        // Generate unique name to prevent overwriting: time_filename.jpg
        $file_name = time() . '_' . basename($_FILES["equipment_image"]["name"]);
        $target_file = $target_dir . $file_name;
        
        // Move file
        if (move_uploaded_file($_FILES["equipment_image"]["tmp_name"], $target_file)) {
            $image_path = $target_file;
        }
    }
    // -------------------------------

    $conn->begin_transaction();
    try {
        // UPDATED SQL: Added image_path column
        $stmt = $conn->prepare("INSERT INTO equipment (equipment_code, equipment_name, description, unit, material, total_quantity, is_achieved, image_path) VALUES (?, ?, ?, ?, ?, ?, 0, ?)");
        
        // UPDATED BIND: Added 's' for image_path string
        $stmt->bind_param("sssssis", $equipment_type_code, $name, $description, $unit, $material, $total_quantity, $image_path);
        
        $stmt->execute();
        $new_id = $conn->insert_id;

        $stmt_item = $conn->prepare("INSERT INTO individual_equipment_items (equipment_id, unique_item_code, status, item_condition) VALUES (?, ?, 'available', 'Good')");
        for ($i = 1; $i <= $total_quantity; $i++) {
            $code = $equipment_type_code . '-' . str_pad($i, 3, '0', STR_PAD_LEFT);
            $stmt_item->bind_param("is", $new_id, $code);
            $stmt_item->execute();
        }
        
        log_action($conn, $username, 'Added Equipment', 'equipment', "Added: $name ($total_quantity items)");
        $conn->commit();
        header("Location: Equipment-admin.php?status=success");
    } catch (Exception $e) {
        $conn->rollback();
        header("Location: Equipment-admin.php?status=error");
    }
}

// ACHIEVE EQUIPMENT (Archiving the entire equipment type, not compliant with panel suggestion for individual items)
if (isset($_POST['achieve_id'])) {
    $achieve_id = $_POST['achieve_id'];
    $archive_reason = $_POST['archive_reason'] ?? '';

    $conn->begin_transaction();

    try {
        $stmt_equipment = $conn->prepare("UPDATE equipment SET is_achieved = 1, archive_reason = ? WHERE id = ?");
        $stmt_equipment->bind_param("si", $archive_reason, $achieve_id);
        $stmt_equipment->execute();
        $stmt_equipment->close();

        // This archives ALL individual items under this type
        // NOTE: The status 'archived' is now supported by the ENUM column.
        $stmt_items = $conn->prepare("UPDATE individual_equipment_items SET status = 'archived', archive_reason = ? WHERE equipment_id = ? AND status != 'borrowed' AND status != 'archived'");
        $stmt_items->bind_param("si", $archive_reason, $achieve_id);
        $stmt_items->execute();
        $stmt_items->close();

        // Log the equipment archiving
        $changes = "Archived equipment with ID " . htmlspecialchars($achieve_id) . " (All non-borrowed/non-archived items archived). Reason: " . ($archive_reason ? htmlspecialchars($archive_reason) : 'N/A') . ".";
        log_action($conn, $username, 'Archived (Type)', 'equipment', $changes);

        $conn->commit();
        header("Location: Equipment-admin.php?status=achieved");
        exit();

    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("Error achieving equipment: " . $e->getMessage());
        header("Location: Equipment-admin.php?status=achieve_error");
        exit();
    }
}

// UNARCHIVE EQUIPMENT
if (isset($_POST['unarchive_id'])) {
    $unarchive_id = $_POST['unarchive_id'];

    $conn->begin_transaction();

    try {
        // 1. Update main equipment table
        $stmt_equipment = $conn->prepare("UPDATE equipment SET is_achieved = 0, archive_reason = NULL WHERE id = ?");
        $stmt_equipment->bind_param("i", $unarchive_id);
        $stmt_equipment->execute();
        $stmt_equipment->close();

        // 2. Update individual items - THIS LINE IS CRITICAL
        // It sets the status back to 'available' for all items that were archived due to a TYPE archival.
        $stmt_items = $conn->prepare("UPDATE individual_equipment_items SET status = 'available', archive_reason = NULL WHERE equipment_id = ? AND status = 'archived'");
        $stmt_items->bind_param("i", $unarchive_id);
        $stmt_items->execute();
        $affected_rows = $stmt_items->affected_rows; // Get the count of items restored
        $stmt_items->close();

        // Log the unarchiving actions (combined for clarity)
        $changes = "Unarchived equipment with ID " . htmlspecialchars($unarchive_id) . ". Restored " . $affected_rows . " individual item(s) to 'available' status.";
        log_action($conn, $username, 'Unarchived', 'equipment/individual_items', $changes);

        $conn->commit();
        header("Location: Equipment-admin.php?status=unarchived");
        exit();

    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        error_log("Error unarchiving equipment: " . $e->getMessage());
        header("Location: Equipment-admin.php?status=unarchive_error");
        exit();
    }
}

// MODIFIED: Update equipment
if (isset($_POST['edit_equipment'])) {
    $id = $_POST['edit_id'];
    $code = $_POST['edit_equipment_code'];
    $name = $_POST['edit_equipment_name'];
    $description = $_POST['edit_description'];
    $unit = $_POST['edit_unit'];
    $material = $_POST['edit_material'];
    $new_qty = (int)$_POST['edit_quantity'];

    $conn->begin_transaction();
    try {
        // --- NEW: IMAGE UPDATE LOGIC ---
        $image_sql_part = ""; 
        $params = [$code, $name, $description, $unit, $material, $new_qty];
        $types = "sssssi";

        if (isset($_FILES['edit_equipment_image']) && $_FILES['edit_equipment_image']['error'] == 0) {
            $target_dir = "uploads/";
            $file_name = time() . '_' . basename($_FILES["edit_equipment_image"]["name"]);
            $target_file = $target_dir . $file_name;
            
            if (move_uploaded_file($_FILES["edit_equipment_image"]["tmp_name"], $target_file)) {
                $image_sql_part = ", image_path=?"; // Append to SQL
                $params[] = $target_file; // Add to params array
                $types .= "s"; // Add string type
            }
        }
        
        $params[] = $id; // Add ID at the end
        $types .= "i";
        // -------------------------------

        // Logic to check quantity reduction (Standard logic from before)
        $old_qty_res = $conn->query("SELECT total_quantity FROM equipment WHERE id = $id");
        $old_qty = $old_qty_res->fetch_assoc()['total_quantity'];

        if ($new_qty < $old_qty) {
            $borrowed_res = $conn->query("SELECT COUNT(*) as c FROM individual_equipment_items WHERE equipment_id = $id AND status = 'borrowed'");
            if ($borrowed_res->fetch_assoc()['c'] > $new_qty) {
                header("Location: Equipment-admin.php?status=update_error&message=" . urlencode("Cannot reduce below borrowed count."));
                exit();
            }
        }

        // UPDATED SQL: Dynamically adds image update if file exists
        $stmt = $conn->prepare("UPDATE equipment SET equipment_code=?, equipment_name=?, description=?, unit=?, material=?, total_quantity=? $image_sql_part WHERE id=?");
        
        // Bind dynamic parameters
        $stmt->bind_param($types, ...$params);
        $stmt->execute();

        log_action($conn, $username, 'Updated Equipment', 'equipment', "Updated details for $name");

        // ... (Keep your existing Add/Remove Individual Items logic here exactly as it was) ...
        // [Paste the rest of your original Quantity Logic here]
        // Shortened for brevity:
        if ($new_qty > $old_qty) {
             // ... Add items logic ...
             $max_res = $conn->query("SELECT MAX(CAST(SUBSTRING_INDEX(unique_item_code, '-', -1) AS UNSIGNED)) as m FROM individual_equipment_items WHERE equipment_id = $id");
             $max_suffix = $max_res->fetch_assoc()['m'] ?? 0;
             $stmt_add = $conn->prepare("INSERT INTO individual_equipment_items (equipment_id, unique_item_code, status, item_condition) VALUES (?, ?, 'available', 'Good')");
             for ($i = 1; $i <= ($new_qty - $old_qty); $i++) {
                 $item_code = $code . '-' . str_pad($max_suffix + $i, 3, '0', STR_PAD_LEFT);
                 $stmt_add->bind_param("is", $id, $item_code);
                 $stmt_add->execute();
             }
             $conn->commit();
             header("Location: Equipment-admin.php?status=updated");
        } elseif ($new_qty < $old_qty) {
             $conn->commit();
             header("Location: Equipment-admin.php?status=quantity_reduction&equipment_id=$id&to_remove=" . ($old_qty - $new_qty));
        } else {
             $conn->commit();
             header("Location: Equipment-admin.php?status=updated");
        }

    } catch (Exception $e) {
        $conn->rollback();
        header("Location: Equipment-admin.php?status=update_error");
    }
}


// --- Start of Equipment Fetching for Display (Revised for Robustness) ---
$sql_for_display = "SELECT * FROM equipment WHERE is_achieved = 0";
$stmt_for_display = null;
$display_result = null;

if (isset($_GET['show_achieved']) && $_GET['show_achieved'] == 'true') {
    $sql_for_display = "SELECT * FROM equipment WHERE is_achieved = 1";
    $display_result = $conn->query($sql_for_display);
} elseif (isset($_GET['show_all']) && $_GET['show_all'] == 'true') {
    $sql_for_display = "SELECT * FROM equipment WHERE is_achieved = 0";
    $display_result = $conn->query($sql_for_display);
} elseif (isset($_GET['category'])) {
    $categoryFilterPrefix = $_GET['category'];
    $foundCategory = false;
    foreach ($categories as $cat) {
        if ($cat['category_prefix'] === $categoryFilterPrefix) {
            $foundCategory = true;
            break;
        }
    }

    if ($foundCategory) {
        $sql_for_display = "SELECT * FROM equipment WHERE is_achieved = 0 AND equipment_code LIKE CONCAT(?, '%')";
        $stmt_for_display = $conn->prepare($sql_for_display);
        if ($stmt_for_display) {
            $like_param = $categoryFilterPrefix . "-";
            $stmt_for_display->bind_param("s", $like_param);
            $stmt_for_display->execute();
            $display_result = $stmt_for_display->get_result();
            $stmt_for_display->close();
        } else {
            error_log("Failed to prepare category filter statement: " . $conn->error);
        }
    }
}

if ($display_result === null) {
    $display_result = $conn->query($sql_for_display);
}

if ($display_result === false) {
    error_log("Database query failed for equipment display: " . $conn->error);
    $display_result = $conn->query("SELECT * FROM equipment WHERE 1=0");
}

?>

<!doctype html>
<html lang="en">

<head>
    <title>TVL-Inventory X - Equipment</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />

    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"
        xintegrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" crossorigin="anonymous" />

    <link rel="stylesheet" href="Equipment-admin.css">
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

        <div class="modal fade" id="archiveItemReasonModal" tabindex="-1" aria-labelledby="archiveItemReasonModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="Equipment-admin.php" id="batchArchiveForm">
                    <input type="hidden" name="archive_selected_items" value="1">
                    <input type="hidden" name="equipment_id_for_archive" id="equipment_id_for_archive">
                    <input type="hidden" name="selected_item_ids_json" id="selected_item_ids_json">
                    <div class="modal-content">
                        <div class="modal-header bg-danger">
                            <h5 class="modal-title text-white">Archive Selected Item(s)</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-dark">You are about to archive <strong id="selectedItemCount">0</strong> item(s). This action will reduce the total quantity and mark all items as archived. **Items currently borrowed or already archived cannot be archived.**</p>
                            <div class="mb-3 mt-3">
                                <label for="itemArchiveReason" class="form-label">Reason for Archiving (Required)</label>
                                <textarea class="form-control" id="itemArchiveReason" name="item_archive_reason" rows="3" placeholder="e.g., Permanently Damaged, Lost in Transit, Sold/Decommissioned..." required></textarea>
                            </div>
                            <div id="reasonErrorAlert" class="alert alert-danger" style="display:none;"></div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Confirm Archive</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>


    <div class="modal fade" id="addEquipmentModal" tabindex="-1" aria-labelledby="addEquipmentModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" enctype="multipart/form-data">
      <div class="modal-content">
        <div class="modal-header bg-success">
          <h5 class="modal-title text-white" id="addEquipmentModalLabel">Add New Equipment</h5>
        </div>
        <div class="modal-body">

          <div class="mb-3">
            <label for="equipment_category" class="form-label">Equipment Category</label>
            <select class="form-select" id="equipment_category" name="equipment_category_prefix" required>
                <option value="" disabled selected>Select Category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?php echo htmlspecialchars($category['category_prefix']); ?>">
                        <?php echo htmlspecialchars($category['category_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            </div>

          <div class="mb-3">
            <label for="equipment_code" class="form-label">Equipment Code</label>
            <input type="text" class="form-control" id="equipment_code" name="equipment_code" readonly required>
          </div>

          <div class="mb-3">
            <label for="equipment_name" class="form-label">Equipment Name</label>
            <input type="text" class="form-control" name="equipment_name" required>
          </div>
          <div class="mb-3">
            <label for="description" class="form-label">Description</label>
            <textarea class="form-control" name="description" rows="2" required></textarea>
          </div>
          <div class="mb-3">
            <label for="unit" class="form-label">Unit</label>
            <select class="form-select" name="unit" required>
                <option value="" disabled selected>Select Unit</option>
                <option value="pcs">pcs</option>
                <option value="set">set</option>
            </select>
            </div>

          <div class="mb-3">
            <label for="material" class="form-label">Material</label>
            <select class="form-select" name="material" required>
                <option value="" disabled selected>Select Material</option>
                <optgroup label="Wood and Synthetics">
                    <option value="Wood">Wood</option>
                    <option value="Plastic">Plastic</option>
                    <option value="Silicon">Silicon</option>
                </optgroup>
                <optgroup label="Ceramics, Glass">
                    <option value="Ceramic">Ceramic</option>
                    <option value="Glass">Glass</option>
                    <option value="Enamelware">Enamelware</option>
                </optgroup>
                <optgroup label="Metals">
                    <option value="Stainless Steel">Stainless Steel</option>
                    <option value="Cast Iron">Cast Iron</option>
                    <option value="Copper">Copper</option>
                    <option value="Aluminum">Aluminum</option>
                </optgroup>
            </select>
          </div>

          <div class="mb-3">
            <label for="quantity" class="form-label">Quantity</label>
            <input type="number" class="form-control" name="quantity" required min="1">
          </div>
          <div class="mb-3">
            <label class="form-label">Equipment Image</label>
            <input type="file" class="form-control" name="equipment_image" accept="image/*">
        </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="add_equipment" class="btn btn-success">Add Equipment</button>
        </div>
      </div>
    </form>
  </div>
</div>

    <div class="main-section">
        <h2 class="mb-4 text-black">Equipment Inventory</h2>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="col-md-6">
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="fas fa-search"></i></span>
                    <input type="text" class="form-control" placeholder="Search equipment..." id="searchInput">
                </div>
            </div>
            <div class="d-flex">
                <div class="dropdown me-2">
                    <button class="btn btn-info dropdown-toggle text-white" type="button" id="categoryDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php 
                            if(isset($_GET['category'])) {
                                $currentPrefix = $_GET['category'];
                                $currentCategory = "Filter by Category";
                                foreach($categories as $cat) {
                                    if($cat['category_prefix'] === $currentPrefix) {
                                        $currentCategory = $cat['category_name'];
                                        break;
                                    }
                                }
                                echo htmlspecialchars($currentCategory);
                            } else {
                                echo "Filter by Category";
                            }
                        ?>
                    </button>
                    <ul class="dropdown-menu" aria-labelledby="categoryDropdown">
                        <li><a class="dropdown-item" href="Equipment-admin.php?show_all=true" data-filter="all">Show All</a></li>
                        <?php foreach ($categories as $category): ?>
                            <li><a class="dropdown-item" href="#" data-filter="<?php echo htmlspecialchars($category['category_prefix']); ?>"><?php echo htmlspecialchars($category['category_name']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <button class="btn btn-primary me-2" id="showAchievedBtn">
                    <i class="fas fa-box-archive"></i> Show Archived
                </button>
                <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addEquipmentModal">
                    <i class="fas fa-plus-circle"></i> Add Equipment
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover align-middle" id="equipmentTable">
                <thead class="table-dark">
                    <tr>
                        <th>Equipment Code</th>
                        <th>Equipment Name</th>
                        <th>Description</th>
                        <th>Unit</th>
                        <th>Material</th>
                        <th>Quantity</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($display_result && $display_result->num_rows > 0): ?>
                        <?php while ($row = $display_result->fetch_assoc()): ?>
                            <tr class="<?php echo $row['is_achieved'] ? 'table-secondary' : ''; ?>">
                                <td><?php echo htmlspecialchars($row['equipment_code']); ?></td>
                                <td><?php echo htmlspecialchars($row['equipment_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['description']); ?></td>
                                <td><?php echo htmlspecialchars($row['unit']); ?></td>
                                <td><?php echo htmlspecialchars($row['material']); ?></td>
                                <td><?php echo htmlspecialchars($row['total_quantity']); ?></td>
                                <td>
                                    <button class="btn btn-sm btn-info view-items-btn me-1" 
                                            data-bs-toggle="modal" 
                                            data-bs-target="#viewItemsModal"
                                            data-equipment-id="<?php echo $row['id']; ?>"
                                            data-name="<?php echo htmlspecialchars($row['equipment_name']); ?>">
                                        <i class="fas fa-eye text-white"></i>
                                    </button>

                                    <button class="btn btn-sm btn-primary me-1" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $row['id']; ?>">
                                        <i class="fas fa-edit"></i>
                                    </button>

                                    <?php if ($row['is_achieved']): ?>
                                        <form method="POST" action="Equipment-admin.php" class="d-inline-block">
                                            <input type="hidden" name="unarchive_id" value="<?php echo $row['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-success unarchive-btn">
                                                <i class="fas fa-box-open"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#achieveModal<?php echo $row['id']; ?>">
                                            <i class="fas fa-box-archive"></i> 
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <div class="modal fade" id="editModal<?php echo $row['id']; ?>" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="edit_id" value="<?php echo $row['id']; ?>">
                                        <div class="modal-content">
                                            <div class="modal-header bg-primary">
                                                <h5 class="modal-title text-white">Edit Equipment</h5>
                                            </div>
                                            <div class="modal-body">
                                                <div class="mb-3">
                                                    <label class="form-label">Equipment Code</label>
                                                    <input type="text" name="edit_equipment_code" class="form-control" value="<?php echo htmlspecialchars($row['equipment_code']); ?>" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Equipment Name</label>
                                                    <input type="text" name="edit_equipment_name" class="form-control" value="<?php echo htmlspecialchars($row['equipment_name']); ?>" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Description</label>
                                                    <textarea name="edit_description" class="form-control" required><?php echo htmlspecialchars($row['description']); ?></textarea>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Unit</label>
                                                    <input type="text" name="edit_unit" class="form-control" value="<?php echo htmlspecialchars($row['unit']); ?>" required>
                                                </div>
                                                <div class="mb-3">
                                                    <label for="edit_material" class="form-label">Material</label>
                                                    <select class="form-select" name="edit_material" required>
                                                        <option value="" disabled>Select Material</option>
                                                        <optgroup label="Wood and Synthetics">
                                                            <option value="Wood" <?php echo ($row['material'] == 'Wood') ? 'selected' : ''; ?>>Wood</option>
                                                            <option value="Plastic" <?php echo ($row['material'] == 'Plastic') ? 'selected' : ''; ?>>Plastic</option>
                                                            <option value="Silicon" <?php echo ($row['material'] == 'Silicon') ? 'selected' : ''; ?>>Silicon</option>
                                                        </optgroup>
                                                        <optgroup label="Ceramics, Glass">
                                                            <option value="Ceramic" <?php echo ($row['material'] == 'Ceramic') ? 'selected' : ''; ?>>Ceramic</option>
                                                            <option value="Glass" <?php echo ($row['material'] == 'Glass') ? 'selected' : ''; ?>>Glass</option>
                                                            <option value="Enamelware" <?php echo ($row['material'] == 'Enamelware') ? 'selected' : ''; ?>>Enamelware</option>
                                                        </optgroup>
                                                        <optgroup label="Metals">
                                                            <option value="Stainless Steel" <?php echo ($row['material'] == 'Stainless Steel') ? 'selected' : ''; ?>>Stainless Steel</option>
                                                            <option value="Cast Iron" <?php echo ($row['material'] == 'Cast Iron') ? 'selected' : ''; ?>>Cast Iron</option>
                                                            <option value="Copper" <?php echo ($row['material'] == 'Copper') ? 'selected' : ''; ?>>Copper</option>
                                                            <option value="Aluminum" <?php echo ($row['material'] == 'Aluminum') ? 'selected' : ''; ?>>Aluminum</option>
                                                        </optgroup>
                                                    </select>
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Total Quantity</label>
                                                    <input type="number" name="edit_quantity" class="form-control" value="<?php echo htmlspecialchars($row['total_quantity']); ?>" required min="1">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Change Image (Optional)</label>
                                                    <input type="file" class="form-control" name="edit_equipment_image" accept="image/*">
                                                    <?php if (!empty($row['image_path'])): ?>
                                                        <div class="mt-2">
                                                            <small>Current:</small>
                                                            <img src="<?php echo htmlspecialchars($row['image_path']); ?>" width="50">
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" name="edit_equipment" class="btn btn-primary">Save Changes</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            <div class="modal fade" id="achieveModal<?php echo $row['id']; ?>" tabindex="-1">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form method="POST" action="Equipment-admin.php">
                                        <input type="hidden" name="achieve_id" value="<?php echo $row['id']; ?>">
                                        <div class="modal-content">
                                            <div class="modal-header bg-danger">
                                                <h5 class="modal-title text-white">Confirm Equipment</h5>
                                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">
                                                <p>Are you sure you want to archive the entire equipment type: <strong><?php echo htmlspecialchars($row['equipment_name']); ?></strong>? This action archives **ALL non-borrowed/non-archived** individual items under this type and is generally discouraged by compliance review panels.</p>
                                                <div class="mb-3 mt-3">
                                                    <label for="archiveReason" class="form-label">Reason for Archiving (Optional)</label>
                                                    <textarea class="form-control" id="archiveReason" name="archive_reason" rows="3" placeholder="e.g., Damaged, Outdated, Lost, etc."></textarea>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" class="btn btn-danger">Achieve All Items</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </tbody>
            </table>
        </div>
        <?php else: ?>
            <div class="alert alert-info text-center" role="alert">
                No equipment found for the current filter.
            </div>
        <?php endif; ?>

        <div class="modal fade" id="removeItemsModal" tabindex="-1" aria-labelledby="removeItemsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <form method="POST" action="Equipment-admin.php">
                    <input type="hidden" name="remove_selected_items" value="1">
                    <input type="hidden" name="remove_equipment_id" id="remove_equipment_id">
                    <input type="hidden" name="required_removals" id="required_removals">
                    <div class="modal-content">
                        <div class="modal-header bg-danger text-white">
                            <h5 class="modal-title text-white" id="removeItemsModalLabel">Select Items to Archive</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p>You reduced the quantity by <strong id="removalCountDisplay">0</strong>. Please select **exactly** <strong id="removalCountDisplay2">0</strong> item(s) to archive. Only **available** items are listed.</p>
                            <div id="removalAlert" class="alert alert-danger" role="alert" style="display: none;"></div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-striped">
                                    <thead>
                                        <tr>
                                            <th>Select</th>
                                            <th>Unique Item Code</th>
                                            <th>Status</th>
                                            <th>Condition</th>
                                        </tr>
                                    </thead>
                                    <tbody id="removableItemsTableBody">
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger" id="confirmRemovalBtn" disabled>Confirm Removal</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="unarchiveConfirmModal" tabindex="-1" aria-labelledby="unarchiveConfirmModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="Equipment-admin.php">
                    <input type="hidden" name="unarchive_item" value="1">
                    <input type="hidden" name="unarchive_item_id" id="modal_unarchive_item_id">
                    <input type="hidden" name="unarchive_equipment_id" id="modal_unarchive_equipment_id">
                    <div class="modal-content">
                        <div class="modal-header bg-success text-white">
                            <h5 class="modal-title" id="unarchiveConfirmModalLabel">Confirm Item Restore</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-dark">Are you sure you want to restore item code: <strong id="unarchiveItemCodeDisplay">CODE-XXX</strong> and restore it to 'available' status? </p>
                            <p class="text-success"> <i class="fas fa-plus-circle"></i> This action will increase the equipment's total quantity by 1. </p>
                            <p class="text-danger"> The item's condition will be reset to 'Good' and the archive reason cleared. </p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success">Yes, Restore Item</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="batchUnarchiveConfirmModal" tabindex="-1" aria-labelledby="batchUnarchiveConfirmModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="Equipment-admin.php" id="batchUnarchiveForm">
                    <input type="hidden" name="unarchive_selected_items" value="1">
                    <input type="hidden" name="equipment_id_for_unarchive" id="equipment_id_for_unarchive">
                    <input type="hidden" name="selected_item_ids_json" id="selected_item_ids_json_unarchive">
                    <div class="modal-content">
                        <div class="modal-header bg-success">
                            <h5 class="modal-title text-white" id="batchUnarchiveConfirmModalLabel">Restore Selected Archived Item(s)</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="text-dark">You are about to restore <strong id="selectedUnarchiveItemCount">0</strong> item(s) from archived status.</p>
                            <p class="text-success fw-bold">This action will:
                                <ul>
                                    <li>Set the status to 'available'.</li>
                                    <li>Clear the archive reason.</li>
                                    <li>Reset the condition to 'Good'.</li>
                                    <li>Increase the equipment's total quantity.</li>
                                </ul>
                            </p>
                            <p class="text-danger fw-bold">Only items currently marked as 'archived' will be restored.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success">Confirm Restore</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <div class="modal fade" id="viewItemsModal" tabindex="-1" aria-labelledby="viewItemsModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-info text-white">
                        <h5 class="modal-title text-white" id="viewItemsModalLabel">Individual Items Audit</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <h6 id="modalEquipmentName" class="mb-3 text-black"></h6>
                        <div class="mb-2">
                            <input type="checkbox" id="selectAllItemsCheckbox" class="form-check-input me-1" style="display:none;">
                            <label for="selectAllItemsCheckbox" class="form-check-label" style="display:none;">Select All Available Items.</label>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th title="Select for Archival">Arch. Select</th> 
                                        <th title="Select for Restoration">Rest. Select</th> <th>Unique Item Code</th>
                                        <th>Status</th>
                                        <th>Condition</th>
                                        <th>Archive Reason</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="individualItemsTableBody">
                                    </tbody>
                            </table>
                        </div>
                        <div id="noItemsMessage" class="alert alert-info" style="display:none;">No individual items found for this equipment type.</div>
                    </div>
                    <div class="modal-footer">
                        <div class="d-flex justify-content-between w-100">
                            <button type="button" class="btn btn-success" id="batchUnarchiveButton" disabled style="display: none;">
                                <i class="fas fa-box-open"></i> Restore Selected Items (<span id="selectedRestoreCountDisplay">0</span>)
                            </button>
                            <button type="button" class="btn btn-danger" id="archiveSelectedButton" disabled data-bs-toggle="modal" data-bs-target="#archiveItemReasonModal">
                                <i class="fas fa-box-archive"></i> Archive Selected Items (<span id="selectedCountDisplay">0</span>)
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal fade" id="staticBackdrop" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1"
            aria-labelledby="staticBackdropLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="staticBackdropLabel">Confirm Logout</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        Are you sure you want to logout?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger" id="confirmLogoutBtn">Logout</button>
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


    <div class="position-fixed bottom-0 end-0 p-3" style="z-index: 1055">
        <div id="liveToast" class="toast align-items-center text-white bg-success border-0" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body" id="toastMessage">
                    Equipment added successfully!
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    </div>


    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js" xintegrity="sha384-I7E8VVD/ismYTF4hNIPjVp/Zjvgyol6VFvRkX/vR+Vc4jQkC+hVqc2pM8ODewa9r" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.min.js" xintegrity="sha384-BBtl+eGJRgqQAUMxJ7pMwbEyER4l1g+O15P+16Ep7Q9Q+zqX6gSbd85u4mG4QzX+" crossorigin="anonymous"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Sidebar dropdowns and active state
            var dropdowns = document.querySelectorAll('.dropdown-toggle');
            var sidebarLinks = document.querySelectorAll('.sidebar a');
            sidebarLinks.forEach(function (link) {
                link.addEventListener('click', function () {
                    var allDropdowns = document.querySelectorAll('.collapse');
                    allDropdowns.forEach(function (item) {
                        item.classList.remove('show');
                    });
                });
            });
            dropdowns.forEach(function (dropdown) {
                dropdown.addEventListener('click', function (e) {
                    var target = this.getAttribute('data-bs-target');
                    var targetElement = document.querySelector(target);
                    var isExpanded = this.getAttribute('aria-expanded') === 'true';

                    document.querySelectorAll('.collapse').forEach(function (item) {
                        if (item !== targetElement) {
                            item.classList.remove('show');
                        }
                    });
                    
                    this.setAttribute('aria-expanded', !isExpanded);
                });
            });

            // Global variables for modals/buttons
            const viewItemsModal = document.getElementById('viewItemsModal');
            const individualItemsTableBody = document.getElementById('individualItemsTableBody');
            const modalEquipmentName = document.getElementById('modalEquipmentName');
            const archiveSelectedButton = document.getElementById('archiveSelectedButton');
            const selectedCountDisplay = document.getElementById('selectedCountDisplay');
            const selectAllItemsCheckbox = document.getElementById('selectAllItemsCheckbox');
            const archiveItemReasonModal = document.getElementById('archiveItemReasonModal');
            const reasonErrorAlert = document.getElementById('reasonErrorAlert');
            const selectedItemCountDisplay = document.getElementById('selectedItemCount');
            const noItemsMessage = document.getElementById('noItemsMessage');
            let currentEquipmentId = 0; // Must be initialized globally

            // NEW VARIABLES FOR BULK UNARCHIVAL
            const batchUnarchiveButton = document.getElementById('batchUnarchiveButton'); 
            const selectedRestoreCountDisplay = document.getElementById('selectedRestoreCountDisplay');
            const batchUnarchiveConfirmModal = document.getElementById('batchUnarchiveConfirmModal');
            // END NEW VARIABLES

            // --- Existing Helper Functions ---
            function getBadgeClass(status) {
                switch (status.toLowerCase()) {
                    case 'available': return 'bg-success';
                    case 'borrowed': return 'bg-warning text-dark';
                    case 'out for repair': return 'bg-primary';
                    case 'archived': return 'bg-danger';
                    default: return 'bg-secondary';
                }
            }

            // --- HELPER FUNCTIONS FOR BATCH ARCHIVAL (MODIFIED to work with restore checklist) --- 
            function updateSelectedCount() {
                // Counts for Archival (Available items only)
                const selectedCheckboxes = document.querySelectorAll('.item-select-checkbox:checked:not(:disabled)');
                const totalArchivable = document.querySelectorAll('.item-select-checkbox:not(:disabled)').length;

                selectedCountDisplay.textContent = selectedCheckboxes.length;
                
                // Only show the archive button if there are items that can be archived
                if (totalArchivable > 0) {
                    archiveSelectedButton.style.display = 'inline-block';
                    archiveSelectedButton.disabled = selectedCheckboxes.length === 0;
                } else {
                    archiveSelectedButton.style.display = 'none';
                }

                // Update select-all state
                const selectAllLabel = document.querySelector('label[for="selectAllItemsCheckbox"]');
                if (totalArchivable > 0) {
                    selectAllItemsCheckbox.style.display = 'inline-block';
                    selectAllLabel.style.display = 'inline-block';
                    
                    if (selectedCheckboxes.length === totalArchivable) {
                        selectAllItemsCheckbox.checked = true;
                        selectAllItemsCheckbox.indeterminate = false;
                    } else if (selectedCheckboxes.length > 0) {
                        selectAllItemsCheckbox.checked = false;
                        selectAllItemsCheckbox.indeterminate = true;
                    } else {
                        selectAllItemsCheckbox.checked = false;
                        selectAllItemsCheckbox.indeterminate = false;
                    }
                } else {
                    // Hide select all if no items are currently archivable
                    selectAllItemsCheckbox.style.display = 'none';
                    selectAllLabel.style.display = 'none';
                }
                
            }

            function handleSelectAll(event) {
                const isChecked = event.target.checked;
                // Only check/uncheck items that are NOT disabled (i.e., archivable)
                document.querySelectorAll('.item-select-checkbox:not(:disabled)').forEach(checkbox => {
                    checkbox.checked = isChecked;
                });
                updateSelectedCount();
            }

            function handleBatchArchiveClick() {
                const selectedCheckboxes = document.querySelectorAll('.item-select-checkbox:checked:not(:disabled)');
                // Extract item_id from data attribute
                const selectedIds = Array.from(selectedCheckboxes).map(cb => cb.getAttribute('data-item-id')); 

                // Set values in the reason modal
                selectedItemCountDisplay.textContent = selectedIds.length;
                // Use a hidden JSON field for form submission
                document.getElementById('selected_item_ids_json').value = JSON.stringify(selectedIds);
                document.getElementById('equipment_id_for_archive').value = currentEquipmentId; 
                document.getElementById('itemArchiveReason').value = ''; // Clear previous reason
                reasonErrorAlert.style.display = 'none'; // Clear previous error

                // Hide the view modal and show the reason modal
                bootstrap.Modal.getInstance(viewItemsModal).hide();
                const reasonModal = new bootstrap.Modal(archiveItemReasonModal);
                reasonModal.show();
            }
            // --- END EXISTING HELPER FUNCTIONS ---


            // --- NEW HELPER FUNCTIONS FOR BATCH UNARCHIVAL ---
            function updateSelectedRestoreCount() {
                // Only count items that are archived and selected
                const selectedRestoreCheckboxes = document.querySelectorAll('.item-restore-checkbox:checked:not(:disabled)');
                const totalArchived = document.querySelectorAll('.item-restore-checkbox:not(:disabled)').length;

                selectedRestoreCountDisplay.textContent = selectedRestoreCheckboxes.length;
                
                // Show/Hide the button based on availability and selection
                if (totalArchived > 0) {
                    batchUnarchiveButton.style.display = 'inline-block';
                    batchUnarchiveButton.disabled = selectedRestoreCheckboxes.length === 0;
                } else {
                    batchUnarchiveButton.style.display = 'none';
                }
            }

            function handleBatchUnarchiveClick() {
                const selectedCheckboxes = document.querySelectorAll('.item-restore-checkbox:checked:not(:disabled)');
                // Extract item_id from data attribute
                const selectedIds = Array.from(selectedCheckboxes).map(cb => cb.getAttribute('data-item-id')); 

                // Set values in the confirmation modal
                document.getElementById('selectedUnarchiveItemCount').textContent = selectedIds.length;
                // Use a hidden JSON field for form submission
                document.getElementById('selected_item_ids_json_unarchive').value = JSON.stringify(selectedIds);
                document.getElementById('equipment_id_for_unarchive').value = currentEquipmentId; 

                // Hide the view modal and show the confirmation modal
                bootstrap.Modal.getInstance(viewItemsModal).hide();
                const restoreModal = new bootstrap.Modal(batchUnarchiveConfirmModal);
                restoreModal.show();
            }
            
            // Attach listener to the new button
            if (batchUnarchiveButton) {
                batchUnarchiveButton.addEventListener('click', handleBatchUnarchiveClick);
            }
            // --- END NEW HELPER FUNCTIONS ---


            // Attach listener to the existing archive button
            if (archiveSelectedButton) {
                archiveSelectedButton.addEventListener('click', handleBatchArchiveClick);
            }
            if (selectAllItemsCheckbox) {
                selectAllItemsCheckbox.addEventListener('change', handleSelectAll);
            }


            // --- Main Audit Modal Event Listener (MODIFIED) ---
            if (viewItemsModal) {
                viewItemsModal.addEventListener('show.bs.modal', function (event) {
                    const button = event.relatedTarget;
                    currentEquipmentId = button.getAttribute('data-equipment-id');
                    const row = button.closest('tr');
                    const equipmentName = row.children[1].textContent;
                    
                    // Reset UI elements
                    modalEquipmentName.textContent = `Items for: ${equipmentName}`;
                    individualItemsTableBody.innerHTML = '';
                    noItemsMessage.style.display = 'none';
                    selectAllItemsCheckbox.checked = false;
                    selectAllItemsCheckbox.indeterminate = false;
                    
                    let archivableItemsExist = false;
                    let unarchivableItemsExist = false; // NEW FLAG

                    fetch('Equipment-admin.php?fetch_items=true&equipment_id=' + currentEquipmentId)
                        .then(response => response.json())
                        .then(data => {
                            if (data.length === 0) {
                                noItemsMessage.style.display = 'block';
                                updateSelectedCount(); // Hide buttons
                                updateSelectedRestoreCount(); // Hide buttons
                                return;
                            }

                            data.forEach(item => {
                                const statusLower = item.status.toLowerCase();
                                const isArchived = statusLower === 'archived';
                                
                                // Existing Archiving Checkbox Logic
                                const isSelectableForArchive = statusLower === 'available'; 
                                if (isSelectableForArchive) {
                                    archivableItemsExist = true; 
                                }
                                const archiveTitleText = isSelectableForArchive ? 'Select item to archive.' : `Item is ${item.status}. Cannot select for batch archival.`;
                                const archiveCheckboxHtml = isSelectableForArchive ? `<input type="checkbox" class="form-check-input item-select-checkbox" data-item-id="${item.item_id}">` : `<input type="checkbox" class="form-check-input item-select-checkbox" disabled title="${archiveTitleText}" data-item-id="${item.item_id}">`;

                                // NEW Unarchiving Checkbox Logic
                                const isSelectableForUnarchive = isArchived;
                                if (isSelectableForUnarchive) {
                                    unarchivableItemsExist = true; // NEW flag
                                }
                                const restoreTitleText = isSelectableForUnarchive ? 'Select item to restore.' : `Item is ${item.status}. Cannot select for batch restoration.`;
                                const restoreCheckboxHtml = isSelectableForUnarchive ? `<input type="checkbox" class="form-check-input item-restore-checkbox" data-item-id="${item.item_id}">` : `<input type="checkbox" class="form-check-input item-restore-checkbox" disabled title="${restoreTitleText}" data-item-id="${item.item_id}">`;


                                // Action Buttons (Individual Unarchive is still needed for single action)
                                const actionHtml = isArchived 
                                    ? `
                                        <form method="POST" action="Equipment-admin.php" class="d-inline-block">
                                            <input type="hidden" name="unarchive_item" value="1">
                                            <input type="hidden" name="unarchive_item_id" value="${item.item_id}">
                                            <input type="hidden" name="unarchive_equipment_id" value="${item.equipment_id}">
                                            <button type="submit" class="btn btn-sm btn-success unarchive-btn" title="Restore item to 'available' status.">
                                                <i class="fas fa-box-open"></i> Restore
                                            </button>
                                        </form>
                                    `
                                    : `<button class="btn btn-sm btn-info" disabled>In Use</button>`;

                                const reasonDisplay = item.archive_reason ? item.archive_reason : 'N/A';
                                const rowClass = isArchived ? 'table-secondary' : ''; // Use a conditional class to highlight archived rows

                                const row = `
                                    <tr class="${rowClass}">
                                        <td>${archiveCheckboxHtml}</td>
                                        <td>${restoreCheckboxHtml}</td> <td>${item.unique_item_code}</td>
                                        <td><span class="badge ${getBadgeClass(item.status)}">${item.status}</span></td>
                                        <td>${item.item_condition}</td>
                                        <td>${reasonDisplay}</td>
                                        <td>${actionHtml}</td>
                                    </tr>
                                `;
                                individualItemsTableBody.innerHTML += row;
                            });

                            // --- Step 2: Set up Checkbox Listeners ---
                            
                            // 1. Archival Listeners (Existing Logic)
                            if (archivableItemsExist) {
                                document.querySelectorAll('.item-select-checkbox:not(:disabled)').forEach(checkbox => {
                                    checkbox.addEventListener('change', updateSelectedCount);
                                });
                            }
                            updateSelectedCount(); // Initial check for archive state

                            // 2. NEW Unarchival Listeners
                            if (unarchivableItemsExist) {
                                document.querySelectorAll('.item-restore-checkbox:not(:disabled)').forEach(checkbox => {
                                    checkbox.addEventListener('change', updateSelectedRestoreCount);
                                });
                            }
                            updateSelectedRestoreCount(); // Initial check for restore state
                            
                        })
                        .catch(error => {
                            console.error('Error fetching individual items:', error);
                            individualItemsTableBody.innerHTML = '<tr><td colspan="7">Error loading items.</td></tr>';
                        });
                });
            }

            // Existing success/error message handler
            const urlParams = new URLSearchParams(window.location.search);
            const status = urlParams.get('status');
            const message = urlParams.get('message');
            const toastEl = document.getElementById('liveToast');
            const toastMsg = document.getElementById('toastMessage');
            let redirectEquipmentId = null;

            if (status) {
                toastEl.className = 'toast align-items-center text-white border-0';
                
                switch (status) {
                    case 'success':
                        toastEl.classList.add('bg-success');
                        toastMsg.textContent = 'Equipment added successfully!';
                        break;
                    case 'updated':
                        toastEl.classList.add('bg-success');
                        toastMsg.textContent = 'Equipment details updated successfully!';
                        break;
                    case 'achieved':
                        toastEl.classList.add('bg-danger');
                        toastMsg.textContent = 'Equipment type successfully archived and all non-borrowed/non-archived items archived.';
                        break;
                    case 'unarchived':
                        toastEl.classList.add('bg-success');
                        toastMsg.textContent = 'Equipment type successfully restored and items unarchived.';
                        break;
                    case 'item_unarchived':
                        toastEl.classList.add('bg-success');
                        toastMsg.textContent = 'Item successfully restored and quantity increased.';
                        redirectEquipmentId = urlParams.get('equipment_id');
                        break;
                    case 'batch_archived': 
                        const archivedCount = urlParams.get('count');
                        toastEl.classList.add('bg-danger');
                        toastMsg.textContent = `${archivedCount} item(s) successfully archived and quantity reduced.`;
                        redirectEquipmentId = urlParams.get('equipment_id'); 
                        break;
                    // NEW: Status handler for bulk unarchival success
                    case 'batch_unarchived':
                        const unarchivedCount = urlParams.get('count');
                        toastEl.classList.add('bg-success');
                        toastMsg.textContent = `${unarchivedCount} item(s) successfully restored and quantity increased.`;
                        redirectEquipmentId = urlParams.get('equipment_id');
                        break;
                    case 'error':
                    case 'achieve_error':
                    case 'unarchive_error':
                        toastEl.classList.add('bg-danger');
                        toastMsg.textContent = 'Operation failed! ' + (message ? decodeURIComponent(message) : '');
                        break;
                    case 'update_error':
                        toastEl.classList.add('bg-danger');
                        toastMsg.textContent = 'Error: ' + (message ? decodeURIComponent(message) : 'An unknown error occurred.');
                        break;
                    case 'quantity_reduction':
                        // This status is handled below to open the removal modal, do not show toast here
                        return; 
                    default:
                        // No-op
                        return; 
                }

                // Show the toast
                const toast = new bootstrap.Toast(toastEl);
                toast.show();
                
                // Clear URL parameters for clean state, but retain if we need to reopen a modal
                const cleanUrl = window.location.pathname;
                window.history.replaceState({}, document.title, cleanUrl);
                
                // Logic to re-open the audit modal on success/failure of item actions
                if (redirectEquipmentId) {
                    // This finds the correct row and simulates the button click to reopen the modal
                    const auditButton = document.querySelector(`.view-items-btn[data-equipment-id="${redirectEquipmentId}"]`);
                    if (auditButton) {
                        // Using a slight delay to ensure the toast has time to display/start transition
                        setTimeout(() => {
                            auditButton.click(); 
                        }, 500); 
                    }
                }
            }


            // --- QUANTITY REDUCTION HANDLING ---
            const removableItemsTableBody = document.getElementById('removableItemsTableBody');
            const removalCountDisplay = document.getElementById('removalCountDisplay');
            const removalCountDisplay2 = document.getElementById('removalCountDisplay2');
            const removalAlert = document.getElementById('removalAlert');
            const confirmRemovalBtn = document.getElementById('confirmRemovalBtn');
            let requiredRemovals = 0;

            function updateRemovalButtonState() {
                const selectedCheckboxes = document.querySelectorAll('#removableItemsTableBody input[type="checkbox"]:checked');
                const selectedCount = selectedCheckboxes.length;
                
                if (selectedCount === requiredRemovals) {
                    confirmRemovalBtn.disabled = false;
                    removalAlert.style.display = 'none';
                } else {
                    confirmRemovalBtn.disabled = true;
                    removalAlert.textContent = `You must select exactly ${requiredRemovals} item(s) to confirm removal.`;
                    removalAlert.style.display = 'block';
                }
            }

            // Check for quantity_reduction status on page load (triggered by the PHP redirect)
            if (status === 'quantity_reduction') {
                const equipmentId = urlParams.get('equipment_id');
                const toRemove = parseInt(urlParams.get('to_remove'));
                
                // Set global/hidden fields
                requiredRemovals = toRemove;
                document.getElementById('remove_equipment_id').value = equipmentId;
                document.getElementById('required_removals').value = toRemove;
                removalCountDisplay.textContent = toRemove;
                removalCountDisplay2.textContent = toRemove;

                // Fetch items via AJAX for the new modal
                fetch(`Equipment-admin.php?fetch_removable_items=true&equipment_id=${equipmentId}&to_remove=${toRemove}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.error) {
                            // This error should only be triggered by the PHP edit_equipment block now
                            toastEl.className = 'toast align-items-center text-white bg-danger border-0';
                            toastMsg.textContent = data.error;
                            const toast = new bootstrap.Toast(toastEl);
                            toast.show();
                            window.history.replaceState({}, document.title, window.location.pathname); // Clean URL
                            return;
                        }

                        removableItemsTableBody.innerHTML = '';
                        let canBeRemovedCount = 0;
                        
                        data.items.forEach(item => {
                            // Only include available items in the selection list
                            if (item.status === 'available' || item.status === 'out for repair') {
                                canBeRemovedCount++;
                                const row = `
                                    <tr>
                                        <td><input type="checkbox" name="selected_items[]" value="${item.item_id}" class="form-check-input removal-checkbox"></td>
                                        <td>${item.unique_item_code}</td>
                                        <td><span class="badge ${getBadgeClass(item.status)}">${item.status}</span></td>
                                        <td>${item.item_condition}</td>
                                    </tr>
                                `;
                                removableItemsTableBody.innerHTML += row;
                            }
                        });

                        // Important check: Does the number of available items match or exceed required removals?
                        if (canBeRemovedCount < requiredRemovals) {
                            // This should ideally not happen if the earlier check worked, but acts as a final safety net.
                            removalAlert.textContent = `CRITICAL ERROR: Only ${canBeRemovedCount} item(s) are available for removal, but ${requiredRemovals} are required. Please contact support.`;
                            removalAlert.style.display = 'block';
                            confirmRemovalBtn.disabled = true;
                            // Also clear URL params after displaying error
                            window.history.replaceState({}, document.title, window.location.pathname);
                            return;
                        }

                        // Attach change listener to all new checkboxes
                        document.querySelectorAll('.removal-checkbox').forEach(checkbox => {
                            checkbox.addEventListener('change', updateRemovalButtonState);
                        });

                        // Initial state check
                        updateRemovalButtonState();

                        // Show the modal
                        const removeModal = new bootstrap.Modal(document.getElementById('removeItemsModal'));
                        removeModal.show();
                        
                        // Clean URL state
                        window.history.replaceState({}, document.title, window.location.pathname);
                    })
                    .catch(error => {
                        console.error('Error fetching items for removal:', error);
                        toastEl.className = 'toast align-items-center text-white bg-danger border-0';
                        toastMsg.textContent = 'Error loading items for removal selection.';
                        const toast = new bootstrap.Toast(toastEl);
                        toast.show();
                        window.history.replaceState({}, document.title, window.location.pathname); 
                    });
            }
                        // NEW LOGIC: Unarchive Confirmation Modal Handler
            const unarchiveConfirmModal = document.getElementById('unarchiveConfirmModal');
            if (unarchiveConfirmModal) {
                unarchiveConfirmModal.addEventListener('show.bs.modal', function (event) {
                    // Button that triggered the modal
                    const button = event.relatedTarget; 

                    // Extract data-* attributes from the button
                    const itemId = button.getAttribute('data-item-id');
                    const equipmentId = button.getAttribute('data-equipment-id');
                    const itemCode = button.getAttribute('data-item-code');

                    // Update the modal's hidden form fields
                    document.getElementById('modal_unarchive_item_id').value = itemId;
                    document.getElementById('modal_unarchive_equipment_id').value = equipmentId;

                    // Update the visible item code in the modal body
                    document.getElementById('unarchiveItemCodeDisplay').textContent = itemCode;
                });
            }

            // Logout functionality with loading modal
            document.getElementById("confirmLogoutBtn").addEventListener("click", function () {
                var loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
                loadingModal.show();
                setTimeout(function () {
                    window.location.href = "logout.php";
                }, 1500);
            });

            // Category filter and show achieved button
            const categoryItems = document.querySelectorAll('.dropdown-menu a.dropdown-item');
            const categoryBtn = document.getElementById('categoryDropdown');
            const showAchievedBtn = document.getElementById('showAchievedBtn');
            categoryItems.forEach(item => {
                item.addEventListener('click', function (e) {
                    e.preventDefault();
                    const filter = this.getAttribute('data-filter');
                    categoryBtn.textContent = this.textContent.trim();
                    let url = 'Equipment-admin.php';
                    if (filter === 'all') {
                        url += '?show_all=true';
                    } else {
                        url += '?category=' + filter;
                    }
                    window.location.href = url;
                });
            });

            if (showAchievedBtn) {
                showAchievedBtn.addEventListener('click', function() {
                    window.location.href = 'Equipment-admin.php?show_achieved=true';
                });
            }

            // Dynamic Equipment Code Generation via AJAX
            const equipmentCategorySelect = document.getElementById('equipment_category');
            if (equipmentCategorySelect) {
                equipmentCategorySelect.addEventListener('change', function () {
                    const prefix = this.value;
                    if (prefix) {
                        fetch(`Equipment-admin.php?get_next_code=true&category_prefix=${prefix}`)
                        .then(response => response.json())
                        .then(data => {
                            document.getElementById('equipment_code').value = data.next_code;
                        })
                        .catch(error => {
                            console.error('Error fetching next equipment code:', error);
                            document.getElementById('equipment_code').value = 'ERROR-000';
                        });
                    } else {
                        document.getElementById('equipment_code').value = '';
                    }
                });
            }
        });
    </script>

</body>

</html>