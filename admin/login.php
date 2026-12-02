<?php
require_once __DIR__ . '/includes/auth.php';

if (admin_logged_in()) {
    header('Location: /admin/index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = 'Session expired, please try again.';
    } else {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        if (attempt_login($u, $p)) {
            header('Location: /admin/index.php');
            exit;
        }
        $error = login_locked_out()
            ? 'Too many failed attempts. Please wait 15 minutes and try again.'
            : 'Incorrect username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login | BoatRent Cyprus</title>
<meta name="robots" content="noindex, nofollow">
<!-- Self-hosted CSS only: no third-party script ever runs on the login page -->
<link rel="stylesheet" href="<?php echo e(asset('/css/tailwind.css')); ?>">
<link rel="stylesheet" href="<?php echo e(asset('/css/admin.css')); ?>">
</head>
<body class="min-h-screen flex items-center justify-center p-6 relative overflow-hidden bg-brand-ink">
  <img src="/assets/scenery/coast-gold.webp" alt="" aria-hidden="true" class="absolute inset-0 w-full h-full object-cover opacity-20">
  <div class="absolute inset-0 bg-gradient-to-br from-brand-ink/90 to-brand-navy/80"></div>

  <div class="relative w-full max-w-md">
    <div class="text-center mb-6">
      <a href="/index.php" class="inline-flex items-center gap-2.5 cursor-pointer">
        <span class="text-brand-gold">
          <svg class="w-9 h-9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 17c1.5 1 3 1 4.5 0s3-1 4.5 0 3 1 4.5 0 3-1 4.5 0M5 14l7-9 7 9M12 5v9"/></svg>
        </span>
        <span class="font-display text-2xl font-semibold text-white">BoatRent<span class="text-brand-gold">.</span>Cyprus</span>
      </a>
    </div>

    <div class="bg-white rounded-2xl shadow-2xl p-8">
      <h1 class="font-display text-2xl font-semibold text-brand-ink mb-1">Admin Login</h1>
      <p class="text-brand-navy/55 text-sm mb-6">Sign in to manage boats and inquiries.</p>

      <?php if ($error): ?>
      <div class="mb-5 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl px-4 py-3"><?php echo e($error); ?></div>
      <?php endif; ?>

      <form method="post" class="space-y-4">
        <?php echo csrf_field(); ?>
        <div>
          <label for="username" class="block text-sm font-medium text-brand-navy/70 mb-1.5">Username</label>
          <input id="username" name="username" type="text" required autofocus value="<?php echo e($_POST['username'] ?? ''); ?>" class="w-full bg-brand-sand border border-brand-navy/10 rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-brand-aqua">
        </div>
        <div>
          <label for="password" class="block text-sm font-medium text-brand-navy/70 mb-1.5">Password</label>
          <input id="password" name="password" type="password" required class="w-full bg-brand-sand border border-brand-navy/10 rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-brand-aqua">
        </div>
        <button type="submit" class="w-full bg-brand-gold hover:bg-brand-goldL text-brand-ink font-semibold px-6 py-3.5 rounded-full transition-colors duration-200 cursor-pointer">Sign In</button>
      </form>
    </div>

    <p class="text-center mt-5"><a href="/index.php" class="text-white/60 hover:text-brand-gold text-sm transition-colors duration-200 cursor-pointer">&larr; Back to website</a></p>
  </div>
</body>
</html>
