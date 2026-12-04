<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Dataset;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function editPassword(): View
    {
        return view('admin.password', ['page' => 'admin-password', 'heading' => 'Change admin password']);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'confirmed', 'different:current_password'],
        ]);

        $admin = $request->user();
        $admin->forceFill([
            'password' => $data['password'],
            'remember_token' => Str::random(60),
        ])->save();
        $request->session()->regenerate();

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'account.password_changed',
            'auditable_type' => User::class,
            'auditable_id' => $admin->id,
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('admin.password.edit')->with('success', 'Administrator password changed.');
    }

    public function storeDataset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required','string','max:180'], 'source' => ['required','string','max:255'], 'license' => ['nullable','string','max:255'],
            'version' => ['nullable','string','max:100'], 'variables' => ['nullable','string','max:1000'], 'units' => ['nullable','string','max:255'],
            'spatial_resolution' => ['nullable','string','max:100'], 'temporal_resolution' => ['nullable','string','max:100'],
            'coverage_start' => ['nullable','date'], 'coverage_end' => ['nullable','date','after_or_equal:coverage_start'],
            'missing_value_policy' => ['required','string','max:2000'], 'preprocessing_notes' => ['nullable','string','max:4000'],
            'source_file' => ['nullable','file','max:102400','mimes:csv,txt,xlsx,json'],
        ]);
        $fileReference = $request->file('source_file')?->store('datasets/raw', config('climate.report_disk'));
        $dataset = Dataset::create([
            ...$data, 'variables' => $data['variables'] ? array_values(array_filter(array_map('trim', explode(',', $data['variables'])))) : null,
            'file_reference' => $fileReference, 'retrieved_at' => now(), 'status' => 'registered',
        ]);
        AuditLog::create(['user_id'=>$request->user()->id,'action'=>'dataset.registered','auditable_type'=>Dataset::class,'auditable_id'=>$dataset->id,'metadata'=>['source'=>$dataset->source],'ip_address'=>$request->ip()]);
        return redirect()->route('admin')->with('success', 'Dataset registered. Use the source-aware import command to process it.');
    }

    public function updateUserRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required','in:admin,user']]);
        if ($user->role === 'admin' && $data['role'] !== 'admin' && User::where('role', 'admin')->count() <= 1) {
            return redirect()->route('admin')->withErrors(['role' => 'At least one administrator must remain assigned.']);
        }
        $user->update(['role' => $data['role']]);
        AuditLog::create(['user_id'=>$request->user()->id,'action'=>'user.role_changed','auditable_type'=>User::class,'auditable_id'=>$user->id,'metadata'=>['role'=>$data['role']],'ip_address'=>$request->ip()]);
        return redirect()->route('admin')->with('success', 'User role updated.');
    }

    public function deleteDataset(Request $request, Dataset $dataset): RedirectResponse
    {
        abort_if($dataset->status === 'processing', 409, 'A processing dataset cannot be removed.');
        if ($dataset->file_reference) Storage::disk(config('climate.report_disk'))->delete($dataset->file_reference);
        AuditLog::create(['user_id'=>$request->user()->id,'action'=>'dataset.deleted','auditable_type'=>Dataset::class,'auditable_id'=>$dataset->id,'metadata'=>['name'=>$dataset->name],'ip_address'=>$request->ip()]);
        $dataset->delete();
        return redirect()->route('admin')->with('success', 'Dataset metadata and its managed source file were removed.');
    }
}
