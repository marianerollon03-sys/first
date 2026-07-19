<?php
require_once 'config.php';

$conn = getDBConnection();

// Featured products
$featured_result = $conn->query(
    "SELECT p.*, c.name as category_name FROM products p
     LEFT JOIN categories c ON p.category_id = c.id
     WHERE p.featured = 1 ORDER BY p.created_at DESC LIMIT 8"
);
$featured = $featured_result ? $featured_result->fetch_all(MYSQLI_ASSOC) : [];

// Categories with product counts
$categories_result = $conn->query(
    "SELECT c.*, COUNT(p.id) as product_count
     FROM categories c
     LEFT JOIN products p ON c.id = p.category_id AND p.stock > 0
     GROUP BY c.id ORDER BY c.name"
);
$categories = $categories_result ? $categories_result->fetch_all(MYSQLI_ASSOC) : [];

// Stats
$total_products  = (int)($conn->query("SELECT COUNT(*) as c FROM products WHERE stock > 0")->fetch_assoc()['c'] ?? 0);
$total_customers = (int)($conn->query("SELECT COUNT(*) as c FROM users")->fetch_assoc()['c'] ?? 0);
$total_delivered = (int)($conn->query("SELECT COUNT(*) as c FROM orders WHERE status='delivered'")->fetch_assoc()['c'] ?? 0);

// New arrivals (latest 4)
$new_arrivals_result = $conn->query(
    "SELECT p.*, c.name as category_name FROM products p
     LEFT JOIN categories c ON p.category_id = c.id
     WHERE p.stock > 0 ORDER BY p.created_at DESC LIMIT 4"
);
$new_arrivals = $new_arrivals_result ? $new_arrivals_result->fetch_all(MYSQLI_ASSOC) : [];

