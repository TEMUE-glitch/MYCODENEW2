<?php
include("db_connect.php");
session_start();

// 1. Security & Session Check
if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$username = $_SESSION['username'];
$user_id = null;
$full_name = "";
$grade_section = ""; 

// 2. Fetch Logged-in Student Details
$stmt_user = $conn->prepare("SELECT id, first_name, middle_initial, last_name, position, grade_section FROM users WHERE username = ?");
$stmt_user->bind_param("s", $username);
$stmt_user->execute();
$res_user = $stmt_user->get_result();
if ($row_user = $res_user->fetch_assoc()) {
    $user_id = $row_user['id'];
    $grade_section = $row_user['grade_section']; 
    
    $mi = !empty($row_user['middle_initial']) ? ' ' . $row_user['middle_initial'] . '.' : '';
    $full_name = $row_user['first_name'] . $mi . ' ' . $row_user['last_name'];
}
$stmt_user->close();

// --- HANDLE ACTIONS ---

// A. Cancel Request Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_request_id'])) {
    $req_id = $_POST['cancel_request_id'];
    
    $stmt_cancel = $conn->prepare("DELETE FROM borrow_requests WHERE id = ? AND borrower_id = ? AND status = 'pending'");
    $stmt_cancel->bind_param("ii", $req_id, $user_id);
    
    if ($stmt_cancel->execute()) {
        $_SESSION['flash_success'] = "Request cancelled successfully.";
    } else {
        $error_msg = "Could not cancel request. It may have already been processed.";
    }
    header("Location: StudentBorrow.php");
    exit();
}

// B. Submit Request Logic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_request'])) {
    $subject = $_POST['subject'];
    $teacher = $_POST['teacher'];
    $return_date = $_POST['return_date'];
    $cart_items = json_decode($_POST['cart_items'], true);
    $date_requested = date('Y-m-d');

    if (!empty($cart_items)) {
        $conn->begin_transaction();
        try {
            $item_counts = array_count_values($cart_items);
            
            $stmt_insert = $conn->prepare("INSERT INTO borrow_requests (equipment_id, quantity_requested, borrower_id, borrower_name, subject, grade_section, subject_teacher, date_requested, expected_return_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");

            foreach ($item_counts as $equip_id => $qty) {
                $stmt_insert->bind_param("iiissssss", $equip_id, $qty, $user_id, $full_name, $subject, $grade_section, $teacher, $date_requested, $return_date);
                $stmt_insert->execute();
            }
            $conn->commit();
            
            $_SESSION['flash_success'] = "Request submitted successfully!";
            header("Location: StudentBorrow.php"); 
            exit(); 

        } catch (Exception $e) {
            $conn->rollback();
            $error_msg = "Error submitting request: " . $e->getMessage();
        }
    } else {
        $error_msg = "Your cart is empty.";
    }
}

// 4. Fetch Available Equipment & Categories
$categories = [];
$cat_res = $conn->query("SELECT * FROM categories WHERE is_archived = 0 ORDER BY category_name ASC");
while($c = $cat_res->fetch_assoc()) $categories[] = $c;

$sql_equip = "SELECT e.id, e.equipment_code, e.equipment_name, e.description, e.unit, e.material, e.image_path,
              (SELECT COUNT(*) FROM individual_equipment_items i WHERE i.equipment_id = e.id AND i.status = 'available') as available_qty
              FROM equipment e
              WHERE e.is_achieved = 0
              HAVING available_qty > 0";
$result_equip = $conn->query($sql_equip);

// 5. Fetch Borrow History
$sql_history = "SELECT br.*, e.equipment_name 
                FROM borrow_requests br
                JOIN equipment e ON br.equipment_id = e.id
                WHERE br.borrower_id = ? 
                ORDER BY br.date_requested DESC";
