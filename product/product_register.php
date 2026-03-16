<?php
session_start();
include("db.php");

// Redirect if already logged in
if(isset($_SESSION['product_user_id'])) {
    header("Location: ../product.php");
    exit;
}

$error = '';
$success = '';

// Token generation function (PHP 5.x compatible)
function generateToken($length = 32) {
    $token = '';
    
    // Try random_bytes() (PHP 7+)
    if(function_exists('random_bytes')) {
        return bin2hex(random_bytes($length));
    }
    
    // Try openssl_random_pseudo_bytes() (PHP 5.3+)
    if(function_exists('openssl_random_pseudo_bytes')) {
        $bytes = openssl_random_pseudo_bytes($length, $crypto_strong);
        if($crypto_strong) {
            return bin2hex($bytes);
        }
    }
    
    // Fallback method - manual token generation
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $characters_length = strlen($characters);
    
    for($i = 0; $i < $length * 2; $i++) {
        $token .= $characters[mt_rand(0, $characters_length - 1)];
    }
    
    return $token;
}

if(isset($_POST['register'])) {
    // Sanitize inputs
    $name = mysqli_real_escape_string($db, trim($_POST['name']));
    $email = mysqli_real_escape_string($db, strtolower(trim($_POST['email'])));
    $phone = mysqli_real_escape_string($db, trim($_POST['phone']));
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $address = mysqli_real_escape_string($db, trim($_POST['address']));
    
    // Validation
    if(empty($name) || empty($email) || empty($phone) || empty($password) || empty($confirm_password)) {
        $error = "အားလုံးဖြည့်သွင်းပါ";
    } elseif(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "မှန်ကန်သော Email လိပ်စာဖြစ်ရပါမည်";
    } elseif(strlen($password) < 6) {
        $error = "စကားဝှက် အနည်းဆုံး ၆ လုံးရှိရပါမည်";
    } elseif($password !== $confirm_password) {
        $error = "စကားဝှက်နှစ်ခုတူညီရပါမည်";
    } elseif(!preg_match('/^[0-9]{10,11}$/', $phone)) {
        $error = "ဖုန်းနံပါတ် ၁၀ လုံး သို့မဟုတ် ၁၁ လုံးဖြစ်ရပါမည်";
    } else {
        // Check if email already exists
        $check_email = mysqli_query($db, "SELECT user_id FROM product_users WHERE email='$email'");
        if(mysqli_num_rows($check_email) > 0) {
            $error = "ဒီ Email နဲ့ အကောင့်ရှိပြီးသားပါ";
        } else {
            // Check if phone already exists
            $check_phone = mysqli_query($db, "SELECT user_id FROM product_users WHERE phone='$phone'");
            if(mysqli_num_rows($check_phone) > 0) {
                $error = "ဒီဖုန်းနံပါတ်နဲ့ အကောင့်ရှိပြီးသားပါ";
            } else {
                // Hash password
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Handle profile image upload
                $profile_image = '';
                if(isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] == 0) {
                    $target_dir = "../uploads/profiles/";
                    if (!file_exists($target_dir)) {
                        mkdir($target_dir, 0777, true);
                    }
                    
                    $file_extension = pathinfo($_FILES["profile_image"]["name"], PATHINFO_EXTENSION);
                    $image_name = time() . "_" . uniqid() . "." . $file_extension;
                    $target_file = $target_dir . $image_name;
                    
                    $allowed_types = array('jpg', 'jpeg', 'png', 'gif', 'webp');
                    if(in_array(strtolower($file_extension), $allowed_types)) {
                        if(move_uploaded_file($_FILES["profile_image"]["tmp_name"], $target_file)) {
                            $profile_image = "uploads/profiles/" . $image_name;
                        }
                    }
                }
                
                // Generate email verification token using our custom function
                $verification_token = generateToken(32);
                
                // Insert into database
                $query = "INSERT INTO product_users (name, email, phone, password, address, profile_image, verification_token, created_at) 
                          VALUES ('$name', '$email', '$phone', '$hashed_password', '$address', '$profile_image', '$verification_token', NOW())";
                
                if(mysqli_query($db, $query)) {
                    $user_id = mysqli_insert_id($db);
                    
                    $success = "အကောင့်ဖွင့်ခြင်း အောင်မြင်ပါသည်။ ကျေးဇူးပြု၍ ဝင်ရောက်ပါ။";
                    
                    // Redirect to login page after 2 seconds
                    header("refresh:2;url=product_login.php");
                } else {
                    $error = "အကောင့်ဖွင့်ခြင်း မအောင်မြင်ပါ။ နောက်မှပြန်ကြိုးစားပါ။ Error: " . mysqli_error($db);
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Register - ပုသိမ်မြို့</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Pyidaungsu:wght@400;500;600;700&display=swap');
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Pyidaungsu', 'Segoe UI', sans-serif;
            padding: 20px 0;
        }
        
        .register-container {
            max-width: 550px;
            margin: 0 auto;
        }
        
        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            animation: slideUp 0.5s ease;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px 20px;
            text-align: center;
            border-bottom: none;
        }
        
        .card-header h2 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .card-header p {
            margin-bottom: 0;
            opacity: 0.9;
            font-size: 0.95rem;
        }
        
        .card-body {
            padding: 40px 30px;
            background: white;
        }
        
        .form-label {
            font-weight: 600;
            color: #555;
            margin-bottom: 8px;
            font-size: 0.95rem;
        }
        
        .input-group {
            margin-bottom: 20px;
        }
        
        .input-group-text {
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-right: none;
            border-radius: 12px 0 0 12px;
            color: #667eea;
        }
        
        .form-control, .form-select {
            border: 1px solid #e0e0e0;
            border-left: none;
            border-radius: 0 12px 12px 0;
            padding: 12px 15px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: none;
        }
        
        .btn-register {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 12px;
            padding: 14px;
            font-weight: 600;
            font-size: 1.1rem;
            color: white;
            width: 100%;
            transition: all 0.3s;
            margin-top: 10px;
        }
        
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(102,126,234,0.4);
        }
        
        .btn-register:active {
            transform: translateY(0);
        }
        
        .login-link {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #f0f0f0;
        }
        
        .login-link p {
            color: #666;
            margin-bottom: 0;
        }
        
        .login-link a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .login-link a:hover {
            color: #764ba2;
            text-decoration: underline;
        }
        
        .back-home {
            text-align: center;
            margin-top: 20px;
        }
        
        .back-home a {
            color: white;
            text-decoration: none;
            font-size: 0.95rem;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .back-home a:hover {
            opacity: 0.8;
            transform: translateX(-5px);
        }
        
        .brand-logo {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 30px;
        }
        
        .brand-logo img {
            width: 70px;
            height: 70px;
            margin-right: 10px;
            filter: drop-shadow(0 5px 10px rgba(0,0,0,0.2));
        }
        
        .brand-logo span {
            font-size: 1.8rem;
            font-weight: 700;
            color: white;
            text-shadow: 0 2px 5px rgba(0,0,0,0.2);
        }
        
        .password-strength {
            height: 5px;
            border-radius: 5px;
            margin-top: 5px;
            transition: all 0.3s;
            width: 0%;
        }
        
        .strength-weak {
            background: #dc3545;
            width: 33%;
        }
        
        .strength-medium {
            background: #ffc107;
            width: 66%;
        }
        
        .strength-strong {
            background: #28a745;
            width: 100%;
        }
        
        .profile-preview {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #667eea;
            margin: 10px auto;
            display: none;
        }
        
        .terms-check {
            margin: 20px 0;
        }
        
        /* Alert animation */
        .alert {
            animation: slideDown 0.3s ease;
            border-radius: 12px;
            border: none;
            padding: 15px 20px;
            margin-bottom: 20px;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Responsive */
        @media (max-width: 576px) {
            .card-body {
                padding: 30px 20px;
            }
            
            .brand-logo span {
                font-size: 1.5rem;
            }
            
            .brand-logo img {
                width: 50px;
                height: 50px;
            }
            
            .card-header h2 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                
                <!-- Brand Logo -->
                <div class="brand-logo">
                    <img src="../Photo/u.png" alt="Pathein Logo">
                    <span>ပုသိမ်မြို့</span>
                </div>
                
                <!-- Register Card -->
                <div class="register-container">
                    <div class="card">
                        
                        <div class="card-header">
                            <h2><i class="bi bi-person-plus-fill me-2"></i>Customer Register</h2>
                            <p>ပစ္စည်းဝယ်ယူရန် အကောင့်အသစ်ဖွင့်ပါ</p>
                        </div>
                        
                        <div class="card-body">
                            
                            <?php if($error != ''): ?>
                                <div class="alert alert-danger alert-dismissible fade show">
                                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                                    <?php echo $error; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if($success != ''): ?>
                                <div class="alert alert-success alert-dismissible fade show">
                                    <i class="bi bi-check-circle-fill me-2"></i>
                                    <?php echo $success; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Registration Form -->
                            <form method="POST" enctype="multipart/form-data" id="registerForm">
                                
                                <!-- Name Field -->
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="bi bi-person-fill me-1"></i> အမည် အပြည့်အစုံ <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-person"></i>
                                        </span>
                                        <input type="text" name="name" class="form-control" 
                                               placeholder="ဥပမာ - မောင်မောင်လှ" required
                                               value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
                                    </div>
                                </div>
                                
                                <!-- Email Field -->
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="bi bi-envelope-fill me-1"></i> Email <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-envelope"></i>
                                        </span>
                                        <input type="email" name="email" class="form-control" 
                                               placeholder="example@gmail.com" required
                                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                                    </div>
                                </div>
                                
                                <!-- Phone Field -->
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="bi bi-phone-fill me-1"></i> ဖုန်းနံပါတ် <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-phone"></i>
                                        </span>
                                        <input type="tel" name="phone" class="form-control" 
                                               placeholder="09xxxxxxxxx" required
                                               value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>">
                                    </div>
                                    <small class="text-muted">ဥပမာ - 09123456789</small>
                                </div>
                                
                                <!-- Address Field -->
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="bi bi-geo-alt-fill me-1"></i> လိပ်စာ
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-geo-alt"></i>
                                        </span>
                                        <textarea name="address" class="form-control" rows="2" 
                                                  placeholder="အသေးစိတ်လိပ်စာ (ရွေးချယ်နိုင်)"><?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?></textarea>
                                    </div>
                                </div>
                                
                                <!-- Profile Image Field -->
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="bi bi-image-fill me-1"></i> ကိုယ်ပိုင်ဓာတ်ပုံ (ရွေးချယ်နိုင်)
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-camera"></i>
                                        </span>
                                        <input type="file" name="profile_image" class="form-control" 
                                               accept="image/*" onchange="previewImage(this)">
                                    </div>
                                    <div class="text-center">
                                        <img id="profilePreview" class="profile-preview" src="#" alt="Profile Preview">
                                    </div>
                                    <small class="text-muted">ပုံအရွယ်အစား 5MB ထက်မကြီးရပါ (jpg, png, gif, webp)</small>
                                </div>
                                
                                <!-- Password Field -->
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="bi bi-lock-fill me-1"></i> စကားဝှက် <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-lock"></i>
                                        </span>
                                        <input type="password" name="password" class="form-control" 
                                               id="password" placeholder="အနည်းဆုံး ၆ လုံး" required
                                               onkeyup="checkPasswordStrength()">
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('password', 'toggleIcon1')">
                                            <i class="bi bi-eye" id="toggleIcon1"></i>
                                        </button>
                                    </div>
                                    <div class="password-strength" id="passwordStrength"></div>
                                    <small class="text-muted">စာလုံးရေ အနည်းဆုံး ၆ လုံး ထည့်သွင်းရန်</small>
                                </div>
                                
                                <!-- Confirm Password Field -->
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="bi bi-lock-fill me-1"></i> စကားဝှက်အတည်ပြု <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text">
                                            <i class="bi bi-lock"></i>
                                        </span>
                                        <input type="password" name="confirm_password" class="form-control" 
                                               id="confirm_password" placeholder="စကားဝှက်ပြန်ရိုက်ပါ" required
                                               onkeyup="checkPasswordMatch()">
                                        <button class="btn btn-outline-secondary" type="button" 
                                                onclick="togglePassword('confirm_password', 'toggleIcon2')">
                                            <i class="bi bi-eye" id="toggleIcon2"></i>
                                        </button>
                                    </div>
                                    <small id="passwordMatchMsg" class="text-danger"></small>
                                </div>
                                
                                <!-- Terms and Conditions -->
                                <div class="terms-check">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="terms" required>
                                        <label class="form-check-label" for="terms">
                                            <i class="bi bi-file-text me-1"></i> 
                                            စည်းမျဉ်းစည်းကမ်းများကို သဘောတူပါသည် 
                                            <a href="#" onclick="showTerms(); return false;">အသေးစိတ်ကြည့်ရန်</a>
                                        </label>
                                    </div>
                                </div>
                                
                                <!-- Register Button -->
                                <button type="submit" name="register" class="btn-register" id="registerBtn">
                                    <i class="bi bi-person-plus-fill me-2"></i> အကောင့်ဖွင့်မည်
                                </button>
                                
                                <!-- Login Link -->
                                <div class="login-link">
                                    <p>
                                        အကောင့်ရှိပြီးသားလား? 
                                        <a href="product_login.php">
                                            <i class="bi bi-box-arrow-in-right me-1"></i> ဝင်ရောက်ရန်
                                        </a>
                                    </p>
                                </div>
                                
                            </form>
                            
                        </div>
                        
                    </div>
                    
                    <!-- Back to Home Link -->
                    <div class="back-home">
                        <a href="../product.php">
                            <i class="bi bi-arrow-left me-1"></i> ပင်မစာမျက်နှာသို့
                        </a>
                    </div>
                    
                </div>
                
            </div>
        </div>
    </div>
    
    <!-- Terms Modal -->
    <div class="modal fade" id="termsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">စည်းမျဉ်းစည်းကမ်းများ</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6>၁. ကိုယ်ရေးအချက်အလက်များ</h6>
                    <p>သင့်ရဲ့ကိုယ်ရေးအချက်အလက်များကို လုံခြုံစွာသိမ်းဆည်းထားမည်ဖြစ်ပြီး ခွင့်ပြုချက်မရှိဘဲ အခြားသူများနှင့် မျှဝေမည်မဟုတ်ပါ။</p>
                    
                    <h6>၂. ဝယ်ယူမှုများ</h6>
                    <p>ပစ္စည်းများကို မှာယူပြီးပါက ဖုန်းဖြင့်အတည်ပြုပြီးမှသာ ပို့ဆောင်ပေးမည်ဖြစ်သည်။</p>
                    
                    <h6>၃. ငွေပေးချေမှု</h6>
                    <p>ငွေပေးချေမှုကို ကိုယ်တိုင်လာရောက်ပေးချေခြင်း သို့မဟုတ် ဘဏ်သို့လွှဲပြောင်းပေးချေနိုင်ပါသည်။</p>
                    
                    <h6>၄. ပစ္စည်းပြန်အမ်းခြင်း</h6>
                    <p>ပစ္စည်းလက်ခံရရှိပြီး ၇ ရက်အတွင်း ချို့ယွင်းချက်ရှိပါက ပြန်လည်လဲလှယ်ပေးပါသည်။</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // Toggle password visibility
        function togglePassword(fieldId, iconId) {
            const field = document.getElementById(fieldId);
            const icon = document.getElementById(iconId);
            
            if (field.type === 'password') {
                field.type = 'text';
                icon.classList.remove('bi-eye');
                icon.classList.add('bi-eye-slash');
            } else {
                field.type = 'password';
                icon.classList.remove('bi-eye-slash');
                icon.classList.add('bi-eye');
            }
        }
        
        // Preview profile image
        function previewImage(input) {
            const preview = document.getElementById('profilePreview');
            if (input.files && input.files[0]) {
                // Check file size (max 5MB)
                if(input.files[0].size > 5 * 1024 * 1024) {
                    alert('ပုံအရွယ်အစား 5MB ထက်မကြီးရပါ');
                    input.value = '';
                    return;
                }
                
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                }
                reader.readAsDataURL(input.files[0]);
            } else {
                preview.style.display = 'none';
            }
        }
        
        // Check password strength
        function checkPasswordStrength() {
            const password = document.getElementById('password').value;
            const strengthBar = document.getElementById('passwordStrength');
            
            let strength = 0;
            
            if(password.length >= 6) strength += 1;
            if(password.length >= 8) strength += 1;
            if(password.match(/[a-z]+/)) strength += 1;
            if(password.match(/[A-Z]+/)) strength += 1;
            if(password.match(/[0-9]+/)) strength += 1;
            if(password.match(/[$@#&!]+/)) strength += 1;
            
            // Reset class
            strengthBar.className = 'password-strength';
            
            if(password.length === 0) {
                strengthBar.style.width = '0';
            } else if(strength < 3) {
                strengthBar.classList.add('strength-weak');
            } else if(strength < 5) {
                strengthBar.classList.add('strength-medium');
            } else {
                strengthBar.classList.add('strength-strong');
            }
        }
        
        // Check if passwords match
        function checkPasswordMatch() {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            const msg = document.getElementById('passwordMatchMsg');
            
            if(confirm.length > 0) {
                if(password === confirm) {
                    msg.innerHTML = '<i class="bi bi-check-circle-fill"></i> စကားဝှက်တူညီပါသည်';
                    msg.className = 'text-success small';
                } else {
                    msg.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i> စကားဝှက်မတူညီပါ';
                    msg.className = 'text-danger small';
                }
            } else {
                msg.innerHTML = '';
            }
        }
        
        // Show terms modal
        function showTerms() {
            const modal = new bootstrap.Modal(document.getElementById('termsModal'));
            modal.show();
            return false;
        }
        
        // Form validation before submit
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const password = document.getElementById('password').value;
            const confirm = document.getElementById('confirm_password').value;
            const terms = document.getElementById('terms').checked;
            
            if(password !== confirm) {
                e.preventDefault();
                alert('စကားဝှက်နှစ်ခုတူညီရပါမည်');
            } else if(!terms) {
                e.preventDefault();
                alert('ကျေးဇူးပြု၍ စည်းမျဉ်းစည်းကမ်းများကို သဘောတူပါ');
            }
        });
        
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(function() {
                    if(alert.parentNode) {
                        alert.remove();
                    }
                }, 500);
            });
        }, 5000);
    </script>
    
</body>
</html>