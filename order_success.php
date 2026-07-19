<?php
require_once 'config.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit(); }

$order_id = intval($_GET['order_id'] ?? 0);
$conn = getDBConnection();
$stmt = $conn->prepare(
    "SELECT o.*, u.full_name FROM orders o
     JOIN users u ON o.user_id = u.id
     WHERE o.id = ? AND o.user_id = ?"
);
$stmt->bind_param("ii", $order_id, $_SESSION['user_id']);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$order) { header('Location: orders.php'); exit(); }

// ── Payment display helper (same logic as orders.php) ──────────────────────
function getPaymentLabel(string $method): array {
    $card_brands = [
        'visa'          => ['icon' => '💳', 'label' => 'Visa Card',          'class' => 'card'],
        'mastercard'    => ['icon' => '🔴', 'label' => 'Mastercard',         'class' => 'card'],
        'jcb'           => ['icon' => '💎', 'label' => 'JCB Card',           'class' => 'card'],
        'amex'          => ['icon' => '🔷', 'label' => 'Amex Card',          'class' => 'card'],
        'bdo'           => ['icon' => '🏦', 'label' => 'BDO Card',           'class' => 'card'],
        'bpi'           => ['icon' => '🏦', 'label' => 'BPI Card',           'class' => 'card'],
        'unionbank'     => ['icon' => '🏛️', 'label' => 'UnionBank Card',     'class' => 'card'],
        'metrobank'     => ['icon' => '🏛️', 'label' => 'Metrobank Card',     'class' => 'card'],
        'rcbc'          => ['icon' => '🏦', 'label' => 'RCBC Card',          'class' => 'card'],
        'pnb'           => ['icon' => '🏦', 'label' => 'PNB Card',           'class' => 'card'],
        'landbank'      => ['icon' => '🏦', 'label' => 'Landbank Card',      'class' => 'card'],
        'chinabank'     => ['icon' => '🏦', 'label' => 'China Bank Card',    'class' => 'card'],
        'eastwest'      => ['icon' => '🏦', 'label' => 'EastWest Card',      'class' => 'card'],
        'psbank'        => ['icon' => '🏦', 'label' => 'PSBank Card',        'class' => 'card'],
        'security_bank' => ['icon' => '🏦', 'label' => 'Security Bank Card', 'class' => 'card'],
    ];
    if (isset($card_brands[$method])) return $card_brands[$method];
    return match($method) {
        'gcash' => ['icon' => '📱', 'label' => 'GCash',            'class' => 'gcash'],
        'maya'  => ['icon' => '🟢', 'label' => 'Maya',             'class' => 'maya'],
        'cod'   => ['icon' => '💵', 'label' => 'Cash on Delivery', 'class' => 'cod'],
        default => ['icon' => '💳', 'label' => ucfirst($method),   'class' => 'card'],
    };
}

