<?php
session_start();

// Product Users Login Check
$is_product_user_logged_in = isset($_SESSION['product_user_id']);
$product_user_name = '';
$product_user_email = '';

if($is_product_user_logged_in) {
    $product_user_name = isset($_SESSION['product_user_name']) ? $_SESSION['product_user_name'] : '';
    $product_user_email = isset($_SESSION['product_user_email']) ? $_SESSION['product_user_email'] : '';
}

// Admin/System Users Login Check (old users table)
$is_admin_logged_in = isset($_SESSION['user_id']);

// For backward compatibility - if admin is logged in, use that
$display_name = '';
if($is_admin_logged_in) {
    $display_name = isset($_SESSION['email']) ? $_SESSION['email'] : '';
    $display_name = explode('@', $display_name)[0];
    $display_name = ucfirst($display_name);
}

$host = "localhost";
$username = "root";
$password = ""; 
$dbname = "patheininfodb";

$conn = new mysqli($host, $username, $password, $dbname);
$conn->set_charset("utf8mb4");

$db_error = "";
if ($conn->connect_error) {
    $db_error = "Database ချိတ်ဆက်မှု မအောင်မြင်ပါ: " . $conn->connect_error;
}

// --- AYEYARWADY DISTRICTS (CATEGORIES) ---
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

// --- ORDER SUBMISSION LOGIC ---
if (isset($_POST['place_order'])) {
    // Check if user is logged in
    $is_logged_in = false;
    if(isset($_SESSION['product_user_id']) || isset($_SESSION['user_id'])) {
        $is_logged_in = true;
    }
    
    // Only allow order if logged in
    if(!$is_logged_in) {
        $_SESSION['error_msg'] = "ကျေးဇူးပြု၍ အကောင့်ဝင်ပြီးမှ မှာယူနိုင်ပါသည်။";
        header("Location: product.php");
        exit();
    }
    
    $name = $conn->real_escape_string($_POST['cus_name']);
    $phone = $conn->real_escape_string($_POST['cus_phone']);
    $payment = isset($_POST['payment_method']) ? $conn->real_escape_string($_POST['payment_method']) : "Not Specified";
    $items_json = $_POST['cart_items']; 
    $total = (int)$_POST['total_amount'];
    $order_id = "ORD-" . time();
    $date = date("Y-m-d H:i:s");
    
    // Screenshot upload handling
    $screenshot_path = "";
    if(isset($_FILES['payment_screenshot']) && $_FILES['payment_screenshot']['error'] == 0) {
        $target_dir = "uploads/screenshots/";
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES["payment_screenshot"]["name"], PATHINFO_EXTENSION);
        $screenshot_name = time() . "_" . uniqid() . "." . $file_extension;
        $target_file = $target_dir . $screenshot_name;
        
        // Check file type
        $allowed_types = array('jpg', 'jpeg', 'png', 'gif', 'webp');
        if(in_array(strtolower($file_extension), $allowed_types)) {
            if(move_uploaded_file($_FILES["payment_screenshot"]["tmp_name"], $target_file)) {
                $screenshot_path = $target_file;
            }
        }
    }
    
    // Get user_id from session - check both admin and product user
    $user_id = 0;
    
    if(isset($_SESSION['product_user_id'])) {
        $user_id = (int)$_SESSION['product_user_id'];
    } elseif(isset($_SESSION['user_id'])) {
        $user_id = (int)$_SESSION['user_id'];
    }
    
    // Insert order with correct column names
    $sql = "INSERT INTO orders (user_id, customer_name, phone, items, total_amount, status, order_date, payment_t, order_number, payment_screenshot) 
            VALUES ($user_id, '$name', '$phone', '$items_json', $total, 'pending', '$date', '$payment', '$order_id', '$screenshot_path')";
    
    if ($conn->query($sql)) {
        $_SESSION['success_msg'] = "Order တင်ခြင်း အောင်မြင်ပါသည်။ Order ID: $order_id";
        
        // Clear cart after successful order
        echo "<script>localStorage.removeItem('my_local_cart');</script>";
        
        header("Location: product.php");
        exit();
    } else {
        $_SESSION['error_msg'] = "Order တင်ရာတွင် အမှားရှိသွားပါသည်: " . $conn->error;
        header("Location: product.php");
        exit();
    }
}

$order_success_msg = "";
if (isset($_SESSION['success_msg'])) {
    $order_success_msg = $_SESSION['success_msg'];
    unset($_SESSION['success_msg']);
}

$order_error_msg = "";
if (isset($_SESSION['error_msg'])) {
    $order_error_msg = $_SESSION['error_msg'];
    unset($_SESSION['error_msg']);
}

// --- DATA FETCHING WITH GUIDE ---
$products_from_db = array();

// First try 'products' table with all columns
$res = $conn->query("SELECT id, name, price, image, description, guide, stock, category FROM products ORDER BY id ASC");

if ($res && $res->num_rows > 0) {
    while($row = $res->fetch_assoc()) {
        // Get image field
        $img = isset($row['image']) ? $row['image'] : '';
        
        // Get stock field 
        $stock = isset($row['stock']) ? (int)$row['stock'] : 0;
        
        // Get category field
        $category = isset($row['category']) ? $row['category'] : '';
        
        // Get description
        $description = isset($row['description']) ? $row['description'] : '';
        
        // Get guide
        $guide = isset($row['guide']) ? $row['guide'] : '';
        
        // CORRECT IMAGE PATH HANDLING
        if (empty($img)) {
            $path = "https://placehold.co/400x400?text=No+Image";
        } 
        else if (strpos($img, 'http') === 0) {
            $path = $img;
        }
        else if (strpos($img, 'Admin/uploads/') === 0 || strpos($img, 'admin/uploads/') === 0) {
            $path = $img;
        }
        else {
            $filename = basename($img);
            $path = "Admin/uploads/" . $filename;
        }
        
        $products_from_db[] = array(
            "id" => (int)$row['id'], 
            "name" => $row['name'], 
            "price" => (int)$row['price'], 
            "img" => $path, 
            "description" => $description,
            "guide" => $guide,
            "stock" => $stock,
            "category" => $category
        );
    }
}

// If no products found, try 'product' table
if (empty($products_from_db)) {
    $res = $conn->query("SELECT id, name, price, img, process, stock FROM product ORDER BY id ASC");
    
    if ($res && $res->num_rows > 0) {
        while($row = $res->fetch_assoc()) {
            $img = isset($row['img']) ? $row['img'] : '';
            $stock = isset($row['stock']) ? (int)$row['stock'] : 0;
            $process = isset($row['process']) ? $row['process'] : '';
            
            // Image path handling
            if (empty($img)) {
                $path = "https://placehold.co/400x400?text=No+Image";
            } else if (strpos($img, 'http') === 0) {
                $path = $img;
            } else {
                $filename = basename($img);
                $path = "Admin/uploads/" . $filename;
            }
            
            $products_from_db[] = array(
                "id" => (int)$row['id'], 
                "name" => $row['name'], 
                "price" => (int)$row['price'], 
                "img" => $path, 
                "description" => $process,
                "guide" => $process,
                "stock" => $stock,
                "category" => 'အခြား'
            );
        }
    }
}

// Group products by category
$products_by_category = array();
foreach($products_from_db as $product) {
    $cat = !empty($product['category']) ? $product['category'] : 'အခြား';
    if(!isset($products_by_category[$cat])) {
        $products_by_category[$cat] = array();
    }
    $products_by_category[$cat][] = $product;
}

// Order History
$history = array();
$h_res = $conn->query("SELECT id, customer_name, phone, items, total_amount, status, order_date, payment_t, order_number, payment_screenshot FROM orders ORDER BY order_date DESC LIMIT 20");
if ($h_res) {
    while($h_row = $h_res->fetch_assoc()) {
        $history[] = $h_row;
    }
}

// Create product names array for JavaScript
$product_names = array();
foreach($products_from_db as $product) {
    $product_names[] = $product['name'];
}

