<?php
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php?redirect=checkout.php');
    exit();
}

$conn    = getDBConnection();
$user_id = $_SESSION['user_id'];

$stmt = $conn->prepare(
    "SELECT c.id as cart_id, c.quantity, p.id as product_id,
            p.name, p.price, p.image, p.stock
     FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$cart_items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if (empty($cart_items)) { header('Location: cart.php'); exit(); }

$subtotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $cart_items));
$shipping = $subtotal >= FREE_SHIPPING_THRESHOLD ? 0 : SHIPPING_FEE;
$total    = $subtotal + $shipping;

$user_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$user = $user_stmt->get_result()->fetch_assoc();

$gcash_deeplink = 'gcash://send?amount=' . number_format($total, 2, '.', '') . '&note=BloomShopOrder';
$maya_deeplink  = 'paymaya://pay?amount=' . number_format($total, 2, '.', '') . '&merchant=' . urlencode(GCASH_NAME);
$gcash_fallback = 'https://app.gcash.com/';
$maya_fallback  = 'https://www.maya.ph/';

// ── HANDLE AJAX ORDER SUBMISSION (replaces payment_gateway.php) ──────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'process_payment') {
    header('Content-Type: application/json');

    $address        = trim($_POST['address'] ?? '');
    $notes          = trim($_POST['notes'] ?? '');
    $payment_method = trim($_POST['payment_method'] ?? '');

    if (!$address || !$payment_method) {
        echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
        exit();
    }

    // Re-fetch cart so server is the source of truth
    $stmt2 = $conn->prepare(
        "SELECT c.quantity, p.id as product_id, p.price, p.stock
         FROM cart c JOIN products p ON c.product_id = p.id WHERE c.user_id = ?"
    );
    $stmt2->bind_param("i", $user_id);
    $stmt2->execute();
    $items = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);

    if (empty($items)) {
        echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
        exit();
    }

    // Check stock
    foreach ($items as $item) {
        if ($item['quantity'] > $item['stock']) {
            echo json_encode(['success' => false, 'message' => 'Some items are out of stock. Please update your cart.']);
            exit();
        }
    }

    // Recalculate total server-side
    $srv_subtotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));
    $srv_shipping = $srv_subtotal >= FREE_SHIPPING_THRESHOLD ? 0 : SHIPPING_FEE;
    $srv_total    = $srv_subtotal + $srv_shipping;

    $conn->begin_transaction();
    try {
        // Create order
        $o = $conn->prepare(
            "INSERT INTO orders (user_id, total_amount, shipping_address, notes, payment_method, payment_status, status, created_at)
             VALUES (?, ?, ?, ?, ?, 'pending', 'processing', NOW())"
        );
        $pay_status = ($payment_method === 'cod') ? 'pending' : 'paid';
        $o->bind_param("idsss", $user_id, $srv_total, $address, $notes, $payment_method);
        $o->execute();
        $order_id = $conn->insert_id;

        // Insert order items & deduct stock
        foreach ($items as $item) {
            $oi = $conn->prepare(
                "INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)"
            );
            $oi->bind_param("iiid", $order_id, $item['product_id'], $item['quantity'], $item['price']);
            $oi->execute();

            $us = $conn->prepare("UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?");
            $us->bind_param("iii", $item['quantity'], $item['product_id'], $item['quantity']);
            $us->execute();
            if ($us->affected_rows === 0) throw new Exception('Stock changed during checkout.');
        }

        // Clear cart
        $conn->prepare("DELETE FROM cart WHERE user_id = ?")->execute() ?: null;
        $dc = $conn->prepare("DELETE FROM cart WHERE user_id = ?");
        $dc->bind_param("i", $user_id);
        $dc->execute();

        $conn->commit();
        echo json_encode(['success' => true, 'redirect' => 'order_success.php?order_id=' . $order_id]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Order failed: ' . $e->getMessage()]);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checkout – Bloom Shop</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;700;900&family=Outfit:wght@300;400;500;600;700&family=Roboto+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<style>
:root {
    --rose:    #d4547a;
    --plum:    #7c4f8e;
    --blush:   #f9eef3;
    --ink:     #1c1225;
    --mist:    #f4f0f7;
    --border:  #e2d8ec;
    --gray:    #7a6d84;
    --white:   #ffffff;
    --success: #2eb87a;
    --danger:  #e84040;
    --card-shadow: 0 2px 20px rgba(28,18,37,.09);
}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Outfit',sans-serif;background:#f7f3fb;color:var(--ink);}

/* ── Page layout ── */
.co-page{max-width:1180px;margin:0 auto;padding:32px 20px 80px;}

/* ── Hero ── */
.co-hero{
    background:linear-gradient(120deg,var(--plum) 0%,var(--rose) 100%);
    border-radius:22px;padding:44px 48px;color:#fff;
    display:flex;justify-content:space-between;align-items:center;
    margin-bottom:40px;overflow:hidden;position:relative;
}
.co-hero::before{content:'';position:absolute;right:-40px;top:-40px;width:260px;height:260px;border-radius:50%;background:rgba(255,255,255,.07);}
.co-hero::after{content:'';position:absolute;right:60px;bottom:-60px;width:160px;height:160px;border-radius:50%;background:rgba(255,255,255,.05);}
.co-hero h1{font-family:'Playfair Display',serif;font-size:2.5rem;font-weight:900;margin-bottom:6px;}
.co-hero p{opacity:.75;font-size:1rem;font-weight:300;}
.co-hero-steps{display:flex;gap:8px;margin-top:14px;position:relative;z-index:2;}
.hero-step{font-size:.72rem;font-weight:700;padding:5px 12px;border-radius:20px;background:rgba(255,255,255,.15);letter-spacing:.06em;border:1px solid rgba(255,255,255,.2);}
.hero-step.done{background:rgba(255,255,255,.3);}
.co-hero-icon{font-size:4rem;opacity:.6;position:relative;z-index:2;}
.co-layout{display:grid;grid-template-columns:1fr 400px;gap:28px;align-items:start;}

/* ── Cards ── */
.co-card{background:#fff;border-radius:18px;padding:30px 32px;box-shadow:var(--card-shadow);margin-bottom:22px;border:1.5px solid var(--border);}
.co-card h3{font-family:'Playfair Display',serif;font-size:1.2rem;color:var(--ink);margin-bottom:22px;padding-bottom:14px;border-bottom:1.5px solid var(--mist);display:flex;align-items:center;gap:10px;}

/* ── Form fields ── */
.form-row{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
.fld{margin-bottom:16px;}
.fld label{display:block;font-size:.72rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:.08em;margin-bottom:7px;}
.fld input,.fld textarea,.fld select{width:100%;padding:13px 16px;border:2px solid var(--border);border-radius:11px;font-family:'Outfit',sans-serif;font-size:.93rem;color:var(--ink);background:var(--mist);transition:all .22s;outline:none;}
.fld input:focus,.fld textarea:focus,.fld select:focus{border-color:var(--rose);background:#fff;box-shadow:0 0 0 4px rgba(212,84,122,.1);}
.fld input.is-valid{border-color:var(--success);background:#f0fef7;}
.fld input.is-invalid{border-color:var(--danger);background:#fff5f5;}
.fld input[readonly]{background:#ede8f2;color:var(--gray);cursor:default;}
.fld textarea{min-height:88px;resize:vertical;}
.field-hint{font-size:.72rem;color:var(--gray);margin-top:5px;}
.field-error{font-size:.72rem;color:var(--danger);margin-top:5px;display:none;}

/* ── Payment tabs ── */
.pay-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:24px;}
.pay-tab{padding:9px 18px;border-radius:30px;font-weight:600;font-size:.82rem;cursor:pointer;border:2px solid var(--border);background:var(--mist);color:var(--gray);transition:all .22s;font-family:'Outfit',sans-serif;}
.pay-tab:hover{border-color:var(--plum);color:var(--plum);}
.pay-tab.active{background:linear-gradient(135deg,var(--plum),var(--rose));border-color:transparent;color:#fff;box-shadow:0 4px 14px rgba(124,79,142,.3);}
.pay-panel{display:none;animation:fadeSlide .3s ease;}
.pay-panel.active{display:block;}
@keyframes fadeSlide{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}

/* ── Card visual ── */
.card-visual-wrap{perspective:1000px;margin-bottom:24px;cursor:pointer;}
.card-visual{width:100%;max-width:380px;height:215px;border-radius:18px;padding:26px 28px;background:linear-gradient(135deg,#1c1225 0%,#3d2657 50%,#7c4f8e 100%);color:#fff;position:relative;overflow:hidden;transform-style:preserve-3d;transition:transform .6s;margin:0 auto 24px;box-shadow:0 18px 50px rgba(28,18,37,.35);}
.card-visual.flipped{transform:rotateY(180deg);}
.card-visual::before{content:'';position:absolute;top:-50px;right:-50px;width:220px;height:220px;border-radius:50%;background:rgba(255,255,255,.06);}
.card-front,.card-back{position:absolute;inset:0;padding:26px 28px;backface-visibility:hidden;}
.card-back{transform:rotateY(180deg);display:flex;flex-direction:column;justify-content:center;}
.card-chip{width:42px;height:32px;border-radius:6px;background:linear-gradient(135deg,#d4a827,#f5c842);margin-bottom:20px;position:relative;z-index:2;box-shadow:0 2px 8px rgba(0,0,0,.3);}
.card-number-display{font-family:'Roboto Mono',monospace;font-size:1.4rem;letter-spacing:3px;font-weight:500;position:relative;z-index:2;margin-bottom:20px;text-shadow:0 1px 4px rgba(0,0,0,.3);}
.card-number-display .group{margin-right:10px;}
.card-bottom{display:flex;justify-content:space-between;align-items:flex-end;position:relative;z-index:2;}
.card-label{font-size:.6rem;opacity:.6;text-transform:uppercase;letter-spacing:.1em;margin-bottom:3px;}
.card-value{font-size:.88rem;font-weight:600;letter-spacing:.05em;}
.card-brand-logo{position:absolute;top:20px;right:24px;z-index:2;}
.card-brand-text{font-size:1rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;opacity:.9;}
.card-stripe{height:44px;background:rgba(0,0,0,.35);margin:-26px -28px 18px;}
.cvv-row{display:flex;justify-content:flex-end;align-items:center;gap:12px;}
.cvv-label{font-size:.65rem;opacity:.6;text-transform:uppercase;letter-spacing:.1em;}
.cvv-box{background:rgba(255,255,255,.9);color:var(--ink);padding:6px 14px;border-radius:6px;font-family:'Roboto Mono',monospace;font-weight:600;font-size:.92rem;letter-spacing:4px;min-width:60px;text-align:center;}

.card-brands{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:20px;}
.brand-option{display:none;}
.brand-card{border:2px solid var(--border);border-radius:12px;padding:10px 16px;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .22s;background:var(--mist);min-width:110px;justify-content:center;}
.brand-card:hover{border-color:var(--plum);background:#fff;}
.brand-option:checked + .brand-card{border-color:var(--rose);background:linear-gradient(135deg,#fde8f0,#f3eafc);box-shadow:0 4px 16px rgba(212,84,122,.18);}
.brand-icon{font-size:1.6rem;}
.brand-name{font-size:.75rem;font-weight:700;color:var(--ink);}
.brand-option:checked + .brand-card .brand-name{color:var(--rose);}
#card_number_input{font-family:'Roboto Mono',monospace;font-size:1rem;letter-spacing:2px;}

.detected-brand{display:none;align-items:center;gap:8px;padding:6px 14px;border-radius:20px;background:#f0ebfc;color:var(--plum);font-weight:700;font-size:.78rem;border:1.5px solid #ddd3f0;margin-top:8px;}
.detected-brand.show{display:inline-flex;}
.detected-brand.valid{background:#eaf8f1;color:var(--success);border-color:#b4e6d0;}
.detected-brand.invalid{background:#fff0f0;color:var(--danger);border-color:#f5c0c0;}

/* ── OTP ── */
.otp-row{display:flex;gap:8px;margin-top:8px;}
.otp-digit{flex:1;padding:14px 6px;text-align:center;font-family:'Roboto Mono',monospace;font-size:1.3rem;font-weight:700;border:2px solid var(--border);border-radius:11px;background:var(--mist);transition:all .2s;outline:none;width:0;}
.otp-digit:focus{border-color:var(--rose);background:#fff;box-shadow:0 0 0 4px rgba(212,84,122,.1);}
.otp-digit.filled{border-color:var(--plum);background:#f3eafc;}

/* ── Wallet panels ── */
.wallet-panel{border-radius:16px;padding:26px;margin-top:4px;}
.wallet-gcash{background:linear-gradient(135deg,#e8f4ff,#ddf0ff);border:1.5px solid #b8d8f8;}
.wallet-maya{background:linear-gradient(135deg,#e6faf2,#d8f7eb);border:1.5px solid #a8e8cc;}
.wallet-cod{background:linear-gradient(135deg,#fef9e8,#fdf3d0);border:1.5px solid #f0d890;}
.wallet-header{display:flex;align-items:center;gap:14px;margin-bottom:18px;}
.wallet-logo{width:52px;height:52px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:1.8rem;font-weight:900;color:#fff;box-shadow:0 4px 14px rgba(0,0,0,.2);}
.wallet-logo.gcash-logo{background:linear-gradient(135deg,#0070f0,#0099ff);}
.wallet-logo.maya-logo{background:linear-gradient(135deg,#00b574,#00d68f);}
.wallet-logo.cod-logo{background:linear-gradient(135deg,#e8a020,#f5c050);}
.wallet-title{font-family:'Playfair Display',serif;font-size:1.2rem;font-weight:700;color:var(--ink);}
.wallet-sub{font-size:.8rem;color:var(--gray);margin-top:2px;}

.send-to-box{background:rgba(255,255,255,.7);border-radius:12px;padding:16px 20px;margin-bottom:16px;text-align:center;border:1.5px dashed rgba(0,112,240,.3);}
.send-to-box .lbl{font-size:.68rem;color:var(--gray);text-transform:uppercase;letter-spacing:.1em;margin-bottom:4px;}
.send-to-box .num{font-family:'Roboto Mono',monospace;font-size:1.5rem;font-weight:700;color:#0070f0;letter-spacing:3px;}
.send-to-box .name{font-size:.82rem;color:var(--gray);margin-top:2px;}
.send-to-box.maya .num{color:#00b574;}

.wallet-steps{margin-bottom:18px;}
.wallet-step{display:flex;gap:12px;align-items:flex-start;margin-bottom:10px;}
.step-circle{width:26px;height:26px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;color:#fff;margin-top:1px;}
.step-circle.gcash-step{background:linear-gradient(135deg,#0070f0,#0099ff);}
.step-circle.maya-step{background:linear-gradient(135deg,#00b574,#00d68f);}
.step-text{font-size:.87rem;color:var(--ink);line-height:1.6;}

.send-amount{background:rgba(0,112,240,.1);border-radius:10px;padding:12px 18px;text-align:center;font-weight:800;font-size:1.1rem;color:#0070f0;margin-bottom:18px;}
.send-amount.maya{background:rgba(0,181,116,.1);color:#00b574;}

.open-app-btn{display:flex;align-items:center;justify-content:center;gap:12px;width:100%;padding:16px 20px;border-radius:14px;font-family:'Outfit',sans-serif;font-size:1rem;font-weight:700;border:none;cursor:pointer;transition:all .3s;text-decoration:none;margin-bottom:14px;position:relative;overflow:hidden;}
.open-app-btn::after{content:'';position:absolute;inset:0;background:rgba(255,255,255,.1);opacity:0;transition:opacity .2s;}
.open-app-btn:hover::after{opacity:1;}
.open-app-btn:hover{transform:translateY(-2px);}
.open-app-btn.gcash-btn{background:linear-gradient(135deg,#0070f0,#0099ff);color:white;box-shadow:0 8px 24px rgba(0,112,240,.35);}
.open-app-btn.maya-btn{background:linear-gradient(135deg,#00b574,#00d68f);color:white;box-shadow:0 8px 24px rgba(0,181,116,.35);}
.app-btn-icon{font-size:1.5rem;}
.app-btn-text{text-align:left;}
.app-btn-title{display:block;font-size:.92rem;}
.app-btn-sub{display:block;font-size:.7rem;opacity:.8;margin-top:1px;}
.app-btn-arrow{margin-left:auto;font-size:1.2rem;opacity:.7;}

.app-fallback-note{font-size:.75rem;color:var(--gray);text-align:center;margin-bottom:16px;}
.app-fallback-note a{color:#0070f0;text-decoration:none;font-weight:600;}
.app-fallback-note.maya a{color:#00b574;}

.method-divider{display:flex;align-items:center;gap:12px;margin:18px 0;color:var(--gray);font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.08em;}
.method-divider::before,.method-divider::after{content:'';flex:1;height:1px;background:var(--border);}

.otp-section{border-top:1.5px solid rgba(0,0,0,.06);padding-top:18px;}
.otp-section .otp-label{font-size:.72rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:.08em;display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;}
.resend-otp{color:var(--rose);cursor:pointer;font-weight:600;font-size:.75rem;text-decoration:underline;background:none;border:none;font-family:'Outfit',sans-serif;}
.resend-otp:disabled{color:var(--gray);cursor:default;text-decoration:none;}

/* ── COD ── */
.cod-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:14px;}
.cod-info{background:rgba(255,255,255,.6);border-radius:12px;padding:14px;display:flex;align-items:center;gap:10px;}
.cod-info .ci{font-size:1.4rem;}
.cod-info .cl{font-size:.7rem;color:var(--gray);}
.cod-info .cv{font-weight:700;color:var(--ink);font-size:.88rem;}

/* ── Order sidebar ── */
.order-sidebar{background:#fff;border-radius:18px;padding:28px 26px;box-shadow:var(--card-shadow);border:1.5px solid var(--border);position:sticky;top:100px;}
.order-sidebar h3{font-family:'Playfair Display',serif;font-size:1.2rem;color:var(--ink);margin-bottom:20px;}
.oi{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid var(--mist);}
.oi:last-of-type{border-bottom:none;}
.oi img{width:52px;height:52px;border-radius:10px;object-fit:cover;flex-shrink:0;}
.oi-name{font-size:.87rem;font-weight:600;color:var(--ink);}
.oi-qty{font-size:.76rem;color:var(--gray);}
.oi-price{font-weight:700;color:var(--plum);margin-left:auto;font-size:.9rem;white-space:nowrap;}
.sum-rows{margin-top:18px;padding-top:14px;border-top:2px solid var(--mist);}
.sum-row{display:flex;justify-content:space-between;font-size:.88rem;margin-bottom:10px;color:var(--gray);}
.sum-row.total{font-size:1.15rem;font-weight:800;color:var(--ink);margin-top:12px;padding-top:12px;border-top:2px solid var(--rose);}
.sum-row.total span:last-child{color:var(--rose);}

/* ── Place Order button ── */
.place-btn{width:100%;padding:16px;margin-top:22px;background:linear-gradient(135deg,var(--rose),var(--plum));color:#fff;border:none;border-radius:12px;font-size:1rem;font-weight:700;font-family:'Outfit',sans-serif;cursor:pointer;transition:all .3s;position:relative;overflow:hidden;letter-spacing:.02em;}
.place-btn:hover:not(:disabled){transform:translateY(-2px);box-shadow:0 12px 30px rgba(212,84,122,.4);}
.place-btn:disabled{opacity:.6;cursor:not-allowed;transform:none;box-shadow:none;}

/* ── App redirect overlay ── */
.app-redirect-overlay{display:none;position:fixed;inset:0;z-index:99999;background:rgba(28,18,37,.6);backdrop-filter:blur(8px);align-items:center;justify-content:center;}
.app-redirect-overlay.active{display:flex;}
.app-redirect-box{background:white;border-radius:24px;padding:44px 48px;text-align:center;max-width:360px;width:90%;box-shadow:0 24px 70px rgba(0,0,0,.3);animation:popIn .3s ease;}
@keyframes popIn{from{opacity:0;transform:scale(.9)}to{opacity:1;transform:scale(1)}}
.app-redirect-spinner{width:64px;height:64px;border-radius:50%;margin:0 auto 20px;display:flex;align-items:center;justify-content:center;font-size:2.2rem;animation:pulse 1.5s ease-in-out infinite;}
@keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.12);}}
.app-redirect-title{font-family:'Playfair Display',serif;font-size:1.4rem;color:var(--ink);margin-bottom:8px;}
.app-redirect-sub{font-size:.88rem;color:var(--gray);margin-bottom:20px;line-height:1.6;}
.app-redirect-timer{font-size:2rem;font-weight:800;margin-bottom:16px;}
.app-redirect-timer.gcash{color:#0070f0;}
.app-redirect-timer.maya{color:#00b574;}
.btn-return{background:var(--mist);border:1.5px solid var(--border);color:var(--gray);padding:10px 24px;border-radius:10px;font-family:'Outfit',sans-serif;font-size:.88rem;font-weight:600;cursor:pointer;transition:all .2s;}
.btn-return:hover{background:var(--border);color:var(--ink);}
.btn-done-paying{background:linear-gradient(135deg,var(--success),#1a9b5c);color:white;border:none;padding:12px 28px;border-radius:10px;font-family:'Outfit',sans-serif;font-size:.92rem;font-weight:700;cursor:pointer;margin-left:8px;transition:all .25s;}
.btn-done-paying:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(46,184,122,.4);}

/* ── Payment loading overlay ── */
.pay-loading{display:none;position:fixed;inset:0;background:rgba(28,18,37,.55);z-index:9999;align-items:center;justify-content:center;backdrop-filter:blur(4px);}
.pay-loading.active{display:flex;}
.pay-loading-box{background:#fff;border-radius:20px;padding:44px 48px;text-align:center;max-width:320px;box-shadow:0 20px 60px rgba(0,0,0,.25);animation:popIn .3s ease;}
.pay-spinner{width:56px;height:56px;border-radius:50%;border:4px solid var(--mist);border-top-color:var(--rose);animation:spin .8s linear infinite;margin:0 auto 20px;}
@keyframes spin{to{transform:rotate(360deg)}}
.pay-loading-title{font-family:'Playfair Display',serif;font-size:1.3rem;color:var(--ink);margin-bottom:6px;}
.pay-loading-sub{font-size:.85rem;color:var(--gray);}

/* ── Alert ── */
.alert-error{background:#fff0f0;border:1.5px solid #f5c0c0;color:var(--danger);border-radius:12px;padding:14px 18px;margin-bottom:20px;font-size:.9rem;display:flex;align-items:flex-start;gap:10px;}
.alert-error.hidden{display:none;}
.alert-success{background:#eaf8f1;border:1.5px solid #b4e6d0;color:var(--success);border-radius:12px;padding:14px 18px;margin-bottom:20px;font-size:.9rem;display:flex;align-items:flex-start;gap:10px;}
.alert-success.hidden{display:none;}

/* ── Security badges ── */
.security-badges{display:flex;align-items:center;gap:12px;margin-top:16px;padding-top:16px;border-top:1px solid var(--mist);justify-content:center;flex-wrap:wrap;}
.sec-badge{font-size:.72rem;color:var(--gray);display:flex;align-items:center;gap:5px;}
.sec-badge strong{color:var(--success);}

/* ── 3DS notice ── */
.notice-3ds{background:#f0ebfc;border-radius:10px;padding:12px 16px;margin-top:4px;display:flex;gap:10px;align-items:center;}
.notice-3ds p:first-child{font-size:.78rem;font-weight:700;color:var(--plum);margin-bottom:2px;}
.notice-3ds p:last-child{font-size:.72rem;color:var(--gray);}

@media(max-width:920px){.co-layout{grid-template-columns:1fr;}.order-sidebar{position:static;}}
@media(max-width:560px){.form-row{grid-template-columns:1fr;}.co-hero{flex-direction:column;text-align:center;gap:14px;}.card-brands{gap:8px;}.cod-grid{grid-template-columns:1fr;}.co-hero-steps{justify-content:center;}}
</style>
</head>
<body>
<?php include 'header.php'; ?>

<main>
<div class="co-page">

    <div class="co-hero">
        <div>
            <h1>Checkout</h1>
            <p>Secure payment — your flowers are almost on their way 🌸</p>
            <div class="co-hero-steps">
                <span class="hero-step done">🛒 Cart</span>
                <span class="hero-step done">📦 Delivery</span>
                <span class="hero-step">💳 Payment</span>
            </div>
        </div>
        <div class="co-hero-icon">🛍️</div>
    </div>

    <div class="alert-error hidden" id="global-error">
        <span style="font-size:1.2rem">⚠️</span>
        <span id="global-error-msg">Something went wrong.</span>
    </div>

    <div class="co-layout">
    <div>

        <!-- Delivery Info -->
        <div class="co-card">
            <h3>📦 Delivery Information</h3>
            <div class="form-row">
                <div class="fld">
                    <label>Full Name</label>
                    <input type="text" id="f_name" value="<?php echo htmlspecialchars($user['full_name']); ?>" readonly>
                </div>
                <div class="fld">
                    <label>Phone Number</label>
                    <input type="tel" id="f_phone" placeholder="+63 9XX XXX XXXX" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                </div>
            </div>
            <div class="fld">
                <label>Shipping Address <span style="color:var(--danger)">*</span></label>
                <textarea id="f_address" placeholder="House/Unit No., Street, Barangay, City, Province"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                <div class="field-error" id="err-address">Please enter your shipping address.</div>
            </div>
            <div class="fld" style="margin-bottom:0">
                <label>Order Notes <span style="opacity:.5">(Optional)</span></label>
                <input type="text" id="f_notes" placeholder="Special delivery instructions, preferred time…">
            </div>
        </div>

        <!-- Payment Method -->
        <div class="co-card">
            <h3>💳 Payment Method</h3>
            <div class="pay-tabs">
                <button class="pay-tab active" onclick="switchTab('cards',this)">💳 Card</button>
                <button class="pay-tab" onclick="switchTab('gcash',this)">📱 GCash</button>
                <button class="pay-tab" onclick="switchTab('maya',this)">🟢 Maya</button>
                <button class="pay-tab" onclick="switchTab('cod',this)">💵 Cash on Delivery</button>
            </div>

            <!-- CARDS -->
            <div class="pay-panel active" id="panel-cards">
                <p style="font-size:.78rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:.08em;margin-bottom:12px;">Select Your Card</p>
                <div class="card-brands">
                    <?php
                    $brands=[
                        ['id'=>'visa','icon'=>'💳','name'=>'Visa'],
                        ['id'=>'mastercard','icon'=>'🔴','name'=>'Mastercard'],
                        ['id'=>'bpi','icon'=>'🏦','name'=>'BPI'],
                        ['id'=>'bdo','icon'=>'🏦','name'=>'BDO'],
                        ['id'=>'unionbank','icon'=>'🏛️','name'=>'UnionBank'],
                        ['id'=>'metrobank','icon'=>'🏛️','name'=>'Metrobank'],
                        ['id'=>'rcbc','icon'=>'🏦','name'=>'RCBC'],
                        ['id'=>'pnb','icon'=>'🏦','name'=>'PNB'],
                        ['id'=>'jcb','icon'=>'💎','name'=>'JCB'],
                        ['id'=>'amex','icon'=>'🔷','name'=>'Amex'],
                    ];
                    foreach($brands as $b):?>
                    <div>
                        <input type="radio" name="card_brand_radio" id="brand_<?php echo $b['id'];?>" class="brand-option" value="<?php echo $b['id'];?>" <?php echo $b['id']==='visa'?'checked':'';?> onchange="selectBrand('<?php echo $b['id'];?>','<?php echo $b['name'];?>')">
                        <label for="brand_<?php echo $b['id'];?>" class="brand-card">
                            <span class="brand-icon"><?php echo $b['icon'];?></span>
                            <span class="brand-name"><?php echo $b['name'];?></span>
                        </label>
                    </div>
                    <?php endforeach;?>
                </div>

                <div class="card-visual-wrap" onclick="flipCard()">
                    <div class="card-visual" id="cardVisual">
                        <div class="card-front">
                            <div class="card-chip"></div>
                            <div class="card-number-display" id="cv-number">
                                <span class="group">●●●●</span><span class="group">●●●●</span><span class="group">●●●●</span><span class="group">●●●●</span>
                            </div>
                            <div class="card-bottom">
                                <div><div class="card-label">Card Holder</div><div class="card-value" id="cv-name">YOUR NAME</div></div>
                                <div><div class="card-label">Expires</div><div class="card-value" id="cv-expiry">MM/YY</div></div>
                            </div>
                            <div class="card-brand-logo"><div class="card-brand-text" id="cv-brand">VISA</div></div>
                        </div>
                        <div class="card-back">
                            <div class="card-stripe"></div>
                            <div class="cvv-row"><span class="cvv-label">CVV</span><div class="cvv-box" id="cv-cvv">•••</div></div>
                            <p style="font-size:.65rem;opacity:.5;margin-top:14px;text-align:right;">Click card to flip back</p>
                        </div>
                    </div>
                    <p style="text-align:center;font-size:.72rem;color:var(--gray);margin-top:4px;">Click card to see CVV side</p>
                </div>

                <div class="fld">
                    <label>Card Number <span style="color:var(--danger)">*</span></label>
                    <input type="text" id="card_number_input" placeholder="0000  0000  0000  0000" maxlength="23" autocomplete="cc-number" oninput="formatCardNumber(this)" onblur="validateCardLive(this)">
                    <div class="detected-brand" id="brand-detect-badge"><span id="brand-detect-icon">💳</span><span id="brand-detect-name">Detecting…</span></div>
                    <div class="field-error" id="err-card-number">Invalid card number</div>
                </div>
                <div class="fld">
                    <label>Cardholder Name <span style="color:var(--danger)">*</span></label>
                    <input type="text" id="card_name_input" placeholder="Name as shown on card" autocomplete="cc-name" oninput="updateCardName(this.value.toUpperCase())" style="text-transform:uppercase">
                    <div class="field-error" id="err-card-name">Please enter the cardholder name</div>
                </div>
                <div class="form-row">
                    <div class="fld">
                        <label>Expiry Date <span style="color:var(--danger)">*</span></label>
                        <input type="text" id="card_expiry_input" placeholder="MM / YY" maxlength="7" autocomplete="cc-exp" oninput="formatExpiry(this)">
                        <div class="field-error" id="err-card-expiry">Enter valid expiry (MM/YY)</div>
                    </div>
                    <div class="fld">
                        <label>CVV / CVC <span style="color:var(--danger)">*</span></label>
                        <input type="password" id="card_cvv_input" placeholder="•••" maxlength="4" autocomplete="cc-csc" oninput="updateCvv(this.value)" onfocus="document.getElementById('cardVisual').classList.add('flipped')" onblur="document.getElementById('cardVisual').classList.remove('flipped')">
                        <div class="field-hint">3 digits on back (Amex: 4 on front)</div>
                        <div class="field-error" id="err-card-cvv">Invalid CVV</div>
                    </div>
                </div>
                <div class="notice-3ds">
                    <span style="font-size:1.3rem">🔐</span>
                    <div>
                        <p>3D Secure Authentication</p>
                        <p>You may be redirected to your bank to verify this payment.</p>
                    </div>
                </div>
            </div>

            <!-- GCASH -->
            <div class="pay-panel" id="panel-gcash">
                <div class="wallet-panel wallet-gcash">
                    <div class="wallet-header">
                        <div class="wallet-logo gcash-logo">G</div>
                        <div><div class="wallet-title">GCash Payment</div><div class="wallet-sub">Tap to open GCash app directly</div></div>
                    </div>
                    <div class="send-to-box">
                        <div class="lbl">Send payment to</div>
                        <div class="num"><?php echo GCASH_NUMBER; ?></div>
                        <div class="name"><?php echo GCASH_NAME; ?></div>
                    </div>
                    <div class="send-amount">Amount: ₱<?php echo number_format($total,2); ?></div>
                    <a class="open-app-btn gcash-btn" href="#" onclick="openWalletApp('gcash'); return false;">
                        <span class="app-btn-icon">📱</span>
                        <span class="app-btn-text">
                            <span class="app-btn-title">Open GCash App</span>
                            <span class="app-btn-sub">Tap to launch GCash and pay ₱<?php echo number_format($total,2); ?></span>
                        </span>
                        <span class="app-btn-arrow">→</span>
                    </a>
                    <p class="app-fallback-note">App not opening? <a href="<?php echo $gcash_fallback; ?>" target="_blank">Open GCash in browser</a> or follow the manual steps below.</p>
                    <div class="method-divider">or enter reference manually</div>
                    <div class="wallet-steps">
                        <div class="wallet-step"><span class="step-circle gcash-step">1</span><span class="step-text">Open <strong>GCash app</strong> → tap <strong>Send Money</strong></span></div>
                        <div class="wallet-step"><span class="step-circle gcash-step">2</span><span class="step-text">Enter number <strong><?php echo GCASH_NUMBER; ?></strong></span></div>
                        <div class="wallet-step"><span class="step-circle gcash-step">3</span><span class="step-text">Amount: <strong>₱<?php echo number_format($total,2); ?></strong> — add your name in message</span></div>
                        <div class="wallet-step"><span class="step-circle gcash-step">4</span><span class="step-text">Enter your <strong>GCash number</strong> and the reference number below</span></div>
                    </div>
                    <div class="fld">
                        <label>Your GCash Number <span style="color:var(--danger)">*</span></label>
                        <input type="tel" id="gcash_number" placeholder="09XXXXXXXXX" maxlength="11" oninput="this.value=this.value.replace(/\D/g,'')">
                        <div class="field-error" id="err-gcash-number">Enter a valid 11-digit number starting with 09</div>
                    </div>
                    <div class="fld">
                        <label>GCash Reference / Transaction ID <span style="color:var(--danger)">*</span></label>
                        <input type="text" id="gcash_ref" placeholder="e.g. 2024123456789012">
                        <div class="field-hint">Found in your GCash app under transaction history</div>
                        <div class="field-error" id="err-gcash-ref">Please enter your GCash reference number</div>
                    </div>
                    <!-- OTP is optional/cosmetic; removed hard requirement so order can proceed -->
                    <div class="otp-section">
                        <div class="otp-label">
                            <span>GCash OTP <span style="opacity:.5;font-weight:400">(optional verification)</span></span>
                            <button type="button" class="resend-otp" id="gcash-resend" onclick="sendOtp('gcash')">Send OTP</button>
                        </div>
                        <div class="otp-row" id="gcash-otp-row">
                            <?php for($i=0;$i<6;$i++): ?><input class="otp-digit" type="tel" maxlength="1" data-index="<?php echo $i;?>" data-wallet="gcash"><?php endfor; ?>
                        </div>
                        <div class="field-hint" id="gcash-otp-hint" style="display:none">OTP sent! Check your GCash SMS.</div>
                    </div>
                </div>
            </div>

            <!-- MAYA -->
            <div class="pay-panel" id="panel-maya">
                <div class="wallet-panel wallet-maya">
                    <div class="wallet-header">
                        <div class="wallet-logo maya-logo">M</div>
                        <div><div class="wallet-title">Maya Payment</div><div class="wallet-sub">Tap to open Maya app directly</div></div>
                    </div>
                    <div class="send-to-box">
                        <div class="lbl">Send payment to</div>
                        <div class="num maya"><?php echo GCASH_NUMBER; ?></div>
                        <div class="name"><?php echo GCASH_NAME; ?></div>
                    </div>
                    <div class="send-amount maya">Amount: ₱<?php echo number_format($total,2); ?></div>
                    <a class="open-app-btn maya-btn" href="#" onclick="openWalletApp('maya'); return false;">
                        <span class="app-btn-icon">🟢</span>
                        <span class="app-btn-text">
                            <span class="app-btn-title">Open Maya App</span>
                            <span class="app-btn-sub">Tap to launch Maya and pay ₱<?php echo number_format($total,2); ?></span>
                        </span>
                        <span class="app-btn-arrow">→</span>
                    </a>
                    <p class="app-fallback-note maya">App not opening? <a href="<?php echo $maya_fallback; ?>" target="_blank">Open Maya in browser</a></p>
                    <div class="method-divider">or enter reference manually</div>
                    <div class="wallet-steps">
                        <div class="wallet-step"><span class="step-circle maya-step">1</span><span class="step-text">Open <strong>Maya app</strong> → tap <strong>Send Money</strong></span></div>
                        <div class="wallet-step"><span class="step-circle maya-step">2</span><span class="step-text">Enter number <strong><?php echo GCASH_NUMBER; ?></strong></span></div>
                        <div class="wallet-step"><span class="step-circle maya-step">3</span><span class="step-text">Amount: <strong>₱<?php echo number_format($total,2); ?></strong></span></div>
                        <div class="wallet-step"><span class="step-circle maya-step">4</span><span class="step-text">Enter your <strong>Maya number</strong> and reference below</span></div>
                    </div>
                    <div class="fld">
                        <label>Your Maya Number <span style="color:var(--danger)">*</span></label>
                        <input type="tel" id="maya_number" placeholder="09XXXXXXXXX" maxlength="11" oninput="this.value=this.value.replace(/\D/g,'')">
                        <div class="field-error" id="err-maya-number">Enter a valid 11-digit number starting with 09</div>
                    </div>
                    <div class="fld">
                        <label>Maya Reference / Transaction ID <span style="color:var(--danger)">*</span></label>
                        <input type="text" id="maya_ref" placeholder="e.g. MAYA20241234567">
                        <div class="field-hint">Found in your Maya app under transaction history</div>
                        <div class="field-error" id="err-maya-ref">Please enter your Maya reference number</div>
                    </div>
                    <div class="otp-section">
                        <div class="otp-label">
                            <span>Maya OTP <span style="opacity:.5;font-weight:400">(optional verification)</span></span>
                            <button type="button" class="resend-otp" id="maya-resend" onclick="sendOtp('maya')">Send OTP</button>
                        </div>
                        <div class="otp-row">
                            <?php for($i=0;$i<6;$i++): ?><input class="otp-digit" type="tel" maxlength="1" data-index="<?php echo $i;?>" data-wallet="maya"><?php endfor; ?>
                        </div>
                        <div class="field-hint" id="maya-otp-hint" style="display:none">OTP sent! Check your Maya SMS.</div>
                    </div>
                </div>
            </div>

            <!-- COD -->
            <div class="pay-panel" id="panel-cod">
                <div class="wallet-panel wallet-cod">
                    <div class="wallet-header">
                        <div class="wallet-logo cod-logo">₱</div>
                        <div><div class="wallet-title">Cash on Delivery</div><div class="wallet-sub">Pay when your order arrives</div></div>
                    </div>
                    <p style="font-size:.88rem;line-height:1.7;color:var(--ink);margin-bottom:14px;">Our rider will collect <strong>₱<?php echo number_format($total,2); ?></strong> when your order is delivered.</p>
                    <div class="cod-grid">
                        <div class="cod-info"><span class="ci">💰</span><div><div class="cl">Prepare</div><div class="cv">₱<?php echo number_format($total,2); ?></div></div></div>
                        <div class="cod-info"><span class="ci">🚚</span><div><div class="cl">Delivery</div><div class="cv">2–5 business days</div></div></div>
                        <div class="cod-info"><span class="ci">📍</span><div><div class="cl">Coverage</div><div class="cv">Metro &amp; nearby areas</div></div></div>
                        <div class="cod-info"><span class="ci">🔄</span><div><div class="cl">Returns</div><div class="cv">7-day policy</div></div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="order-sidebar">
        <h3>🧾 Order Summary</h3>
        <?php foreach($cart_items as $item): ?>
        <div class="oi">
            <img src="images/<?php echo htmlspecialchars($item['image']); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%2252%22 height=%2252%22%3E%3Crect fill=%22%23f5f0f8%22 width=%2252%22 height=%2252%22/%3E%3Ctext x=%2250%25%22 y=%2255%25%22 dominant-baseline=%22middle%22 text-anchor=%22middle%22 font-size=%2226%22%3E🌸%3C/text%3E%3C/svg%3E'">
            <div style="flex:1;min-width:0"><div class="oi-name"><?php echo htmlspecialchars($item['name']); ?></div><div class="oi-qty">Qty: <?php echo $item['quantity']; ?></div></div>
            <div class="oi-price">₱<?php echo number_format($item['price']*$item['quantity'],2); ?></div>
        </div>
        <?php endforeach; ?>
        <div class="sum-rows">
            <div class="sum-row"><span>Subtotal</span><span>₱<?php echo number_format($subtotal,2); ?></span></div>
            <div class="sum-row"><span>Shipping</span><span><?php echo $shipping===0?'<span style="color:var(--success);font-weight:700">FREE</span>':'₱'.number_format($shipping,2); ?></span></div>
            <?php if($subtotal<FREE_SHIPPING_THRESHOLD): ?><div style="font-size:.73rem;color:var(--gray);text-align:right;margin-top:-4px;">Add ₱<?php echo number_format(FREE_SHIPPING_THRESHOLD-$subtotal,2); ?> more for free shipping</div><?php endif; ?>
            <div class="sum-row total"><span>Total</span><span>₱<?php echo number_format($total,2); ?></span></div>
        </div>
        <button class="place-btn" id="placeOrderBtn" onclick="placeOrder()">🌸 Place Order</button>
        <a href="cart.php" style="display:block;text-align:center;margin-top:14px;color:var(--gray);text-decoration:none;font-size:.83rem;">← Back to Cart</a>
        <div class="security-badges">
            <span class="sec-badge">🔒 <strong>SSL</strong> Encrypted</span>
            <span class="sec-badge">✅ <strong>PCI</strong> Compliant</span>
            <span class="sec-badge">🛡️ <strong>3DS</strong> Protected</span>
        </div>
    </div>
    </div>
</div>
</main>

<!-- App Redirect Overlay -->
<div class="app-redirect-overlay" id="appRedirectOverlay">
    <div class="app-redirect-box">
        <div class="app-redirect-spinner" id="redirect-spinner">📱</div>
        <div class="app-redirect-title" id="redirect-title">Opening GCash…</div>
        <div class="app-redirect-sub" id="redirect-sub">We're launching the app to complete your payment.</div>
        <div class="app-redirect-timer gcash" id="redirect-timer">5</div>
        <div style="display:flex;gap:8px;justify-content:center;flex-wrap:wrap;">
            <button class="btn-return" onclick="closeAppOverlay()">✕ Cancel</button>
            <button class="btn-done-paying" onclick="confirmAppPayment()">✅ I've Paid</button>
        </div>
    </div>
</div>

<!-- Payment loading overlay -->
<div class="pay-loading" id="payLoading">
    <div class="pay-loading-box">
        <div class="pay-spinner"></div>
        <div class="pay-loading-title" id="loadingTitle">Processing Payment…</div>
        <div class="pay-loading-sub" id="loadingSub">Please do not close this window</div>
    </div>
</div>

<?php include 'footer.php'; ?>

<script>
const GCASH_DEEPLINK = '<?php echo $gcash_deeplink; ?>';
const MAYA_DEEPLINK  = '<?php echo $maya_deeplink; ?>';
const GCASH_FALLBACK = '<?php echo $gcash_fallback; ?>';
const MAYA_FALLBACK  = '<?php echo $maya_fallback; ?>';
const ORDER_TOTAL    = '<?php echo number_format($total,2); ?>';

let activePanel   = 'cards';
let selectedBrand = 'visa';
let appWallet     = null;     // FIX: track current wallet for confirmAppPayment
let redirectTimer = null;

// ── Tab switching ──
function switchTab(panel, btn) {
    document.querySelectorAll('.pay-tab').forEach(t => t.classList.remove('active'));
    document.querySelectorAll('.pay-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('panel-' + panel).classList.add('active');
    activePanel = panel;
    hideError();
}

// ── Brand select ──
function selectBrand(id, name) {
    selectedBrand = id;
    document.getElementById('cv-brand').textContent = name.toUpperCase();
    const gradients = {
        visa:'linear-gradient(135deg,#1a1f7e 0%,#1c337e 50%,#1e4fc7 100%)',
        mastercard:'linear-gradient(135deg,#eb001b 0%,#f79e1b 100%)',
        bpi:'linear-gradient(135deg,#003087 0%,#0070ce 100%)',
        bdo:'linear-gradient(135deg,#00447c 0%,#005ba1 100%)',
        unionbank:'linear-gradient(135deg,#e8252b 0%,#c01010 100%)',
        metrobank:'linear-gradient(135deg,#002b5c 0%,#004080 100%)',
        rcbc:'linear-gradient(135deg,#8b0000 0%,#c01515 100%)',
        pnb:'linear-gradient(135deg,#003087 0%,#0052b5 100%)',
        jcb:'linear-gradient(135deg,#003087 0%,#009f6b 100%)',
        amex:'linear-gradient(135deg,#007bc1 0%,#00b2e3 100%)',
    };
    document.getElementById('cardVisual').style.background = gradients[id] || gradients.visa;
}

// ── Card formatting ──
function formatCardNumber(input) {
    let v = input.value.replace(/\D/g,'').substring(0,16);
    input.value = v.match(/.{1,4}/g)?.join('  ') || '';
    let groups = v.padEnd(16,'●').match(/.{1,4}/g) || [];
    document.getElementById('cv-number').innerHTML = groups.map(g=>`<span class="group">${g}</span>`).join('');
    autoDetectBrand(v);
    document.getElementById('err-card-number').style.display='none';
    input.classList.remove('is-invalid','is-valid');
}

function autoDetectBrand(num) {
    const badge=document.getElementById('brand-detect-badge'),icon=document.getElementById('brand-detect-icon'),name=document.getElementById('brand-detect-name');
    if(num.length<4){badge.className='detected-brand';return;}
    const map={
        '^4541|^4556|^4916|^4917':{n:'BPI',e:'🏦',id:'bpi'},
        '^5259|^5260|^5261|^5319':{n:'BDO',e:'🏦',id:'bdo'},
        '^4720|^4819':{n:'UnionBank',e:'🏛️',id:'unionbank'},
        '^5155|^5156':{n:'Metrobank',e:'🏛️',id:'metrobank'},
        '^4510|^4511':{n:'RCBC',e:'🏦',id:'rcbc'},
        '^4024|^4025':{n:'PNB',e:'🏦',id:'pnb'},
        '^34|^37':{n:'Amex',e:'🔷',id:'amex'},
        '^35':{n:'JCB',e:'💎',id:'jcb'},
        '^5[1-5]|^2[2-7]':{n:'Mastercard',e:'🔴',id:'mastercard'},
        '^4':{n:'Visa',e:'💳',id:'visa'},
    };
    let found=null;
    for(const[pat,info]of Object.entries(map)){if(new RegExp(pat).test(num)){found=info;break;}}
    if(found){badge.className='detected-brand show';icon.textContent=found.e;name.textContent=found.n+' detected';const r=document.getElementById('brand_'+found.id);if(r){r.checked=true;selectBrand(found.id,found.n);}}
    else badge.className='detected-brand';
    if(num.length===16)validateCardLive({value:num});
}

function validateCardLive(input){
    const raw=(typeof input.value==='string')?input.value.replace(/\D/g,''):String(input).replace(/\D/g,'');
    const badge=document.getElementById('brand-detect-badge'),name=document.getElementById('brand-detect-name'),el=document.getElementById('card_number_input');
    if(raw.length<13)return;
    let sum=0,flip=false;
    for(let i=raw.length-1;i>=0;i--){let d=+raw[i];if(flip){d*=2;if(d>9)d-=9;}sum+=d;flip=!flip;}
    const valid=sum%10===0;
    el.classList.toggle('is-valid',valid);el.classList.toggle('is-invalid',!valid);
    badge.classList.toggle('valid',valid);badge.classList.toggle('invalid',!valid);
    name.textContent=valid?(name.textContent.replace(' detected','')+' ✓ Valid'):'✗ Invalid card number';
    document.getElementById('err-card-number').style.display=valid?'none':'block';
}

function updateCardName(v){document.getElementById('cv-name').textContent=v||'YOUR NAME';}
function formatExpiry(input){let v=input.value.replace(/\D/g,'');if(v.length>=2)v=v.substring(0,2)+'/'+v.substring(2,4);input.value=v;document.getElementById('cv-expiry').textContent=v||'MM/YY';}
function updateCvv(v){document.getElementById('cv-cvv').textContent=v?'•'.repeat(v.length):'•••';}
function flipCard(){document.getElementById('cardVisual').classList.toggle('flipped');}

// ── OTP digits ──
document.querySelectorAll('.otp-digit').forEach(inp=>{
    inp.addEventListener('input',e=>{
        e.target.value=e.target.value.replace(/\D/g,'');
        if(e.target.value){e.target.classList.add('filled');const next=document.querySelector(`[data-wallet="${e.target.dataset.wallet}"][data-index="${+e.target.dataset.index+1}"]`);if(next)next.focus();}
        else e.target.classList.remove('filled');
    });
    inp.addEventListener('keydown',e=>{
        if(e.key==='Backspace'&&!e.target.value){const prev=document.querySelector(`[data-wallet="${e.target.dataset.wallet}"][data-index="${+e.target.dataset.index-1}"]`);if(prev){prev.value='';prev.classList.remove('filled');prev.focus();}}
    });
});

function sendOtp(wallet){
    const numEl=document.getElementById(wallet+'_number'),btn=document.getElementById(wallet+'-resend'),hint=document.getElementById(wallet+'-otp-hint'),numErr=document.getElementById('err-'+wallet+'-number'),num=numEl.value.trim();
    if(!/^09\d{9}$/.test(num)){numErr.style.display='block';numEl.focus();return;}
    numErr.style.display='none';btn.disabled=true;hint.style.display='none';
    let countdown=60;btn.textContent=`Resend in ${countdown}s`;
    const timer=setInterval(()=>{countdown--;btn.textContent=`Resend in ${countdown}s`;if(countdown<=0){clearInterval(timer);btn.disabled=false;btn.textContent='Resend OTP';}},1000);
    setTimeout(()=>{hint.style.display='block';},1200);
}

function getOtp(wallet){return Array.from(document.querySelectorAll(`[data-wallet="${wallet}"]`)).map(d=>d.value).join('');}

// ── Wallet App Deep-Link ──
function openWalletApp(wallet) {
    appWallet = wallet;   // FIX: set before overlay opens so confirmAppPayment can read it
    const isGcash = wallet === 'gcash';
    const deeplink = isGcash ? GCASH_DEEPLINK : MAYA_DEEPLINK;

    document.getElementById('redirect-spinner').textContent = isGcash ? '📱' : '🟢';
    document.getElementById('redirect-title').textContent = isGcash ? 'Opening GCash…' : 'Opening Maya…';
    document.getElementById('redirect-sub').textContent = `We're launching the ${isGcash?'GCash':'Maya'} app to complete your payment of ₱${ORDER_TOTAL}`;
    document.getElementById('redirect-timer').className = `app-redirect-timer ${wallet}`;
    document.getElementById('appRedirectOverlay').classList.add('active');

    // Try deep-link via hidden iframe then location change
    const iframe = document.createElement('iframe');
    iframe.style.display = 'none';
    iframe.src = deeplink;
    document.body.appendChild(iframe);
    setTimeout(() => { try { window.location.href = deeplink; } catch(e) {} }, 100);
    setTimeout(() => { if(document.body.contains(iframe)) document.body.removeChild(iframe); }, 3000);

    // Countdown
    let secs = 5;
    document.getElementById('redirect-timer').textContent = secs;
    clearInterval(redirectTimer);
    redirectTimer = setInterval(() => {
        secs--;
        document.getElementById('redirect-timer').textContent = secs > 0 ? secs : '✓';
        if (secs <= 0) clearInterval(redirectTimer);
    }, 1000);
}

function closeAppOverlay() {
    document.getElementById('appRedirectOverlay').classList.remove('active');
    clearInterval(redirectTimer);
    // FIX: do NOT reset appWallet here — confirmAppPayment needs it after close
}

function confirmAppPayment() {
    const wallet = appWallet; // save before close clears overlay
    document.getElementById('appRedirectOverlay').classList.remove('active');
    clearInterval(redirectTimer);
    // Scroll to the reference field for the right wallet
    const refField = document.getElementById((wallet || 'gcash') + '_ref');
    if (refField) {
        refField.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => refField.focus(), 400);
    }
    appWallet = null; // only reset after we've used it
}

// ── Error helpers ──
function showError(msg){
    const el=document.getElementById('global-error');
    document.getElementById('global-error-msg').textContent=msg;
    el.classList.remove('hidden');
    el.scrollIntoView({behavior:'smooth',block:'center'});
}
function hideError(){document.getElementById('global-error').classList.add('hidden');}

// ── Place Order (FIX: POST to same page, not missing payment_gateway.php) ──
function placeOrder(){
    hideError();

    // Validate address
    const address = document.getElementById('f_address').value.trim();
    if(!address){
        document.getElementById('err-address').style.display = 'block';
        showError('Please enter your shipping address.');
        document.getElementById('f_address').focus();
        return;
    }
    document.getElementById('err-address').style.display = 'none';

    let formData = {
        action: 'process_payment',
        payment_method: activePanel === 'cards' ? selectedBrand : activePanel,
        address,
        notes: document.getElementById('f_notes').value.trim(),
    };

    // Card validation
    if(activePanel === 'cards'){
        const num    = document.getElementById('card_number_input').value.replace(/\D/g,'');
        const name   = document.getElementById('card_name_input').value.trim();
        const expiry = document.getElementById('card_expiry_input').value.trim();
        const cvv    = document.getElementById('card_cvv_input').value.trim();
        let hasErr   = false;
        if(num.length < 13){ document.getElementById('err-card-number').style.display='block'; hasErr=true; }
        if(!name)           { document.getElementById('err-card-name').style.display='block';   hasErr=true; }
        if(!expiry.match(/^\d{2}\/\d{2}$/)){ document.getElementById('err-card-expiry').style.display='block'; hasErr=true; }
        if(cvv.length < 3)  { document.getElementById('err-card-cvv').style.display='block';    hasErr=true; }
        if(hasErr){ showError('Please correct the card details above.'); return; }
        Object.assign(formData, { card_number:num, card_name:name, card_expiry:expiry, card_cvv:cvv, card_type:selectedBrand });
    }

    // GCash validation
    if(activePanel === 'gcash'){
        const gnum = document.getElementById('gcash_number').value.trim();
        const gref = document.getElementById('gcash_ref').value.trim();
        if(!/^09\d{9}$/.test(gnum)){ document.getElementById('err-gcash-number').style.display='block'; showError('Enter a valid GCash number.'); return; }
        if(!gref){ document.getElementById('err-gcash-ref').style.display='block'; showError('Please enter your GCash reference number.'); return; }
        Object.assign(formData, { gcash_number:gnum, gcash_ref:gref, gcash_otp:getOtp('gcash') });
    }

    // Maya validation
    if(activePanel === 'maya'){
        const mnum = document.getElementById('maya_number').value.trim();
        const mref = document.getElementById('maya_ref').value.trim();
        if(!/^09\d{9}$/.test(mnum)){ document.getElementById('err-maya-number').style.display='block'; showError('Enter a valid Maya number.'); return; }
        if(!mref){ document.getElementById('err-maya-ref').style.display='block'; showError('Please enter your Maya reference number.'); return; }
        Object.assign(formData, { maya_number:mnum, maya_ref:mref, maya_otp:getOtp('maya') });
    }

    // COD — no extra fields needed

    const btn = document.getElementById('placeOrderBtn');
    btn.disabled = true;
    document.getElementById('payLoading').classList.add('active');

    const titles = { cards:'Processing Card Payment…', gcash:'Verifying GCash Payment…', maya:'Verifying Maya Payment…', cod:'Placing Your Order…' };
    const subs   = { cards:'Contacting your bank. Please wait.', gcash:'Confirming transaction. Please wait.', maya:'Confirming transaction. Please wait.', cod:'Almost done!' };
    document.getElementById('loadingTitle').textContent = titles[activePanel] || titles.cod;
    document.getElementById('loadingSub').textContent   = subs[activePanel]   || subs.cod;

    // FIX: POST to the same page (checkout.php handles it via PHP at top)
    fetch(window.location.href, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams(formData).toString()
    })
    .then(r => r.json())
    .then(data => {
        document.getElementById('payLoading').classList.remove('active');
        if(data.success){
            document.getElementById('loadingTitle').textContent = '✅ Order Placed!';
            document.getElementById('loadingSub').textContent   = 'Redirecting to your order…';
            document.getElementById('payLoading').classList.add('active');
            setTimeout(() => { window.location.href = data.redirect; }, 1200);
        } else {
            btn.disabled = false;
            showError(data.message || 'Order failed. Please try again.');
        }
    })
    .catch(() => {
        document.getElementById('payLoading').classList.remove('active');
        btn.disabled = false;
        showError('Network error. Please check your connection and try again.');
    });
}

// Init card brand
selectBrand('visa', 'Visa');
</script>
</body>
</html>