$pay_info   = getPaymentLabel($order['payment_method']);
$is_cod     = $order['payment_method'] === 'cod';
$is_card    = $pay_info['class'] === 'card';
$paid       = $order['payment_status'] === 'paid';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmed – Bloom Shop</title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        :root {
            --rose:   #c8527a;
            --violet: #8a609b;
            --dark:   #2d1f35;
            --gray:   #7a6d80;
            --light:  #faf8fc;
            --border: #e8e0f0;
        }
        body { font-family: 'DM Sans', sans-serif; background: #f0ebf5; color: var(--dark); }

        .success-container { max-width: 640px; margin: 60px auto; padding: 0 16px 80px; text-align: center; }

        .success-card {
            background: white; border-radius: 24px;
            padding: 60px 44px 44px;
            box-shadow: 0 12px 50px rgba(138,96,155,.15), 0 2px 8px rgba(0,0,0,.06);
            border: 1.5px solid var(--border);
        }

        /* Animated success icon */
        .success-icon-wrap { margin-bottom: 24px; }
        .success-ring {
            width: 90px; height: 90px; margin: 0 auto;
            border-radius: 50%;
            background: linear-gradient(135deg, rgba(138,96,155,.12), rgba(200,82,122,.1));
            border: 3px solid transparent;
            background-clip: padding-box;
            display: flex; align-items: center; justify-content: center;
            animation: ringPop .6s cubic-bezier(.34,1.56,.64,1) both;
            position: relative;
        }
        .success-ring::before {
            content: '';
            position: absolute; inset: -3px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--violet), var(--rose));
            z-index: -1;
            animation: ringPop .6s cubic-bezier(.34,1.56,.64,1) both;
        }
        @keyframes ringPop {
            from { transform: scale(0) rotate(-180deg); opacity: 0; }
            to   { transform: scale(1) rotate(0deg);   opacity: 1; }
        }
        .success-emoji { font-size: 2.8rem; animation: bounce .8s .15s ease both; display: block; }
        @keyframes bounce { 0%,100%{transform:translateY(0)} 40%{transform:translateY(-14px)} 70%{transform:translateY(-6px)} }

        .success-title {
            font-family: 'Cormorant Garamond', serif;
            font-size: 2.2rem; font-weight: 700; color: var(--dark);
            margin-bottom: 8px;
            animation: fadeUp .5s .2s ease both;
        }
        .success-subtitle {
            color: var(--gray); margin-bottom: 36px;
            font-size: .98rem; line-height: 1.65;
            animation: fadeUp .5s .3s ease both;
        }
        @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:none} }

        .order-info {
            background: var(--light); border-radius: 14px;
            padding: 6px 0; margin: 0 0 32px;
            border: 1.5px solid var(--border);
            animation: fadeUp .5s .4s ease both;
            text-align: left;
        }
        .info-row {
            display: flex; justify-content: space-between; align-items: center;
            padding: 14px 22px; border-bottom: 1px solid var(--border);
            gap: 12px; flex-wrap: wrap;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: var(--gray); font-size: .88rem; }
        .info-value { font-weight: 700; color: var(--dark); font-size: .92rem; text-align: right; }

        /* Payment badge — different colours per type */
        .payment-badge {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 5px 14px; border-radius: 20px;
            font-weight: 700; font-size: .85rem;
        }
        .payment-badge.card    { background: #f0ebfc; color: var(--violet); }
        .payment-badge.gcash   { background: #e0f0ff; color: #0066cc; }
        .payment-badge.maya    { background: #e6faf2; color: #00875a; }
        .payment-badge.cod     { background: #fff8e0; color: #a07000; }

        .paid-chip {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 4px 12px; border-radius: 14px;
            font-size: .82rem; font-weight: 700;
        }
        .paid-chip.paid    { background: #d4edda; color: #155724; }
        .paid-chip.pending { background: #fff3cd; color: #856404; }
        .paid-chip.cod     { background: #fff8e0; color: #a07000; }

        .total-amount { color: var(--rose); font-size: 1.25rem; }

        /* Actions */
        .actions {
            display: flex; gap: 14px; justify-content: center;
            flex-wrap: wrap;
            animation: fadeUp .5s .5s ease both;
        }
        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 13px 26px; border-radius: 12px;
            font-family: 'DM Sans', sans-serif; font-size: .9rem; font-weight: 700;
            cursor: pointer; border: none; text-decoration: none; transition: all .22s;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--rose), var(--violet));
            color: white;
            box-shadow: 0 6px 20px rgba(200,82,122,.3);
        }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 10px 28px rgba(200,82,122,.4); }
        .btn-outline {
            background: white; color: var(--violet);
            border: 2px solid var(--border);
        }
        .btn-outline:hover { border-color: var(--violet); background: var(--light); }

        /* Bottom confetti strip */
        .confetti-strip {
            height: 6px;
            background: linear-gradient(90deg, var(--violet), var(--rose), #f9a825, var(--rose), var(--violet));
            border-radius: 0 0 22px 22px;
            margin: 36px -44px -44px;
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <main>
        <div class="success-container">
            <div class="success-card">

                <div class="success-icon-wrap">
                    <div class="success-ring">
                        <span class="success-emoji">✅</span>
                    </div>
                </div>

                <div class="success-title">Order Confirmed!</div>
                <div class="success-subtitle">
                    Thank you, <strong><?php echo htmlspecialchars($order['full_name']); ?></strong>!<br>
                    Your beautiful flowers are being prepared and are on their way. 🌸
                </div>

                <div class="order-info">
                    <div class="info-row">
                        <span class="info-label">Order Number</span>
                        <span class="info-value">#<?php echo str_pad($order['id'], 6, '0', STR_PAD_LEFT); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Payment Method</span>
                        <!-- FIX: Show correct label for all payment types (BDO, Visa, GCash, etc.) -->
                        <span class="payment-badge <?php echo $pay_info['class']; ?>">
                            <?php echo $pay_info['icon'] . ' ' . $pay_info['label']; ?>
                        </span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Payment Status</span>
                        <?php if ($paid): ?>
                            <span class="paid-chip paid">✅ Paid</span>
                        <?php elseif ($is_cod): ?>
                            <span class="paid-chip cod">💵 Pay on Delivery</span>
                        <?php else: ?>
                            <span class="paid-chip pending">⏳ Processing</span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($order['gcash_ref']) && !$is_cod): ?>
                    <div class="info-row">
                        <span class="info-label"><?php echo $is_card ? 'Auth Reference' : 'Transaction Ref'; ?></span>
                        <span class="info-value" style="font-size:.8rem;color:var(--gray);font-weight:500;">
                            <?php echo htmlspecialchars($order['gcash_ref']); ?>
                        </span>
                    </div>
                    <?php endif; ?>
                    <div class="info-row">
                        <span class="info-label">Total Amount</span>
                        <span class="info-value total-amount">₱<?php echo number_format($order['total_amount'], 2); ?></span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Estimated Delivery</span>
                        <span class="info-value">2–5 Business Days</span>
                    </div>
                </div>

                <div class="actions">
                    <a href="orders.php?id=<?php echo $order['id']; ?>" class="btn btn-primary">
                        🧾 View Receipt
                    </a>
                    <a href="products.php" class="btn btn-outline">
                        🛍️ Continue Shopping
                    </a>
                </div>

                <div class="confetti-strip"></div>
            </div>
        </div>
    </main>
    <?php include 'footer.php'; ?>
</body>
</html>
<?php $conn->close(); ?>