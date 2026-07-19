<?php
// orders.php - Order List + Inline Receipt View
require_once 'config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php?redirect=' . urlencode($_SERVER['REQUEST_URI']));
    exit();
}

$conn    = getDBConnection();
$user_id = (int) $_SESSION['user_id'];

// ── Single order view (receipt mode) ─────────────────────────────────────────
$view_order    = null;
$view_items    = [];
$view_subtotal = 0;
$view_shipping = 0;

if (isset($_GET['id'])) {
    $order_id = (int) $_GET['id'];

    $stmt = $conn->prepare(
        "SELECT o.*, u.full_name, u.email, u.phone, u.username
         FROM orders o
         JOIN users u ON o.user_id = u.id
         WHERE o.id = ? AND o.user_id = ?"
    );
    $stmt->bind_param("ii", $order_id, $user_id);
    $stmt->execute();
    $view_order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($view_order) {
        $istmt = $conn->prepare(
            "SELECT oi.*, p.name AS product_name, p.image, c.name AS category_name
             FROM order_items oi
             JOIN products p ON oi.product_id = p.id
             LEFT JOIN categories c ON p.category_id = c.id
             WHERE oi.order_id = ?"
        );
        $istmt->bind_param("i", $order_id);
        $istmt->execute();
        $view_items    = $istmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $istmt->close();
        $view_subtotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $view_items));
        $view_shipping = $view_order['total_amount'] - $view_subtotal;
    }
}

// ── Order list ────────────────────────────────────────────────────────────────
$lstmt = $conn->prepare(
    "SELECT o.*, COUNT(oi.id) AS item_count
     FROM orders o
     LEFT JOIN order_items oi ON oi.order_id = o.id
     WHERE o.user_id = ?
     GROUP BY o.id
     ORDER BY o.created_at DESC"
);
$lstmt->bind_param("i", $user_id);
$lstmt->execute();
$orders = $lstmt->get_result()->fetch_all(MYSQLI_ASSOC);
$lstmt->close();
$conn->close();

// ── Status helpers ────────────────────────────────────────────────────────────
$status_map = [
    'pending'    => ['bg' => '#fff3cd', 'color' => '#856404', 'icon' => '⏳'],
    'processing' => ['bg' => '#cce5ff', 'color' => '#004085', 'icon' => '⚙️'],
    'shipped'    => ['bg' => '#d1ecf1', 'color' => '#0c5460', 'icon' => '🚚'],
    'delivered'  => ['bg' => '#d4edda', 'color' => '#155724', 'icon' => '✅'],
    'cancelled'  => ['bg' => '#f8d7da', 'color' => '#721c24', 'icon' => '❌'],
];

function sc($status, $key) {
    global $status_map;
    return $status_map[$status][$key] ?? ($key === 'bg' ? '#eee' : '#333');
}

// ── Payment method display helper ─────────────────────────────────────────────
// BUG FIX: Previously only 'gcash' had its own label; everything else showed
// as "Cash on Delivery" — even Visa, BDO, Mastercard, etc.
function getPaymentLabel(string $method): array {
    $card_brands = [
        'visa'          => ['icon' => '💳', 'label' => 'Visa Card'],
        'mastercard'    => ['icon' => '🔴', 'label' => 'Mastercard'],
        'jcb'           => ['icon' => '💎', 'label' => 'JCB Card'],
        'amex'          => ['icon' => '🔷', 'label' => 'Amex Card'],
        'bdo'           => ['icon' => '🏦', 'label' => 'BDO Card'],
        'bpi'           => ['icon' => '🏦', 'label' => 'BPI Card'],
        'unionbank'     => ['icon' => '🏛️', 'label' => 'UnionBank Card'],
        'metrobank'     => ['icon' => '🏛️', 'label' => 'Metrobank Card'],
        'rcbc'          => ['icon' => '🏦', 'label' => 'RCBC Card'],
        'pnb'           => ['icon' => '🏦', 'label' => 'PNB Card'],
        'landbank'      => ['icon' => '🏦', 'label' => 'Landbank Card'],
        'chinabank'     => ['icon' => '🏦', 'label' => 'China Bank Card'],
        'eastwest'      => ['icon' => '🏦', 'label' => 'EastWest Card'],
        'psbank'        => ['icon' => '🏦', 'label' => 'PSBank Card'],
        'security_bank' => ['icon' => '🏦', 'label' => 'Security Bank Card'],
    ];

    if (isset($card_brands[$method])) {
        return $card_brands[$method];
    }
    return match($method) {
        'gcash' => ['icon' => '📱', 'label' => 'GCash'],
        'maya'  => ['icon' => '🟢', 'label' => 'Maya'],
        'cod'   => ['icon' => '💵', 'label' => 'Cash on Delivery'],
        default => ['icon' => '💳', 'label' => ucfirst($method)],
    };
}