$stmt_hist = $conn->prepare($sql_history);
$stmt_hist->bind_param("i", $user_id);
$stmt_hist->execute();
$result_history = $stmt_hist->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Student Dashboard - Borrow Equipment</title>
    <link rel="icon" href="pictures & videos/BNHSLOGO1.ico" type="image/x-icon">
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no" />
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css" rel="stylesheet">
    <style>
        body { 
            background: linear-gradient(rgba(13, 110, 253, 0.3), rgba(13, 110, 253, 0.6)), url('pictures & videos/schoolbg.jpg') no-repeat center center fixed; 
            background-size: cover;
            background-color: #f4f6f9; 
        }

        .navbar { background: linear-gradient(135deg, rgba(13, 110, 253, 0.9), rgba(10, 88, 202, 0.9)); box-shadow: 0 2px 10px rgba(0,0,0,0.1); backdrop-filter: blur(5px); }
        .navbar-brand { font-weight: bold; font-size: 1.5rem; }
        
        /* CARD STYLING */
        .equip-card {
            position: relative;
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            background: white;
            height: 280px;
        }
        .equip-card:hover { 
            transform: translateY(-3px); 
            box-shadow: 0 6px 15px rgba(0,0,0,0.1);
            border-color: #0d6efd;
        }
        
        .equip-img-container {
            width: 100%;
            height: 180px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            padding: 10px;
            border-bottom: 1px solid #f0f0f0;
        }
        .equip-img { max-width: 100%; max-height: 100%; object-fit: contain; }
        
        .card-body-simple { padding: 12px; text-align: center; background: #fff; }
        .card-title { font-weight: bold; font-size: 0.95rem; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #333; }

        /* OVERLAY WITH ADD BUTTON */
        .equip-details-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(13, 110, 253, 0.96);
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            opacity: 0;
            transition: opacity 0.2s ease;
            padding: 20px;
            text-align: center;
            z-index: 10;
        }
        .equip-card:hover .equip-details-overlay { opacity: 1; }
        .detail-label { font-weight: bold; color: #ffeb3b; }

        /* Style for the receipt sidebar */
        .receipt-sidebar {
            position: sticky;
            top: 20px;
            z-index: 100;
        }
        .cart-item-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 12px;
            border-bottom: 1px dashed #ccc;
            font-size: 0.9rem;
        }
        .cart-item-row:last-child { border-bottom: none; }
        .qty-btn {
            background: none;
            border: 1px solid #dc3545;
            color: #dc3545;
            border-radius: 4px;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
        }
        .qty-btn:hover { background: #dc3545; color: white; }

        .search-container { background: white; padding: 15px; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 20px; }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark mb-4">
        <div class="container-fluid px-4">
            <a class="navbar-brand d-flex align-items-center" href="#">
                <img src="pictures & videos/BNHSLOGO1.png" alt="BNHS Logo" style="width: 40px; height: 40px; object-fit: contain;" class="me-2">
                <span class="fw-bold">TVL-Inventory X</span>
            </a>
            <div class="d-flex text-white align-items-center">
                <i class="fas fa-user-circle fa-lg me-2"></i>
                <div class="d-none d-md-block ms-2">
                    <div class="fw-bold"><?php echo htmlspecialchars($full_name); ?></div>
                    <small style="opacity:0.8;">Grade: <?php echo htmlspecialchars($grade_section); ?></small>
                </div>
                <a href="logout.php" class="btn btn-outline-light btn-sm ms-3">Logout</a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4 pb-5">
        
        <?php if(isset($_SESSION['flash_success'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i> <?php echo $_SESSION['flash_success']; unset($_SESSION['flash_success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if(isset($error_msg)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error_msg; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <ul class="nav nav-pills nav-fill mb-4 bg-white p-2 rounded-pill shadow-sm w-50 mx-auto" id="myTab" role="tablist">
            <li class="nav-item">
                <button class="nav-link active rounded-pill" id="borrow-tab" data-bs-toggle="tab" data-bs-target="#borrow" type="button"><i class="fas fa-tools me-2"></i>Borrow Equipment</button>
            </li>
            <li class="nav-item">
                <button class="nav-link rounded-pill" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button"><i class="fas fa-history me-2"></i>My History</button>
            </li>
        </ul>

        <div class="tab-content" id="myTabContent">
            
            <div class="tab-pane fade show active" id="borrow">
                <div class="row">
                    <div class="col-lg-8">
                        <div class="search-container">
                            <div class="row g-2">
                                <div class="col-md-8">
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                                        <input type="text" id="searchInput" class="form-control border-start-0" placeholder="Search equipment by name or code...">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <select id="categoryFilter" class="form-select">
                                        <option value="all">All Categories</option>
                                        <?php foreach($categories as $cat): ?>
                                            <option value="<?php echo htmlspecialchars($cat['category_prefix']); ?>"><?php echo htmlspecialchars($cat['category_name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3" id="equipmentGrid">
                            <?php if ($result_equip->num_rows > 0): ?>
                                <?php while ($row = $result_equip->fetch_assoc()): ?>
                                    <div class="col-md-6 col-lg-4 col-sm-6 equip-item" 
                                         data-name="<?php echo strtolower($row['equipment_name']); ?>" 
                                         data-code="<?php echo strtolower($row['equipment_code']); ?>">
                                        
                                        <div class="equip-card">
                                            <div class="equip-img-container">
                                                <?php 
                                                $imgSrc = !empty($row['image_path']) ? $row['image_path'] : 'pictures & videos/default_tool.png'; 
                                                ?>
                                                <img src="<?php echo htmlspecialchars($imgSrc); ?>" class="equip-img" alt="Tool">
                                            </div>
                                            <div class="card-body-simple">
                                                <div class="card-title text-truncate mb-1"><?php echo htmlspecialchars($row['equipment_name']); ?></div>
                                                
                                                <div class="text-success fw-bold mt-1" style="font-size: 1.15rem;">
                                                    <i class="fas fa-box me-1"></i><?php echo htmlspecialchars($row['available_qty']); ?> Available
                                                </div>

                                            </div>

                                            <div class="equip-details-overlay">
                                                <h6 class="fw-bold mb-2"><?php echo htmlspecialchars($row['equipment_name']); ?></h6>
                                                <div class="small mb-1"><span class="detail-label">Code:</span> <?php echo htmlspecialchars($row['equipment_code']); ?></div>
                                                <div class="small mb-1"><span class="detail-label">Material:</span> <?php echo htmlspecialchars($row['material']); ?></div>
                                                <div class="small mb-3"><span class="detail-label">Desc:</span> <?php echo htmlspecialchars(substr($row['description'], 0, 45)) . '...'; ?></div>
                                                
                                                <button type="button" class="btn btn-light rounded-pill px-4 fw-bold text-primary shadow-sm" 
                                                        onclick="addToCart(<?php echo $row['id']; ?>, '<?php echo addslashes($row['equipment_name']); ?>', <?php echo $row['available_qty']; ?>)">
                                                    <i class="fas fa-plus me-1"></i> Add
                                                </button>
                                            </div>
                                        </div>

                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="col-12 text-center py-5 text-muted bg-white rounded shadow-sm">
                                    <i class="fas fa-box-open fa-3x mb-3"></i><br>No equipment available at the moment.
                                </div>
                            <?php endif; ?>
                        </div>
                        <div id="noResults" class="text-center py-5 text-muted bg-white rounded shadow-sm mt-3" style="display:none;">
                            <h5>No items found matching your search.</h5>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card shadow border-0 receipt-sidebar">
                            <div class="card-header bg-primary text-white fw-bold py-3 d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-receipt me-2"></i> Request Summary</span>
                                <span class="badge bg-light text-primary rounded-pill" id="cartCountBadge">0 Items</span>
                            </div>
                            <div class="card-body bg-light">
                                <form method="POST">
                                    
                                    <div class="bg-white border rounded p-2 mb-3 shadow-sm overflow-auto" style="min-height: 150px; max-height: 250px;">
                                        <div id="cartList">
                                            <div class="text-center text-muted py-4 small">
                                                <i class="fas fa-shopping-cart fa-2x mb-2 text-light"></i><br>
                                                Hover over an item and click 'Add'.
                                            </div>
                                        </div>
                                    </div>
                                    <input type="hidden" name="cart_items" id="cartItemsInput">
                                    
                                    <div class="mb-3">
                                        <label class="form-label small text-uppercase fw-bold text-muted">Subject</label>
                                        <select name="subject" class="form-select" required>
                                            <option value="" selected disabled>Select Subject</option>
                                            <option value="Culinary">Culinary</option>
                                            <option value="Agriculture">Agriculture</option>
                                            <option value="Electronics">Electronics</option>
                                            <option value="ICT">ICT</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small text-uppercase fw-bold text-muted">Subject Teacher</label>
                                        <select name="teacher" class="form-select" required>
                                            <option value="" selected disabled>Select Teacher</option>
                                            <option value="Ofelia E. Tara">Ofelia E. Tara</option>
                                            <option value="Florence Pilotin">Florence Pilotin</option>
                                            <option value="Farrah Kate Tagorda">Farrah Kate Tagorda</option>
                                            <option value="Josen F. Puerto">Josen F. Puerto</option>
                                            <option value="Marielle Ragasa">Marielle Ragasa</option>
                                            <option value="Vilma P. Ruaro">Vilma P. Ruaro</option>
                                        </select>
                                    </div>
                                    <div class="mb-4">
                                        <label class="form-label small text-uppercase fw-bold text-muted">Expected Return Date</label>
                                        <input type="date" name="return_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                                    </div>

                                    <div class="d-grid gap-2">
                                        <button type="submit" name="submit_request" class="btn btn-primary fw-bold py-2" id="btnSubmitRequest" disabled>
                                            <i class="fas fa-paper-plane me-1"></i> Submit Request
                                        </button>
                                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="clearCart()" id="btnClearCart" style="display:none;">Clear All</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="history">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 bg-white">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="ps-4">Date</th>
                                        <th>Equipment</th>
                                        <th>Qty</th>
                                        <th>Subject</th>
                                        <th>Return Date</th>
                                        <th>Status</th>
                                        <th class="text-end pe-4">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($result_history->num_rows > 0): ?>
                                        <?php while ($hist = $result_history->fetch_assoc()): ?>
                                            <tr>
                                                <td class="ps-4"><?php echo date('M d, Y', strtotime($hist['date_requested'])); ?></td>
                                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($hist['equipment_name']); ?></td>
                                                <td><?php echo htmlspecialchars($hist['quantity_requested']); ?></td>
                                                <td><?php echo htmlspecialchars($hist['subject']); ?></td>
                                                <td><?php echo date('M d, Y', strtotime($hist['expected_return_date'])); ?></td>
                                                <td>
                                                    <?php 
                                                    $status = strtolower($hist['status']);
                                                    $badge = 'bg-secondary';
                                                    if ($status == 'pending') $badge = 'bg-warning text-dark';
                                                    if ($status == 'approved') $badge = 'bg-primary';
                                                    if ($status == 'returned') $badge = 'bg-success';
                                                    if ($status == 'rejected') $badge = 'bg-danger';
                                                    ?>
                                                    <span class="badge <?php echo $badge; ?> rounded-pill px-3"><?php echo ucfirst($status); ?></span>
                                                </td>
                                                <td class="text-end pe-4">
                                                    <?php if($status == 'pending'): ?>
                                                        <form method="POST" onsubmit="return confirm('Are you sure you want to cancel this request?');">
                                                            <input type="hidden" name="cancel_request_id" value="<?php echo $hist['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill">Cancel</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <small class="text-muted">-</small>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr><td colspan="7" class="text-center py-5 text-muted">You haven't borrowed any items yet.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        </div> 
    </div>

    <div class="modal fade" id="stockLimitModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 shadow">
          <div class="modal-body text-center p-4">
            <i class="fas fa-exclamation-circle text-warning fa-3x mb-3"></i>
            <h5 class="fw-bold text-dark mb-2">Stock Limit Reached</h5>
            <p class="text-muted small mb-4" id="stockLimitMessage">You cannot add more.</p>
            <button type="button" class="btn btn-dark btn-sm px-4 rounded-pill" data-bs-dismiss="modal">Okay</button>
          </div>
        </div>
      </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // --- CART LOGIC ---
        let cart = []; 

        function addToCart(id, name, max) {
            const currentQty = cart.filter(x => x.id === id).length;
            
            if (currentQty >= max) {
                document.getElementById('stockLimitMessage').innerText = `Only ${max} unit(s) of ${name} are available right now.`;
                var stockModal = new bootstrap.Modal(document.getElementById('stockLimitModal'));
                stockModal.show();
                return;
            }
            cart.push({ id: id, name: name });
            updateCartUI();
        }

        // NEW: Function to decrement/remove an item
        function decrementCart(id) {
            const index = cart.findIndex(item => item.id === id);
            if (index > -1) {
                cart.splice(index, 1); 
                updateCartUI();
            }
        }

        function clearCart() {
            cart = [];
            updateCartUI();
        }

        function updateCartUI() {
            const cartList = document.getElementById('cartList');
            const cartInput = document.getElementById('cartItemsInput');
            const submitBtn = document.getElementById('btnSubmitRequest');
            const clearBtn = document.getElementById('btnClearCart');
            const cartCountBadge = document.getElementById('cartCountBadge');

            cartCountBadge.innerText = cart.length + " Items";
            
            if (cart.length === 0) {
                cartList.innerHTML = `
                    <div class="text-center text-muted py-4 small">
                        <i class="fas fa-shopping-cart fa-2x mb-2" style="color:#dee2e6;"></i><br>
                        Hover over an item and click 'Add'.
                    </div>`;
                submitBtn.disabled = true;
                clearBtn.style.display = 'none';
            } else {
                cartList.innerHTML = '';
                submitBtn.disabled = false;
                clearBtn.style.display = 'block';
                
                // Count occurrences
                const counts = {};
                const names = {};
                cart.forEach(item => { 
                    counts[item.id] = (counts[item.id] || 0) + 1; 
                    names[item.id] = item.name;
                });

                // Render list with minus buttons
                Object.keys(counts).forEach(id => {
                    cartList.innerHTML += `
                        <div class="cart-item-row">
                            <div class="text-truncate pe-2" style="max-width: 180px;">
                                <span class="fw-bold text-dark">${names[id]}</span>
                            </div>
                            <div class="d-flex align-items-center">
                                <span class="badge bg-primary rounded-pill me-2">x${counts[id]}</span>
                                <button type="button" class="qty-btn" onclick="decrementCart(${id})" title="Remove one">
                                    <i class="fas fa-minus"></i>
                                </button>
                            </div>
                        </div>
                    `;
                });
            }
            
            // Send IDs to PHP
            const idsOnly = cart.map(item => item.id);
            cartInput.value = JSON.stringify(idsOnly);
        }

        // --- SEARCH & FILTER LOGIC (Client-Side) ---
        const searchInput = document.getElementById('searchInput');
        const categoryFilter = document.getElementById('categoryFilter');
        const items = document.querySelectorAll('.equip-item');
        const noResults = document.getElementById('noResults');

        function filterItems() {
            const term = searchInput.value.toLowerCase();
            const cat = categoryFilter.value.toLowerCase(); 
            let visibleCount = 0;

            items.forEach(item => {
                const name = item.dataset.name;
                const code = item.dataset.code;
                const matchesSearch = name.includes(term) || code.includes(term);
                const matchesCategory = (cat === 'all') || code.startsWith(cat + '-');

                if (matchesSearch && matchesCategory) {
                    item.style.display = 'block';
                    visibleCount++;
                } else {
                    item.style.display = 'none';
                }
            });

            noResults.style.display = visibleCount === 0 ? 'block' : 'none';
        }

        searchInput.addEventListener('keyup', filterItems);
        categoryFilter.addEventListener('change', filterItems);

    </script>
</body>
</html>