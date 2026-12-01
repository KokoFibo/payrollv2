<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportSpecialWorkScheduleRequest;
use App\Support\Attendance\RegularWorkScheduleImportService;
use App\Support\Attendance\SpecialWorkScheduleImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class AttendanceScheduleGuideController extends Controller
{
    public const TemplateFilename = 'Jadwal Kerja Regular Yifang - Final + Jam Kerja Maks.xlsx';

    public const TemplateAsset = 'attendance-schedule-guide.xlsx.b64';

    public function download(): Response
    {
        Gate::authorize('manage-payroll');

        $contents = self::templateContents();

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.self::TemplateFilename.'"',
            'Content-Length' => (string) strlen($contents),
        ]);
    }

    public function import(
        ImportSpecialWorkScheduleRequest $request,
        SpecialWorkScheduleImportService $importService,
    ): RedirectResponse {
        $result = $importService->import(
            $request->file('schedule_file'),
            $request->user()->id,
        );

        return redirect()
            ->route('admin.developer-settings.index', [
                'section' => 'work-schedules',
            ])
            ->with('toast', [
                'type' => 'success',
                'title' => 'Jadwal khusus diimpor',
                'message' => "{$result['created']} jadwal baru ditambahkan, "
                    ."{$result['updated']} jadwal diperbarui, dan "
                    ."{$result['recalculated']} attendance dihitung ulang. "
                    .'Jadwal lain tetap tersimpan.',
            ]);
    }

    public function importRegular(
        ImportSpecialWorkScheduleRequest $request,
        RegularWorkScheduleImportService $importService,
    ): RedirectResponse {
        $result = $importService->import(
            $request->file('schedule_file'),
            $request->user()->id,
        );

        return redirect()
            ->route('admin.developer-settings.index', [
                'section' => 'regular-work-schedules',
            ])
            ->with('toast', [
                'type' => 'success',
                'title' => 'Jadwal reguler diimpor',
                'message' => "{$result['created']} jadwal baru ditambahkan, "
                    ."{$result['updated']} jadwal diperbarui, dan "
                    ."{$result['recalculated']} attendance dihitung ulang.",
            ]);
    }

    public static function templatePath(): string
    {
        return resource_path('templates/attendance/'.self::TemplateAsset);
    }

    public static function templateAvailable(): bool
    {
        return is_file(self::templatePath());
    }

    public static function templateContents(): string
    {
        $path = self::templatePath();
        abort_unless(is_file($path), 404, 'Template pedoman jadwal belum tersedia.');
        $contents = base64_decode((string) file_get_contents($path), true);
        abort_unless(is_string($contents), 404, 'Template pedoman jadwal tidak valid.');

        return $contents;
    }
}
