<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    if ($email === '' || $password === '') {
        $error = 'Enter your email address and password to continue.';
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE email=? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'The email address or password is incorrect. Check your details and try again.';
        } elseif ($user['account_status'] !== 'active') {
            $error = $user['account_status'] === 'pending_activation' ? 'Your account is pending activation. Please contact the HOD.' : 'Your account is inactive. Please contact the HOD.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['auth_expires_at'] = !empty($_POST['remember_session']) ? time() + (14 * 86400) : time() + (8 * 3600);
            current_user(true);
            db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$user['id']]);
            log_activity('Signed in', $user['full_name'] . ' signed in.', null, 'Authentication');
            flash('success', 'Signed in successfully. Welcome, ' . $user['full_name'] . '.');
            if ((int)$user['must_change_password'] === 1) redirect('change_password.php?required=1');
            redirect('dashboard.php');
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#17243c">
  <title>Sign in | e-SPRINT Project Management Office</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/styles.css?v=2.4.2">
</head>
<body>
<section class="login-screen" id="loginScreen" aria-label="e-SPRINT sign in">
  <div class="auth-backdrop" aria-hidden="true"><div class="monitor-grid"></div><div class="monitor-glow monitor-glow-one"></div><div class="monitor-glow monitor-glow-two"></div><div class="monitor-route route-primary"><span class="route-node node-one"></span><span class="route-node node-two"></span><span class="route-node node-three"></span></div><div class="monitor-route route-secondary"><span class="route-node"></span><span class="route-node"></span></div><div class="monitor-watermark">SPRINT</div></div>
  <div class="auth-topbar"><div class="auth-brand"><div class="brand-mark brand-mark-image"><img src="assets/img/esprint-logo.png" alt="e-SPRINT logo"></div><div class="brand-copy"><strong>e-SPRINT</strong><small>PROJECT OFFICE</small></div></div><div class="auth-top-meta"><span class="signal-dot"></span> PMO PROJECT MONITORING <span class="meta-divider"></span> <span>WORKSPACE</span></div></div>
  <div class="auth-layout">
    <section class="auth-hero">
      <div class="auth-kicker"><span class="kicker-line"></span> PROJECT VISIBILITY. DELIVERY CONTROL.</div>
      <h1>Keep every project<br><em>moving forward.</em></h1>
      <p class="auth-intro">A structured PMO workspace to coordinate project records, monitor milestones and keep every follow-up accountable.</p>
      <section class="delivery-roadmap" aria-label="Project delivery framework">
        <div class="roadmap-header"><div><span class="roadmap-eyebrow">PROJECT DELIVERY FRAMEWORK</span><h2>One connected delivery path</h2></div><span class="roadmap-status"><i></i> PROJECT CONTROL</span></div>
        <div class="roadmap-phase-head" aria-hidden="true"><span>INITIATE</span><span>PLAN</span><span>MONITOR</span><span>DELIVER</span></div>
        <div class="roadmap-lanes">
          <div class="roadmap-lane"><div class="roadmap-lane-label"><span class="roadmap-lane-number">01</span><span><strong>Scope &amp; ownership</strong><small>Project register</small></span></div><div class="roadmap-lane-track"><span class="roadmap-bar roadmap-bar-blue roadmap-span-1"></span><span class="roadmap-point roadmap-point-blue roadmap-point-2"></span></div></div>
          <div class="roadmap-lane"><div class="roadmap-lane-label"><span class="roadmap-lane-number">02</span><span><strong>Milestones &amp; progress</strong><small>Delivery tracking</small></span></div><div class="roadmap-lane-track"><span class="roadmap-bar roadmap-bar-teal roadmap-span-2"></span><span class="roadmap-point roadmap-point-teal roadmap-point-3"></span></div></div>
          <div class="roadmap-lane"><div class="roadmap-lane-label"><span class="roadmap-lane-number">03</span><span><strong>Issues &amp; evidence</strong><small>Follow-up to closure</small></span></div><div class="roadmap-lane-track"><span class="roadmap-bar roadmap-bar-slate roadmap-span-3"></span><span class="roadmap-point roadmap-point-slate roadmap-point-4"></span></div></div>
        </div>
        <div class="roadmap-footer"><span><i class="roadmap-footer-mark"></i> CLEAR OWNERSHIP</span><span><i class="roadmap-footer-mark"></i> TRACEABLE UPDATES</span><span><i class="roadmap-footer-mark"></i> CONTROLLED DELIVERY</span></div>
      </section>
    </section>
    <section class="auth-card-wrap">
      <div class="auth-card">
        <div class="auth-card-top"><span class="auth-card-icon"><?= icon('layout-dashboard') ?></span><span class="secure-label"><?= icon('shield-check') ?> SECURE ACCESS</span></div>
        <div class="auth-heading"><div class="eyebrow">WELCOME TO YOUR WORKSPACE</div><h2>Sign in to e-SPRINT</h2><p>Enter your PMO account details to continue.</p></div>
        <form method="post" action="login.php" novalidate>
          <?= csrf_field() ?>
          <div class="auth-field"><label for="loginEmail">Email address</label><div class="auth-input-wrap"><?= icon('mail') ?><input id="loginEmail" name="email" type="email" placeholder="name@pmo.gov.my" autocomplete="username" required value="<?= h($_POST['email'] ?? '') ?>"></div></div>
          <div class="auth-field"><div class="auth-field-heading"><label for="loginPassword">Password</label><button class="auth-forgot" id="forgotPasswordBtn" type="button">Forgot password?</button></div><div class="auth-input-wrap"><?= icon('key-round') ?><input id="loginPassword" name="password" type="password" placeholder="Enter your password" autocomplete="current-password" required><button class="password-toggle" id="passwordToggle" type="button" aria-label="Show password"><?= icon('eye') ?></button></div></div>
          <div class="auth-form-options"><label class="auth-remember"><input id="rememberSession" name="remember_session" type="checkbox" value="1" checked><span></span> Keep me signed in on this browser</label></div>
          <?php if ($error): ?><div class="auth-error" role="alert"><?= h($error) ?></div><?php endif; ?>
          <button class="auth-submit" type="submit"><span>Access workspace</span><?= icon('arrow-up-right') ?></button>
        </form>
      </div>
      <div class="auth-card-caption"><span class="signal-dot"></span> PMO ACCESS GATEWAY <span>·</span> SESSION PROTECTED</div>
    </section>
  </div>
  <dialog class="password-help-dialog" id="passwordHelpDialog"><div class="password-help-content"><div class="password-help-icon"><?= icon('lock-keyhole') ?></div><button class="password-help-close" id="passwordHelpClose" type="button" aria-label="Close password help"><?= icon('x') ?></button><span class="password-help-eyebrow">ACCOUNT SUPPORT</span><h2>Forgot your password?</h2><p>Password reset is managed by the Head of Department (Admin).</p><div class="password-help-note"><?= icon('info') ?><span>Please contact the HOD to reset your e-SPRINT account. The HOD can generate a temporary password from Settings → User Management.</span></div><button class="password-help-done" id="passwordHelpDone" type="button">Understood</button></div></dialog>
  <div class="auth-bottomline"><span>© <?= date('Y') ?> e-SPRINT · PROJECT MANAGEMENT OFFICE</span><span><?= icon('activity') ?> PLAN WELL. TRACK CLEARLY. DELIVER WITH CONFIDENCE.</span></div>
</section>
<script src="https://unpkg.com/lucide@latest"></script><script>
(() => { const $=s=>document.querySelector(s); if(window.lucide)window.lucide.createIcons(); $('#passwordToggle')?.addEventListener('click',()=>{const input=$('#loginPassword');const show=input.type==='password';input.type=show?'text':'password';$('#passwordToggle').innerHTML=`<i data-lucide="${show?'eye-off':'eye'}"></i>`;if(window.lucide)window.lucide.createIcons();});const dialog=$('#passwordHelpDialog');const close=()=>dialog?.close();$('#forgotPasswordBtn')?.addEventListener('click',()=>dialog?.showModal());$('#passwordHelpClose')?.addEventListener('click',close);$('#passwordHelpDone')?.addEventListener('click',close);})();
</script>
</body></html>
