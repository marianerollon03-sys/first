<?php
// header.php - Shared header for all pages
// config.php must be included before this file

$cart_count = 0;
if (isset($_SESSION['user_id'])) {
    $conn_h = getDBConnection();
    $cs = $conn_h->prepare("SELECT COALESCE(SUM(quantity),0) as total FROM cart WHERE user_id = ?");
    $cs->bind_param("i", $_SESSION['user_id']);
    $cs->execute();
    $cart_count = (int)($cs->get_result()->fetch_assoc()['total'] ?? 0);
    $cs->close();
}

// Unread message count — only fetch if this is an admin session
$msg_unread = 0;
$is_admin   = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];
if ($is_admin) {
    $conn_h2  = getDBConnection();
    $mr       = $conn_h2->query("SELECT COUNT(*) AS c FROM contact_messages WHERE is_read=0");
    $msg_unread = $mr ? (int)$mr->fetch_assoc()['c'] : 0;
    $conn_h2->close();
}
?>
<header>
    <div class="header-top">
        <div class="container">
            <div>📞 Call us: <?php echo defined('SITE_PHONE') ? SITE_PHONE : '+1-234-567-8900'; ?></div>
            <div>
                <?php if (isset($_SESSION['user_id'])): ?>
                    Welcome, <strong><?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Guest'); ?></strong> |
                    <a href="orders.php" style="color:rgba(255,255,255,.85);">My Orders</a> |
                    <a href="logout.php" style="color:rgba(255,255,255,.85);">Logout</a>
                <?php else: ?>
                    <a href="login.php" style="color:rgba(255,255,255,.85);">Login</a> |
                    <a href="register.php" style="color:rgba(255,255,255,.85);">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="header-main">
        <div class="container">
            <div class="header-content">
                <a href="index.php" class="logo">🌸Bloom<span>Shop</span></a>

                <div class="search-bar">
                    <form class="search-form" action="products.php" method="GET">
                        <input type="text" name="search"
                               placeholder="Search for flowers, bouquets, gifts..."
                               value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                        <button type="submit">Search</button>
                    </form>
                </div>

                <div class="header-actions">
                    <a href="cart.php" class="header-icon">
                        <svg fill="currentColor" viewBox="0 0 24 24">
                            <path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96C5 16.1 5.9 17 7 17h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49A1 1 0 0020 5H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/>
                        </svg>
                        <span>Cart</span>
                        <span class="badge" id="cart-badge"><?php echo $cart_count; ?></span>
                    </a>

                    <a href="orders.php" class="header-icon">
                        <svg fill="currentColor" viewBox="0 0 24 24">
                            <path d="M19 3h-4.18C14.4 1.84 13.3 1 12 1c-1.3 0-2.4.84-2.82 2H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 0c.55 0 1 .45 1 1s-.45 1-1 1-1-.45-1-1 .45-1 1-1zm2 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/>
                        </svg>
                        <span>Orders</span>
                    </a>

                    <?php if ($is_admin): ?>
                    <!-- Messages bell — only visible to admins -->
                    <a href="messages.php" class="header-icon" id="msgBellLink" title="Contact Messages">
                        <svg fill="currentColor" viewBox="0 0 24 24" style="width:24px;height:24px;">
                            <path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm-2 12H6v-2h12v2zm0-3H6V9h12v2zm0-3H6V6h12v2z"/>
                        </svg>
                        <span>Messages</span>
                        <span class="badge" id="msgHeaderBadge"
                              style="background:#e74c3c;<?php echo $msg_unread > 0 ? '' : 'display:none'; ?>">
                            <?php echo $msg_unread; ?>
                        </span>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <nav>
        <div class="container">
            <div class="nav-container">
                <?php
                $current = basename($_SERVER['PHP_SELF']);
                $nav_links = [
                    'index.php'    => 'Home',
                    'products.php' => 'Products',
                    'orders.php'   => 'My Orders',
                    'guide.php'    => 'Care Guide',
                    'about.php'    => 'About Us',
                    'contact.php'  => 'Contact',
                    'loyalty.php' => 'Loyalty Cards'
                ];
                foreach ($nav_links as $file => $label):
                ?>
                <a href="<?php echo $file; ?>"
                   class="nav-link <?php echo $current === $file ? 'active' : ''; ?>">
                    <?php echo $label; ?>
                </a>
                <?php endforeach; ?>

                <?php if ($is_admin): ?>
                <a href="messages.php"
                   class="nav-link <?php echo $current === 'messages.php' ? 'active' : ''; ?>">
                    Messages
                    <?php if ($msg_unread > 0): ?>
                    <span style="background:#e74c3c;color:white;font-size:.65rem;font-weight:800;
                                 padding:2px 7px;border-radius:20px;margin-left:5px;vertical-align:middle;">
                        <?php echo $msg_unread; ?>
                    </span>
                    <?php endif; ?>
                </a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
</header>

<script>
function addToCart(productId, quantity, varInfo) {
    <?php if (!isset($_SESSION['user_id'])): ?>
    window.location.href = 'login.php?redirect=' + encodeURIComponent(window.location.pathname + window.location.search);
    return;
    <?php endif; ?>

    const qty = quantity || 1;

    fetch('cart.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'action=add&product_id=' + productId + '&quantity=' + qty
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const badge = document.getElementById('cart-badge');
            if (badge) badge.textContent = data.count;
            const msg = varInfo ? '🌸 Added! (' + varInfo + ')' : '🌸 Added to cart!';
            showToast(msg);
        } else {
            alert(data.message || 'Could not add to cart.');
        }
    })
    .catch(() => showToast('⚠️ Network error. Please try again.'));
}

function showToast(msg) {
    const existing = document.getElementById('bloom-toast');
    if (existing) existing.remove();
    const toast = document.createElement('div');
    toast.id = 'bloom-toast';
    toast.textContent = msg;
    toast.style.cssText = 'position:fixed;bottom:30px;right:30px;background:#8a609b;color:white;padding:14px 24px;border-radius:12px;font-family:"DM Sans",sans-serif;font-weight:600;z-index:99999;box-shadow:0 8px 25px rgba(0,0,0,.22);animation:toastIn .3s ease;pointer-events:none;max-width:300px;';
    document.body.appendChild(toast);
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity .3s';
        setTimeout(() => toast.remove(), 300);
    }, 2500);
}

<?php if ($is_admin): ?>
// ── Admin: poll for new messages from any page ─────────────────────────────────
// This runs on EVERY page where header.php is included, not just messages.php.
// If messages.php is open it will also poll (independently), so there's
// no conflict — both just check the count and update their own badges.
(function () {
    var known = <?php echo (int)$msg_unread; ?>;

    function pollHeader() {
        fetch('messages.php?poll=1', { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var count  = data.unread;
                var latest = data.latest;
                var badge  = document.getElementById('msgHeaderBadge');

                if (badge) {
                    badge.textContent  = count;
                    badge.style.display = count > 0 ? 'inline-flex' : 'none';
                }

                // New message: show a toast (only on non-messages.php pages —
                // messages.php handles its own richer notifications)
                if (count > known && latest && !document.getElementById('msgPopup')) {
                    var name = latest.name || 'A customer';
                    showToast('📬 New message from ' + name + '!');
                }
                known = count;
            })
            .catch(function () {});
    }

    // Start polling 3 s after load (staggered from messages.php's own poll)
    setTimeout(function () { pollHeader(); setInterval(pollHeader, 10000); }, 3000);
}());
<?php endif; ?>
</script>
<style>
@keyframes toastIn { from{transform:translateX(100px);opacity:0} to{transform:translateX(0);opacity:1} }
</style>