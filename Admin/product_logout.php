<?php
session_start();

// Clear all product user session variables
unset($_SESSION['product_user_id']);
unset($_SESSION['product_user_email']);
unset($_SESSION['product_user_name']);

// Optionally destroy session
// session_destroy();

header("Location: product.php");
exit;
?>