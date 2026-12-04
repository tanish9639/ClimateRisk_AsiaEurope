<?php $__env->startSection('content'); ?>
<section class="page-title">
  <div><span class="kicker">ADMIN ACCOUNT SECURITY</span><h1>Change admin password</h1><p>Confirm the current password before saving a new one. Passwords must be at least 12 characters.</p></div>
  <a class="source-chip" href="<?php echo e(route('admin')); ?>">← Back to administration</a>
</section>

<section class="panel" style="max-width:700px">
  <form class="data-form" method="post" action="<?php echo e(route('admin.password.update')); ?>">
    <?php echo csrf_field(); ?>
    <label>Current password<input type="password" name="current_password" autocomplete="current-password" required autofocus></label>
    <label>New password <small>Use a long, unique password with at least 12 characters.</small><input type="password" name="password" autocomplete="new-password" required></label>
    <label>Confirm new password<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
    <button class="btn primary" type="submit">Update password →</button>
  </form>
</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/tanishkumar/Desktop/ClimateRisk-Global/backend/resources/views/admin/password.blade.php ENDPATH**/ ?>