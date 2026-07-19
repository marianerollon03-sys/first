<?php
// =============================================
// BLOOM SHOP - Configuration File
// =============================================

// Database Configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'flowershop1');

// Site Configuration
define('SITE_NAME', 'Bloom Shop');
define('SITE_URL', 'http://localhost/flower_shop');
define('SITE_EMAIL', 'hello@bloomshop.com');
define('SITE_PHONE', '+1-234-567-8900');
define('SITE_ADDRESS', '123 Flower Street, Garden City, GC 12345');

// GCash Configuration
define('GCASH_NUMBER', '0917-123-4567');
define('GCASH_NAME', 'Bloom Shop PH');

// Shipping Configuration
define('SHIPPING_FEE', 99.00);
define('FREE_SHIPPING_THRESHOLD', 1500.00);

// Upload Configuration
define('UPLOAD_DIR', __DIR__ . '/images/');
define('UPLOAD_URL', SITE_URL . '/images/');
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB

// Email Configuration (PHPMailer or mail())
define('MAIL_ENABLED', false); // Set to true when configured
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_USER', 'your@gmail.com');
define('SMTP_PASS', 'your-app-password');

// =============================================
// Database Connection
// =============================================
function getDBConnection() {
    static $conn = null;
    if ($conn === null || $conn->connect_error) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            die(json_encode(['error' => 'Database connection failed']) );
        }
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}

// =============================================
// Session Management
// =============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =============================================
// Helper Functions
// =============================================

/**
 * Sanitize user input
 */
function sanitize($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency in Philippine Peso
 */
function formatPrice($amount) {
    return '₱' . number_format($amount, 2);
}

/**
 * Get cart item count for the logged-in user
 */
function getCartCount() {
    if (!isset($_SESSION['user_id'])) return 0;
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT SUM(quantity) as total FROM cart WHERE user_id = ?");
    $stmt->bind_param("i", $_SESSION['user_id']);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    return (int)($result['total'] ?? 0);
}

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

/**
 * Redirect with message
 */
function redirect($url, $message = '', $type = 'success') {
    if ($message) {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
    header("Location: $url");
    exit();
}

/**
 * Get and clear flash message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $msg = ['message' => $_SESSION['flash_message'], 'type' => $_SESSION['flash_type'] ?? 'success'];
        unset($_SESSION['flash_message'], $_SESSION['flash_type']);
        return $msg;
    }
    return null;
}

/**
 * Save contact message to database
 */
function saveContactMessage($name, $email, $subject, $message) {
    $conn = getDBConnection();
    $stmt = $conn->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $name, $email, $subject, $message);
    return $stmt->execute();
}

/**
 * Upload image file
 */
function uploadImage($file, $prefix = 'img') {
    if (empty($file['name'])) return ['success' => false, 'error' => 'No file selected'];
    
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_IMAGE_TYPES)) {
        return ['success' => false, 'error' => 'Invalid file type. Allowed: ' . implode(', ', ALLOWED_IMAGE_TYPES)];
    }
    if ($file['size'] > MAX_FILE_SIZE) {
        return ['success' => false, 'error' => 'File too large. Max 5MB allowed.'];
    }
    
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    
    $filename = $prefix . '_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
    $filepath = UPLOAD_DIR . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return ['success' => true, 'filename' => $filename];
    }
    return ['success' => false, 'error' => 'Upload failed. Check folder permissions.'];
}

/**
 * Format order status with badge HTML
 */
function orderStatusBadge($status) {
    $badges = [
        'pending'    => '<span style="background:#fff3cd;color:#856404;padding:4px 12px;border-radius:20px;font-size:0.8rem;font-weight:700;">⏳ Pending</span>',
        'processing' => '<span style="background:#cce5ff;color:#004085;padding:4px 12px;border-radius:20px;font-size:0.8rem;font-weight:700;">⚙️ Processing</span>',
        'shipped'    => '<span style="background:#d1ecf1;color:#0c5460;padding:4px 12px;border-radius:20px;font-size:0.8rem;font-weight:700;">🚚 Shipped</span>',
        'delivered'  => '<span style="background:#d4edda;color:#155724;padding:4px 12px;border-radius:20px;font-size:0.8rem;font-weight:700;">✅ Delivered</span>',
        'cancelled'  => '<span style="background:#f8d7da;color:#721c24;padding:4px 12px;border-radius:20px;font-size:0.8rem;font-weight:700;">❌ Cancelled</span>',
    ];
    return $badges[$status] ?? $status;
}
?>