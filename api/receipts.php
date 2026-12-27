<?php
declare(strict_types=1);
require __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/csrf.php';
header('Content-Type: application/json');

$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
require_authenticated();
verify_csrf_token();

try {
    if ($method === 'POST') {
        $data = json_input();
        // Expected payload: { invoice_number, customer_name, customer_phone, customer_address, company_name, company_location, items: [{product_id, quantity, unit_price}] }
        $invoice_number = trim((string)($data['invoice_number'] ?? ''));
        $customer_name = trim((string)($data['customer_name'] ?? ''));
        $customer_phone = trim((string)($data['customer_phone'] ?? ''));
        $customer_address = trim((string)($data['customer_address'] ?? ''));
        $payment_method = trim((string)($data['payment_method'] ?? 'cash'));
        $payment_reference = trim((string)($data['payment_reference'] ?? ''));
        $dealer_name = trim((string)($data['dealer_name'] ?? ''));
        $company_name = trim((string)($data['company_name'] ?? ''));
        $company_location = trim((string)($data['company_location'] ?? ''));
        $items = $data['items'] ?? [];

        // Receipt date â€” admins may backdate, everyone is blocked from future dates
        $submittedDate = trim((string)($data['receipt_date'] ?? ''));
        $submittedDatetime = trim((string)($data['receipt_datetime'] ?? ''));
        $today = date('Y-m-d');
        $userRole = $_SESSION['role'] ?? 'user';

        if ($submittedDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $submittedDate)) {
            if ($submittedDate > $today) {
                http_response_code(400);
                echo json_encode(['error' => 'Receipt date cannot be in the future']);
                exit;
            }
            if ($submittedDate < $today && $userRole !== 'admin') {
                http_response_code(403);
                echo json_encode(['error' => 'Only administrators can backdate receipts']);
                exit;
            }
            // Use submitted date at start of that day (midnight)
            $created_at = $submittedDate . ' 00:00:00';
        } elseif ($submittedDatetime !== '' && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $submittedDatetime)) {
            // Full local datetime sent by client — use directly
            $created_at = $submittedDatetime;
        } else {
            $created_at = null; // use DB default (CURRENT_TIMESTAMP)
        }
        if ($invoice_number === '' || !is_array($items) || count($items) === 0) {
            http_response_code(400);
            echo json_encode(['error' => 'invoice_number and items are required']);
            exit;
        }

        // Calculate totals and validate stock
        $subtotal = 0.0;
        $totalCost = 0.0;
        $discount = (float)($data['discount'] ?? 0);
        
        foreach ($items as $idx => $it) {
            $pid = (int)($it['product_id'] ?? 0);
            $qty = (int)($it['quantity'] ?? 0);
            $price = (float)($it['unit_price'] ?? 0);
            $unitId = isset($it['unit_id']) ? (int)$it['unit_id'] : null;
            
            if ($pid <= 0 || $qty <= 0) {
                http_response_code(400);
                echo json_encode(['error' => "Invalid item at index {$idx}"]); exit;
            }
            $subtotal += $qty * $price;
            
            // Get unit cost price for profit calculation
            // Fallback: when no unit_id is provided (e.g. mobile cashier page),
            // use the product's base unit cost so profit is not overstated.
            $costPrice = 0.0;
            if ($unitId) {
                $costStmt = $pdo->prepare('SELECT cost_price FROM product_units WHERE id = ?');
                $costStmt->execute([$unitId]);
                $costPrice = (float)($costStmt->fetchColumn() ?? 0);
            } else {
                $baseCostStmt = $pdo->prepare('SELECT cost_price FROM product_units WHERE product_id = ? AND is_base_unit = 1');
                $baseCostStmt->execute([$pid]);
                $costPrice = (float)($baseCostStmt->fetchColumn() ?? 0);
                // Remember the resolved unit for the insert loop below
                $it['unit_id'] = null; // resolved again at insert time
            }
            $totalCost += $qty * $costPrice;
            
            // Check available stock
            $st = $pdo->prepare('SELECT quantity FROM stock WHERE product_id = ?');
            $st->execute([$pid]);
            $available = (int)($st->fetchColumn() ?? 0);
            if ($available < $qty) {
                http_response_code(409);
                echo json_encode(['error' => 'Insufficient stock', 'product_id' => $pid, 'available' => $available, 'requested' => $qty]);
                exit;
            }
            
            // Check if product has expiry and all stock is expired
            $expiryCheck = $pdo->prepare('SELECT has_expiry FROM products WHERE id = ?');
            $expiryCheck->execute([$pid]);
            $hasExpiry = (int)($expiryCheck->fetchColumn() ?? 0);
            
            if ($hasExpiry === 1) {
                // Check if there are ANY batches for this product
                $batchCountStmt = $pdo->prepare('SELECT COUNT(*) FROM stock_batches WHERE product_id = ?');
                $batchCountStmt->execute([$pid]);
                $batchCount = (int)$batchCountStmt->fetchColumn();
                
                // Only block if there are batches AND all are expired
                // If no batches exist, allow the sale (stock was added without batch tracking)
                if ($batchCount > 0) {
                    // Check if there is any non-expired stock with quantity
                    $validStockStmt = $pdo->prepare('
                        SELECT COALESCE(SUM(quantity), 0) 
                        FROM stock_batches 
                        WHERE product_id = ? 
                        AND julianday(expiry_date) >= julianday("now")
                        AND quantity > 0
                    ');
                    $validStockStmt->execute([$pid]);
                    $validStock = (int)$validStockStmt->fetchColumn();
                    
                    if ($validStock <= 0) {
                        http_response_code(409);
                        $productNameStmt = $pdo->prepare('SELECT name FROM products WHERE id = ?');
                        $productNameStmt->execute([$pid]);
                        $productName = $productNameStmt->fetchColumn();
                        echo json_encode([
                            'error' => 'expired_stock',
                            'message' => "Cannot sell \"{$productName}\" - all stock has expired. Please remove expired batches first."
                        ]);
                        exit;
                    }
                    
                    // Check if requested quantity exceeds valid (non-expired) stock
                    if ($validStock < $qty) {
                        http_response_code(409);
                        $productNameStmt = $pdo->prepare('SELECT name FROM products WHERE id = ?');
                        $productNameStmt->execute([$pid]);
                        $productName = $productNameStmt->fetchColumn();
                        echo json_encode([
                            'error' => 'insufficient_valid_stock',
                            'message' => "Only {$validStock} non-expired units available for \"{$productName}\". Requested: {$qty}"
                        ]);
                        exit;
                    }
                }
            }
        }
        // Apply discount to total
        $total = max(0, $subtotal - $discount);
        $totalProfit = $total - $totalCost;
        $profitMargin = $total > 0 ? ($totalProfit / $total) * 100 : 0;

        try {
            $pdo->beginTransaction();
            // Create receipt
            $cash_received = isset($data['cash_received']) ? (float)$data['cash_received'] : $total;
            $change_given = isset($data['change_given']) ? (float)$data['change_given'] : 0;
            
            // Build columns/values â€” conditionally include created_at for backdated receipts
            if ($created_at !== null) {
                $insR = $pdo->prepare('INSERT INTO receipts (invoice_number, customer_name, customer_phone, customer_address, dealer_name, company_name, company_location, subtotal, discount, total, total_cost, total_profit, profit_margin, cash_received, change_given, payment_method, payment_reference, created_by, created_by_username, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $insR->execute([$invoice_number, $customer_name, $customer_phone, $customer_address, $dealer_name, $company_name, $company_location, $subtotal, $discount, $total, $totalCost, $totalProfit, $profitMargin, $cash_received, $change_given, $payment_method, $payment_reference, $_SESSION['user_id'], $_SESSION['username'], $created_at]);
            } else {
                $insR = $pdo->prepare('INSERT INTO receipts (invoice_number, customer_name, customer_phone, customer_address, dealer_name, company_name, company_location, subtotal, discount, total, total_cost, total_profit, profit_margin, cash_received, change_given, payment_method, payment_reference, created_by, created_by_username) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $insR->execute([$invoice_number, $customer_name, $customer_phone, $customer_address, $dealer_name, $company_name, $company_location, $subtotal, $discount, $total, $totalCost, $totalProfit, $profitMargin, $cash_received, $change_given, $payment_method, $payment_reference, $_SESSION['user_id'], $_SESSION['username']]);
            }
            $rid = (int)$pdo->lastInsertId();

            // Insert items and deduct stock using FIFO for products with expiry
            $insI = $pdo->prepare('INSERT INTO receipt_items (receipt_id, product_id, product_name, quantity, unit_price, total_price, cost_price, profit, batch_id, expiry_date, unit_id, unit_name, unit_abbreviation, quantity_in_base_unit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $updS = $pdo->prepare('UPDATE stock SET quantity = quantity - ? WHERE product_id = ?');
            $getStock = $pdo->prepare('SELECT quantity FROM stock WHERE product_id = ?');
            // Build prepared statements â€” conditionally include created_at for backdated receipts
            if ($created_at !== null) {
                $recordMovement = $pdo->prepare('INSERT INTO stock_movements (product_id, movement_type, quantity, quantity_before, quantity_after, reference_type, reference_id, notes, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            } else {
                $recordMovement = $pdo->prepare('INSERT INTO stock_movements (product_id, movement_type, quantity, quantity_before, quantity_after, reference_type, reference_id, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            }
            $getProductInfo = $pdo->prepare('SELECT name, has_expiry FROM products WHERE id = ?');
            $getBatches = $pdo->prepare('SELECT id, batch_number, expiry_date, quantity FROM stock_batches WHERE product_id = ? AND quantity > 0 ORDER BY expiry_date ASC');
            $updateBatch = $pdo->prepare('UPDATE stock_batches SET quantity = quantity - ? WHERE id = ?');
            $getUnit = $pdo->prepare('SELECT unit_name, unit_abbreviation, conversion_factor, cost_price FROM product_units WHERE id = ?');
            
            // Calculate discount ratio for proportional profit adjustment in analytics
            $discountRatio = $subtotal > 0 ? ($discount / $subtotal) : 0;
            
            foreach ($items as $it) {
                $pid = (int)$it['product_id'];
                $qty = (int)$it['quantity'];
                $price = (float)$it['unit_price'];
                $unitId = isset($it['unit_id']) ? (int)$it['unit_id'] : null;
                
                // Get current stock quantity before deduction
                $getStock->execute([$pid]);
                $quantityBefore = (int)($getStock->fetchColumn() ?? 0);
                
                // Get product info
                $getProductInfo->execute([$pid]);
                $productInfo = $getProductInfo->fetch();
                $productName = $productInfo['name'];
                $hasExpiry = (int)$productInfo['has_expiry'];
                
                // Get unit info and cost price
                $unitName = null;
                $unitAbbr = null;
                $costPrice = 0.0;
                $quantityInBaseUnit = $qty;
                
                // Fallback: no unit_id (e.g. mobile cashier) â€” resolve the
                // product's base unit so cost/profit and unit data are stored.
                if (!$unitId) {
                    $getBaseUnit = $pdo->prepare('SELECT id, unit_name, unit_abbreviation, conversion_factor, cost_price FROM product_units WHERE product_id = ? AND is_base_unit = 1');
                    $getBaseUnit->execute([$pid]);
                    $baseUnit = $getBaseUnit->fetch();
                    if ($baseUnit) {
                        $unitId    = (int)$baseUnit['id'];
                        $unitName  = $baseUnit['unit_name'];
                        $unitAbbr  = $baseUnit['unit_abbreviation'];
                        $costPrice = (float)($baseUnit['cost_price'] ?? 0);
                        $quantityInBaseUnit = $qty * (float)$baseUnit['conversion_factor'];
                    }
                }
                
                if ($unitId && !$unitName) {
                    $getUnit->execute([$unitId]);
                    $unitInfo = $getUnit->fetch();
                    if ($unitInfo) {
                        $unitName = $unitInfo['unit_name'];
                        $unitAbbr = $unitInfo['unit_abbreviation'];
                        $conversionFactor = (float)$unitInfo['conversion_factor'];
                        $costPrice = (float)($unitInfo['cost_price'] ?? 0);
                        $quantityInBaseUnit = $qty * $conversionFactor;
                    }
                }
                
                // Store original item price (discount is at receipt level, not item level)
                $itemTotal = $price * $qty;
                
                // Adjust profit by deducting this item's proportional share of the discount
                $itemCost = $costPrice * $qty;
                $itemGrossProfit = $itemTotal - $itemCost;
                $itemDiscountShare = $subtotal > 0 ? ($itemTotal / $subtotal) * $discount : 0;
                $itemProfit = $itemGrossProfit - $itemDiscountShare;
                
                // Handle products with expiry using FIFO
                if ($hasExpiry) {
                    $getBatches->execute([$pid]);
                    $batches = $getBatches->fetchAll();
                    
                    if (empty($batches)) {
                        throw new Exception("Product '{$productName}' has expiry tracking but no batches available");
                    }
                    
                    $remainingQty = $quantityInBaseUnit;
                    
                    // Deduct from batches in FIFO order (oldest expiry first)
                    foreach ($batches as $batch) {
                        if ($remainingQty <= 0) break;
                        
                        $batchId = (int)$batch['id'];
                        $batchQty = (int)$batch['quantity'];
                        $expiryDate = $batch['expiry_date'];
                        
                        // Calculate how much to take from this batch
                        $qtyFromBatch = min($remainingQty, $batchQty);
                        
                        // Insert receipt item with batch info and discounted profit
                        $insI->execute([$rid, $pid, $productName, $qty, $price, $qty * $price, $costPrice, $itemProfit, $batchId, $expiryDate, $unitId, $unitName, $unitAbbr, $quantityInBaseUnit]);
                        
                        // Deduct from batch
                        $updateBatch->execute([$qtyFromBatch, $batchId]);
                        
                        // Auto-delete batch if quantity reaches 0
                        $newBatchQty = $batchQty - $qtyFromBatch;
                        if ($newBatchQty <= 0) {
                            $deleteBatch = $pdo->prepare('DELETE FROM stock_batches WHERE id = ?');
                            $deleteBatch->execute([$batchId]);
                        }
                        
                        $remainingQty -= $qtyFromBatch;
                    }
                    
                    if ($remainingQty > 0) {
                        throw new Exception("Insufficient batch quantity for product '{$productName}'. Needed {$quantityInBaseUnit} (base units), available in batches: " . ($quantityInBaseUnit - $remainingQty));
                    }
                } else {
                    // Products without expiry - store original price, profit adjusted for discount
                    $insI->execute([$rid, $pid, $productName, $qty, $price, $qty * $price, $costPrice, $itemProfit, null, null, $unitId, $unitName, $unitAbbr, $quantityInBaseUnit]);
                }
                
                // Update total stock quantity (always in base units)
                $updS->execute([$quantityInBaseUnit, $pid]);
                
                // Get quantity after deduction
                $quantityAfter = $quantityBefore - $quantityInBaseUnit;
                
                // Record stock movement (with backdated created_at if applicable)
                $movementParams = [
                    $pid,
                    'deduction',
                    $quantityInBaseUnit,
                    $quantityBefore,
                    $quantityAfter,
                    'receipt',
                    $rid,
                    "Sold via receipt #{$invoice_number}",
                    $_SESSION['user_id']
                ];
                if ($created_at !== null) {
                    $movementParams[] = $created_at;
                }
                $recordMovement->execute($movementParams);
            }

            $pdo->commit();
            echo json_encode(['id' => $rid, 'receipt_id' => $rid]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            http_response_code(500);
            // Add more detailed error for debugging
            error_log("Receipt creation error: " . $e->getMessage());
            echo json_encode(['error' => 'Failed to create receipt: ' . $e->getMessage()]);
        }
        exit;
    }

    if ($method === 'GET') {
        // Check if requesting a specific receipt by ID
        $receiptId = (int)($_GET['id'] ?? 0);
        
        if ($receiptId > 0) {
            // Get specific receipt with items
            $stmt = $pdo->prepare('SELECT * FROM receipts WHERE id = ?');
            $stmt->execute([$receiptId]);
            $receipt = $stmt->fetch();
            
            if (!$receipt) {
                http_response_code(404);
                echo json_encode(['error' => 'Receipt not found']);
                exit;
            }
            
            // Get receipt items with product names (handle deleted products)
            $itemsStmt = $pdo->prepare('
                SELECT ri.*, 
                       COALESCE(ri.product_name, p.name, "Deleted Product") as product_name,
                       COALESCE(p.sku, "N/A") as sku 
                FROM receipt_items ri 
                LEFT JOIN products p ON ri.product_id = p.id 
                WHERE ri.receipt_id = ?
            ');
            $itemsStmt->execute([$receiptId]);
            $receipt['items'] = $itemsStmt->fetchAll();
            
            echo json_encode($receipt);
            exit;
        }
        
        // List receipts with optional filters
        $searchQuery = $_GET['q'] ?? '';
        $filterType = $_GET['filter_type'] ?? 'all'; // all, product, customer, creator, date
        $startDate = $_GET['start_date'] ?? '';
        $endDate = $_GET['end_date'] ?? '';
        
        // Filter receipts based on user role
        $userRole = $_SESSION['role'] ?? 'user';
        $userId = $_SESSION['user_id'];
        
        // Build query with product names
        $baseQuery = '
            SELECT DISTINCT r.*,
                   GROUP_CONCAT(COALESCE(ri.product_name, p.name, "Deleted Product"), ", ") as products
            FROM receipts r
            LEFT JOIN receipt_items ri ON r.id = ri.receipt_id
            LEFT JOIN products p ON ri.product_id = p.id
        ';
        
        $conditions = [];
        $params = [];
        
        // Role-based filtering
        if ($userRole !== 'admin') {
            $conditions[] = 'r.created_by = ?';
            $params[] = $userId;
        }
        
        // Search filtering
        if ($searchQuery !== '') {
            switch ($filterType) {
                case 'product':
                    $conditions[] = '(COALESCE(ri.product_name, p.name, "") LIKE ? OR p.sku LIKE ?)';
                    $params[] = '%' . $searchQuery . '%';
                    $params[] = '%' . $searchQuery . '%';
                    break;
                case 'customer':
                    $conditions[] = 'r.customer_name LIKE ?';
                    $params[] = '%' . $searchQuery . '%';
                    break;
                case 'creator':
                    $conditions[] = 'r.created_by_username LIKE ?';
                    $params[] = '%' . $searchQuery . '%';
                    break;
                case 'invoice':
                    $conditions[] = 'r.invoice_number LIKE ?';
                    $params[] = '%' . $searchQuery . '%';
                    break;
                default: // 'all'
                    $conditions[] = '(r.invoice_number LIKE ? OR r.customer_name LIKE ? OR r.created_by_username LIKE ? OR COALESCE(ri.product_name, p.name, "") LIKE ?)';
                    $params[] = '%' . $searchQuery . '%';
                    $params[] = '%' . $searchQuery . '%';
                    $params[] = '%' . $searchQuery . '%';
                    $params[] = '%' . $searchQuery . '%';
            }
        }
        
        // Date range filtering
        if ($startDate !== '') {
            $conditions[] = 'DATE(r.created_at) >= ?';
            $params[] = $startDate;
        }
        if ($endDate !== '') {
            $conditions[] = 'DATE(r.created_at) <= ?';
            $params[] = $endDate;
        }
        
        // Combine conditions
        if (!empty($conditions)) {
            $baseQuery .= ' WHERE ' . implode(' AND ', $conditions);
        }
        
        $baseQuery .= ' GROUP BY r.id ORDER BY r.id DESC LIMIT 500';
        
        $stmt = $pdo->prepare($baseQuery);
        $stmt->execute($params);
        $receipts = $stmt->fetchAll();
        
        echo json_encode(['items' => $receipts]);
        exit;
    }

    if ($method === 'DELETE') {
        // Only admins can delete receipts
        if (($_SESSION['role'] ?? '') !== 'admin') {
            http_response_code(403);
            echo json_encode(['error' => 'Only administrators can delete receipts']);
            exit;
        }
        
        $receiptId = (int)($_GET['id'] ?? 0);
        if ($receiptId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Receipt ID is required']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();

            // â”€â”€ Get the receipt details before deleting â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            $receiptStmt = $pdo->prepare('SELECT invoice_number, customer_name FROM receipts WHERE id = ?');
            $receiptStmt->execute([$receiptId]);
            $receiptRow = $receiptStmt->fetch();
            $invoiceNumber = $receiptRow['invoice_number'] ?? null;
            $customerName  = trim((string)($receiptRow['customer_name'] ?? ''));

            // â”€â”€ 1. Find and delete any linked credit sale(s) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            // Match by receipt_id first (direct link), then fall back to
            // invoice_number (in case receipt_id was not stored on the credit sale).
            $csStmt = $pdo->prepare('SELECT id, customer_id FROM credit_sales WHERE receipt_id = ?');
            $csStmt->execute([$receiptId]);
            $creditSale = $csStmt->fetch();

            if (!$creditSale && $invoiceNumber) {
                // Fallback: match by invoice number
                $csStmt2 = $pdo->prepare('SELECT id, customer_id FROM credit_sales WHERE invoice_number = ?');
                $csStmt2->execute([$invoiceNumber]);
                $creditSale = $csStmt2->fetch();
            }

            if ($creditSale) {
                // Delete the credit sale â€” payments cascade automatically via FK
                $pdo->prepare('DELETE FROM credit_sales WHERE id = ?')->execute([$creditSale['id']]);
            }

            // â”€â”€ 2. Restore stock for each item â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            $items = $pdo->prepare('SELECT product_id, quantity_in_base_unit, quantity FROM receipt_items WHERE receipt_id = ?');
            $items->execute([$receiptId]);
            $receiptItems = $items->fetchAll();

            foreach ($receiptItems as $item) {
                $pid = (int)$item['product_id'];
                $qty = (float)($item['quantity_in_base_unit'] ?? $item['quantity']);
                if ($pid <= 0 || $qty <= 0) continue;

                $beforeStmt = $pdo->prepare('SELECT quantity FROM stock WHERE product_id = ?');
                $beforeStmt->execute([$pid]);
                $qtyBefore = (int)($beforeStmt->fetchColumn() ?? 0);
                $qtyAfter  = $qtyBefore + $qty;

                $pdo->prepare('UPDATE stock SET quantity = quantity + ? WHERE product_id = ?')->execute([$qty, $pid]);

                $pdo->prepare('INSERT INTO stock_movements (product_id, movement_type, quantity, quantity_before, quantity_after, reference_type, reference_id, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$pid, 'receipt_delete_restore', $qty, $qtyBefore, $qtyAfter, 'receipt_delete', $receiptId,
                                'Stock restored from deleted receipt', $_SESSION['user_id']]);
            }

            // â”€â”€ 3. Delete stock movements linked to this receipt â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            $pdo->prepare('DELETE FROM stock_movements WHERE reference_type = "receipt" AND reference_id = ?')->execute([$receiptId]);

            // â”€â”€ 4. Delete receipt items and the receipt itself â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
            $pdo->prepare('DELETE FROM receipt_items WHERE receipt_id = ?')->execute([$receiptId]);
            $stmt = $pdo->prepare('DELETE FROM receipts WHERE id = ?');
            $stmt->execute([$receiptId]);

            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['error' => 'Receipt not found']);
                exit;
            }

            // â”€â”€ 5. Clean up the customer if they have no remaining history â”€â”€â”€
            // The customer may have been auto-created for any payment method,
            // so we always check â€” not just for credit sales.
            // We use customer_name from the receipt because receipts store it
            // as a plain string (there's no receipt.customer_id FK).
            $deletedCustomerId = $creditSale['customer_id'] ?? null;

            if ($customerName && $customerName !== '' && $customerName !== 'Walk-in Customer') {
                // Find the customer record matching this name
                if (!$deletedCustomerId) {
                    $findCust = $pdo->prepare('SELECT id FROM customers WHERE LOWER(name) = LOWER(?)');
                    $findCust->execute([$customerName]);
                    $deletedCustomerId = $findCust->fetchColumn() ?: null;
                }

                if ($deletedCustomerId) {
                    // Only delete if no remaining receipts AND no remaining credit sales
                    $remainingReceipts = $pdo->prepare('SELECT COUNT(*) FROM receipts WHERE customer_name = ?');
                    $remainingReceipts->execute([$customerName]);
                    $receiptCount = (int)$remainingReceipts->fetchColumn();

                    $remainingDebts = $pdo->prepare('SELECT COUNT(*) FROM credit_sales WHERE customer_id = ? AND status != "paid"');
                    $remainingDebts->execute([$deletedCustomerId]);
                    $debtCount = (int)$remainingDebts->fetchColumn();

                    if ($receiptCount === 0 && $debtCount === 0) {
                        // Safe to remove â€” no history left
                        $pdo->prepare('DELETE FROM customers WHERE id = ?')->execute([$deletedCustomerId]);
                    }
                }
            }

            $pdo->commit();
            echo json_encode(['deleted' => true, 'message' => 'Receipt deleted, stock restored, credit sale cleared.']);
        } catch (Throwable $e) {
            $pdo->rollBack();
            http_response_code(500);
            echo json_encode(['error' => 'Failed to delete receipt: ' . $e->getMessage()]);
        }
        exit;
    }

    if ($method === 'PUT') {
        $data = json_input();
        $receiptId = (int)($data['id'] ?? 0);
        $newItems  = $data['new_items'] ?? [];

        if ($receiptId <= 0 || !is_array($newItems) || count($newItems) === 0) {
            http_response_code(400);
            echo json_encode(['error' => 'id and new_items are required']);
            exit;
        }

        // Fetch the receipt and enforce ownership for non-admin users
        $rStmt = $pdo->prepare('SELECT * FROM receipts WHERE id = ?');
        $rStmt->execute([$receiptId]);
        $receipt = $rStmt->fetch();
        if (!$receipt) {
            http_response_code(404);
            echo json_encode(['error' => 'Receipt not found']);
            exit;
        }

        $userRole = $_SESSION['role'] ?? 'user';
        if ($userRole !== 'admin' && (int)$receipt['created_by'] !== (int)$_SESSION['user_id']) {
            http_response_code(403);
            echo json_encode(['error' => 'You can only edit your own receipts']);
            exit;
        }

        // Validate and prepare each new item
        $getProductInfo2  = $pdo->prepare('SELECT name, has_expiry FROM products WHERE id = ?');
        $getUnit2         = $pdo->prepare('SELECT unit_name, unit_abbreviation, conversion_factor, cost_price FROM product_units WHERE id = ?');
        $getBaseUnit2     = $pdo->prepare('SELECT id, unit_name, unit_abbreviation, conversion_factor, cost_price FROM product_units WHERE product_id = ? AND is_base_unit = 1');
        $getStock2        = $pdo->prepare('SELECT quantity FROM stock WHERE product_id = ?');
        $getBatches2      = $pdo->prepare('SELECT id, batch_number, expiry_date, quantity FROM stock_batches WHERE product_id = ? AND quantity > 0 ORDER BY expiry_date ASC');

        $preparedItems = [];
        foreach ($newItems as $idx => $it) {
            $pid    = (int)($it['product_id'] ?? 0);
            $qty    = (int)($it['quantity']   ?? 0);
            $price  = (float)($it['unit_price'] ?? 0);
            $unitId = isset($it['unit_id']) && $it['unit_id'] > 0 ? (int)$it['unit_id'] : null;

            if ($pid <= 0 || $qty <= 0) {
                http_response_code(400);
                echo json_encode(['error' => "Invalid item at index {$idx}"]);
                exit;
            }

            $getProductInfo2->execute([$pid]);
            $productInfo = $getProductInfo2->fetch();
            if (!$productInfo) {
                http_response_code(400);
                echo json_encode(['error' => "Product not found at index {$idx}"]);
                exit;
            }
            $productName = $productInfo['name'];
            $hasExpiry   = (int)$productInfo['has_expiry'];

            $unitName  = null;
            $unitAbbr  = null;
            $costPrice = 0.0;
            $quantityInBaseUnit = $qty;

            if (!$unitId) {
                $getBaseUnit2->execute([$pid]);
                $baseUnit = $getBaseUnit2->fetch();
                if ($baseUnit) {
                    $unitId             = (int)$baseUnit['id'];
                    $unitName           = $baseUnit['unit_name'];
                    $unitAbbr           = $baseUnit['unit_abbreviation'];
                    $costPrice          = (float)($baseUnit['cost_price'] ?? 0);
                    $quantityInBaseUnit = $qty * (float)$baseUnit['conversion_factor'];
                }
            } else {
                $getUnit2->execute([$unitId]);
                $unitInfo = $getUnit2->fetch();
                if ($unitInfo) {
                    $unitName           = $unitInfo['unit_name'];
                    $unitAbbr           = $unitInfo['unit_abbreviation'];
                    $costPrice          = (float)($unitInfo['cost_price'] ?? 0);
                    $quantityInBaseUnit = $qty * (float)$unitInfo['conversion_factor'];
                }
            }

            // Stock availability check
            $getStock2->execute([$pid]);
            $available = (float)($getStock2->fetchColumn() ?? 0);
            if ($available < $quantityInBaseUnit) {
                http_response_code(400);
                echo json_encode(['error' => "Insufficient stock for \"{$productName}\"", 'product_id' => $pid, 'available' => $available, 'requested' => $quantityInBaseUnit]);
                exit;
            }

            // Expiry batch check
            if ($hasExpiry) {
                $getBatches2->execute([$pid]);
                $batches2 = $getBatches2->fetchAll();
                $batchTotal = array_sum(array_column($batches2, 'quantity'));
                if (!empty($batches2) && $batchTotal < $quantityInBaseUnit) {
                    http_response_code(400);
                    echo json_encode(['error' => "Insufficient non-expired stock for \"{$productName}\""]);
                    exit;
                }
            }

            $preparedItems[] = compact('pid','qty','price','unitId','productName','hasExpiry','unitName','unitAbbr','costPrice','quantityInBaseUnit');
        }

        try {
            $pdo->beginTransaction();

            $insI2       = $pdo->prepare('INSERT INTO receipt_items (receipt_id, product_id, product_name, quantity, unit_price, total_price, cost_price, profit, batch_id, expiry_date, unit_id, unit_name, unit_abbreviation, quantity_in_base_unit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $updS2       = $pdo->prepare('UPDATE stock SET quantity = quantity - ? WHERE product_id = ?');
            $getStockB2  = $pdo->prepare('SELECT quantity FROM stock WHERE product_id = ?');
            $updBatch2   = $pdo->prepare('UPDATE stock_batches SET quantity = quantity - ? WHERE id = ?');
            $delBatch2   = $pdo->prepare('DELETE FROM stock_batches WHERE id = ?');
            $getBatch2F  = $pdo->prepare('SELECT id, expiry_date, quantity FROM stock_batches WHERE product_id = ? AND quantity > 0 ORDER BY expiry_date ASC');
            $recMov2     = $pdo->prepare('INSERT INTO stock_movements (product_id, movement_type, quantity, quantity_before, quantity_after, reference_type, reference_id, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');

            foreach ($preparedItems as $it2) {
                $pid2   = $it2['pid'];
                $qty2   = $it2['qty'];
                $price2 = $it2['price'];

                $getStockB2->execute([$pid2]);
                $qtyBefore2 = (float)($getStockB2->fetchColumn() ?? 0);

                $itemTotal2  = $price2 * $qty2;
                $itemCost2   = $it2['costPrice'] * $qty2;
                $itemProfit2 = $itemTotal2 - $itemCost2;
                $qib2        = $it2['quantityInBaseUnit'];

                if ($it2['hasExpiry']) {
                    $getBatch2F->execute([$pid2]);
                    $batches3   = $getBatch2F->fetchAll();
                    $remaining3 = $qib2;
                    $firstBatchId   = null;
                    $firstExpiry    = null;

                    foreach ($batches3 as $b3) {
                        if ($remaining3 <= 0) break;
                        $bid3  = (int)$b3['id'];
                        $bqty3 = (float)$b3['quantity'];
                        $exp3  = $b3['expiry_date'];
                        if ($firstBatchId === null) { $firstBatchId = $bid3; $firstExpiry = $exp3; }
                        $take3 = min($remaining3, $bqty3);
                        $updBatch2->execute([$take3, $bid3]);
                        if ($bqty3 - $take3 <= 0) { $delBatch2->execute([$bid3]); }
                        $remaining3 -= $take3;
                    }

                    $insI2->execute([$receiptId, $pid2, $it2['productName'], $qty2, $price2, $itemTotal2, $it2['costPrice'], $itemProfit2, $firstBatchId, $firstExpiry, $it2['unitId'], $it2['unitName'], $it2['unitAbbr'], $qib2]);
                } else {
                    $insI2->execute([$receiptId, $pid2, $it2['productName'], $qty2, $price2, $itemTotal2, $it2['costPrice'], $itemProfit2, null, null, $it2['unitId'], $it2['unitName'], $it2['unitAbbr'], $qib2]);
                }

                $updS2->execute([$qib2, $pid2]);
                $qtyAfter2 = $qtyBefore2 - $qib2;
                $recMov2->execute([$pid2, 'receipt_edit_addition', $qib2, $qtyBefore2, $qtyAfter2, 'receipt', $receiptId, "Added to receipt #{$receipt['invoice_number']} via edit", $_SESSION['user_id']]);
            }

            // Recalculate receipt totals
            $totStmt = $pdo->prepare('SELECT SUM(total_price) as sub, SUM(cost_price * quantity) as tc FROM receipt_items WHERE receipt_id = ?');
            $totStmt->execute([$receiptId]);
            $totRow  = $totStmt->fetch();
            $newSub  = (float)($totRow['sub'] ?? 0);
            $newCost = (float)($totRow['tc']  ?? 0);
            $disc    = (float)$receipt['discount'];
            $newTotal   = max(0, $newSub - $disc);
            $newProfit  = $newTotal - $newCost;
            $newMargin  = $newSub > 0 ? ($newProfit / $newSub) * 100 : 0;

            $pdo->prepare('UPDATE receipts SET subtotal=?, total=?, total_cost=?, total_profit=?, profit_margin=? WHERE id=?')
                ->execute([$newSub, $newTotal, $newCost, $newProfit, $newMargin, $receiptId]);

            $pdo->commit();

            // Return the full updated receipt
            $rOut = $pdo->prepare('SELECT * FROM receipts WHERE id = ?');
            $rOut->execute([$receiptId]);
            $updatedReceipt = $rOut->fetch();
            $iOut = $pdo->prepare('SELECT ri.*, COALESCE(ri.product_name, p.name, "Deleted Product") as product_name, COALESCE(p.sku, "N/A") as sku FROM receipt_items ri LEFT JOIN products p ON ri.product_id = p.id WHERE ri.receipt_id = ?');
            $iOut->execute([$receiptId]);
            $updatedReceipt['items'] = $iOut->fetchAll();

            echo json_encode($updatedReceipt);
        } catch (Throwable $ex) {
            $pdo->rollBack();
            http_response_code(500);
            error_log('Receipt edit error: ' . $ex->getMessage());
            echo json_encode(['error' => 'Failed to update receipt: ' . $ex->getMessage()]);
        }
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Unexpected server error']);
}
