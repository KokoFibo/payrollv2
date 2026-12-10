<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    private const PAGE_KEYS = [
        'company_name',
        'jp_salary_cap',
        'jkk_company_rate',
    ];

    public function index(): Response
    {
        Gate::authorize('manage-payroll');

        return Inertia::render('Settings/Index', [
            'settings' => collect(
                Setting::query()
                    ->whereIn('key', self::PAGE_KEYS)
                    ->orderBy('group')
                    ->orderBy('label')
                    ->get()
            )
                ->groupBy('group')
                ->map(fn ($items): array => $items
                    ->map(fn (Setting $setting): array => [
                        'key' => $setting->key,
                        'label' => $setting->label,
                        'value' => $setting->value,
                        'type' => $setting->type,
                    ])
                    ->values()
                    ->all())
                ->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        $validated = $request->validate([
            'general.company_name' => ['required', 'string', 'max:100'],
            'payroll.jp_salary_cap' => ['required', 'integer', 'between:0,999999999999'],
            'payroll.jkk_company_rate' => ['required', 'numeric', 'between:0,100'],
        ]);

        foreach ($validated as $group => $values) {
            Setting::putMany($group, $values);
        }

        Cache::forget('app.company_name');

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Pengaturan disimpan',
            'message' => 'Konfigurasi aplikasi berhasil diperbarui.',
        ]);
    }
}
