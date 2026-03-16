<?php
session_start();
include("db.php");

// Redirect if already logged in
if(isset($_SESSION['product_user_id'])) {
    header("Location: ../product.php");
    exit;
}

if(isset($_POST['login'])) {
    $email = strtolower(trim($_POST['email']));
    $password = $_POST['password'];

    if(empty($email) || empty($password)) {
        $error = "Email နှင့် Password ဖြည့်သွင်းပါ";
    } else {
        $email = mysqli_real_escape_string($db, $email);
        
        // Check in product_users table
        $query = "SELECT * FROM product_users WHERE email='$email' AND status='active' LIMIT 1";
        $result = mysqli_query($db, $query);
        
        if($result && mysqli_num_rows($result) == 1) {
            $row = mysqli_fetch_assoc($result);
            
            if(password_verify($password, $row['password'])) {
                // Set session for product user
                $_SESSION['product_user_id'] = $row['user_id'];
                $_SESSION['product_user_email'] = $row['email'];
                $_SESSION['product_user_name'] = $row['name'];
                
                header("Location: ../product.php");
                exit;
            } else {
                $error = "စကားဝှက် မှားယွင်းနေပါသည်";
            }
        } else {
            $error = "အီးမေးလ် မရှိပါ သို့မဟုတ် အကောင့်ပိတ်ထားသည်";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Login - ပုသိမ်မြို့</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'Pyidaungsu', 'Segoe UI', sans-serif;
        }
        .login-container {
            max-width: 450px;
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
        }
        .card-header h2 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            border-radius: 12px;
            padding: 14px;
            font-weight: 600;
            color: white;
            width: 100%;
            transition: all 0.3s;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(102,126,234,0.4);
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6 col-lg-5">
                <div class="login-container">
                    <div class="card">
                        <div class="card-header">
                            <h2><i class="bi bi-person-circle me-2"></i>Customer Login</h2>
                            <p>ပစ္စည်းဝယ်ယူရန် အကောင့်ဖြင့်ဝင်ပါ</p>
                        </div>
                        <div class="card-body p-4">
                            
                            <?php if(isset($error)): ?>
                                <div class="alert alert-danger alert-dismissible fade show">
                                    <i class="bi bi-exclamation-triangle me-2"></i>
                                    <?php echo $error; ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <form method="POST">
                                <div class="mb-4">
                                    <label class="form-label fw-bold">Email</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light">
                                            <i class="bi bi-envelope"></i>
                                        </span>
                                        <input type="email" name="email" class="form-control" 
                                               placeholder="example@gmail.com" required>
                                    </div>
                                </div>
                                
                                <div class="mb-4">
                                    <label class="form-label fw-bold">Password</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light">
                                            <i class="bi bi-lock"></i>
                                        </span>
                                        <input type="password" name="password" class="form-control" 
                                               placeholder="••••••••" required>
                                    </div>
                                </div>
                                
                                <button type="submit" name="login" class="btn-login">
                                    <i class="bi bi-box-arrow-in-right me-2"></i> ဝင်ရောက်မည်
                                </button>
                                
                                <div class="text-center mt-4 pt-3 border-top">
                                    <p class="mb-2">အကောင့်မရှိသေးဘူးလား?</p>
                                    <a href="product_register.php" class="btn btn-outline-primary w-100">
                                        <i class="bi bi-person-plus me-2"></i> အကောင့်အသစ်ဖွင့်ရန်
                                    </a>
                                </div>
                                
                                <div class="text-center mt-3">
                                    <a href="../product.php" class="text-decoration-none">
                                        <i class="bi bi-arrow-left me-1"></i> ပင်မစာမျက်နှာသို့
                                    </a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>