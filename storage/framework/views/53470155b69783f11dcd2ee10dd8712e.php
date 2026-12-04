<?php ($heading = 'Data & models'); ?>
<?php $__env->startSection('content'); ?>
<section class="page-title">
  <div><span class="kicker">ADMINISTRATION</span><h1>Data & model governance</h1><p>Register source metadata, manage data access, and inspect the versioned model catalogue.</p></div>
  <a class="btn soft" href="<?php echo e(route('admin.password.edit')); ?>">Change admin password →</a>
</section>

<section class="admin-grid">
  <article class="panel">
    <span class="kicker">REGISTER A SOURCE</span><h2>Dataset intake</h2>
    <p class="body-copy">Register provenance before processing. The optional file is kept on the configured private storage disk; it is not published to the browser.</p>
    <form class="data-form" method="post" action="<?php echo e(route('admin.datasets.store')); ?>" enctype="multipart/form-data">
      <?php echo csrf_field(); ?>
      <label>Dataset name<input name="name" maxlength="180" value="<?php echo e(old('name')); ?>" required></label>
      <label>Source<input name="source" maxlength="255" value="<?php echo e(old('source')); ?>" placeholder="e.g. Open-Meteo hourly temperature data" required></label>
      <div class="form-grid">
        <label>Licence<input name="license" maxlength="255" value="<?php echo e(old('license')); ?>"></label>
        <label>Version<input name="version" maxlength="100" value="<?php echo e(old('version')); ?>"></label>
      </div>
      <label>Variables <small>Comma-separated</small><input name="variables" maxlength="1000" value="<?php echo e(old('variables')); ?>" placeholder="temperature_2m_c"></label>
      <div class="form-grid">
        <label>Display units<input name="units" maxlength="255" value="<?php echo e(old('units')); ?>" placeholder="degrees C"></label>
        <label>Spatial resolution<input name="spatial_resolution" maxlength="100" value="<?php echo e(old('spatial_resolution')); ?>" placeholder="0.1 degree"></label>
      </div>
      <div class="form-grid">
        <label>Temporal resolution<input name="temporal_resolution" maxlength="100" value="<?php echo e(old('temporal_resolution')); ?>" placeholder="Hourly"></label>
        <label>Source file <small>Optional, max 100 MB</small><input type="file" name="source_file" accept=".csv,.txt,.nc,.netcdf,.json,,.xlsx"></label>
      </div>
      <div class="form-grid">
        <label>Coverage starts<input type="date" name="coverage_start" value="<?php echo e(old('coverage_start')); ?>"></label>
        <label>Coverage ends<input type="date" name="coverage_end" value="<?php echo e(old('coverage_end')); ?>"></label>
      </div>
      <label>Missing-value policy<textarea name="missing_value_policy" maxlength="2000" required><?php echo e(old('missing_value_policy')); ?></textarea></label>
      <label>Preprocessing notes <small>Optional</small><textarea name="preprocessing_notes" maxlength="4000"><?php echo e(old('preprocessing_notes')); ?></textarea></label>
      <button class="btn primary" type="submit">Register dataset →</button>
    </form>
  </article>

  <article class="panel table-panel">
    <div class="panel-head"><div><span class="kicker">MODEL CATALOG</span><h2>Versioned training records</h2></div></div>
    <div class="table-wrap"><table><thead><tr><th>Version</th><th>Algorithm</th><th>Holdout metrics</th><th>Horizon</th><th>Status</th></tr></thead><tbody>
    <?php $__empty_1 = true; $__currentLoopData = $models; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $model): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
      <tr><td><b><?php echo e($model->version); ?></b><small><?php echo e($model->name); ?></small></td><td><?php echo e($model->algorithm); ?></td><td><?php echo e($model->metrics ? (data_get($model->metrics, 'classifier.brier_score') !== null ? 'Brier '.data_get($model->metrics, 'classifier.brier_score').' · AUC '.data_get($model->metrics, 'classifier.roc_auc').' · MAE '.data_get($model->metrics, 'maximum_temperature_regression.mae_c').'°C' : 'F1 '.data_get($model->metrics, 'f1', '—').' · AUC '.data_get($model->metrics, 'roc_auc', '—')) : 'Not trained'); ?></td><td><?php echo e($model->prediction_horizon_days); ?> days</td><td><span class="badge <?php echo e($model->status); ?>"><?php echo e(str_replace('_',' ', $model->status)); ?></span></td></tr>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
      <tr><td colspan="5"><div class="empty-table">No model records have been registered.</div></td></tr>
    <?php endif; ?>
    </tbody></table></div>
    <p class="quality-note">Models are synced only from the evaluated temperature-only training catalog.</p>
  </article>
</section>

<section class="panel table-panel">
  <div class="panel-head"><div><span class="kicker">SOURCE REGISTER</span><h2>Registered datasets</h2></div></div>
  <div class="table-wrap"><table><thead><tr><th>Dataset</th><th>Source</th><th>Coverage</th><th>Metadata</th><th>Status</th><th></th></tr></thead><tbody>
  <?php $__empty_1 = true; $__currentLoopData = $datasets; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dataset): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
    <tr>
      <td><b><?php echo e($dataset->name); ?></b><small><?php echo e($dataset->version ?: 'Version not recorded'); ?></small></td>
      <td><?php echo e($dataset->source); ?><small><?php echo e($dataset->license); ?></small></td>
      <td><?php echo e($dataset->coverage_start?->format('Y-m-d') ?? 'Pending'); ?><small><?php echo e($dataset->coverage_end?->format('Y-m-d') ?? 'Pending'); ?></small></td>
      <td><?php echo e($dataset->units ?: 'Units pending'); ?><small><?php echo e($dataset->spatial_resolution ?: 'Resolution pending'); ?> / <?php echo e($dataset->temporal_resolution ?: 'Resolution pending'); ?></small></td>
      <td><span class="badge <?php echo e($dataset->status); ?>"><?php echo e($dataset->status); ?></span></td>
      <td><?php if($dataset->status !== 'processing'): ?><form method="post" action="<?php echo e(route('admin.datasets.destroy', $dataset)); ?>"><?php echo csrf_field(); ?> <?php echo method_field('DELETE'); ?><button class="table-link" type="submit">Remove</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
    <tr><td colspan="6"><div class="empty-table">No datasets have been registered.</div></td></tr>
  <?php endif; ?>
  </tbody></table></div>
</section>

<section class="panel table-panel">
  <div class="panel-head"><div><span class="kicker">ACCESS CONTROL</span><h2>Workspace accounts</h2></div></div>
  <div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Current role</th><th>Change role</th></tr></thead><tbody>
  <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <tr>
      <td><?php echo e($user->name); ?></td><td><?php echo e($user->email); ?></td><td><span class="badge <?php echo e($user->role); ?>"><?php echo e($user->role); ?></span></td>
      <td><form class="inline-form" method="post" action="<?php echo e(route('admin.users.role', $user)); ?>"><?php echo csrf_field(); ?> <?php echo method_field('PATCH'); ?><select name="role" aria-label="Role for <?php echo e($user->name); ?>"><option value="user" <?php if($user->role === 'user'): echo 'selected'; endif; ?>>User</option><option value="admin" <?php if($user->role === 'admin'): echo 'selected'; endif; ?>>Administrator</option></select><button class="table-link" type="submit">Save</button></form></td>
    </tr>
  <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
  </tbody></table></div>
  <?php echo e($users->links()); ?>

</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/tanishkumar/Desktop/ClimateRisk-Global/backend/resources/views/admin.blade.php ENDPATH**/ ?>