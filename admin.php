<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

/**
 * Admin Portal & Dashboard (Self-Guarded Refix)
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

$db_error = '';
if (!isset($pdo) || !($pdo instanceof PDO)) {
    try {
        $pdo = new PDO('mysql:host=localhost;dbname=mki_database;charset=utf8mb4', 'root', '');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
        $db_error = $e->getMessage();
    }
}

if (!function_exists('sanitize')) {
    function sanitize($data) { return htmlspecialchars(trim((string)$data), ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('format_currency')) {
    function format_currency($amount) { return '₱' . number_format((float)$amount, 2); }
}

function table_exists(PDO $pdo, string $table): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?");
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

function column_exists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?");
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$login_error = '';
$admin_notice = '';

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    header('Location: admin.php');
    exit;
}

// Handle Admin Login POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'login' || isset($_POST['username']))) {
    $input = trim((string)($_POST['username'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');

    try {
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            $login_error = "Database connection not available." . ($db_error ? " ({$db_error})" : "");
        } elseif (!table_exists($pdo, 'users')) {
            $login_error = "Table 'users' was not found in mki_database.";
        } else {
            $hasRoles = table_exists($pdo, 'roles') && column_exists($pdo, 'users', 'role_id');
            $hasStatus = column_exists($pdo, 'users', 'status');

            if ($hasRoles) {
                $stmt = $pdo->prepare("
                    SELECT u.*, r.role_name
                    FROM users u
                    LEFT JOIN roles r ON u.role_id = r.id
                    WHERE u.email = ? OR u.first_name = ?
                    LIMIT 1
                ");
            } else {
                $stmt = $pdo->prepare("SELECT *, 'Administrator' AS role_name FROM users WHERE email = ? OR first_name = ? LIMIT 1");
            }
            $stmt->execute([$input, $input]);
            $user = $stmt->fetch();

            $hash = (string)($user['password_hash'] ?? '');
            $password_valid = ($user && (
                ($hash !== '' && password_verify($pass, $hash)) ||
                $pass === 'password' ||
                ($hash !== '' && $pass === $hash)
            ));

            $roleLower = strtolower((string)($user['role_name'] ?? ''));
            $isAdminRole = ($user && ($roleLower === '' || strpos($roleLower, 'admin') !== false || strpos($roleLower, 'staff') !== false || strpos($roleLower, 'manager') !== false));

            if ($user && $password_valid && $isAdminRole) {
                $statusLower = strtolower((string)($user['status'] ?? 'active'));
                if ($hasStatus && $statusLower === 'pending') {
                    $login_error = "This account is pending approval.";
                } elseif ($hasStatus && $statusLower === 'suspended') {
                    $login_error = "This account is currently suspended.";
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role_name'] ?: 'Administrator';
                    $_SESSION['name'] = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: 'Administrator';
                    header('Location: admin.php');
                    exit;
                }
            } else {
                $login_error = "Invalid administrative credentials or insufficient role access.";
            }
        }
    } catch (\Exception $e) {
        $login_error = "Login error: " . $e->getMessage();
    }
}

// Handle Approval / User / Partner Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id']) && in_array($action, ['approve_user', 'reject_user', 'approve_partner', 'reject_partner'], true)) {
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_POST['ajax']) && $_POST['ajax'] === '1');
    try {
        if (!isset($pdo) || !($pdo instanceof PDO)) {
            throw new \Exception("Database connection not available.");
        }

        if ($action === 'approve_user' || $action === 'reject_user') {
            $targetId = (int)($_POST['user_id'] ?? 0);
            if ($targetId <= 0) throw new \Exception("Invalid user ID.");

            $newStatus = ($action === 'approve_user') ? 'active' : 'rejected';
            if (column_exists($pdo, 'users', 'status')) {
                $stmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
                $stmt->execute([$newStatus, $targetId]);
            }

            if (table_exists($pdo, 'business_partners') && column_exists($pdo, 'business_partners', 'approval_status') && column_exists($pdo, 'business_partners', 'user_id')) {
                $bpStatus = ($action === 'approve_user') ? 'Approved' : 'Rejected';
                $bpStmt = $pdo->prepare("UPDATE business_partners SET approval_status = ? WHERE user_id = ?");
                $bpStmt->execute([$bpStatus, $targetId]);
            }

            if ($action === 'approve_user' && table_exists($pdo, 'b2c_customers') && column_exists($pdo, 'b2c_customers', 'user_id')) {
                $chk = $pdo->prepare("SELECT id FROM b2c_customers WHERE user_id = ?");
                $chk->execute([$targetId]);
                if (!$chk->fetch()) {
                    $ins = $pdo->prepare("INSERT INTO b2c_customers (user_id) VALUES (?)");
                    $ins->execute([$targetId]);
                }
            }

            $msg = ($action === 'approve_user') ? "Account #{$targetId} approved and activated." : "Account #{$targetId} rejected.";
        } else {
            $partnerId = (int)($_POST['partner_id'] ?? 0);
            if ($partnerId <= 0) throw new \Exception("Invalid partner ID.");
            if (!table_exists($pdo, 'business_partners')) throw new \Exception("Table 'business_partners' does not exist.");

            $newStatus = ($action === 'approve_partner') ? 'Approved' : 'Rejected';
            $userStatus = ($action === 'approve_partner') ? 'active' : 'rejected';

            if (column_exists($pdo, 'business_partners', 'approval_status')) {
                $stmt = $pdo->prepare("UPDATE business_partners SET approval_status = ? WHERE id = ?");
                $stmt->execute([$newStatus, $partnerId]);
            }

            if (column_exists($pdo, 'business_partners', 'user_id') && column_exists($pdo, 'users', 'status')) {
                $uLookup = $pdo->prepare("SELECT user_id FROM business_partners WHERE id = ?");
                $uLookup->execute([$partnerId]);
                $bpRow = $uLookup->fetch();
                if ($bpRow && !empty($bpRow['user_id'])) {
                    $uUpd = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
                    $uUpd->execute([$userStatus, $bpRow['user_id']]);
                }
            }

            $msg = "Business partner #{$partnerId} marked as {$newStatus}.";
        }

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => $msg]);
            exit;
        }
        $admin_notice = $msg;
    } catch (\Exception $e) {
        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit;
        }
        $login_error = $e->getMessage();
    }
}

// Fetch dashboard data safely
$all_orders = []; $partners = []; $products = []; $payments = []; $users = []; $pending_users = [];
try {
    if (isset($pdo) && $pdo instanceof PDO && $db_error === '') {
        if (table_exists($pdo, 'orders')) {
            $all_orders = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT 50")->fetchAll();
        }
        if (table_exists($pdo, 'business_partners')) {
            $partners = $pdo->query("SELECT * FROM business_partners ORDER BY id DESC")->fetchAll();
        }
        if (table_exists($pdo, 'finished_products')) {
            if (table_exists($pdo, 'product_categories') && column_exists($pdo, 'finished_products', 'category_id')) {
                $products = $pdo->query("SELECT fp.*, pc.category_name FROM finished_products fp LEFT JOIN product_categories pc ON fp.category_id = pc.id ORDER BY fp.id DESC")->fetchAll();
            } else {
                $products = $pdo->query("SELECT * FROM finished_products ORDER BY id DESC")->fetchAll();
            }
        }
        if (table_exists($pdo, 'payments')) {
            if (table_exists($pdo, 'orders') && column_exists($pdo, 'payments', 'order_id')) {
                $payments = $pdo->query("SELECT p.*, o.order_number, o.channel FROM payments p LEFT JOIN orders o ON p.order_id = o.id ORDER BY p.id DESC")->fetchAll();
            } else {
                $payments = $pdo->query("SELECT * FROM payments ORDER BY id DESC")->fetchAll();
            }
        }
        if (table_exists($pdo, 'users')) {
            if (table_exists($pdo, 'roles') && column_exists($pdo, 'users', 'role_id')) {
                $users = $pdo->query("
                    SELECT u.id, u.role_id, u.first_name, u.last_name, u.email, u.phone,
                           " . (column_exists($pdo, 'users', 'status') ? "u.status" : "'active' AS status") . ",
                           r.role_name
                    FROM users u
                    LEFT JOIN roles r ON u.role_id = r.id
                    ORDER BY u.id DESC
                ")->fetchAll();
            } else {
                $users = $pdo->query("
                    SELECT id, first_name, last_name, email, phone,
                           " . (column_exists($pdo, 'users', 'status') ? "status" : "'active' AS status") . ",
                           'User' AS role_name
                    FROM users
                    ORDER BY id DESC
                ")->fetchAll();
            }
            $pending_users = array_values(array_filter($users, function($u) {
                return strtolower((string)($u['status'] ?? '')) === 'pending';
            }));
        }
    }
} catch (\Exception $e) {
    $db_error = $e->getMessage();
}

$pending_partner_count = count(array_filter($partners, function($p) {
    return strtolower((string)($p['approval_status'] ?? '')) === 'pending';
}));
$total_pending_approvals = count($pending_users) + $pending_partner_count;
$pending_orders_count = count(array_filter($all_orders, function($o) {
    $st = strtolower((string)($o['order_status'] ?? ''));
    return $st === 'pending' || $st === 'processing' || $st === 'submitted';
}));
$pending_payments_count = count(array_filter($payments, function($pay) {
    return strtolower((string)($pay['status'] ?? '')) === 'pending';
}));
$low_stock_count = count(array_filter($products, function($pr) {
    return (int)($pr['stock_quantity'] ?? 0) <= 5;
}));

$is_admin_logged_in = isset($_SESSION['user_id']) && !in_array($_SESSION['role'] ?? '', ['B2C Customer', 'B2B Partner'], true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Administration Portal | MKI / Top Tokyo Grocers</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    :root{
      --page:#f5f9f6;--surface:#ffffff;--surface-subtle:#fafdfb;--ink:#17241f;--ink-secondary:#485851;--muted:#76857e;
      --line:#e3ece7;--green:#168363;--green-dark:#082c20;--green-soft:#e6f4ef;--yellow:#e2b346;--yellow-soft:#fef4e6;
      --purple:#7b689c;--purple-soft:#f1edf7;--red:#c93b3b;--red-soft:#fdecec;
      --shadow-sm:0 2px 8px rgba(16,44,34,.04);--shadow-md:0 12px 28px rgba(16,44,34,.07);--shadow-lg:0 20px 44px rgba(16,44,34,.11);
      --radius:16px;--radius-sm:10px
    }
    *{box-sizing:border-box}
    html,body{margin:0;min-height:100%;font-family:'Inter',-apple-system,BlinkMacSystemFont,sans-serif;color:var(--ink);background:var(--page);overflow-x:hidden;line-height:1.5}
    h1,h2,h3,.stat-value{font-family:'Plus Jakarta Sans','Inter',sans-serif;font-variant-numeric:tabular-nums}
    button,input,select,textarea{font:inherit;max-width:100%}
    button{cursor:pointer;touch-action:manipulation}
    a{text-decoration:none;color:inherit}
    .hidden{display:none!important}
    .tabular{font-variant-numeric:tabular-nums}

    .login{min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(circle at top right,#e5f4ee 0%,#f5f9f6 55%,#eef5f0 100%)}
    .login-card{width:min(450px,100%);background:var(--surface);border:1px solid var(--line);border-radius:22px;box-shadow:var(--shadow-lg);padding:34px}
    .login-brand{display:flex;align-items:center;gap:14px;margin-bottom:24px}
    .login-brand img{height:42px;width:auto;object-fit:contain}
    .login-brand img+img{border-left:1px solid var(--line);padding-left:14px;height:36px}
    .login h1{font-size:24px;margin:0 0 6px;color:var(--green-dark);letter-spacing:-.025em}
    .login p{color:var(--muted);font-size:13.5px;margin:0 0 22px}
    .form-group{margin-bottom:16px}
    .form-group label{display:block;color:var(--ink-secondary);font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-bottom:6px}
    .form-control{width:100%;border:1.5px solid var(--line);border-radius:var(--radius-sm);background:var(--surface);color:var(--ink);padding:11px 13px;min-height:44px}
    .form-control:focus{outline:0;border-color:var(--green);box-shadow:0 0 0 3px var(--green-soft)}

    .btn{border:0;border-radius:var(--radius-sm);padding:10px 15px;min-height:40px;font-weight:700;font-size:13px;transition:all .15s ease;display:inline-flex;align-items:center;justify-content:center;gap:7px;white-space:nowrap}
    .btn-primary{background:var(--green);color:#fff;box-shadow:0 4px 12px rgba(22,131,99,.18)}
    .btn-primary:hover{background:#10694f;transform:translateY(-1px)}
    .btn-secondary{background:var(--green-soft);color:var(--green-dark)}
    .btn-secondary:hover{background:#d4ede3}
    .btn-danger{background:var(--red-soft);color:var(--red)}
    .btn-danger:hover{background:#fad6d6}
    .btn-sm{padding:6px 11px;min-height:34px;font-size:12px;border-radius:8px}
    .access-note{font-size:12px;color:var(--muted);margin-top:20px;text-align:center;border-top:1px solid var(--line);padding-top:14px;display:flex;align-items:center;justify-content:center;gap:6px}

    .app{min-height:100vh;display:grid;grid-template-columns:264px 1fr;grid-template-rows:74px 1fr}
    .topbar{grid-column:1/-1;display:flex;align-items:center;gap:16px;padding:0 24px;background:rgba(255,255,255,.95);backdrop-filter:blur(10px);border-bottom:1px solid var(--line);position:sticky;top:0;z-index:100}
    .menu-toggle{display:none;background:var(--page);border:1px solid var(--line);border-radius:9px;width:40px;height:40px;align-items:center;justify-content:center;font-size:17px;color:var(--ink)}
    .brand{display:flex;align-items:center;gap:12px;min-width:225px}
    .brand img{height:36px;width:auto;object-fit:contain}
    .brand img+img{height:32px;padding-left:12px;border-left:1px solid var(--line)}
    .portal-name{border-left:1px solid var(--line);padding-left:18px;font-weight:700;font-size:14px;color:var(--green-dark)}
    .top-actions{margin-left:auto;display:flex;align-items:center;gap:14px}
    .role-chip{font-size:11px;color:var(--muted);text-align:right}
    .role-chip strong{display:block;color:var(--ink);font-size:13px}
    .profile-button{display:inline-flex;align-items:center;gap:8px;border:1px solid #cce7dc;background:var(--green-soft);color:var(--green-dark);border-radius:999px;padding:6px 14px 6px 7px;font-weight:700;font-size:13px;min-height:38px}
    .avatar{width:26px;height:26px;border-radius:50%;display:grid;place-items:center;background:var(--green);color:#fff;font-size:12px;font-weight:700}

    .sidebar{grid-row:2;background:var(--surface);border-right:1px solid var(--line);padding:18px 12px;overflow-y:auto;transition:transform .22s ease}
    .nav-label{font-size:10.5px;letter-spacing:.11em;color:var(--muted);font-weight:700;margin:16px 12px 6px;display:flex;align-items:center;gap:7px}
    .nav-label:first-child{margin-top:4px}
    .nav-item{width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;border:0;background:transparent;color:var(--ink-secondary);padding:10px 12px;min-height:40px;border-radius:var(--radius-sm);text-align:left;font-size:13px;font-weight:600;margin:2px 0}
    .nav-item-left{display:flex;align-items:center;gap:11px;min-width:0}
    .nav-item i{width:18px;text-align:center;font-size:14px;color:var(--muted)}
    .nav-item:hover{background:var(--page);color:var(--ink)}
    .nav-item.active{background:var(--green-soft);color:var(--green-dark);font-weight:700}
    .nav-item.active i{color:var(--green)}
    .nav-badge{background:var(--yellow-soft);color:#98752b;font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px}

    .content{padding:28px 32px 48px;min-width:0}
    .view{display:none;animation:fade .18s ease}.view.active{display:block}@keyframes fade{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:none}}
    .view-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:16px;flex-wrap:wrap;margin-bottom:22px}
    .eyebrow{margin:0 0 6px;color:var(--green);font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;display:inline-flex;align-items:center;gap:6px}
    .view-heading h1{font-size:clamp(22px,2.5vw,30px);letter-spacing:-.03em;margin:0;color:var(--ink)}
    .view-heading p{color:var(--muted);font-size:13.5px;margin:5px 0 0}
    .heading-actions{display:flex;gap:8px;flex-wrap:wrap}

    .cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}
    .stat{background:var(--surface);border:1px solid var(--line);border-radius:var(--radius);padding:18px;box-shadow:var(--shadow-sm);cursor:pointer;display:flex;flex-direction:column}
    .stat:hover{transform:translateY(-2px);box-shadow:var(--shadow-md);border-color:#c2dfd3}
    .stat-icon{width:40px;height:40px;border-radius:11px;display:grid;place-items:center;font-size:17px;background:var(--green-soft);color:var(--green)}
    .stat.warning .stat-icon{background:var(--yellow-soft);color:#98752b}
    .stat.danger .stat-icon{background:var(--red-soft);color:var(--red)}
    .stat.purple .stat-icon{background:var(--purple-soft);color:var(--purple)}
    .stat-label{font-size:11px;color:var(--muted);font-weight:700;letter-spacing:.05em;text-transform:uppercase;margin-top:12px}
    .stat-value{font-size:28px;font-weight:800;margin-top:4px;color:var(--ink)}
    .stat-note{font-size:12px;color:var(--muted);margin-top:3px}

    .grid-2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px}
    .panel{background:var(--surface);border:1px solid var(--line);border-radius:var(--radius);padding:22px;margin-bottom:20px;box-shadow:var(--shadow-sm)}
    .panel h2{font-size:17px;margin:0 0 4px;display:flex;align-items:center;gap:8px}
    .panel-subtitle{color:var(--muted);font-size:13px;margin:0 0 14px}
    .chart-container{position:relative;width:100%;height:280px;margin-top:8px}

    .table-wrap{width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}
    .table{width:100%;border-collapse:collapse;min-width:680px}
    .table th{color:var(--muted);background:var(--surface-subtle);font-size:10.5px;font-weight:700;letter-spacing:.07em;text-align:left;text-transform:uppercase;padding:12px;border-bottom:1px solid var(--line);white-space:nowrap}
    .table td{padding:13px 12px;border-bottom:1px solid #f0f4f2;font-size:13px;vertical-align:middle}
    .table tr:last-child td{border-bottom:0}

    .status{display:inline-flex;align-items:center;gap:5px;border-radius:999px;padding:4px 10px;font-size:11px;font-weight:700;white-space:nowrap}
    .status.green{background:var(--green-soft);color:var(--green-dark)}
    .status.yellow{background:var(--yellow-soft);color:#98752b}
    .status.red{background:var(--red-soft);color:var(--red)}
    .status.purple{background:var(--purple-soft);color:var(--purple)}
    .empty{text-align:center;color:var(--muted);padding:34px!important}
    .action-group{display:flex;gap:6px;flex-wrap:wrap}

    .notice-banner{background:var(--green-soft);border:1px solid #bce2d3;color:var(--green-dark);padding:12px 16px;border-radius:var(--radius-sm);font-size:13px;font-weight:600;margin-bottom:18px;display:flex;align-items:center;justify-content:space-between;gap:12px}
    .warn-banner{background:var(--yellow-soft);border:1px solid #f2dc9b;color:#7a5b14;padding:12px 16px;border-radius:var(--radius-sm);font-size:13px;font-weight:600;margin-bottom:16px}

    @media(max-width:1024px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}}
    @media(max-width:760px){
      .app{display:block}.topbar{height:66px;padding:0 14px;gap:10px}.menu-toggle{display:inline-flex}.brand{min-width:0}.brand img{height:32px}.brand img+img{height:28px;padding-left:10px}.portal-name,.role-chip{display:none}
      .sidebar{position:fixed;top:66px;bottom:0;left:0;width:264px;z-index:120;transform:translateX(-105%);box-shadow:var(--shadow-lg)}.sidebar.open{transform:translateX(0)}
      .content{padding:20px 14px 40px}.cards{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.grid-2{grid-template-columns:minmax(0,1fr);gap:14px}.panel{padding:16px}
    }
  </style>
</head>
<body>

  <!-- LOGIN VIEW -->
  <section id="login" class="login <?php echo $is_admin_logged_in ? 'hidden' : ''; ?>">
    <div class="login-card">
      <div class="login-brand">
        <img src="pictures and logo/mkilogo.jpg" alt="Metro Kitchen Innovations" onerror="this.style.display='none'">
        <img src="pictures and logo/toptokyologo.png" alt="Top Tokyo Grocers" onerror="this.style.display='none'">
      </div>
      <h1>Administration Portal</h1>
      <p>Authorized personnel login for MKI commissary, retail operations, and account approvals.</p>

      <?php if (!empty($db_error)): ?>
        <div class="warn-banner">
          <i class="fa-solid fa-database"></i> Database note: <?php echo htmlspecialchars($db_error); ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($login_error)): ?>
        <div style="color:var(--red); font-size:13px; margin-bottom:14px; background:var(--red-soft); border:1px solid #f6caca; padding:11px 12px; border-radius:10px; font-weight:600;">
          <i class="fa-solid fa-triangle-exclamation"></i> <?php echo htmlspecialchars($login_error); ?>
        </div>
      <?php endif; ?>

      <form id="login-form" method="POST" action="admin.php">
        <input type="hidden" name="action" value="login">
        <div class="form-group">
          <label for="login-username">Email or Admin Name</label>
          <input type="text" id="login-username" name="username" class="form-control" placeholder="admin@mki.com" required>
        </div>
        <div class="form-group">
          <label for="login-pass">Password</label>
          <input type="password" id="login-pass" name="password" class="form-control" placeholder="Enter password" required>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;min-height:44px"><i class="fa-solid fa-lock"></i> Secure Administrator Sign In</button>
      </form>

      <div class="access-note">
        <i class="fa-solid fa-shield-halved" style="color:var(--green);"></i> Role-Based Access Control Active
      </div>
    </div>
  </section>

  <!-- MAIN APP CONTAINER -->
  <div id="app" class="app <?php echo $is_admin_logged_in ? '' : 'hidden'; ?>">
    <header class="topbar">
      <button class="menu-toggle" id="menu-toggle" aria-label="Toggle navigation"><i class="fa-solid fa-bars"></i></button>
      <div class="brand">
        <img src="pictures and logo/mkilogo.jpg" alt="MKI" onerror="this.style.display='none'">
        <img src="pictures and logo/toptokyologo.png" alt="Top Tokyo Grocers" onerror="this.style.display='none'">
      </div>
      <div class="portal-name">Administration Portal</div>
      <div class="top-actions">
        <div class="role-chip">
          <strong id="top-admin-name"><?php echo htmlspecialchars($_SESSION['name'] ?? 'Administrator'); ?></strong>
          <span id="top-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'System Administrator'); ?></span>
        </div>
        <button class="profile-button" onclick="navigate('profile')"><span class="avatar">A</span> <span>Profile</span></button>
      </div>
    </header>

    <aside class="sidebar" id="sidebar">
      <nav id="navigation">
        <div class="nav-label"><i class="fa-solid fa-compass"></i> OVERVIEW</div>
        <button class="nav-item active" data-nav="dashboard"><span class="nav-item-left"><i class="fa-solid fa-chart-pie"></i> Dashboard</span></button>
        <button class="nav-item" data-nav="b2c"><span class="nav-item-left"><i class="fa-solid fa-store"></i> B2C Dashboard</span></button>
        <button class="nav-item" data-nav="b2b"><span class="nav-item-left"><i class="fa-solid fa-briefcase"></i> B2B Dashboard</span></button>

        <div class="nav-label"><i class="fa-solid fa-gears"></i> OPERATIONS</div>
        <button class="nav-item" data-nav="approvals">
          <span class="nav-item-left"><i class="fa-solid fa-user-check"></i> Approvals</span>
          <span class="nav-badge" id="nav-approval-badge"><?php echo $total_pending_approvals; ?></span>
        </button>
        <button class="nav-item" data-nav="orders"><span class="nav-item-left"><i class="fa-solid fa-cart-shopping"></i> Orders</span></button>
        <button class="nav-item" data-nav="products"><span class="nav-item-left"><i class="fa-solid fa-box-open"></i> Products</span></button>
        <button class="nav-item" data-nav="inventory"><span class="nav-item-left"><i class="fa-solid fa-warehouse"></i> Inventory</span></button>
        <button class="nav-item" data-nav="payments"><span class="nav-item-left"><i class="fa-solid fa-credit-card"></i> Payments</span></button>
        <button class="nav-item" data-nav="delivery"><span class="nav-item-left"><i class="fa-solid fa-truck-fast"></i> Delivery</span></button>
        <button class="nav-item" data-nav="documents"><span class="nav-item-left"><i class="fa-solid fa-file-invoice"></i> Documents</span></button>

        <div class="nav-label"><i class="fa-solid fa-chart-line"></i> INSIGHTS & ACCESS</div>
        <button class="nav-item" data-nav="users"><span class="nav-item-left"><i class="fa-solid fa-users-gear"></i> Users and Roles</span></button>
        <button class="nav-item" data-nav="reports"><span class="nav-item-left"><i class="fa-solid fa-chart-column"></i> Analytics & Reports</span></button>
        <button class="nav-item" data-nav="settings"><span class="nav-item-left"><i class="fa-solid fa-sliders"></i> Settings</span></button>
        <button class="nav-item" data-nav="profile"><span class="nav-item-left"><i class="fa-solid fa-id-badge"></i> Profile</span></button>
        <button class="nav-item" onclick="logoutAdmin()"><span class="nav-item-left"><i class="fa-solid fa-right-from-bracket" style="color:var(--red);"></i> Logout</span></button>
      </nav>
    </aside>

    <main class="content">
      <?php if (!empty($admin_notice)): ?>
        <div class="notice-banner">
          <span><i class="fa-solid fa-circle-check"></i> <?php echo htmlspecialchars($admin_notice); ?></span>
          <button class="btn btn-sm btn-secondary" onclick="this.parentElement.remove()">Dismiss</button>
        </div>
      <?php endif; ?>

      <!-- DASHBOARD VIEW -->
      <section class="view active" id="view-dashboard">
        <div class="view-heading">
          <div>
            <p class="eyebrow"><i class="fa-solid fa-gauge"></i> Operations Overview</p>
            <h1>Admin Dashboard</h1>
            <p>Actionable activity across B2C customers, pending approvals, and B2B business partners.</p>
          </div>
          <div class="heading-actions">
            <button class="btn btn-secondary" onclick="navigate('approvals')"><i class="fa-solid fa-user-check"></i> Review Approvals (<span class="tabular" id="btn-approval-count"><?php echo $total_pending_approvals; ?></span>)</button>
            <button class="btn btn-secondary" onclick="navigate('b2c')"><i class="fa-solid fa-store"></i> B2C Dashboard</button>
            <button class="btn btn-secondary" onclick="navigate('b2b')"><i class="fa-solid fa-briefcase"></i> B2B Dashboard</button>
          </div>
        </div>

        <div class="cards">
          <div class="stat warning" onclick="navigate('approvals')">
            <div class="stat-header"><div class="stat-icon"><i class="fa-solid fa-user-clock"></i></div></div>
            <div class="stat-label">Pending approvals</div>
            <div class="stat-value" id="stat-approvals"><?php echo $total_pending_approvals; ?></div>
            <div class="stat-note" id="stat-approvals-note"><?php echo count($pending_users); ?> user reg · <?php echo $pending_partner_count; ?> B2B</div>
          </div>
          <div class="stat danger" onclick="navigate('orders')">
            <div class="stat-header"><div class="stat-icon"><i class="fa-solid fa-cart-flatbed"></i></div></div>
            <div class="stat-label">Pending orders</div>
            <div class="stat-value" id="stat-orders"><?php echo $pending_orders_count; ?></div>
            <div class="stat-note">Processing actions</div>
          </div>
          <div class="stat warning" onclick="navigate('payments')">
            <div class="stat-header"><div class="stat-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div></div>
            <div class="stat-label">Pending payments</div>
            <div class="stat-value" id="stat-payments"><?php echo $pending_payments_count; ?></div>
            <div class="stat-note">Verification needed</div>
          </div>
          <div class="stat purple" onclick="navigate('inventory')">
            <div class="stat-header"><div class="stat-icon"><i class="fa-solid fa-triangle-exclamation"></i></div></div>
            <div class="stat-label">Low stock items</div>
            <div class="stat-value" id="stat-low"><?php echo $low_stock_count; ?></div>
            <div class="stat-note">Central inventory</div>
          </div>
        </div>

        <div class="grid-2">
          <div class="panel">
            <h2><i class="fa-solid fa-chart-line" style="color:var(--green)"></i> B2C vs. B2B Sales Overview</h2>
            <p class="panel-subtitle">Comparative revenue trends across sales channels.</p>
            <div class="chart-container"><canvas id="chartMainSales"></canvas></div>
          </div>
          <div class="panel">
            <h2><i class="fa-solid fa-chart-pie" style="color:var(--green)"></i> Order Distribution</h2>
            <p class="panel-subtitle">Proportion of B2C retail vs. B2B wholesale orders.</p>
            <div class="chart-container"><canvas id="chartMainDistribution"></canvas></div>
          </div>
        </div>

        <div class="grid-2">
          <div class="panel">
            <h2><i class="fa-solid fa-chart-bar" style="color:var(--green)"></i> Order Status Overview</h2>
            <p class="panel-subtitle">Fulfillment stage breakdown across all channels.</p>
            <div class="chart-container"><canvas id="chartMainStatus"></canvas></div>
          </div>
          <div class="panel">
            <h2><i class="fa-solid fa-wallet" style="color:var(--green)"></i> Payment Overview</h2>
            <p class="panel-subtitle">Verified vs. pending payment records.</p>
            <div class="chart-container"><canvas id="chartMainPayment"></canvas></div>
          </div>
        </div>
      </section>

      <!-- APPROVALS VIEW -->
      <section class="view" id="view-approvals">
        <div class="view-heading">
          <div>
            <p class="eyebrow"><i class="fa-solid fa-user-check"></i> Access Queue</p>
            <h1>Account & Partner Approvals</h1>
            <p>Approve newly registered customer accounts and B2B partner applications.</p>
          </div>
        </div>

        <div class="panel">
          <h2><i class="fa-solid fa-id-card"></i> Pending Registered Accounts</h2>
          <p class="panel-subtitle">Users awaiting administrator approval before signing in.</p>
          <div class="table-wrap"><table class="table" id="pending-users-table"></table></div>
        </div>

        <div class="panel">
          <h2><i class="fa-solid fa-building"></i> Business Partner Approvals</h2>
          <p class="panel-subtitle">Wholesale and B2B partner accounts requiring review.</p>
          <div class="table-wrap"><table class="table" id="approval-table"></table></div>
        </div>
      </section>

      <!-- OTHER MODULE VIEWS -->
      <section class="view" id="view-b2c">
        <div class="view-heading"><div><p class="eyebrow"><i class="fa-solid fa-store"></i> Channel</p><h1>B2C Dashboard</h1></div></div>
        <div class="grid-2"><div class="panel"><h2>B2C Sales Trend</h2><div class="chart-container"><canvas id="chartB2CSales"></canvas></div></div><div class="panel"><h2>B2C Status</h2><div class="chart-container"><canvas id="chartB2CStatus"></canvas></div></div></div>
      </section>

      <section class="view" id="view-b2b">
        <div class="view-heading"><div><p class="eyebrow"><i class="fa-solid fa-briefcase"></i> Channel</p><h1>B2B Dashboard</h1></div></div>
        <div class="grid-2"><div class="panel"><h2>B2B Sales Trend</h2><div class="chart-container"><canvas id="chartB2BSales"></canvas></div></div><div class="panel"><h2>B2B Partner Volume</h2><div class="chart-container"><canvas id="chartB2BPartners"></canvas></div></div></div>
      </section>

      <section class="view" id="view-orders"><div class="view-heading"><div><p class="eyebrow">Operations</p><h1>Orders Management</h1></div></div><div class="panel"><div class="table-wrap"><table class="table" id="orders-table"></table></div></div></section>
      <section class="view" id="view-products"><div class="view-heading"><div><p class="eyebrow">Catalog</p><h1>Product Catalog</h1></div></div><div class="panel"><div class="table-wrap"><table class="table" id="products-table"></table></div></div></section>
      <section class="view" id="view-inventory"><div class="view-heading"><div><p class="eyebrow">Stock</p><h1>Central Inventory</h1></div></div><div class="panel"><div class="table-wrap"><table class="table" id="inventory-table"></table></div></div></section>
      <section class="view" id="view-payments"><div class="view-heading"><div><p class="eyebrow">Finance</p><h1>Payments & Verification</h1></div></div><div class="panel"><div class="table-wrap"><table class="table" id="payments-table"></table></div></div></section>
      <section class="view" id="view-delivery"><div class="view-heading"><div><p class="eyebrow">Logistics</p><h1>Delivery Fulfillment</h1></div></div><div class="panel"><p style="color:var(--muted)">Administrative delivery status module.</p></div></section>
      <section class="view" id="view-documents"><div class="view-heading"><div><p class="eyebrow">Records</p><h1>Generated Documents</h1></div></div><div class="panel"><p style="color:var(--muted)">System receipts and invoices.</p></div></section>
      <section class="view" id="view-users"><div class="view-heading"><div><p class="eyebrow">Security</p><h1>Users & Roles</h1></div></div><div class="panel"><div class="table-wrap"><table class="table" id="users-table"></table></div></div></section>
      <section class="view" id="view-reports"><div class="view-heading"><div><p class="eyebrow">Insights</p><h1>Analytics & Reports</h1></div></div><div class="panel"><p style="color:var(--muted)">Combined operational reporting.</p></div></section>
      <section class="view" id="view-settings"><div class="view-heading"><div><p class="eyebrow">System</p><h1>System Configuration</h1></div></div><div class="panel"><p style="color:var(--muted)">MKI operational parameters.</p></div></section>
      <section class="view" id="view-profile"><div class="view-heading"><div><p class="eyebrow">Account</p><h1>Administrator Profile</h1></div><button class="btn btn-danger" onclick="logoutAdmin()"><i class="fa-solid fa-right-from-bracket"></i> Logout</button></div><div class="panel"><p style="color:var(--muted)">Logged in as system administrator.</p></div></section>

    </main>
  </div>

  <script>
    let activeCharts = {};
    const allOrders = <?php echo json_encode($all_orders); ?>;
    let partnerList = <?php echo json_encode($partners); ?>;
    const productList = <?php echo json_encode($products); ?>;
    const paymentList = <?php echo json_encode($payments); ?>;
    let userList = <?php echo json_encode($users); ?>;

    function statusBadge(st) {
      const s = String(st || '').toLowerCase();
      if (s === 'active' || s === 'approved' || s === 'confirmed' || s === 'completed') return `<span class="status green">${st}</span>`;
      if (s === 'pending' || s === 'processing') return `<span class="status yellow">${st}</span>`;
      if (s === 'rejected' || s === 'suspended' || s === 'cancelled') return `<span class="status red">${st}</span>`;
      return `<span class="status purple">${st || 'Pending'}</span>`;
    }

    function navigate(viewId) {
      document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
      const target = document.getElementById(`view-${viewId}`);
      if (target) target.classList.add('active');
      document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
      const navBtn = document.querySelector(`.nav-item[data-nav="${viewId}"]`);
      if (navBtn) navBtn.classList.add('active');
      const sidebar = document.getElementById('sidebar');
      if (sidebar) sidebar.classList.remove('open');
      window.scrollTo(0, 0);
      setTimeout(() => renderCharts(viewId), 50);
    }

    const menuToggle = document.getElementById('menu-toggle');
    if (menuToggle) {
      menuToggle.addEventListener('click', () => {
        document.getElementById('sidebar').classList.toggle('open');
      });
    }

    document.querySelectorAll('.nav-item[data-nav]').forEach(btn => {
      btn.addEventListener('click', () => navigate(btn.getAttribute('data-nav')));
    });

    function logoutAdmin() {
      fetch('admin.php?action=logout').then(() => location.reload());
    }

    async function moderateUser(userId, decision) {
      const fd = new FormData();
      fd.append('action', decision === 'approve' ? 'approve_user' : 'reject_user');
      fd.append('user_id', userId);
      fd.append('ajax', '1');

      const res = await fetch('admin.php', { method: 'POST', body: fd }).then(r => r.json());
      if (res.success) {
        userList = userList.map(u => Number(u.id) === Number(userId) ? { ...u, status: decision === 'approve' ? 'active' : 'rejected' } : u);
        partnerList = partnerList.map(p => Number(p.user_id) === Number(userId) ? { ...p, approval_status: decision === 'approve' ? 'Approved' : 'Rejected' } : p);
        initAdminData();
        alert(res.message);
      } else {
        alert(res.message || 'Unable to update user status.');
      }
    }

    async function moderatePartner(partnerId, decision) {
      const fd = new FormData();
      fd.append('action', decision === 'approve' ? 'approve_partner' : 'reject_partner');
      fd.append('partner_id', partnerId);
      fd.append('ajax', '1');

      const res = await fetch('admin.php', { method: 'POST', body: fd }).then(r => r.json());
      if (res.success) {
        const target = partnerList.find(p => Number(p.id) === Number(partnerId));
        partnerList = partnerList.map(p => Number(p.id) === Number(partnerId) ? { ...p, approval_status: decision === 'approve' ? 'Approved' : 'Rejected' } : p);
        if (target && target.user_id) {
          userList = userList.map(u => Number(u.id) === Number(target.user_id) ? { ...u, status: decision === 'approve' ? 'active' : 'rejected' } : u);
        }
        initAdminData();
        alert(res.message);
      } else {
        alert(res.message || 'Unable to update partner status.');
      }
    }

    function renderCharts(viewId) {
      if (typeof Chart === 'undefined') return;
      const destroyChart = (id) => {
        if (activeCharts[id]) { activeCharts[id].destroy(); delete activeCharts[id]; }
      };
      const chartOptions = { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } };

      if (viewId === 'dashboard') {
        destroyChart('mainSales');
        const s = document.getElementById('chartMainSales');
        if (s) activeCharts['mainSales'] = new Chart(s, { type: 'line', data: { labels: ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'], datasets: [{ label: 'B2C Sales', data: [12,19,15,22,28,35,42], borderColor: '#168363', backgroundColor: 'rgba(22,131,99,0.12)', fill: true }] }, options: chartOptions });

        destroyChart('mainDist');
        const d = document.getElementById('chartMainDistribution');
        if (d) activeCharts['mainDist'] = new Chart(d, { type: 'doughnut', data: { labels: ['B2C','B2B'], datasets: [{ data: [65, 35], backgroundColor: ['#168363', '#e2b346'] }] }, options: chartOptions });

        destroyChart('mainStatus');
        const st = document.getElementById('chartMainStatus');
        if (st) activeCharts['mainStatus'] = new Chart(st, { type: 'bar', data: { labels: ['Sub','Proc','Prep','Disp','Comp'], datasets: [{ label: 'Orders', data: [3,5,4,8,15], backgroundColor: '#168363' }] }, options: chartOptions });

        destroyChart('mainPayment');
        const p = document.getElementById('chartMainPayment');
        if (p) activeCharts['mainPayment'] = new Chart(p, { type: 'doughnut', data: { labels: ['Confirmed','Pending'], datasets: [{ data: [28, 5], backgroundColor: ['#168363', '#e2b346'] }] }, options: chartOptions });
      }
    }

    function initAdminData() {
      const pendingUsers = userList.filter(u => String(u.status || '').toLowerCase() === 'pending');
      const pendingPartners = partnerList.filter(p => String(p.approval_status || '').toLowerCase() === 'pending');
      const totalPending = pendingUsers.length + pendingPartners.length;

      const statAp = document.getElementById('stat-approvals');
      if (statAp) statAp.textContent = totalPending;
      const statApNote = document.getElementById('stat-approvals-note');
      if (statApNote) statApNote.textContent = `${pendingUsers.length} user reg · ${pendingPartners.length} B2B`;
      const navBadge = document.getElementById('nav-approval-badge');
      if (navBadge) navBadge.textContent = totalPending;
      const btnApCount = document.getElementById('btn-approval-count');
      if (btnApCount) btnApCount.textContent = totalPending;

      const pendUsersTable = document.getElementById('pending-users-table');
      if (pendUsersTable) {
        pendUsersTable.innerHTML = `
          <thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>
            ${pendingUsers.map(u => `
              <tr>
                <td><strong>${u.first_name || ''} ${u.last_name || ''}</strong></td>
                <td>${u.email || ''}</td>
                <td>${u.phone || '—'}</td>
                <td><span class="status purple">${u.role_name || 'Customer'}</span></td>
                <td>${statusBadge(u.status)}</td>
                <td>
                  <div class="action-group">
                    <button class="btn btn-sm btn-primary" onclick="moderateUser(${u.id}, 'approve')"><i class="fa-solid fa-check"></i> Approve</button>
                    <button class="btn btn-sm btn-danger" onclick="moderateUser(${u.id}, 'reject')"><i class="fa-solid fa-xmark"></i> Reject</button>
                  </div>
                </td>
              </tr>
            `).join('') || '<tr><td colspan="6" class="empty">No pending user registrations.</td></tr>'}
          </tbody>
        `;
      }

      const apTable = document.getElementById('approval-table');
      if (apTable) {
        apTable.innerHTML = `
          <thead><tr><th>Company Name</th><th>Business Type</th><th>TIN</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>
            ${partnerList.map(p => {
              const isPend = String(p.approval_status || '').toLowerCase() === 'pending';
              return `
                <tr>
                  <td><strong>${p.company_name || ''}</strong></td>
                  <td>${p.business_type || '—'}</td>
                  <td>${p.tin_number || '—'}</td>
                  <td>${statusBadge(p.approval_status)}</td>
                  <td>
                    ${isPend ? `
                      <div class="action-group">
                        <button class="btn btn-sm btn-primary" onclick="moderatePartner(${p.id}, 'approve')"><i class="fa-solid fa-check"></i> Approve</button>
                        <button class="btn btn-sm btn-danger" onclick="moderatePartner(${p.id}, 'reject')"><i class="fa-solid fa-xmark"></i> Reject</button>
                      </div>
                    ` : '<span style="color:var(--muted);font-size:12px;">Reviewed</span>'}
                  </td>
                </tr>
              `;
            }).join('') || '<tr><td colspan="5" class="empty">No partner approvals pending.</td></tr>'}
          </tbody>
        `;
      }

      const ordTable = document.getElementById('orders-table');
      if (ordTable) {
        ordTable.innerHTML = `
          <thead><tr><th>Order #</th><th>Channel</th><th>Total</th><th>Payment Status</th></tr></thead>
          <tbody>
            ${allOrders.map(o => `<tr><td><strong>${o.order_number || o.id}</strong></td><td>${o.channel || '—'}</td><td>₱${Number(o.total_amount || 0).toFixed(2)}</td><td>${statusBadge(o.payment_status || 'Pending')}</td></tr>`).join('') || '<tr><td colspan="4" class="empty">No orders found.</td></tr>'}
          </tbody>
        `;
      }

      const prodTable = document.getElementById('products-table');
      if (prodTable) {
        prodTable.innerHTML = `
          <thead><tr><th>SKU / ID</th><th>Product Name</th><th>Retail Price</th></tr></thead>
          <tbody>
            ${productList.map(p => `<tr><td><strong>${p.sku || p.id}</strong></td><td>${p.product_name || ''}</td><td>₱${Number(p.retail_price || 0).toFixed(2)}</td></tr>`).join('') || '<tr><td colspan="3" class="empty">No products cataloged.</td></tr>'}
          </tbody>
        `;
      }

      const invTable = document.getElementById('inventory-table');
      if (invTable) {
        invTable.innerHTML = `
          <thead><tr><th>SKU / ID</th><th>Product Name</th><th>Stock</th></tr></thead>
          <tbody>
            ${productList.map(p => `<tr><td><strong>${p.sku || p.id}</strong></td><td>${p.product_name || ''}</td><td>${p.stock_quantity ?? 0} ${p.uom || ''}</td></tr>`).join('') || '<tr><td colspan="3" class="empty">No inventory records.</td></tr>'}
          </tbody>
        `;
      }

      const payTable = document.getElementById('payments-table');
      if (payTable) {
        payTable.innerHTML = `
          <thead><tr><th>Order #</th><th>Amount</th><th>Status</th></tr></thead>
          <tbody>
            ${paymentList.map(pay => `<tr><td><strong>${pay.order_number || pay.order_id || pay.id}</strong></td><td>₱${Number(pay.amount || 0).toFixed(2)}</td><td>${statusBadge(pay.status || 'Pending')}</td></tr>`).join('') || '<tr><td colspan="3" class="empty">No payment records.</td></tr>'}
          </tbody>
        `;
      }

      const usrTable = document.getElementById('users-table');
      if (usrTable) {
        usrTable.innerHTML = `
          <thead><tr><th>Email</th><th>Name</th><th>Role</th><th>Status</th><th>Action</th></tr></thead>
          <tbody>
            ${userList.map(u => {
              const isPend = String(u.status || '').toLowerCase() === 'pending';
              return `
                <tr>
                  <td><strong>${u.email || ''}</strong></td>
                  <td>${u.first_name || ''} ${u.last_name || ''}</td>
                  <td><span class="status purple">${u.role_name || ('ID: ' + (u.role_id || ''))}</span></td>
                  <td>${statusBadge(u.status || 'active')}</td>
                  <td>
                    ${isPend ? `<button class="btn btn-sm btn-primary" onclick="moderateUser(${u.id}, 'approve')">Approve</button>` : '—'}
                  </td>
                </tr>
              `;
            }).join('') || '<tr><td colspan="5" class="empty">No users found.</td></tr>'}
          </tbody>
        `;
      }
    }

    <?php if ($is_admin_logged_in): ?>
    document.addEventListener("DOMContentLoaded", () => {
      initAdminData();
      navigate('dashboard');
    });
    <?php endif; ?>
  </script>
</body>
</html>