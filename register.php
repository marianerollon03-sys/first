<?php
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

if (isset($_SESSION['admin_id'])) { header('Location: admin/dashboard.php'); exit(); }
if (isset($_SESSION['user_id']))  { header('Location: index.php');           exit(); }

$error         = '';
$post_name     = '';
$post_username = '';
$post_email    = '';
$post_phone    = '';

// ── AJAX: live username check ────────────────────────────────
if (isset($_GET['check_username'])) {
    header('Content-Type: application/json');
    $u = trim($_GET['check_username'] ?? '');
    if (strlen($u) < 3) { echo json_encode(['available'=>false,'msg'=>'Too short (min 3 chars)']); exit(); }
    if (!preg_match('/^[a-zA-Z0-9_\.]{3,30}$/', $u)) { echo json_encode(['available'=>false,'msg'=>'Letters, numbers, _ and . only']); exit(); }
    $conn = getDBConnection();
    $chk  = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $chk->bind_param("s",$u); $chk->execute(); $chk->store_result();
    $taken = $chk->num_rows > 0;
    $chk->close(); $conn->close();
    echo json_encode(['available'=>!$taken,'msg'=>$taken?'Username already taken':'Username available!']);
    exit();
}

// ── POST ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_name     = trim($_POST['full_name']       ?? '');
    $post_username = trim($_POST['username']        ?? '');
    $post_email    = trim($_POST['email']           ?? '');
    $post_phone    = trim($_POST['phone']           ?? '');
    $password      = $_POST['password']             ?? '';
    $confirm       = $_POST['confirm_password']     ?? '';
    $terms         = isset($_POST['terms']);

    if (empty($post_name) || empty($post_email) || empty($password) || empty($confirm)) {
        $error = 'Please fill in all fields.';
    } elseif (!filter_var($post_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!empty($post_username) && !preg_match('/^[a-zA-Z0-9_\.]{3,30}$/', $post_username)) {
        $error = 'Username: 3–30 chars, letters/numbers/_ and . only.';
    } elseif (!empty($post_phone) && !preg_match('/^[0-9\+\-\(\)\s]{7,20}$/', $post_phone)) {
        $error = 'Please enter a valid phone number.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } elseif (!$terms) {
        $error = 'You must agree to the Terms of Service.';
    } else {
        $conn = getDBConnection();
        if (!$conn) {
            $error = 'Database connection failed. Please try again.';
        } else {

            // ── Detect which columns actually exist in users table ──
            $col_res   = $conn->query("SHOW COLUMNS FROM `users`");
            $usr_cols  = [];
            while ($c = $col_res->fetch_assoc()) $usr_cols[] = $c['Field'];

            $has_username   = in_array('username',   $usr_cols);
            $has_phone      = in_array('phone',      $usr_cols);
            $has_created_at = in_array('created_at', $usr_cols);
            $has_full_name  = in_array('full_name',  $usr_cols);
            $has_name       = in_array('name',       $usr_cols);

            // Resolve name column
            $name_col = $has_full_name ? 'full_name' : ($has_name ? 'name' : null);

            // ── Check email duplicate ──
            $chk = $conn->prepare("SELECT id FROM `users` WHERE `email` = ? LIMIT 1");
            $chk->bind_param("s", $post_email);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) {
                $error = 'An account with this email already exists.';
                $chk->close();
            } else {
                $chk->close();

                // ── Check username duplicate (only if column exists & value given) ──
                if ($has_username && !empty($post_username)) {
                    $chku = $conn->prepare("SELECT id FROM `users` WHERE `username` = ? LIMIT 1");
                    $chku->bind_param("s", $post_username);
                    $chku->execute();
                    $chku->store_result();
                    if ($chku->num_rows > 0) {
                        $error = 'That username is already taken.';
                        $chku->close();
                    } else {
                        $chku->close();
                    }
                }

                if (empty($error)) {
                    // ── Build INSERT dynamically based on existing columns ──
                    $hashed  = password_hash($password, PASSWORD_DEFAULT);
                    $ins_cols = ['`email`', '`password`'];
                    $ins_vals = [$post_email, $hashed];
                    $ins_types = 'ss';

                    if ($name_col) {
                        $ins_cols[]  = "`{$name_col}`";
                        $ins_vals[]  = $post_name;
                        $ins_types  .= 's';
                    }
                    if ($has_username && !empty($post_username)) {
                        $ins_cols[]  = '`username`';
                        $ins_vals[]  = $post_username;
                        $ins_types  .= 's';
                    }
                    if ($has_phone && !empty($post_phone)) {
                        $ins_cols[]  = '`phone`';
                        $ins_vals[]  = $post_phone;
                        $ins_types  .= 's';
                    }
                    if ($has_created_at) {
                        $ins_cols[]  = '`created_at`';
                        $ins_vals[]  = date('Y-m-d H:i:s');
                        $ins_types  .= 's';
                    }

                    $sql  = "INSERT INTO `users` (" . implode(',', $ins_cols) . ") VALUES (" . implode(',', array_fill(0, count($ins_cols), '?')) . ")";
                    $stmt = $conn->prepare($sql);

                    if (!$stmt) {
                        $error = 'Registration error: ' . $conn->error;
                    } else {
                        $stmt->bind_param($ins_types, ...$ins_vals);

                        if ($stmt->execute()) {
                            $new_id = $conn->insert_id;
                            $stmt->close();
                            $conn->close();

                            // ── AUTO-LOGIN immediately after registration ──
                            session_regenerate_id(true);
                            $_SESSION['user_id']   = $new_id;
                            $_SESSION['full_name'] = $post_name;
                            $_SESSION['email']     = $post_email;
                            $_SESSION['username']  = $post_username;
                            $_SESSION['phone']     = $post_phone;
                            header('Location: index.php');
                            exit();
                        } else {
                            $error = 'Registration failed: ' . $stmt->error;
                            $stmt->close();
                            $conn->close();
                        }
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Create Account — Bloom Shop</title>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,wght@0,300;0,600;1,300&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

:root{
  --accent: #f0abca;
  --accent2:#a5b4fc;
  --mint:   #6ee7b7;
  --text:   #f4f0fb;
  --muted:  rgba(244,240,251,.42);
}

html,body{
  min-height:100vh;
  font-family:'DM Sans',sans-serif;
  background:#07050f;
  display:flex;align-items:center;justify-content:center;
  overflow-x:hidden;
}

/* ─── BACKGROUND ─── */
.scene{position:fixed;inset:0;z-index:0;overflow:hidden}
.mesh{
  position:absolute;inset:0;
  background:
    radial-gradient(ellipse 80% 60% at 15% 10%,  rgba(109,40,217,.55),  transparent 65%),
    radial-gradient(ellipse 70% 55% at 85% 85%,  rgba(190,24,93,.48),   transparent 65%),
    radial-gradient(ellipse 55% 50% at 55% 45%,  rgba(6,95,70,.38),     transparent 65%),
    radial-gradient(ellipse 45% 40% at 80% 18%,  rgba(99,102,241,.3),   transparent 65%);
  animation:meshShift 20s ease-in-out infinite alternate;
}
@keyframes meshShift{
  from{filter:blur(55px) brightness(1)}
  to  {filter:blur(68px) brightness(1.07) hue-rotate(15deg)}
}
.grid{
  position:absolute;inset:0;pointer-events:none;
  background-image:
    linear-gradient(rgba(255,255,255,.022) 1px,transparent 1px),
    linear-gradient(90deg,rgba(255,255,255,.022) 1px,transparent 1px);
  background-size:48px 48px;
  mask-image:radial-gradient(ellipse 70% 70% at 50% 50%,black 30%,transparent 100%);
}
.petal{position:fixed;pointer-events:none;animation:petalFloat linear infinite;opacity:0;z-index:1}
@keyframes petalFloat{
  0%  {transform:translateY(105vh) rotate(0deg)   scale(.6);opacity:0}
  8%  {opacity:.4}92%{opacity:.18}
  100%{transform:translateY(-8vh)  rotate(540deg) scale(1.1);opacity:0}
}

/* ─── CARD ─── */
.wrap{
  position:relative;z-index:10;
  width:min(640px,calc(100vw - 28px));
  padding:28px 0;
  animation:cardRise .7s cubic-bezier(.22,.82,.34,1) both;
}
@keyframes cardRise{
  from{opacity:0;transform:translateY(36px) scale(.96)}
  to  {opacity:1;transform:none}
}

.card{
  position:relative;
  background:rgba(255,255,255,.068);
  backdrop-filter:blur(52px) saturate(200%);
  -webkit-backdrop-filter:blur(52px) saturate(200%);
  border:1px solid rgba(255,255,255,.13);
  border-radius:24px;
  padding:48px 44px 44px;
  box-shadow:
    inset 0 1px 0 rgba(255,255,255,.16),
    inset 0 -1px 0 rgba(0,0,0,.1),
    0 0 0 1px rgba(255,255,255,.04),
    0 32px 64px rgba(0,0,0,.55),
    0 8px 24px  rgba(0,0,0,.35);
}
.card::before{
  content:'';position:absolute;top:0;left:12%;right:12%;height:1px;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.32),transparent);
  border-radius:1px;
}

/* ─── LOGO ─── */
.logo{display:flex;align-items:center;gap:11px;margin-bottom:28px}
.logo-mark{
  width:38px;height:38px;border-radius:11px;flex-shrink:0;
  background:linear-gradient(135deg,#a78bfa,#f472b6);
  display:flex;align-items:center;justify-content:center;font-size:1.15rem;
  box-shadow:0 4px 18px rgba(167,139,250,.42),inset 0 1px 0 rgba(255,255,255,.25);
}
.logo-text{
  font-family:'Fraunces',serif;font-size:1.55rem;font-weight:600;
  color:var(--text);letter-spacing:-.02em;line-height:1;
}
.logo-text em{font-style:italic;color:var(--accent);font-weight:300}

/* ─── HEADING ─── */
.title{
  font-family:'Fraunces',serif;font-size:2rem;font-weight:600;
  color:var(--text);line-height:1.12;margin-bottom:5px;letter-spacing:-.02em;
}
.sub{font-size:.82rem;color:var(--muted);margin-bottom:24px;line-height:1.65}
.sub a{color:var(--accent2);text-decoration:none;font-weight:500;transition:color .2s}
.sub a:hover{color:#fff}

/* ─── ALERTS ─── */
.alert{
  padding:11px 14px;border-radius:12px;margin-bottom:18px;
  font-size:.8rem;display:flex;align-items:flex-start;
  gap:9px;line-height:1.55;animation:alertIn .3s ease;
}
@keyframes alertIn{from{opacity:0;transform:translateY(-5px)}to{opacity:1;transform:none}}
.alert svg{flex-shrink:0;margin-top:1px}
.a-err{background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.22); color:#fca5a5}

/* ─── GRID ─── */
.g2{display:grid;grid-template-columns:1fr 1fr;gap:14px}

/* ─── FIELDS ─── */
.field{margin-bottom:0}
.lbl{
  display:block;font-size:.67rem;font-weight:500;
  letter-spacing:.11em;text-transform:uppercase;
  color:var(--muted);margin-bottom:7px;
}
.hint{font-size:.65rem;color:rgba(255,255,255,.18);margin-top:4px;line-height:1.5;transition:color .2s}
.hint.ok {color:var(--mint)}
.hint.err{color:#fca5a5}

.iw{position:relative}
.inp{
  width:100%;padding:12px 16px 12px 42px;
  background:rgba(255,255,255,.06);
  border:1px solid rgba(255,255,255,.1);
  border-radius:13px;
  font-family:'DM Sans',sans-serif;font-size:.89rem;color:var(--text);
  outline:none;transition:border-color .22s,background .22s,box-shadow .22s;
  -webkit-appearance:none;
}
.inp.has-eye{padding-right:42px}
.inp::placeholder{color:rgba(255,255,255,.17)}
.inp:focus{background:rgba(255,255,255,.1);border-color:rgba(165,180,252,.5);box-shadow:0 0 0 3px rgba(165,180,252,.1)}
.inp.v-ok {border-color:rgba(110,231,183,.55)}
.inp.v-err{border-color:rgba(239,68,68,.55)}

.ico{
  position:absolute;left:13px;top:50%;transform:translateY(-50%);
  color:rgba(255,255,255,.22);pointer-events:none;transition:color .22s;display:flex;
}
.inp:focus~.ico{color:var(--accent2)}
.inp.v-ok~.ico{color:var(--mint)}

/* status dot right side */
.vst{
  position:absolute;right:11px;top:50%;transform:translateY(-50%);
  font-size:.75rem;font-weight:700;pointer-events:none;opacity:0;transition:opacity .2s;
}
.vst.show{opacity:1}
.vst.ok {color:var(--mint)}
.vst.err{color:#fca5a5}

.eye{
  position:absolute;right:11px;top:50%;transform:translateY(-50%);
  background:none;border:none;cursor:pointer;
  color:rgba(255,255,255,.22);padding:4px;display:flex;transition:color .2s;
}
.eye:hover{color:rgba(255,255,255,.65)}

/* ─── PASSWORD STRENGTH ─── */
.bars{display:flex;gap:4px;margin-top:5px}
.bar{height:3px;flex:1;border-radius:3px;background:rgba(255,255,255,.1);transition:all .3s}
.bar.weak  {background:#ef4444}
.bar.fair  {background:#f97316}
.bar.good  {background:#eab308}
.bar.strong{background:var(--mint)}
.pw-lbl{font-size:.65rem;color:rgba(255,255,255,.28);margin-top:3px;transition:color .3s}

.match{font-size:.65rem;margin-top:4px}
.match.ok {color:var(--mint)}
.match.err{color:#fca5a5}

/* ─── TERMS ─── */
.terms{
  display:flex;align-items:flex-start;gap:10px;
  margin:18px 0 0;font-size:.79rem;color:var(--muted);
  cursor:pointer;user-select:none;line-height:1.5;
}
.terms input{width:14px;height:14px;accent-color:#a78bfa;cursor:pointer;flex-shrink:0;margin-top:2px}
.terms a{color:var(--accent2);font-weight:500;text-decoration:none}
.terms a:hover{color:#fff}

/* ─── BUTTON ─── */
.btn{
  width:100%;margin-top:20px;padding:14px 20px;
  background:linear-gradient(135deg,#7c3aed 0%,#be185d 100%);
  border:none;border-radius:13px;
  font-family:'DM Sans',sans-serif;font-size:.91rem;font-weight:500;
  color:#fff;cursor:pointer;letter-spacing:.025em;
  position:relative;overflow:hidden;
  transition:transform .22s,box-shadow .22s;
  box-shadow:0 8px 26px rgba(124,58,237,.38),inset 0 1px 0 rgba(255,255,255,.18);
  display:flex;align-items:center;justify-content:center;gap:9px;
}
.btn::before{
  content:'';position:absolute;inset:0;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.12),transparent);
  transform:translateX(-100%);transition:transform .55s;
}
.btn:hover::before{transform:translateX(100%)}
.btn:hover{transform:translateY(-2px);box-shadow:0 14px 34px rgba(124,58,237,.5),inset 0 1px 0 rgba(255,255,255,.18)}
.btn:active{transform:none}
.arrow{transition:transform .2s}
.btn:hover .arrow{transform:translateX(4px)}

/* ─── FOOTER ─── */
.footer{text-align:center;font-size:.81rem;color:var(--muted);margin-top:16px}
.footer a{color:var(--accent2);font-weight:500;text-decoration:none;transition:color .2s}
.footer a:hover{color:#fff}

/* ─── SPINNER ─── */
.spin{display:inline-block;width:11px;height:11px;border:2px solid rgba(255,255,255,.18);border-top-color:var(--accent2);border-radius:50%;animation:spinAnim .6s linear infinite;vertical-align:middle}
@keyframes spinAnim{to{transform:rotate(360deg)}}

/* ─── SECTION SPACER ─── */
.gap{margin-bottom:14px}

/* ─── STAGGER ─── */
.f{animation:fUp .52s cubic-bezier(.22,.82,.34,1) both}
@keyframes fUp{from{opacity:0;transform:translateY(13px)}to{opacity:1;transform:none}}

@media(max-width:560px){.g2{grid-template-columns:1fr}.card{padding:36px 24px 32px}}
</style>
</head>
<body>

<div class="scene">
  <div class="mesh"></div>
  <div class="grid"></div>
</div>

<script>
(function(){
  const e=['🌸','🌺','🌷','🌹','✿','❀','🌼'];
  for(let i=0;i<16;i++){
    const p=document.createElement('div');p.className='petal';
    p.textContent=e[i%e.length];
    p.style.cssText=`left:${Math.random()*100}vw;animation-duration:${14+Math.random()*14}s;animation-delay:${Math.random()*-28}s;font-size:${.7+Math.random()*.9}rem`;
    document.body.appendChild(p);
  }
})();
</script>

<div class="wrap">
<div class="card">

  <div class="logo f" style="animation-delay:.04s">
    <div class="logo-mark">🌸</div>
    <div class="logo-text">Bloom<em>Shop</em></div>
  </div>

  <div class="f" style="animation-delay:.08s">
    <div class="title">Create your account</div>
    <div class="sub">Already have one? <a href="login.php">Sign in →</a></div>
  </div>

  <?php if($error): ?>
  <div class="alert a-err f">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <span><?= htmlspecialchars($error) ?></span>
  </div>
  <?php endif; ?>

  <form method="POST" action="" novalidate>

    <!-- Row 1 -->
    <div class="g2 gap f" style="animation-delay:.12s">
      <div class="field">
        <label class="lbl">Full Name</label>
        <div class="iw">
          <input class="inp" type="text" name="full_name" placeholder="Your full name"
                 value="<?= htmlspecialchars($post_name) ?>" required autocomplete="name">
          <span class="ico"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
        </div>
      </div>

      <div class="field">
        <label class="lbl">Username</label>
        <div class="iw">
          <input class="inp" type="text" name="username" id="uname"
                 placeholder="e.g. rose_lover" maxlength="30"
                 value="<?= htmlspecialchars($post_username) ?>"
                 required autocomplete="username" oninput="checkUser(this.value)">
          <span class="ico"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg></span>
          <span class="vst" id="ust"></span>
        </div>
        <div class="hint" id="uhint">3–30 chars · letters, numbers, _ and . only</div>
      </div>
    </div>

    <!-- Row 2 -->
    <div class="g2 gap f" style="animation-delay:.16s">
      <div class="field">
        <label class="lbl">Email Address</label>
        <div class="iw">
          <input class="inp" type="email" name="email" placeholder="you@example.com"
                 value="<?= htmlspecialchars($post_email) ?>" required autocomplete="email">
          <span class="ico"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></span>
        </div>
      </div>
      <div class="field">
        <label class="lbl">Phone Number</label>
        <div class="iw">
          <input class="inp" type="tel" name="phone" placeholder="09123456789"
                 value="<?= htmlspecialchars($post_phone) ?>"
                 required autocomplete="tel" oninput="fmtPhone(this)">
          <span class="ico"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 13.5a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.6 2.69h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 10a16 16 0 0 0 6.06 6.06l.92-.92a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg></span>
        </div>
        <div class="hint">Format: 09123456789 or +63 912 345 6789</div>
      </div>
    </div>

    <!-- Row 3 -->
    <div class="g2 gap f" style="animation-delay:.2s">
      <div class="field">
        <label class="lbl">Password</label>
        <div class="iw">
          <input class="inp has-eye" type="password" name="password" id="pw1"
                 placeholder="Min. 8 characters" required autocomplete="new-password"
                 oninput="checkStrength(this.value);checkMatch()">
          <span class="ico"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
          <button type="button" class="eye" onclick="togglePwd('pw1','e1')"><svg id="e1" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
        </div>
        <div class="bars"><div class="bar" id="b1"></div><div class="bar" id="b2"></div><div class="bar" id="b3"></div><div class="bar" id="b4"></div></div>
        <div class="pw-lbl" id="pwlbl">At least 8 characters</div>
      </div>
      <div class="field">
        <label class="lbl">Confirm Password</label>
        <div class="iw">
          <input class="inp has-eye" type="password" name="confirm_password" id="pw2"
                 placeholder="Repeat password" required autocomplete="new-password"
                 oninput="checkMatch()">
          <span class="ico"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
          <button type="button" class="eye" onclick="togglePwd('pw2','e2')"><svg id="e2" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
        </div>
        <div class="match" id="matchMsg"></div>
      </div>
    </div>

    <!-- Terms -->
    <label class="terms f" style="animation-delay:.24s">
      <input type="checkbox" name="terms" <?= isset($_POST['terms'])?'checked':'' ?>>
      I agree to the <a href="terms.php" target="_blank">Terms of Service</a> and <a href="privacy.php" target="_blank">Privacy Policy</a>
    </label>

    <button type="submit" class="btn f" style="animation-delay:.28s">
      Create My Account
      <svg class="arrow" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
    </button>

  </form>

  <div class="footer f" style="animation-delay:.32s">
    Already have an account? <a href="login.php">Sign in here</a>
  </div>

</div>
</div>

<script>
/* ── Username check ── */
let uTimer=null;
function checkUser(v){
  const inp=document.getElementById('uname'),
        st=document.getElementById('ust'),
        h=document.getElementById('uhint');
  clearTimeout(uTimer);
  inp.classList.remove('v-ok','v-err');
  st.className='vst';st.textContent='';
  if(!v){h.className='hint';h.textContent='3–30 chars · letters, numbers, _ and . only';return}
  if(!/^[a-zA-Z0-9_\.]{0,30}$/.test(v)){
    inp.classList.add('v-err');h.className='hint err';h.textContent='✗ Letters, numbers, _ and . only';
    st.className='vst show err';st.textContent='✗';return;
  }
  if(v.length<3){h.className='hint';h.textContent=v.length+'/30 · need at least 3 characters';return}
  h.innerHTML='<span class="spin"></span> Checking…';st.className='vst show';st.innerHTML='<span class="spin"></span>';
  uTimer=setTimeout(()=>{
    fetch('register.php?check_username='+encodeURIComponent(v))
      .then(r=>r.json()).then(d=>{
        if(d.available){inp.classList.add('v-ok');h.className='hint ok';h.textContent='✓ '+d.msg;st.className='vst show ok';st.textContent='✓'}
        else{inp.classList.add('v-err');h.className='hint err';h.textContent='✗ '+d.msg;st.className='vst show err';st.textContent='✗'}
      }).catch(()=>{h.className='hint';h.textContent='3–30 chars · letters, numbers, _ and . only';st.className='vst'});
  },600);
}

/* ── Strength ── */
function checkStrength(v){
  const bs=['b1','b2','b3','b4'].map(id=>document.getElementById(id));
  const lbl=document.getElementById('pwlbl');
  let s=0;
  if(v.length>=8)s++;if(/[A-Z]/.test(v))s++;if(/[0-9]/.test(v))s++;if(/[^A-Za-z0-9]/.test(v))s++;
  const cls=['weak','fair','good','strong'],txt=['Too weak','Fair','Good','Strong 🔒'],col=['#ef4444','#f97316','#eab308','#6ee7b7'];
  bs.forEach((b,i)=>{b.className='bar';if(i<s&&v.length>0)b.classList.add(cls[s-1])});
  lbl.textContent=v.length===0?'At least 8 characters':(txt[s-1]||'Too weak');
  lbl.style.color=v.length===0?'rgba(255,255,255,.28)':(col[s-1]||'#ef4444');
}

/* ── Match ── */
function checkMatch(){
  const p1=document.getElementById('pw1').value,p2=document.getElementById('pw2').value,m=document.getElementById('matchMsg');
  if(!p2){m.textContent='';return}
  if(p1===p2){m.className='match ok';m.textContent='✓ Passwords match'}
  else{m.className='match err';m.textContent='✗ Passwords do not match'}
}

/* ── Phone ── */
function fmtPhone(i){i.value=i.value.replace(/[^0-9\+\-\(\)\s]/g,'')}

/* ── Eye toggle ── */
function togglePwd(iId,svgId){
  const i=document.getElementById(iId),s=document.getElementById(svgId);
  if(i.type==='password'){i.type='text';s.innerHTML='<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>'}
  else{i.type='password';s.innerHTML='<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>'}
}
</script>
</body>
</html>