// Create product keywords for matching (English keywords for Myanmar products)
$product_keywords = array();
foreach($products_from_db as $product) {
    $keywords = array();
    $name = $product['name'];
    
    // Myanmar product name to English keyword mapping
    if (strpos($name, 'ခွက်') !== false) $keywords[] = 'cup';
    if (strpos($name, 'ပန်းကန်') !== false) $keywords[] = 'plate';
    if (strpos($name, 'အိုး') !== false) $keywords[] = 'pot';
    if (strpos($name, 'ဇွန်း') !== false) $keywords[] = 'spoon';
    if (strpos($name, 'ခက်ရင်း') !== false) $keywords[] = 'fork';
    if (strpos($name, 'ဓား') !== false) $keywords[] = 'knife';
    if (strpos($name, 'ဖန်ခွက်') !== false) $keywords[] = 'glass';
    if (strpos($name, 'ပုဆိုး') !== false) $keywords[] = 'longyi';
    if (strpos($name, 'ထီး') !== false) $keywords[] = 'umbrella';
    if (strpos($name, 'အင်္ကျီ') !== false) $keywords[] = 'shirt';
    if (strpos($name, 'ဘောင်းဘီ') !== false) $keywords[] = 'pant';
    if (strpos($name, 'ဖိနပ်') !== false) $keywords[] = 'shoe';
    if (strpos($name, 'အိတ်') !== false) $keywords[] = 'bag';
    if (strpos($name, 'ပိုး') !== false) $keywords[] = 'silk';
    if (strpos($name, 'ဝါ') !== false) $keywords[] = 'cotton';
    
    $product_keywords[$product['id']] = $keywords;
}
?>
<!DOCTYPE html>
<html lang="my">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>မြန်မာ့လက်ရာ - ပုသိမ်ထွက်ကုန်များ</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Pyidaungsu:wght@400;500;600;700&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body { 
            font-family: 'Pyidaungsu', sans-serif; 
            background: #f8fafc;
            overflow-x: hidden;
        }
        
        .section-content { display: none; }
        .section-content.active { display: block; }
        
        /* Simple Scrollbar */
        .custom-scroll::-webkit-scrollbar { width: 4px; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #3b82f6; border-radius: 10px; }
        
        /* ========== MAIN CONTAINER - NO SIDEBAR ========== */
        .main-container {
            width: 100%;
            min-height: 100vh;
        }
        
        /* Navbar - Fixed */
        .main-container .bg-primary {
            position: sticky;
            top: 0;
            z-index: 100;
            height: 56px;
        }

        /* Menu Bar - Fixed below navbar */
        .main-container .bg-white.shadow-sm {
            position: sticky;
            top: 56px;
            z-index: 95;
            height: 40px;
        }
        
        /* Top Navigation Bar - Home, Wishlist, History, Scanner, Budget */
        .top-nav-bar {
            background: white;
            border-bottom: 1px solid #e2e8f0;
            padding: 8px 0;
            position: sticky;
            top: 96px;
            z-index: 90;
            box-shadow: 0 2px 10px rgba(59, 130, 246, 0.05);
        }
        
        .nav-scroll {
            display: flex;
            gap: 10px;
            padding: 0 15px;
            overflow-x: auto;
            white-space: nowrap;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        
        .nav-scroll::-webkit-scrollbar {
            display: none;
        }
        
        .nav-item-btn {
            background: #f1f5f9;
            color: #334155;
            font-size: 0.8rem;
            padding: 8px 16px;
            border-radius: 30px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid transparent;
        }
        
        .nav-item-btn i {
            color: #3b82f6;
            font-size: 0.85rem;
        }
        
        .nav-item-btn:hover {
            background: #e2e8f0;
            transform: translateY(-2px);
        }
        
        .nav-item-btn.active {
            background: #3b82f6;
            color: white;
        }
        
        .nav-item-btn.active i {
            color: white;
        }
        
        /* Wishlist Badge */
        .wishlist-count-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background: #ef4444;
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        /* Top Category Bar - Horizontal Scroll */
        .top-category-bar {
            background: white;
            border-bottom: 1px solid #e2e8f0;
            padding: 10px 0;
            position: sticky;
            top: 144px;
            z-index: 85;
            box-shadow: 0 2px 10px rgba(59, 130, 246, 0.05);
            overflow-x: auto;
            white-space: nowrap;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        
        .top-category-bar::-webkit-scrollbar {
            display: none;
        }
        
        .category-scroll {
            display: flex;
            gap: 6px;
            padding: 0 10px;
        }
        
        .top-category-item {
            background: #f1f5f9;
            color: #334155;
            font-size: 0.75rem;
            padding: 8px 16px;
            border-radius: 30px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            white-space: nowrap;
            border: 1px solid transparent;
        }
        
        .top-category-item i {
            color: #3b82f6;
            font-size: 0.8rem;
        }
        
        .top-category-item:hover {
            background: #e2e8f0;
            transform: translateY(-2px);
        }
        
        .top-category-item.active {
            background: #3b82f6;
            color: white;
            border-color: #3b82f6;
            box-shadow: 0 4px 10px rgba(59, 130, 246, 0.3);
        }
        
        .top-category-item.active i {
            color: white;
        }
        
        /* ========== PRODUCT DETAIL PAGE ========== */
        .product-detail-page {
            padding: 15px;
        }

        .product-detail-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
            padding: 20px;
            margin-bottom: 20px;
        }

        /* Product Image Gallery */
        .product-image-gallery {
            position: relative;
            overflow: hidden;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
        }

        .main-image-container {
            position: relative;
            width: 100%;
            height: 350px;
            overflow: hidden;
            background: #f8fafc;
        }

        .main-image {
            width: 100%;
            height: 100%;
            object-fit: contain;
            transition: transform 0.5s ease;
        }

        .image-zoom-btn {
            position: absolute;
            top: 10px;
            right: 10px;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 50%;
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }

        .image-zoom-btn:hover {
            background: white;
            transform: scale(1.1);
        }

        .thumbnail-container {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            overflow-x: auto;
            padding: 5px 0;
        }

        .thumbnail {
            min-width: 60px;
            height: 60px;
            border-radius: 8px;
            overflow: hidden;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.3s ease;
        }

        .thumbnail.active {
            border-color: #3b82f6;
        }

        .thumbnail img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        /* Product Information */
        .product-detail-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1e293b;
            margin: 15px 0 8px 0;
        }

        .product-detail-price {
            font-size: 1.5rem;
            font-weight: 700;
            color: #3b82f6;
            margin-bottom: 15px;
        }

        .product-detail-stock {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 15px;
            background: #f1f5f9;
            border-radius: 30px;
            margin-bottom: 15px;
        }

        .stock-badge-detail {
            padding: 4px 10px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .stock-badge-detail.in-stock {
            background: #10b981;
            color: white;
        }

        .stock-badge-detail.low-stock {
            background: #f59e0b;
            color: white;
        }

        .stock-badge-detail.out-of-stock {
            background: #ef4444;
            color: white;
        }

        /* Product Action Buttons */
        .product-detail-actions {
            display: flex;
            gap: 10px;
            margin: 20px 0;
        }

        .add-to-cart-btn {
            flex: 1;
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            padding: 12px 20px;
            border-radius: 30px;
            border: none;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            box-shadow: 0 4px 15px rgba(59, 130, 246, 0.2);
        }

        .add-to-cart-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(59, 130, 246, 0.3);
        }

        .add-to-cart-btn:disabled {
            background: #cbd5e1;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .wishlist-btn {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            background: white;
            color: #94a3b8;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }

        .wishlist-btn:hover {
            border-color: #ef4444;
            color: #ef4444;
        }

        .wishlist-btn.active {
            background: #ef4444;
            border-color: #ef4444;
            color: white;
        }

        /* Product Tabs */
        .product-tabs {
            display: flex;
            border-bottom: 1px solid #e2e8f0;
            margin: 20px 0;
        }

        .product-tab {
            padding: 10px 20px;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            position: relative;
            transition: all 0.3s ease;
        }

        .product-tab.active {
            color: #3b82f6;
        }

        .product-tab.active::after {
            content: '';
            position: absolute;
            bottom: -1px;
            left: 0;
            right: 0;
            height: 3px;
            background: #3b82f6;
            border-radius: 3px 3px 0 0;
        }

        .tab-content {
            padding: 15px 0;
        }

        .tab-pane {
            display: none;
        }

        .tab-pane.active {
            display: block;
        }

        .detail-content {
            background: #f8fafc;
            padding: 15px;
            border-radius: 12px;
            color: #475569;
            line-height: 1.6;
            font-size: 0.9rem;
            white-space: pre-line;
        }

        /* Social Sharing */
        .social-sharing {
            display: flex;
            gap: 10px;
            margin: 20px 0;
        }

        .social-share-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .social-share-btn:hover {
            transform: translateY(-3px);
        }

        .share-facebook {
            background: #1877f2;
        }

        .share-messenger {
            background: #0084ff;
        }

        .share-telegram {
            background: #2aabee;
        }

        /* Related Products */
        .related-products {
            margin-top: 25px;
        }

        .related-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .related-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 0.8rem;
        }

        .related-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .related-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.15);
        }

        .related-card img {
            width: 100%;
            height: 120px;
            object-fit: cover;
        }

        .related-info {
            padding: 8px;
        }

        .related-name {
            font-size: 0.8rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 3px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .related-price {
            font-size: 0.9rem;
            font-weight: 700;
            color: #3b82f6;
        }

        /* ========== PRODUCT CARD DESIGN ========== */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 0.8rem;
            padding: 0.5rem;
        }

        /* Category Title */
        .category-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1e293b;
            margin: 1.2rem 0 0.8rem 0;
            padding-bottom: 0.3rem;
            border-bottom: 2px solid #3b82f6;
            display: inline-block;
        }

        .category-badge {
            background: #e0f2fe;
            color: #0369a1;
            padding: 2px 6px;
            border-radius: 15px;
            font-size: 0.55rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 3px;
            margin-left: 5px;
        }

        /* Enhanced Product Card */
        .product-card-enhanced {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            position: relative;
            cursor: pointer;
            transform: translateY(0);
        }

        .product-card-enhanced:hover {
            transform: translateY(-8px);
            box-shadow: 0 15px 30px rgba(59, 130, 246, 0.2);
        }

        /* Card Badges */
        .card-badges {
            position: absolute;
            top: 8px;
            left: 8px;
            right: 8px;
            display: flex;
            justify-content: space-between;
            z-index: 2;
        }/* Toast Notification Styles */
.toast-notification {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 15px 20px;
    border-radius: 16px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
    position: relative;
    overflow: hidden;
    animation: slideInDown 0.5s ease;
}

