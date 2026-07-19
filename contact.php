<?php
require_once 'config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us – Bloom Shop</title>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        body { font-family:'DM Sans',sans-serif; }

        /* ── Hero ── */
        .contact-hero {
            background: linear-gradient(135deg,#8a609b,#c8527a);
            border-radius: 20px; padding: 70px 40px; text-align: center;
            color: white; margin-bottom: 50px; position: relative; overflow: hidden;
        }
        .contact-hero::before {
            content:''; position:absolute; inset:0;
            background:url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none'%3E%3Cg fill='%23ffffff' fill-opacity='0.06'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
        }
        .contact-hero h1 { font-family:'Cormorant Garamond',serif; font-size:2.8rem; font-weight:700; margin-bottom:14px; position:relative; }
        .contact-hero p  { font-size:1.05rem; opacity:.88; position:relative; }

        /* ── Layout ── */
        .contact-grid {
            display: grid; grid-template-columns: 1fr 1.4fr;
            gap: 35px; align-items: start;
        }

        /* ── Info sidebar ── */
        .info-block {
            background: white; border-radius: 18px; padding: 35px;
            box-shadow: 0 4px 24px rgba(0,0,0,.07); margin-bottom: 22px;
        }
        .info-block h3 { font-family:'Cormorant Garamond',serif; font-size:1.4rem; color:#2d1f35; margin-bottom:22px; }

        .info-item { display:flex; gap:16px; align-items:flex-start; margin-bottom:24px; }
        .info-item:last-child { margin-bottom:0; }
        .info-icon {
            width:48px; height:48px; border-radius:14px;
            background: linear-gradient(135deg,#f5eafc,#fde8f0);
            display:flex; align-items:center; justify-content:center;
            font-size:1.35rem; flex-shrink:0;
        }
        .info-label { font-size:.75rem; font-weight:700; color:#7a6d80; text-transform:uppercase; letter-spacing:.1em; margin-bottom:3px; }
        .info-val   { font-size:.95rem; font-weight:600; color:#2d1f35; line-height:1.5; }
        .info-val a { color:#c8527a; text-decoration:none; }
        .info-val a:hover { text-decoration:underline; }

        .hours-grid { display:grid; grid-template-columns:1fr 1fr; gap:8px; }
        .hour-item  { background:#fafafa; border-radius:10px; padding:12px 14px; }
        .hour-day   { font-size:.75rem; color:#7a6d80; font-weight:600; text-transform:uppercase; letter-spacing:.06em; }
        .hour-time  { font-size:.88rem; font-weight:700; color:#2d1f35; margin-top:2px; }
        .badge-open { display:inline-block; background:#d4f8e4; color:#1a7a3a; font-size:.7rem; font-weight:700; padding:2px 8px; border-radius:20px; margin-left:6px; }

        .map-placeholder {
            background: linear-gradient(135deg,#f5eafc,#fde8f0);
            border-radius:14px; padding:50px 20px; text-align:center;
            border:2px dashed rgba(138,96,155,.3);
        }
        .map-placeholder .map-icon { font-size:3rem; margin-bottom:10px; }
        .map-placeholder p { color:#7a6d80; font-size:.9rem; }

        /* ── Form card ── */
        .form-card {
            background: white; border-radius: 18px; padding: 35px;
            box-shadow: 0 4px 24px rgba(0,0,0,.07);
        }
        .form-card h3 { font-family:'Cormorant Garamond',serif; font-size:1.4rem; color:#2d1f35; margin-bottom:24px; }

        /* ── Alert banners ── */
        .alert {
            padding: 14px 18px; border-radius: 12px;
            font-size: .9rem; margin-bottom: 22px; font-weight: 500;
            display: flex; align-items: flex-start; gap: 10px;
        }
        .alert-error   { background:#fde8ec; color:#b02040; border:1px solid #f5c0cc; }
        .alert-success { background:#e8f8ec; color:#1a7a3a; border:1px solid #b8e8c8; }
        .alert-icon { font-size:1.1rem; flex-shrink:0; margin-top:1px; }

        /* ── Form fields ── */
        .form-row { display:grid; grid-template-columns:1fr 1fr; gap:18px; }
        .fld { margin-bottom:18px; }
        .fld label {
            display:block; font-size:.78rem; font-weight:600; color:#2d1f35;
            margin-bottom:7px; text-transform:uppercase; letter-spacing:.06em;
        }
        .fld input, .fld textarea, .fld select {
            width:100%; padding:13px 16px;
            border:2px solid rgba(138,96,155,.18); border-radius:11px;
            font-size:.93rem; font-family:'DM Sans',sans-serif; color:#2d1f35;
            background:#fafafa; transition:all .25s; outline:none;
        }
        .fld input:focus,.fld textarea:focus,.fld select:focus {
            border-color:#c8527a; background:white;
            box-shadow:0 0 0 4px rgba(200,82,122,.1);
        }
        .fld input.error,.fld textarea.error,.fld select.error {
            border-color:#e74c3c;
            box-shadow:0 0 0 4px rgba(231,76,60,.1);
        }
        .fld textarea { min-height:130px; resize:vertical; }
        .fld select { cursor:pointer; }

        /* ── Send button ── */
        .send-btn {
            width:100%; padding:16px; margin-top:4px;
            background: linear-gradient(135deg,#c8527a,#8a609b); color:white;
            border:none; border-radius:12px; font-size:1rem; font-weight:700;
            font-family:'DM Sans',sans-serif; cursor:pointer; transition:all .3s;
            position:relative; overflow:hidden; display:flex;
            align-items:center; justify-content:center; gap:10px;
        }
        .send-btn::before {
            content:''; position:absolute; top:0; left:-100%; width:100%; height:100%;
            background:linear-gradient(90deg,transparent,rgba(255,255,255,.2),transparent);
            transition:left .5s;
        }
        .send-btn:hover:not(:disabled)::before { left:100%; }
        .send-btn:hover:not(:disabled) { transform:translateY(-2px); box-shadow:0 12px 30px rgba(200,82,122,.4); }
        .send-btn:disabled { opacity:.7; cursor:not-allowed; }

        .spinner {
            width:18px; height:18px; border:3px solid rgba(255,255,255,.4);
            border-top-color:white; border-radius:50%; animation:spin .7s linear infinite;
            display:none; flex-shrink:0;
        }
        @keyframes spin { to { transform:rotate(360deg); } }
        .send-btn.loading .spinner { display:block; }

        /* ── Success state ── */
        .success-state {
            display:none; text-align:center; padding:40px 20px;
        }
        .success-state .success-icon { font-size:4rem; margin-bottom:16px; animation:popIn .4s cubic-bezier(.25,.46,.45,.94); }
        @keyframes popIn { from{transform:scale(0);opacity:0} to{transform:scale(1);opacity:1} }
        .success-state h3 { font-family:'Cormorant Garamond',serif; font-size:1.8rem; color:#2d1f35; margin-bottom:10px; }
        .success-state p  { color:#7a6d80; font-size:.95rem; margin-bottom:24px; }
        .send-another { 
            background:none; border:2px solid rgba(138,96,155,.3); border-radius:10px;
            padding:10px 22px; color:#8a609b; font-family:'DM Sans',sans-serif;
            font-weight:600; font-size:.9rem; cursor:pointer; transition:all .22s;
        }
        .send-another:hover { border-color:#8a609b; background:#f5eafc; }

        @media(max-width:860px) { .contact-grid { grid-template-columns:1fr; } }
        @media(max-width:520px) { .form-row { grid-template-columns:1fr; } .hours-grid { grid-template-columns:1fr; } }
    </style>
</head>
<body>
<?php include 'header.php'; ?>

<main>
<div class="container">

    <div class="contact-hero">
        <h1>💬 Get in Touch</h1>
        <p>We'd love to hear from you. Send us a message and we'll respond within 24 hours.</p>
    </div>

    <div class="contact-grid">

        <!-- ── Left: Info ── -->
        <div>
            <div class="info-block">
                <h3>Contact Information</h3>
                <div class="info-item">
                    <div class="info-icon">📍</div>
                    <div>
                        <div class="info-label">Address</div>
                        <div class="info-val"><?php echo SITE_ADDRESS; ?></div>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-icon">📞</div>
                    <div>
                        <div class="info-label">Phone</div>
                        <div class="info-val"><a href="tel:<?php echo SITE_PHONE; ?>"><?php echo SITE_PHONE; ?></a></div>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-icon">✉️</div>
                    <div>
                        <div class="info-label">Email</div>
                        <div class="info-val"><a href="mailto:<?php echo SITE_EMAIL; ?>"><?php echo SITE_EMAIL; ?></a></div>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-icon">📱</div>
                    <div>
                        <div class="info-label">GCash</div>
                        <div class="info-val"><?php echo GCASH_NUMBER; ?> · <?php echo GCASH_NAME; ?></div>
                    </div>
                </div>
            </div>

            <div class="info-block">
                <h3>🕐 Business Hours</h3>
                <div class="hours-grid">
                    <div class="hour-item">
                        <div class="hour-day">Mon – Fri <span class="badge-open">Open</span></div>
                        <div class="hour-time">8:00 AM – 7:00 PM</div>
                    </div>
                    <div class="hour-item">
                        <div class="hour-day">Saturday <span class="badge-open">Open</span></div>
                        <div class="hour-time">9:00 AM – 6:00 PM</div>
                    </div>
                    <div class="hour-item">
                        <div class="hour-day">Sunday</div>
                        <div class="hour-time" style="color:#c8527a;">10:00 AM – 4:00 PM</div>
                    </div>
                    <div class="hour-item">
                        <div class="hour-day">Holidays</div>
                        <div class="hour-time" style="color:#7a6d80;">By appointment</div>
                    </div>
                </div>
            </div>

            <div class="map-placeholder">
                <div class="map-icon">🗺️</div>
                <p><strong>Find us on the map</strong><br>123 Flower Street, Garden City</p>
            </div>
        </div>

        <!-- ── Right: Form ── -->
        <div class="form-card">
            <h3>✉️ Send Us a Message</h3>

            <!-- Alert area (JS-driven) -->
            <div id="alertBox" style="display:none;"></div>

            <!-- Form -->
            <div id="formWrap">
                <form id="contactForm" novalidate>
                    <div class="form-row">
                        <div class="fld">
                            <label for="c_name">Your Name *</label>
                            <input type="text" id="c_name" name="name" placeholder="Maria Santos" required maxlength="100">
                        </div>
                        <div class="fld">
                            <label for="c_phone">Phone Number</label>
                            <input type="tel" id="c_phone" name="phone" placeholder="+63 9XX XXX XXXX" maxlength="30">
                        </div>
                    </div>

                    <div class="fld">
                        <label for="c_email">Email Address *</label>
                        <input type="email" id="c_email" name="email" placeholder="you@example.com" required maxlength="150">
                    </div>

                    <div class="fld">
                        <label for="c_subject">Subject *</label>
                        <select id="c_subject" name="subject" required>
                            <option value="" disabled selected>Select a subject…</option>
                            <option value="Order Inquiry">🛍️ Order Inquiry</option>
                            <option value="Product Question">🌸 Product Question</option>
                            <option value="Delivery Issue">🚚 Delivery Issue</option>
                            <option value="Refund / Return">🔄 Refund / Return</option>
                            <option value="GCash Payment">📱 GCash Payment</option>
                            <option value="Custom Order">🎨 Custom Order</option>
                            <option value="Other">💬 Other</option>
                        </select>
                    </div>

                    <div class="fld">
                        <label for="c_message">Your Message *</label>
                        <textarea id="c_message" name="message" placeholder="Tell us how we can help you…" required maxlength="2000"></textarea>
                    </div>

                    <button type="submit" class="send-btn" id="sendBtn">
                        <div class="spinner" id="btnSpinner"></div>
                        <span id="btnText">Send Message 💌</span>
                    </button>
                </form>
            </div>

            <!-- Success state (shown after submit) -->
            <div class="success-state" id="successState">
                <div class="success-icon">🌸</div>
                <h3>Message Sent!</h3>
                <p id="successName"></p>
                <p>We'll get back to you within 24 hours.</p>
                <button class="send-another" onclick="resetForm()">Send Another Message</button>
            </div>
        </div>

    </div>
</div>
</main>

<?php include 'footer.php'; ?>

<script>
var form    = document.getElementById('contactForm');
var alertBox = document.getElementById('alertBox');
var sendBtn = document.getElementById('sendBtn');
var btnText = document.getElementById('btnText');
var spinner = document.getElementById('btnSpinner');

form.addEventListener('submit', function(e) {
    e.preventDefault();

    // Clear previous errors
    alertBox.style.display = 'none';
    document.querySelectorAll('.fld input, .fld textarea, .fld select').forEach(function(el) {
        el.classList.remove('error');
    });

    // Client-side validation
    var name    = document.getElementById('c_name').value.trim();
    var email   = document.getElementById('c_email').value.trim();
    var subject = document.getElementById('c_subject').value;
    var message = document.getElementById('c_message').value.trim();
    var errors  = [];

    if (!name)    { errors.push('Name is required.');    document.getElementById('c_name').classList.add('error'); }
    if (!email)   { errors.push('Email is required.');   document.getElementById('c_email').classList.add('error'); }
    else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { errors.push('Please enter a valid email address.'); document.getElementById('c_email').classList.add('error'); }
    if (!subject) { errors.push('Please select a subject.'); document.getElementById('c_subject').classList.add('error'); }
    if (!message) { errors.push('Message cannot be empty.'); document.getElementById('c_message').classList.add('error'); }

    if (errors.length) {
        showAlert('error', '⚠️ ' + errors[0]);
        return;
    }

    // Loading state
    sendBtn.disabled = true;
    sendBtn.classList.add('loading');
    btnText.textContent = 'Sending…';

    // Build form data
    var data = new FormData(form);

    fetch('contact_send.php', {
        method: 'POST',
        body: data
    })
    .then(function(r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
    })
    .then(function(res) {
        if (res.success) {
            document.getElementById('formWrap').style.display = 'none';
            document.getElementById('successName').textContent = 'Thank you, ' + name + '! Your message has been received.';
            document.getElementById('successState').style.display = 'block';
        } else {
            showAlert('error', '⚠️ ' + (res.message || 'Something went wrong. Please try again.'));
            resetBtn();
        }
    })
    .catch(function() {
        showAlert('error', '⚠️ Network error. Please check your connection and try again.');
        resetBtn();
    });
});

function showAlert(type, msg) {
    alertBox.className = 'alert alert-' + (type === 'error' ? 'error' : 'success');
    alertBox.innerHTML = msg;
    alertBox.style.display = 'flex';
    alertBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

function resetBtn() {
    sendBtn.disabled = false;
    sendBtn.classList.remove('loading');
    btnText.textContent = 'Send Message 💌';
}

function resetForm() {
    form.reset();
    alertBox.style.display = 'none';
    document.getElementById('formWrap').style.display = 'block';
    document.getElementById('successState').style.display = 'none';
    resetBtn();
}
</script>
</body>
</html>