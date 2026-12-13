<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** How employees check in: mode, photo rule and kind, offline. Each change needs a reason (proposal 5.7). */
class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings.edit', [
            'values' => collect(array_keys(Setting::DEFAULTS))->mapWithKeys(fn ($key) => [$key => Setting::get($key)])->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            Setting::ATTENDANCE_MODE => ['required', 'in:manual,auto'],
            Setting::CHECK_IN_PHOTO => ['required', 'in:required,off'],
            Setting::CHECK_IN_PHOTO_KIND => ['required', 'in:selfie,office'],
            Setting::OFFLINE_CHECK_IN => ['required', 'in:on,off'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_keys(Setting::DEFAULTS) as $key) {
                Setting::put($key, $data[$key], $data['reason']);
            }
        });

        return back()->with('status', __('Settings saved.'));
    }

    /** Change the photo rule for many employees at once; one log entry per employee that changed. */
    public function photoRule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'exists:users,id'],
            'check_in_photo' => ['required', 'in:default,required,off'],
            'check_in_photo_kind' => ['required', 'in:default,selfie,office'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $values = [
            'check_in_photo' => $data['check_in_photo'] === 'default' ? null : $data['check_in_photo'],
            'check_in_photo_kind' => $data['check_in_photo_kind'] === 'default' ? null : $data['check_in_photo_kind'],
        ];

        $changed = DB::transaction(function () use ($data, $values) {
            $changed = 0;
            foreach (User::whereIn('id', $data['employee_ids'])->get() as $employee) {
                $diff = collect($values)
                    ->filter(fn ($new, $field) => $employee->{$field} !== $new)
                    ->map(fn ($new, $field) => [$employee->{$field}, $new])
                    ->all();

                if ($diff === []) {
                    continue;
                }

                // Quietly: this one entry, with the reason, replaces the generic "updated" entry.
                $employee->forceFill($values)->saveQuietly();
                AuditLog::record('photo_rule_changed', $employee, $diff, $employee->name, $data['reason']);
                $changed++;
            }

            return $changed;
        });

        return back()->with('status', trans_choice(':count employee updated.|:count employees updated.', $changed, ['count' => $changed]));
    }
}