function isCardPayment(string $method): bool {
    return !in_array($method, ['gcash', 'maya', 'cod']);
}

$cancellable = ['pending', 'processing'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $view_order ? 'Order #' . str_pad($view_order['id'], 6, '0', STR_PAD_LEFT) : 'My Orders'; ?> – Bloom Shop</title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;600;700&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --rose:   #c8527a;
            --violet: #8a609b;
            --dark:   #2d1f35;
            --gray:   #7a6d80;
            --light:  #faf8fc;
            --border: #e8e0f0;
        }
        body {
            font-family: 'DM Sans', sans-serif;
            background: #f0ebf5;
            color: var(--dark);
            min-height: 100vh;
            padding: 30px 16px 60px;
        }

        /* ── Buttons ── */
        .btn {
            display: inline-flex; align-items: center; gap: 8px;
            padding: 11px 22px; border-radius: 10px;
            font-family: 'DM Sans', sans-serif; font-size: .88rem; font-weight: 600;
            cursor: pointer; border: none; text-decoration: none; transition: all .22s;
            white-space: nowrap; line-height: 1;
        }
        .btn-primary { background: linear-gradient(135deg, var(--rose), var(--violet)); color: white; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(200,82,122,.35); }
        .btn-outline { background: white; color: var(--violet); border: 2px solid var(--border); }
        .btn-outline:hover { border-color: var(--violet); background: var(--light); }
        .btn-back { background: white; color: var(--gray); border: 2px solid var(--border); }
        .btn-back:hover { color: var(--dark); border-color: var(--gray); }
        .btn-danger { background: white; color: #c0392b; border: 2px solid #f5c6cb; }
        .btn-danger:hover { background: #fff0f0; border-color: #c0392b; }
        .btn-sm { padding: 8px 16px; font-size: .82rem; border-radius: 8px; }

        /* ── Toolbar ── */
        .toolbar {
            max-width: 820px; margin: 0 auto 24px;
            display: flex; gap: 12px; flex-wrap: wrap;
            align-items: center; justify-content: space-between;
        }
        .toolbar-left { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }

        /* ── Page title ── */
        .page-title {
            max-width: 820px; margin: 0 auto 28px;
            font-family: 'Cormorant Garamond', serif;
            font-size: 2.1rem; color: var(--dark);
        }
        .page-title span { color: var(--rose); }

        /* ══════════════════════════════
           ORDER LIST
        ══════════════════════════════ */
        .orders-list { max-width: 820px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px; }

        .order-card {
            background: white; border-radius: 16px;
            box-shadow: 0 4px 20px rgba(138,96,155,.1);
            overflow: hidden; transition: transform .2s, box-shadow .2s;
        }
        .order-card:hover { transform: translateY(-2px); box-shadow: 0 8px 30px rgba(138,96,155,.18); }

        .order-card-header {
            display: flex; align-items: center; justify-content: space-between;
            padding: 18px 24px; border-bottom: 1px solid var(--border);
            flex-wrap: wrap; gap: 10px;
        }
        .order-num {
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.25rem; font-weight: 700; color: var(--dark);
        }
        .order-date { font-size: .8rem; color: var(--gray); margin-top: 2px; }

        .status-pill {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 5px 14px; border-radius: 20px;
            font-size: .78rem; font-weight: 700;
        }
        .order-card-body {
            padding: 16px 24px;
            display: flex; align-items: center; justify-content: space-between;
            flex-wrap: wrap; gap: 12px;
        }
        .order-meta { font-size: .88rem; color: var(--gray); }
        .order-meta strong { color: var(--dark); }
        .order-total { font-size: 1.1rem; font-weight: 800; color: var(--rose); }
        .order-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }

        .empty-state {
            text-align: center; padding: 60px 20px;
            background: white; border-radius: 16px;
            box-shadow: 0 4px 20px rgba(138,96,155,.08);
        }
        .empty-state .emoji { font-size: 3rem; margin-bottom: 12px; }
        .empty-state p { color: var(--gray); margin-bottom: 20px; }

        /* ══════════════════════════════
           POS THERMAL RECEIPT
        ══════════════════════════════ */
        .receipt-wrap {
            max-width: 420px; margin: 0 auto;
            border-radius: 4px;
            box-shadow: 0 8px 32px rgba(138,96,155,.22);
        }

        .receipt {
            background: white;
            font-family: 'Courier New', Courier, monospace;
            font-size: .82rem;
            color: #1a1a1a;
            padding: 28px 28px 28px;
            line-height: 1.55;
        }

        /* Header */
        .pos-shop-name {
            text-align: center;
            font-size: 1.25rem;
            font-weight: 900;
            letter-spacing: .12em;
            text-transform: uppercase;
            margin: 10px 0 2px;
            font-family: 'Courier New', monospace;
        }
        .pos-tagline {
            text-align: center;
            font-size: .74rem;
            letter-spacing: .08em;
            margin-bottom: 2px;
        }
        .pos-address {
            text-align: center;
            font-size: .74rem;
            line-height: 1.5;
            margin-bottom: 2px;
        }
        .pos-doc-title {
            text-align: center;
            font-size: .8rem;
            font-weight: 700;
            letter-spacing: .1em;
            text-transform: uppercase;
            margin-top: 4px;
        }

        /* Dividers */
        .pos-div-eq  { border: none; border-top: 2px solid #1a1a1a; margin: 8px 0; }
        .pos-div-dash { border: none; border-top: 1px dashed #999; margin: 7px 0; }
        .pos-div-line { border: none; border-top: 1px solid #1a1a1a; margin: 7px 0; }

        /* Meta rows */
        .pos-meta { display: flex; justify-content: space-between; font-size: .78rem; }
        .pos-meta-block { margin-bottom: 4px; }

        /* Items table */
        .pos-items { width: 100%; border-collapse: collapse; font-size: .8rem; margin: 6px 0; }
        .pos-items .col-hdr { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; }
        .pos-items td { padding: 3px 0; vertical-align: top; }
        .pos-items .col-qty  { width: 30px; }
        .pos-items .col-desc { }
        .pos-items .col-unit { width: 70px; text-align: right; }
        .pos-items .col-amt  { width: 72px; text-align: right; font-weight: 700; white-space: nowrap; }
        .pos-item-sku { font-size: .7rem; color: #666; }

        /* Totals */
        .pos-total-row { display: flex; justify-content: space-between; font-size: .82rem; padding: 1px 0; }
        .pos-total-row.big {
            font-size: 1.05rem; font-weight: 900;
            letter-spacing: .04em; padding: 4px 0 2px;
        }
        .pos-total-row .lbl { }
        .pos-total-row .val { font-weight: 700; }
        .pos-total-row.big .val { font-size: 1.15rem; }

        /* VAT section */
        .pos-vat-row { display: flex; justify-content: space-between; font-size: .76rem; padding: 1px 0; color: #444; }

        /* Payment status */
        .pos-pay-status {
            text-align: center; font-size: .78rem;
            font-weight: 700; letter-spacing: .06em;
            padding: 5px 0 3px;
        }

        /* Customer info */
        .pos-cust-label { font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; margin-bottom: 2px; }
        .pos-cust-val   { font-size: .78rem; }

        /* Footer */
        .pos-footer { text-align: center; font-size: .76rem; line-height: 1.7; margin-top: 6px; }
        .pos-footer .thank { font-size: .88rem; font-weight: 900; letter-spacing: .1em; text-transform: uppercase; }
        .pos-footer .policy { font-size: .72rem; line-height: 1.55; margin-top: 4px; }

        /* Status badge (keep small) */
        .pos-status-badge {
            display: inline-block;
            font-size: .72rem; font-weight: 700; text-transform: uppercase;
            border: 1.5px solid #1a1a1a; padding: 2px 8px; letter-spacing: .06em;
        }

        /* Free ship */
        .free-ship { font-weight: 700; }

        /* ── Print ── */
        @media print {
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            body { background: white !important; padding: 0 !important; }
            .toolbar, .no-print, .modal-overlay, .toast { display: none !important; }
            .receipt-wrap { filter: none !important; max-width: 100% !important; }
            .receipt { box-shadow: none !important; }
            .receipt-top-edge, .receipt-bottom-edge { display: none !important; }
            @page { size: 80mm auto; margin: 4mm 6mm; }
        }

        /* ── Payment badge on list ── */
        .pay-badge {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 3px 10px; border-radius: 14px;
            font-size: .75rem; font-weight: 700;
        }
        .pay-badge.card   { background: #f0ebfc; color: var(--violet); }
        .pay-badge.gcash  { background: #e0f0ff; color: #0066cc; }
        .pay-badge.maya   { background: #e6faf2; color: #00875a; }
        .pay-badge.cod    { background: #fff8e0; color: #a07000; }

        /* ══════════════════════════════
           CANCEL MODAL
        ══════════════════════════════ */
        .modal-overlay {
            display: none; position: fixed; inset: 0; z-index: 9999;
            background: rgba(20,12,28,.72); backdrop-filter: blur(6px);
            align-items: center; justify-content: center; padding: 20px;
        }
        .modal-overlay.open { display: flex; animation: mfade .2s ease; }
        @keyframes mfade { from { opacity: 0; } to { opacity: 1; } }

        .modal-box {
            background: white; border-radius: 20px;
            padding: 36px 32px 30px; max-width: 460px; width: 100%;
            box-shadow: 0 24px 70px rgba(0,0,0,.28);
            animation: mup .25s cubic-bezier(.25,.46,.45,.94);
        }
        @keyframes mup { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: none; } }

        .modal-icon   { font-size: 2.6rem; text-align: center; margin-bottom: 12px; }
        .modal-title  { font-family: 'Cormorant Garamond', serif; font-size: 1.55rem; font-weight: 700; color: var(--dark); text-align: center; margin-bottom: 8px; }
        .modal-sub    { font-size: .86rem; color: var(--gray); text-align: center; line-height: 1.65; margin-bottom: 18px; }
        .modal-badge  { background: var(--light); border: 1.5px solid var(--border); border-radius: 10px; padding: 10px 16px; font-size: .92rem; font-weight: 700; color: var(--dark); text-align: center; margin-bottom: 20px; }
        .field-label  { display: block; font-size: .74rem; font-weight: 700; color: var(--gray); text-transform: uppercase; letter-spacing: .08em; margin-bottom: 8px; }

        .reason-select {
            width: 100%; padding: 11px 36px 11px 14px;
            border: 2px solid var(--border); border-radius: 10px;
            font-family: 'DM Sans', sans-serif; font-size: .9rem;
            color: var(--dark); background: white; outline: none; cursor: pointer;
            appearance: none;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='7' viewBox='0 0 12 7'%3E%3Cpath d='M1 1l5 5 5-5' stroke='%237a6d80' stroke-width='1.8' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 14px center;
            transition: border-color .2s; margin-bottom: 12px;
        }
        .reason-select:focus { border-color: var(--violet); }

        .reason-other {
            display: none; width: 100%; padding: 11px 14px;
            border: 2px solid var(--border); border-radius: 10px;
            font-family: 'DM Sans', sans-serif; font-size: .9rem;
            color: var(--dark); outline: none; resize: vertical; min-height: 80px;
            margin-bottom: 12px; transition: border-color .2s;
        }
        .reason-other.show { display: block; }
        .reason-other:focus { border-color: var(--violet); }

        .modal-actions { display: flex; gap: 10px; margin-top: 6px; }
        .modal-actions .btn { flex: 1; justify-content: center; }

        .btn-confirm {
            background: linear-gradient(135deg, #c0392b, #e74c3c);
            color: white; border: none;
        }
        .btn-confirm:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(192,57,43,.35); }
        .btn-confirm:disabled { opacity: .5; cursor: not-allowed; transform: none !important; box-shadow: none !important; }

        .modal-msg { margin-top: 12px; text-align: center; font-size: .85rem; font-weight: 600; display: none; padding: 10px 14px; border-radius: 8px; }
        .modal-msg.err { display: block; background: #fde8e8; color: #c0392b; }
        .modal-msg.ok  { display: block; background: #e8f8ee; color: #27ae60; }

        /* ── Toast ── */
        .toast {
            position: fixed; bottom: 28px; right: 22px; z-index: 10000;
            padding: 14px 20px; border-radius: 12px;
            font-size: .9rem; font-weight: 600;
            box-shadow: 0 8px 30px rgba(0,0,0,.18);
            transform: translateY(120%); transition: transform .3s cubic-bezier(.25,.46,.45,.94);
            pointer-events: none;
        }
        .toast.show { transform: translateY(0); }
        .toast.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .toast.error   { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* ── Print ── */
        @media print {
            /* kept as fallback – main print rules in receipt CSS block */
        }

        @media (max-width: 600px) {
            .receipt-header { padding: 30px 24px 26px; }
            .receipt-header-inner { flex-direction: column; gap: 16px; }
            .receipt-badge { text-align: left; }
            .status-strip { padding: 14px 24px; }
            .receipt-body { padding: 28px 24px; }
            .info-grid { grid-template-columns: 1fr; }
            .totals-box { width: 100%; }
        }
    </style>
</head>
<body>

<?php if ($view_order): ?>
<!-- ═══════════ RECEIPT VIEW ═══════════ -->
<?php
    $order_num   = '#' . str_pad($view_order['id'], 6, '0', STR_PAD_LEFT);
    $order_date  = date('F j, Y', strtotime($view_order['created_at']));
    $order_time  = date('g:i A',  strtotime($view_order['created_at']));
    $pay_info    = getPaymentLabel($view_order['payment_method']);
    $pay_label   = $pay_info['label'];
    $pay_icon    = $pay_info['icon'];
    $paid        = $view_order['payment_status'] === 'paid';
    $can_cancel  = in_array($view_order['status'], $cancellable);
    $is_card     = isCardPayment($view_order['payment_method']);
    $is_gcash    = $view_order['payment_method'] === 'gcash';
    $is_maya     = $view_order['payment_method'] === 'maya';
    $is_cod      = $view_order['payment_method'] === 'cod';
?>

<div class="toolbar no-print">
    <div class="toolbar-left">
        <a href="orders.php" class="btn btn-back">← Back to Orders</a>
        <a href="index.php"  class="btn btn-outline">🏠 Home</a>
        <?php if ($can_cancel): ?>
        <button class="btn btn-danger"
                onclick="openModal(<?php echo (int)$view_order['id']; ?>, '<?php echo htmlspecialchars($order_num, ENT_QUOTES); ?>')">
            ✕ Cancel Order
        </button>
        <?php endif; ?>
    </div>
    <button class="btn btn-primary" onclick="window.print()">🖨️ Print Receipt</button>
</div>

<div class="receipt-wrap">

<div class="receipt">

    <!-- ── SHOP HEADER ── -->
    <div class="pos-shop-name">🌸BLOOM SHOP🌸 </div>
    <div class="pos-tagline">Fresh flowers, delivered with love</div>
    <div class="pos-address">
        <?php echo SITE_ADDRESS; ?><br>
        TEL: <?php echo SITE_PHONE; ?><br>
        EMAIL: <?php echo SITE_EMAIL; ?>
    </div>
    <div class="pos-doc-title">OFFICIAL RECEIPT / SALES INVOICE</div>

    <hr class="pos-div-eq">

    <!-- ── TRANSACTION META ── -->
    <div class="pos-meta-block">
        <div class="pos-meta"><span>SI#: <?php echo $order_num; ?></span><span>TRAN#: <?php echo str_pad($view_order['id'], 8, '0', STR_PAD_LEFT); ?></span></div>
        <div class="pos-meta"><span>DATE: <?php echo date('m/d/Y', strtotime($view_order['created_at'])); ?></span><span>TIME: <?php echo date('g:i:s A', strtotime($view_order['created_at'])); ?></span></div>
        <div class="pos-meta"><span>STATUS: <span class="pos-status-badge"><?php echo strtoupper($view_order['status']); ?></span></span><span><?php echo count($view_items); ?> ITEM(S)</span></div>
    </div>

    <hr class="pos-div-eq">

    <!-- ── ITEMS TABLE ── -->
    <table class="pos-items">
        <thead>
            <tr>
                <td class="col-qty col-hdr">QTY</td>
                <td class="col-desc col-hdr">DESCRIPTION</td>
                <td class="col-unit col-hdr">UNIT</td>
                <td class="col-amt col-hdr">AMOUNT</td>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($view_items as $item): ?>
            <tr>
                <td class="col-qty"><?php echo (int)$item['quantity']; ?></td>
                <td class="col-desc">
                    <?php echo htmlspecialchars($item['product_name']); ?>
                    <?php if ($item['category_name']): ?>
                    <div class="pos-item-sku">(<?php echo htmlspecialchars($item['category_name']); ?>)</div>
                    <?php endif; ?>
                    <div class="pos-item-sku">@<?php echo formatPrice($item['price']); ?>/ea</div>
                </td>
                <td class="col-unit"><?php echo formatPrice($item['price']); ?></td>
                <td class="col-amt"><?php echo formatPrice($item['price'] * $item['quantity']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <hr class="pos-div-dash">

    <!-- ── TOTALS ── -->
    <div class="pos-total-row"><span class="lbl">Total QTY:</span><span class="val"><?php echo array_sum(array_column($view_items,'quantity')); ?></span></div>
    <hr class="pos-div-dash">
    <div class="pos-total-row"><span class="lbl">Subtotal:</span><span class="val"><?php echo formatPrice($view_subtotal); ?></span></div>
    <div class="pos-total-row"><span class="lbl">Shipping:</span>
        <span class="val"><?php if ($view_shipping <= 0): ?><span class="free-ship">FREE</span><?php else: ?><?php echo formatPrice($view_shipping); ?><?php endif; ?></span>
    </div>
    <hr class="pos-div-line">
    <div class="pos-total-row big"><span class="lbl">AMOUNT DUE:</span><span class="val"><?php echo formatPrice($view_order['total_amount']); ?></span></div>
    <hr class="pos-div-dash">

    <!-- ── VAT BREAKDOWN ── -->
    <?php $vatable = round($view_order['total_amount'] / 1.12, 2);
          $vat     = $view_order['total_amount'] - $vatable; ?>
    <div class="pos-vat-row"><span>Vatable Sale:</span><span><?php echo formatPrice($vatable); ?></span></div>
    <div class="pos-vat-row"><span>VAT Amount (12%):</span><span><?php echo formatPrice($vat); ?></span></div>
    <div class="pos-vat-row"><span>VAT Exempt Sale:</span><span><?php echo formatPrice(0); ?></span></div>
    <div class="pos-vat-row"><span>Zero Rated Sale:</span><span><?php echo formatPrice(0); ?></span></div>

    <hr class="pos-div-eq">

    <!-- ── PAYMENT ── -->
    <div class="pos-meta"><span>PAYMENT METHOD:</span><span><?php echo strtoupper($pay_label); ?></span></div>
    <?php if (!empty($view_order['gcash_ref'])): ?>
    <div class="pos-meta"><span><?php echo $is_card ? 'AUTH REF:' : 'TXN REF:'; ?></span><span><?php echo htmlspecialchars($view_order['gcash_ref']); ?></span></div>
    <?php endif; ?>
    <div class="pos-pay-status">
        <?php if ($paid): ?>
            *** PAID ***
        <?php elseif ($is_cod): ?>
            *** PAY UPON DELIVERY ***
        <?php else: ?>
            *** PAYMENT PENDING ***
        <?php endif; ?>
    </div>

    <hr class="pos-div-eq">

    <!-- ── CUSTOMER INFORMATION ── -->
    <div class="pos-cust-label">CUSTOMER INFORMATION</div>
    <div class="pos-meta-block" style="margin-top:4px;">
        <div class="pos-cust-val">Name: <?php echo htmlspecialchars($view_order['full_name']); ?></div>
        <div class="pos-cust-val">Email: <?php echo htmlspecialchars($view_order['email']); ?></div>
        <?php if ($view_order['phone']): ?>
        <div class="pos-cust-val">Phone: <?php echo htmlspecialchars($view_order['phone']); ?></div>
        <?php endif; ?>
        <div class="pos-cust-val">Address: <?php echo htmlspecialchars($view_order['shipping_address']); ?></div>
    </div>

    <?php if (!empty($view_order['notes'])): ?>
    <hr class="pos-div-dash">
    <div class="pos-cust-val">Notes: <?php echo htmlspecialchars($view_order['notes']); ?></div>
    <?php endif; ?>

    <hr class="pos-div-eq">

    <!-- ── FOOTER ── -->
    <div class="pos-footer">
        <div class="thank"></div>
        <div class="policy">
            This serves as an official receipt.<br>
            Present this receipt for exchanges within 7 days.<br>
            GCash: <?php echo GCASH_NUMBER; ?> (<?php echo defined('GCASH_NAME') ? GCASH_NAME : 'Bloom Shop'; ?>)<br>
            <?php echo SITE_URL; ?>
        </div>
        <div style="font-size:2rem;margin:10px 0;"></div>
        <div style="font-size:.7rem;">Est. Delivery: 2–5 Business Days</div>
    </div>

</div>

</div>

<?php else: ?>
<!-- ═══════════ ORDERS LIST ═══════════ -->

<div class="toolbar">
    <div class="toolbar-left">
        <a href="index.php" class="btn btn-back">← Home</a>
    </div>
</div>

<div class="page-title">My <span>Orders</span></div>

<div class="orders-list">
    <?php if (empty($orders)): ?>
    <div class="empty-state">
        <div class="emoji">🌸</div>
        <p>You haven't placed any orders yet.</p>
        <a href="products.php" class="btn btn-primary">Shop Now</a>
    </div>
    <?php else: ?>
        <?php foreach ($orders as $order):
            $num        = '#' . str_pad($order['id'], 6, '0', STR_PAD_LEFT);
            $date       = date('M j, Y · g:i A', strtotime($order['created_at']));
            $can_cancel = in_array($order['status'], $cancellable);
            $pinfo      = getPaymentLabel($order['payment_method']);
            $ptype      = isCardPayment($order['payment_method']) ? 'card' : $order['payment_method'];
        ?>
        <div class="order-card" id="order-card-<?php echo (int)$order['id']; ?>">
            <div class="order-card-header">
                <div>
                    <div class="order-num"><?php echo $num; ?></div>
                    <div class="order-date"><?php echo $date; ?></div>
                </div>
                <span class="status-pill"
                      id="pill-<?php echo (int)$order['id']; ?>"
                      style="background:<?php echo sc($order['status'],'bg'); ?>;color:<?php echo sc($order['status'],'color'); ?>">
                    <?php echo sc($order['status'],'icon') . ' ' . ucfirst($order['status']); ?>
                </span>
            </div>
            <div class="order-card-body">
                <div class="order-meta">
                    <strong><?php echo (int)$order['item_count']; ?></strong> item(s) &nbsp;·&nbsp;
                    <!-- FIX: Show correct payment method label for all brands -->
                    <span class="pay-badge <?php echo $ptype; ?>">
                        <?php echo $pinfo['icon'] . ' ' . $pinfo['label']; ?>
                    </span>
                    &nbsp;·&nbsp;
                    <?php if ($order['payment_status'] === 'paid'): ?>
                        <span style="color:#2ecc71;font-weight:600;">✅ Paid</span>
                    <?php elseif ($order['payment_method'] === 'cod'): ?>
                        <span style="color:#f39c12;font-weight:600;">💵 Pay on Delivery</span>
                    <?php else: ?>
                        <span style="color:#f39c12;font-weight:600;">⏳ Pending Payment</span>
                    <?php endif; ?>
                </div>
                <div class="order-total"><?php echo formatPrice($order['total_amount']); ?></div>
                <div class="order-actions" id="actions-<?php echo (int)$order['id']; ?>">
                    <a href="orders.php?id=<?php echo (int)$order['id']; ?>" class="btn btn-outline btn-sm">🧾 View Receipt</a>
                    <?php if ($can_cancel): ?>
                    <button class="btn btn-danger btn-sm"
                            id="cancel-btn-<?php echo (int)$order['id']; ?>"
                            onclick="openModal(<?php echo (int)$order['id']; ?>, '<?php echo htmlspecialchars($num, ENT_QUOTES); ?>')">
                        ✕ Cancel
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php endif; ?>

<!-- ═══════════ CANCEL MODAL ═══════════ -->
<div class="modal-overlay" id="cancelModal" onclick="if(event.target===this)closeModal()">
    <div class="modal-box">
        <div class="modal-icon">⚠️</div>
        <div class="modal-title">Cancel This Order?</div>
        <div class="modal-sub">
            This cannot be undone. Stock will be restored and the order marked as cancelled.
        </div>
        <div class="modal-badge" id="modalBadge">Order #------</div>

        <label class="field-label" for="cancelReason">Reason for cancellation</label>
        <select class="reason-select" id="cancelReason" onchange="onReasonChange()">
            <option value="">— Select a reason —</option>
            <option value="Changed my mind">Changed my mind</option>
            <option value="Ordered by mistake">Ordered by mistake</option>
            <option value="Found a better price">Found a better price elsewhere</option>
            <option value="Taking too long">Taking too long to process</option>
            <option value="Payment issue">Payment issue</option>
            <option value="Other">Other…</option>
        </select>
        <textarea class="reason-other" id="cancelReasonOther"
                  placeholder="Please describe your reason (optional)…" maxlength="300"></textarea>

        <div class="modal-actions">
            <button class="btn btn-outline" onclick="closeModal()">Keep Order</button>
            <button class="btn btn-confirm" id="confirmBtn" onclick="submitCancel()" disabled>
                Yes, Cancel It
            </button>
        </div>
        <div class="modal-msg" id="modalMsg"></div>
    </div>
</div>

<!-- Toast -->
<div class="toast" id="toast"></div>

<script>
var _oid = null;

function openModal(id, num) {
    _oid = id;
    document.getElementById('modalBadge').textContent       = num;
    document.getElementById('cancelReason').value           = '';
    document.getElementById('cancelReasonOther').value      = '';
    document.getElementById('cancelReasonOther').className  = 'reason-other';
    document.getElementById('confirmBtn').disabled          = true;
    document.getElementById('confirmBtn').textContent       = 'Yes, Cancel It';
    var msg = document.getElementById('modalMsg');
    msg.className   = 'modal-msg';
    msg.textContent = '';
    document.getElementById('cancelModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeModal() {
    document.getElementById('cancelModal').classList.remove('open');
    document.body.style.overflow = '';
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
});

function onReasonChange() {
    var val = document.getElementById('cancelReason').value;
    var ta  = document.getElementById('cancelReasonOther');
    var btn = document.getElementById('confirmBtn');
    ta.className = val === 'Other' ? 'reason-other show' : 'reason-other';
    if (val === 'Other') ta.focus();
    btn.disabled = (val === '');
}

function submitCancel() {
    if (!_oid) return;
    var sel    = document.getElementById('cancelReason').value;
    var other  = document.getElementById('cancelReasonOther').value.trim();
    var reason = (sel === 'Other') ? (other || 'Other') : sel;
    if (!reason) return;

    var btn = document.getElementById('confirmBtn');
    var msg = document.getElementById('modalMsg');
    btn.disabled      = true;
    btn.textContent   = 'Cancelling…';
    msg.className     = 'modal-msg';
    msg.textContent   = '';

    fetch('cancel_order.php', {
        method:  'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body:    'order_id=' + encodeURIComponent(_oid) + '&reason=' + encodeURIComponent(reason)
    })
    .then(function(r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(function(data) {
        if (data.success) {
            msg.className   = 'modal-msg ok';
            msg.textContent = '✅ ' + data.message;
            var oidCopy = _oid;
            setTimeout(function() {
                closeModal();
                applyCancel(oidCopy);
                showToast('✅ ' + data.message, 'success');
            }, 900);
        } else {
            msg.className   = 'modal-msg err';
            msg.textContent = '⚠️ ' + (data.message || 'Cancellation failed. Please try again.');
            btn.disabled    = false;
            btn.textContent = 'Yes, Cancel It';
        }
    })
    .catch(function(err) {
        msg.className   = 'modal-msg err';
        msg.textContent = '⚠️ Network error. Please try again.';
        btn.disabled    = false;
        btn.textContent = 'Yes, Cancel It';
    });
}

function applyCancel(id) {
    if (new URLSearchParams(window.location.search).get('id')) {
        window.location.reload();
        return;
    }
    var pill = document.getElementById('pill-' + id);
    if (pill) {
        pill.style.background = '#f8d7da';
        pill.style.color      = '#721c24';
        pill.textContent      = '❌ Cancelled';
    }
    var cancelBtn = document.getElementById('cancel-btn-' + id);
    if (cancelBtn) cancelBtn.remove();
}

function showToast(msg, type) {
    var t = document.getElementById('toast');
    t.textContent = msg;
    t.className   = 'toast ' + type + ' show';
    clearTimeout(t._t);
    t._t = setTimeout(function() { t.className = 'toast ' + type; }, 4200);
}

if (new URLSearchParams(window.location.search).get('print') === '1') {
    window.addEventListener('load', function() { setTimeout(function() { window.print(); }, 400); });
}
</script>

</body>
</html>