<?php
// ============================================================
// login.php — Bloom Shop
// ONE login form → users go to index.php, admins to admin/dashboard.php
// ============================================================
require_once 'config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

// Already logged in — redirect immediately
if (isset($_SESSION['admin_id'])) { header('Location: admin/dashboard.php'); exit(); }
if (isset($_SESSION['user_id']))  { header('Location: index.php');           exit(); }

// ── DEBUG MODE ────────────────────────────────────────────────
// Set to true temporarily to see exactly what's happening.
// Set back to false in production!
define('LOGIN_DEBUG', false); // debug off — clean production login

$error   = '';
$success = '';
$debug   = [];

if (isset($_GET['logged_out'])) $success = 'You have been signed out successfully.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $input    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($input) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        $conn = getDBConnection();

        // ===========================================================
        // STEP 1 — Inspect the admins table structure at runtime
        // ===========================================================
        $admins_table_exists = false;
        $admin_columns       = [];

        $tbl = $conn->query("SHOW TABLES LIKE 'admins'");
        if ($tbl && $tbl->num_rows > 0) {
            $admins_table_exists = true;
            $cols = $conn->query("SHOW COLUMNS FROM `admins`");
            while ($row = $cols->fetch_assoc()) {
                $admin_columns[] = $row['Field'];
            }
        }

        if (LOGIN_DEBUG) {
            $debug[] = 'admins table exists: ' . ($admins_table_exists ? 'YES' : 'NO');
            $debug[] = 'admins columns: ' . implode(', ', $admin_columns);
        }

        // ===========================================================
        // STEP 2 — Build a safe query based on actual columns present
        // ===========================================================
        $admin_logged_in = false;

        if ($admins_table_exists && in_array('password', $admin_columns)) {

            // Identify the login identifier column (prefer email, fallback username)
            $id_cols = [];
            if (in_array('email',    $admin_columns)) $id_cols[] = 'email';
            if (in_array('username', $admin_columns)) $id_cols[] = 'username';
            if (empty($id_cols)) $id_cols[] = 'email'; // last resort

            // Identify the name column to store in session
            $name_col = 'id'; // fallback
            foreach (['full_name','name','username','email'] as $nc) {
                if (in_array($nc, $admin_columns)) { $name_col = $nc; break; }
            }

            // Build WHERE  e.g.  email = ? OR username = ?
            $placeholders = implode(' OR ', array_map(fn($c) => "`$c` = ?", $id_cols));
            $types        = str_repeat('s', count($id_cols));
            $params       = array_fill(0, count($id_cols), $input);

            // SELECT only columns that actually exist
            $select_cols = ['id', 'password'];
            foreach (['username','full_name','name','email'] as $sc) {
                if (in_array($sc, $admin_columns) && !in_array($sc, $select_cols)) {
                    $select_cols[] = $sc;
                }
            }
            $select_str = implode(', ', array_map(fn($c) => "`$c`", $select_cols));

            $sql  = "SELECT {$select_str} FROM `admins` WHERE {$placeholders} LIMIT 1";
            $stmt = $conn->prepare($sql);

            if (LOGIN_DEBUG) {
                $debug[] = "Admin SQL: $sql";
                $debug[] = "Params: " . implode(', ', $params);
            }

            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $admin = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (LOGIN_DEBUG) {
                    $debug[] = 'Admin row found: ' . ($admin ? 'YES' : 'NO');
                    if ($admin) {
                        $debug[] = 'password_verify result: ' . (password_verify($password, $admin['password']) ? 'PASS' : 'FAIL');
                        $debug[] = 'Hash in DB: ' . substr($admin['password'], 0, 20) . '...';
                        // Check if password might be stored as plain text (legacy)
                        $debug[] = 'Plain text match: ' . ($admin['password'] === $password ? 'YES' : 'NO');
                        $debug[] = 'MD5 match: '        . ($admin['password'] === md5($password) ? 'YES' : 'NO');
                        $debug[] = 'SHA1 match: '       . ($admin['password'] === sha1($password) ? 'YES' : 'NO');
                    }
                }

                if ($admin) {
                    // Try password_verify first (bcrypt / PASSWORD_DEFAULT)
                    $pw_ok = password_verify($password, $admin['password']);

                    // Fallback: plain text (insecure but some old systems use it)
                    if (!$pw_ok && $admin['password'] === $password) $pw_ok = true;

                    // Fallback: MD5 (legacy)
                    if (!$pw_ok && $admin['password'] === md5($password)) $pw_ok = true;

                    // Fallback: SHA1 (legacy)
                    if (!$pw_ok && $admin['password'] === sha1($password)) $pw_ok = true;

                    if ($pw_ok) {
                        session_regenerate_id(true);
                        $_SESSION['admin_id']       = $admin['id'];
                        $_SESSION['admin_username'] = $admin['username']  ?? $admin['email']     ?? 'admin';
                        $_SESSION['admin_name']     = $admin['full_name'] ?? $admin['name']      ??
                                                      $admin['username']  ?? $admin['email']     ?? 'Administrator';
                        $admin_logged_in = true;
                    }
                }
            } else {
                if (LOGIN_DEBUG) $debug[] = 'prepare() failed: ' . $conn->error;
            }
        }

        if ($admin_logged_in) {
            header('Location: admin/dashboard.php');
            exit();
        }

        // ===========================================================
        // STEP 3 — Check users table (email OR username)
        // ===========================================================
        $user_logged_in = false;

        // Detect what columns users table actually has
        $ucol_res = $conn->query("SHOW COLUMNS FROM `users`");
        $usr_cols = [];
        while ($uc = $ucol_res->fetch_assoc()) $usr_cols[] = $uc['Field'];

        $uname_col = in_array('full_name', $usr_cols) ? 'full_name'
                   : (in_array('name', $usr_cols) ? 'name' : null);
        $uuser_col = in_array('username', $usr_cols) ? 'username' : null;

        $u_select = 'id, email, password';
        if ($uname_col) $u_select .= ", `{$uname_col}` AS full_name";
        if ($uuser_col) $u_select .= ", `{$uuser_col}` AS username";

        // Match by email, or also by username if column exists
        if ($uuser_col) {
            $u_where  = '(`email` = ? OR `' . $uuser_col . '` = ?)';
            $u_types  = 'ss';
            $u_params = [$input, $input];
        } else {
            $u_where  = '`email` = ?';
            $u_types  = 's';
            $u_params = [$input];
        }

        $stmt = $conn->prepare("SELECT {$u_select} FROM `users` WHERE {$u_where} LIMIT 1");
        if ($stmt) {
            $stmt->bind_param($u_types, ...$u_params);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['full_name'] = $user['full_name'] ?? '';
                $_SESSION['email']     = $user['email'];
                $_SESSION['username']  = $user['username']  ?? '';
                $user_logged_in = true;
            }
        }

        if ($user_logged_in) {
            $redirect = $_GET['redirect'] ?? '';
            if (empty($redirect) || preg_match('/^https?:\/\//i', $redirect)) $redirect = 'index.php';
            header('Location: ' . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8'));
            exit();
        }

        // Neither matched
        $error = 'Invalid email or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign In &ndash; Bloom Shop</title>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,500;0,700;1,500&family=Nunito:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
    --pink:   #f472b6;
    --violet: #a78bfa;
    --mint:   #6ee7b7;
}

