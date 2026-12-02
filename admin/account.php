<?php
/** Change the admin password. */
require_once __DIR__ . '/includes/auth.php';
require_admin();

$error = '';
$saved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = 'Session expired, please try again.';
    } else {
        $error = change_admin_password(
            $_POST['current_password'] ?? '',
            $_POST['new_password'] ?? '',
            $_POST['confirm_password'] ?? ''
        );
        $saved = $error === '';
    }
}

$adminTitle = 'Account';
include __DIR__ . '/includes/admin-header.php';
?>

<div class="max-w-xl">
  <?php if ($saved): ?>
  <div class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm rounded-xl px-4 py-3">Password changed.</div>
  <?php elseif ($error): ?>
  <div class="mb-6 bg-red-50 border border-red-200 text-red-700 text-sm rounded-xl px-4 py-3"><?php echo e($error); ?></div>
  <?php endif; ?>

  <div class="bg-white rounded-2xl border border-brand-navy/10 shadow-sm p-6 sm:p-8">
    <h2 class="font-display text-2xl font-semibold text-brand-ink mb-2">Change password</h2>
    <p class="text-brand-navy/70 text-sm leading-relaxed mb-6">
      Use at least <?php echo ADMIN_MIN_PASSWORD; ?> characters. A few unrelated words strung together is easy to remember and hard to guess.
    </p>

    <form method="post" class="space-y-4">
      <?php echo csrf_field(); ?>
      <div>
        <label for="current_password" class="block text-sm font-medium text-brand-navy/70 mb-1.5">Current password</label>
        <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="w-full bg-brand-sand border border-brand-navy/10 rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-brand-aqua">
      </div>
      <div>
        <label for="new_password" class="block text-sm font-medium text-brand-navy/70 mb-1.5">New password</label>
        <input id="new_password" name="new_password" type="password" required minlength="<?php echo ADMIN_MIN_PASSWORD; ?>" autocomplete="new-password" class="w-full bg-brand-sand border border-brand-navy/10 rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-brand-aqua">
      </div>
      <div>
        <label for="confirm_password" class="block text-sm font-medium text-brand-navy/70 mb-1.5">Repeat new password</label>
        <input id="confirm_password" name="confirm_password" type="password" required minlength="<?php echo ADMIN_MIN_PASSWORD; ?>" autocomplete="new-password" class="w-full bg-brand-sand border border-brand-navy/10 rounded-lg px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-brand-aqua">
      </div>
      <button type="submit" class="inline-flex items-center gap-2 bg-brand-gold hover:bg-brand-goldL text-brand-ink font-semibold px-6 py-3 rounded-full transition-colors duration-200 cursor-pointer">Change password</button>
    </form>
  </div>
</div>

<?php include __DIR__ . '/includes/admin-footer.php'; ?>
