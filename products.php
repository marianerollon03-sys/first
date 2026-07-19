<?php
require_once 'config.php';

$conn = getDBConnection();

// ── Filters ──
$search          = trim($_GET['search']     ?? '');
$category_id     = intval($_GET['category'] ?? 0);
$sort            = $_GET['sort']            ?? 'newest';
$min_price       = floatval($_GET['min_price'] ?? 0);
$max_price       = floatval($_GET['max_price'] ?? 99999);
$sub_type_filter = trim($_GET['sub_type']   ?? '');

$cats = $conn->query("SELECT * FROM categories ORDER BY name")->fetch_all(MYSQLI_ASSOC);

$col_check    = $conn->query("SHOW COLUMNS FROM products LIKE 'product_type'");
$has_type_col = $col_check && $col_check->num_rows > 0;
$type_select  = $has_type_col ? "COALESCE(p.product_type,'Individual') as product_type" : "'Individual' as product_type";

// ── Product query ──
$where  = ["p.stock > 0"];
$params = [];
$types  = "";
if ($search !== '') { $where[] = "(p.name LIKE ? OR p.description LIKE ?)"; $like = "%$search%"; $params[] = $like; $params[] = $like; $types .= "ss"; }
if ($category_id > 0) { $where[] = "p.category_id = ?"; $params[] = $category_id; $types .= "i"; }
if ($min_price > 0)   { $where[] = "p.price >= ?"; $params[] = $min_price; $types .= "d"; }
if ($max_price < 99999){ $where[] = "p.price <= ?"; $params[] = $max_price; $types .= "d"; }
if ($sub_type_filter !== '') { $where[] = "p.product_type = ?"; $params[] = $sub_type_filter; $types .= "s"; }

$order_map = ['newest'=>'p.created_at DESC','price_asc'=>'p.price ASC','price_desc'=>'p.price DESC','name'=>'p.name ASC','featured'=>'p.featured DESC, p.created_at DESC'];
$order_by  = $order_map[$sort] ?? 'p.created_at DESC';

$sql  = "SELECT p.*, c.name as category_name, c.id as cat_id, {$type_select} FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE ".implode(' AND ',$where)." ORDER BY c.name ASC, $order_by";
$stmt = $conn->prepare($sql);
if (!empty($params)) $stmt->bind_param($types, ...$params);
$stmt->execute();
$all_products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Group ──
$grouped = []; $all_sub_types = [];
foreach ($all_products as $p) {
    $cid=$p['cat_id']??0; $cname=$p['category_name']??'Uncategorized'; $ptype=$p['product_type']??'Individual';
    if(!isset($grouped[$cid])) $grouped[$cid]=['name'=>$cname,'id'=>$cid,'types'=>[]];
    if(!isset($grouped[$cid]['types'][$ptype])) $grouped[$cid]['types'][$ptype]=[];
    $grouped[$cid]['types'][$ptype][]=$p;
    $all_sub_types[$ptype]=true;
}

$rel_sql = "SELECT p.*, c.name as category_name, c.id as cat_id, {$type_select} FROM products p LEFT JOIN categories c ON p.category_id = c.id WHERE p.stock > 0 ORDER BY p.featured DESC, p.created_at DESC";
$rel_res=$conn->query($rel_sql); $rel_rows=$rel_res?$rel_res->fetch_all(MYSQLI_ASSOC):[];
$related_by_cat=[];
foreach($rel_rows as $r){$cid=$r['cat_id']??0;if(!isset($related_by_cat[$cid]))$related_by_cat[$cid]=[];$related_by_cat[$cid][]=$r;}

$type_order=['Bouquet','Gift Set','Arrangement','Basket','Individual'];
$type_icons=['Bouquet'=>'💐','Gift Set'=>'🎁','Arrangement'=>'🏺','Basket'=>'🧺','Individual'=>'🌸'];
$type_descs=['Bouquet'=>'Hand-tied bundles, wrapped and ready to gift','Gift Set'=>'Curated boxes with flowers & extras','Arrangement'=>'Artfully arranged in vases or foam','Basket'=>'Charming flower-filled baskets','Individual'=>'Single stems & loose flowers'];

foreach($grouped as &$cat){
    $sorted=[];
    foreach($type_order as $t){if(isset($cat['types'][$t]))$sorted[$t]=$cat['types'][$t];}
    foreach($cat['types'] as $t=>$prods){if(!isset($sorted[$t]))$sorted[$t]=$prods;}
    $cat['types']=$sorted;
}
unset($cat);

$total_count=count($all_products);

