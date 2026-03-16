<?php

include 'db_config.php';

// Start session for messages
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Ayeyarwady Region Districts
$ayeyarwady_districts = [
    'ဖျာပုံခရိုင်',
    'လပွတ္တာခရိုင်',
    'မြောင်းမြခရိုင်',
    'မအူပင်ခရိုင်',
    'ဟင်္သာတခရိုင်',
    'ပုသိမ်ခရိုင်',
    'ကျုံပျော်ခရိုင်',
    'မြန်အောင်ခရိုင်'
];

function resetProductIDs($conn) {
    $check = $conn->query("SELECT COUNT(*) as count FROM products");
    if ($check) {
        $row_check = $check->fetch_assoc();
        if ($row_check['count'] > 0) {
            $conn->query("SET @count = 0;");
            $conn->query("UPDATE products SET id = (@count := @count + 1);");
            $res = $conn->query("SELECT MAX(id) as max_id FROM products");
            $row = $res->fetch_assoc();
            $max_id = isset($row['max_id']) ? $row['max_id'] : 0;
            $next_id = $max_id + 1;
            $conn->query("ALTER TABLE products AUTO_INCREMENT = $next_id;");
        } else {
            $conn->query("ALTER TABLE products AUTO_INCREMENT = 1;");
        }
    }
}

// Add Product with Category
if (isset($_POST['add_product'])) {
    $name = $_POST['p_name'];
    $category = $_POST['p_category'];
    $price = $_POST['p_price'];
    $stock = $_POST['p_stock'];
    $desc = $_POST['p_desc'];
    $guide = $_POST['p_guide'];
    
    $image_name = "";
    if (isset($_FILES['p_image']) && $_FILES['p_image']['error'] == 0) {
        $image_name = time() . '_' . $_FILES['p_image']['name'];
        move_uploaded_file($_FILES['p_image']['tmp_name'], 'uploads/' . $image_name);
    }

    $stmt = $conn->prepare("INSERT INTO products (name, category, price, stock, description, guide, image) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("ssiisss", $name, $category, $price, $stock, $desc, $guide, $image_name);
        $stmt->execute();
        resetProductIDs($conn);
        $_SESSION['message'] = 'ထုတ်ကုန်အသစ် အောင်မြင်စွာ ထည့်သွင်းပြီးပါပြီ။';
        $_SESSION['message_type'] = 'success';
    }
    header("Location: " . $_SERVER['PHP_SELF']); exit();
}

// Update Product with Category
if (isset($_POST['update_product'])) {
    $id = intval($_POST['p_id']);
    $name = $_POST['p_name'];
    $category = $_POST['p_category'];
    $price = intval($_POST['p_price']);
    $stock = intval($_POST['p_stock']);
    
    if (isset($_FILES['p_image']) && $_FILES['p_image']['error'] == 0) {
        $res = $conn->query("SELECT image FROM products WHERE id = $id");
        if ($res && $img_data = $res->fetch_assoc()) {
            if(!empty($img_data['image']) && file_exists('uploads/' . $img_data['image'])) {
                unlink('uploads/' . $img_data['image']);
            }
        }
        $image_name = time() . '_' . $_FILES['p_image']['name'];
        move_uploaded_file($_FILES['p_image']['tmp_name'], 'uploads/' . $image_name);
        $stmt = $conn->prepare("UPDATE products SET name=?, category=?, price=?, stock=?, image=? WHERE id=?");
        $stmt->bind_param("ssiisi", $name, $category, $price, $stock, $image_name, $id);
    } else {
        $stmt = $conn->prepare("UPDATE products SET name=?, category=?, price=?, stock=? WHERE id=?");
        $stmt->bind_param("ssiii", $name, $category, $price, $stock, $id);
    }
    $stmt->execute();
    $_SESSION['message'] = 'ထုတ်ကုန် အောင်မြင်စွာ ပြင်ဆင်ပြီးပါပြီ။';
    $_SESSION['message_type'] = 'success';
    header("Location: " . $_SERVER['PHP_SELF']); exit();
}

// Delete Product
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $res = $conn->query("SELECT image FROM products WHERE id = $id");
    if ($res && $img_data = $res->fetch_assoc()) {
        if(!empty($img_data['image']) && file_exists('uploads/' . $img_data['image'])) {
            unlink('uploads/' . $img_data['image']);
        }
    }
    $conn->query("DELETE FROM products WHERE id = $id");
    resetProductIDs($conn);
    $_SESSION['message'] = 'ထုတ်ကုန် အောင်မြင်စွာ ဖျက်ပြီးပါပြီ။';
    $_SESSION['message_type'] = 'success';
    header("Location: " . $_SERVER['PHP_SELF']); exit();
}

// Orders management - APPROVE ORDER (Reduce Stock)
if (isset($_GET['action']) && isset($_GET['order_id'])) {
    $status = ($_GET['action'] == 'approve') ? 'approved' : 'rejected';
    $order_id = intval($_GET['order_id']);
    
    // If approving, reduce stock for each item in the order
    if ($_GET['action'] == 'approve') {
        // Get order details first
        $order_res = $conn->query("SELECT items FROM orders WHERE id = $order_id");
        if ($order_res && $order_data = $order_res->fetch_assoc()) {
            $items = json_decode($order_data['items'], true);
            
            if (is_array($items) && count($items) > 0) {
                $conn->begin_transaction(); // Start transaction
                try {
                    foreach ($items as $item) {
                        $product_id = intval($item['id']);
                        $qty = intval($item['qty']);
                        
                        // Reduce stock
                        $update = $conn->query("UPDATE products SET stock = stock - $qty WHERE id = $product_id AND stock >= $qty");
                        
                        // Check if stock update was successful
                        if ($conn->affected_rows === 0) {
                            throw new Exception("လက်ကျန်မလုံလောက်ပါ။ Product ID: $product_id");
                        }
                    }
                    
                    // Update order status
                    $stmt = $conn->prepare("UPDATE orders SET status=? WHERE id=?");
                    $stmt->bind_param("si", $status, $order_id);
                    $stmt->execute();
                    
                    $conn->commit(); // Commit transaction
                    $_SESSION['message'] = 'အမှာစာ အတည်ပြုပြီး လက်ကျန်များ လျှော့ချပြီးပါပြီ။';
                    $_SESSION['message_type'] = 'success';
                } catch (Exception $e) {
                    $conn->rollback(); // Rollback on error
                    $_SESSION['message'] = 'အမှာစာ အတည်ပြုရာတွင် အမှားရှိသွားပါသည်: ' . $e->getMessage();
                    $_SESSION['message_type'] = 'error';
                }
            } else {
                // No items, just update status
                $stmt = $conn->prepare("UPDATE orders SET status=? WHERE id=?");
                $stmt->bind_param("si", $status, $order_id);
                $stmt->execute();
                $_SESSION['message'] = 'အမှာစာ အောင်မြင်စွာ ပြောင်းလဲပြီးပါပြီ။';
                $_SESSION['message_type'] = 'success';
            }
        } else {
            $_SESSION['message'] = 'အမှာစာ ရှာမတွေ့ပါ။';
            $_SESSION['message_type'] = 'error';
        }
    } else {
        // For reject, just update status
        $stmt = $conn->prepare("UPDATE orders SET status=? WHERE id=?");
        $stmt->bind_param("si", $status, $order_id);
        $stmt->execute();
        $_SESSION['message'] = 'အမှာစာ အောင်မြင်စွာ ပြောင်းလဲပြီးပါပြီ။';
        $_SESSION['message_type'] = 'success';
    }
    
    header("Location: ?view=orders"); exit();
}

