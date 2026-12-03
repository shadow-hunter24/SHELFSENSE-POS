<?php
/**
 * reset-for-client.php
 *
 * Run this BEFORE building the installer for a new client.
 * Wipes all business data so the client starts with a clean slate.
 * The admin account is also removed so a fresh random password is
 * generated on the client's first launch.
 *
 * Usage:
 *   php reset-for-client.php
 *
 * The database STRUCTURE (tables, indexes) is kept intact.
 * Only data is removed.
 */

$dbPath = __DIR__ . '/data/stocktracker.sqlite';

if (!file_exists($dbPath)) {
    echo "ERROR: Database not found at $dbPath\n";
    exit(1);
}

// Safety check — require explicit confirmation
if (!isset($argv[1]) || $argv[1] !== '--confirm') {
    echo "=== C F Trading ENT POS — Client Reset ===\n";
    echo "\nThis will DELETE all data from the development database:\n";
    echo "  - All products and stock\n";
    echo "  - All receipts and receipt items\n";
    echo "  - All customers and credit sales\n";
    echo "  - All stock movements and batches\n";
    echo "  - All users (including admin)\n";
    echo "  - All company settings\n";
    echo "\nThe database STRUCTURE is kept. The app will regenerate\n";
    echo "a fresh admin password on the client's first launch.\n";
    echo "\nTo confirm, run:\n";
    echo "  php reset-for-client.php --confirm\n\n";
    exit(0);
}

$pdo = new PDO('sqlite:' . $dbPath, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = OFF');

$pdo->beginTransaction();
try {
    // Clear all business data
    $tables = [
        'credit_payments',
        'credit_sales',
        'customers',
        'receipt_items',
        'receipts',
        'stock_movements',
        'stock_batches',
        'product_units',
        'stock',
        'products',
        'users',
        'company_settings',
    ];

    foreach ($tables as $table) {
        $pdo->exec("DELETE FROM $table");
        echo "Cleared: $table\n";
    }

    // Reset auto-increment counters
    $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('" . implode("','", $tables) . "')");
    echo "Reset: auto-increment counters\n";

    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->commit();

    echo "\n=== DONE ===\n";
    echo "Database is clean. You can now build the installer.\n";
    echo "On first launch, the app will create a fresh admin account\n";
    echo "and write the password to FIRST_RUN_PASSWORD.txt\n\n";

} catch (Throwable $e) {
    $pdo->rollBack();
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