html, body {
    height: 100%;
    font-family: 'Nunito', sans-serif;
    overflow: hidden;
}

.bg-fixed {
    position: fixed; inset: 0; z-index: 0;
    background: linear-gradient(145deg,
        #0b0820 0%, #160830 22%, #0c1840 44%,
        #082240 60%, #0b3028 78%, #160830 100%);
    overflow: hidden;
}
.orb {
    position: absolute; border-radius: 50%;
    filter: blur(90px); pointer-events: none;
    animation: drift ease-in-out infinite alternate;
}
.orb-1 { width:600px;height:600px;background:radial-gradient(circle,rgba(167,139,250,.5),transparent 65%);top:-160px;left:-100px;animation-duration:16s; }
.orb-2 { width:500px;height:500px;background:radial-gradient(circle,rgba(251,113,133,.4),transparent 65%);bottom:-100px;right:-80px;animation-duration:12s;animation-delay:-5s; }
.orb-3 { width:380px;height:380px;background:radial-gradient(circle,rgba(56,189,248,.3),transparent 65%);top:40%;left:50%;animation-duration:18s;animation-delay:-9s; }
@keyframes drift { from{transform:translate(0,0) scale(1);} to{transform:translate(50px,40px) scale(1.1);} }
.bg-grid {
    position:absolute; inset:0; pointer-events:none;
    background-image:
        linear-gradient(rgba(255,255,255,.015) 1px,transparent 1px),
        linear-gradient(90deg,rgba(255,255,255,.015) 1px,transparent 1px);
    background-size:52px 52px;
}

.page-wrap {
    position: relative; z-index: 10;
    height: 100vh;
    display: flex; align-items: center; justify-content: center;
    padding: 20px;
}

.card {
    width: 100%; max-width: 440px;
    padding: 48px 44px 44px;
    background: rgba(15, 10, 40, 0.55);
    backdrop-filter: blur(28px) saturate(160%);
    -webkit-backdrop-filter: blur(28px) saturate(160%);
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 28px;
    box-shadow:
        0 8px 32px rgba(0,0,0,.5),
        0 40px 80px rgba(0,0,0,.3),
        inset 0 1px 0 rgba(255,255,255,.18),
        inset 0 -1px 0 rgba(255,255,255,.04);
    animation: cardIn .65s .05s cubic-bezier(.22,.82,.34,1) both;
    position: relative; overflow: hidden;
}
.card::before {
    content: '';
    position: absolute; top:0; left:0; right:0; height:1px;
    background: linear-gradient(90deg, transparent, rgba(167,139,250,.5), transparent);
}
@keyframes cardIn {
    from { opacity:0; transform:translateY(36px) scale(.96); }
    to   { opacity:1; transform:none; }
}

.logo { display:flex; align-items:center; gap:11px; margin-bottom:32px; }
.logo-icon {
    width:42px; height:42px; border-radius:12px;
    background:linear-gradient(135deg,var(--violet),var(--pink));
    display:flex; align-items:center; justify-content:center;
    font-size:1.3rem; flex-shrink:0;
    box-shadow:0 6px 20px rgba(167,139,250,.45);
}
.logo-text {
    font-family:'Playfair Display',serif;
    font-size:1.55rem; font-weight:700;
    color:#fff; letter-spacing:-.3px; line-height:1;
}
.logo-text em { font-style:normal; color:var(--violet); }
.logo-sub {
    font-size:.58rem; font-weight:700; letter-spacing:.22em;
    text-transform:uppercase; color:rgba(255,255,255,.28); margin-top:3px;
}

.eyebrow {
    font-size:.66rem; font-weight:700; letter-spacing:.2em;
    text-transform:uppercase; color:var(--violet); margin-bottom:6px;
    display:flex; align-items:center; gap:8px;
}
.eyebrow::before { content:''; width:18px; height:2px; background:currentColor; border-radius:2px; }
.heading {
    font-family:'Playfair Display',serif;
    font-size:2rem; font-weight:700; color:#fff;
    line-height:1.15; margin-bottom:24px;
}

.alert {
    padding:11px 14px; border-radius:11px; margin-bottom:18px;
    font-size:.83rem; font-weight:500;
    display:flex; align-items:flex-start; gap:10px;
    animation:alertIn .3s ease; line-height:1.6;
    backdrop-filter:blur(10px);
}
@keyframes alertIn { from{opacity:0;transform:translateY(-5px);}to{opacity:1;transform:none;} }
.alert-error   { background:rgba(239,68,68,.13);   border:1px solid rgba(239,68,68,.28);   color:#fca5a5; }
.alert-success { background:rgba(110,231,183,.1);  border:1px solid rgba(110,231,183,.22); color:#6ee7b7; }
.alert-debug   { background:rgba(250,204,21,.08);  border:1px solid rgba(250,204,21,.25);  color:#fde047;
                 font-family:monospace; font-size:.75rem; flex-direction:column; gap:4px; }

.field { margin-bottom:16px; }
.field-lbl {
    display:block; font-size:.67rem; font-weight:700;
    letter-spacing:.13em; text-transform:uppercase;
    color:rgba(255,255,255,.36); margin-bottom:6px;
}
.inp-wrap { position:relative; }
.inp {
    width:100%; padding:13px 16px 13px 46px;
    background:rgba(255,255,255,.07);
    border:1px solid rgba(255,255,255,.12);
    border-radius:13px;
    font-family:'Nunito',sans-serif; font-size:.93rem; color:#fff;
    outline:none; backdrop-filter:blur(8px);
    transition:all .3s; -webkit-appearance:none;
}
.inp::placeholder { color:rgba(255,255,255,.2); }
.inp:focus {
    background:rgba(255,255,255,.12);
    border-color:rgba(167,139,250,.55);
    box-shadow:0 0 0 4px rgba(167,139,250,.1), inset 0 1px 0 rgba(255,255,255,.07);
}
.inp-ico {
    position:absolute; left:15px; top:50%; transform:translateY(-50%);
    color:rgba(255,255,255,.26); pointer-events:none; transition:color .3s;
}
.inp:focus ~ .inp-ico { color:var(--violet); }
.eye-btn {
    position:absolute; right:13px; top:50%; transform:translateY(-50%);
    background:none; border:none; cursor:pointer;
    color:rgba(255,255,255,.26); padding:4px;
    display:flex; transition:color .2s;
}
.eye-btn:hover { color:rgba(255,255,255,.7); }

.field-row { display:flex; justify-content:space-between; align-items:center; margin-top:9px; }
.remember {
    display:flex; align-items:center; gap:7px;
    font-size:.8rem; color:rgba(255,255,255,.33); cursor:pointer; user-select:none;
}
.remember input[type="checkbox"] { width:14px; height:14px; accent-color:var(--violet); cursor:pointer; }
.forgot { font-size:.8rem; color:rgba(167,139,250,.8); font-weight:600; text-decoration:none; transition:color .2s; }
.forgot:hover { color:#fff; }

.submit {
    width:100%; margin-top:24px; padding:14px 22px;
    background:linear-gradient(135deg,var(--violet),var(--pink));
    border:none; border-radius:13px;
    font-family:'Nunito',sans-serif; font-size:.93rem; font-weight:700;
    letter-spacing:.05em; color:#fff;
    cursor:pointer; position:relative; overflow:hidden;
    transition:all .3s;
    box-shadow:0 8px 28px rgba(167,139,250,.38), inset 0 1px 0 rgba(255,255,255,.16);
    display:flex; align-items:center; justify-content:center; gap:10px;
}
.submit::before {
    content:''; position:absolute; inset:0;
    background:linear-gradient(90deg,transparent,rgba(255,255,255,.13),transparent);
    transform:translateX(-100%); transition:transform .55s;
}
.submit:hover::before { transform:translateX(100%); }
.submit:hover { transform:translateY(-2px); box-shadow:0 14px 38px rgba(167,139,250,.5), inset 0 1px 0 rgba(255,255,255,.16); }
.submit:active { transform:none; }
.arrow { display:inline-block; transition:transform .2s; flex-shrink:0; }
.submit:hover .arrow { transform:translateX(5px); }

.register-row {
    text-align:center; margin-top:22px;
    font-size:.83rem; color:rgba(255,255,255,.28);
}
.register-row a { color:rgba(167,139,250,.88); font-weight:600; text-decoration:none; transition:color .2s; }
.register-row a:hover { color:#fff; }

.s { animation:sUp .5s cubic-bezier(.22,.82,.34,1) both; }
@keyframes sUp { from{opacity:0;transform:translateY(16px);}to{opacity:1;transform:none;} }
</style>
</head>
<body>

<div class="bg-fixed">
    <div class="orb orb-1"></div>
    <div class="orb orb-2"></div>
    <div class="orb orb-3"></div>
    <div class="bg-grid"></div>
</div>

<div class="page-wrap">
<div class="card">

    <div class="logo s" style="animation-delay:.08s">
        <div class="logo-icon">🌸</div>
        <div>
            <div class="logo-text">Bloom<em>Shop</em></div>
            <div class="logo-sub">Fresh &middot; Seasonal &middot; Loved</div>
        </div>
    </div>

    <div class="s" style="animation-delay:.12s">
        <div class="eyebrow">Welcome back</div>
        <div class="heading">Sign in to your account</div>
    </div>

    <?php if (!empty($debug)): ?>
    <div class="alert alert-debug s">
        <strong>🔍 DEBUG OUTPUT (disable LOGIN_DEBUG when done)</strong>
        <?php foreach ($debug as $d): ?>
            <div>&rsaquo; <?php echo htmlspecialchars($d); ?></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error s">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;margin-top:1px"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?php echo htmlspecialchars($error); ?>
    </div>
    <?php endif; ?>

    <?php if ($success): ?>
    <div class="alert alert-success s">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;margin-top:1px"><polyline points="20 6 9 17 4 12"/></svg>
        <?php echo htmlspecialchars($success); ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="">

        <div class="field s" style="animation-delay:.18s">
            <label class="field-lbl">Email or Username</label>
            <div class="inp-wrap">
                <input type="text" name="email" class="inp"
                       placeholder="Email or username"
                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                       required autocomplete="username">
                <svg class="inp-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                    <polyline points="22,6 12,13 2,6"/>
                </svg>
            </div>
        </div>

        <div class="field s" style="animation-delay:.24s">
            <label class="field-lbl">Password</label>
            <div class="inp-wrap">
                <input type="password" name="password" class="inp" id="pwdInp"
                       placeholder="Enter your password"
                       required autocomplete="current-password">
                <svg class="inp-ico" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
                <button type="button" class="eye-btn" onclick="togglePwd()" aria-label="Show/hide password">
                    <svg id="eyeSvg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </button>
            </div>
            <div class="field-row">
                <label class="remember">
                    <input type="checkbox" name="remember"> Remember me
                </label>
                <a href="forgot-password.php" class="forgot">Forgot password?</a>
            </div>
        </div>

        <button type="submit" class="submit s" style="animation-delay:.3s">
            <span>Sign In</span>
            <svg class="arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="5" y1="12" x2="19" y2="12"/>
                <polyline points="12 5 19 12 12 19"/>
            </svg>
        </button>

    </form>

    <div class="register-row s" style="animation-delay:.36s">
        Don't have an account? <a href="register.php">Create one free &rarr;</a>
    </div>

</div>
</div>

<script>
function togglePwd() {
    var inp = document.getElementById('pwdInp');
    var ico = document.getElementById('eyeSvg');
    if (inp.type === 'password') {
        inp.type = 'text';
        ico.innerHTML = '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>';
    } else {
        inp.type = 'password';
        ico.innerHTML = '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
    }
}
</script>
</body>
</html>