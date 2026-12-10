<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveFrontendTableColumnsRequest;
use App\Support\FrontendTableColumnSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    public function index(FrontendTableColumnSettings $tableColumns): Response
    {
        Gate::authorize('manage-payroll');

        return Inertia::render('Settings/Index', [
            'tablePages' => $tableColumns->pages(),
        ]);
    }

    public function update(
        SaveFrontendTableColumnsRequest $request,
        FrontendTableColumnSettings $tableColumns,
    ): RedirectResponse {
        Gate::authorize('manage-payroll');

        $validated = $request->validated();

        foreach (array_keys(config('frontend_tables.pages', [])) as $page) {
            $tableColumns->savePage(
                $page,
                $validated['pages'][$page]['items'],
            );
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Kolom tabel disimpan',
            'message' => 'Visibilitas dan urutan kolom tambahan berhasil diperbarui.',
        ]);
    }
}