// Category emoji map
$cat_emojis = [
    'Roses'     => '🌹',
    'Tulips'    => '🌷',
    'Orchids'   => '🌸',
    'Bouquets'  => '💐',
    'Gift Sets' => '🎁',
    'Sunflowers'=> '🌻',
    'Lilies'    => '🌺',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bloom Shop — Fresh Flowers Delivered with Love</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,700;0,900;1,400;1,700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
    :root {
        --bloom-rose:   #c9526a;
        --bloom-petal:  #f7d6de;
        --bloom-green:  #3d7a55;
        --bloom-cream:  #fdf8f3;
        --bloom-dark:   #1c1410;
        --bloom-muted:  #7a6b65;
        --bloom-purple: #8a609b;
        --bloom-mauve:  #dc8978;
    }

    body { font-family:'DM Sans',sans-serif; background:var(--bloom-cream); color:var(--bloom-dark); overflow-x:hidden; }

    /* ── HERO ── */
    .hero {
        position:relative; min-height:88vh;
        display:grid; grid-template-columns:1fr 1fr;
        align-items:center; overflow:hidden;
        border-radius:28px; margin:20px 0 70px;
    }
    .hero-bg {
        position:absolute; inset:0; z-index:0;
        background:linear-gradient(135deg,#1c0a14 0%,#3d1a28 40%,#6b2d45 80%,#a04060 100%);
    }
    .petal-deco { position:absolute; pointer-events:none; z-index:1; font-size:5rem; opacity:.07; animation:floatSlow 12s ease-in-out infinite; }
    .petal-deco:nth-child(2) { font-size:9rem; top:5%; right:5%; animation-delay:-3s; }
    .petal-deco:nth-child(3) { font-size:4rem; bottom:10%; left:8%; animation-delay:-6s; opacity:.06; }
    .petal-deco:nth-child(4) { font-size:7rem; top:55%; right:45%; animation-delay:-2s; opacity:.05; }
    @keyframes floatSlow { 0%,100%{transform:translateY(0) rotate(0deg)} 33%{transform:translateY(-22px) rotate(8deg)} 66%{transform:translateY(12px) rotate(-5deg)} }

    .hero-left { position:relative; z-index:5; padding:70px 60px 70px 70px; }
    .hero-eyebrow {
        display:inline-flex; align-items:center; gap:10px;
        background:rgba(255,255,255,.12); border:1px solid rgba(255,255,255,.2);
        color:rgba(255,255,255,.9); padding:7px 18px; border-radius:30px;
        font-size:.8rem; font-weight:600; letter-spacing:1.5px;
        text-transform:uppercase; margin-bottom:28px;
    }
    .hero-eyebrow span { width:7px; height:7px; border-radius:50%; background:#f7d6de; display:inline-block; animation:pulse 2s infinite; }
    @keyframes pulse { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.5;transform:scale(.7)} }
    .hero-title { font-family:'Playfair Display',serif; font-size:clamp(2.8rem,5vw,4.2rem); font-weight:900; color:white; line-height:1.1; margin-bottom:22px; letter-spacing:-1px; }
    .hero-title em { font-style:italic; color:var(--bloom-petal); text-shadow:0 0 60px rgba(247,214,222,.4); }
    .hero-sub { font-size:1.05rem; color:rgba(255,255,255,.75); line-height:1.8; max-width:440px; margin-bottom:40px; }
    .hero-actions { display:flex; gap:16px; align-items:center; flex-wrap:wrap; }
    .btn-hero-primary {
        display:inline-flex; align-items:center; gap:10px;
        background:white; color:var(--bloom-rose);
        padding:16px 34px; border-radius:50px; font-weight:700;
        font-size:1rem; text-decoration:none; transition:all .3s;
        box-shadow:0 8px 30px rgba(0,0,0,.25);
    }
    .btn-hero-primary:hover { transform:translateY(-3px); box-shadow:0 16px 40px rgba(0,0,0,.3); }
    .btn-hero-ghost {
        display:inline-flex; align-items:center; gap:8px;
        color:rgba(255,255,255,.85); border:1.5px solid rgba(255,255,255,.35);
        padding:15px 28px; border-radius:50px; font-weight:600;
        font-size:.95rem; text-decoration:none; transition:all .3s;
    }
    .btn-hero-ghost:hover { background:rgba(255,255,255,.12); color:white; border-color:rgba(255,255,255,.6); }
    .hero-trust { display:flex; gap:20px; margin-top:50px; flex-wrap:wrap; }
    .trust-pill {
        display:flex; align-items:center; gap:8px;
        background:rgba(255,255,255,.1); border:1px solid rgba(255,255,255,.15);
        color:rgba(255,255,255,.8); padding:8px 16px; border-radius:20px;
        font-size:.8rem; font-weight:500;
    }

    /* Hero right – image mosaic */
    .hero-right {
        position:relative; z-index:5;
        padding:50px 50px 50px 20px;
        display:grid; grid-template-columns:1fr 1fr;
        grid-template-rows:1fr 1fr; gap:14px; height:540px;
    }
    .hero-img-card {
        border-radius:20px; overflow:hidden; position:relative;
        box-shadow:0 12px 40px rgba(0,0,0,.35); transition:transform .4s;
    }
    .hero-img-card:hover { transform:scale(1.03); }
    .hero-img-card:nth-child(1) { grid-row:span 2; }
    .hero-img-card img { width:100%; height:100%; object-fit:cover; display:block; transition:transform .5s; }
    .hero-img-card:hover img { transform:scale(1.06); }
    .hero-img-label {
        position:absolute; bottom:14px; left:14px;
        background:rgba(0,0,0,.55); backdrop-filter:blur(8px);
        color:white; padding:6px 14px; border-radius:20px; font-size:.75rem; font-weight:600;
    }
    .hero-badge-float {
        position:absolute; top:-18px; right:30px; z-index:10;
        background:var(--bloom-petal); border-radius:50%;
        width:90px; height:90px; display:flex; flex-direction:column;
        align-items:center; justify-content:center; text-align:center;
        box-shadow:0 8px 25px rgba(201,82,106,.35);
        animation:spin3d 8s linear infinite;
    }
    @keyframes spin3d { 0%{transform:rotate(0deg)} 100%{transform:rotate(360deg)} }
    .hero-badge-float span { transform:rotate(0deg); display:block; }
    .hero-badge-float .big { font-size:1.3rem; font-weight:900; color:var(--bloom-rose); line-height:1; }
    .hero-badge-float .sm  { font-size:.55rem; font-weight:700; color:var(--bloom-rose); line-height:1.3; }

    /* Marquee */
    .marquee-strip { background:var(--bloom-rose); color:white; padding:14px 0; overflow:hidden; margin-bottom:70px; border-radius:14px; }
    .marquee-inner { display:flex; gap:0; width:max-content; animation:marquee 25s linear infinite; }
    @keyframes marquee { 0%{transform:translateX(0)} 100%{transform:translateX(-50%)} }
    .marquee-item { white-space:nowrap; padding:0 35px; font-size:.88rem; font-weight:600; letter-spacing:.5px; display:flex; align-items:center; gap:10px; }
    .marquee-dot { width:5px; height:5px; border-radius:50%; background:rgba(255,255,255,.5); }

    /* Sections */
    .section-eyebrow { display:inline-flex; align-items:center; gap:8px; background:var(--bloom-petal); color:var(--bloom-rose); padding:6px 16px; border-radius:20px; font-size:.78rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; margin-bottom:14px; }
    .section-heading { font-family:'Playfair Display',serif; font-size:clamp(2rem,4vw,2.8rem); font-weight:800; color:var(--bloom-dark); line-height:1.15; margin-bottom:10px; }
    .section-heading em { font-style:italic; color:var(--bloom-rose); }
    .section-sub { color:var(--bloom-muted); font-size:1rem; margin-bottom:45px; max-width:480px; }

    /* Category grid */
    .cat-scroll { display:grid; grid-template-columns:repeat(auto-fill,minmax(175px,1fr)); gap:18px; margin-bottom:70px; }
    .cat-card {
        background:white; border-radius:20px; padding:32px 20px;
        text-align:center; text-decoration:none; color:var(--bloom-dark);
        box-shadow:0 2px 14px rgba(0,0,0,.06); transition:all .35s;
        border:2px solid transparent; position:relative; overflow:hidden;
    }
    .cat-card::before { content:''; position:absolute; inset:0; background:linear-gradient(135deg,var(--bloom-rose),var(--bloom-mauve)); opacity:0; transition:opacity .35s; }
    .cat-card:hover { transform:translateY(-8px); box-shadow:0 14px 35px rgba(201,82,106,.2); border-color:var(--bloom-rose); }
    .cat-card:hover * { color:white !important; position:relative; z-index:1; }
    .cat-card:hover::before { opacity:1; }
    .cat-card * { position:relative; z-index:1; }
    .cat-emoji { font-size:3rem; margin-bottom:14px; display:block; transition:transform .35s; }
    .cat-card:hover .cat-emoji { transform:scale(1.2) rotate(-5deg); }
    .cat-card h3 { font-size:1rem; font-weight:700; margin-bottom:6px; }
    .cat-card p  { font-size:.78rem; color:var(--bloom-muted); line-height:1.5; }
    .cat-count { display:inline-block; background:var(--bloom-petal); color:var(--bloom-rose); padding:3px 10px; border-radius:10px; font-size:.72rem; font-weight:700; margin-top:8px; }

    /* Product cards */
    .products-section { margin-bottom:80px; }
    .products-header { display:flex; align-items:flex-end; justify-content:space-between; margin-bottom:40px; flex-wrap:wrap; gap:20px; }
    .view-all-link { display:inline-flex; align-items:center; gap:8px; color:var(--bloom-rose); font-weight:700; text-decoration:none; font-size:.9rem; transition:gap .3s; }
    .view-all-link:hover { gap:14px; }
    .products-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(265px,1fr)); gap:24px; }
    .pcard { background:white; border-radius:22px; overflow:hidden; box-shadow:0 3px 16px rgba(0,0,0,.07); transition:all .35s; position:relative; }
    .pcard:hover { transform:translateY(-10px); box-shadow:0 18px 45px rgba(0,0,0,.12); }
    .pcard-img-wrap { position:relative; overflow:hidden; height:240px; background:#f9f0f4; }
    .pcard-img-wrap img { width:100%; height:100%; object-fit:cover; transition:transform .5s; }
    .pcard:hover .pcard-img-wrap img { transform:scale(1.08); }
    .pcard-badge { position:absolute; top:14px; left:14px; background:var(--bloom-rose); color:white; padding:5px 13px; border-radius:20px; font-size:.72rem; font-weight:700; }
    .pcard-wishlist { position:absolute; top:14px; right:14px; width:38px; height:38px; border-radius:50%; background:white; border:none; cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:1.1rem; box-shadow:0 3px 12px rgba(0,0,0,.12); transition:all .3s; }
    .pcard-wishlist:hover { background:var(--bloom-rose); transform:scale(1.1); }
    .pcard-quick-add { position:absolute; bottom:-60px; left:14px; right:14px; background:var(--bloom-dark); color:white; border:none; border-radius:12px; padding:13px; font-family:'DM Sans',sans-serif; font-weight:700; font-size:.9rem; cursor:pointer; transition:all .35s; display:flex; align-items:center; justify-content:center; gap:8px; }
    .pcard:hover .pcard-quick-add { bottom:14px; }
    .pcard-quick-add:hover { background:var(--bloom-rose); }
    .pcard-body { padding:22px; }
    .pcard-cat  { font-size:.75rem; color:var(--bloom-rose); font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px; }
    .pcard-name { font-family:'Playfair Display',serif; font-size:1.15rem; font-weight:700; color:var(--bloom-dark); margin-bottom:8px; line-height:1.3; }
    .pcard-desc { font-size:.83rem; color:var(--bloom-muted); line-height:1.6; margin-bottom:16px; }
    .pcard-footer { display:flex; align-items:center; justify-content:space-between; }
    .pcard-price  { font-size:1.4rem; font-weight:800; color:var(--bloom-rose); font-family:'Playfair Display',serif; }
    .pcard-stock  { font-size:.75rem; color:var(--bloom-green); font-weight:600; background:#e8f5ee; padding:4px 10px; border-radius:10px; }
    .pcard-stock.low { color:#e67e22; background:#fef5e6; }
    .pcard-stock.out { color:#e74c3c; background:#fde8e8; }

    /* Promo Banner */
    .promo-banner { border-radius:24px; overflow:hidden; margin-bottom:80px; background:linear-gradient(135deg,#1c0a14 0%,#6b2d45 50%,#c9526a 100%); display:grid; grid-template-columns:1fr 1fr; align-items:center; min-height:380px; position:relative; }
    .promo-banner::before { content:'🌹'; font-size:22rem; position:absolute; right:-2%; top:-30%; opacity:.07; line-height:1; pointer-events:none; }
    .promo-left { padding:60px 50px 60px 60px; position:relative; z-index:2; }
    .promo-tag { display:inline-block; background:rgba(247,214,222,.25); color:var(--bloom-petal); padding:6px 16px; border-radius:20px; font-size:.78rem; font-weight:700; text-transform:uppercase; letter-spacing:1.5px; margin-bottom:20px; }
    .promo-title { font-family:'Playfair Display',serif; font-size:clamp(1.8rem,3vw,2.6rem); font-weight:900; color:white; line-height:1.15; margin-bottom:16px; }
    .promo-title em { color:var(--bloom-petal); font-style:italic; }
    .promo-desc { color:rgba(255,255,255,.8); font-size:.95rem; line-height:1.8; margin-bottom:30px; }
    .promo-right { padding:40px 50px; display:flex; gap:16px; flex-direction:column; position:relative; z-index:2; }
    .promo-feature { display:flex; align-items:center; gap:16px; background:rgba(255,255,255,.1); backdrop-filter:blur(8px); border:1px solid rgba(255,255,255,.15); border-radius:16px; padding:18px 22px; }
    .promo-feat-icon { font-size:2rem; flex-shrink:0; }
    .promo-feat-title { font-weight:700; color:white; font-size:.95rem; margin-bottom:3px; }
    .promo-feat-desc  { font-size:.8rem; color:rgba(255,255,255,.7); line-height:1.5; }

    /* Stats */
    .stats-band { display:grid; grid-template-columns:repeat(4,1fr); gap:2px; background:var(--bloom-rose); border-radius:20px; overflow:hidden; margin-bottom:80px; }
    .stat-block { background:white; padding:40px 20px; text-align:center; transition:background .3s; }
    .stat-block:hover { background:var(--bloom-petal); }
    .stat-block .snum { font-family:'Playfair Display',serif; font-size:3rem; font-weight:900; color:var(--bloom-rose); line-height:1; }
    .stat-block .slabel { font-size:.85rem; color:var(--bloom-muted); margin-top:8px; font-weight:500; }

    /* New Arrivals */
    .arrivals-section { margin-bottom:80px; }
    .arrivals-grid { display:grid; grid-template-columns:2fr 1fr 1fr; grid-template-rows:1fr 1fr; gap:18px; height:540px; }
    .arrival-card { border-radius:22px; overflow:hidden; position:relative; box-shadow:0 6px 25px rgba(0,0,0,.1); transition:all .4s; cursor:pointer; }
    .arrival-card:nth-child(1) { grid-row:span 2; }
    .arrival-card:hover { transform:scale(1.02); box-shadow:0 14px 40px rgba(0,0,0,.18); }
    .arrival-card img { width:100%; height:100%; object-fit:cover; display:block; transition:transform .5s; }
    .arrival-card:hover img { transform:scale(1.06); }
    .arrival-overlay { position:absolute; inset:0; background:linear-gradient(to top,rgba(28,20,16,.75) 0%,transparent 55%); }
    .arrival-info { position:absolute; bottom:20px; left:20px; right:20px; color:white; }
    .arrival-info .acat  { font-size:.72rem; font-weight:700; opacity:.8; text-transform:uppercase; letter-spacing:1px; margin-bottom:5px; }
    .arrival-info .aname { font-family:'Playfair Display',serif; font-size:1.1rem; font-weight:700; margin-bottom:10px; }
    .arrival-info .aprice { font-size:1rem; font-weight:800; color:var(--bloom-petal); }
    .arrival-info .ashop { display:inline-flex; align-items:center; gap:6px; background:white; color:var(--bloom-rose); padding:8px 16px; border-radius:20px; font-size:.78rem; font-weight:700; text-decoration:none; margin-top:10px; transition:all .3s; }
    .arrival-info .ashop:hover { background:var(--bloom-rose); color:white; }

    /* Reviews */
    .reviews-section { margin-bottom:80px; }
    .reviews-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:22px; }
    .review-card { background:white; border-radius:20px; padding:30px; box-shadow:0 3px 16px rgba(0,0,0,.06); transition:all .35s; position:relative; }
    .review-card::before { content:'"'; font-family:'Playfair Display',serif; font-size:5rem; color:var(--bloom-petal); line-height:.7; position:absolute; top:20px; left:22px; z-index:0; }
    .review-card:hover { transform:translateY(-6px); box-shadow:0 14px 35px rgba(0,0,0,.1); }
    .review-stars { color:#f39c12; font-size:1rem; margin-bottom:14px; position:relative; z-index:1; }
    .review-text  { color:#444; line-height:1.8; font-size:.9rem; margin-bottom:20px; position:relative; z-index:1; }
    .review-author { display:flex; align-items:center; gap:13px; position:relative; z-index:1; }
    .review-avatar { width:44px; height:44px; border-radius:50%; background:linear-gradient(135deg,var(--bloom-rose),var(--bloom-mauve)); display:flex; align-items:center; justify-content:center; color:white; font-weight:800; font-size:1rem; flex-shrink:0; }
    .review-name { font-weight:700; color:var(--bloom-dark); font-size:.9rem; }
    .review-date { font-size:.75rem; color:var(--bloom-muted); }

    /* Why section */
    .why-section { background:linear-gradient(135deg,#1c0a14 0%,#4a1a2e 100%); border-radius:28px; padding:70px 60px; margin-bottom:80px; position:relative; overflow:hidden; }
    .why-section::before { content:'🌷'; font-size:18rem; position:absolute; right:-3%;bottom:-10%;opacity:.05;pointer-events:none; }
    .why-top { display:flex; align-items:flex-start; justify-content:space-between; gap:40px; margin-bottom:55px; flex-wrap:wrap; }
    .why-heading { font-family:'Playfair Display',serif; font-size:clamp(1.8rem,3vw,2.5rem); font-weight:900; color:white; line-height:1.2; max-width:400px; }
    .why-heading em { color:var(--bloom-petal); font-style:italic; }
    .why-desc { color:rgba(255,255,255,.7); font-size:.95rem; line-height:1.85; max-width:420px; }
    .why-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:22px; }
    .why-card { background:rgba(255,255,255,.08); border:1px solid rgba(255,255,255,.12); border-radius:18px; padding:30px 22px; text-align:center; transition:all .35s; backdrop-filter:blur(4px); }
    .why-card:hover { background:rgba(255,255,255,.15); transform:translateY(-6px); }
    .why-card .wicon  { font-size:2.4rem; margin-bottom:14px; }
    .why-card h4      { font-size:.95rem; font-weight:700; color:white; margin-bottom:8px; }
    .why-card p       { font-size:.8rem; color:rgba(255,255,255,.65); line-height:1.65; }

    /* Newsletter */
    .newsletter { background:var(--bloom-petal); border-radius:24px; padding:65px 50px; text-align:center; margin-bottom:40px; position:relative; overflow:hidden; }
    .newsletter::before { content:'✉️'; font-size:14rem; position:absolute; right:2%;top:-20%;opacity:.08;pointer-events:none; }
    .nl-eyebrow { display:inline-block; background:var(--bloom-rose); color:white; padding:6px 16px; border-radius:20px; font-size:.78rem; font-weight:700; text-transform:uppercase; letter-spacing:1px; margin-bottom:16px; }
    .nl-title   { font-family:'Playfair Display',serif; font-size:clamp(1.8rem,3vw,2.4rem); font-weight:900; color:var(--bloom-dark); margin-bottom:12px; }
    .nl-sub     { color:var(--bloom-muted); font-size:.95rem; margin-bottom:35px; max-width:480px; margin-left:auto; margin-right:auto; }
    .nl-form    { display:flex; gap:12px; max-width:480px; margin:0 auto; justify-content:center; }
    .nl-input   { flex:1; padding:15px 22px; border:2px solid rgba(201,82,106,.25); border-radius:50px; font-size:.95rem; font-family:'DM Sans',sans-serif; background:white; color:var(--bloom-dark); transition:all .3s; outline:none; }
    .nl-input:focus { border-color:var(--bloom-rose); box-shadow:0 0 0 4px rgba(201,82,106,.12); }
    .nl-btn { padding:15px 30px; background:var(--bloom-rose); color:white; border:none; border-radius:50px; font-family:'DM Sans',sans-serif; font-weight:700; font-size:.9rem; cursor:pointer; transition:all .3s; white-space:nowrap; }
    .nl-btn:hover { background:#b04460; transform:translateY(-2px); box-shadow:0 8px 25px rgba(201,82,106,.35); }
    .nl-note { font-size:.75rem; color:var(--bloom-muted); margin-top:14px; }

    /* Responsive */
    @media(max-width:1024px) {
        .hero { grid-template-columns:1fr; min-height:auto; }
        .hero-right { display:none; }
        .hero-left { padding:60px 40px; }
        .arrivals-grid { grid-template-columns:1fr 1fr; grid-template-rows:auto; height:auto; }
        .arrivals-grid .arrival-card:nth-child(1) { grid-row:auto; height:280px; }
        .arrivals-grid .arrival-card { height:200px; }
        .why-grid { grid-template-columns:repeat(2,1fr); }
        .stats-band { grid-template-columns:repeat(2,1fr); }
        .reviews-grid { grid-template-columns:1fr; }
        .promo-banner { grid-template-columns:1fr; }
        .promo-right { display:none; }
    }
    @media(max-width:700px) {
        .hero-left { padding:45px 25px; }
        .hero-title { font-size:2.4rem; }
        .why-section { padding:45px 25px; }
        .why-grid { grid-template-columns:1fr 1fr; }
        .nl-form { flex-direction:column; }
        .promo-left { padding:40px 30px; }
        .arrivals-grid { grid-template-columns:1fr; }
        .arrivals-grid .arrival-card { height:220px; }
    }
    </style>
</head>
<body>

<?php include 'header.php'; ?>

<main>
<div class="container">

<!-- HERO -->
<section class="hero">
    <div class="hero-bg"></div>
    <span class="petal-deco">🌸</span>
    <span class="petal-deco">🌹</span>
    <span class="petal-deco">🌷</span>
    <span class="petal-deco">💐</span>

    <div class="hero-left">
        <div class="hero-eyebrow">
            <span></span> Fresh Daily · Same-Day Delivery Available
        </div>
        <h1 class="hero-title">
            Flowers That<br>
            Speak <em>Louder</em><br>
            Than Words
        </h1>
        <p class="hero-sub">
            Hand-picked blooms, expert arrangements, and heartfelt delivery — because every moment deserves something beautiful.
        </p>
        <div class="hero-actions">
            <a href="products.php" class="btn-hero-primary">🌸 Shop Collection</a>
            <a href="guide.php" class="btn-hero-ghost">🌿 Care Guide →</a>
        </div>
        <div class="hero-trust">
            <div class="trust-pill">✅ 7-Day Freshness</div>
            <div class="trust-pill">🚚 Fast Delivery</div>
            <div class="trust-pill">💳 GCash &amp; COD</div>
        </div>
    </div>

    <div class="hero-right">
        <div class="hero-badge-float">
            <span class="big">4.9★</span>
            <span class="sm">Customer<br>Rating</span>
        </div>
        <div class="hero-img-card">
            <img src="images/pinkrose.webp" alt="Red Roses"
                 onerror="this.parentElement.style.background='linear-gradient(135deg,#c9526a,#8a3050)';this.style.display='none'">
            <div class="hero-img-label">🌹 Premium Roses</div>
        </div>
        <div class="hero-img-card">
            <img src="images/rose.webp" alt="Bouquet"
                 onerror="this.parentElement.style.background='linear-gradient(135deg,#8a609b,#5a3070)';this.style.display='none'">
            <div class="hero-img-label">💐 Bouquets</div>
        </div>
        <div class="hero-img-card">
            <img src="images/tulip.webp" alt="Tulips"
                 onerror="this.parentElement.style.background='linear-gradient(135deg,#dc8978,#b05040)';this.style.display='none'">
            <div class="hero-img-label">🌷 Tulips</div>
        </div>
    </div>
</section>

<!-- MARQUEE -->
<div class="marquee-strip">
    <div class="marquee-inner">
        <?php
        $marquee_items = [
            '🌸 Fresh Cut Daily','🚚 Same-Day Delivery','💳 GCash &amp; COD',
            '✅ 7-Day Freshness Guarantee','🎁 Custom Gift Sets','🌹 Premium Roses',
            '♻️ Eco Packaging','⭐ 4.9★ Rated','🌿 Sustainably Sourced',
            '💐 Seasonal Bouquets','🌺 Exotic Orchids','🌷 Fresh Tulips',
        ];
        $all = array_merge($marquee_items, $marquee_items);
        foreach ($all as $item) {
            echo "<span class='marquee-item'>$item <span class='marquee-dot'></span></span>";
        }
        ?>
    </div>
</div>

<!-- CATEGORIES -->
<section style="margin-bottom:70px;">
    <div>
        <div class="section-eyebrow">🗂️ Browse by Type</div>
        <h2 class="section-heading">Shop by <em>Category</em></h2>
        <p class="section-sub">Find exactly what you're looking for — from timeless roses to exotic arrangements.</p>
    </div>
    <div class="cat-scroll">
        <?php if (empty($categories)): ?>
            <?php
            $demo = [['Roses','Classic romantic roses','🌹',6],['Tulips','Elegant & colorful','🌷',4],['Orchids','Exotic & refined','🌸',3],['Bouquets','Pre-arranged beauty','💐',8],['Gift Sets','Flowers + surprises','🎁',5]];
            foreach ($demo as [$n,$d,$e,$c]): ?>
            <a href="products.php" class="cat-card">
                <span class="cat-emoji"><?php echo $e; ?></span>
                <h3><?php echo $n; ?></h3>
                <p><?php echo $d; ?></p>
                <span class="cat-count"><?php echo $c; ?> items</span>
            </a>
            <?php endforeach;
        else:
            foreach ($categories as $cat):
                $emoji = $cat_emojis[$cat['name']] ?? '🌺';
        ?>
        <a href="products.php?category=<?php echo $cat['id']; ?>" class="cat-card">
            <?php if (!empty($cat['image'])): ?>
            <img src="images/<?php echo htmlspecialchars($cat['image']); ?>"
                 style="width:60px;height:60px;border-radius:50%;object-fit:cover;margin-bottom:12px;display:inline-block;"
                 onerror="this.style.display='none'">
            <?php else: ?>
            <span class="cat-emoji"><?php echo $emoji; ?></span>
            <?php endif; ?>
            <h3><?php echo htmlspecialchars($cat['name']); ?></h3>
            <p><?php echo htmlspecialchars(substr($cat['description'] ?? 'Beautiful flowers', 0, 55)); ?></p>
            <?php if (($cat['product_count'] ?? 0) > 0): ?>
            <span class="cat-count"><?php echo $cat['product_count']; ?> items</span>
            <?php endif; ?>
        </a>
        <?php endforeach; endif; ?>
    </div>
</section>

<!-- FEATURED PRODUCTS -->
<section class="products-section">
    <div class="products-header">
        <div>
            <div class="section-eyebrow">⭐ Handpicked for You</div>
            <h2 class="section-heading" style="margin-bottom:0;">Featured <em>Blooms</em></h2>
        </div>
        <a href="products.php" class="view-all-link">View all products →</a>
    </div>

    <div class="products-grid">
        <?php if (empty($featured)): ?>
            <?php
            $demo_p = [
                ['Red Rose Bouquet','Classic dozen red roses','299.00','Roses',50,'🌹'],
                ['Pink Rose Arrangement','Delicate pink roses in vase','349.00','Roses',30,'🌹'],
                ['Mixed Tulips','Colorful tulip arrangement','249.00','Tulips',40,'🌷'],
                ['White Orchid','Elegant white orchid plant','499.00','Orchids',20,'🌸'],
                ['Spring Bouquet','Fresh spring flower mix','399.00','Bouquets',35,'💐'],
                ['Romance Gift Set','Roses with chocolates','599.00','Gift Sets',25,'🎁'],
                ['Sunflower Bunch','Bright cheerful sunflowers','229.00','Bouquets',45,'🌻'],
                ['Lily Arrangement','Pure white lilies','449.00','Orchids',18,'🌺'],
            ];
            foreach ($demo_p as [$n,$d,$p,$c,$s,$e]): ?>
            <div class="pcard">
                <div class="pcard-img-wrap">
                    <div style="width:100%;height:100%;background:linear-gradient(135deg,#f9f0f4,#f7d6de);display:flex;align-items:center;justify-content:center;font-size:5rem;"><?php echo $e; ?></div>
                    <span class="pcard-badge">⭐ Featured</span>
                    <button class="pcard-wishlist" title="Wishlist" onclick="toggleWishlist(this)">🤍</button>
                    <button class="pcard-quick-add" onclick="addToCart(0)">🛒 Quick Add</button>
                </div>
                <div class="pcard-body">
                    <div class="pcard-cat"><?php echo $c; ?></div>
                    <div class="pcard-name"><?php echo $n; ?></div>
                    <div class="pcard-desc"><?php echo $d; ?></div>
                    <div class="pcard-footer">
                        <span class="pcard-price">₱<?php echo $p; ?></span>
                        <span class="pcard-stock"><?php echo $s; ?> in stock</span>
                    </div>
                </div>
            </div>
            <?php endforeach;
        else:
            foreach ($featured as $p):
                $stock_class = $p['stock'] == 0 ? 'out' : ($p['stock'] < 10 ? 'low' : '');
                $stock_label = $p['stock'] == 0 ? 'Out of stock' : ($p['stock'] < 10 ? $p['stock'].' left' : 'In stock');
        ?>
        <div class="pcard">
            <div class="pcard-img-wrap">
                <img src="images/<?php echo htmlspecialchars($p['image'] ?? ''); ?>"
                     alt="<?php echo htmlspecialchars($p['name']); ?>"
                     onerror="this.style.display='none';this.parentElement.innerHTML+='<div style=\'display:flex;align-items:center;justify-content:center;width:100%;height:100%;font-size:5rem;background:linear-gradient(135deg,#f9f0f4,#f7d6de);position:absolute;inset:0;\'>🌸</div>'">
                <span class="pcard-badge">⭐ Featured</span>
                <button class="pcard-wishlist" title="Wishlist" onclick="toggleWishlist(this)">🤍</button>
                <?php if ($p['stock'] > 0): ?>
                <button class="pcard-quick-add" onclick="addToCart(<?php echo (int)$p['id']; ?>)">🛒 Quick Add</button>
                <?php endif; ?>
            </div>
            <div class="pcard-body">
                <div class="pcard-cat"><?php echo htmlspecialchars($p['category_name'] ?? 'Flowers'); ?></div>
                <div class="pcard-name"><?php echo htmlspecialchars($p['name']); ?></div>
                <div class="pcard-desc"><?php echo htmlspecialchars($p['description'] ?? ''); ?></div>
                <div class="pcard-footer">
                    <span class="pcard-price">₱<?php echo number_format($p['price'],2); ?></span>
                    <span class="pcard-stock <?php echo $stock_class; ?>"><?php echo $stock_label; ?></span>
                </div>
            </div>
        </div>
        <?php endforeach; endif; ?>
    </div>
</section>

<!-- PROMO BANNER -->
<div class="promo-banner">
    <div class="promo-left">
        <div class="promo-tag">🎁 Special Offers</div>
        <h2 class="promo-title">
            Express Love with<br>
            Our <em>Custom Gift</em><br>
            Arrangements
        </h2>
        <p class="promo-desc">
            Personalized bouquets, gift sets with chocolates, and bespoke arrangements created just for your moment.
        </p>
        <div style="display:flex;gap:14px;flex-wrap:wrap;">
            <a href="products.php" class="btn-hero-primary">Shop Gift Sets</a>
            <a href="contact.php" class="btn-hero-ghost">Custom Order →</a>
        </div>
    </div>
    <div class="promo-right">
        <div class="promo-feature">
            <span class="promo-feat-icon">🚚</span>
            <div>
                <div class="promo-feat-title">Same-Day Delivery</div>
                <div class="promo-feat-desc">Order before 2 PM for delivery today in select areas.</div>
            </div>
        </div>
        <div class="promo-feature">
            <span class="promo-feat-icon">✅</span>
            <div>
                <div class="promo-feat-title">7-Day Freshness</div>
                <div class="promo-feat-desc">Every bloom guaranteed fresh or we'll replace it free.</div>
            </div>
        </div>
        <div class="promo-feature">
            <span class="promo-feat-icon">🎨</span>
            <div>
                <div class="promo-feat-title">Custom Arrangements</div>
                <div class="promo-feat-desc">Tell us your vision and our florists will bring it to life.</div>
            </div>
        </div>
    </div>
</div>

<!-- STATS BAND -->
<div class="stats-band">
    <div class="stat-block">
        <div class="snum" data-target="<?php echo max($total_customers,5000); ?>"><?php echo number_format(max($total_customers,5000)); ?>+</div>
        <div class="slabel">Happy Customers</div>
    </div>
    <div class="stat-block">
        <div class="snum" data-target="<?php echo max($total_delivered,12000); ?>"><?php echo number_format(max($total_delivered,12000)); ?>+</div>
        <div class="slabel">Bouquets Delivered</div>
    </div>
    <div class="stat-block">
        <div class="snum" data-target="<?php echo max($total_products,200); ?>"><?php echo number_format(max($total_products,200)); ?>+</div>
        <div class="slabel">Flower Varieties</div>
    </div>
    <div class="stat-block">
        <div class="snum">4.9★</div>
        <div class="slabel">Average Rating</div>
    </div>
</div>

<!-- NEW ARRIVALS -->
<section class="arrivals-section">
    <div style="display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:35px;flex-wrap:wrap;gap:15px;">
        <div>
            <div class="section-eyebrow">🆕 Just Arrived</div>
            <h2 class="section-heading" style="margin-bottom:0;">New <em>Arrivals</em></h2>
        </div>
        <a href="products.php" class="view-all-link">See all new →</a>
    </div>
    <div class="arrivals-grid">
        <?php
        $arrival_fallbacks = [
            ['🌹','Red Roses','Roses','299.00'],
            ['🌷','Spring Tulips','Tulips','249.00'],
            ['🌸','Pink Orchids','Orchids','499.00'],
            ['💐','Mixed Bouquet','Bouquets','399.00'],
        ];
        $gradient_colors = [
            '#c9526a,#6b2d45',
            '#8a609b,#4a2060',
            '#dc8978,#9a4030',
            '#3d7a55,#1a4030',
        ];
        for ($i = 0; $i < 4; $i++):
            $item = $new_arrivals[$i] ?? null;
            $fb   = $arrival_fallbacks[$i];
        ?>
        <div class="arrival-card" onclick="window.location='products.php<?php echo $item ? '?category='.(int)($item['category_id']??0) : ''; ?>'">
            <?php if ($item && !empty($item['image'])): ?>
            <img src="images/<?php echo htmlspecialchars($item['image']); ?>"
                 alt="<?php echo htmlspecialchars($item['name']); ?>"
                 onerror="this.style.display='none';this.parentElement.style.background='linear-gradient(135deg,<?php echo $gradient_colors[$i]; ?>)'">
            <?php else: ?>
            <div style="width:100%;height:100%;background:linear-gradient(135deg,<?php echo $gradient_colors[$i]; ?>);display:flex;align-items:center;justify-content:center;font-size:<?php echo $i===0?7:5; ?>rem;">
                <?php echo $fb[0]; ?>
            </div>
            <?php endif; ?>
            <div class="arrival-overlay"></div>
            <div class="arrival-info">
                <div class="acat"><?php echo htmlspecialchars($item['category_name'] ?? $fb[2]); ?></div>
                <div class="aname"><?php echo htmlspecialchars($item['name'] ?? $fb[1]); ?></div>
                <div class="aprice">₱<?php echo number_format($item['price'] ?? $fb[3],2); ?></div>
                <a href="products.php" class="ashop">Shop Now →</a>
            </div>
        </div>
        <?php endfor; ?>
    </div>
</section>

<!-- WHY CHOOSE US -->
<section class="why-section">
    <div class="why-top">
        <h2 class="why-heading">Why Thousands Choose <em>Bloom Shop</em></h2>
        <p class="why-desc">From sourcing to delivery, every step is taken with care so your flowers arrive fresh, beautiful, and on time — every single time.</p>
    </div>
    <div class="why-grid">
        <div class="why-card"><div class="wicon">🌿</div><h4>Farm-Fresh Quality</h4><p>We source directly from local and certified international growers for peak freshness.</p></div>
        <div class="why-card"><div class="wicon">🚚</div><h4>Reliable Delivery</h4><p>Same-day and scheduled delivery options. Your blooms arrive when you need them.</p></div>
        <div class="why-card"><div class="wicon">🎨</div><h4>Expert Florists</h4><p>50+ years of combined experience crafting arrangements that tell your story.</p></div>
        <div class="why-card"><div class="wicon">🔒</div><h4>Safe Payments</h4><p>GCash and Cash on Delivery with full purchase protection on every order.</p></div>
    </div>
</section>

<!-- TESTIMONIALS -->
<section class="reviews-section">
    <div style="text-align:center;margin-bottom:45px;">
        <div class="section-eyebrow">💬 Customer Love</div>
        <h2 class="section-heading">What Our <em>Customers</em> Say</h2>
    </div>
    <div class="reviews-grid">
        <div class="review-card">
            <div class="review-stars">★★★★★</div>
            <p class="review-text">Absolutely stunning roses! Arrived perfectly wrapped and stayed fresh for over 2 weeks. My wife was in tears — the good kind! Will definitely order again.</p>
            <div class="review-author"><div class="review-avatar">M</div><div><div class="review-name">Miguel R.</div><div class="review-date">Valentine's Day order ❤️</div></div></div>
        </div>
        <div class="review-card">
            <div class="review-stars">★★★★★</div>
            <p class="review-text">Ordered a custom bouquet for my mom's birthday and the florists absolutely nailed it. Beautiful, fragrant, and delivered right on time. 10/10!</p>
            <div class="review-author"><div class="review-avatar">A</div><div><div class="review-name">Ana Santos</div><div class="review-date">Birthday bouquet 🎂</div></div></div>
        </div>
        <div class="review-card">
            <div class="review-stars">★★★★★</div>
            <p class="review-text">I've ordered from Bloom Shop 5 times now. Consistent quality, fast delivery, and the GCash checkout is super convenient. Highly recommended!</p>
            <div class="review-author"><div class="review-avatar">J</div><div><div class="review-name">James L.</div><div class="review-date">Repeat customer ⭐</div></div></div>
        </div>
    </div>
</section>

<!-- NEWSLETTER -->
<section class="newsletter">
    <div class="nl-eyebrow">✉️ Stay in Bloom</div>
    <h2 class="nl-title">Get Fresh Deals in Your Inbox</h2>
    <p class="nl-sub">Subscribe for exclusive offers, seasonal arrangements, and flower care tips delivered weekly.</p>
    <form class="nl-form" onsubmit="subscribeNewsletter(event)">
        <input type="email" class="nl-input" placeholder="your@email.com" required id="nl-email">
        <button type="submit" class="nl-btn">Subscribe 🌸</button>
    </form>
    <p class="nl-note">No spam, ever. Unsubscribe anytime. 💌</p>
</section>

</div><!-- end .container -->
</main>

<?php include 'footer.php'; ?>

<script>
function toggleWishlist(btn) {
    btn.textContent = btn.textContent === '🤍' ? '❤️' : '🤍';
    showToast(btn.textContent === '❤️' ? '❤️ Added to wishlist!' : '💔 Removed from wishlist');
}

function subscribeNewsletter(e) {
    e.preventDefault();
    const email = document.getElementById('nl-email').value;
    showToast('🌸 Subscribed! Welcome, ' + email.split('@')[0] + '!');
    document.getElementById('nl-email').value = '';
}

// Scroll reveal
const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.style.opacity = '1';
            entry.target.style.transform = 'translateY(0)';
        }
    });
}, { threshold: 0.1 });

document.querySelectorAll('.pcard, .cat-card, .review-card, .why-card, .stat-block, .arrival-card').forEach(el => {
    el.style.opacity = '0';
    el.style.transform = 'translateY(30px)';
    el.style.transition = 'opacity 0.6s ease, transform 0.6s ease';
    observer.observe(el);
});

// Counter animation
function animateCounter(el, target) {
    let start = 0;
    const step = target / (2000 / 16);
    const timer = setInterval(() => {
        start += step;
        if (start >= target) { start = target; clearInterval(timer); }
        el.textContent = Math.floor(start).toLocaleString() + '+';
    }, 16);
}

const statsObs = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            const el = entry.target.querySelector('.snum');
            if (!el || el.dataset.animated || el.textContent.includes('★')) return;
            el.dataset.animated = '1';
            const target = parseInt(el.dataset.target || el.textContent.replace(/[^0-9]/g,''));
            if (target) animateCounter(el, target);
            statsObs.unobserve(entry.target);
        }
    });
}, { threshold: 0.5 });
document.querySelectorAll('.stat-block').forEach(b => statsObs.observe(b));
</script>
</body>
</html>