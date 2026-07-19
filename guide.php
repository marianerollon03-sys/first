<?php
require_once 'config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Flower Care Guide - Bloom Shop</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        /* ── Hero ── */
        .guide-hero {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: 24px; padding: 75px 40px; text-align: center;
            color: white; margin-bottom: 50px; position: relative; overflow: hidden;
        }
        .guide-hero::before { content:'🌻'; font-size:16rem; position:absolute; right:-40px; top:-40px; opacity:.08; line-height:1; }
        .guide-hero::after  { content:'💧'; font-size:10rem; position:absolute; left:-20px; bottom:-20px; opacity:.1; line-height:1; }
        .guide-hero h1 { font-size:2.8rem; font-weight:800; margin-bottom:15px; position:relative; }
        .guide-hero p  { font-size:1.1rem; opacity:.9; max-width:550px; margin:0 auto; position:relative; }

        /* ── Quick Tips Strip ── */
        .quick-tips {
            display: grid; grid-template-columns: repeat(4,1fr); gap:20px;
            margin-bottom: 50px;
        }
        .tip-chip {
            background: white; border-radius: 16px; padding: 22px 18px;
            text-align: center; box-shadow: 0 4px 18px rgba(0,0,0,.07);
            transition: transform .3s;
        }
        .tip-chip:hover { transform: translateY(-5px); }
        .tip-chip .tip-icon { font-size:2.2rem; margin-bottom:10px; }
        .tip-chip h4 { font-size:.9rem; font-weight:700; color:var(--dark); margin-bottom:5px; }
        .tip-chip p  { font-size:.78rem; color:var(--gray); line-height:1.5; }

        /* ── Tab Nav ── */
        .tab-nav {
            display: flex; gap: 10px; flex-wrap: wrap;
            background: white; padding: 16px; border-radius: 16px;
            box-shadow: 0 4px 18px rgba(0,0,0,.07); margin-bottom: 35px;
        }
        .tab-btn {
            padding: 10px 22px; border-radius: 10px; border: none;
            cursor: pointer; font-family: 'Poppins',sans-serif;
            font-size: .88rem; font-weight: 600; transition: all .3s;
            background: var(--gray-light); color: var(--dark);
        }
        .tab-btn.active,
        .tab-btn:hover { background: linear-gradient(135deg,var(--primary),var(--secondary)); color: white; }

        /* ── Tab Panels ── */
        .tab-panel { display: none; }
        .tab-panel.active { display: block; }

        /* ── Guide Card ── */
        .guide-card {
            background: white; border-radius: 20px; padding: 35px;
            box-shadow: 0 4px 18px rgba(0,0,0,.07); margin-bottom: 25px;
        }
        .guide-card h3 {
            font-size: 1.3rem; font-weight: 700; color: var(--primary);
            margin-bottom: 22px; display:flex; align-items:center; gap:10px;
            padding-bottom: 14px; border-bottom: 2px solid #f0f0f0;
        }
        .guide-card h4 { font-size:1rem; font-weight:700; color:var(--dark); margin:22px 0 12px; }
        .guide-card p  { color:#555; line-height:1.85; }

        /* ── Steps ── */
        .steps-list { list-style:none; padding:0; counter-reset:steps; }
        .steps-list li {
            counter-increment: steps;
            display:flex; align-items:flex-start; gap:16px;
            padding:14px 0; border-bottom:1px solid #f5f5f5;
        }
        .steps-list li:last-child { border-bottom:none; }
        .steps-list li::before {
            content: counter(steps);
            flex-shrink:0; width:34px; height:34px; border-radius:50%;
            background: linear-gradient(135deg,var(--primary),var(--secondary));
            color:white; display:flex; align-items:center; justify-content:center;
            font-weight:800; font-size:.85rem;
        }
        .steps-list li span { color:#555; line-height:1.7; font-size:.92rem; padding-top:6px; }

        /* ── Bullet list ── */
        .check-list { list-style:none; padding:0; }
        .check-list li {
            padding:10px 0; border-bottom:1px solid #f5f5f5;
            display:flex; align-items:flex-start; gap:12px;
            color:#555; line-height:1.7; font-size:.92rem;
        }
        .check-list li:last-child { border-bottom:none; }
        .check-list li::before { content:'✅'; flex-shrink:0; font-size:1rem; margin-top:2px; }

        /* ── Tip Box ── */
        .tip-box {
            background: linear-gradient(135deg,#fff9f0,#fff5e6);
            border-left:4px solid #f39c12;
            padding: 20px 22px; border-radius:0 14px 14px 0;
            margin:22px 0; display:flex; gap:14px; align-items:flex-start;
        }
        .tip-box .tip-label { font-size:1.5rem; flex-shrink:0; }
        .tip-box div strong { color:var(--primary); font-size:.9rem; }
        .tip-box div p { color:#555; font-size:.88rem; margin-top:4px; line-height:1.6; }

        .warning-box {
            background: #fff5f5; border-left:4px solid #e74c3c;
            padding:18px 22px; border-radius:0 14px 14px 0; margin:18px 0;
        }
        .warning-box strong { color:#c0392b; }
        .warning-box p { color:#555; font-size:.88rem; margin-top:4px; line-height:1.6; }

        /* ── Flower Cards ── */
        .flower-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(260px,1fr)); gap:22px; }
        .flower-card {
            background: white; border-radius: 20px; overflow: hidden;
            box-shadow: 0 4px 18px rgba(0,0,0,.07); transition: all .3s;
        }
        .flower-card:hover { transform:translateY(-6px); box-shadow:0 12px 30px rgba(0,0,0,.12); }
        .flower-header {
            padding: 24px; text-align:center;
            background: linear-gradient(135deg,var(--primary),var(--secondary));
            color:white;
        }
        .flower-header .ficon  { font-size:3rem; margin-bottom:8px; }
        .flower-header h4      { font-size:1.1rem; font-weight:700; }
        .flower-header .difficulty {
            display:inline-block; background:rgba(255,255,255,.25);
            padding:3px 12px; border-radius:12px; font-size:.75rem; margin-top:6px;
        }
        .flower-body { padding:22px; }
        .flower-body ul { list-style:none; padding:0; }
        .flower-body ul li {
            font-size:.85rem; color:#555; padding:7px 0;
            border-bottom:1px solid #f5f5f5; display:flex; gap:8px;
        }
        .flower-body ul li:last-child { border-bottom:none; }
        .flower-body ul li::before { content:'🌿'; flex-shrink:0; }
        .lifespan {
            display:flex; align-items:center; gap:8px; margin-top:14px;
            background:var(--gray-light); border-radius:8px; padding:10px 14px;
            font-size:.82rem; font-weight:600; color:var(--dark);
        }

        /* ── Season Calendar ── */
        .season-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:20px; }
        .season-card {
            background:white; border-radius:18px; overflow:hidden;
            box-shadow:0 4px 18px rgba(0,0,0,.07); text-align:center;
        }
        .season-header { padding:20px; color:white; }
        .season-spring { background:linear-gradient(135deg,#a8e6cf,#56ab2f); }
        .season-summer { background:linear-gradient(135deg,#ffd89b,#f7971e); }
        .season-autumn { background:linear-gradient(135deg,#fd9a44,#c0392b); }
        .season-winter { background:linear-gradient(135deg,#accbee,#4a90d9); }
        .season-header .sicon { font-size:2.5rem; margin-bottom:6px; }
        .season-header h4 { font-size:1rem; font-weight:700; }
        .season-body { padding:18px; }
        .season-body .flower-tag {
            display:inline-block; background:var(--gray-light); color:var(--dark);
            padding:5px 12px; border-radius:12px; font-size:.78rem; font-weight:600;
            margin:4px; transition: all .2s;
        }
        .season-body .flower-tag:hover { background:var(--primary); color:white; }

        /* ── Accordion ── */
        .accordion-item { background:white; border-radius:14px; margin-bottom:12px; box-shadow:0 2px 10px rgba(0,0,0,.05); overflow:hidden; }
        .accordion-btn {
            width:100%; padding:20px 24px; background:none; border:none;
            display:flex; align-items:center; justify-content:space-between;
            cursor:pointer; font-family:'Poppins',sans-serif; font-size:.95rem;
            font-weight:600; color:var(--dark); text-align:left; transition: all .3s;
        }
        .accordion-btn:hover { background:#faf7ff; }
        .accordion-btn.open  { color:var(--primary); background:#faf7ff; }
        .accordion-btn .arrow { font-size:1.2rem; transition:transform .3s; flex-shrink:0; }
        .accordion-btn.open .arrow { transform:rotate(180deg); }
        .accordion-body { display:none; padding:0 24px 22px; color:#555; font-size:.9rem; line-height:1.8; }
        .accordion-body.open { display:block; }

        @media(max-width:900px) {
            .quick-tips  { grid-template-columns:repeat(2,1fr); }
            .season-grid { grid-template-columns:repeat(2,1fr); }
            .guide-hero h1 { font-size:2rem; }
        }
        @media(max-width:500px) {
            .quick-tips  { grid-template-columns:1fr 1fr; }
            .season-grid { grid-template-columns:1fr 1fr; }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>

    <main>
        <div class="container">

            <!-- Hero -->
            <div class="guide-hero">
                <h1>🌿 Flower Care Guide</h1>
                <p>Expert tips to keep your blooms fresh, vibrant, and beautiful for as long as possible.</p>
            </div>

            <!-- Quick Tips -->
            <div class="quick-tips">
                <div class="tip-chip"><div class="tip-icon">💧</div><h4>Water Daily</h4><p>Change vase water every 2–3 days for maximum freshness.</p></div>
                <div class="tip-chip"><div class="tip-icon">✂️</div><h4>Cut Stems</h4><p>Re-cut at 45° every few days to improve water absorption.</p></div>
                <div class="tip-chip"><div class="tip-icon">🌡️</div><h4>Keep Cool</h4><p>65–72°F is the sweet spot. Avoid heat vents and direct sun.</p></div>
                <div class="tip-chip"><div class="tip-icon">🍋</div><h4>Feed Them</h4><p>Use flower food or a DIY mix with lemon juice + sugar.</p></div>
            </div>

            <!-- Tab Navigation -->
            <div class="tab-nav">
                <button class="tab-btn active" onclick="showTab('general')">💧 General Care</button>
                <button class="tab-btn" onclick="showTab('specific')">🌹 By Flower Type</button>
                <button class="tab-btn" onclick="showTab('seasons')">🍂 Seasonal Guide</button>
                <button class="tab-btn" onclick="showTab('troubleshoot')">🔧 Troubleshooting</button>
                <button class="tab-btn" onclick="showTab('diy')">🧪 DIY Solutions</button>
            </div>

            <!-- TAB: General -->
            <div class="tab-panel active" id="tab-general">
                <div class="guide-card">
                    <h3>💧 When You First Receive Your Flowers</h3>
                    <ol class="steps-list">
                        <li><span>Unpack your flowers <strong>immediately</strong> upon arrival and remove all packaging carefully.</span></li>
                        <li><span>Fill a <strong>clean vase</strong> with fresh, lukewarm water (room temperature is ideal).</span></li>
                        <li><span>Cut stems at a <strong>45-degree angle</strong>, about 1–2 inches from the bottom using sharp, clean scissors.</span></li>
                        <li><span>Remove any leaves that will be <strong>below the water line</strong> to prevent bacterial growth.</span></li>
                        <li><span>Add the provided <strong>flower food</strong> packet (or see DIY tab for homemade recipe).</span></li>
                        <li><span>Place in a <strong>cool location</strong> away from direct sunlight, heating vents, and ripening fruits.</span></li>
                    </ol>
                </div>

                <div class="guide-card">
                    <h3>🏠 Ongoing Daily Care</h3>
                    <ul class="check-list">
                        <li>Change vase water every 2–3 days with fresh, clean water</li>
                        <li>Re-cut stems by ½ inch each time you change the water</li>
                        <li>Clean the vase thoroughly to remove bacteria with each water change</li>
                        <li>Remove any wilted petals or yellowing leaves immediately</li>
                        <li>Mist petals lightly in dry environments (avoid tulips and some orchids)</li>
                        <li>Keep away from ripening fruits — they release ethylene gas that speeds wilting</li>
                        <li>Store overnight in the refrigerator (especially roses) to extend life</li>
                    </ul>
                    <div class="tip-box">
                        <div class="tip-label">💡</div>
                        <div>
                            <strong>Pro Tip: The Penny Trick</strong>
                            <p>Drop a copper penny into your vase! Copper acts as a natural bactericide, keeping your water cleaner and your flowers fresher longer.</p>
                        </div>
                    </div>
                </div>

                <div class="guide-card">
                    <h3>🌡️ Optimal Environment</h3>
                    <h4>Temperature & Location</h4>
                    <ul class="check-list">
                        <li>Ideal temperature: <strong>65–72°F (18–22°C)</strong></li>
                        <li>Avoid direct sunlight and heat sources (windows, radiators)</li>
                        <li>Keep away from air conditioning and heating vents</li>
                        <li>Avoid drafty areas, oscillating fans, and open windows</li>
                    </ul>
                    <h4>Humidity</h4>
                    <ul class="check-list">
                        <li>Moderate humidity is ideal (40–60%)</li>
                        <li>Mist flowers lightly in very dry conditions</li>
                        <li>Avoid very humid areas like bathrooms or greenhouse-style windows</li>
                    </ul>
                    <div class="warning-box">
                        <strong>⚠️ Avoid placing near:</strong>
                        <p>Bananas, apples, avocados, or other ripening fruits. These produce ethylene gas which dramatically speeds up petal drop and wilting.</p>
                    </div>
                </div>
            </div>

            <!-- TAB: Specific Flowers -->
            <div class="tab-panel" id="tab-specific">
                <div class="flower-grid">
                    <div class="flower-card">
                        <div class="flower-header">
                            <div class="ficon">🌹</div>
                            <h4>Roses</h4>
                            <div class="difficulty">Moderate Care</div>
                        </div>
                        <div class="flower-body">
                            <ul>
                                <li>Remove thorns and lower leaves carefully before placing in water</li>
                                <li>Re-cut stems every 2–3 days at a 45° angle</li>
                                <li>Keep in cool, deep water — roses are thirsty!</li>
                                <li>Remove outer guard petals if they start to brown</li>
                                <li>Refrigerate overnight to extend vase life</li>
                            </ul>
                            <div class="lifespan">⏱️ Vase life: <strong>7–14 days</strong></div>
                        </div>
                    </div>

                    <div class="flower-card">
                        <div class="flower-header">
                            <div class="ficon">🌷</div>
                            <h4>Tulips</h4>
                            <div class="difficulty">Easy Care</div>
                        </div>
                        <div class="flower-body">
                            <ul>
                                <li>Use minimal water — only 2–3 inches in the vase</li>
                                <li>Tulips continue to grow in water; re-cut as needed</li>
                                <li>Cut stems straight across (not at an angle)</li>
                                <li>Keep in very cool location for longest life</li>
                                <li>Drooping is normal — they will straighten in water</li>
                            </ul>
                            <div class="lifespan">⏱️ Vase life: <strong>5–10 days</strong></div>
                        </div>
                    </div>

                    <div class="flower-card">
                        <div class="flower-header">
                            <div class="ficon">🌸</div>
                            <h4>Orchids</h4>
                            <div class="difficulty">Needs Attention</div>
                        </div>
                        <div class="flower-body">
                            <ul>
                                <li>Water once a week — soak the pot for 15 minutes</li>
                                <li>Bright indirect light is perfect; no direct sun</li>
                                <li>Maintain 60–80% humidity</li>
                                <li>Use specialized orchid fertilizer monthly</li>
                                <li>Never let roots sit in standing water</li>
                            </ul>
                            <div class="lifespan">⏱️ Bloom life: <strong>4–8 weeks</strong></div>
                        </div>
                    </div>

                    <div class="flower-card">
                        <div class="flower-header">
                            <div class="ficon">🌻</div>
                            <h4>Sunflowers</h4>
                            <div class="difficulty">Easy Care</div>
                        </div>
                        <div class="flower-body">
                            <ul>
                                <li>Cut stems at a 45° angle and remove all lower leaves</li>
                                <li>Prefer warm temperatures unlike most cut flowers</li>
                                <li>Change water daily — sunflowers are very thirsty</li>
                                <li>Keep stems long — they drink a lot of water</li>
                                <li>They'll naturally track light; rotate vase for even display</li>
                            </ul>
                            <div class="lifespan">⏱️ Vase life: <strong>6–12 days</strong></div>
                        </div>
                    </div>

                    <div class="flower-card">
                        <div class="flower-header">
                            <div class="ficon">💐</div>
                            <h4>Mixed Bouquets</h4>
                            <div class="difficulty">Moderate Care</div>
                        </div>
                        <div class="flower-body">
                            <ul>
                                <li>Check each variety's individual needs and balance</li>
                                <li>Remove flowers as they fade to extend others</li>
                                <li>Re-arrange remaining stems as numbers reduce</li>
                                <li>Use a wide-mouth vase to prevent overcrowding</li>
                                <li>Follow the needs of the most delicate flower in the mix</li>
                            </ul>
                            <div class="lifespan">⏱️ Vase life: <strong>5–10 days</strong></div>
                        </div>
                    </div>

                    <div class="flower-card">
                        <div class="flower-header">
                            <div class="ficon">🌺</div>
                            <h4>Lilies</h4>
                            <div class="difficulty">Easy Care</div>
                        </div>
                        <div class="flower-body">
                            <ul>
                                <li>Remove pollen-covered stamens to prevent staining</li>
                                <li>Keep away from pets — toxic to cats!</li>
                                <li>Cut stems at an angle; change water every 2 days</li>
                                <li>They open slowly — enjoy days of blooming</li>
                                <li>Remove individual spent blooms to encourage others</li>
                            </ul>
                            <div class="lifespan">⏱️ Vase life: <strong>10–14 days</strong></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB: Seasonal -->
            <div class="tab-panel" id="tab-seasons">
                <div class="guide-card" style="margin-bottom:30px;">
                    <h3>📅 What's Blooming Each Season</h3>
                    <div class="season-grid">
                        <div class="season-card">
                            <div class="season-header season-spring">
                                <div class="sicon">🌸</div>
                                <h4>Spring</h4>
                                <small>Mar – May</small>
                            </div>
                            <div class="season-body">
                                <span class="flower-tag">Tulips</span>
                                <span class="flower-tag">Peonies</span>
                                <span class="flower-tag">Cherry Blossoms</span>
                                <span class="flower-tag">Daffodils</span>
                                <span class="flower-tag">Lilacs</span>
                                <span class="flower-tag">Hyacinths</span>
                            </div>
                        </div>
                        <div class="season-card">
                            <div class="season-header season-summer">
                                <div class="sicon">☀️</div>
                                <h4>Summer</h4>
                                <small>Jun – Aug</small>
                            </div>
                            <div class="season-body">
                                <span class="flower-tag">Sunflowers</span>
                                <span class="flower-tag">Roses</span>
                                <span class="flower-tag">Dahlias</span>
                                <span class="flower-tag">Lavender</span>
                                <span class="flower-tag">Zinnias</span>
                                <span class="flower-tag">Hydrangeas</span>
                            </div>
                        </div>
                        <div class="season-card">
                            <div class="season-header season-autumn">
                                <div class="sicon">🍁</div>
                                <h4>Autumn</h4>
                                <small>Sep – Nov</small>
                            </div>
                            <div class="season-body">
                                <span class="flower-tag">Chrysanthemums</span>
                                <span class="flower-tag">Marigolds</span>
                                <span class="flower-tag">Asters</span>
                                <span class="flower-tag">Dahlias</span>
                                <span class="flower-tag">Salvia</span>
                                <span class="flower-tag">Sedum</span>
                            </div>
                        </div>
                        <div class="season-card">
                            <div class="season-header season-winter">
                                <div class="sicon">❄️</div>
                                <h4>Winter</h4>
                                <small>Dec – Feb</small>
                            </div>
                            <div class="season-body">
                                <span class="flower-tag">Poinsettias</span>
                                <span class="flower-tag">Amaryllis</span>
                                <span class="flower-tag">Holly</span>
                                <span class="flower-tag">Forced Tulips</span>
                                <span class="flower-tag">Cyclamen</span>
                                <span class="flower-tag">Hellebores</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="guide-card">
                    <h3>🌿 Seasonal Care Adjustments</h3>
                    <h4>Summer (Hot Weather)</h4>
                    <ul class="check-list">
                        <li>Change water more frequently — bacteria grow faster in heat</li>
                        <li>Keep flowers out of direct sunlight and in air-conditioned rooms</li>
                        <li>Refrigerate overnight to compensate for warm days</li>
                    </ul>
                    <h4>Winter (Cold Weather)</h4>
                    <ul class="check-list">
                        <li>Protect flowers during transport — even brief cold exposure causes damage</li>
                        <li>Keep away from cold drafts and exterior walls</li>
                        <li>Humidity is often lower in heated rooms — mist flowers more frequently</li>
                    </ul>
                </div>
            </div>

            <!-- TAB: Troubleshooting -->
            <div class="tab-panel" id="tab-troubleshoot">
                <div class="guide-card">
                    <h3>🔧 Common Problems & Solutions</h3>

                    <div class="accordion-item">
                        <button class="accordion-btn" onclick="toggleAccordion(this)">
                            <span>😔 Flowers wilting too fast</span><span class="arrow">⌄</span>
                        </button>
                        <div class="accordion-body">
                            <strong>Causes:</strong> Bacterial buildup, air in stems, too much heat, or insufficient water.<br><br>
                            <strong>Solutions:</strong>
                            <ul style="margin:10px 0 0 18px; line-height:2;">
                                <li>Re-cut stems at 45° and place immediately in fresh water</li>
                                <li>Change vase water completely with fresh cool water</li>
                                <li>Move to a cooler location away from direct sun and heat</li>
                                <li>Remove any decaying plant material from the vase</li>
                                <li>Add a flower food packet or a few drops of bleach</li>
                            </ul>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <button class="accordion-btn" onclick="toggleAccordion(this)">
                            <span>😵 Drooping flower heads</span><span class="arrow">⌄</span>
                        </button>
                        <div class="accordion-body">
                            <strong>Cause:</strong> Air bubbles are blocking water uptake in the stems.<br><br>
                            <strong>Solution:</strong> Re-cut stems <em>underwater</em> if possible, or immediately after cutting plunge into very deep water. For roses, wrap the entire bouquet in newspaper and submerge stems in deep water for 1–2 hours.
                        </div>
                    </div>

                    <div class="accordion-item">
                        <button class="accordion-btn" onclick="toggleAccordion(this)">
                            <span>💧 Cloudy, smelly water</span><span class="arrow">⌄</span>
                        </button>
                        <div class="accordion-body">
                            <strong>Cause:</strong> Bacteria growth from decomposing plant material or infrequent water changes.<br><br>
                            <strong>Solutions:</strong>
                            <ul style="margin:10px 0 0 18px; line-height:2;">
                                <li>Empty and clean the vase thoroughly with hot water and soap</li>
                                <li>Remove any leaves or stems below the waterline</li>
                                <li>Add a small drop of bleach (¼ tsp per quart of water) to future changes</li>
                                <li>Change water every 2 days minimum</li>
                            </ul>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <button class="accordion-btn" onclick="toggleAccordion(this)">
                            <span>🍂 Yellow or brown leaves</span><span class="arrow">⌄</span>
                        </button>
                        <div class="accordion-body">
                            <strong>Cause:</strong> Natural aging, overwatering, or leaves submerged in water.<br><br>
                            <strong>Solution:</strong> Remove yellowing leaves immediately with clean scissors. Leaves below the waterline should always be removed when arranging. This is normal as flowers age — it doesn't mean the blooms are done.
                        </div>
                    </div>

                    <div class="accordion-item">
                        <button class="accordion-btn" onclick="toggleAccordion(this)">
                            <span>🌸 Buds not opening</span><span class="arrow">⌄</span>
                        </button>
                        <div class="accordion-body">
                            <strong>Cause:</strong> Too cold, insufficient nutrients, or stems not absorbing water properly.<br><br>
                            <strong>Solutions:</strong>
                            <ul style="margin:10px 0 0 18px; line-height:2;">
                                <li>Move to a slightly warmer room (avoid extreme cold)</li>
                                <li>Re-cut stems and add flower food to encourage opening</li>
                                <li>Place in direct (but not harsh) morning light for a few hours</li>
                                <li>Gently warm water can also encourage buds to open faster</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB: DIY -->
            <div class="tab-panel" id="tab-diy">
                <div class="guide-card">
                    <h3>🧪 DIY Flower Food Recipes</h3>
                    <h4>Classic Recipe</h4>
                    <div style="background:#faf7ff; border-radius:14px; padding:22px; margin-bottom:20px;">
                        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:15px;">
                            <div style="text-align:center; background:white; padding:18px; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,.05);">
                                <div style="font-size:2rem; margin-bottom:6px;">💧</div>
                                <div style="font-weight:700; color:var(--dark);">1 Quart</div>
                                <div style="font-size:.8rem; color:var(--gray);">Warm Water</div>
                            </div>
                            <div style="text-align:center; background:white; padding:18px; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,.05);">
                                <div style="font-size:2rem; margin-bottom:6px;">🍋</div>
                                <div style="font-weight:700; color:var(--dark);">2 Tbsp</div>
                                <div style="font-size:.8rem; color:var(--gray);">Lemon Juice</div>
                            </div>
                            <div style="text-align:center; background:white; padding:18px; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,.05);">
                                <div style="font-size:2rem; margin-bottom:6px;">🍬</div>
                                <div style="font-weight:700; color:var(--dark);">1 Tbsp</div>
                                <div style="font-size:.8rem; color:var(--gray);">White Sugar</div>
                            </div>
                            <div style="text-align:center; background:white; padding:18px; border-radius:10px; box-shadow:0 2px 10px rgba(0,0,0,.05);">
                                <div style="font-size:2rem; margin-bottom:6px;">🧴</div>
                                <div style="font-weight:700; color:var(--dark);">½ Tsp</div>
                                <div style="font-size:.8rem; color:var(--gray);">Bleach</div>
                            </div>
                        </div>
                        <p style="margin-top:16px; color:#555; font-size:.88rem; line-height:1.8;">Mix all ingredients until dissolved. The <strong>lemon</strong> lowers pH so flowers absorb water better. The <strong>sugar</strong> feeds the blooms. The <strong>bleach</strong> prevents bacterial growth.</p>
                    </div>

                    <h4>Aspirin Recipe (Quick Fix)</h4>
                    <div style="background:#f0f8ff; border-radius:12px; padding:18px; margin-bottom:20px; color:#555; font-size:.9rem; line-height:1.8;">
                        Crush <strong>1 aspirin tablet</strong> and dissolve in 1 quart of water. Aspirin (salicylic acid) lowers the pH, helping water travel up stems more easily. Simple and very effective for roses.
                    </div>

                    <h4>Vodka Trick</h4>
                    <div style="background:#fff5e6; border-radius:12px; padding:18px; color:#555; font-size:.9rem; line-height:1.8;">
                        Add just <strong>a few drops of vodka</strong> to your vase water. The alcohol inhibits bacterial growth without harming the flowers. Don't add too much — just 2–3 drops is enough!
                    </div>

                    <div class="tip-box">
                        <div class="tip-label">♻️</div>
                        <div>
                            <strong>Sustainability Tip: Second Life for Old Blooms</strong>
                            <p>When flowers are past their prime, press and dry them for crafts, compost them for your garden, or dry them for potpourri. Nothing should go to waste!</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CTA -->
            <div style="background:linear-gradient(135deg,var(--primary),var(--secondary));border-radius:20px;padding:50px 40px;text-align:center;color:white;margin-top:40px;">
                <h2 style="font-size:1.9rem;font-weight:800;margin-bottom:12px;">Ready to Try These Tips?</h2>
                <p style="opacity:.9;margin-bottom:25px;">Browse our fresh collection and put your new knowledge to work!</p>
                <a href="products.php" style="background:white;color:var(--primary);padding:14px 35px;border-radius:25px;font-weight:700;text-decoration:none;font-size:1rem;transition:all .3s;display:inline-block;">🌸 Shop Fresh Flowers</a>
            </div>

        </div>
    </main>

    <?php include 'footer.php'; ?>

    <script>
    function showTab(id) {
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.getElementById('tab-' + id).classList.add('active');
        event.currentTarget.classList.add('active');
    }

    function toggleAccordion(btn) {
        const body = btn.nextElementSibling;
        const isOpen = btn.classList.contains('open');
        // Close all
        document.querySelectorAll('.accordion-btn').forEach(b => b.classList.remove('open'));
        document.querySelectorAll('.accordion-body').forEach(b => b.classList.remove('open'));
        // Open clicked if it wasn't already open
        if (!isOpen) { btn.classList.add('open'); body.classList.add('open'); }
    }
    </script>
</body>
</html>