@extends('layouts.app')
@php($heading = 'Data & models')
@section('content')
<section class="page-title">
  <div><span class="kicker">ADMINISTRATION</span><h1>Data & model governance</h1><p>Register source metadata, manage data access, and inspect the versioned model catalogue.</p></div>
  <a class="btn soft" href="{{ route('admin.password.edit') }}">Change admin password →</a>
</section>

<section class="admin-grid">
  <article class="panel">
    <span class="kicker">REGISTER A SOURCE</span><h2>Dataset intake</h2>
    <p class="body-copy">Register provenance before processing. The optional file is kept on the configured private storage disk; it is not published to the browser.</p>
    <form class="data-form" method="post" action="{{ route('admin.datasets.store') }}" enctype="multipart/form-data">
      @csrf
      <label>Dataset name<input name="name" maxlength="180" value="{{ old('name') }}" required></label>
      <label>Source<input name="source" maxlength="255" value="{{ old('source') }}" placeholder="e.g. Open-Meteo hourly temperature data" required></label>
      <div class="form-grid">
        <label>Licence<input name="license" maxlength="255" value="{{ old('license') }}"></label>
        <label>Version<input name="version" maxlength="100" value="{{ old('version') }}"></label>
      </div>
      <label>Variables <small>Comma-separated</small><input name="variables" maxlength="1000" value="{{ old('variables') }}" placeholder="temperature_2m_c"></label>
      <div class="form-grid">
        <label>Display units<input name="units" maxlength="255" value="{{ old('units') }}" placeholder="degrees C"></label>
        <label>Spatial resolution<input name="spatial_resolution" maxlength="100" value="{{ old('spatial_resolution') }}" placeholder="0.1 degree"></label>
      </div>
      <div class="form-grid">
        <label>Temporal resolution<input name="temporal_resolution" maxlength="100" value="{{ old('temporal_resolution') }}" placeholder="Hourly"></label>
        <label>Source file <small>Optional, max 100 MB</small><input type="file" name="source_file" accept=".csv,.txt,.nc,.netcdf,.json,,.xlsx"></label>
      </div>
      <div class="form-grid">
        <label>Coverage starts<input type="date" name="coverage_start" value="{{ old('coverage_start') }}"></label>
        <label>Coverage ends<input type="date" name="coverage_end" value="{{ old('coverage_end') }}"></label>
      </div>
      <label>Missing-value policy<textarea name="missing_value_policy" maxlength="2000" required>{{ old('missing_value_policy') }}</textarea></label>
      <label>Preprocessing notes <small>Optional</small><textarea name="preprocessing_notes" maxlength="4000">{{ old('preprocessing_notes') }}</textarea></label>
      <button class="btn primary" type="submit">Register dataset →</button>
    </form>
  </article>

  <article class="panel table-panel">
    <div class="panel-head"><div><span class="kicker">MODEL CATALOG</span><h2>Versioned training records</h2></div></div>
    <div class="table-wrap"><table><thead><tr><th>Version</th><th>Algorithm</th><th>Holdout metrics</th><th>Horizon</th><th>Status</th></tr></thead><tbody>
    @forelse($models as $model)
      <tr><td><b>{{ $model->version }}</b><small>{{ $model->name }}</small></td><td>{{ $model->algorithm }}</td><td>{{ $model->metrics ? (data_get($model->metrics, 'classifier.brier_score') !== null ? 'Brier '.data_get($model->metrics, 'classifier.brier_score').' · AUC '.data_get($model->metrics, 'classifier.roc_auc').' · MAE '.data_get($model->metrics, 'maximum_temperature_regression.mae_c').'°C' : 'F1 '.data_get($model->metrics, 'f1', '—').' · AUC '.data_get($model->metrics, 'roc_auc', '—')) : 'Not trained' }}</td><td>{{ $model->prediction_horizon_days }} days</td><td><span class="badge {{ $model->status }}">{{ str_replace('_',' ', $model->status) }}</span></td></tr>
    @empty
      <tr><td colspan="5"><div class="empty-table">No model records have been registered.</div></td></tr>
    @endforelse
    </tbody></table></div>
    <p class="quality-note">Models are synced only from the evaluated temperature-only training catalog.</p>
  </article>
</section>

<section class="panel table-panel">
  <div class="panel-head"><div><span class="kicker">SOURCE REGISTER</span><h2>Registered datasets</h2></div></div>
  <div class="table-wrap"><table><thead><tr><th>Dataset</th><th>Source</th><th>Coverage</th><th>Metadata</th><th>Status</th><th></th></tr></thead><tbody>
  @forelse($datasets as $dataset)
    <tr>
      <td><b>{{ $dataset->name }}</b><small>{{ $dataset->version ?: 'Version not recorded' }}</small></td>
      <td>{{ $dataset->source }}<small>{{ $dataset->license }}</small></td>
      <td>{{ $dataset->coverage_start?->format('Y-m-d') ?? 'Pending' }}<small>{{ $dataset->coverage_end?->format('Y-m-d') ?? 'Pending' }}</small></td>
      <td>{{ $dataset->units ?: 'Units pending' }}<small>{{ $dataset->spatial_resolution ?: 'Resolution pending' }} / {{ $dataset->temporal_resolution ?: 'Resolution pending' }}</small></td>
      <td><span class="badge {{ $dataset->status }}">{{ $dataset->status }}</span></td>
      <td>@if($dataset->status !== 'processing')<form method="post" action="{{ route('admin.datasets.destroy', $dataset) }}">@csrf @method('DELETE')<button class="table-link" type="submit">Remove</button></form>@endif</td>
    </tr>
  @empty
    <tr><td colspan="6"><div class="empty-table">No datasets have been registered.</div></td></tr>
  @endforelse
  </tbody></table></div>
</section>

<section class="panel table-panel">
  <div class="panel-head"><div><span class="kicker">ACCESS CONTROL</span><h2>Workspace accounts</h2></div></div>
  <div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Current role</th><th>Change role</th></tr></thead><tbody>
  @foreach($users as $user)
    <tr>
      <td>{{ $user->name }}</td><td>{{ $user->email }}</td><td><span class="badge {{ $user->role }}">{{ $user->role }}</span></td>
      <td><form class="inline-form" method="post" action="{{ route('admin.users.role', $user) }}">@csrf @method('PATCH')<select name="role" aria-label="Role for {{ $user->name }}"><option value="user" @selected($user->role === 'user')>User</option><option value="admin" @selected($user->role === 'admin')>Administrator</option></select><button class="table-link" type="submit">Save</button></form></td>
    </tr>
  @endforeach
  </tbody></table></div>
  {{ $users->links() }}
</section>
@endsection