.toast-notification.success {
    background: linear-gradient(135deg, #10b981, #059669);
    border-left: 6px solid #fff;
}

.toast-notification.error {
    background: linear-gradient(135deg, #ef4444, #dc2626);
    border-left: 6px solid #fff;
}

.toast-icon {
    width: 40px;
    height: 40px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    color: white;
}

.toast-content {
    flex: 1;
}

.toast-title {
    color: white;
    font-weight: 700;
    font-size: 0.9rem;
    margin-bottom: 2px;
}

.toast-message {
    color: rgba(255, 255, 255, 0.9);
    font-size: 0.8rem;
}

.toast-close {
    background: rgba(255, 255, 255, 0.2);
    border: none;
    border-radius: 50%;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    cursor: pointer;
    transition: all 0.3s ease;
}

.toast-close:hover {
    background: rgba(255, 255, 255, 0.3);
    transform: rotate(90deg);
}

@keyframes slideInDown {
    from {
        transform: translateY(-100px);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}

@keyframes slideOutUp {
    from {
        transform: translateY(0);
        opacity: 1;
    }
    to {
        transform: translateY(-100px);
        opacity: 0;
    }
}

/* Mobile Responsive */
@media (max-width: 768px) {
    .toast-notification {
        padding: 12px 15px;
    }
    
    .toast-icon {
        width: 30px;
        height: 30px;
        font-size: 1rem;
    }
    
    .toast-title {
        font-size: 0.8rem;
    }
    
    .toast-message {
        font-size: 0.75rem;
    }
}

        .stock-badge {
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.6rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 3px;
            background: rgba(255, 255, 255, 0.9);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .stock-badge i {
            font-size: 0.5rem;
        }

        .stock-badge.in-stock {
            background: rgba(16, 185, 129, 0.9);
            color: white;
        }

        .stock-badge.low-stock {
            background: rgba(245, 158, 11, 0.9);
            color: white;
        }

        .stock-badge.out-of-stock {
            background: rgba(239, 68, 68, 0.9);
            color: white;
        }

        .hot-badge {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.55rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 3px;
            box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
        }

        .new-badge {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.55rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 3px;
            box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
        }

        /* Product Image */
        .product-image-container {
            position: relative;
            width: 100%;
            height: 160px;
            overflow: hidden;
            background: #f8fafc;
        }

        .product-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.7s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }

        .product-card-enhanced:hover .product-image {
            transform: scale(1.15);
        }

        /* Quick Actions */
        .quick-actions {
            position: absolute;
            bottom: 8px;
            right: 8px;
            display: flex;
            gap: 6px;
            opacity: 0;
            transform: translateY(10px);
            transition: all 0.3s ease;
        }

        .product-card-enhanced:hover .quick-actions {
            opacity: 1;
            transform: translateY(0);
        }

        .quick-action-btn {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.9);
            color: #334155;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
            transition: all 0.3s ease;
        }

        .quick-action-btn:hover {
            background: white;
            transform: scale(1.1);
        }

        .quick-action-btn.add {
            color: #10b981;
        }

        .quick-action-btn.wishlist {
            color: #ef4444;
        }

        .quick-action-btn.view {
            color: #3b82f6;
        }

        /* Out of Stock Overlay */
        .out-of-stock-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.6);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 3;
        }

        .out-of-stock-text {
            background: white;
            color: #ef4444;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 700;
        }

        /* Product Info */
        .product-info {
            padding: 12px;
        }

        .product-category {
            font-size: 0.65rem;
            color: #3b82f6;
            font-weight: 600;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .product-name {
            font-size: 0.85rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 6px;
            line-height: 1.2;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            min-height: 2rem;
        }

        .product-price {
            font-size: 1.1rem;
            font-weight: 700;
            color: #3b82f6;
            margin-bottom: 8px;
        }

        /* Stock Progress */
        .stock-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 4px;
            font-size: 0.6rem;
        }

        .stock-label {
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 3px;
        }

        .stock-count {
            font-weight: 600;
            color: #1e293b;
        }

        .stock-count.low {
            color: #f59e0b;
        }

        .stock-count.critical {
            color: #ef4444;
        }

        .progress-enhanced {
            height: 4px;
            background: #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
            margin-bottom: 10px;
        }

        .progress-fill {
            height: 100%;
            border-radius: 10px;
            transition: width 0.5s ease;
        }

        .progress-fill.high {
            background: linear-gradient(90deg, #10b981, #059669);
        }

        .progress-fill.medium {
            background: linear-gradient(90deg, #3b82f6, #2563eb);
        }

        .progress-fill.low {
            background: linear-gradient(90deg, #ef4444, #dc2626);
        }

        /* Action Buttons */
        .product-actions {
            display: flex;
            gap: 6px;
        }

        .add-btn {
            flex: 1;
            background: linear-gradient(135deg, #1e293b, #334155);
            color: white;
            padding: 6px;
            border-radius: 25px;
            border: none;
            font-size: 0.7rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }

        .add-btn:hover {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.3);
        }

        .add-btn:disabled {
            background: #cbd5e1;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .wish-btn {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            border: 1px solid #e2e8f0;
            background: white;
            color: #94a3b8;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .wish-btn:hover {
            border-color: #ef4444;
            color: #ef4444;
            transform: translateY(-2px);
        }

        .wish-btn.active {
            background: #ef4444;
            border-color: #ef4444;
            color: white;
        }

        /* Filter Bar */
        .filter-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 0.8rem 0;
            padding: 0 0.5rem;
        }

        .section-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1e293b;
        }

        .filter-select {
            padding: 0.3rem 1.2rem 0.3rem 0.6rem;
            border-radius: 25px;
            border: 1px solid #e2e8f0;
            font-size: 0.7rem;
            background: white;
            cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='10' viewBox='0 0 24 24' fill='none' stroke='%233b82f6' stroke-width='2'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 0.4rem center;
        }

        /* Search Bar */
        .search-container {
            max-width: 400px;
            margin: 0.8rem auto;
            padding: 0 1rem;
            position: relative;
        }

        .search-input {
            width: 100%;
            padding: 0.6rem 1rem 0.6rem 2.2rem;
            border-radius: 30px;
            border: 1px solid #e2e8f0;
            font-size: 0.8rem;
            background: white;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 3px 15px rgba(59, 130, 246, 0.1);
        }

        .search-icon {
            position: absolute;
            left: 1.6rem;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.8rem;
        }

        /* History Card */
        .history-grid {
            display: flex;
            flex-direction: column;
            gap: 0.8rem;
        }

        .history-card {
            background: white;
            border-radius: 14px;
            padding: 1rem;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.05);
        }

        .history-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
        }

        .history-order-number {
            font-weight: 600;
            color: #3b82f6;
            font-size: 0.8rem;
        }

        .history-status {
            padding: 3px 10px;
            border-radius: 15px;
            font-size: 0.65rem;
            font-weight: 600;
        }

        .history-status.pending {
            background: #fef3c7;
            color: #d97706;
        }

        .history-status.completed {
            background: #d1fae5;
            color: #059669;
        }

        .history-status.rejected {
            background: #fee2e2;
            color: #dc2626;
        }

        .history-customer {
            color: #1e293b;
            margin-bottom: 4px;
            font-size: 0.9rem;
        }

        .history-total {
            font-size: 1rem;
            font-weight: 700;
            color: #059669;
            margin-bottom: 4px;
        }

        .history-date {
            color: #64748b;
            font-size: 0.7rem;
        }

        /* Back Button */
        .back-btn {
            background: white;
            border: 1px solid #3b82f6;
            color: #3b82f6;
            padding: 6px 16px;
            border-radius: 25px;
            font-size: 0.8rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 15px;
        }

        .back-btn:hover {
            background: #3b82f6;
            color: white;
        }

        /* Cart Sidebar */
        .cart-sidebar {
            position: fixed;
            right: 0;
            top: 0;
            width: 100%;
            max-width: 350px;
            height: 100vh;
            background: white;
            box-shadow: -3px 0 20px rgba(59, 130, 246, 0.15);
            z-index: 1000;
            transform: translateX(100%);
            transition: transform 0.3s ease;
            display: flex;
            flex-direction: column;
        }

        .cart-sidebar.open {
            transform: translateX(0);
        }

        .cart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .cart-items {
            flex: 1;
            overflow-y: auto;
            padding: 1rem;
        }

        .cart-footer {
            padding: 1rem;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
        }

        /* Login Required Overlay */
        .login-required-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
        }

        .login-required-overlay.active {
            display: flex;
        }

        .login-required-box {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            max-width: 350px;
            text-align: center;
            animation: slideUp 0.3s ease;
        }

        .login-required-box i {
            font-size: 3rem;
            color: #3b82f6;
            margin-bottom: 1rem;
        }

        .login-required-box h3 {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }

        .login-required-box p {
            color: #64748b;
            font-size: 0.9rem;
            margin-bottom: 1.5rem;
        }

        .login-required-box .btn-login {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
        }

        .login-required-box .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(59, 130, 246, 0.3);
        }

        .login-required-box .btn-cancel {
            background: #f1f5f9;
            color: #64748b;
            padding: 10px 20px;
            border-radius: 30px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
            margin-top: 10px;
        }

        /* Image Scanner */
        .image-scanner-container {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
        }

        .upload-area {
            border: 2px dashed #3b82f6;
            border-radius: 16px;
            padding: 2rem;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 1rem;
            background: #f8fafc;
        }

        .upload-area:hover {
            background: #e2e8f0;
            border-color: #2563eb;
        }

        .upload-icon {
            width: 60px;
            height: 60px;
            background: #3b82f6;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            margin: 0 auto 1rem;
        }

        .preview-image {
            max-width: 100%;
            max-height: 200px;
            border-radius: 12px;
            margin-bottom: 1rem;
        }

        .scan-btn {
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 30px;
            padding: 10px 20px;
            font-weight: 600;
            width: 100%;
            transition: all 0.3s ease;
        }

        .scan-btn:hover {
            background: #2563eb;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(59, 130, 246, 0.3);
        }

        .scan-btn:disabled {
            background: #cbd5e1;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .found-products {
            margin-top: 1.5rem;
        }

        .found-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 0.8rem;
            background: #f8fafc;
            border-radius: 12px;
            margin-bottom: 0.5rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .found-item:hover {
            background: #e2e8f0;
            transform: translateX(5px);
        }

        .found-item img {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 8px;
        }

        .found-info {
            flex: 1;
        }

        .found-name {
            font-weight: 600;
            font-size: 0.9rem;
        }

        .found-price {
            color: #059669;
            font-weight: 700;
            font-size: 0.85rem;
        }

        .match-score {
            background: #10b981;
            color: white;
            padding: 2px 8px;
            border-radius: 15px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        /* Modal Styles */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
        }

        .modal-overlay.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalSlideUp 0.3s ease;
        }

        @keyframes modalSlideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.2rem;
            cursor: pointer;
            color: #64748b;
        }

        .modal-body {
            padding: 1rem;
        }

        /* Image Zoom Modal */
        .image-zoom-modal {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.9);
            z-index: 3000;
            display: none;
            align-items: center;
            justify-content: center;
        }

        .image-zoom-modal.active {
            display: flex;
        }

        .zoomed-image {
            max-width: 90%;
            max-height: 90%;
            object-fit: contain;
            border-radius: 8px;
        }

        .zoom-close {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: white;
            font-size: 1.5rem;
        }

        /* Wishlist Page */
        .wishlist-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
            gap: 0.8rem;
            padding: 0.5rem;
        }

        .empty-wishlist {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 16px;
        }

        .empty-wishlist i {
            font-size: 3rem;
            color: #94a3b8;
            margin-bottom: 1rem;
        }

        .empty-wishlist p {
            color: #64748b;
            margin-bottom: 1.5rem;
        }

        /* Responsive */
        @media (max-width: 640px) {
            .product-grid {
                grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
            }
            .product-image-container {
                height: 140px;
            }
            .top-nav-bar {
                top: 96px;
            }
            .top-category-bar {
                top: 144px;
            }
            .main-image-container {
                height: 250px;
            }
            .product-detail-actions {
                position: sticky;
                bottom: 0;
                background: white;
                padding: 10px;
                margin: 0;
                box-shadow: 0 -5px 15px rgba(0, 0, 0, 0.1);
                border-radius: 0;
            }
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <!-- Combined Top Navbar with Left, Center, Right Layout -->
<nav class="bg-primary py-2 px-3" style="background: #3b82f6 !important; position: sticky; top: 0; z-index: 1000;">
    <div class="d-flex justify-content-between align-items-center">
        <!-- Left side: Logo and Pathein City Text -->
        <div class="d-flex align-items-center gap-2">
            <a href="index.php" class="text-white fw-bold text-decoration-none d-flex align-items-center gap-2">
                <img src="Photo/u.png" width="45" height="35" alt="Logo">
                <span style="font-size: 0.9rem;">ပုသိမ်မြို့</span>
            </a>
        </div>

        <!-- Center: Navigation Menu -->
        <div class="d-flex align-items-center">
            <ul class="nav">
                <li class="nav-item"><a href="Academic.php" class="nav-link text-white py-1 px-3">ပညာရေး</a></li>
                <li class="nav-item"><a href="#" class="nav-link text-white py-1 px-3">ကျန်းမာရေး</a></li>
                <li class="nav-item"><a href="#" class="nav-link text-white py-1 px-3">သယ်ယူပို့ဆောင်ရေး</a></li>
                <li class="nav-item"><a href="#" class="nav-link text-white py-1 px-3">ဟိုတယ်</a></li>
                <li class="nav-item"><a href="#" class="nav-link text-white py-1 px-3">လည်ပတ်စရာ</a></li>
                <li class="nav-item"><a href="product.php" class="nav-link text-white fw-bold py-1 px-3">ထွက်ကုန်များ</a></li>
            </ul>
        </div>

        <!-- Right side: Login/Register and Cart -->
        <div class="d-flex align-items-center gap-2">
            <?php if($is_product_user_logged_in): ?>
                <!-- Product User Logged In -->
                <span class="text-white small">
                    <i class="bi bi-person-circle"></i> 
                    <span class="fw-bold"><?php echo htmlspecialchars($product_user_name); ?></span>
                    <small class="text-white-50">(Customer)</small>
                </span>
                <a class="btn btn-outline-light btn-sm" href="Admin/product_logout.php">ထွက်</a>
            
            <?php elseif($is_admin_logged_in): ?>
                <!-- Admin User Logged In -->
                <span class="text-white small">
                    <i class="bi bi-person-circle"></i> 
                    <span class="fw-bold"><?php echo htmlspecialchars($display_name); ?></span>
                    <small class="text-white-50">(Admin)</small>
                </span>
                <a class="btn btn-outline-light btn-sm" href="Admin/logout.php">ထွက်</a>
            
            <?php else: ?>
                <!-- No User Logged In -->
                <a class="btn btn-outline-light btn-sm me-1" href="Admin/product_login.php">ဝင်ရန်</a>
                <a class="btn btn-light btn-sm" href="Admin/product_register.php">စာရင်းသွင်း</a>
            <?php endif; ?>
            
            <button onclick="toggleCart()" class="btn btn-light btn-sm position-relative">
                        <i class="bi bi-cart"></i>
                        <span id="cart-count-badge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 8px;">0</span>
                    </button>
        </div>
    </div>
</nav>

<!-- Top Navigation Bar - Home, Wishlist, History, Scanner, Budget (Sticky below main nav) -->
<div class="top-nav-bar" style="position: sticky; top: 56px; z-index: 999; background: white; border-bottom: 1px solid #e2e8f0; padding: 8px 0; box-shadow: 0 2px 10px rgba(59, 130, 246, 0.05);">
    <div class="nav-scroll" style="display: flex; gap: 10px; padding: 0 15px; overflow-x: auto; white-space: nowrap; -webkit-overflow-scrolling: touch; scrollbar-width: none; -ms-overflow-style: none;">
        <button class="nav-item-btn active" onclick="showSection('home')" style="background: #3b82f6; color: white; font-size: 0.8rem; padding: 8px 16px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; border: 1px solid transparent;">
            <i class="fas fa-home" style="color: white;"></i> ပင်မ
        </button>
        <button class="nav-item-btn" onclick="showSection('wishlist')" style="background: #f1f5f9; color: #334155; font-size: 0.8rem; padding: 8px 16px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; border: 1px solid transparent;">
            <i class="fas fa-heart" style="color: #3b82f6;"></i> အကြိုက်ဆုံး
            <span id="wishlist-count-badge" class="badge bg-danger" style="font-size: 0.6rem;">0</span>
        </button>
        <button class="nav-item-btn" onclick="showSection('history')" style="background: #f1f5f9; color: #334155; font-size: 0.8rem; padding: 8px 16px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; border: 1px solid transparent;">
            <i class="fas fa-history" style="color: #3b82f6;"></i> မှတ်တမ်း
        </button>
        <button class="nav-item-btn" onclick="showSection('scanner')" style="background: #f1f5f9; color: #334155; font-size: 0.8rem; padding: 8px 16px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; border: 1px solid transparent;">
            <i class="fas fa-camera" style="color: #3b82f6;"></i> ပုံရှာ
        </button>
        <button class="nav-item-btn" onclick="showSection('budget-finder')" style="background: #f1f5f9; color: #334155; font-size: 0.8rem; padding: 8px 16px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; border: 1px solid transparent;">
            <i class="fas fa-calculator" style="color: #3b82f6;"></i> ဘတ်ဂျက်
        </button>
    </div>
</div>

<!-- Top Category Bar - Horizontal Scroll (Sticky below home/wishlist bar) -->
<div class="top-category-bar" style="position: sticky; top: 104px; z-index: 998; background: white; border-bottom: 1px solid #e2e8f0; padding: 10px 0; box-shadow: 0 2px 10px rgba(59, 130, 246, 0.05); overflow-x: auto; white-space: nowrap; -webkit-overflow-scrolling: touch; scrollbar-width: none; -ms-overflow-style: none;">
    <div class="category-scroll" style="display: flex; gap: 6px; padding: 0 10px;">
        <button class="top-category-item active" onclick="filterByCategory('all')" style="background: #3b82f6; color: white; font-size: 0.75rem; padding: 8px 16px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; border: 1px solid transparent; box-shadow: 0 4px 10px rgba(59, 130, 246, 0.3);">
            <i class="fas fa-globe-asia" style="color: white;"></i> အားလုံး
        </button>
        <?php foreach($ayeyarwady_districts as $district): ?>
        <button class="top-category-item" onclick="filterByCategory('<?php echo htmlspecialchars($district); ?>')" style="background: #f1f5f9; color: #334155; font-size: 0.75rem; padding: 8px 16px; border-radius: 30px; cursor: pointer; transition: all 0.3s ease; font-weight: 500; display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; border: 1px solid transparent;">
            <i class="fas fa-map-pin" style="color: #3b82f6;"></i> <?php echo htmlspecialchars($district); ?>
        </button>
        <?php endforeach; ?>
    </div>
</div>

<!-- Add this CSS to your style section to ensure proper sticky behavior -->
<style>
    /* Ensure proper stacking of sticky elements */
    .bg-primary {
        position: sticky;
        top: 0;
        z-index: 1000;
    }
    
    .top-nav-bar {
        position: sticky;
        top: 56px; /* Height of main navbar */
        z-index: 999;
    }
    
    .top-category-bar {
        position: sticky;
        top: 104px; /* Height of main navbar (56px) + top-nav-bar (48px) */
        z-index: 998;
    }
    
    /* Adjust main content padding to account for sticky headers */
    main.container {
        padding-top: 10px;
    }
    
    /* For mobile responsiveness */
    @media (max-width: 640px) {
        .top-nav-bar {
            top: 56px;
        }
        .top-category-bar {
            top: 104px;
        }
    }
    
    /* Smooth scrolling for anchor links */
    html {
        scroll-behavior: smooth;
    }
    
    /* Active states */
    .nav-item-btn.active {
        background: #3b82f6 !important;
        color: white !important;
    }
    
    .nav-item-btn.active i {
        color: white !important;
    }
    
    .top-category-item.active {
        background: #3b82f6 !important;
        color: white !important;
        border-color: #3b82f6 !important;
        box-shadow: 0 4px 10px rgba(59, 130, 246, 0.3) !important;
    }
    
    .top-category-item.active i {
        color: white !important;
    }
    
    /* Hide scrollbars but keep functionality */
    .nav-scroll::-webkit-scrollbar,
    .category-scroll::-webkit-scrollbar {
        display: none;
    }
    
    .nav-scroll,
    .category-scroll {
        -ms-overflow-style: none;
        scrollbar-width: none;
    }
</style>

        <!-- Notifications -->
       <?php if($order_success_msg != ""): ?>
    <div class="position-fixed start-50 translate-middle-x mt-3" style="top: 70px; z-index: 9999; width: 90%; max-width: 450px;">
        <div class="toast-notification success animate__animated animate__slideInDown">
            <div class="toast-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="toast-content">
                <div class="toast-title">အောင်မြင်ပါသည်</div>
                <div class="toast-message"><?php echo $order_success_msg; ?></div>
            </div>
            <button class="toast-close" onclick="this.parentElement.remove()">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
<?php endif; ?>

<?php if($order_error_msg != ""): ?>
    <div class="position-fixed start-50 translate-middle-x mt-3" style="top: 70px; z-index: 9999; width: 90%; max-width: 450px;">
        <div class="toast-notification error animate__animated animate__slideInDown">
            <div class="toast-icon">
                <i class="fas fa-exclamation-circle"></i>
            </div>
            <div class="toast-content">
                <div class="toast-title">အမှားရှိသွားပါသည်</div>
                <div class="toast-message"><?php echo $order_error_msg; ?></div>
            </div>
            <button class="toast-close" onclick="this.parentElement.remove()">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
<?php endif; ?>
        <?php if($order_error_msg != ""): ?>
            <div class="position-fixed top-0 end-0 m-3 z-3" style="font-size: 0.8rem;">
                <div class="bg-danger text-white px-3 py-2 rounded-3 shadow">
                    <i class="fas fa-exclamation-circle me-1"></i>
                    <?php echo $order_error_msg; ?>
                    <button class="btn-close btn-close-white ms-2" style="font-size: 0.6rem;" onclick="this.parentElement.remove()"></button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Login Required Overlay -->
        <div class="login-required-overlay" id="loginRequiredOverlay" onclick="if(event.target===this) hideLoginRequired()">
            <div class="login-required-box">
                <i class="fas fa-lock"></i>
                <h3>အကောင့်ဝင်ရန် လိုအပ်ပါသည်</h3>
                <p>ကျေးဇူးပြု၍ အကောင့်ဝင်ပြီးမှ မှာယူနိုင်ပါသည်။</p>
                <button class="btn-login" onclick="window.location.href='Admin/product_login.php'">ဝင်ရန်</button>
                <button class="btn-cancel" onclick="hideLoginRequired()">ပိတ်မည်</button>
            </div>
        </div>

        <!-- Main Content Sections -->
        <main class="container py-3">

            <!-- Home Section -->
            <section id="home" class="section-content active">
                <!-- Search -->
                <div class="search-container">
                    <i class="fas fa-search search-icon"></i>
                    <input type="text" id="searchInput" placeholder="ပစ္စည်းရှာရန်..." class="search-input">
                    <button onclick="clearSearch()" id="clearSearchBtn" class="btn btn-sm position-absolute end-0 top-50 translate-middle-y me-2 d-none" style="font-size: 0.7rem;">×</button>
                </div>
                <div id="searchStats" class="text-center text-success small mb-2"></div>
                
                <!-- Filter -->
                <div class="filter-bar">
                    <h2 class="section-title" id="currentCategoryTitle">အားလုံး</h2>
                    <select id="sortFilter" onchange="sortProducts()" class="filter-select">
                        <option value="default">ပုံမှန်</option>
                        <option value="price-low">ဈေးနည်း→များ</option>
                        <option value="price-high">ဈေးများ→နည်း</option>
                        <option value="name-asc">အမည် (က→အ)</option>
                        <option value="name-desc">အမည် (အ→က)</option>
                        <option value="stock-high">လက်ကျန်များ→နည်း</option>
                    </select>
                </div>
                
                <!-- Product Grid by Category -->
                <div id="productGridContainer">
                    <?php if(!empty($products_by_category)): ?>
                        <?php foreach($products_by_category as $category_name => $category_products): ?>
                        <div class="category-section" data-category="<?php echo htmlspecialchars($category_name); ?>">
                            <h3 class="category-title">
                                <?php echo htmlspecialchars($category_name); ?>
                                <span class="category-badge"><i class="fas fa-map-pin"></i> ဧရာဝတီ</span>
                            </h3>
                            <div class="product-grid category-grid" data-category="<?php echo htmlspecialchars($category_name); ?>">
                                <?php foreach ($category_products as $index => $p): 
                                    $stock = isset($p['stock']) ? (int)$p['stock'] : 0;
                                    $guide = isset($p['guide']) ? $p['guide'] : '';
                                    
                                    // Stock status
                                    if ($stock <= 0) {
                                        $stock_class = 'out-of-stock';
                                        $stock_text = 'ကုန်';
                                        $stock_icon = 'fa-times-circle';
                                        $btn_disabled = 'disabled';
                                        $btn_text = 'မရနိုင်';
                                    } else if ($stock <= 5) {
                                        $stock_class = 'low-stock';
                                        $stock_text = 'အလွန်နည်း';
                                        $stock_icon = 'fa-exclamation-triangle';
                                        $btn_disabled = '';
                                        $btn_text = 'ထည့်';
                                    } else if ($stock <= 15) {
                                        $stock_class = 'low-stock';
                                        $stock_text = 'လက်ကျန်နည်း';
                                        $stock_icon = 'fa-exclamation-circle';
                                        $btn_disabled = '';
                                        $btn_text = 'ထည့်';
                                    } else {
                                        $stock_class = 'in-stock';
                                        $stock_text = 'လက်ကျန်';
                                        $stock_icon = 'fa-check-circle';
                                        $btn_disabled = '';
                                        $btn_text = 'ထည့်';
                                    }
                                    
                                    $progress = $stock > 0 ? min(100, ($stock / 30) * 100) : 0;
                                    $progress_class = $progress <= 20 ? 'low' : ($progress <= 50 ? 'medium' : 'high');
                                    
                                    $isHot = ($index < 2 && $stock > 0);
                                    $isNew = ($index < 3 && $stock > 0);
                                ?>
                                <div class="product-card-enhanced" 
                                     data-name="<?php echo strtolower(htmlspecialchars($p['name'])); ?>" 
                                     data-id="<?php echo $p['id']; ?>" 
                                     data-price="<?php echo $p['price']; ?>" 
                                     data-name-sort="<?php echo htmlspecialchars($p['name']); ?>"
                                     data-stock="<?php echo $stock; ?>"
                                     data-category="<?php echo htmlspecialchars($category_name); ?>"
                                     onclick="showProductDetail(<?php echo $p['id']; ?>)">
                                    
                                    <!-- Card Badges -->
                                    <div class="card-badges">
                                        <div class="stock-badge <?php echo $stock_class; ?>">
                                            <i class="fas <?php echo $stock_icon; ?>"></i>
                                            <span><?php echo $stock_text; ?></span>
                                            <?php if($stock > 0): ?><span>(<?php echo $stock; ?>)</span><?php endif; ?>
                                        </div>
                                        
                                        
                                    </div>
                                    
                                    <!-- Image -->
                                    <div class="product-image-container">
                                        <img src="<?php echo $p['img']; ?>" class="product-image" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                                        
                                        <?php if($stock <= 0): ?>
                                        <div class="out-of-stock-overlay">
                                            <div class="out-of-stock-text">ကုန်</div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Quick Actions -->
                                        <div class="quick-actions">
                                            <div class="quick-action-btn view" onclick="event.stopPropagation(); showProductDetail(<?php echo $p['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </div>
                                            <div class="quick-action-btn add" onclick="event.stopPropagation(); addToCart(<?php echo $p['id']; ?>)" <?php echo $stock <= 0 ? 'style="opacity: 0.5; cursor: not-allowed;"' : ''; ?>>
                                                <i class="fas fa-shopping-cart"></i>
                                            </div>
                                            <div class="quick-action-btn wishlist" onclick="event.stopPropagation(); toggleWishlist(<?php echo $p['id']; ?>)">
                                                <i class="far fa-heart"></i>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Info -->
                                    <div class="product-info">
                                        <div class="product-category">
                                            <i class="fas fa-tag"></i> <?php echo htmlspecialchars($category_name); ?>
                                        </div>
                                        <h3 class="product-name">
                                            <?php echo htmlspecialchars($p['name']); ?>
                                        </h3>
                                        <div class="product-price"><?php echo number_format($p['price']); ?> Ks</div>
                                        
                                        <?php if($stock > 0): ?>
                                        <div class="stock-info">
                                            <span class="stock-label"><i class="fas fa-box"></i> လက်ကျန်</span>
                                            <span class="stock-count <?php if($stock <= 5) echo 'critical'; elseif($stock <= 15) echo 'low'; ?>">
                                                <?php echo $stock; ?>
                                            </span>
                                        </div>
                                        <div class="progress-enhanced">
                                            <div class="progress-fill <?php echo $progress_class; ?>" style="width: <?php echo $progress; ?>%"></div>
                                        </div>
                                        <?php else: ?>
                                        <div class="stock-info">
                                            <span class="stock-label"><i class="fas fa-times-circle text-danger"></i> လက်ကျန်</span>
                                            <span class="stock-count critical">ကုန်</span>
                                        </div>
                                        <div class="progress-enhanced">
                                            <div class="progress-fill low" style="width: 0%"></div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <!-- Actions -->
                                        <div class="product-actions" onclick="event.stopPropagation()">
                                            <button class="add-btn" onclick="addToCart(<?php echo $p['id']; ?>)"
                                                    <?php echo $btn_disabled; ?>>
                                                <i class="fas fa-shopping-cart"></i> 
                                                <?php echo $btn_text; ?>
                                            </button>
                                            <button class="wish-btn" onclick="toggleWishlist(<?php echo $p['id']; ?>)">
                                                <i class="far fa-heart"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-box-open fa-2x text-secondary mb-2"></i>
                            <p class="text-secondary small">ပစ္စည်းများ မရှိသေးပါ။</p>
                            <?php if($db_error != ""): ?>
                            <div class="alert alert-danger mt-3 small">
                                <?php echo $db_error; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Wishlist Section -->
            <section id="wishlist" class="section-content">
                <h2 class="fs-5 fw-bold mb-3">အကြိုက်ဆုံးပစ္စည်းများ</h2>
                <div id="wishlistContainer" class="wishlist-grid">
                    <!-- Wishlist items will be loaded here by JavaScript -->
                </div>
            </section>

            <!-- Product Detail Section -->
            <section id="product-detail" class="section-content">
                <div id="productDetailContent"></div>
            </section>

            <!-- History Section -->
            <section id="history" class="section-content">
                <h2 class="fs-5 fw-bold mb-3">မှာယူမှုမှတ်တမ်း</h2>
                <div class="history-grid">
                    <?php if(empty($history)): ?>
                        <div class="bg-white p-4 rounded-4 text-center">
                            <i class="fas fa-shopping-bag fa-2x text-secondary mb-2"></i>
                            <p class="text-secondary small">မှတ်တမ်းမရှိသေးပါ။</p>
                        </div>
                    <?php else: ?>
                        <?php foreach($history as $h): 
                            $order_number = isset($h['order_number']) ? $h['order_number'] : ('#' . $h['id']);
                            $payment_t = isset($h['payment_t']) ? $h['payment_t'] : '';
                            $payment_screenshot = isset($h['payment_screenshot']) ? $h['payment_screenshot'] : '';
                            
                            if($h['status'] == 'pending') {
                                $status_class = 'pending';
                                $status_text = 'စောင့်ဆိုင်း';
                            } elseif($h['status'] == 'approved') {
                                $status_class = 'completed';
                                $status_text = 'အတည်ပြုပြီး';
                            } else {
                                $status_class = 'rejected';
                                $status_text = 'ငြင်းပယ်';
                            }
                        ?>
                        <div class="history-card">
                            <div class="history-header">
                                <span class="history-order-number small"><?php echo $order_number; ?></span>
                                <span class="history-status <?php echo $status_class; ?> small"><?php echo $status_text; ?></span>
                            </div>
                            
                            <div class="history-customer small fw-bold"><?php echo htmlspecialchars($h['customer_name']); ?></div>
                            <div class="history-total"><?php echo number_format($h['total_amount']); ?> Ks</div>
                            <div class="history-date small">
                                <i class="far fa-calendar-alt"></i>
                                <?php echo date('d/m/Y', strtotime($h['order_date'])); ?>
                            </div>
                            
                            <?php if(!empty($payment_screenshot)): ?>
                            <button onclick="viewScreenshot('<?php echo $payment_screenshot; ?>')" class="btn btn-sm btn-outline-primary mt-2 w-100 small">
                                <i class="fas fa-image me-1"></i> ငွေလွှဲဖြတ်ပိုင်းကြည့်
                            </button>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Image Scanner Section (Without AI) -->
            <section id="scanner" class="section-content">
                <h2 class="fs-5 fw-bold mb-3">ပုံနဲ့ရှာဖွေမည်</h2>
                <div class="image-scanner-container">
                    <div class="upload-area" onclick="document.getElementById('scan-image').click()">
                        <input type="file" id="scan-image" class="d-none" accept="image/*" onchange="previewScanImage(this)">
                        <div class="upload-icon">
                            <i class="fas fa-cloud-upload-alt"></i>
                        </div>
                        <p class="text-muted mb-0">ပုံကိုနှိပ်၍ရွေးချယ်ပါ သို့မဟုတ် ဆွဲချပါ</p>
                        <small class="text-muted">ပုံအရွယ်အစား 5MB ထက်မကြီးရပါ</small>
                        <img id="scan-preview" class="preview-image d-none mt-3" src="">
                    </div>
                    
                    <button id="scan-button" class="scan-btn mt-3" onclick="findByImage()" disabled>
                        <i class="fas fa-search me-2"></i>ရှာဖွေမည်
                    </button>
                    
                    <button id="scan-reset" class="btn btn-outline-secondary w-100 mt-2" onclick="resetScanner()" style="display: none;">
                        <i class="fas fa-redo me-2"></i>ပြန်ရှာမည်
                    </button>
                    
                    <div id="scan-results" class="found-products mt-4"></div>
                </div>
            </section>

            <!-- Budget Finder Section -->
            <section id="budget-finder" class="section-content">
                <h2 class="fs-5 fw-bold mb-3">ဘတ်ဂျက်ရှာဖွေ</h2>
                <div class="budget-container">
                    <div class="mb-3">
                        <input type="number" id="budgetInput" class="form-control form-control-lg rounded-pill" placeholder="ငွေပမာဏ (Ks)">
                    </div>
                    <button onclick="findByBudget()" class="btn btn-success w-100 py-2 rounded-pill mb-3">ရှာဖွေမည်</button>
                    <div id="budgetResult" class="mt-3"></div>
                </div>
            </section>

            <!-- Product Info Section -->
            <section id="product-info" class="section-content">
                <h2 class="fs-5 fw-bold mb-3">ပစ္စည်းအချက်အလက်များ</h2>
                <div class="bg-white p-4 rounded-4 shadow-sm">
                    <div class="mb-3">
                        <span class="fw-bold">စုစုပေါင်းပစ္စည်း:</span>
                        <span class="text-primary fs-5 ms-2"><?php echo count($products_from_db); ?> မျိုး</span>
                    </div>
                    <div class="mb-3">
                        <span class="fw-bold">အမျိုးအစား:</span>
                        <span class="text-primary fs-5 ms-2"><?php echo count($products_by_category); ?> ခု</span>
                    </div>
                    <div>
                        <span class="fw-bold">စုစုပေါင်းလက်ကျန်:</span>
                        <span class="text-primary fs-5 ms-2"><?php 
                            $total_stock = 0;
                            foreach($products_from_db as $p) {
                                $total_stock += $p['stock'];
                            }
                            echo $total_stock;
                        ?> ခု</span>
                    </div>
                </div>
            </section>
        </main>

        <footer class="bg-primary text-white text-center py-2 mt-3" style="background: #3b82f6 !important; font-size: 0.7rem;">
            <small>© 2026 University of Computer Studies(Pathein) - Pathein Products</small>
        </footer>
    </div>

    <!-- Cart Sidebar -->
    <div class="cart-sidebar" id="cartSidebar">
        <div class="cart-header">
            <h3 class="fs-6">ခြင်းတောင်း</h3>
            <button class="btn btn-sm btn-light" onclick="toggleCart()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="cart-items" id="cart-list"></div>
        
        <div class="cart-footer">
            <div class="cart-total small fw-bold mb-2">
                <span>စုစုပေါင်း</span>
                <span id="cart-total" class="text-success">0 Ks</span>
            </div>
            
            <form method="POST" enctype="multipart/form-data" onsubmit="return validateCart()">
                <input type="hidden" name="cart_items" id="cart_items_input">
                <input type="hidden" name="total_amount" id="total_amount_input">
                
                <!-- Show correct user name in cart form -->
                <?php if($is_product_user_logged_in): ?>
                    <!-- Product User Logged In -->
                    <input type="text" name="cus_name" class="form-control form-control-sm mb-1" 
                           value="<?php echo htmlspecialchars($product_user_name); ?>" readonly>
                <?php elseif($is_admin_logged_in): ?>
                    <!-- Admin User Logged In -->
                    <input type="text" name="cus_name" class="form-control form-control-sm mb-1" 
                           value="<?php echo htmlspecialchars($display_name); ?>" readonly>
                <?php else: ?>
                    <!-- Guest User - Show disabled field -->
                    <input type="text" class="form-control form-control-sm mb-1" 
                           value="အကောင့်ဝင်ရန် လိုအပ်ပါသည်" disabled>
                <?php endif; ?>
                
                <input type="tel" name="cus_phone" class="form-control form-control-sm mb-1" placeholder="ဖုန်းနံပါတ်" required
                       <?php if(!$is_product_user_logged_in && !$is_admin_logged_in): ?>disabled<?php endif; ?>>
                
                <select name="payment_method" class="form-select form-select-sm mb-1" 
                        <?php if(!$is_product_user_logged_in && !$is_admin_logged_in): ?>disabled<?php endif; ?>>
                    <option>Cash on Delivery</option>
                    <option>KBZ Pay</option>
                    <option>Wave Money</option>
                </select>
                
                <input type="file" name="payment_screenshot" class="form-control form-control-sm mb-2" accept="image/*"
                       <?php if(!$is_product_user_logged_in && !$is_admin_logged_in): ?>disabled<?php endif; ?>>
                
                <?php if($is_product_user_logged_in || $is_admin_logged_in): ?>
                    <button type="submit" name="place_order" class="btn btn-success w-100 py-1 rounded-pill small">Order တင်မည်</button>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary w-100 py-1 rounded-pill small" onclick="showLoginRequired()">အကောင့်ဝင်ရန် လိုအပ်ပါသည်</button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Guide Modal -->
    <div class="modal-overlay" id="guideModal" onclick="if(event.target===this) closeGuideModal()">
        <div class="modal-content" style="max-width: 600px;">
            <div class="modal-header">
                <h3 class="fs-5" id="guideModalTitle">လမ်းညွှန်ချက်</h3>
                <button class="modal-close" onclick="closeGuideModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="guideModalContent">
            </div>
        </div>
    </div>

    <!-- Screenshot Modal -->
    <div class="modal-overlay" id="screenshotModal" onclick="if(event.target===this) closeScreenshotModal()">
        <div class="modal-content" style="max-width: 600px;">
            <div class="modal-header">
                <h3 class="fs-5">ငွေလွှဲဖြတ်ပိုင်း</h3>
                <button class="modal-close" onclick="closeScreenshotModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body text-center">
                <img id="screenshotViewer" class="img-fluid rounded-3" src="" alt="">
            </div>
        </div>
    </div>

    <!-- Image Zoom Modal -->
    <div class="image-zoom-modal" id="imageZoomModal" onclick="if(event.target===this) closeImageZoom()">
        <div class="zoom-close" onclick="closeImageZoom()">
            <i class="fas fa-times"></i>
        </div>
        <img id="zoomedImage" class="zoomed-image" src="" alt="">
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        var products = <?php echo json_encode($products_from_db); ?>;
        var productKeywords = <?php echo json_encode($product_keywords); ?>;
        var ayeyarwadyDistricts = <?php echo json_encode($ayeyarwady_districts); ?>;
        var cart = JSON.parse(localStorage.getItem('my_local_cart')) || [];
        var wishlist = JSON.parse(localStorage.getItem('wishlist')) || [];
        var currentScanImage = null;

        // Product keyword mapping (English to Myanmar)
        var keywordMapping = {
            'cup': 'ခွက်',
            'mug': 'ခွက်',
            'plate': 'ပန်းကန်',
            'bowl': 'ပန်းကန်',
            'pot': 'အိုး',
            'spoon': 'ဇွန်း',
            'fork': 'ခက်ရင်း',
            'knife': 'ဓား',
            'glass': 'ဖန်ခွက်',
            'bottle': 'ပုလင်း',
            'longyi': 'ပုဆိုး',
            'umbrella': 'ထီး',
            'shirt': 'အင်္ကျီ',
            'pant': 'ဘောင်းဘီ',
            'shoe': 'ဖိနပ်',
            'bag': 'အိတ်',
            'silk': 'ပိုး',
            'cotton': 'ဝါ',
            'hat': 'ဦးထုပ်',
            'watch': 'နာရီ',
            'ring': 'လက်စွပ်',
            'necklace': 'လည်ဆွဲ',
            'earring': 'နားကပ်',
            'bracelet': 'လက်ကောက်',
            'fan': 'ယပ်',
            'mat': 'ဖျာ',
            'pillow': 'ခေါင်းအုံး',
            'blanket': 'စောင်',
            'curtain': 'ကုလားကာ',
            'table': 'စားပွဲ',
            'chair': 'ထိုင်ခုံ',
            'cabinet': 'ဗီရို',
            'bed': 'အိပ်ရာ',
            'oil': 'ဆီ',
            'soap': 'ဆပ်ပြာ',
            'candle': 'ဖယောင်းတိုင်',
            'fertilizer': 'မြေဩဇာ',
            'coffee': 'ကော်ဖီ',
            'rubber': 'ရာဘာ',
            'bamboo': 'ကြိမ်',
            'hat': 'ဦးထုပ်',
            'basket': 'ခြင်းတောင်း'
        };

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            updateCartUI();
            updateWishlistUI();
            updateWishlistCount();
            
            // Check if there's a saved section in sessionStorage
            var savedSection = sessionStorage.getItem('current_section');
            if(savedSection && document.getElementById(savedSection)) {
                showSection(savedSection);
            } else {
                showSection('home');
            }
            
            document.getElementById('searchInput').addEventListener('input', function(e) {
                searchProducts(e.target.value);
            });
            
            if(window.location.hash && window.location.hash.startsWith('#product-')) {
                var id = window.location.hash.replace('#product-', '');
                showProductDetail(parseInt(id));
            }
        });

        // Login Required Functions
        function showLoginRequired() {
            document.getElementById('loginRequiredOverlay').classList.add('active');
        }

        function hideLoginRequired() {
            document.getElementById('loginRequiredOverlay').classList.remove('active');
        }

        // Update Wishlist Count
        function updateWishlistCount() {
            var countEl = document.getElementById('wishlist-count-badge');
            if(countEl) {
                countEl.innerText = wishlist.length;
            }
        }

        // Load Wishlist Items
        function loadWishlist() {
            var container = document.getElementById('wishlistContainer');
            
            if(wishlist.length === 0) {
                container.innerHTML = `
                    <div class="empty-wishlist">
                        <i class="far fa-heart"></i>
                        <p>အကြိုက်ဆုံးစာရင်းထဲတွင် ပစ္စည်းမရှိသေးပါ။</p>
                        <button class="btn btn-primary rounded-pill" onclick="showSection('home')">
                            <i class="fas fa-shopping-bag me-2"></i>ပစ္စည်းများကြည့်ရန်
                        </button>
                    </div>
                `;
                return;
            }
            
            var html = '';
            wishlist.forEach(id => {
                var p = products.find(p => p.id === id);
                if(p) {
                    var stockText = p.stock > 0 ? 'လက်ကျန်: ' + p.stock : 'ကုန်';
                    var stockClass = p.stock > 0 ? 'text-success' : 'text-danger';
                    
                    html += `
                        <div class="product-card-enhanced" onclick="showProductDetail(${p.id})">
                            <div class="card-badges">
                                <div class="stock-badge ${p.stock <= 0 ? 'out-of-stock' : (p.stock <= 5 ? 'low-stock' : 'in-stock')}">
                                    <i class="fas ${p.stock <= 0 ? 'fa-times-circle' : 'fa-check-circle'}"></i>
                                    <span>${p.stock <= 0 ? 'ကုန်' : 'လက်ကျန်'} (${p.stock})</span>
                                </div>
                                <div class="hot-badge" style="background: #ef4444;">
                                    <i class="fas fa-heart"></i> စိတ်ကြိုက်
                                </div>
                            </div>
                            <div class="product-image-container">
                                <img src="${p.img}" class="product-image" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                                <div class="quick-actions">
                                    <div class="quick-action-btn view" onclick="event.stopPropagation(); showProductDetail(${p.id})">
                                        <i class="fas fa-eye"></i>
                                    </div>
                                    <div class="quick-action-btn add" onclick="event.stopPropagation(); addToCart(${p.id})" ${p.stock <= 0 ? 'style="opacity: 0.5; cursor: not-allowed;"' : ''}>
                                        <i class="fas fa-shopping-cart"></i>
                                    </div>
                                    <div class="quick-action-btn wishlist active" onclick="event.stopPropagation(); toggleWishlist(${p.id})">
                                        <i class="fas fa-heart"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="product-info">
                                <div class="product-category">
                                    <i class="fas fa-tag"></i> ${p.category}
                                </div>
                                <h3 class="product-name">${p.name}</h3>
                                <div class="product-price">${p.price.toLocaleString()} Ks</div>
                                <div class="stock-info">
                                    <span class="stock-label"><i class="fas fa-box"></i> လက်ကျန်</span>
                                    <span class="stock-count ${p.stock <= 5 ? 'critical' : ''}">${p.stock}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }
            });
            
            container.innerHTML = html;
        }
// Auto close notifications after 5 seconds
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(function() {
        document.querySelectorAll('.toast-notification').forEach(function(toast) {
            toast.style.animation = 'slideOutUp 0.04s ease forwards';
            setTimeout(function() {
                if(toast && toast.parentElement) {
                    toast.parentElement.remove();
                }
            }, 500);
        });
    }, 5000);
});
        // Sections
        function showSection(id) {
            document.querySelectorAll('.section-content').forEach(function(s) {
                s.classList.remove('active');
            });
            document.getElementById(id).classList.add('active');
            
            // Save current section to sessionStorage
            sessionStorage.setItem('current_section', id);
            
            // Update active state for nav items
            document.querySelectorAll('.nav-item-btn').forEach(function(btn) {
                btn.classList.remove('active');
                if(btn.getAttribute('onclick') && btn.getAttribute('onclick').includes(id)) {
                    btn.classList.add('active');
                }
            });
            
            // Load wishlist if that section is shown
            if(id === 'wishlist') {
                loadWishlist();
            }
            
            // Reset scanner if that section is shown
            if(id === 'scanner') {
                resetScanner();
            }
        }

        // Product Detail
        function showProductDetail(id) {
            var product = products.find(p => p.id === id);
            if(!product) return;
            
            window.location.hash = 'product-' + id;
            
            var stockClass = '';
            var stockText = '';
            if(product.stock <= 0) {
                stockClass = 'out-of-stock';
                stockText = 'ကုန်သွားပြီ';
            } else if(product.stock <= 5) {
                stockClass = 'low-stock';
                stockText = 'အလွန်နည်း (' + product.stock + ' ခု)';
            } else if(product.stock <= 15) {
                stockClass = 'low-stock';
                stockText = 'လက်ကျန်နည်း (' + product.stock + ' ခု)';
            } else {
                stockClass = 'in-stock';
                stockText = 'အဆင်သင့် (' + product.stock + ' ခု)';
            }
            
            var related = products.filter(p => p.category === product.category && p.id !== product.id).slice(0, 4);
            
            var html = `
                <button class="back-btn" onclick="showSection('home')">
                    <i class="fas fa-arrow-left"></i> နောက်သို့
                </button>
                
                <div class="product-detail-container">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="product-image-gallery">
                                <div class="main-image-container">
                                    <img src="${product.img}" class="main-image" id="mainProductImage" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                                    <div class="image-zoom-btn" onclick="openImageZoom('${product.img}')">
                                        <i class="fas fa-search-plus"></i>
                                    </div>
                                </div>
                                <div class="thumbnail-container">
                                    <div class="thumbnail active" onclick="changeMainImage('${product.img}', this)">
                                        <img src="${product.img}" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                                    </div>
                                    ${related.slice(0, 3).map(p => `
                                        <div class="thumbnail" onclick="changeMainImage('${p.img}', this)">
                                            <img src="${p.img}" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                                        </div>
                                    `).join('')}
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <h1 class="product-detail-title">${product.name}</h1>
                            <div class="product-detail-price">${product.price.toLocaleString()} Ks</div>
                            
                            <div class="product-detail-stock">
                                <span class="stock-badge-detail ${stockClass}">${stockText}</span>
                            </div>
                            
                            <div class="product-detail-actions">
                                <button class="add-to-cart-btn" onclick="addToCart(${product.id})" ${product.stock <= 0 ? 'disabled' : ''}>
                                    <i class="fas fa-shopping-cart"></i> 
                                    ${product.stock <= 0 ? 'မရနိုင်' : 'ခြင်းတောင်းထဲထည့်'}
                                </button>
                                <button class="wishlist-btn" onclick="toggleWishlist(${product.id})">
                                    <i class="far fa-heart"></i>
                                </button>
                            </div>
                            
                            <div class="social-sharing">
                                <div class="social-share-btn share-facebook" onclick="shareOnFacebook(${product.id})">
                                    <i class="fab fa-facebook-f"></i>
                                </div>
                                <div class="social-share-btn share-messenger" onclick="shareOnMessenger(${product.id})">
                                    <i class="fab fa-facebook-messenger"></i>
                                </div>
                                <div class="social-share-btn share-telegram" onclick="shareOnTelegram(${product.id})">
                                    <i class="fab fa-telegram"></i>
                                </div>
                            </div>
                            
                            <div class="product-tabs">
                                <div class="product-tab active" onclick="switchTab('description', this)">ကုန်ပစ္စည်းအကြောင်း</div>
                                <div class="product-tab" onclick="switchTab('guide', this)">လမ်းညွှန်ချက်</div>
                                <div class="product-tab" onclick="switchTab('shipping', this)">ပို့ဆောင်မှု</div>
                            </div>
                            
                            <div class="tab-content">
                                <div class="tab-pane active" id="description-tab">
                                    <div class="detail-content">
                                        ${product.description || 'ဖော်ပြချက်မရှိသေးပါ။'}
                                    </div>
                                </div>
                                <div class="tab-pane" id="guide-tab">
                                    <div class="detail-content" style="white-space: pre-line;">
                                        ${product.guide || 'လမ်းညွှန်ချက်မရှိသေးပါ။'}
                                    </div>
                                </div>
                                <div class="tab-pane" id="shipping-tab">
                                    <div class="detail-content">
                                        <p>ပုသိမ်မြို့အတွင်း တစ်ရက်အတွင်း ပို့ဆောင်ပေးပါသည်။</p>
                                        <p>အခြားမြို့များသို့ ၂-၃ ရက်အတွင်း ရောက်ရှိပါသည်။</p>
                                        <p>ပို့ဆောင်ခ ကျသင့်သည်ကို ပစ္စည်းအမျိုးအစားနှင့် အကွာအဝေးပေါ်မူတည်ပါသည်။</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            if(related.length > 0) {
                html += `
                    <div class="related-products">
                        <div class="related-title">
                            <i class="fas fa-tags"></i>
                            အလားတူပစ္စည်းများ
                        </div>
                        <div class="related-grid">
                `;
                
                related.forEach(p => {
                    html += `
                        <div class="related-card" onclick="showProductDetail(${p.id})">
                            <img src="${p.img}" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                            <div class="related-info">
                                <div class="related-name">${p.name}</div>
                                <div class="related-price">${p.price.toLocaleString()} Ks</div>
                            </div>
                        </div>
                    `;
                });
                
                html += `</div></div>`;
            }
            
            document.getElementById('productDetailContent').innerHTML = html;
            showSection('product-detail');
        }

        // Change main product image
        function changeMainImage(src, thumbnail) {
            document.getElementById('mainProductImage').src = src;
            document.querySelectorAll('.thumbnail').forEach(t => t.classList.remove('active'));
            thumbnail.classList.add('active');
        }

        // Open image zoom modal
        function openImageZoom(src) {
            document.getElementById('zoomedImage').src = src;
            document.getElementById('imageZoomModal').classList.add('active');
        }

        // Close image zoom modal
        function closeImageZoom() {
            document.getElementById('imageZoomModal').classList.remove('active');
        }

        // Switch product detail tabs
        function switchTab(tabName, tabElement) {
            document.querySelectorAll('.product-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            tabElement.classList.add('active');
            
            document.querySelectorAll('.tab-pane').forEach(pane => {
                pane.classList.remove('active');
            });
            document.getElementById(tabName + '-tab').classList.add('active');
        }

        // Share functions
        function shareOnFacebook(productId) {
            var product = products.find(p => p.id === productId);
            if(!product) return;
            
            var url = window.location.href + '#product-' + productId;
            var shareUrl = 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(url);
            window.open(shareUrl, '_blank');
        }

        function shareOnMessenger(productId) {
            var product = products.find(p => p.id === productId);
            if(!product) return;
            
            var url = window.location.href + '#product-' + productId;
            var shareUrl = 'https://www.facebook.com/dialog/send?link=' + encodeURIComponent(url);
            window.open(shareUrl, '_blank');
        }

        function shareOnTelegram(productId) {
            var product = products.find(p => p.id === productId);
            if(!product) return;
            
            var url = window.location.href + '#product-' + productId;
            var text = product.name + ' - ' + product.price.toLocaleString() + ' Ks';
            var shareUrl = 'https://t.me/share/url?url=' + encodeURIComponent(url) + '&text=' + encodeURIComponent(text);
            window.open(shareUrl, '_blank');
        }

        // Category Filter
        function filterByCategory(category) {
            document.querySelectorAll('.top-category-item').forEach(function(item) {
                item.classList.remove('active');
                var itemText = item.innerText.trim().replace('အားလုံး', 'all');
                if(itemText === category || (category === 'all' && item.innerText.trim() === 'အားလုံး')) {
                    item.classList.add('active');
                }
            });
            
            var titleEl = document.getElementById('currentCategoryTitle');
            titleEl.innerText = category === 'all' ? 'အားလုံး' : category;
            
            document.querySelectorAll('.category-section').forEach(function(section) {
                var sectionCategory = section.dataset.category;
                section.style.display = (category === 'all' || sectionCategory === category) ? 'block' : 'none';
            });
        }

        // Cart Functions
        function toggleCart() {
            document.getElementById('cartSidebar').classList.toggle('open');
        }

        function addToCart(pid) {
            var p = products.find(p => p.id === pid);
            if(!p || p.stock <= 0) {
                showNotification('ပစ္စည်းကုန်သွားပါပြီ', 'error');
                return;
            }
            
            var item = cart.find(i => i.id === pid);
            if(item) {
                if(item.qty + 1 > p.stock) {
                    showNotification('လက်ကျန်ထက်ပိုမထည့်နိုင်ပါ', 'error');
                    return;
                }
                item.qty++;
            } else {
                cart.push({id: p.id, name: p.name, price: p.price, img: p.img, qty: 1});
            }
            
            saveCart();
            updateCartUI();
            showNotification('ထည့်ပြီးပါပြီ', 'success');
        }

        function saveCart() {
            localStorage.setItem('my_local_cart', JSON.stringify(cart));
        }

        function updateCartUI() {
            var list = document.getElementById('cart-list');
            var totalEl = document.getElementById('cart-total');
            var countEl = document.getElementById('cart-count-badge');
            var total = 0;
            var qty = 0;
            
            if(cart.length === 0) {
                list.innerHTML = '<div class="text-center py-4"><i class="fas fa-shopping-cart fa-2x text-secondary mb-2"></i><p class="small text-secondary">ခြင်းတောင်းထဲတွင်ဘာမှမရှိပါ</p></div>';
            } else {
                var html = '';
                cart.forEach(item => {
                    total += item.price * item.qty;
                    qty += item.qty;
                    html += `
                        <div class="d-flex gap-2 mb-2 border-bottom pb-1">
                            <img src="${item.img}" style="width: 40px; height: 40px; object-fit: cover; border-radius: 8px;">
                            <div class="flex-grow-1">
                                <p class="small fw-bold mb-0">${item.name}</p>
                                <div class="d-flex align-items-center gap-1">
                                    <button class="btn btn-sm btn-outline-secondary py-0 px-1" onclick="changeQty(${item.id}, -1)">-</button>
                                    <span class="small">${item.qty}</span>
                                    <button class="btn btn-sm btn-outline-success py-0 px-1" onclick="changeQty(${item.id}, 1)">+</button>
                                    <button class="btn btn-sm btn-outline-danger py-0 px-1 ms-1" onclick="removeFromCart(${item.id})">
                                        <i class="fas fa-trash-alt fa-xs"></i>
                                    </button>
                                </div>
                            </div>
                            <span class="small fw-bold">${(item.price * item.qty).toLocaleString()} Ks</span>
                        </div>
                    `;
                });
                list.innerHTML = html;
            }
            
            totalEl.innerText = total.toLocaleString() + ' Ks';
            if(countEl) {
                countEl.innerText = qty;
                countEl.style.display = qty > 0 ? 'inline' : 'none';
            }
            
            document.getElementById('cart_items_input').value = JSON.stringify(cart);
            document.getElementById('total_amount_input').value = total;
        }

        function changeQty(pid, delta) {
            var index = cart.findIndex(i => i.id === pid);
            if(index === -1) return;
            
            var p = products.find(p => p.id === pid);
            var newQty = cart[index].qty + delta;
            
            if(newQty < 1) {
                cart.splice(index, 1);
            } else if(p && newQty > p.stock) {
                showNotification('လက်ကျန်ထက်ပိုမထည့်နိုင်ပါ', 'error');
                return;
            } else {
                cart[index].qty = newQty;
            }
            
            saveCart();
            updateCartUI();
        }

        function removeFromCart(pid) {
            cart = cart.filter(i => i.id !== pid);
            saveCart();
            updateCartUI();
            showNotification('ဖျက်ပြီးပါပြီ', 'info');
        }

        function validateCart() {
            <?php if(!$is_product_user_logged_in && !$is_admin_logged_in): ?>
                showLoginRequired();
                return false;
            <?php endif; ?>
            
            if(cart.length === 0) {
                showNotification('ခြင်းတောင်းထဲတွင်ပစ္စည်းမရှိပါ', 'error');
                return false;
            }
            
            for(var item of cart) {
                var p = products.find(p => p.id === item.id);
                if(p && item.qty > p.stock) {
                    showNotification(item.name + ' လက်ကျန်ထက်ပိုနေပါသည်', 'error');
                    return false;
                }
            }
            
            var name = document.querySelector('input[name="cus_name"]').value;
            var phone = document.querySelector('input[name="cus_phone"]').value;
            
            if(!name || !phone) {
                showNotification('အမည်နှင့်ဖုန်းနံပါတ်ဖြည့်ပါ', 'error');
                return false;
            }
            
            return true;
        }

        // Wishlist
        function toggleWishlist(pid) {
            var index = wishlist.indexOf(pid);
            if(index === -1) {
                wishlist.push(pid);
                showNotification('အကြိုက်ဆုံးစာရင်းထဲထည့်ပြီးပါပြီ', 'success');
            } else {
                wishlist.splice(index, 1);
                showNotification('ဖယ်ရှားပြီးပါပြီ', 'info');
            }
            localStorage.setItem('wishlist', JSON.stringify(wishlist));
            updateWishlistUI();
            updateWishlistCount();
            
            // Reload wishlist if on wishlist page
            if(document.getElementById('wishlist').classList.contains('active')) {
                loadWishlist();
            }
        }

        function updateWishlistUI() {
            document.querySelectorAll('.wish-btn, .quick-action-btn.wishlist').forEach(btn => {
                var card = btn.closest('.product-card-enhanced');
                if(card) {
                    var id = parseInt(card.dataset.id);
                    if(wishlist.indexOf(id) !== -1) {
                        btn.classList.add('active');
                        btn.innerHTML = '<i class="fas fa-heart"></i>';
                    } else {
                        btn.classList.remove('active');
                        btn.innerHTML = '<i class="far fa-heart"></i>';
                    }
                }
            });
        }

        // Sort
        function sortProducts() {
            var sortBy = document.getElementById('sortFilter').value;
            document.querySelectorAll('.category-grid').forEach(container => {
                var cards = Array.from(container.querySelectorAll('.product-card-enhanced'));
                
                cards.sort((a, b) => {
                    var priceA = parseInt(a.dataset.price);
                    var priceB = parseInt(b.dataset.price);
                    var nameA = a.dataset.nameSort || '';
                    var nameB = b.dataset.nameSort || '';
                    var stockA = parseInt(a.dataset.stock) || 0;
                    var stockB = parseInt(b.dataset.stock) || 0;
                    
                    switch(sortBy) {
                        case 'price-low': return priceA - priceB;
                        case 'price-high': return priceB - priceA;
                        case 'name-asc': return nameA.localeCompare(nameB);
                        case 'name-desc': return nameB.localeCompare(nameA);
                        case 'stock-high': return stockB - stockA;
                        default: return 0;
                    }
                });
                
                cards.forEach(card => container.appendChild(card));
            });
        }

        // Search
        function searchProducts(query) {
            var term = query.toLowerCase().trim();
            var cards = document.querySelectorAll('.product-card-enhanced');
            var stats = document.getElementById('searchStats');
            var clearBtn = document.getElementById('clearSearchBtn');
            var count = 0;
            
            if(term.length > 0) {
                clearBtn.classList.remove('d-none');
                cards.forEach(card => {
                    var name = card.dataset.name;
                    if(name && name.includes(term)) {
                        card.style.display = 'block';
                        count++;
                    } else {
                        card.style.display = 'none';
                    }
                });
                stats.innerHTML = count > 0 ? 'တွေ့ရှိသော ပစ္စည်း ' + count + ' ခု' : 'ပစ္စည်းမတွေ့ပါ';
            } else {
                clearBtn.classList.add('d-none');
                stats.innerHTML = '';
                cards.forEach(card => card.style.display = 'block');
            }
        }

        function clearSearch() {
            document.getElementById('searchInput').value = '';
            searchProducts('');
        }

        // Screenshot
        function viewScreenshot(path) {
            document.getElementById('screenshotViewer').src = path;
            document.getElementById('screenshotModal').classList.add('active');
        }

        function closeScreenshotModal() {
            document.getElementById('screenshotModal').classList.remove('active');
        }

        // Budget
        function findByBudget() {
            var budget = parseInt(document.getElementById('budgetInput').value);
            var result = document.getElementById('budgetResult');
            
            if(!budget || isNaN(budget)) {
                showNotification('ငွေပမာဏထည့်ပါ', 'error');
                return;
            }
            
            var matches = products.filter(p => p.price <= budget && p.stock > 0);
            
            if(matches.length > 0) {
                var html = '<h6 class="mb-3">တွေ့ရှိသော ပစ္စည်း ' + matches.length + ' ခု</h6>';
                matches.forEach(p => {
                    html += `
                        <div class="budget-result-item" onclick="addToCart(${p.id})">
                            <img src="${p.img}" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                            <div class="budget-result-info">
                                <div class="budget-result-name">${p.name}</div>
                                <div class="budget-result-price">${p.price.toLocaleString()} Ks</div>
                                <div class="budget-result-stock">လက်ကျန်: ${p.stock}</div>
                            </div>
                        </div>
                    `;
                });
                result.innerHTML = html;
            } else {
                result.innerHTML = '<div class="text-center py-4"><i class="fas fa-search fa-2x text-secondary mb-2"></i><p class="text-secondary">ပစ္စည်းမတွေ့ပါ</p></div>';
            }
        }

        // Image Scanner Functions (Without AI)
        function previewScanImage(input) {
            if(!input.files || !input.files[0]) return;
            
            var file = input.files[0];
            currentScanImage = file;
            
            if(file.size > 5 * 1024 * 1024) {
                showNotification('ပုံအရွယ်အစား 5MB ထက်မကြီးရပါ', 'error');
                document.getElementById('scan-button').disabled = true;
                return;
            }
            
            var reader = new FileReader();
            reader.onload = function(e) {
                var preview = document.getElementById('scan-preview');
                preview.src = e.target.result;
                preview.classList.remove('d-none');
                document.getElementById('scan-button').disabled = false;
                document.getElementById('scan-reset').style.display = 'block';
            };
            reader.readAsDataURL(file);
        }

        function resetScanner() {
            document.getElementById('scan-image').value = '';
            document.getElementById('scan-preview').src = '';
            document.getElementById('scan-preview').classList.add('d-none');
            document.getElementById('scan-button').disabled = true;
            document.getElementById('scan-reset').style.display = 'none';
            document.getElementById('scan-results').innerHTML = '';
            currentScanImage = null;
        }

        function findByImage() {
            if(!currentScanImage) {
                showNotification('ပုံရွေးပါ', 'error');
                return;
            }
            
            // Simple image-based search (without AI)
            // Just show all products as results
            var results = document.getElementById('scan-results');
            
            var html = '<h6 class="mb-3">တွေ့ရှိသော ပစ္စည်းများ</h6>';
            
            products.filter(p => p.stock > 0).forEach(p => {
                html += `
                    <div class="found-item" onclick="addToCart(${p.id})">
                        <img src="${p.img}" onerror="this.src='https://placehold.co/400x400?text=No+Image'">
                        <div class="found-info">
                            <div class="found-name">${p.name}</div>
                            <div class="found-price">${p.price.toLocaleString()} Ks</div>
                            <small class="text-muted">လက်ကျန်: ${p.stock} ခု</small>
                        </div>
                    </div>
                `;
            });
            
            results.innerHTML = html;
            showNotification('ရှာဖွေမှုပြီးပါပြီ', 'success');
        }

        // Notification
        function showNotification(msg, type) {
            var div = document.createElement('div');
            div.className = 'position-fixed top-0 end-0 m-3 z-3 animate__animated animate__fadeInRight';
            div.innerHTML = `
                <div class="${type === 'success' ? 'bg-success' : type === 'error' ? 'bg-danger' : 'bg-info'} text-white px-3 py-2 rounded-3 shadow small">
                    <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'} me-1"></i>
                    ${msg}
                    <button class="btn-close btn-close-white ms-2" style="font-size: 0.5rem;" onclick="this.parentElement.parentElement.remove()"></button>
                </div>
            `;
            document.body.appendChild(div);
            setTimeout(() => div.remove(), 3000);
        }
    </script>
</body>
</html>
<?php $conn->close(); ?>