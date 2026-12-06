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
    public const TemplateFilename = 'Jadwal Kerja Regular Yifang - Final + Jam Kerja Maks final.xlsx';

    public const RamadanTemplateFilename = 'Template Upload Jadwal Ramadan.xlsx';

    public const TemplateAssets = [
        'attendance-schedule-guide-v14.part01.b64',
        'attendance-schedule-guide-v14.part02.b64',
        'attendance-schedule-guide-v14.part03.b64',
        'attendance-schedule-guide-v14.part04.b64',
        'attendance-schedule-guide-v14.part05.b64',
        'attendance-schedule-guide-v14.part06.b64',
    ];

    public const RamadanTemplateAssets = [
        'ramadan-schedule-template-v3.part01.b64',
        'ramadan-schedule-template-v3.part02.b64',
        'ramadan-schedule-template-v3.part03.b64',
        'ramadan-schedule-template-v3.part04.b64',
        'ramadan-schedule-template-v3.part05.b64',
        'ramadan-schedule-template-v3.part06.b64',
        'ramadan-schedule-template-v3.part07.b64',
    ];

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

    public function downloadRamadanTemplate(): Response
    {
        Gate::authorize('access-developer-settings');

        $contents = self::ramadanTemplateContents();

        return response($contents, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.self::RamadanTemplateFilename.'"',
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
        return resource_path('templates/attendance');
    }

    public static function templateAvailable(): bool
    {
        foreach (self::TemplateAssets as $asset) {
            if (! is_file(self::templatePath().DIRECTORY_SEPARATOR.$asset)) {
                return false;
            }
        }

        return true;
    }

    public static function templateContents(): string
    {
        return self::templateContentsFromAssets(
            self::TemplateAssets,
            'Template pedoman jadwal belum tersedia.',
        );
    }

    public static function ramadanTemplateAvailable(): bool
    {
        return self::templateAssetsAvailable(self::RamadanTemplateAssets);
    }

    public static function ramadanTemplateContents(): string
    {
        return self::templateContentsFromAssets(
            self::RamadanTemplateAssets,
            'Template upload jadwal Ramadan belum tersedia.',
        );
    }

    /**
     * @param  list<string>  $assets
     */
    private static function templateContentsFromAssets(
        array $assets,
        string $unavailableMessage,
    ): string {
        abort_unless(self::templateAssetsAvailable($assets), 404, $unavailableMessage);
        $encoded = '';

        foreach ($assets as $asset) {
            $encoded .= trim((string) file_get_contents(
                self::templatePath().DIRECTORY_SEPARATOR.$asset,
            ));
        }

        $contents = base64_decode($encoded, true);
        abort_unless(is_string($contents), 404, 'Template pedoman jadwal tidak valid.');

        return $contents;
    }

    /**
     * @param  list<string>  $assets
     */
    private static function templateAssetsAvailable(array $assets): bool
    {
        foreach ($assets as $asset) {
            if (! is_file(self::templatePath().DIRECTORY_SEPARATOR.$asset)) {
                return false;
            }
        }

        return true;
    }
}
