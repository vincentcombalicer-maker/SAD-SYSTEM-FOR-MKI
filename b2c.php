<?php
/**
 * B2C Customer Portal (Benchmark Responsive Kiosk Ordering UI)
 * Metro Kitchen Innovations Inc. (MKI) / Top Tokyo Grocers
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (file_exists('config.php')) {
    require_once 'config.php';
} elseif (file_exists('config/database.php')) {
    require_once 'config/database.php';
}

if (file_exists('functions.php')) {
    require_once 'functions.php';
} elseif (file_exists('includes/functions.php')) {
    require_once 'includes/functions.php';
}

if (!isset($pdo)) {
    try {
        $pdo = new PDO('mysql:host=localhost;dbname=mki_database;charset=utf8mb4', 'root', '');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (\Exception $e) {}
}

if (!function_exists('sanitize')) {
    function sanitize($data) { return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('format_currency')) {
    function format_currency($amount) { return '₱' . number_format((float)$amount, 2); }
}

if (!function_exists('calculate_vat')) {
    function calculate_vat($amount, $inclusive = true) {
        $amt = (float)$amount;
        return $inclusive ? round($amt - ($amt / 1.12), 2) : round($amt * 0.12, 2);
    }
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Logout handler
if ($action === 'logout') {
    session_destroy();
    header('Location: b2c.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    // Register Action
    if ($action === 'register') {
        $fname = sanitize($_POST['first_name'] ?? '');
        $lname = sanitize($_POST['last_name'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $pass = $_POST['password'] ?? '';
        
        if (empty($fname) || empty($lname) || empty($email) || empty($pass)) {
            echo json_encode(['success' => false, 'message' => 'All required fields must be filled.']);
            exit;
        }
        
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Email address is already registered.']);
            exit;
        }
        
        $stmt = $pdo->prepare("SELECT id FROM roles WHERE role_name = 'B2C Customer'");
        $stmt->execute();
        $role = $stmt->fetch();
        $role_id = $role ? $role['id'] : 5;
        
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO users (role_id, first_name, last_name, email, phone, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$role_id, $fname, $lname, $email, $phone, $hash]);
            $user_id = $pdo->lastInsertId();
            
            $stmt = $pdo->prepare("INSERT INTO b2c_customers (user_id) VALUES (?)");
            $stmt->execute([$user_id]);
            
            $pdo->commit();
            
            try {
                if (function_exists('log_audit')) {
                    log_audit($pdo, $user_id, 'B2C Customer Registered');
                }
            } catch (\Exception $ignored) {}
            
            $_SESSION['user_id'] = $user_id;
            $_SESSION['role'] = 'B2C Customer';
            $_SESSION['name'] = $fname . ' ' . $lname;
            $_SESSION['email'] = $email;
            $_SESSION['phone'] = $phone;
            
            echo json_encode([
                'success' => true,
                'user' => ['id' => $user_id, 'name' => $_SESSION['name']]
            ]);
        } catch (\Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Registration failed: ' . $e->getMessage()]);
        }
        exit;
    }
    
    // Login Action
    if ($action === 'login') {
        $email = sanitize($_POST['email'] ?? '');
        $pass = $_POST['password'] ?? '';
        
        try {
            $stmt = $pdo->prepare("SELECT u.*, r.role_name, c.street, c.city, c.zip_code FROM users u JOIN roles r ON u.role_id = r.id LEFT JOIN b2c_customers c ON u.id = c.user_id WHERE u.email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user && (password_verify($pass, $user['password_hash']) || $pass === $user['password_hash']) && $user['role_name'] === 'B2C Customer') {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $user['role_name'];
                $_SESSION['name'] = $user['first_name'] . ' ' . $user['last_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['phone'] = $user['phone'];
                $_SESSION['street'] = $user['street'] ?? '';
                $_SESSION['city'] = $user['city'] ?? '';
                $_SESSION['zip_code'] = $user['zip_code'] ?? '';
                
                try {
                    if (function_exists('log_audit')) {
                        log_audit($pdo, $user['id'], 'B2C Customer Logged In');
                    }
                } catch (\Exception $ignored) {}
                
                echo json_encode([
                    'success' => true,
                    'user' => ['id' => $user['id'], 'name' => $_SESSION['name']]
                ]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid email, password, or account role.']);
            }
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Login error: ' . $e->getMessage()]);
        }
        exit;
    }
    
    // Customer Profile Editing
    if ($action === 'update_profile') {
        if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'B2C Customer') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
            exit;
        }
        
        $fname = sanitize($_POST['first_name'] ?? '');
        $lname = sanitize($_POST['last_name'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $street = sanitize($_POST['street'] ?? '');
        $city = sanitize($_POST['city'] ?? '');
        $zip = sanitize($_POST['zip_code'] ?? '');
        
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ? WHERE id = ?");
            $stmt->execute([$fname, $lname, $phone, $_SESSION['user_id']]);
            
            $stmt = $pdo->prepare("UPDATE b2c_customers SET street = ?, city = ?, zip_code = ? WHERE user_id = ?");
            $stmt->execute([$street, $city, $zip, $_SESSION['user_id']]);
            
            $pdo->commit();
            
            $_SESSION['name'] = $fname . ' ' . $lname;
            $_SESSION['phone'] = $phone;
            $_SESSION['street'] = $street;
            $_SESSION['city'] = $city;
            $_SESSION['zip_code'] = $zip;
            
            echo json_encode(['success' => true, 'message' => 'Profile updated successfully.']);
        } catch (\Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => 'Update failed: ' . $e->getMessage()]);
        }
        exit;
    }
    
    // Password Updating
    if ($action === 'update_password') {
        if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'B2C Customer') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
            exit;
        }
        
        $current = $_POST['current_password'] ?? '';
        $new_pass = $_POST['new_password'] ?? '';
        
        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if (!$user || !password_verify($current, $user['password_hash'])) {
            echo json_encode(['success' => false, 'message' => 'Current password is incorrect.']);
            exit;
        }
        
        $hash = password_hash($new_pass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
        $stmt->execute([$hash, $_SESSION['user_id']]);
        
        echo json_encode(['success' => true, 'message' => 'Password updated successfully.']);
        exit;
    }
    
    // Checkout Validation & Order Creation
    if ($action === 'checkout') {
        if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'B2C Customer') {
            echo json_encode(['success' => false, 'message' => 'Unauthorized session.']);
            exit;
        }
        
        $address = sanitize($_POST['address'] ?? '');
        $city = sanitize($_POST['city'] ?? '');
        $zip = sanitize($_POST['zip'] ?? '');
        $payment_category = sanitize($_POST['payment_category'] ?? '');
        $provider = sanitize($_POST['provider'] ?? '');
        $reference = sanitize($_POST['reference'] ?? '');
        $cart = $_POST['cart'] ?? [];
        
        if (empty($address) || empty($city) || empty($zip) || empty($payment_category) || empty($cart)) {
            echo json_encode(['success' => false, 'message' => 'Incomplete checkout information or empty cart.']);
            exit;
        }
        
        try {
            $pdo->beginTransaction();
            
            $subtotal = 0;
            foreach ($cart as $item) {
                $stmt = $pdo->prepare("SELECT stock_quantity, retail_price FROM finished_products WHERE id = ?");
                $stmt->execute([$item['id']]);
                $prod = $stmt->fetch();
                
                if (!$prod) {
                    throw new \Exception("Product not found in database catalog.");
                }
                if ($prod['stock_quantity'] < $item['qty']) {
                    throw new \Exception("Insufficient stock for product ID: " . $item['id']);
                }
                
                $subtotal += $prod['retail_price'] * $item['qty'];
            }
            
            $delivery_fee = 150.00;
            $total_amount = $subtotal + $delivery_fee;
            $vat_amount = calculate_vat($total_amount, true);
            
            $order_number = 'B2C-' . mt_rand(10000, 99999);
            $full_address = "$address, $city, $zip";
            $payment_status = 'Pending';
            
            $stmt = $pdo->prepare("INSERT INTO orders (order_number, channel, customer_id, total_amount, vat_amount, payment_status, order_status, delivery_address) VALUES (?, 'B2C', ?, ?, ?, ?, 'Processing', ?)");
            $stmt->execute([$order_number, $_SESSION['user_id'], $total_amount, $vat_amount, $payment_status, $full_address]);
            $order_id = $pdo->lastInsertId();
            
            foreach ($cart as $item) {
                $stmt = $pdo->prepare("SELECT retail_price FROM finished_products WHERE id = ?");
                $stmt->execute([$item['id']]);
                $price = $stmt->fetch()['retail_price'];
                $item_subtotal = $price * $item['qty'];
                
                $stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, unit_price, subtotal) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$order_id, $item['id'], $item['qty'], $price, $item_subtotal]);
                
                $stmt = $pdo->prepare("UPDATE finished_products SET stock_quantity = stock_quantity - ? WHERE id = ?");
                $stmt->execute([$item['qty'], $item['id']]);
            }
            
            $stmt = $pdo->prepare("INSERT INTO payments (order_id, payment_category, provider_name, reference_number, amount, status) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$order_id, $payment_category, $provider, $reference, $total_amount, $payment_status]);
            
            $pdo->commit();
            
            try {
                if (function_exists('log_audit')) {
                    log_audit($pdo, $_SESSION['user_id'], "B2C Order Placed: $order_number");
                }
            } catch (\Exception $ignored) {}
            
            echo json_encode(['success' => true, 'order_number' => $order_number, 'total' => $total_amount]);
        } catch (\Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// Fetch categories and products for catalog (excluding SKU from front-end payload)
$catalog_categories = [];
$catalog_products = [];
try {
    if (isset($pdo)) {
        $catalog_categories = $pdo->query("SELECT * FROM product_categories ORDER BY id ASC")->fetchAll();
        $stmt = $pdo->query("
            SELECT fp.id, fp.category_id, fp.product_name, fp.image_url, fp.expiration_date,
                   fp.description, fp.retail_price, fp.stock_quantity, fp.uom, pc.category_name
            FROM finished_products fp
            JOIN product_categories pc ON fp.category_id = pc.id
            ORDER BY pc.id ASC, fp.product_name ASC
        ");
        $catalog_products = $stmt->fetchAll();
    }
} catch (\Exception $e) {}

// Database-backed Order History
$customer_orders = [];
if (isset($_SESSION['user_id']) && $_SESSION['role'] === 'B2C Customer' && isset($pdo)) {
    try {
        $stmt = $pdo->prepare("SELECT o.*, (SELECT SUM(oi.quantity) FROM order_items oi WHERE oi.order_id = o.id) as total_items FROM orders o WHERE o.customer_id = ? ORDER BY o.created_at DESC");
        $stmt->execute([$_SESSION['user_id']]);
        $customer_orders = $stmt->fetchAll();
    } catch (\Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>B2C Customer Portal | Top Tokyo Grocers</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --page: #f5f9f6;
      --surface: #ffffff;
      --surface-subtle: #fafdfb;
      --ink: #17241f;
      --ink-secondary: #485851;
      --muted: #76857e;
      --line: #e3ece7;
      --line-strong: #cddbd4;
      --deep-green: #082c20;
      --deep-green-hover: #0e3d2d;
      --green: #168363;
      --green-hover: #10694f;
      --green-soft: #e6f4ef;
      --yellow: #e2b346;
      --yellow-hover: #d4a334;
      --warn: #b4690e;
      --warn-soft: #fef4e6;
      --danger: #c93b3b;
      --danger-soft: #fdecec;
      --shadow-sm: 0 2px 8px rgba(16, 44, 34, 0.04);
      --shadow-md: 0 10px 26px rgba(16, 44, 34, 0.07);
      --shadow-lg: 0 20px 42px rgba(16, 44, 34, 0.11);
      --radius-sm: 10px;
      --radius-md: 14px;
      --radius-lg: 18px;
      --radius-xl: 24px;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    html { -webkit-text-size-adjust: 100%; scroll-behavior: smooth; }
    body {
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      background: var(--page);
      color: var(--ink);
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
      font-feature-settings: "cv02", "cv03", "cv04", "cv11";
      padding-bottom: 92px;
      overflow-x: hidden;
      line-height: 1.5;
    }
    h1, h2, h3, .brand-title, .p-price, .tray-total, .summary-total {
      font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
      font-variant-numeric: tabular-nums;
    }
    .tabular { font-variant-numeric: tabular-nums; }
    a { color: inherit; text-decoration: none; }
    button { font-family: inherit; border: none; cursor: pointer; touch-action: manipulation; }
    input, select, textarea { font-family: inherit; max-width: 100%; }
    img { max-width: 100%; }

    /* Topbar */
    .topbar {
      min-height: 76px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px 24px;
      padding: 12px 5%;
      background: rgba(255, 255, 255, 0.94);
      backdrop-filter: blur(10px);
      border-bottom: 1px solid var(--line);
      position: sticky;
      top: 0;
      z-index: 100;
    }
    .brand { display: flex; align-items: center; gap: 12px; flex-shrink: 0; }
    .brand img { height: 36px; width: auto; object-fit: contain; border-radius: 6px; }
    .brand img + img { height: 34px; border-left: 1px solid var(--line); padding-left: 12px; border-radius: 0; }

    .nav-group { display: flex; align-items: center; gap: 18px; flex: 1; justify-content: flex-end; flex-wrap: wrap; }
    .nav-links {
      display: flex;
      gap: 6px;
      align-items: center;
      background: var(--page);
      padding: 4px;
      border-radius: 999px;
      border: 1px solid var(--line);
    }
    .nav-link {
      background: transparent;
      border: 0;
      padding: 8px 16px;
      min-height: 36px;
      border-radius: 999px;
      color: var(--ink-secondary);
      cursor: pointer;
      font-size: 13.5px;
      font-weight: 600;
      white-space: nowrap;
      transition: all .16s ease;
    }
    .nav-link:hover { color: var(--ink); background: rgba(255, 255, 255, 0.7); }
    .nav-link.active { background: var(--green); color: #fff; box-shadow: 0 4px 12px rgba(22, 131, 99, 0.22); }

    .actions { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
    .icon-btn {
      background: var(--surface);
      color: var(--ink);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 42px;
      height: 42px;
      border-radius: 50%;
      position: relative;
      cursor: pointer;
      border: 1px solid var(--line);
      box-shadow: var(--shadow-sm);
      transition: all .16s ease;
      font-size: 15px;
    }
    .icon-btn:hover { background: var(--green-soft); color: var(--green); border-color: var(--green); transform: translateY(-1px); }
    .badge {
      position: absolute;
      top: -4px;
      right: -4px;
      background: var(--green);
      color: #fff;
      font-size: 11px;
      font-weight: 700;
      height: 20px;
      min-width: 20px;
      border-radius: 999px;
      display: grid;
      place-items: center;
      padding: 0 5px;
      border: 2px solid var(--surface);
      font-variant-numeric: tabular-nums;
    }

    main { flex: 1; width: 100%; max-width: 1280px; margin: 0 auto; padding: 28px 5% 48px; }
    .view { display: none; animation: fadeIn .2s ease; }
    .view.active { display: block; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }

    .card {
      background: var(--surface);
      border: 1px solid var(--line);
      border-radius: var(--radius-lg);
      box-shadow: var(--shadow-md);
      padding: 24px;
      margin-bottom: 20px;
    }
    .page-header-row { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
    .section-title { font-size: clamp(21px, 2.5vw, 28px); font-weight: 800; color: var(--ink); letter-spacing: -0.025em; line-height: 1.2; }
    .section-desc { font-size: 14px; color: var(--muted); margin-top: 6px; line-height: 1.5; }

    /* Buttons */
    .btn-primary {
      background: var(--green);
      color: #fff;
      padding: 12px 20px;
      border-radius: var(--radius-sm);
      font-size: 14px;
      font-weight: 700;
      width: 100%;
      min-height: 44px;
      transition: all .16s ease;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      box-shadow: 0 4px 12px rgba(22, 131, 99, 0.18);
    }
    .btn-primary:hover { background: var(--green-hover); transform: translateY(-1px); }
    .btn-primary:disabled { background: #c5d1cc; box-shadow: none; transform: none; cursor: not-allowed; }
    .btn-secondary {
      background: var(--green-soft);
      color: var(--green);
      padding: 10px 16px;
      border-radius: var(--radius-sm);
      font-size: 13.5px;
      font-weight: 700;
      min-height: 42px;
      transition: all .16s ease;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
    }
    .btn-secondary:hover { background: #d5ede4; }

    /* Forms & Inputs */
    .form-group { margin-bottom: 16px; text-align: left; }
    .form-group label {
      display: block;
      margin-bottom: 6px;
      font-size: 11px;
      font-weight: 700;
      color: var(--ink-secondary);
      text-transform: uppercase;
      letter-spacing: .06em;
    }
    .form-control {
      width: 100%;
      padding: 11px 13px;
      border: 1.5px solid var(--line);
      border-radius: var(--radius-sm);
      font-size: 14px;
      color: var(--ink);
      background: var(--surface);
      min-height: 44px;
      transition: border-color .15s, box-shadow .15s;
    }
    .form-control:focus { outline: none; border-color: var(--green); box-shadow: 0 0 0 3px var(--green-soft); }
    .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    .error-text {
      color: var(--danger);
      background: var(--danger-soft);
      border: 1px solid #f6caca;
      padding: 10px 12px;
      border-radius: var(--radius-sm);
      font-size: 12.5px;
      margin-top: 10px;
      display: none;
      font-weight: 600;
    }

    /* Auth Card */
    .auth-container { max-width: 460px; width: 100%; margin: 18px auto; padding: 28px; border-radius: var(--radius-xl); }
    .auth-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: var(--green-soft);
      color: var(--green);
      font-size: 11px;
      font-weight: 700;
      letter-spacing: .06em;
      text-transform: uppercase;
      padding: 5px 11px;
      border-radius: 999px;
      margin-bottom: 10px;
    }
    .auth-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 6px;
      background: var(--page);
      padding: 5px;
      border-radius: var(--radius-md);
      border: 1px solid var(--line);
      margin: 20px 0 22px;
    }
    .auth-tab {
      padding: 10px 12px;
      text-align: center;
      font-size: 13.5px;
      font-weight: 700;
      color: var(--muted);
      border-radius: var(--radius-sm);
      background: transparent;
      cursor: pointer;
      min-height: 40px;
      transition: all .15s ease;
    }
    .auth-tab.active { background: var(--surface); color: var(--green); box-shadow: var(--shadow-sm); }
    .auth-form { display: none; }
    .auth-form.active { display: block; }

    /* Kiosk Search & Category Bar */
    .kiosk-header { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
    .search-box { position: relative; flex: 1 1 280px; max-width: 390px; width: 100%; }
    .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: var(--muted); font-size: 14px; pointer-events: none; }
    .search-input {
      width: 100%;
      padding: 11px 16px 11px 40px;
      border: 1.5px solid var(--line);
      border-radius: 999px;
      font-size: 14px;
      color: var(--ink);
      background: var(--surface);
      box-shadow: var(--shadow-sm);
      min-height: 44px;
      transition: border-color .15s, box-shadow .15s;
    }
    .search-input:focus { outline: none; border-color: var(--green); box-shadow: 0 0 0 3px var(--green-soft); }

    .category-bar {
      display: flex;
      gap: 10px;
      overflow-x: auto;
      padding: 4px 2px 12px;
      margin-bottom: 20px;
      scrollbar-width: thin;
      -webkit-overflow-scrolling: touch;
      scroll-snap-type: x proximity;
    }
    .cat-pill {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 9px 16px;
      min-height: 40px;
      border-radius: 999px;
      background: var(--surface);
      border: 1.5px solid var(--line);
      color: var(--ink-secondary);
      font-size: 13px;
      font-weight: 700;
      white-space: nowrap;
      transition: all .15s ease;
      box-shadow: var(--shadow-sm);
      scroll-snap-align: start;
      flex-shrink: 0;
    }
    .cat-pill:hover { border-color: var(--green); color: var(--green); }
    .cat-pill.active {
      background: var(--deep-green);
      border-color: var(--deep-green);
      color: #fff;
      box-shadow: 0 6px 16px rgba(8, 44, 32, 0.18);
    }
    .cat-count {
      font-size: 11px;
      padding: 2px 7px;
      border-radius: 999px;
      background: var(--page);
      color: var(--ink-secondary);
      font-variant-numeric: tabular-nums;
    }
    .cat-pill.active .cat-count { background: rgba(255, 255, 255, 0.16); color: #fff; }

    /* Product Cards */
    .product-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 20px; }
    .product-card {
      background: var(--surface);
      border: 1px solid var(--line);
      border-radius: var(--radius-lg);
      padding: 16px;
      display: flex;
      flex-direction: column;
      min-width: 0;
      box-shadow: var(--shadow-sm);
      transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }
    .product-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); border-color: #bfe0d3; }
    .product-card.sold-out { opacity: 0.75; }

    .p-media {
      width: 100%;
      height: 158px;
      border-radius: var(--radius-md);
      background: var(--surface-subtle);
      border: 1px solid var(--line);
      overflow: hidden;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-bottom: 13px;
      position: relative;
    }
    .p-media img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .25s ease; }
    .product-card:hover .p-media img { transform: scale(1.03); }
    .p-media-placeholder {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 6px;
      color: var(--muted);
      font-size: 12px;
      font-weight: 600;
      padding: 10px;
      text-align: center;
    }
    .p-media-placeholder i { font-size: 24px; color: #9db0a7; }

    .p-top { display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 8px; flex-wrap: wrap; }
    .p-cat {
      font-size: 10.5px;
      font-weight: 700;
      color: var(--green);
      background: var(--green-soft);
      padding: 3px 9px;
      border-radius: 999px;
      text-transform: uppercase;
      letter-spacing: .04em;
    }
    .p-stock { font-size: 11.5px; font-weight: 600; font-variant-numeric: tabular-nums; }
    .p-stock.in { color: var(--green); }
    .p-stock.low { color: var(--warn); background: var(--warn-soft); padding: 2px 8px; border-radius: 999px; }
    .p-stock.out { color: var(--danger); background: var(--danger-soft); padding: 2px 8px; border-radius: 999px; }

    .p-name {
      font-size: 15px;
      font-weight: 700;
      color: var(--ink);
      line-height: 1.35;
      margin-bottom: 8px;
      word-break: break-word;
    }
    .p-exp {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 11.5px;
      font-weight: 600;
      color: var(--ink-secondary);
      background: var(--page);
      border: 1px solid var(--line);
      padding: 4px 9px;
      border-radius: 8px;
      margin-bottom: 12px;
      max-width: 100%;
    }
    .p-exp span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .p-exp i { color: var(--green); flex-shrink: 0; font-size: 11px; }

    .p-price-row {
      display: flex;
      justify-content: space-between;
      align-items: baseline;
      gap: 6px;
      flex-wrap: wrap;
      margin-top: auto;
      margin-bottom: 12px;
      padding-top: 10px;
      border-top: 1px dashed var(--line);
    }
    .p-price { font-size: 19px; font-weight: 800; color: var(--ink); letter-spacing: -0.02em; }
    .p-uom { font-size: 11.5px; color: var(--muted); font-weight: 600; }

    .order-controls { display: flex; gap: 8px; align-items: center; }
    .qty-stepper {
      display: inline-flex;
      align-items: center;
      border: 1.5px solid var(--line);
      border-radius: var(--radius-sm);
      background: var(--page);
      overflow: hidden;
      height: 42px;
      flex-shrink: 0;
    }
    .qty-btn {
      width: 32px;
      height: 100%;
      background: transparent;
      color: var(--ink);
      font-size: 15px;
      font-weight: 700;
      display: grid;
      place-items: center;
      transition: background .12s, color .12s;
    }
    .qty-btn:hover:not(:disabled) { background: var(--green-soft); color: var(--green); }
    .qty-btn:disabled { color: #bcc7c2; cursor: not-allowed; }
    .qty-input {
      width: 36px;
      height: 100%;
      border: none;
      border-left: 1px solid var(--line);
      border-right: 1px solid var(--line);
      text-align: center;
      font-size: 13px;
      font-weight: 700;
      color: var(--ink);
      background: var(--surface);
      font-variant-numeric: tabular-nums;
      -moz-appearance: textfield;
    }
    .qty-input::-webkit-outer-spin-button, .qty-input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .add-kiosk-btn {
      flex: 1;
      min-width: 0;
      height: 42px;
      background: var(--green);
      color: #fff;
      border-radius: var(--radius-sm);
      font-size: 13px;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      padding: 0 10px;
      transition: background .15s, transform .12s;
    }
    .add-kiosk-btn:hover:not(:disabled) { background: var(--green-hover); }
    .add-kiosk-btn:disabled { background: #dde6e2; color: #8a9892; cursor: not-allowed; }

    /* Sticky Bottom Kiosk Tray */
    .kiosk-tray {
      position: fixed;
      bottom: 14px;
      left: 50%;
      transform: translateX(-50%) translateY(120%);
      width: min(1160px, 92%);
      background: var(--deep-green);
      color: #fff;
      padding: 12px 20px;
      border-radius: var(--radius-lg);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      z-index: 150;
      box-shadow: var(--shadow-lg);
      border: 1px solid rgba(255, 255, 255, 0.1);
      opacity: 0;
      pointer-events: none;
      transition: transform .22s cubic-bezier(.22, 1, .36, 1), opacity .18s ease;
    }
    .kiosk-tray.visible { transform: translateX(-50%) translateY(0); opacity: 1; pointer-events: auto; }
    .tray-info { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
    .tray-count {
      background: var(--green);
      color: #fff;
      font-weight: 700;
      font-size: 12px;
      padding: 5px 12px;
      border-radius: 999px;
      white-space: nowrap;
      font-variant-numeric: tabular-nums;
    }
    .tray-total { font-size: 18px; font-weight: 800; white-space: nowrap; }
    .tray-btn {
      background: var(--yellow);
      color: var(--deep-green);
      padding: 10px 18px;
      min-height: 40px;
      border-radius: var(--radius-sm);
      font-size: 13px;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      transition: background .15s, transform .12s;
      white-space: nowrap;
    }
    .tray-btn:hover { background: var(--yellow-hover); transform: translateY(-1px); }

    /* Toast Notification */
    .toast-banner {
      position: fixed;
      top: 90px;
      right: 5%;
      background: var(--deep-green);
      color: #fff;
      padding: 11px 16px;
      border-radius: var(--radius-sm);
      font-size: 13px;
      font-weight: 600;
      box-shadow: var(--shadow-lg);
      border-left: 4px solid var(--yellow);
      z-index: 200;
      opacity: 0;
      transform: translateY(-8px);
      pointer-events: none;
      transition: opacity .2s ease, transform .2s ease;
    }
    .toast-banner.show { opacity: 1; transform: translateY(0); }

    /* Cart, Checkout & Tables */
    .layout-sidebar { display: grid; grid-template-columns: minmax(0, 1fr) 365px; gap: 24px; align-items: start; }
    .sticky-panel { position: sticky; top: 96px; margin-bottom: 0; }
    .cart-item {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
      padding: 15px 0;
      border-bottom: 1px solid var(--line);
      flex-wrap: wrap;
    }
    .cart-item:last-child { border-bottom: none; padding-bottom: 0; }
    .cart-item:first-child { padding-top: 0; }
    .cart-thumb {
      width: 54px;
      height: 54px;
      border-radius: var(--radius-sm);
      object-fit: cover;
      border: 1px solid var(--line);
      background: var(--page);
      display: grid;
      place-items: center;
      color: var(--muted);
      flex-shrink: 0;
    }
    .cart-actions { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .remove-btn {
      background: var(--danger-soft);
      color: var(--danger);
      width: 38px;
      height: 38px;
      border-radius: 9px;
      display: grid;
      place-items: center;
      font-size: 13px;
      flex-shrink: 0;
      transition: background .15s;
    }
    .remove-btn:hover { background: #f9d5d5; }
    .summary-row { display: flex; justify-content: space-between; font-size: 14px; color: var(--ink-secondary); margin-bottom: 10px; gap: 12px; font-variant-numeric: tabular-nums; }
    .summary-total { border-top: 1.5px solid var(--line); padding-top: 14px; margin-top: 10px; font-size: 19px; font-weight: 800; color: var(--ink); }

    .payment-box {
      border: 1.5px solid var(--line);
      border-radius: var(--radius-md);
      margin-bottom: 12px;
      overflow: hidden;
      background: var(--surface);
      transition: border-color .15s;
    }
    .payment-header {
      padding: 14px 16px;
      min-height: 48px;
      display: flex;
      align-items: center;
      gap: 12px;
      cursor: pointer;
      font-weight: 700;
      font-size: 14px;
      color: var(--ink);
    }
    .payment-body { padding: 16px; background: var(--surface-subtle); border-top: 1px solid var(--line); display: none; }
    .payment-box.active { border-color: var(--green); }
    .payment-box.active .payment-header { background: var(--green-soft); color: var(--deep-green); }
    .payment-box.active .payment-body { display: block; }

    .table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
    .table { width: 100%; border-collapse: collapse; margin-top: 4px; min-width: 700px; font-variant-numeric: tabular-nums; }
    .table th, .table td { padding: 14px 14px; text-align: left; border-bottom: 1px solid var(--line); font-size: 13.5px; }
    .table th {
      color: var(--muted);
      background: var(--surface-subtle);
      font-size: 11px;
      font-weight: 700;
      letter-spacing: .07em;
      text-transform: uppercase;
    }
    .table tbody tr:hover { background: var(--surface-subtle); }
    .status-pill {
      display: inline-flex;
      align-items: center;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 11.5px;
      font-weight: 700;
      background: var(--green-soft);
      color: var(--green);
    }
    .status-pill.processing { background: var(--warn-soft); color: var(--warn); }

    footer {
      padding: 22px 5%;
      background: var(--deep-green);
      color: #c2d1cb;
      margin-top: auto;
      font-size: 12.5px;
    }
    .footer-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 10px;
      flex-wrap: wrap;
      padding-bottom: 14px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.1);
      font-weight: 600;
    }
    .copyright { margin-top: 12px; color: #7e9c90; font-size: 12px; }

    /* Tablet Breakpoint */
    @media (max-width: 960px) {
      .layout-sidebar { grid-template-columns: minmax(0, 1fr); }
      .sticky-panel { position: static; }
    }

    /* Mobile Breakpoint */
    @media (max-width: 680px) {
      .topbar { padding: 10px 4%; gap: 10px; }
      .brand img { height: 32px; }
      .brand img + img { height: 28px; padding-left: 10px; }
      .nav-group { width: 100%; justify-content: space-between; gap: 8px; }
      .nav-links { gap: 4px; padding: 3px; flex: 1; overflow-x: auto; }
      .nav-link { padding: 7px 11px; font-size: 12.5px; }
      .icon-btn { width: 38px; height: 38px; }

      main { padding: 20px 4% 40px; }
      .card { padding: 18px; border-radius: var(--radius-md); }
      .auth-container { padding: 20px; border-radius: var(--radius-lg); }
      .grid-2 { grid-template-columns: minmax(0, 1fr); gap: 12px; }

      .product-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
      .product-card { padding: 12px; border-radius: var(--radius-md); }
      .p-media { height: 118px; border-radius: var(--radius-sm); margin-bottom: 10px; }
      .p-name { font-size: 13.5px; }
      .p-price { font-size: 17px; }
      .qty-stepper { height: 38px; }
      .qty-btn { width: 26px; font-size: 14px; }
      .qty-input { width: 30px; font-size: 12px; }
      .add-kiosk-btn { height: 38px; font-size: 12px; padding: 0 6px; gap: 4px; }

      .kiosk-tray { width: 94%; bottom: 10px; padding: 10px 14px; border-radius: var(--radius-md); }
      .tray-total { font-size: 15px; }
      .tray-btn { padding: 9px 13px; font-size: 12px; }
    }

    /* Extra-Small Phone Breakpoint */
    @media (max-width: 420px) {
      .product-grid { grid-template-columns: minmax(0, 1fr); }
      .p-media { height: 156px; }
      .qty-btn { width: 32px; }
      .qty-input { width: 38px; }
    }
  </style>
</head>
<body>

  <header class="topbar">
    <div class="brand">
      <img src="pictures and logo/mkilogo.jpg" alt="Metro Kitchen Innovations">
      <img src="pictures and logo/toptokyologo.png" alt="Top Tokyo Grocers">
    </div>
    <div class="nav-group" id="auth-nav-group" style="display: none;">
      <nav class="nav-links" id="auth-nav-links">
        <button class="nav-link" id="nav-shop" onclick="navigate('shop')">Order Menu</button>
        <button class="nav-link" id="nav-orders" onclick="navigate('orders')">Order History</button>
        <button class="nav-link" id="nav-account" onclick="navigate('account')">Profile</button>
      </nav>
      <div class="actions" id="auth-actions">
        <button class="icon-btn" onclick="navigate('cart')" title="View My Order">
          <i class="fa-solid fa-bag-shopping"></i>
          <div class="badge" id="cart-badge" style="display: none;">0</div>
        </button>
        <a href="b2c.php?action=logout" class="icon-btn" title="Logout">
          <i class="fa-solid fa-right-from-bracket"></i>
        </a>
      </div>
    </div>
  </header>

  <div class="toast-banner" id="toast-banner" role="status" aria-live="polite"></div>

  <main id="app">
    
    <!-- AUTH VIEW -->
    <div id="auth-view" class="view">
      <div class="auth-container card">
        <div style="text-align: center;">
          <span class="auth-badge"><i class="fa-solid fa-store"></i> Top Tokyo Grocers</span>
          <h1 class="section-title">B2C Customer Portal</h1>
          <p class="section-desc" style="margin-top: 4px;">Sign in or create your consumer retail account.</p>
        </div>
        
        <div class="auth-tabs">
          <button class="auth-tab active" id="tab-login" onclick="toggleAuth('login')">Sign In</button>
          <button class="auth-tab" id="tab-register" onclick="toggleAuth('register')">Register Account</button>
        </div>

        <form id="form-login" class="auth-form active" onsubmit="handleLogin(event)">
          <div class="form-group"><label>Email Address</label><input type="email" class="form-control" id="login-email" placeholder="you@example.com" required></div>
          <div class="form-group"><label>Password</label><input type="password" class="form-control" id="login-pass" placeholder="Enter your password" required></div>
          <div class="error-text" id="login-error"></div>
          <button type="submit" class="btn-primary" style="margin-top: 16px;">Sign In to Portal</button>
        </form>

        <form id="form-register" class="auth-form" onsubmit="handleRegister(event)">
          <div class="grid-2">
            <div class="form-group"><label>First Name</label><input type="text" class="form-control" id="reg-fname" required></div>
            <div class="form-group"><label>Last Name</label><input type="text" class="form-control" id="reg-lname" required></div>
          </div>
          <div class="form-group"><label>Email Address</label><input type="email" class="form-control" id="reg-email" required></div>
          <div class="form-group"><label>Phone Number</label><input type="tel" class="form-control" id="reg-phone" required></div>
          <div class="form-group"><label>Password (min 6 chars)</label><input type="password" class="form-control" id="reg-pass" required minlength="6"></div>
          <div class="error-text" id="reg-error"></div>
          <button type="submit" class="btn-primary" style="margin-top: 16px;">Register Customer Account</button>
        </form>
      </div>
    </div>

    <!-- KIOSK SHOP VIEW -->
    <div id="shop-view" class="view">
      <div class="kiosk-header">
        <div>
          <h1 class="section-title">Top Tokyo Grocers Menu</h1>
          <p class="section-desc">Select a category, check item expiration dates, and customize your order quantity.</p>
        </div>
        <div class="search-box">
          <i class="fa-solid fa-magnifying-glass"></i>
          <input type="text" class="search-input" id="search-input" placeholder="Search product name..." oninput="renderProducts()">
        </div>
      </div>

      <!-- Category Filter Pills -->
      <div class="category-bar" id="category-bar"></div>

      <!-- Product Grid -->
      <div class="product-grid" id="product-grid"></div>
    </div>

    <!-- CART VIEW -->
    <div id="cart-view" class="view">
      <div class="page-header-row">
        <div>
          <h1 class="section-title">Your Order Tray</h1>
          <p class="section-desc">Customize quantities or add more items before checkout.</p>
        </div>
        <button class="btn-secondary" onclick="navigate('shop')"><i class="fa-solid fa-plus"></i> Add More Items</button>
      </div>
      
      <div class="layout-sidebar" id="cart-layout">
        <div class="card" id="cart-list" style="margin-bottom:0;"></div>
        <div class="card sticky-panel">
          <h2 class="section-title" style="font-size: 18px; margin-bottom:16px;">Order Summary</h2>
          <div class="summary-row"><span>Items Subtotal</span><span id="cart-subtotal">₱0.00</span></div>
          <div class="summary-row"><span>Delivery Fee</span><span>₱150.00</span></div>
          <div class="summary-row summary-total"><span>Total Amount</span><span id="cart-total" style="color:var(--green);">₱0.00</span></div>
          <button class="btn-primary" style="margin-top: 20px;" onclick="navigate('checkout')">Proceed to Checkout <i class="fa-solid fa-arrow-right"></i></button>
        </div>
      </div>
      <div id="cart-empty" style="display:none; text-align:center; padding: 52px 24px;" class="card">
        <i class="fa-solid fa-bag-shopping" style="font-size: 30px; color: var(--muted); margin-bottom: 12px;"></i>
        <h3 style="font-size: 18px;">Your order tray is empty.</h3>
        <p style="color:var(--muted); margin-top:6px; font-size:14px;">Browse our categories to start customizing your order.</p>
        <button class="btn-primary" style="width:auto; padding: 12px 24px; margin-top:20px;" onclick="navigate('shop')">Browse Menu</button>
      </div>
    </div>

    <!-- CHECKOUT VIEW -->
    <div id="checkout-view" class="view">
      <div class="page-header-row" style="margin-bottom: 20px;">
        <div>
          <h1 class="section-title">Checkout & Payment</h1>
          <p class="section-desc">Confirm your delivery address and preferred payment option.</p>
        </div>
        <button class="btn-secondary" onclick="navigate('cart')"><i class="fa-solid fa-arrow-left"></i> Back to Tray</button>
      </div>
      <div class="layout-sidebar">
        <div>
          <div class="card">
            <h2 class="section-title" style="font-size: 17px; margin-bottom: 16px;">Delivery Address</h2>
            <div class="form-group"><label>Street Address</label><input type="text" class="form-control" id="chk-address" required value="<?php echo $_SESSION['street'] ?? ''; ?>"></div>
            <div class="grid-2">
              <div class="form-group"><label>City</label><input type="text" class="form-control" id="chk-city" required value="<?php echo $_SESSION['city'] ?? ''; ?>"></div>
              <div class="form-group"><label>ZIP Code</label><input type="text" class="form-control" id="chk-zip" required value="<?php echo $_SESSION['zip_code'] ?? ''; ?>"></div>
            </div>
          </div>

          <div class="card">
            <h2 class="section-title" style="font-size: 17px; margin-bottom: 16px;">Payment Method</h2>
            
            <div class="payment-box" id="pay-ewallet">
              <label class="payment-header"><input type="radio" name="payment_category" value="E-Wallet" onchange="togglePayment('ewallet')"> E-Wallet (GCash / Maya)</label>
              <div class="payment-body">
                <div class="form-group"><label>Provider</label><select class="form-control" id="ewallet-provider"><option value="GCash">GCash</option><option value="Maya">Maya</option></select></div>
                <div class="form-group" style="margin-bottom: 8px;"><label>Reference Number</label><input type="text" class="form-control" id="ewallet-ref" placeholder="Transaction Ref No."></div>
                <small style="color:var(--muted)">Online payments remain Pending until administrative verification.</small>
              </div>
            </div>

            <div class="payment-box" id="pay-ebank">
              <label class="payment-header"><input type="radio" name="payment_category" value="E-Bank" onchange="togglePayment('ebank')"> E-Bank Transfer</label>
              <div class="payment-body">
                <div class="form-group"><label>Bank</label><select class="form-control" id="ebank-provider"><option value="BDO">BDO</option><option value="BPI">BPI</option><option value="UnionBank">UnionBank</option></select></div>
                <div class="form-group" style="margin-bottom: 8px;"><label>Reference Number</label><input type="text" class="form-control" id="ebank-ref" placeholder="Transfer Ref No."></div>
                <small style="color:var(--muted)">Online payments remain Pending until administrative verification.</small>
              </div>
            </div>

            <div class="payment-box" id="pay-cod">
              <label class="payment-header"><input type="radio" name="payment_category" value="Cash on Delivery" onchange="togglePayment('cod')"> Cash on Delivery (COD)</label>
              <div class="payment-body"><p style="font-size:13px; color:var(--ink-secondary);">Pay cash upon delivery at your designated address.</p></div>
            </div>
            
            <div class="error-text" id="checkout-error"></div>
          </div>
        </div>

        <div class="card sticky-panel">
          <h2 class="section-title" style="font-size: 18px; margin-bottom:14px;">Order Summary</h2>
          <div id="chk-items" style="margin-bottom: 18px; font-size: 13.5px; display:flex; flex-direction:column; gap:10px; font-variant-numeric: tabular-nums;"></div>
          <div class="summary-row"><span>Subtotal</span><span id="chk-subtotal">₱0.00</span></div>
          <div class="summary-row"><span>Delivery</span><span>₱150.00</span></div>
          <div class="summary-row summary-total"><span>Total</span><span id="chk-total" style="color:var(--green);">₱0.00</span></div>
          <button class="btn-primary" style="margin-top: 20px;" onclick="placeOrder()">Confirm & Place Order</button>
        </div>
      </div>
    </div>

    <!-- ORDERS VIEW -->
    <div id="orders-view" class="view">
      <div class="page-header-row">
        <div>
          <h1 class="section-title">Customer Order History</h1>
          <p class="section-desc">Track your previous retail transactions.</p>
        </div>
      </div>
      <div class="card" style="padding: 8px 16px;">
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Order Number</th><th>Date</th><th>Total Items</th><th>Amount</th><th>Payment Status</th><th>Order Status</th><th>Delivery Address</th></tr>
            </thead>
            <tbody>
              <?php foreach($customer_orders as $co): ?>
                <tr>
                  <td><strong><?php echo $co['order_number']; ?></strong></td>
                  <td><?php echo $co['created_at']; ?></td>
                  <td><?php echo $co['total_items']; ?></td>
                  <td><strong><?php echo format_currency($co['total_amount']); ?></strong></td>
                  <td><span class="status-pill <?php echo strtolower($co['payment_status']) === 'pending' ? 'processing' : ''; ?>"><?php echo $co['payment_status']; ?></span></td>
                  <td><span class="status-pill"><?php echo $co['order_status']; ?></span></td>
                  <td><?php echo $co['delivery_address']; ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if(empty($customer_orders)): ?>
                <tr><td colspan="7" style="text-align:center; color:var(--muted); padding:36px;">No orders found.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ACCOUNT VIEW -->
    <div id="account-view" class="view">
      <div class="page-header-row">
        <div>
          <h1 class="section-title">Customer Profile</h1>
          <p class="section-desc">Manage your delivery address and account security.</p>
        </div>
      </div>
      
      <div class="grid-2">
        <div class="card">
          <h2 class="section-title" style="font-size:18px; margin-bottom:16px;">Edit Profile</h2>
          <form onsubmit="updateProfile(event)">
            <div class="grid-2">
              <div class="form-group"><label>First Name</label><input type="text" class="form-control" id="prof-fname" value="<?php echo explode(' ', $_SESSION['name'] ?? '')[0] ?? ''; ?>" required></div>
              <div class="form-group"><label>Last Name</label><input type="text" class="form-control" id="prof-lname" value="<?php echo explode(' ', $_SESSION['name'] ?? '')[1] ?? ''; ?>" required></div>
            </div>
            <div class="form-group"><label>Phone Number</label><input type="tel" class="form-control" id="prof-phone" value="<?php echo $_SESSION['phone'] ?? ''; ?>" required></div>
            <div class="form-group"><label>Street Address</label><input type="text" class="form-control" id="prof-street" value="<?php echo $_SESSION['street'] ?? ''; ?>"></div>
            <div class="grid-2">
              <div class="form-group"><label>City</label><input type="text" class="form-control" id="prof-city" value="<?php echo $_SESSION['city'] ?? ''; ?>"></div>
              <div class="form-group"><label>ZIP Code</label><input type="text" class="form-control" id="prof-zip" value="<?php echo $_SESSION['zip_code'] ?? ''; ?>"></div>
            </div>
            <button type="submit" class="btn-primary">Save Profile Changes</button>
          </form>
        </div>

        <div class="card" style="align-self:start;">
          <h2 class="section-title" style="font-size:18px; margin-bottom:16px;">Change Password</h2>
          <form onsubmit="updatePassword(event)">
            <div class="form-group"><label>Current Password</label><input type="password" class="form-control" id="curr-pass" required></div>
            <div class="form-group"><label>New Password</label><input type="password" class="form-control" id="new-pass" required minlength="6"></div>
            <button type="submit" class="btn-secondary" style="width:100%;">Update Password</button>
          </form>
        </div>
      </div>
    </div>

  </main>

  <!-- Sticky Kiosk Order Summary Tray -->
  <div class="kiosk-tray" id="kiosk-tray">
    <div class="tray-info">
      <span class="tray-count" id="tray-count">0 Items</span>
      <span class="tray-total" id="tray-total">₱0.00</span>
    </div>
    <button class="tray-btn" onclick="navigate('cart')">View Order <i class="fa-solid fa-arrow-right"></i></button>
  </div>

  <footer>
    <div class="footer-top">
      <div>Metro Kitchen Innovations Inc. | Top Tokyo Grocers</div>
      <div>B2C Customer Portal</div>
    </div>
    <div class="copyright">© 2026 Metro Kitchen Innovations Inc. All Rights Reserved.</div>
  </footer>

  <script>
    const CATEGORIES = <?php echo json_encode($catalog_categories); ?>;
    const PRODUCTS = <?php echo json_encode($catalog_products); ?>;
    let currentUser = <?php echo json_encode(isset($_SESSION['user_id']) && $_SESSION['role'] === 'B2C Customer' ? ['name' => $_SESSION['name'], 'id' => $_SESSION['user_id']] : null); ?>;
    let cart = JSON.parse(localStorage.getItem('mki_b2c_cart') || '[]');
    let selectedCategory = 'all';
    let toastTimer = null;

    function showToast(msg) {
      const el = document.getElementById('toast-banner');
      el.textContent = msg;
      el.classList.add('show');
      clearTimeout(toastTimer);
      toastTimer = setTimeout(() => el.classList.remove('show'), 2200);
    }

    function formatPrice(n) {
      return '₱' + Number(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function formatExpiration(dateStr) {
      if (!dateStr) return 'Exp: Not specified';
      const d = new Date(dateStr + 'T00:00:00');
      if (isNaN(d.getTime())) return 'Exp: ' + dateStr;
      return 'Exp: ' + d.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' });
    }

    function escapeAttr(str) {
      return String(str || '').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function renderProductMedia(p) {
      const safeName = escapeAttr(p.product_name);
      if (p.image_url && String(p.image_url).trim() !== '') {
        const safeUrl = escapeAttr(p.image_url.trim());
        return `
          <div class="p-media">
            <img src="${safeUrl}" alt="${safeName}" onerror="this.parentElement.innerHTML='<div class=\\'p-media-placeholder\\'><i class=\\'fa-regular fa-image\\'></i><span>Photo pending</span></div>';">
          </div>
        `;
      }
      return `
        <div class="p-media">
          <div class="p-media-placeholder">
            <i class="fa-regular fa-image"></i>
            <span>No photo added</span>
          </div>
        </div>
      `;
    }

    function init() {
      if (currentUser) {
        document.getElementById('auth-nav-group').style.display = 'flex';
        renderCategoryBar();
        updateCartUI();
        navigate('shop');
      } else {
        document.getElementById('auth-nav-group').style.display = 'none';
        document.getElementById('kiosk-tray').classList.remove('visible');
        navigate('auth');
      }
    }

    function navigate(viewId) {
      if (!currentUser && viewId !== 'auth') viewId = 'auth';
      document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
      document.getElementById(`${viewId}-view`).classList.add('active');
      
      if (currentUser) {
        document.querySelectorAll('.nav-link').forEach(a => a.classList.remove('active'));
        if (viewId === 'shop') document.getElementById('nav-shop').classList.add('active');
        if (viewId === 'orders') document.getElementById('nav-orders').classList.add('active');
        if (viewId === 'account') document.getElementById('nav-account').classList.add('active');
      }
      if (viewId === 'shop') renderProducts();
      if (viewId === 'cart') renderCart();
      if (viewId === 'checkout') renderCheckout();
      updateKioskTrayVisibility(viewId);
      window.scrollTo(0,0);
    }

    function updateKioskTrayVisibility(viewId) {
      const tray = document.getElementById('kiosk-tray');
      const count = cart.reduce((s, i) => s + i.qty, 0);
      if (currentUser && viewId === 'shop' && count > 0) {
        tray.classList.add('visible');
      } else {
        tray.classList.remove('visible');
      }
    }

    function toggleAuth(type) {
      document.querySelectorAll('.auth-tab').forEach(t => t.classList.remove('active'));
      document.querySelectorAll('.auth-form').forEach(f => f.classList.remove('active'));
      document.getElementById(`tab-${type}`).classList.add('active');
      document.getElementById(`form-${type}`).classList.add('active');
    }

    async function handleRegister(e) {
      e.preventDefault();
      const fd = new FormData();
      fd.append('action', 'register');
      fd.append('first_name', document.getElementById('reg-fname').value);
      fd.append('last_name', document.getElementById('reg-lname').value);
      fd.append('email', document.getElementById('reg-email').value);
      fd.append('phone', document.getElementById('reg-phone').value);
      fd.append('password', document.getElementById('reg-pass').value);
      
      const res = await fetch('b2c.php', { method: 'POST', body: fd }).then(r => r.json());
      if (res.success) {
        currentUser = res.user;
        init();
      } else {
        const err = document.getElementById('reg-error');
        err.textContent = res.message;
        err.style.display = 'block';
      }
    }

    async function handleLogin(e) {
      e.preventDefault();
      const fd = new FormData();
      fd.append('action', 'login');
      fd.append('email', document.getElementById('login-email').value);
      fd.append('password', document.getElementById('login-pass').value);
      
      const res = await fetch('b2c.php', { method: 'POST', body: fd }).then(r => r.json());
      if (res.success) {
        currentUser = res.user;
        init();
      } else {
        const err = document.getElementById('login-error');
        err.textContent = res.message;
        err.style.display = 'block';
      }
    }

    async function updateProfile(e) {
      e.preventDefault();
      const fd = new FormData();
      fd.append('action', 'update_profile');
      fd.append('first_name', document.getElementById('prof-fname').value);
      fd.append('last_name', document.getElementById('prof-lname').value);
      fd.append('phone', document.getElementById('prof-phone').value);
      fd.append('street', document.getElementById('prof-street').value);
      fd.append('city', document.getElementById('prof-city').value);
      fd.append('zip_code', document.getElementById('prof-zip').value);
      
      const res = await fetch('b2c.php', { method: 'POST', body: fd }).then(r => r.json());
      showToast(res.message);
      if (res.success) setTimeout(() => location.reload(), 650);
    }

    async function updatePassword(e) {
      e.preventDefault();
      const fd = new FormData();
      fd.append('action', 'update_password');
      fd.append('current_password', document.getElementById('curr-pass').value);
      fd.append('new_password', document.getElementById('new-pass').value);
      
      const res = await fetch('b2c.php', { method: 'POST', body: fd }).then(r => r.json());
      showToast(res.message);
      if (res.success) e.target.reset();
    }

    function renderCategoryBar() {
      const bar = document.getElementById('category-bar');
      const allBtn = `<button class="cat-pill ${selectedCategory === 'all' ? 'active' : ''}" onclick="selectCategory('all')">All Items <span class="cat-count">${PRODUCTS.length}</span></button>`;
      const catBtns = CATEGORIES.map(c => {
        const count = PRODUCTS.filter(p => String(p.category_id) === String(c.id)).length;
        return `<button class="cat-pill ${String(selectedCategory) === String(c.id) ? 'active' : ''}" onclick="selectCategory('${c.id}')">${c.category_name} <span class="cat-count">${count}</span></button>`;
      }).join('');
      bar.innerHTML = allBtn + catBtns;
    }

    function selectCategory(catId) {
      selectedCategory = catId;
      renderCategoryBar();
      renderProducts();
    }

    function renderProducts() {
      const q = document.getElementById('search-input').value.toLowerCase();
      const filtered = PRODUCTS.filter(p => {
        const matchesCat = selectedCategory === 'all' || String(p.category_id) === String(selectedCategory);
        const matchesSearch = p.product_name.toLowerCase().includes(q) || p.category_name.toLowerCase().includes(q);
        return matchesCat && matchesSearch;
      });
      
      document.getElementById('product-grid').innerHTML = filtered.map(p => {
        const stock = Number(p.stock_quantity);
        const isOut = stock <= 0;
        const isLow = stock > 0 && stock <= 5;
        let stockBadge = `<span class="p-stock in">${stock} in stock</span>`;
        if (isOut) stockBadge = `<span class="p-stock out">Sold Out</span>`;
        else if (isLow) stockBadge = `<span class="p-stock low">Only ${stock} left</span>`;

        return `
          <div class="product-card ${isOut ? 'sold-out' : ''}">
            ${renderProductMedia(p)}
            <div class="p-top">
              <span class="p-cat">${p.category_name}</span>
              ${stockBadge}
            </div>
            <div class="p-name">${p.product_name}</div>
            <div class="p-exp" title="${escapeAttr(formatExpiration(p.expiration_date))}"><i class="fa-regular fa-calendar-check"></i> <span>${formatExpiration(p.expiration_date)}</span></div>
            <div class="p-price-row">
              <span class="p-price">${formatPrice(p.retail_price)}</span>
              <span class="p-uom">per ${p.uom}</span>
            </div>
            <div class="order-controls">
              <div class="qty-stepper">
                <button type="button" class="qty-btn" ${isOut ? 'disabled' : ''} onclick="adjustCardQty(${p.id}, -1, ${stock})">−</button>
                <input type="number" class="qty-input" id="card-qty-${p.id}" value="${isOut ? 0 : 1}" min="1" max="${stock}" ${isOut ? 'disabled' : ''} onchange="clampCardQty(${p.id}, ${stock})">
                <button type="button" class="qty-btn" ${isOut ? 'disabled' : ''} onclick="adjustCardQty(${p.id}, 1, ${stock})">+</button>
              </div>
              <button type="button" class="add-kiosk-btn" ${isOut ? 'disabled' : ''} onclick="addToCart(${p.id})">
                <i class="fa-solid fa-plus"></i> Add
              </button>
            </div>
          </div>
        `;
      }).join('') || '<p style="color:var(--muted); grid-column:1/-1; text-align:center; padding:48px;">No matching items found in this category.</p>';
    }

    function adjustCardQty(id, delta, maxStock) {
      const input = document.getElementById(`card-qty-${id}`);
      if (!input) return;
      let val = (parseInt(input.value, 10) || 1) + delta;
      if (val < 1) val = 1;
      if (val > maxStock) val = maxStock;
      input.value = val;
    }

    function clampCardQty(id, maxStock) {
      const input = document.getElementById(`card-qty-${id}`);
      if (!input) return;
      let val = parseInt(input.value, 10) || 1;
      if (val < 1) val = 1;
      if (val > maxStock) val = maxStock;
      input.value = val;
    }

    function addToCart(id) {
      const prod = PRODUCTS.find(p => p.id == id);
      if (!prod || prod.stock_quantity <= 0) return;

      const input = document.getElementById(`card-qty-${id}`);
      const addQty = input ? Math.max(1, parseInt(input.value, 10) || 1) : 1;
      const existing = cart.find(item => item.id == id);

      if (existing) {
        existing.qty = Math.min(Number(prod.stock_quantity), existing.qty + addQty);
        existing.image_url = prod.image_url || '';
        existing.expiration_date = prod.expiration_date || '';
      } else {
        cart.push({
          id: prod.id,
          name: prod.product_name,
          image_url: prod.image_url || '',
          expiration_date: prod.expiration_date || '',
          price: Number(prod.retail_price),
          uom: prod.uom,
          qty: Math.min(Number(prod.stock_quantity), addQty),
          max: Number(prod.stock_quantity)
        });
      }

      if (input) input.value = 1;
      saveCart();
      showToast(`Added ${addQty}x ${prod.product_name} to order tray`);
    }

    function updateCartItemQty(id, delta) {
      const item = cart.find(i => i.id == id);
      if (!item) return;
      const next = item.qty + delta;
      if (next <= 0) {
        removeCartItem(id);
        return;
      }
      item.qty = Math.min(item.max, next);
      saveCart();
      renderCart();
    }

    function setCartItemQty(id, rawVal) {
      const item = cart.find(i => i.id == id);
      if (!item) return;
      let val = parseInt(rawVal, 10);
      if (isNaN(val) || val <= 0) {
        removeCartItem(id);
        return;
      }
      item.qty = Math.min(item.max, val);
      saveCart();
      renderCart();
    }

    function removeCartItem(id) {
      cart = cart.filter(i => i.id != id);
      saveCart();
      renderCart();
    }

    function saveCart() {
      localStorage.setItem('mki_b2c_cart', JSON.stringify(cart));
      updateCartUI();
    }

    function updateCartUI() {
      const count = cart.reduce((s, i) => s + i.qty, 0);
      const subtotal = cart.reduce((s, i) => s + (i.price * i.qty), 0);

      const badge = document.getElementById('cart-badge');
      badge.textContent = count;
      badge.style.display = count > 0 ? 'grid' : 'none';

      document.getElementById('tray-count').textContent = `${count} ${count === 1 ? 'Item' : 'Items'}`;
      document.getElementById('tray-total').textContent = formatPrice(subtotal);

      const isShopActive = document.getElementById('shop-view').classList.contains('active');
      updateKioskTrayVisibility(isShopActive ? 'shop' : '');
    }

    function renderCart() {
      const list = document.getElementById('cart-list'), layout = document.getElementById('cart-layout'), empty = document.getElementById('cart-empty');
      if (cart.length === 0) { layout.style.display = 'none'; empty.style.display = 'block'; return; }
      layout.style.display = 'grid'; empty.style.display = 'none';

      let subtotal = 0;
      list.innerHTML = cart.map(i => {
        const lineTotal = i.price * i.qty;
        subtotal += lineTotal;
        const thumbHtml = i.image_url
          ? `<img src="${escapeAttr(i.image_url)}" alt="${escapeAttr(i.name)}" class="cart-thumb" onerror="this.outerHTML='<div class=\\'cart-thumb\\'><i class=\\'fa-regular fa-image\\'></i></div>';">`
          : `<div class="cart-thumb"><i class="fa-regular fa-image"></i></div>`;

        return `
          <div class="cart-item">
            <div style="display:flex; align-items:center; gap:12px; flex:1; min-width:200px;">
              ${thumbHtml}
              <div style="min-width:0;">
                <strong style="word-break:break-word; font-size:14.5px;">${i.name}</strong><br>
                <small style="color:var(--muted)">${formatExpiration(i.expiration_date)} · ${formatPrice(i.price)} / ${i.uom}</small>
              </div>
            </div>
            <div class="cart-actions">
              <div class="qty-stepper" style="height:36px;">
                <button type="button" class="qty-btn" style="width:30px;" onclick="updateCartItemQty(${i.id}, -1)">−</button>
                <input type="number" class="qty-input" style="width:40px;" value="${i.qty}" min="1" max="${i.max}" onchange="setCartItemQty(${i.id}, this.value)">
                <button type="button" class="qty-btn" style="width:30px;" onclick="updateCartItemQty(${i.id}, 1)">+</button>
              </div>
              <strong class="tabular" style="min-width:92px; text-align:right; font-size:14.5px;">${formatPrice(lineTotal)}</strong>
              <button type="button" class="remove-btn" title="Remove item" onclick="removeCartItem(${i.id})"><i class="fa-solid fa-trash"></i></button>
            </div>
          </div>
        `;
      }).join('');
      document.getElementById('cart-subtotal').textContent = formatPrice(subtotal);
      document.getElementById('cart-total').textContent = formatPrice(subtotal + 150);
    }

    function togglePayment(type) {
      document.querySelectorAll('.payment-box').forEach(b => b.classList.remove('active'));
      document.getElementById(`pay-${type}`).classList.add('active');
    }

    function renderCheckout() {
      if (cart.length === 0) { navigate('cart'); return; }
      let subtotal = cart.reduce((s, i) => s + (i.price * i.qty), 0);
      document.getElementById('chk-items').innerHTML = cart.map(i => `<div style="display:flex; justify-content:space-between; gap:10px;"><span>${i.qty}× ${i.name}</span><strong style="white-space:nowrap;">${formatPrice(i.price * i.qty)}</strong></div>`).join('');
      document.getElementById('chk-subtotal').textContent = formatPrice(subtotal);
      document.getElementById('chk-total').textContent = formatPrice(subtotal + 150);
    }

    async function placeOrder() {
      const address = document.getElementById('chk-address').value.trim();
      const city = document.getElementById('chk-city').value.trim();
      const zip = document.getElementById('chk-zip').value.trim();
      const payRadio = document.querySelector('input[name="payment_category"]:checked');
      const err = document.getElementById('checkout-error');

      if (!address || !city || !zip || !payRadio) {
        err.textContent = 'Please fill out all delivery and payment details.';
        err.style.display = 'block';
        return;
      }

      const cat = payRadio.value;
      let provider = '', reference = '';
      if (cat === 'E-Wallet') {
        provider = document.getElementById('ewallet-provider').value;
        reference = document.getElementById('ewallet-ref').value.trim();
      } else if (cat === 'E-Bank') {
        provider = document.getElementById('ebank-provider').value;
        reference = document.getElementById('ebank-ref').value.trim();
      }

      const fd = new FormData();
      fd.append('action', 'checkout');
      fd.append('address', address);
      fd.append('city', city);
      fd.append('zip', zip);
      fd.append('payment_category', cat);
      fd.append('provider', provider);
      fd.append('reference', reference);
      cart.forEach((item, index) => {
        fd.append(`cart[${index}][id]`, item.id);
        fd.append(`cart[${index}][qty]`, item.qty);
      });

      const res = await fetch('b2c.php', { method: 'POST', body: fd }).then(r => r.json());
      if (res.success) {
        localStorage.removeItem('mki_b2c_cart');
        cart = [];
        alert('Order placed successfully! Order Number: ' + res.order_number + '\nOnline payments remain Pending until verification.');
        navigate('orders');
        location.reload();
      } else {
        err.textContent = res.message;
        err.style.display = 'block';
      }
    }

    init();
  </script>
</body>
</html>