if (isset($_GET['delete_order'])) {
    $order_id = intval($_GET['delete_order']);
    
    // Delete screenshot file first
    $res = $conn->query("SELECT payment_screenshot FROM orders WHERE id = $order_id");
    if ($res && $order_data = $res->fetch_assoc()) {
        $screenshot = isset($order_data['payment_screenshot']) ? $order_data['payment_screenshot'] : '';
        if (!empty($screenshot)) {
            $filename = basename($screenshot);
            // Try to delete from root uploads/screenshots/
            $root_path = '../uploads/screenshots/' . $filename;
            if (file_exists($root_path)) {
                unlink($root_path);
            }
            // Also try from admin uploads (just in case)
            $admin_path = 'uploads/screenshots/' . $filename;
            if (file_exists($admin_path)) {
                unlink($admin_path);
            }
        }
    }
    
    $stmt = $conn->prepare("DELETE FROM orders WHERE id = ?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $_SESSION['message'] = 'အမှာစာ အောင်မြင်စွာ ဖျက်ပြီးပါပြီ။';
    $_SESSION['message_type'] = 'success';
    header("Location: ?view=orders"); exit();
}

// Users management
if (isset($_GET['delete_user'])) {
    $user_id = intval($_GET['delete_user']);
    
    // Get user details before deleting
    $res = $conn->query("SELECT * FROM users WHERE id = $user_id");
    if ($res && $user_data = $res->fetch_assoc()) {
        // You can log the deletion here if needed
    }
    
    $conn->query("DELETE FROM users WHERE id = $user_id");
    
    $_SESSION['user_message'] = 'အသုံးပြုသူကို အောင်မြင်စွာ ဖျက်ပြီးပါပြီ။';
    $_SESSION['user_message_type'] = 'success';
    
    header("Location: ?view=users"); exit();
}

// Fetch data
$view = isset($_GET['view']) ? $_GET['view'] : 'products';
$product_result = $conn->query("SELECT * FROM products ORDER BY id ASC");
$order_result = $conn->query("SELECT * FROM orders ORDER BY id DESC");      
$user_result = $conn->query("SELECT * FROM users ORDER BY id DESC");      

// Get statistics - FIXED: Calculate average price and total stock
$total_products = $product_result ? $product_result->num_rows : 0;

// Calculate average price and total stock
$avg_price = 0;
$total_stock = 0;

if ($product_result && $product_result->num_rows > 0) {
    $product_result->data_seek(0);
    $sum_price = 0;
    while($row = $product_result->fetch_assoc()) {
        $sum_price += isset($row['price']) ? (int)$row['price'] : 0;
        $total_stock += isset($row['stock']) ? (int)$row['stock'] : 0;
    }
    if ($total_products > 0) {
        $avg_price = round($sum_price / $total_products);
    }
    $product_result->data_seek(0); // Reset pointer for later use
}

$total_orders = $order_result ? $order_result->num_rows : 0;
$total_users = $user_result ? $user_result->num_rows : 0;

// Calculate total revenue from approved orders
$total_revenue = 0;
if ($order_result) {
    $order_result->data_seek(0);
    while($row = $order_result->fetch_assoc()) {
        if(isset($row['status']) && $row['status'] == 'approved' && isset($row['total_amount'])) {
            $total_revenue += (int)$row['total_amount'];
        }
    }
    $order_result->data_seek(0);
}

// Pending orders count
$pending_orders = 0;
if ($order_result) {
    $order_result->data_seek(0);
    while($row = $order_result->fetch_assoc()) {
        if(isset($row['status']) && $row['status'] == 'pending') {
            $pending_orders++;
        }
    }
    $order_result->data_seek(0);
}

// Count admins and users by role
$admin_count = 0;
$user_count = 0;
$pending_users = 0;

if ($user_result && $user_result->num_rows > 0) {
    $user_result->data_seek(0);
    while($row = $user_result->fetch_assoc()) {
        $role_id = isset($row['role_id']) ? $row['role_id'] : 2;
        $status = isset($row['status']) ? $row['status'] : 'Pending';
        
        if ($role_id == 1 || $role_id == 3) {
            $admin_count++;
        } else {
            $user_count++;
        }
        
        if (strtolower($status) == 'pending') {
            $pending_users++;
        }
    }
    $user_result->data_seek(0);
}

// Base URLs
$base_url = 'http://localhost:3000';
$admin_base = $base_url . '/Admin';
?>

<!DOCTYPE html>
<html lang="my">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - ဧရာဝတီတိုင်း</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Pyidaungsu:wght@400;500;600;700&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body { 
            font-family: 'Pyidaungsu', sans-serif;
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            min-height: 100vh;
        }
        
        .active-tab { 
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white; 
            box-shadow: 0 4px 10px rgba(16, 185, 129, 0.3);
        }
        
        .sidebar-link {
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
        }
        
        .sidebar-link:hover:not(.active-tab) {
            background: #1e293b;
            border-left-color: #10b981;
        }
        
        .modal { 
            transition: all 0.3s ease; 
            backdrop-filter: blur(5px);
        }
        
        .table-container { 
            max-height: 70vh; 
            overflow-y: auto;
            scrollbar-width: thin;
            scrollbar-color: #10b981 #e5e7eb;
        }
        
        .table-container::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        
        .table-container::-webkit-scrollbar-track {
            background: #e5e7eb;
            border-radius: 10px;
        }
        
        .table-container::-webkit-scrollbar-thumb {
            background: #10b981;
            border-radius: 10px;
        }
        
        .screenshot-thumb {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s;
            border: 3px solid #e5e7eb;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        }
        .screenshot-thumb:hover {
            transform: scale(1.1);
            border-color: #10b981;
            box-shadow: 0 8px 16px rgba(16, 185, 129, 0.2);
        }
        
        .product-thumb {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e5e7eb;
        }
        
        .loading {
            animation: pulse 1.5s infinite;
        }
        @keyframes pulse {
            0% { opacity: 0.6; }
            50% { opacity: 1; }
            100% { opacity: 0.6; }
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: all 0.3s;
            border: 1px solid #f0f0f0;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.15);
            border-color: #10b981;
        }
        
        .category-badge {
            background: #e0f2fe;
            color: #0369a1;
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .message-toast {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            animation: slideIn 0.3s ease;
        }
        
        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        /* User Card Styles */
        .user-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 1.5rem;
            padding: 0.5rem;
        }
        
        .user-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border: 1px solid #f0f0f0;
            position: relative;
        }
        
        .user-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 30px rgba(16, 185, 129, 0.15);
            border-color: #10b981;
        }
        
        .user-header {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            padding: 20px;
            text-align: center;
            color: white;
            position: relative;
        }
        
        .user-avatar {
            width: 80px;
            height: 80px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            border: 4px solid rgba(255,255,255,0.3);
            box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        }
        
        .user-avatar i {
            font-size: 40px;
            color: #10b981;
        }
        
        .user-name {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .user-email {
            font-size: 0.8rem;
            opacity: 0.9;
            background: rgba(255,255,255,0.2);
            padding: 4px 12px;
            border-radius: 20px;
            display: inline-block;
        }
        
        .user-body {
            padding: 20px;
        }
        
        .user-info-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px dashed #e5e7eb;
        }
        
        .user-info-item:last-child {
            border-bottom: none;
        }
        
        .user-info-icon {
            width: 30px;
            height: 30px;
            background: #f3f4f6;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #10b981;
        }
        
        .user-info-label {
            font-size: 0.75rem;
            color: #6b7280;
        }
        
        .user-info-value {
            font-weight: 600;
            color: #1f2937;
        }
        
        .role-badge {
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        
        .role-badge.admin {
            background: #fef3c7;
            color: #92400e;
        }
        
        .role-badge.user {
            background: #d1fae5;
            color: #065f46;
        }
        
        .role-badge.super-admin {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .status-badge {
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .status-badge.active {
            background: #d1fae5;
            color: #065f46;
        }
        
        .status-badge.pending {
            background: #fef3c7;
            color: #92400e;
        }
        
        .status-badge.suspended {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .user-footer {
            padding: 15px 20px;
            background: #f9fafb;
            border-top: 1px solid #e5e7eb;
            display: flex;
            gap: 10px;
        }
        
        .user-btn {
            flex: 1;
            padding: 8px;
            border-radius: 30px;
            border: none;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }
        
        .user-btn.delete {
            background: #fee2e2;
            color: #dc2626;
        }
        
        .user-btn.delete:hover {
            background: #dc2626;
            color: white;
        }
        
        .user-btn.edit {
            background: #dbeafe;
            color: #2563eb;
        }
        
        .user-btn.edit:hover {
            background: #2563eb;
            color: white;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 20px;
            border: 2px dashed #e5e7eb;
        }
        
        .empty-state i {
            font-size: 50px;
            color: #d1d5db;
            margin-bottom: 15px;
        }
        
        .empty-state p {
            color: #6b7280;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>

<!-- Message Toast -->
<?php if(isset($_SESSION['message'])): ?>
<div id="messageToast" class="message-toast bg-<?php echo $_SESSION['message_type'] == 'success' ? 'emerald' : 'red'; ?>-500 text-white px-6 py-4 rounded-2xl shadow-2xl flex items-center gap-3">
    <i class="fas fa-<?php echo $_SESSION['message_type'] == 'success' ? 'check-circle' : 'exclamation-circle'; ?> text-2xl"></i>
    <div>
        <p class="font-bold"><?php echo $_SESSION['message']; ?></p>
        <p class="text-xs opacity-90"><?php echo date('H:i:s'); ?></p>
    </div>
    <button onclick="this.parentElement.remove()" class="ml-4 hover:text-white/80">
        <i class="fas fa-times"></i>
    </button>
</div>
<script>
    setTimeout(function() {
        var toast = document.getElementById('messageToast');
        if(toast) {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.5s';
            setTimeout(function() {
                if(toast) toast.remove();
            }, 500);
        }
    }, 3000);
</script>
<?php unset($_SESSION['message'], $_SESSION['message_type']); ?>
<?php endif; ?>

<div class="flex flex-col md:flex-row">
    <!-- Sidebar -->
    <aside class="w-full md:w-64 bg-slate-900 text-white md:min-h-screen shadow-xl sticky top-0 h-fit md:h-screen z-10">
        <div class="p-6 text-2xl font-bold border-b border-slate-700 text-emerald-400 flex items-center gap-2">
            <i class="fas fa-map-marker-alt text-3xl"></i> ပုသိမ်မြို့
        </div>
        
        <!-- Admin Info -->
        <div class="p-4 border-b border-slate-800">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-emerald-600 rounded-full flex items-center justify-center">
                    <i class="fas fa-user-shield text-white"></i>
                </div>
                <div>
                    <p class="text-sm font-bold">Product</p>
                    <p class="text-xs text-gray-400">Admin</p>
                </div>
            </div>
        </div>
        
        <nav class="p-4 space-y-2">
            <a href="?view=products" class="sidebar-link block w-full text-left p-3 rounded-lg flex items-center gap-3 <?php echo ($view == 'products') ? 'active-tab' : 'hover:bg-slate-800'; ?>">
                <i class="fas fa-box w-6"></i> ထုတ်ကုန်များ
                <span class="ml-auto bg-slate-700 text-white text-xs px-2 py-1 rounded-full"><?php echo $total_products; ?></span>
            </a>
            <a href="?view=orders" class="sidebar-link block w-full text-left p-3 rounded-lg flex items-center gap-3 <?php echo ($view == 'orders') ? 'active-tab' : 'hover:bg-slate-800'; ?>">
                <i class="fas fa-shopping-cart w-6"></i> အမှာစာများ
                <span class="ml-auto bg-slate-700 text-white text-xs px-2 py-1 rounded-full"><?php echo $total_orders; ?></span>
                <?php if($pending_orders > 0): ?>
                <span class="bg-red-500 text-white text-xs px-2 py-1 rounded-full animate-pulse"><?php echo $pending_orders; ?></span>
                <?php endif; ?>
            </a>
           
        </nav>
    </aside>

    <main class="flex-1 p-4 md:p-8">
        <!-- Header -->
        <div class="flex justify-between items-center mb-8">
            <div>
                <h1 class="text-2xl md:text-3xl font-bold text-gray-800">
                    <?php 
                    if($view == 'products') echo '📦 ထုတ်ကုန်စီမံခန့်ခွဲခြင်း';
                    elseif($view == 'orders') echo '🛒 အမှာစာများ စီမံခန့်ခွဲခြင်း';
                    elseif($view == 'users') echo '👥 အသုံးပြုသူများ စီမံခန့်ခွဲခြင်း';
                    ?>
                </h1>
                <p class="text-gray-500 text-sm mt-1 flex items-center gap-2">
                    <i class="far fa-calendar-alt"></i> <?php echo date('Y-m-d H:i:s'); ?>
                    <span class="w-1 h-1 bg-gray-300 rounded-full"></span>
                    <span><i class="fas fa-map-pin text-emerald-500"></i> ဧရာဝတီတိုင်း</span>
                </p>
            </div>
            <?php if($view == 'products'): ?>
            <button onclick="openModal('productModal')" class="bg-emerald-600 text-white px-6 py-3 rounded-xl font-bold shadow-lg hover:bg-emerald-700 transition flex items-center gap-2">
                <i class="fas fa-plus-circle"></i> ထုတ်ကုန်အသစ်ထည့်ရန်
            </button>
            <?php endif; ?>
        </div>

        <!-- Products View -->
        <?php if($view == 'products'): ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-emerald-100 rounded-xl flex items-center justify-center text-emerald-600">
                        <i class="fas fa-boxes text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">စုစုပေါင်းထုတ်ကုန်</p>
                        <p class="text-2xl font-bold"><?php echo $total_products; ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center text-blue-600">
                        <i class="fas fa-tags text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">ခရိုင်ပေါင်း</p>
                        <p class="text-2xl font-bold"><?php echo count($ayeyarwady_districts); ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-orange-100 rounded-xl flex items-center justify-center text-orange-600">
                        <i class="fas fa-dollar-sign text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">ပျမ်းမျှဈေး</p>
                        <p class="text-2xl font-bold"><?php echo number_format($avg_price); ?> <span class="text-sm font-normal">Ks</span></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-purple-100 rounded-xl flex items-center justify-center text-purple-600">
                        <i class="fas fa-chart-line text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">စုစုပေါင်းလက်ကျန်</p>
                        <p class="text-2xl font-bold"><?php echo number_format($total_stock); ?> <span class="text-sm font-normal">ခု</span></p>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="bg-white rounded-2xl shadow-sm overflow-hidden border">
            <div class="overflow-x-auto">
                <table class="w-full text-left">
                    <thead class="bg-gray-50 border-b text-xs uppercase text-gray-400 font-bold">
                        <tr>
                            <th class="p-4">စဉ်</th>
                            <th class="p-4">ပုံ</th>
                            <th class="p-4">အမည်</th>
                            <th class="p-4">ခရိုင်</th>
                            <th class="p-4">စျေးနှုန်း</th>
                            <th class="p-4">လက်ကျန်</th>
                            <th class="p-4 text-center">လုပ်ဆောင်ချက်</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm divide-y">
                        <?php if ($product_result && $product_result->num_rows > 0): 
                            $product_result->data_seek(0);
                            while($row = $product_result->fetch_assoc()): 
                        ?>
                        <tr class="hover:bg-gray-50 transition">
                            <td class="p-4 font-bold text-emerald-600">#<?php echo $row['id']; ?></td>
                            <td class="p-4">
                                <?php if(!empty($row['image'])): ?>
                                    <img src="<?php echo $admin_base; ?>/uploads/<?php echo $row['image']; ?>" class="product-thumb">
                                <?php else: ?>
                                    <div class="w-[60px] h-[60px] bg-gray-100 rounded-xl flex items-center justify-center text-gray-400">
                                        <i class="fas fa-image"></i>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="p-4 font-bold"><?php echo htmlspecialchars($row['name']); ?></td>
                            <td class="p-4">
                                <?php if(!empty($row['category'])): ?>
                                <span class="category-badge">
                                    <i class="fas fa-map-pin"></i> <?php echo htmlspecialchars($row['category']); ?>
                                </span>
                                <?php else: ?>
                                <span class="text-gray-400 text-xs">-</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-4">
                                <span class="font-bold text-emerald-600"><?php echo number_format($row['price']); ?></span>
                                <span class="text-xs text-gray-400">Ks</span>
                            </td>
                            <td class="p-4">
                                <span class="px-2 py-1 bg-<?php echo $row['stock'] > 10 ? 'emerald' : ($row['stock'] > 0 ? 'orange' : 'red'); ?>-100 text-<?php echo $row['stock'] > 10 ? 'emerald' : ($row['stock'] > 0 ? 'orange' : 'red'); ?>-600 rounded-full text-xs font-bold">
                                    <?php echo $row['stock']; ?> ခု
                                </span>
                                <?php if($row['stock'] <= 0): ?>
                                <span class="text-red-500 text-[10px] block">(ပစ္စည်းကုန်)</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-4">
                                <div class="flex items-center justify-center gap-2">
                                    <button onclick='openEditModal(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, "UTF-8"); ?>)' 
                                            class="bg-blue-50 text-blue-600 px-3 py-1 rounded-lg hover:bg-blue-600 hover:text-white transition flex items-center gap-1 text-sm">
                                        <i class="fas fa-edit"></i> ပြင်ရန်
                                    </button>
                                    <a href="?delete=<?php echo $row['id']; ?>" 
                                       onclick="return confirm('ဤထုတ်ကုန်ကို ဖျက်မှာလား?')" 
                                       class="bg-red-50 text-red-600 px-3 py-1 rounded-lg hover:bg-red-600 hover:text-white transition flex items-center gap-1 text-sm">
                                        <i class="fas fa-trash"></i> ဖျက်ရန်
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; else: ?>
                        <tr>
                            <td colspan="7" class="p-8 text-center text-gray-400">
                                <i class="fas fa-box-open text-5xl mb-3 opacity-30"></i>
                                <p>ထုတ်ကုန်များ မရှိသေးပါ။ အသစ်ထည့်ရန် ခလုတ်ကိုနှိပ်ပါ။</p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Orders View -->
        <?php if($view == 'orders'): ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-emerald-100 rounded-xl flex items-center justify-center text-emerald-600">
                        <i class="fas fa-shopping-cart text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">စုစုပေါင်းအမှာစာ</p>
                        <p class="text-2xl font-bold"><?php echo $total_orders; ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-amber-100 rounded-xl flex items-center justify-center text-amber-600">
                        <i class="fas fa-clock text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">စောင့်ဆိုင်းဆဲ</p>
                        <p class="text-2xl font-bold"><?php echo $pending_orders; ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center text-green-600">
                        <i class="fas fa-check-circle text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">အတည်ပြုပြီး</p>
                        <p class="text-2xl font-bold"><?php echo $total_orders - $pending_orders; ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center text-blue-600">
                        <i class="fas fa-dollar-sign text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">စုစုပေါင်းဝင်ငွေ</p>
                        <p class="text-2xl font-bold"><?php echo number_format($total_revenue); ?> <span class="text-sm font-normal">Ks</span></p>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm overflow-hidden border">
            <div class="overflow-x-auto table-container">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-gray-50 border-b text-xs uppercase text-gray-400 font-bold sticky top-0 z-10">
                        <tr>
                            <th class="p-4">စဉ်</th>
                            <th class="p-4">အမှာစာနံပါတ်</th>
                            <th class="p-4">ဝယ်သူ</th>
                            <th class="p-4">ဖုန်း</th>
                            <th class="p-4">ပစ္စည်းများ</th>
                            <th class="p-4">စုစုပေါင်း</th>
                            <th class="p-4">ငွေလွှဲဖြတ်ပိုင်း</th>
                            <th class="p-4">အခြေအနေ</th>
                            <th class="p-4 text-center">လုပ်ဆောင်ချက်</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm divide-y">
                        <?php if ($order_result && $order_result->num_rows > 0): 
                            $count = 1;
                            $order_result->data_seek(0);
                            while($row = $order_result->fetch_assoc()): 
                                $order_number = isset($row['order_number']) ? $row['order_number'] : 'N/A';
                                $customer_name = isset($row['customer_name']) ? $row['customer_name'] : 'N/A';
                                $user_id = isset($row['user_id']) ? $row['user_id'] : '0';
                                $phone = isset($row['phone']) ? $row['phone'] : 'N/A';
                                $total_amount = isset($row['total_amount']) ? $row['total_amount'] : 0;
                                $order_date = isset($row['order_date']) ? $row['order_date'] : date('Y-m-d H:i:s');
                                $payment_t = isset($row['payment_t']) ? $row['payment_t'] : 'N/A';
                                $payment_screenshot = isset($row['payment_screenshot']) ? $row['payment_screenshot'] : '';
                                $status = isset($row['status']) ? $row['status'] : 'pending';
                                
                                $image_url = '';
                                $filename = '';
                                
                                if (!empty($payment_screenshot)) {
                                    $filename = basename($payment_screenshot);
                                    $image_url = $base_url . '/uploads/screenshots/' . $filename;
                                }
                        ?>
                        <tr class="hover:bg-gray-50 align-top transition">
                            <td class="p-4 font-bold text-gray-500">#<?php echo $count++; ?></td>
                            
                            <td class="p-4">
                                <span class="bg-emerald-100 text-emerald-700 px-3 py-1.5 rounded-lg text-xs font-bold">
                                    <?php echo htmlspecialchars($order_number); ?>
                                </span>
                                <div class="text-[9px] text-gray-400 mt-1">ID: <?php echo $row['id']; ?></div>
                            </td>
                            
                            <td class="p-4">
                                <div class="font-bold"><?php echo htmlspecialchars($customer_name); ?></div>
                                <div class="text-[10px] text-gray-500">User ID: <?php echo $user_id; ?></div>
                            </td>
                            
                            <td class="p-4">
                                <a href="tel:<?php echo htmlspecialchars($phone); ?>" class="text-blue-600 hover:underline text-xs">
                                    <i class="fas fa-phone-alt mr-1 text-[8px]"></i> <?php echo htmlspecialchars($phone); ?>
                                </a>
                            </td>
                            
                            <td class="p-4">
                                <div class="space-y-1 max-w-xs">
                                    <?php 
                                    $items = json_decode($row['items'], true);
                                    if(is_array($items) && count($items) > 0) {
                                        foreach($items as $item) {
                                            $itemName = isset($item['name']) ? $item['name'] : 'Unknown';
                                            $itemQty = isset($item['qty']) ? $item['qty'] : 1;
                                            $itemPrice = isset($item['price']) ? $item['price'] : 0;
                                            echo "<div class='text-xs text-gray-700 border-b border-gray-100 pb-1 last:border-0 flex justify-between'>";
                                            echo "<span>• " . htmlspecialchars($itemName) . " x" . $itemQty . "</span>";
                                            echo "<span class='font-bold text-emerald-600'>" . number_format($itemPrice * $itemQty) . " Ks</span>";
                                            echo "</div>";
                                        }
                                    } else {
                                        echo "<div class='text-xs text-gray-400 italic'>ပစ္စည်းစာရင်းမရှိပါ</div>";
                                    }
                                    ?>
                                </div>
                            </td>
                            
                            <td class="p-4">
                                <div class="font-bold text-orange-600 text-lg"><?php echo number_format($total_amount); ?> Ks</div>
                                <div class="text-[9px] text-gray-400 flex items-center gap-1 mt-1">
                                    <i class="far fa-calendar-alt"></i> <?php echo date('d/m/Y H:i', strtotime($order_date)); ?>
                                </div>
                                <div class="text-[8px] text-gray-400 bg-gray-50 px-1 py-0.5 rounded mt-1 inline-block">
                                    <?php echo htmlspecialchars($payment_t); ?>
                                </div>
                            </td>
                            
                            <td class="p-4">
                                <?php if(!empty($image_url)): ?>
                                    <div class="flex flex-col items-center gap-2">
                                        <img src="<?php echo $image_url; ?>" 
                                             onclick="viewScreenshot('<?php echo $image_url; ?>')"
                                             class="screenshot-thumb cursor-pointer" 
                                             alt="Screenshot"
                                             onerror="this.onerror=null; this.src='https://via.placeholder.com/80x80?text=Error';">
                                        
                                        <div class="flex gap-1">
                                            <button onclick="viewScreenshot('<?php echo $image_url; ?>')" 
                                                    class="text-[9px] bg-emerald-50 text-emerald-600 px-2 py-1 rounded hover:bg-emerald-100 transition flex items-center gap-1">
                                                <i class="fas fa-search-plus"></i> ကြည့်ရန်
                                            </button>
                                            <a href="<?php echo $image_url; ?>" target="_blank" 
                                               class="text-[9px] bg-blue-50 text-blue-600 px-2 py-1 rounded hover:bg-blue-100 transition">
                                                <i class="fas fa-external-link-alt"></i>
                                            </a>
                                        </div>
                                        
                                        <div class="text-[7px] text-gray-400 truncate max-w-[80px]" title="<?php echo htmlspecialchars($filename); ?>">
                                            📁 <?php echo substr($filename, 0, 12) . (strlen($filename) > 12 ? '...' : ''); ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <span class="text-gray-300 text-[10px] bg-gray-50 px-2 py-1 rounded">မရှိပါ</span>
                                <?php endif; ?>
                            </td>
                            
                            <td class="p-4">
                                <?php 
                                $statusClass = '';
                                $statusText = '';
                                $statusIcon = '';
                                
                                if($status == 'pending') {
                                    $statusClass = 'bg-amber-100 text-amber-700';
                                    $statusText = 'စောင့်ဆိုင်းဆဲ';
                                    $statusIcon = 'fa-clock';
                                } elseif($status == 'approved') {
                                    $statusClass = 'bg-emerald-100 text-emerald-700';
                                    $statusText = 'အတည်ပြုပြီး';
                                    $statusIcon = 'fa-check-circle';
                                } else {
                                    $statusClass = 'bg-red-100 text-red-700';
                                    $statusText = 'ငြင်းပယ်ထား';
                                    $statusIcon = 'fa-times-circle';
                                }
                                ?>
                                <span class="px-3 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1 <?php echo $statusClass; ?>">
                                    <i class="fas <?php echo $statusIcon; ?>"></i> <?php echo $statusText; ?>
                                </span>
                            </td>
                            
                            <td class="p-4">
                                <div class="flex flex-col gap-1.5">
                                    <a href="?action=approve&order_id=<?php echo $row['id']; ?>" 
                                       class="bg-emerald-500 text-white px-3 py-1.5 rounded-lg text-xs font-bold hover:bg-emerald-600 transition flex items-center gap-1"
                                       onclick="return confirm('ဤအမှာစာကို အတည်ပြုမှာလား?\nသတိ: အတည်ပြုပါက ပစ္စည်းလက်ကျန်များ အလိုအလျောက်လျှော့ချသွားမည်။')">
                                        <i class="fas fa-check-circle"></i> လက်ခံမည်
                                    </a>
                                    <a href="?action=reject&order_id=<?php echo $row['id']; ?>" 
                                       class="bg-red-400 text-white px-3 py-1.5 rounded-lg text-xs font-bold hover:bg-red-500 transition flex items-center gap-1"
                                       onclick="return confirm('ဤအမှာစာကို ငြင်းပယ်မှာလား?')">
                                        <i class="fas fa-times-circle"></i> ငြင်းပယ်မည်
                                    </a>
                                    <a href="?delete_order=<?php echo $row['id']; ?>" 
                                       onclick="return confirm('ဤအမှာစာကို ဖျက်မှာလား?\nသတိ: ဖျက်ပါက ပြန်ယူ၍မရပါ။')" 
                                       class="text-gray-400 hover:text-red-500 text-xs transition flex items-center gap-1">
                                        <i class="fas fa-trash-alt"></i> ဖျက်ရန်
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; else: ?>
                        <tr>
                            <td colspan="9" class="p-8 text-center text-gray-400">
                                <i class="fas fa-shopping-cart text-5xl mb-3 opacity-30"></i>
                                <p>အမှာစာများ မရှိသေးပါ</p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- Users View -->
        <?php if($view == 'users'): ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-emerald-100 rounded-xl flex items-center justify-center text-emerald-600">
                        <i class="fas fa-users text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">စုစုပေါင်းအသုံးပြုသူ</p>
                        <p class="text-2xl font-bold"><?php echo $total_users; ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center text-blue-600">
                        <i class="fas fa-user-shield text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">အက်ဒမင်များ</p>
                        <p class="text-2xl font-bold"><?php echo $admin_count; ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center text-green-600">
                        <i class="fas fa-user-check text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">သာမန်အသုံးပြုသူ</p>
                        <p class="text-2xl font-bold"><?php echo $user_count; ?></p>
                    </div>
                </div>
            </div>
            <div class="stat-card">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 bg-amber-100 rounded-xl flex items-center justify-center text-amber-600">
                        <i class="fas fa-user-clock text-xl"></i>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">စောင့်ဆိုင်းဆဲ</p>
                        <p class="text-2xl font-bold"><?php echo $pending_users; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($user_result && $user_result->num_rows > 0): ?>
        <div class="user-grid">
            <?php 
            $user_result->data_seek(0);
            while($row = $user_result->fetch_assoc()): 
                $user_id = isset($row['id']) ? $row['id'] : 0;
                $username = isset($row['username']) ? $row['username'] : (isset($row['name']) ? $row['name'] : 'Unknown');
                $email = isset($row['email']) ? $row['email'] : 'No Email';
                $phone = isset($row['phone']) ? $row['phone'] : 'No Phone';
                $role_id = isset($row['role_id']) ? $row['role_id'] : 2;
                $category_id = isset($row['category_id']) ? $row['category_id'] : 0;
                $status = isset($row['status']) ? $row['status'] : 'Pending';
                $created_at = isset($row['created_at']) ? $row['created_at'] : date('Y-m-d H:i:s');
                
                // Determine role
                if($role_id == 3) {
                    $role_name = 'စူပါအက်ဒမင်';
                    $role_class = 'super-admin';
                    $role_icon = 'fa-crown';
                } elseif($role_id == 1) {
                    $role_name = 'ကဏ္ဍအက်ဒမင်';
                    $role_class = 'admin';
                    $role_icon = 'fa-user-tie';
                } else {
                    $role_name = 'အသုံးပြုသူ';
                    $role_class = 'user';
                    $role_icon = 'fa-user';
                }
                
                // Status
                $status_class = strtolower($status) == 'accept' ? 'active' : (strtolower($status) == 'pending' ? 'pending' : 'suspended');
                $status_text = strtolower($status) == 'accept' ? 'အတည်ပြုပြီး' : (strtolower($status) == 'pending' ? 'စောင့်ဆိုင်းဆဲ' : 'ဆိုင်းငံ့');
                
                // First letter for avatar
                $first_letter = strtoupper(substr($username, 0, 1));
            ?>
            <div class="user-card">
                <div class="user-header">
                    <div class="user-avatar">
                        <span class="text-2xl font-bold text-emerald-600"><?php echo $first_letter; ?></span>
                    </div>
                    <div class="user-name"><?php echo htmlspecialchars($username); ?></div>
                    <div class="user-email"><?php echo htmlspecialchars($email); ?></div>
                    
                    <!-- Role Badge -->
                    <div class="absolute top-4 right-4">
                        <span class="role-badge <?php echo $role_class; ?>">
                            <i class="fas <?php echo $role_icon; ?>"></i> <?php echo $role_name; ?>
                        </span>
                    </div>
                </div>
                
                <div class="user-body">
                    <div class="user-info-item">
                        <div class="user-info-icon">
                            <i class="fas fa-id-card"></i>
                        </div>
                        <div class="flex-1">
                            <div class="user-info-label">အသုံးပြုသူ ID</div>
                            <div class="user-info-value">#<?php echo $user_id; ?></div>
                        </div>
                    </div>
                    
                    <div class="user-info-item">
                        <div class="user-info-icon">
                            <i class="fas fa-phone-alt"></i>
                        </div>
                        <div class="flex-1">
                            <div class="user-info-label">ဖုန်းနံပါတ်</div>
                            <div class="user-info-value"><?php echo htmlspecialchars($phone); ?></div>
                        </div>
                    </div>
                    
                    <div class="user-info-item">
                        <div class="user-info-icon">
                            <i class="fas fa-calendar-alt"></i>
                        </div>
                        <div class="flex-1">
                            <div class="user-info-label">စာရင်းသွင်းရက်</div>
                            <div class="user-info-value"><?php echo date('d/m/Y', strtotime($created_at)); ?></div>
                        </div>
                    </div>
                    
                    <div class="user-info-item">
                        <div class="user-info-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <div class="flex-1">
                            <div class="user-info-label">အခြေအနေ</div>
                            <div class="user-info-value">
                                <span class="status-badge <?php echo $status_class; ?>">
                                    <?php echo $status_text; ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="user-footer">
                    <button onclick="editUser(<?php echo $user_id; ?>)" class="user-btn edit">
                        <i class="fas fa-edit"></i> ပြင်ဆင်
                    </button>
                    <a href="?delete_user=<?php echo $user_id; ?>" 
                       onclick="return confirmUserDelete('<?php echo htmlspecialchars($username); ?>')" 
                       class="user-btn delete">
                        <i class="fas fa-trash-alt"></i> ဖျက်ရန်
                    </a>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-users"></i>
            <p class="text-lg">အသုံးပြုသူများ မရှိသေးပါ</p>
            <p class="text-sm text-gray-400">အသုံးပြုသူအသစ် စာရင်းသွင်းလာပါက ဤနေရာတွင် ပေါ်လာပါမည်။</p>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </main>
</div>

<!-- Product Add Modal -->
<div id="productModal" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center p-4 z-50 modal">
    <div class="bg-white w-full max-w-lg rounded-2xl p-6 shadow-2xl">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-xl font-bold flex items-center gap-2">
                <i class="fas fa-plus-circle text-emerald-600"></i> ထုတ်ကုန်အသစ်ထည့်ရန်
            </h2>
            <button onclick="closeModal('productModal')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        <form action="" method="POST" enctype="multipart/form-data" class="space-y-3">
            <div>
                <label class="block text-xs text-gray-500 mb-1">ပုံ</label>
                <input type="file" name="p_image" class="w-full border p-2 rounded-lg text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">အမည် <span class="text-red-500">*</span></label>
                <input type="text" name="p_name" placeholder="ဥပမာ - Diamond" required class="w-full border p-2 rounded-lg">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">ခရိုင် <span class="text-red-500">*</span></label>
                <select name="p_category" required class="w-full border p-2 rounded-lg bg-white">
                    <option value="">ခရိုင်ရွေးချယ်ပါ</option>
                    <?php foreach($ayeyarwady_districts as $district): ?>
                    <option value="<?php echo htmlspecialchars($district); ?>"><?php echo htmlspecialchars($district); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block text-xs text-gray-500 mb-1">စျေးနှုန်း (Ks) <span class="text-red-500">*</span></label>
                    <input type="number" name="p_price" placeholder="45000" required class="w-full border p-2 rounded-lg">
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">လက်ကျန် <span class="text-red-500">*</span></label>
                    <input type="number" name="p_stock" placeholder="10" required class="w-full border p-2 rounded-lg">
                </div>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">အသေးစိတ်</label>
                <textarea name="p_desc" placeholder="ထုတ်ကုန်အကြောင်းအသေးစိတ်" class="w-full border p-2 rounded-lg h-20"></textarea>
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">အသုံးပြုနည်း</label>
                <textarea name="p_guide" placeholder="အသုံးပြုနည်း" class="w-full border p-2 rounded-lg h-20"></textarea>
            </div>
            <div class="flex gap-2 pt-2">
                <button type="submit" name="add_product" class="bg-emerald-600 text-white px-4 py-2 rounded-lg flex-1 font-bold hover:bg-emerald-700 transition">
                    <i class="fas fa-save"></i> သိမ်းမည်
                </button>
                <button type="button" onclick="closeModal('productModal')" class="bg-gray-200 px-4 py-2 rounded-lg flex-1 hover:bg-gray-300 transition">
                    <i class="fas fa-times"></i> ပိတ်မည်
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Product Edit Modal -->
<div id="editModal" class="fixed inset-0 bg-black/50 hidden flex items-center justify-center p-4 z-50 modal">
    <div class="bg-white w-full max-w-lg rounded-2xl p-6 shadow-2xl">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-xl font-bold flex items-center gap-2">
                <i class="fas fa-edit text-blue-600"></i> ပြင်ဆင်ရန်
            </h2>
            <button onclick="closeModal('editModal')" class="text-gray-400 hover:text-gray-600">
                <i class="fas fa-times text-xl"></i>
            </button>
        </div>
        <form action="" method="POST" enctype="multipart/form-data" class="space-y-3">
            <input type="hidden" name="p_id" id="edit_id">
            <div>
                <label class="block text-xs text-gray-500 mb-1">ပုံ (အသစ်ထည့်လိုပါက)</label>
                <input type="file" name="p_image" class="w-full border p-2 rounded-lg text-sm">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">အမည် <span class="text-red-500">*</span></label>
                <input type="text" name="p_name" id="edit_name" required class="w-full border p-2 rounded-lg">
            </div>
            <div>
                <label class="block text-xs text-gray-500 mb-1">ခရိုင် <span class="text-red-500">*</span></label>
                <select name="p_category" id="edit_category" required class="w-full border p-2 rounded-lg bg-white">
                    <option value="">ခရိုင်ရွေးချယ်ပါ</option>
                    <?php foreach($ayeyarwady_districts as $district): ?>
                    <option value="<?php echo htmlspecialchars($district); ?>"><?php echo htmlspecialchars($district); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block text-xs text-gray-500 mb-1">စျေးနှုန်း (Ks) <span class="text-red-500">*</span></label>
                    <input type="number" name="p_price" id="edit_price" required class="w-full border p-2 rounded-lg">
                </div>
                <div>
                    <label class="block text-xs text-gray-500 mb-1">လက်ကျန် <span class="text-red-500">*</span></label>
                    <input type="number" name="p_stock" id="edit_stock" required class="w-full border p-2 rounded-lg">
                </div>
            </div>
            <div class="flex gap-2 pt-2">
                <button type="submit" name="update_product" class="bg-blue-600 text-white px-4 py-2 rounded-lg flex-1 font-bold hover:bg-blue-700 transition">
                    <i class="fas fa-save"></i> သိမ်းမည်
                </button>
                <button type="button" onclick="closeModal('editModal')" class="bg-gray-200 px-4 py-2 rounded-lg flex-1 hover:bg-gray-300 transition">
                    <i class="fas fa-times"></i> ပိတ်မည်
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Screenshot Viewer Modal -->
<div id="screenshotModal" class="fixed inset-0 bg-black/90 hidden flex items-center justify-center p-4 z-[200] modal">
    <div class="relative max-w-4xl w-full">
        <button onclick="closeScreenshotModal()" 
                class="absolute -top-12 right-0 text-white hover:text-red-400 text-xl transition-colors flex items-center gap-2">
            <i class="fas fa-times-circle"></i> ပိတ်ရန်
        </button>
        <img id="screenshotViewer" class="w-full rounded-2xl shadow-2xl border-4 border-white" src="" alt="Screenshot"
             onerror="this.onerror=null; this.src='https://via.placeholder.com/800x600?text=Image+Not+Found';">
        <div class="absolute -bottom-8 left-0 text-white text-sm flex gap-2">
            <a id="downloadScreenshot" href="#" download class="bg-emerald-600 px-3 py-1 rounded text-xs hover:bg-emerald-700 transition">
                <i class="fas fa-download"></i> ဒေါင်းလုဒ်
            </a>
            <a id="openScreenshot" href="#" target="_blank" class="bg-blue-600 px-3 py-1 rounded text-xs hover:bg-blue-700 transition">
                <i class="fas fa-external-link-alt"></i> ဖွင့်ရန်
            </a>
        </div>
    </div>
</div>

<script>
    // Modal Functions
    function openModal(id) { 
        document.getElementById(id).classList.remove('hidden'); 
    }
    
    function closeModal(id) { 
        document.getElementById(id).classList.add('hidden'); 
    }
    
    function openEditModal(data) {
        document.getElementById('edit_id').value = data.id;
        document.getElementById('edit_name').value = data.name;
        document.getElementById('edit_category').value = data.category || '';
        document.getElementById('edit_price').value = data.price;
        document.getElementById('edit_stock').value = data.stock;
        openModal('editModal');
    }
    
    // Screenshot viewer functions
    function viewScreenshot(path) {
        var modal = document.getElementById('screenshotModal');
        var viewer = document.getElementById('screenshotViewer');
        var downloadLink = document.getElementById('downloadScreenshot');
        var openLink = document.getElementById('openScreenshot');
        
        if (modal && viewer) {
            viewer.src = path;
            downloadLink.href = path;
            openLink.href = path;
            modal.classList.remove('hidden');
        }
    }
    
    function closeScreenshotModal() {
        document.getElementById('screenshotModal').classList.add('hidden');
    }
    
    // User delete confirmation with name
    function confirmUserDelete(username) {
        return confirm('အသုံးပြုသူ "' + username + '" ကို ဖျက်မှာလား?\nသတိ: ဖျက်ပါက ပြန်ယူ၍မရပါ။');
    }
    
    // Edit user function (placeholder)
    function editUser(userId) {
        alert('အသုံးပြုသူ #' + userId + ' ကို ပြင်ဆင်ရန် - ဤလုပ်ဆောင်ချက် မပြီးသေးပါ။');
    }
    
    // Close modal when clicking outside
    window.onclick = function(event) {
        var modals = ['productModal', 'editModal', 'screenshotModal'];
        for(var i = 0; i < modals.length; i++) {
            var modal = document.getElementById(modals[i]);
            if (event.target == modal) {
                modal.classList.add('hidden');
            }
        }
    }
    
    // Keyboard shortcut - ESC to close modals
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeModal('productModal');
            closeModal('editModal');
            closeScreenshotModal();
        }
    });
    
    // Show success message if exists
    <?php if(isset($_SESSION['user_message'])): ?>
    document.addEventListener('DOMContentLoaded', function() {
        alert('<?php echo $_SESSION['user_message']; ?>');
        <?php unset($_SESSION['user_message']); ?>
    });
    <?php endif; ?>
</script>

</body>
</html>