// ── JS product map (with variation templates) ──
$js_products=[];
foreach($rel_rows as $r){
    $cid=$r['cat_id']??0;
    $related=array_values(array_filter($related_by_cat[$cid]??[],fn($x)=>$x['id']!=$r['id']));
    $related=array_slice($related,0,18);

    // Generate dynamic variations based on product type
    $ptype = $r['product_type'] ?? 'Individual';
    $base_price = (float)$r['price'];

    // Size variations
    $sizes = [];
    if (in_array($ptype, ['Bouquet', 'Arrangement', 'Gift Set'])) {
        $sizes = [
            ['label'=>'Small',  'modifier'=>0,           'stems'=>6,  'desc'=>'Perfect for a sweet gesture'],
            ['label'=>'Medium', 'modifier'=>$base_price*0.4, 'stems'=>12, 'desc'=>'Our most popular size'],
            ['label'=>'Large',  'modifier'=>$base_price*0.8, 'stems'=>18, 'desc'=>'Make a grand impression'],
            ['label'=>'XL',     'modifier'=>$base_price*1.4, 'stems'=>24, 'desc'=>'The ultimate statement piece'],
        ];
    } elseif ($ptype === 'Basket') {
        $sizes = [
            ['label'=>'Small',  'modifier'=>0,               'stems'=>8,  'desc'=>'Compact & charming'],
            ['label'=>'Medium', 'modifier'=>$base_price*0.5, 'stems'=>15, 'desc'=>'Beautifully full'],
            ['label'=>'Large',  'modifier'=>$base_price*1.0, 'stems'=>24, 'desc'=>'Luxurious & lavish'],
        ];
    } elseif ($ptype === 'Individual') {
        $sizes = [
            ['label'=>'1 stem',    'modifier'=>0,           'stems'=>1,  'desc'=>'Single perfect bloom'],
            ['label'=>'6 stems',   'modifier'=>$base_price*3.5,'stems'=>6,'desc'=>'Small bundle'],
            ['label'=>'12 stems',  'modifier'=>$base_price*8, 'stems'=>12,'desc'=>'Classic dozen'],
            ['label'=>'24 stems',  'modifier'=>$base_price*18,'stems'=>24,'desc'=>'Grand bouquet'],
        ];
    }

    // Color/variety options based on category name
    $cname_lower = strtolower($r['category_name'] ?? '');
    $colors = [];
    if (str_contains($cname_lower, 'rose') || str_contains(strtolower($r['name']), 'rose')) {
        $colors = [
            ['label'=>'Red',    'hex'=>'#e74c3c', 'meaning'=>'Love & passion',   'modifier'=>0],
            ['label'=>'Pink',   'hex'=>'#e91e8c', 'meaning'=>'Grace & admiration','modifier'=>0],
            ['label'=>'White',  'hex'=>'#f5f5f5', 'meaning'=>'Purity & new beginnings','modifier'=>0],
            ['label'=>'Yellow', 'hex'=>'#f1c40f', 'meaning'=>'Friendship & joy', 'modifier'=>50],
            ['label'=>'Purple', 'hex'=>'#9b59b6', 'meaning'=>'Enchantment',       'modifier'=>80],
            ['label'=>'Peach',  'hex'=>'#ffb347', 'meaning'=>'Sincerity & warmth','modifier'=>30],
        ];
    } elseif (str_contains($cname_lower, 'tulip') || str_contains(strtolower($r['name']), 'tulip')) {
        $colors = [
            ['label'=>'Red',    'hex'=>'#e74c3c', 'meaning'=>'True love',         'modifier'=>0],
            ['label'=>'Purple', 'hex'=>'#9b59b6', 'meaning'=>'Royalty',           'modifier'=>0],
            ['label'=>'Yellow', 'hex'=>'#f1c40f', 'meaning'=>'Sunshine',          'modifier'=>0],
            ['label'=>'Pink',   'hex'=>'#ff6b9d', 'meaning'=>'Happiness',         'modifier'=>0],
            ['label'=>'White',  'hex'=>'#ecf0f1', 'meaning'=>'Forgiveness',       'modifier'=>0],
        ];
    } elseif (str_contains($cname_lower, 'sunflower') || str_contains(strtolower($r['name']), 'sunflower')) {
        $colors = [
            ['label'=>'Classic Yellow','hex'=>'#f1c40f','meaning'=>'Happiness & loyalty','modifier'=>0],
            ['label'=>'Deep Orange',   'hex'=>'#e67e22','meaning'=>'Warmth & vitality',  'modifier'=>0],
            ['label'=>'Red Dwarf',     'hex'=>'#c0392b','meaning'=>'Bold & striking',    'modifier'=>100],
        ];
    } else {
        $colors = [
            ['label'=>'Classic',  'hex'=>'#e74c3c', 'meaning'=>'Timeless',     'modifier'=>0],
            ['label'=>'Pastel',   'hex'=>'#ffb3c6', 'meaning'=>'Soft & sweet', 'modifier'=>0],
            ['label'=>'Vibrant',  'hex'=>'#9b59b6', 'meaning'=>'Bold & bright','modifier'=>50],
            ['label'=>'Seasonal', 'hex'=>'#2ecc71', 'meaning'=>'Fresh picks',  'modifier'=>0],
        ];
    }

    // Add-ons
    $addons = [
        ['id'=>'ribbon',     'icon'=>'🎀', 'label'=>'Premium Ribbon',       'price'=>49],
        ['id'=>'card',       'icon'=>'💌', 'label'=>'Handwritten Card',      'price'=>69],
        ['id'=>'vase',       'icon'=>'🏺', 'label'=>'Glass Vase',            'price'=>249],
        ['id'=>'chocolates', 'icon'=>'🍫', 'label'=>'Ferrero Chocolates',    'price'=>199],
        ['id'=>'plushie',    'icon'=>'🧸', 'label'=>'Teddy Bear',            'price'=>349],
        ['id'=>'balloon',    'icon'=>'🎈', 'label'=>'Foil Balloon',          'price'=>129],
        ['id'=>'perfume',    'icon'=>'🌺', 'label'=>'Floral Perfume Sachet', 'price'=>89],
        ['id'=>'box',        'icon'=>'📦', 'label'=>'Premium Gift Box',      'price'=>149],
    ];

    $js_products[$r['id']]=[
        'id'          =>(int)$r['id'],
        'name'        =>$r['name'],
        'description' =>$r['description']??'',
        'price'       =>(float)$r['price'],
        'stock'       =>(int)$r['stock'],
        'image'       =>$r['image']??'',
        'featured'    =>(bool)$r['featured'],
        'category'    =>$r['category_name']??'',
        'cat_id'      =>(int)$cid,
        'type'        =>$r['product_type']??'Individual',
        'sizes'       =>$sizes,
        'colors'      =>$colors,
        'addons'      =>$addons,
        'related'     =>array_map(fn($x)=>['id'=>(int)$x['id'],'name'=>$x['name'],'price'=>(float)$x['price'],'image'=>$x['image']??'','type'=>$x['product_type']??'Individual','stock'=>(int)$x['stock']],$related),
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Products – Bloom Shop</title>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=DM+Sans:ital,wght@0,300;0,400;0,500;0,600;1,400&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css">
<style>
:root{--primary:#7b4f8e;--plum:#8a609b;--ink:#2d1f35;--gray:#7a6d80;--light:#fdf8fc;--mist:#f5f0f8;--border:rgba(138,96,155,0.15);--rose:#c8527a;--shadow-sm:0 2px 12px rgba(45,31,53,.07);--shadow-md:0 6px 28px rgba(45,31,53,.12);--shadow-lg:0 14px 48px rgba(45,31,53,.18);}
*,*::before,*::after{box-sizing:border-box;}
body{font-family:'DM Sans',sans-serif;background:var(--light);color:var(--ink);}

/* ── HERO ── */
.products-hero{background:linear-gradient(135deg,#2d1f35 0%,#8a609b 55%,#c8527a 100%);border-radius:24px;margin-bottom:36px;padding:56px 52px;color:white;display:flex;align-items:center;justify-content:space-between;gap:24px;position:relative;overflow:hidden;}
.products-hero::before{content:'';position:absolute;inset:0;pointer-events:none;background:radial-gradient(ellipse 60% 80% at 75% 50%,rgba(200,82,122,.25) 0%,transparent 70%),radial-gradient(circle at 10% 80%,rgba(138,96,155,.3) 0%,transparent 50%);}
.hero-text{position:relative;z-index:2;}
.hero-text h1{font-family:'Cormorant Garamond',serif;font-size:3rem;font-weight:700;line-height:1.1;margin-bottom:10px;}
.hero-text p{opacity:.8;font-size:1rem;max-width:420px;line-height:1.65;}
.hero-stats{display:flex;gap:32px;margin-top:28px;}
.hero-stat .n{font-family:'Cormorant Garamond',serif;font-size:2.2rem;font-weight:700;line-height:1;}
.hero-stat .l{font-size:.72rem;opacity:.65;text-transform:uppercase;letter-spacing:.1em;margin-top:2px;}
.hero-deco{position:relative;z-index:2;font-size:5.5rem;line-height:1.1;opacity:.6;flex-shrink:0;animation:sway 6s ease-in-out infinite;}
@keyframes sway{0%,100%{transform:rotate(-4deg) translateY(0)}50%{transform:rotate(4deg) translateY(-12px)}}

/* ── CATEGORY PILLS ── */
.cat-bar{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:32px;align-items:center;}
.cat-bar-label{font-size:.72rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:.1em;margin-right:4px;flex-shrink:0;}
.cat-pill{padding:8px 20px;border-radius:50px;border:2px solid var(--border);background:white;color:var(--gray);font-weight:600;font-size:.83rem;cursor:pointer;text-decoration:none;transition:all .22s;white-space:nowrap;}
.cat-pill:hover{border-color:var(--primary);color:var(--primary);background:#fde8f0;}
.cat-pill.active{background:linear-gradient(135deg,var(--primary),var(--plum));color:white;border-color:transparent;box-shadow:0 4px 14px rgba(200,82,122,.3);}

/* ── LAYOUT ── */
.products-layout{display:grid;grid-template-columns:248px 1fr;gap:26px;align-items:start;}
.filter-sidebar{background:white;border-radius:18px;padding:26px 24px;box-shadow:var(--shadow-sm);position:sticky;top:100px;border:1px solid var(--border);}
.filter-sidebar h3{font-family:'Cormorant Garamond',serif;font-size:1.2rem;color:var(--ink);margin-bottom:20px;}
.filter-section{margin-bottom:22px;padding-bottom:22px;border-bottom:1px solid var(--mist);}
.filter-section:last-child{border-bottom:none;margin-bottom:0;padding-bottom:0;}
.filter-section h4{font-size:.72rem;font-weight:700;color:var(--gray);text-transform:uppercase;letter-spacing:.1em;margin-bottom:11px;}
.filter-radio{display:flex;align-items:center;gap:9px;margin-bottom:8px;cursor:pointer;font-size:.88rem;color:var(--ink);}
.filter-radio input{accent-color:var(--primary);}
.filter-radio:hover{color:var(--primary);}
.subtype-check{display:flex;align-items:center;gap:9px;margin-bottom:9px;cursor:pointer;font-size:.88rem;color:var(--ink);}
.subtype-check input{accent-color:var(--primary);}
.price-row{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
.price-inp{width:100%;padding:9px 11px;border:2px solid var(--border);border-radius:9px;font-size:.84rem;font-family:'DM Sans',sans-serif;color:var(--ink);background:#fafafa;outline:none;transition:all .22s;}
.price-inp:focus{border-color:var(--primary);background:white;}
.apply-btn{width:100%;padding:12px;margin-top:14px;background:linear-gradient(135deg,var(--primary),var(--plum));color:white;border:none;border-radius:10px;font-size:.88rem;font-weight:700;font-family:'DM Sans',sans-serif;cursor:pointer;}
.apply-btn:hover{opacity:.9;transform:translateY(-1px);}
.clear-link{display:block;text-align:center;margin-top:9px;font-size:.8rem;color:var(--gray);text-decoration:none;}
.clear-link:hover{color:var(--primary);}

/* ── TOP BAR ── */
.products-bar{display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;flex-wrap:wrap;gap:12px;}
.products-count{font-size:.9rem;color:var(--gray);}
.products-count strong{color:var(--ink);}
.sort-select{padding:9px 14px;border:2px solid var(--border);border-radius:10px;font-size:.86rem;font-family:'DM Sans',sans-serif;color:var(--ink);background:white;outline:none;cursor:pointer;}
.mobile-filter-btn{display:none;padding:9px 18px;border:2px solid var(--border);background:white;border-radius:10px;color:var(--plum);font-weight:600;font-size:.85rem;cursor:pointer;font-family:'DM Sans',sans-serif;align-items:center;gap:7px;}

/* ── CATEGORY SECTIONS ── */
.cat-section{margin-bottom:52px;animation:fadeUp .45s ease both;}
@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:none}}
.cat-section-header{display:flex;align-items:flex-end;justify-content:space-between;margin-bottom:20px;padding-bottom:16px;border-bottom:2px solid var(--mist);flex-wrap:wrap;gap:10px;}
.cat-section-title{font-family:'Cormorant Garamond',serif;font-size:1.85rem;font-weight:700;color:var(--ink);display:flex;align-items:center;gap:10px;}
.cat-section-count{font-size:.8rem;color:var(--gray);font-family:'DM Sans',sans-serif;font-weight:400;}
.view-all-link{font-size:.82rem;font-weight:700;text-decoration:none;display:flex;align-items:center;gap:5px;white-space:nowrap;}
.subtype-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:22px;}
.subtype-tab{padding:8px 18px;border-radius:40px;border:1.5px solid var(--border);background:white;color:var(--gray);font-size:.8rem;font-weight:700;cursor:pointer;transition:all .22s;display:inline-flex;align-items:center;gap:6px;font-family:'DM Sans',sans-serif;white-space:nowrap;}
.subtype-tab:hover{border-color:var(--plum);color:var(--plum);}
.subtype-tab.active{background:linear-gradient(135deg,var(--plum),var(--primary));color:white;border-color:transparent;}
.subtype-count{background:rgba(255,255,255,.25);border-radius:50px;padding:1px 7px;font-size:.7rem;font-weight:800;}
.subtype-tab:not(.active) .subtype-count{background:var(--mist);color:var(--gray);}
.subtype-panel{display:none;}
.subtype-panel.active{display:block;animation:fadeIn .28s ease;}
@keyframes fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
.subtype-strip{background:linear-gradient(135deg,var(--mist),white);border-radius:14px;padding:18px 22px;margin-bottom:20px;display:flex;align-items:center;gap:16px;border:1px solid var(--border);}
.subtype-strip-icon{font-size:2.2rem;}
.subtype-strip-title{font-family:'Cormorant Garamond',serif;font-size:1.2rem;font-weight:700;color:var(--ink);}
.subtype-strip-desc{font-size:.8rem;color:var(--gray);margin-top:2px;}

/* ── PRODUCT CARDS ── */
.products-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:18px;}
.product-card{background:white;border-radius:18px;overflow:hidden;box-shadow:var(--shadow-sm);transition:all .3s;position:relative;border:1px solid transparent;}
.product-card:hover{transform:translateY(-6px);box-shadow:var(--shadow-lg);border-color:rgba(200,82,122,.12);}
.product-img-wrap{position:relative;overflow:hidden;height:190px;background:var(--mist);cursor:pointer;}
.product-img-wrap img{width:100%;height:100%;object-fit:cover;transition:transform .55s cubic-bezier(.25,.46,.45,.94);}
.product-card:hover .product-img-wrap img{transform:scale(1.08);}
.img-tap-hint{position:absolute;inset:0;background:linear-gradient(to top,rgba(45,31,53,.6) 0%,transparent 50%);display:flex;align-items:flex-end;justify-content:center;padding-bottom:12px;opacity:0;transition:opacity .25s;pointer-events:none;}
.product-card:hover .img-tap-hint{opacity:1;}
.tap-hint-pill{background:rgba(255,255,255,.2);backdrop-filter:blur(8px);border:1px solid rgba(255,255,255,.35);color:white;font-size:.72rem;font-weight:700;padding:5px 14px;border-radius:20px;letter-spacing:.04em;display:flex;align-items:center;gap:6px;}
.featured-ribbon{position:absolute;top:12px;left:0;background:linear-gradient(135deg,var(--primary),var(--plum));color:white;font-size:.65rem;font-weight:800;padding:4px 12px 4px 10px;border-radius:0 20px 20px 0;letter-spacing:.07em;text-transform:uppercase;pointer-events:none;}
.stock-badge{position:absolute;top:12px;right:12px;background:rgba(255,255,255,.92);backdrop-filter:blur(4px);color:var(--gray);font-size:.68rem;font-weight:700;padding:4px 10px;border-radius:20px;pointer-events:none;}
.stock-badge.low{background:#fff3e0;color:#e67e22;}
.type-badge{position:absolute;bottom:10px;left:10px;background:rgba(45,31,53,.75);backdrop-filter:blur(6px);color:white;font-size:.65rem;font-weight:700;padding:3px 10px;border-radius:20px;display:flex;align-items:center;gap:4px;pointer-events:none;}
.quick-add{position:absolute;bottom:-52px;left:0;right:0;background:linear-gradient(135deg,var(--primary),var(--plum));color:white;border:none;padding:14px;font-size:.88rem;font-weight:700;font-family:'DM Sans',sans-serif;cursor:pointer;transition:bottom .28s cubic-bezier(.25,.46,.45,.94);}
.product-card:hover .quick-add{bottom:0;}
.product-body{padding:16px 18px 18px;}
.product-cat{font-size:.68rem;font-weight:700;color:var(--plum);text-transform:uppercase;letter-spacing:.1em;margin-bottom:5px;}
.product-name{font-family:'Cormorant Garamond',serif;font-size:1.13rem;font-weight:700;color:var(--ink);margin-bottom:6px;line-height:1.3;}
.product-desc{font-size:.79rem;color:var(--gray);line-height:1.5;margin-bottom:12px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.product-footer{display:flex;align-items:center;justify-content:space-between;}
.product-price{font-family:'Cormorant Garamond',serif;font-size:1.3rem;font-weight:700;color:var(--primary);}
.product-price small{font-family:'DM Sans',sans-serif;font-size:.69rem;font-weight:400;color:var(--gray);display:block;margin-top:1px;}
.btn-cart{width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--primary),var(--plum));border:none;color:white;font-size:.95rem;cursor:pointer;transition:all .25s;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.btn-cart:hover{transform:scale(1.15);box-shadow:0 5px 16px rgba(200,82,122,.45);}

/* ══════════════════════════════════════════════
   ENHANCED LIGHTBOX WITH VARIATIONS
══════════════════════════════════════════════ */
.lb-overlay{display:none;position:fixed;inset:0;z-index:9999;background:rgba(20,12,28,.78);backdrop-filter:blur(10px);align-items:center;justify-content:center;padding:20px;}
.lb-overlay.open{display:flex;animation:lbIn .22s ease;}
@keyframes lbIn{from{opacity:0}to{opacity:1}}
.lb-modal{background:white;border-radius:24px;max-width:980px;width:100%;max-height:94vh;overflow:hidden;display:grid;grid-template-columns:420px 1fr;box-shadow:0 32px 90px rgba(0,0,0,.38);animation:lbUp .3s cubic-bezier(.25,.46,.45,.94);position:relative;}
@keyframes lbUp{from{opacity:0;transform:translateY(28px) scale(.97)}to{opacity:1;transform:none}}

.lb-img-pane{position:relative;background:var(--mist);overflow:hidden;display:flex;align-items:center;justify-content:center;}
.lb-main-img{width:100%;height:100%;object-fit:cover;transition:opacity .25s ease,transform .4s ease;position:absolute;inset:0;}
.lb-main-img.switching{opacity:0;transform:scale(1.05);}
.lb-img-overlay{position:absolute;inset:0;background:linear-gradient(to top,rgba(20,12,28,.5) 0%,transparent 45%);pointer-events:none;}
.lb-img-type-badge{position:absolute;bottom:18px;left:18px;background:rgba(20,12,28,.75);backdrop-filter:blur(8px);color:white;font-size:.75rem;font-weight:100;padding:6px 16px;border-radius:10px;display:flex;align-items:center;gap:7px;border:1px solid rgba(255,255,255,.15);}
.lb-feat-badge{position:absolute;top:18px;right:18px;background:linear-gradient(135deg,var(--primary),var(--plum));color:white;font-size:.7rem;font-weight:800;padding:5px 14px;border-radius:20px;}
.lb-close{position:absolute;top:14px;right:14px;z-index:20;width:34px;height:34px;border-radius:50%;background:rgba(255,255,255,.92);border:none;font-size:1rem;cursor:pointer;color:var(--ink);display:flex;align-items:center;justify-content:center;box-shadow:0 2px 10px rgba(0,0,0,.14);transition:all .2s;}
.lb-close:hover{background:var(--primary);color:white;}

.lb-info-pane{padding:28px 26px 24px;overflow-y:auto;display:flex;flex-direction:column;scrollbar-width:thin;scrollbar-color:var(--border) transparent;max-height:94vh;}
.lb-info-pane::-webkit-scrollbar{width:4px;}
.lb-info-pane::-webkit-scrollbar-thumb{background:var(--border);border-radius:4px;}

.lb-cat{font-size:.68rem;font-weight:800;color:var(--plum);text-transform:uppercase;letter-spacing:.12em;margin-bottom:7px;}
.lb-name{font-family:'Cormorant Garamond',serif;font-size:1.75rem;font-weight:700;color:var(--ink);line-height:1.2;margin-bottom:10px;}
.lb-chips{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;}
.lb-chip{padding:4px 14px;border-radius:20px;font-size:.74rem;font-weight:700;display:flex;align-items:center;gap:5px;}
.lb-chip-type{background:var(--mist);color:var(--plum);border:1.5px solid var(--border);}
.in-stock{background:#e8f8f0;color:#1a9b5c;}
.low-stock{background:#fff3e0;color:#e07b22;}
.no-stock{background:#fde8e8;color:#e04040;}

/* ── Price display ── */
.lb-price-block{margin-bottom:10px;}
.lb-price{font-family:'Cormorant Garamond',serif;font-size:2.2rem;font-weight:700;color:var(--primary);line-height:1;}
.lb-price-orig{font-size:.85rem;color:var(--gray);text-decoration:line-through;margin-left:8px;}
.lb-price-note{font-size:.74rem;color:var(--gray);margin-top:4px;}

/* ─── VARIATION SECTIONS ─── */
.lb-section{margin-bottom:14px;padding-bottom:14px;border-bottom:1px solid var(--mist);}
.lb-section:last-of-type{border-bottom:none;}
.lb-section-label{font-size:.72rem;font-weight:700;color:var(--ink);text-transform:uppercase;letter-spacing:.1em;margin-bottom:10px;display:flex;align-items:center;gap:6px;}
.lb-section-label span{color:var(--gray);font-weight:400;text-transform:none;letter-spacing:0;font-size:.78rem;}

/* Size options */
.size-options{display:grid;grid-template-columns:repeat(2,1fr);gap:10px;}
.size-opt{border:2px solid var(--border);border-radius:12px;padding:12px;cursor:pointer;transition:all .22s;background:var(--mist);text-align:left;}
.size-opt:hover{border-color:var(--plum);background:white;}
.size-opt.selected{border-color:var(--rose);background:linear-gradient(135deg,#fde8f0,#f3eafc);box-shadow:0 4px 14px rgba(200,82,122,.18);}
.size-opt-label{font-size:.88rem;font-weight:700;color:var(--ink);}
.size-opt-stems{font-size:.72rem;color:var(--gray);}
.size-opt-price{font-size:.85rem;font-weight:700;color:var(--primary);margin-top:4px;}
.size-opt-desc{font-size:.68rem;color:var(--gray);margin-top:4px;display:none;}
.size-opt.selected .size-opt-desc{display:block;color:var(--plum);}
.size-opt-modifier{font-size:.72rem;color:var(--gray);}
.size-opt.selected .size-opt-modifier{color:var(--rose);}

/* Color swatches */
.color-options{display:flex;gap:5px;flex-wrap:wrap;}
.color-opt{display:flex;flex-direction:column;align-items:center;gap:5px;cursor:pointer;padding:6px;border-radius:10px;border:2px solid transparent;transition:all .2s;}
.color-opt:hover{border-color:var(--border);background:var(--mist);}
.color-opt.selected{border-color:var(--rose);background:#fde8f0;}
.color-swatch{width:30px;height:30px;border-radius:25%;box-shadow:0 2px 8px rgba(0,0,0,.2);border:3px solid white;position:relative;transition:transform .2s;}
.color-opt.selected .color-swatch{transform:scale(1.15);}
.color-opt.selected .color-swatch::after{content:'✓';position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:white;font-size:.75rem;font-weight:300;text-shadow:0 1px 3px rgba(0,0,0,.5);}
.color-label{font-size:.65rem;font-weight:300;color:var(--gray);text-align:center;max-width:30px;}
.color-opt.selected .color-label{color:var(--rose);}
.color-meaning{font-size:.62rem;color:var(--gray);text-align:center;max-width:30px;display:none;}
.color-opt.selected .color-meaning{display:block;color:var(--plum);}

/* Add-ons */
.addon-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;}
.addon-opt{border:2px solid var(--border);border-radius:12px;padding:10px 12px;cursor:pointer;transition:all .2s;background:var(--mist);display:flex;align-items:center;gap:10px;}
.addon-opt:hover{border-color:var(--plum);background:white;}
.addon-opt.selected{border-color:var(--rose);background:linear-gradient(135deg,#fde8f0,#f3eafc);}
.addon-icon{font-size:1.4rem;flex-shrink:0;}
.addon-info{flex:1;min-width:0;}
.addon-name{font-size:.78rem;font-weight:600;color:var(--ink);}
.addon-price{font-size:.74rem;color:var(--primary);font-weight:600;}
.addon-check{width:22px;height:22px;border-radius:50%;border:2px solid var(--border);background:white;display:flex;align-items:center;justify-content:center;font-size:.65rem;flex-shrink:0;transition:all .2s;}
.addon-opt.selected .addon-check{background:var(--rose);border-color:var(--rose);color:white;}

/* Quantity */
.qty-block{display:flex;align-items:center;gap:10px;}
.qty-stepper{display:flex;align-items:center;gap:10px;background:var(--mist);border-radius:10px;padding:6px 14px;}
.qty-btn-lb{width:32px;height:32px;border:2px solid var(--rose);border-radius:50%;background:transparent;color:var(--rose);font-size:1.1rem;font-weight:700;cursor:pointer;transition:all .25s;display:flex;align-items:center;justify-content:center;}
.qty-btn-lb:hover{background:var(--rose);color:white;}
.qty-num-lb{font-weight:800;font-size:1.1rem;min-width:28px;text-align:center;color:var(--ink);}
.qty-max-note{font-size:.75rem;color:var(--gray);}

/* Order total breakdown */
.lb-order-total{background:var(--mist);border-radius:12px;padding:14px 16px;margin:14px 0;}
.lb-total-row{display:flex;justify-content:space-between;font-size:.82rem;color:var(--gray);margin-bottom:7px;}
.lb-total-row:last-child{font-size:1rem;font-weight:800;color:var(--ink);margin-bottom:0;padding-top:8px;border-top:1px solid var(--border);}
.lb-total-row:last-child span:last-child{color:var(--rose);}

/* Buttons */
.lb-actions{display:flex;gap:10px;margin-top:4px;}
.lb-add-btn{flex:1;padding:14px;border:none;border-radius:12px;background:linear-gradient(135deg,var(--primary),var(--plum));color:white;font-size:.95rem;font-weight:700;font-family:'DM Sans',sans-serif;cursor:pointer;transition:all .25s;display:flex;align-items:center;justify-content:center;gap:8px;letter-spacing:.02em;}
.lb-add-btn:hover{transform:translateY(-2px);box-shadow:0 10px 28px rgba(200,82,122,.42);}
.lb-add-btn:disabled{opacity:.55;cursor:not-allowed;transform:none;box-shadow:none;}
.lb-wishlist-btn{width:48px;height:48px;border:2px solid var(--border);border-radius:12px;background:white;color:var(--gray);font-size:1.2rem;cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .2s;flex-shrink:0;}
.lb-wishlist-btn:hover,.lb-wishlist-btn.active{border-color:var(--rose);color:var(--rose);background:#fde8f0;}

/* Related */
.lb-related{margin-top:16px;padding-top:16px;border-top:1.5px solid var(--mist);}
.lb-related-hdr{display:flex;align-items:baseline;gap:8px;margin-bottom:10px;}
.lb-related-title{font-family:'Cormorant Garamond',serif;font-size:1.05rem;font-weight:700;color:var(--ink);}
.lb-related-sub{font-size:.74rem;color:var(--gray);}
.lb-tf-row{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;}
.lb-tf{padding:4px 12px;border-radius:20px;font-size:.72rem;font-weight:700;border:1.5px solid var(--border);background:white;color:var(--gray);cursor:pointer;transition:all .18s;font-family:'DM Sans',sans-serif;display:flex;align-items:center;gap:4px;}
.lb-tf:hover{border-color:var(--plum);color:var(--plum);}
.lb-tf.active{background:var(--plum);color:white;border-color:var(--plum);}
.lb-rel-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:9px;max-height:200px;overflow-y:auto;scrollbar-width:thin;}
.lb-rc{border-radius:11px;overflow:hidden;cursor:pointer;border:2px solid transparent;transition:all .2s;background:var(--mist);}
.lb-rc:hover{border-color:var(--primary);transform:translateY(-2px);box-shadow:var(--shadow-md);}
.lb-rc.cur{border-color:var(--primary);}
.lb-rc-img{width:100%;height:72px;object-fit:cover;display:block;}
.lb-rc-body{padding:5px 7px 7px;}
.lb-rc-name{font-size:.68rem;font-weight:700;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.lb-rc-price{font-size:.74rem;font-weight:800;color:var(--primary);}
.lb-no-rel{text-align:center;padding:20px;color:var(--gray);font-size:.84rem;grid-column:1/-1;}

@media(max-width:760px){.lb-modal{grid-template-columns:1fr;max-height:96vh;}.lb-img-pane{min-height:220px;max-height:240px;height:240px;}.lb-info-pane{max-height:calc(96vh - 240px);}}
@media(max-width:1040px){.products-grid{grid-template-columns:repeat(auto-fill,minmax(185px,1fr));}}
@media(max-width:860px){.products-layout{grid-template-columns:1fr;}.filter-sidebar{position:static;display:none;}.filter-sidebar.open{display:block;}.mobile-filter-btn{display:flex;}}
@media(max-width:600px){.products-hero{flex-direction:column;padding:40px 28px;}.hero-deco{display:none;}.products-hero h1{font-size:2.2rem;}.cat-section-title{font-size:1.5rem;}.products-grid{grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:14px;}.size-options{grid-template-columns:1fr 1fr;}.addon-grid{grid-template-columns:1fr;}}
</style>
</head>
<body>
<?php include 'header.php'; ?>
<main>
<div class="container">

<!-- HERO -->
<div class="products-hero">
    <div class="hero-text">
        <h1>Our Flower Collection</h1>
        <p>Handpicked blooms for every occasion — fresh bouquets, curated gift sets, and single stems delivered with love.</p>
        <div class="hero-stats">
            <div class="hero-stat"><div class="n"><?php echo $total_count;?>+</div><div class="l">Products</div></div>
            <div class="hero-stat"><div class="n"><?php echo count($cats);?></div><div class="l">Categories</div></div>
            <div class="hero-stat"><div class="n"><?php echo count(array_keys($all_sub_types));?></div><div class="l">Types</div></div>
            <div class="hero-stat"><div class="n">2–5</div><div class="l">Delivery</div></div>
        </div>
    </div>
    <div class="hero-deco">🌺🌷<br>&nbsp;🌸🌼</div>
</div>

<!-- CATEGORY PILLS -->
<div class="cat-bar">
    <span class="cat-bar-label">Browse:</span>
    <a href="products.php<?php echo $search?'?search='.urlencode($search):'';?>" class="cat-pill <?php echo $category_id===0?'active':'';?>">🌿 All</a>
    <?php foreach($cats as $cat):?>
    <a href="products.php?category=<?php echo $cat['id'].(($search)?'&search='.urlencode($search):'');?>" class="cat-pill <?php echo $category_id===$cat['id']?'active':'';?>"><?php echo htmlspecialchars($cat['name']);?></a>
    <?php endforeach;?>
</div>

<div class="products-layout">
<!-- SIDEBAR -->
<form method="GET" id="filter-form">
    <?php if($search):?><input type="hidden" name="search" value="<?php echo htmlspecialchars($search);?>"><?php endif;?>
    <?php if($category_id):?><input type="hidden" name="category" value="<?php echo $category_id;?>"><?php endif;?>
    <div class="filter-sidebar" id="filter-sidebar">
        <h3>🔍 Filters</h3>
        <div class="filter-section">
            <h4>Sort By</h4>
            <?php $sorts=['newest'=>'🆕 Newest First','featured'=>'⭐ Featured','price_asc'=>'₱ Low → High','price_desc'=>'₱ High → Low','name'=>'🔤 Name A–Z'];
            foreach($sorts as $val=>$label):?>
            <label class="filter-radio"><input type="radio" name="sort" value="<?php echo $val;?>" <?php echo $sort===$val?'checked':'';?>><?php echo $label;?></label>
            <?php endforeach;?>
        </div>
        <?php if(!empty($all_sub_types)):?>
        <div class="filter-section">
            <h4>Product Type</h4>
            <?php foreach($type_order as $t):if(!isset($all_sub_types[$t]))continue;?>
            <label class="subtype-check"><input type="checkbox" name="sub_types[]" value="<?php echo $t;?>" <?php echo $sub_type_filter===$t?'checked':'';?>><span><?php echo ($type_icons[$t]??'🌸').' '.$t;?></span></label>
            <?php endforeach;?>
        </div>
        <?php endif;?>
        <div class="filter-section">
            <h4>Price Range (₱)</h4>
            <div class="price-row">
                <input class="price-inp" type="number" name="min_price" placeholder="Min" value="<?php echo $min_price>0?$min_price:'';?>" min="0" step="1">
                <input class="price-inp" type="number" name="max_price" placeholder="Max" value="<?php echo $max_price<99999?$max_price:'';?>" min="0" step="1">
            </div>
        </div>
        <button type="submit" class="apply-btn">Apply Filters</button>
        <a href="products.php" class="clear-link">✕ Clear all filters</a>
    </div>
</form>

<!-- PRODUCTS AREA -->
<div class="products-area">
    <div class="products-bar">
        <div class="products-count">Showing <strong><?php echo $total_count;?></strong> product<?php echo $total_count!==1?'s':'';?><?php if($search): ?> for "<strong><?php echo htmlspecialchars($search);?></strong>"<?php endif;?></div>
        <div style="display:flex;gap:10px;align-items:center;">
            <button class="mobile-filter-btn" onclick="toggleFilter()">⚙️ Filters</button>
            <select class="sort-select" onchange="applySort(this.value)">
                <?php foreach($sorts as $val=>$label):?><option value="<?php echo $val;?>" <?php echo $sort===$val?'selected':'';?>><?php echo $label;?></option><?php endforeach;?>
            </select>
        </div>
    </div>

    <?php if(empty($grouped)):?>
    <div style="text-align:center;padding:60px 20px;background:white;border-radius:18px;">
        <div style="font-size:4.5rem;margin-bottom:16px">🔍</div>
        <h3 style="font-family:'Cormorant Garamond',serif;font-size:1.8rem;color:var(--ink);margin-bottom:10px">No products found</h3>
        <p style="color:var(--gray);margin-bottom:24px">Try adjusting your filters or search term.</p>
        <a href="products.php" class="btn btn-primary">View All Products</a>
    </div>
    <?php else:
    $cat_colors=['#c8527a','#8a609b','#e07b39','#3a9b7a','#5b7dc8','#c87a28','#9b4060','#3a7a9b'];
    $ci=0;
    foreach($grouped as $cat_id=>$cat):
        $accent=$cat_colors[$ci%count($cat_colors)];$ci++;
        $cat_total=array_sum(array_map('count',$cat['types']));
    ?>
    <div class="cat-section" id="cat-<?php echo $cat_id;?>">
        <div class="cat-section-header">
            <div class="cat-section-title">
                <span style="width:12px;height:12px;border-radius:50%;background:<?php echo $accent;?>;flex-shrink:0;display:inline-block;"></span>
                <?php echo htmlspecialchars($cat['name']);?>
                <span class="cat-section-count">(<?php echo $cat_total;?> items)</span>
            </div>
            <a href="products.php?category=<?php echo $cat_id;?>" class="view-all-link" style="color:<?php echo $accent;?>">View all <?php echo htmlspecialchars($cat['name']);?> →</a>
        </div>

        <?php $types_in_cat=array_keys($cat['types']);$first_type=$types_in_cat[0]??'';$uid='c'.$cat_id;?>
        <?php if(count($cat['types'])>1):?>
        <div class="subtype-tabs" id="tabs-<?php echo $uid;?>">
            <?php foreach($cat['types'] as $type=>$type_prods):?>
            <button class="subtype-tab <?php echo $type===$first_type?'active':'';?>" onclick="switchSubtype('<?php echo $uid;?>','<?php echo htmlspecialchars($type,ENT_QUOTES);?>')" data-type="<?php echo htmlspecialchars($type,ENT_QUOTES);?>">
                <?php echo ($type_icons[$type]??'🌸').' '.htmlspecialchars($type);?>
                <span class="subtype-count"><?php echo count($type_prods);?></span>
            </button>
            <?php endforeach;?>
        </div>
        <?php endif;?>

        <?php foreach($cat['types'] as $type=>$type_prods):?>
        <div class="subtype-panel <?php echo $type===$first_type?'active':'';?>" id="panel-<?php echo $uid;?>-<?php echo preg_replace('/\W/','_',$type);?>">
            <div class="subtype-strip">
                <div class="subtype-strip-icon"><?php echo $type_icons[$type]??'🌸';?></div>
                <div>
                    <div class="subtype-strip-title"><?php echo htmlspecialchars($cat['name']);?> — <?php echo htmlspecialchars($type);?>s</div>
                    <div class="subtype-strip-desc"><?php echo $type_descs[$type]??'Beautiful '.strtolower($type).'s';?> · <?php echo count($type_prods);?> available</div>
                </div>
            </div>
            <div class="products-grid">
                <?php foreach($type_prods as $p):?>
                <div class="product-card" id="product-<?php echo $p['id'];?>">
                    <div class="product-img-wrap" onclick="openLb(<?php echo $p['id'];?>)">
                        <img src="images/<?php echo htmlspecialchars($p['image']??'');?>" alt="<?php echo htmlspecialchars($p['name']);?>" loading="lazy" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22200%22 height=%22200%22%3E%3Crect fill=%22%23f5f0f8%22 width=%22200%22 height=%22200%22/%3E%3Ctext x=%2250%25%22 y=%2255%25%22 dominant-baseline=%22middle%22 text-anchor=%22middle%22 font-size=%2264%22%3E🌸%3C/text%3E%3C/svg%3E'">
                        <div class="img-tap-hint"><div class="tap-hint-pill">👆 Tap to customize</div></div>
                        <?php if($p['featured']):?><div class="featured-ribbon">⭐ Featured</div><?php endif;?>
                        <?php if($p['stock']<=5):?><div class="stock-badge low">Only <?php echo $p['stock'];?> left!</div><?php elseif($p['stock']<=15):?><div class="stock-badge">Limited</div><?php endif;?>
                        <div class="type-badge"><?php echo $type_icons[$type]??'🌸';?> <?php echo htmlspecialchars($type);?></div>
                        <button class="quick-add" onclick="event.stopPropagation();openLb(<?php echo $p['id'];?>)">✨ Customize & Add</button>
                    </div>
                    <div class="product-body">
                        <?php if($p['category_name']):?><div class="product-cat"><?php echo htmlspecialchars($p['category_name']);?></div><?php endif;?>
                        <div class="product-name"><?php echo htmlspecialchars($p['name']);?></div>
                        <?php if($p['description']):?><div class="product-desc"><?php echo htmlspecialchars($p['description']);?></div><?php endif;?>
                        <div class="product-footer">
                            <div class="product-price">₱<?php echo number_format($p['price'],2);?><small>from · <?php echo $p['stock'];?> in stock</small></div>
                            <button class="btn-cart" onclick="openLb(<?php echo $p['id'];?>)" title="Customize & Add">✨</button>
                        </div>
                    </div>
                </div>
                <?php endforeach;?>
            </div>
        </div>
        <?php endforeach;?>
    </div>
    <?php endforeach;?>
    <?php endif;?>
</div>
</div>
</div>
</main>

<!-- ═══════════════════════════════════
     ENHANCED LIGHTBOX WITH VARIATIONS
═══════════════════════════════════ -->
<div class="lb-overlay" id="lbOverlay" onclick="if(event.target===this)closeLb()">
<div class="lb-modal" id="lbModal">
    <button class="lb-close" onclick="closeLb()">✕</button>

    <!-- Image pane -->
    <div class="lb-img-pane">
        <img class="lb-main-img" id="lbImg" src="" alt="">
        <div class="lb-img-overlay"></div>
        <div class="lb-img-type-badge" id="lbImgType">🌸 Individual</div>
        <div class="lb-feat-badge" id="lbFeat" style="display:none">⭐ Featured</div>
    </div>

    <!-- Info pane (right) -->
    <div class="lb-info-pane">
        <div class="lb-cat" id="lbCat"></div>
        <div class="lb-name" id="lbName"></div>
        <div class="lb-chips">
            <div class="lb-chip lb-chip-type" id="lbTypeChip"></div>
            <div class="lb-chip" id="lbStockChip"></div>
        </div>

        <!-- Description -->
        <div class="lb-desc" id="lbDesc" style="font-size:.85rem;color:var(--gray);line-height:1.65;margin-bottom:14px;"></div>

        <!-- ── SIZE VARIATION ── -->
        <div class="lb-section" id="lbSizeSection">
            <div class="lb-section-label">Size <span id="lbSizeSelected"></span></div>
            <div class="size-options" id="lbSizeOpts"></div>
        </div>

        <!-- ── COLOR VARIATION ── -->
        <div class="lb-section" id="lbColorSection">
            <div class="lb-section-label">Color / Variety <span id="lbColorSelected"></span></div>
            <div class="color-options" id="lbColorOpts"></div>
        </div>

        <!-- ── ADD-ONS ── -->
        <div class="lb-section" id="lbAddonSection">
            <div class="lb-section-label">Add-ons <span id="lbAddonCount"></span></div>
            <div class="addon-grid" id="lbAddonOpts"></div>
        </div>

        <!-- ── QUANTITY ── -->
        <div class="lb-section">
            <div class="lb-section-label">Quantity</div>
            <div class="qty-block">
                <div class="qty-stepper">
                    <button class="qty-btn-lb" onclick="lbChangeQty(-1)">−</button>
                    <span class="qty-num-lb" id="lbQty">1</span>
                    <button class="qty-btn-lb" onclick="lbChangeQty(1)">+</button>
                </div>
                <span class="qty-max-note" id="lbQtyNote"></span>
            </div>
        </div>

        <!-- ── ORDER TOTAL ── -->
        <div class="lb-order-total">
            <div class="lb-total-row"><span>Base price</span><span id="tot-base">₱0</span></div>
            <div class="lb-total-row" id="tot-size-row" style="display:none"><span>Size upgrade</span><span id="tot-size">+₱0</span></div>
            <div class="lb-total-row" id="tot-color-row" style="display:none"><span>Color upgrade</span><span id="tot-color">+₱0</span></div>
            <div class="lb-total-row" id="tot-addons-row" style="display:none"><span>Add-ons</span><span id="tot-addons">+₱0</span></div>
            <div class="lb-total-row"><span>Qty × <span id="tot-qty">1</span></span><span id="tot-grand">₱0</span></div>
        </div>

        <!-- ── ACTIONS ── -->
        <div class="lb-actions">
            <button class="lb-add-btn" id="lbAddBtn" onclick="lbAdd()">🛒 Add to Cart</button>
            <button class="lb-wishlist-btn" id="lbWishlistBtn" onclick="lbToggleWishlist()" title="Save for later">🤍</button>
        </div>

        <!-- Related products -->
        <div class="lb-related" id="lbRelated">
            <div class="lb-related-hdr">
                <div class="lb-related-title">More from this Category</div>
                <div class="lb-related-sub" id="lbRelSub"></div>
            </div>
            <div class="lb-tf-row" id="lbTfRow"></div>
            <div class="lb-rel-grid" id="lbRelGrid"></div>
        </div>
    </div>
</div>
</div>

<?php include 'footer.php'; ?>

<script>
const PRODUCTS   = <?php echo json_encode($js_products, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
const TYPE_ICONS = <?php echo json_encode($type_icons); ?>;
const PH = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='200' height='200'%3E%3Crect fill='%23f5f0f8' width='200' height='200'/%3E%3Ctext x='50%25' y='55%25' dominant-baseline='middle' text-anchor='middle' font-size='64'%3E%F0%9F%8C%B8%3C/text%3E%3C/svg%3E";

// ── State ──
let lbId         = null;
let lbQty        = 1;
let lbSelectedSize  = 0;  // index
let lbSelectedColor = 0;  // index
let lbSelectedAddons = new Set();
let lbTypeFilter = 'All';
let wishlist     = JSON.parse(localStorage.getItem('bloom_wishlist') || '[]');

// ── Open/Close ──
function openLb(id) {
    const p = PRODUCTS[id];
    if (!p) return;
    lbId = id; lbQty = 1; lbSelectedSize = 0; lbSelectedColor = 0; lbSelectedAddons = new Set(); lbTypeFilter = 'All';
    fillLb(p);
    document.getElementById('lbOverlay').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeLb() {
    document.getElementById('lbOverlay').classList.remove('open');
    document.body.style.overflow = '';
    lbId = null;
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLb(); });

// ── Fill lightbox ──
function fillLb(p) {
    // image
    const img = document.getElementById('lbImg');
    img.src = p.image ? 'images/' + p.image : PH;
    img.alt = p.name;
    img.onerror = () => img.src = PH;
    document.getElementById('lbImgType').innerHTML = (TYPE_ICONS[p.type]||'🌸')+' '+esc(p.type);
    document.getElementById('lbFeat').style.display = p.featured ? '' : 'none';

    // text
    document.getElementById('lbCat').textContent  = p.category;
    document.getElementById('lbName').textContent = p.name;
    document.getElementById('lbDesc').textContent = p.description || 'A beautiful '+p.type.toLowerCase()+' from our '+p.category+' collection.';
    document.getElementById('lbTypeChip').innerHTML = (TYPE_ICONS[p.type]||'🌸')+' '+esc(p.type);

    // stock chip
    const sc = document.getElementById('lbStockChip');
    if (p.stock <= 0)      { sc.textContent='Out of stock'; sc.className='lb-chip no-stock'; }
    else if (p.stock <= 5) { sc.textContent='Only '+p.stock+' left!'; sc.className='lb-chip low-stock'; }
    else                   { sc.textContent='✓ In stock ('+p.stock+')'; sc.className='lb-chip in-stock'; }

    // buttons
    const btn = document.getElementById('lbAddBtn');
    btn.disabled = p.stock <= 0;
    btn.innerHTML = p.stock <= 0 ? '✕ Out of Stock' : '🛒 Add to Cart';
    btn.style.background = '';

    // qty
    lbQty = 1;
    document.getElementById('lbQty').textContent = 1;
    document.getElementById('lbQtyNote').textContent = 'Max: '+p.stock;

    // wishlist
    updateWishlistBtn();

    // variations
    buildSizes(p);
    buildColors(p);
    buildAddons(p);
    updateTotals(p);

    // related
    buildRelated(p);
}

// ── Size variation ──
function buildSizes(p) {
    const section = document.getElementById('lbSizeSection');
    const grid    = document.getElementById('lbSizeOpts');
    if (!p.sizes || p.sizes.length === 0) { section.style.display = 'none'; return; }
    section.style.display = '';
    grid.innerHTML = '';

    p.sizes.forEach((s, i) => {
        const el = document.createElement('div');
        el.className = 'size-opt' + (i === lbSelectedSize ? ' selected' : '');
        el.dataset.index = i;
        const totalPrice = p.price + s.modifier;
        el.innerHTML = `
            <div class="size-opt-label">${esc(s.label)}</div>
            <div class="size-opt-stems">${s.stems} stem${s.stems!==1?'s':''}</div>
            <div class="size-opt-price">₱${totalPrice.toLocaleString('en-PH',{minimumFractionDigits:2})}</div>
            ${s.modifier > 0 ? `<div class="size-opt-modifier">+₱${s.modifier.toLocaleString('en-PH',{minimumFractionDigits:2})}</div>` : ''}
            <div class="size-opt-desc">${esc(s.desc)}</div>
        `;
        el.onclick = () => {
            lbSelectedSize = i;
            document.querySelectorAll('#lbSizeOpts .size-opt').forEach(o => o.classList.remove('selected'));
            el.classList.add('selected');
            document.getElementById('lbSizeSelected').textContent = '— '+s.label+' ('+s.stems+' stems)';
            updateTotals(PRODUCTS[lbId]);
        };
        grid.appendChild(el);
    });

    const first = p.sizes[0];
    document.getElementById('lbSizeSelected').textContent = '— '+first.label+' ('+first.stems+' stems)';
}

// ── Color variation ──
function buildColors(p) {
    const section = document.getElementById('lbColorSection');
    const row     = document.getElementById('lbColorOpts');
    if (!p.colors || p.colors.length === 0) { section.style.display = 'none'; return; }
    section.style.display = '';
    row.innerHTML = '';

    p.colors.forEach((c, i) => {
        const el = document.createElement('div');
        el.className = 'color-opt' + (i === lbSelectedColor ? ' selected' : '');
        el.innerHTML = `
            <div class="color-swatch" style="background:${c.hex}"></div>
            <div class="color-label">${esc(c.label)}</div>
            <div class="color-meaning">${esc(c.meaning)}</div>
        `;
        el.onclick = () => {
            lbSelectedColor = i;
            document.querySelectorAll('#lbColorOpts .color-opt').forEach(o => o.classList.remove('selected'));
            el.classList.add('selected');
            document.getElementById('lbColorSelected').textContent = '— '+c.label;
            updateTotals(PRODUCTS[lbId]);
        };
        row.appendChild(el);
    });

    const firstC = p.colors[0];
    document.getElementById('lbColorSelected').textContent = '— '+firstC.label;
}

// ── Add-ons ──
function buildAddons(p) {
    const section = document.getElementById('lbAddonSection');
    const grid    = document.getElementById('lbAddonOpts');
    if (!p.addons || p.addons.length === 0) { section.style.display = 'none'; return; }
    section.style.display = '';
    grid.innerHTML = '';
    lbSelectedAddons.clear();
    updateAddonCount();

    p.addons.forEach(a => {
        const el = document.createElement('div');
        el.className = 'addon-opt';
        el.innerHTML = `
            <span class="addon-icon">${a.icon}</span>
            <div class="addon-info">
                <div class="addon-name">${esc(a.label)}</div>
                <div class="addon-price">+₱${a.price.toLocaleString('en-PH',{minimumFractionDigits:2})}</div>
            </div>
            <div class="addon-check">+</div>
        `;
        el.onclick = () => {
            if (lbSelectedAddons.has(a.id)) {
                lbSelectedAddons.delete(a.id);
                el.classList.remove('selected');
                el.querySelector('.addon-check').textContent = '+';
            } else {
                lbSelectedAddons.add(a.id);
                el.classList.add('selected');
                el.querySelector('.addon-check').textContent = '✓';
            }
            updateAddonCount();
            updateTotals(PRODUCTS[lbId]);
        };
        grid.appendChild(el);
    });
}

function updateAddonCount() {
    const cnt = lbSelectedAddons.size;
    document.getElementById('lbAddonCount').textContent = cnt > 0 ? `— ${cnt} selected` : '';
}

// ── Quantity ──
function lbChangeQty(delta) {
    const p = PRODUCTS[lbId];
    if (!p) return;
    lbQty = Math.max(1, Math.min(p.stock, lbQty + delta));
    document.getElementById('lbQty').textContent = lbQty;
    updateTotals(p);
}

// ── Update totals ──
function updateTotals(p) {
    const sizeAdj  = p.sizes?.[lbSelectedSize]?.modifier ?? 0;
    const colorAdj = p.colors?.[lbSelectedColor]?.modifier ?? 0;
    const addonsTotal = p.addons
        ? p.addons.filter(a => lbSelectedAddons.has(a.id)).reduce((s, a) => s + a.price, 0)
        : 0;

    const basePrice  = p.price;
    const linePrice  = (basePrice + sizeAdj + colorAdj) * lbQty + addonsTotal;

    const fmt = n => '₱' + n.toLocaleString('en-PH', {minimumFractionDigits:2,maximumFractionDigits:2});

    document.getElementById('tot-base').textContent = fmt(basePrice);
    document.getElementById('tot-qty').textContent  = lbQty;

    // Size row
    const sizeRow = document.getElementById('tot-size-row');
    if (sizeAdj > 0) { sizeRow.style.display=''; document.getElementById('tot-size').textContent = '+'+fmt(sizeAdj); }
    else sizeRow.style.display = 'none';

    // Color row
    const colorRow = document.getElementById('tot-color-row');
    if (colorAdj > 0) { colorRow.style.display=''; document.getElementById('tot-color').textContent = '+'+fmt(colorAdj); }
    else colorRow.style.display = 'none';

    // Addons row
    const addonsRow = document.getElementById('tot-addons-row');
    if (addonsTotal > 0) { addonsRow.style.display=''; document.getElementById('tot-addons').textContent = '+'+fmt(addonsTotal); }
    else addonsRow.style.display = 'none';

    document.getElementById('tot-grand').textContent = fmt(linePrice);
}

// ── Add to cart ──
function lbAdd() {
    if (!lbId) return;
    const p = PRODUCTS[lbId];
    const sizeLabel  = p.sizes?.[lbSelectedSize]?.label ?? '';
    const colorLabel = p.colors?.[lbSelectedColor]?.label ?? '';
    const addonLabels = p.addons ? p.addons.filter(a => lbSelectedAddons.has(a.id)).map(a => a.label) : [];

    // Build variation info for cart note
    const varInfo = [sizeLabel, colorLabel, ...addonLabels].filter(Boolean).join(' · ');

    addToCart(lbId, lbQty, varInfo);

    const btn = document.getElementById('lbAddBtn');
    btn.innerHTML        = '✅ Added to Cart!';
    btn.style.background = 'linear-gradient(135deg,#2eb87a,#1a9b5c)';
    setTimeout(() => { btn.innerHTML='🛒 Add to Cart'; btn.style.background=''; }, 2000);
}

// ── Wishlist ──
function lbToggleWishlist() {
    if (!lbId) return;
    const idx = wishlist.indexOf(lbId);
    if (idx >= 0) wishlist.splice(idx, 1);
    else wishlist.push(lbId);
    try { localStorage.setItem('bloom_wishlist', JSON.stringify(wishlist)); } catch(e) {}
    updateWishlistBtn();
}
function updateWishlistBtn() {
    const btn = document.getElementById('lbWishlistBtn');
    const saved = wishlist.includes(lbId);
    btn.textContent = saved ? '❤️' : '🤍';
    btn.classList.toggle('active', saved);
    btn.title = saved ? 'Remove from wishlist' : 'Save to wishlist';
}

// ── Related ──
function buildRelated(p) {
    const rel = p.related || [];
    document.getElementById('lbRelSub').textContent = rel.length + ' other ' + p.category + ' items';
    const tfRow = document.getElementById('lbTfRow');
    tfRow.innerHTML = '';
    const tc = {};
    rel.forEach(r => { tc[r.type] = (tc[r.type]||0)+1; });
    tfRow.appendChild(makeChip('All', '🌿', rel.length, true));
    Object.entries(tc).sort().forEach(([t,n]) => tfRow.appendChild(makeChip(t, TYPE_ICONS[t]||'🌸', n, false)));
    renderRelGrid(rel, 'All');
}

function makeChip(type, icon, n, active) {
    const btn = document.createElement('button');
    btn.className = 'lb-tf'+(active?' active':'');
    btn.dataset.type = type;
    btn.innerHTML = icon+' '+esc(type)+' <span class="lb-tf-n">'+n+'</span>';
    btn.onclick = () => {
        lbTypeFilter = type;
        document.querySelectorAll('#lbTfRow .lb-tf').forEach(c=>c.classList.remove('active'));
        btn.classList.add('active');
        const p = PRODUCTS[lbId];
        if (p) renderRelGrid(p.related||[], type);
    };
    return btn;
}

function renderRelGrid(rel, typeFilter) {
    const grid = document.getElementById('lbRelGrid');
    grid.innerHTML = '';
    const list = typeFilter==='All' ? rel : rel.filter(r=>r.type===typeFilter);
    if (!list.length) { grid.innerHTML='<div class="lb-no-rel">No '+esc(typeFilter).toLowerCase()+'s in this category yet.</div>'; return; }
    list.forEach(r => {
        const card = document.createElement('div');
        card.className = 'lb-rc'+(r.id===lbId?' cur':'');
        card.onclick = () => switchLb(r.id);
        const src = r.image ? 'images/'+r.image : PH;
        card.innerHTML = '<img class="lb-rc-img" src="'+src+'" alt="'+esc(r.name)+'" onerror="this.src=\''+PH+'\'">'
            +'<div class="lb-rc-body"><div class="lb-rc-name">'+esc(r.name)+'</div><div class="lb-rc-price">from ₱'+r.price.toLocaleString('en-PH',{minimumFractionDigits:2})+'</div></div>';
        grid.appendChild(card);
    });
}

function switchLb(id) {
    const p = PRODUCTS[id];
    if (!p) return;
    lbId = id;
    const img = document.getElementById('lbImg');
    img.classList.add('switching');
    setTimeout(() => { fillLb(p); img.classList.remove('switching'); }, 260);
}

// ── Override addToCart to support qty + variations ──
const _origAddToCart = window.addToCart;
window.addToCart = function(id, qty=1, varInfo='') {
    <?php if(!isset($_SESSION['user_id'])):?>
    window.location.href = 'login.php?redirect='+encodeURIComponent(window.location.pathname+window.location.search);
    return;
    <?php endif;?>
    fetch('cart.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=add&product_id='+id+'&quantity='+qty
    })
    .then(r=>r.json())
    .then(data=>{
        if(data.success){
            const badge=document.getElementById('cart-badge');
            if(badge)badge.textContent=data.count;
            showToast('🌸 Added to cart!'+(varInfo?' ('+varInfo+')':''));
            const card=document.getElementById('product-'+id);
            if(card){card.style.transform='scale(0.97)';card.style.transition='transform .15s';setTimeout(()=>{card.style.transform='';},200);}
        }else{showToast('⚠️ '+(data.message||'Could not add to cart.'));}
    })
    .catch(()=>showToast('⚠️ Network error.'));
};

// ── Utilities ──
function switchSubtype(uid,type){document.querySelectorAll('#tabs-'+uid+' .subtype-tab').forEach(t=>t.classList.remove('active'));document.querySelectorAll('[id^="panel-'+uid+'-"]').forEach(p=>p.classList.remove('active'));const tab=document.querySelector('#tabs-'+uid+' [data-type="'+type+'"]');const panel=document.getElementById('panel-'+uid+'-'+type.replace(/\W/g,'_'));if(tab)tab.classList.add('active');if(panel)panel.classList.add('active');}
function applySort(val){const url=new URL(window.location.href);url.searchParams.set('sort',val);window.location.href=url.toString();}
function toggleFilter(){document.getElementById('filter-sidebar').classList.toggle('open');}
function esc(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
</script>
</body>
</html>
<?php $conn->close(); ?>