<?php

namespace App\Support\Attendance;

use App\Models\Company;
use App\Models\SpecialWorkSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SpecialWorkScheduleImportService
{
    public function __construct(
        private SpecialWorkScheduleWorkbookReader $workbookReader,
        private AttendanceCalendarRecalculator $calendarRecalculator,
        private WorkScheduleBreakSynchronizer $breakSynchronizer,
    ) {}

    /**
     * @return array{created: int, updated: int, recalculated: int}
     */
    public function import(UploadedFile $file, int $recordedBy): array
    {
        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([
                'schedule_file' => 'File Excel tidak dapat dibaca.',
            ]);
        }

        try {
            $rows = $this->workbookReader->read($path, 'Jadwal Ramadan');
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'schedule_file' => $exception->getMessage(),
            ]);
        }

        $errors = [];
        $preparedSchedules = [];
        $breaksByKey = [];
        $scheduleRowNumbers = [];

        foreach ($rows as $row) {
            $rowNumber = $row['row_number'];
            $profile = $this->profile($row['schedule_profile']);
            $dayType = $this->dayType($row['day_type']);
            $shift = $this->shift($row['shift']);
            $companyId = $this->companyId($row['company_name'], $rowNumber, $errors);
            $validated = [
                'name' => $row['name'],
                'starts_on' => $row['starts_on'],
                'ends_on' => $row['ends_on'],
                'schedule_profile' => $profile,
                'day_type' => $dayType,
                'shift' => $shift,
                'check_in' => $row['check_in'],
                'check_out' => $row['check_out'],
                'check_out_day_offset' => $row['check_out_day_offset'] === ''
                    ? 0
                    : $row['check_out_day_offset'],
                'standard_work_hours' => $row['standard_work_hours'],
                'expected_punch_count' => $row['expected_punch_count'],
                'overtime_starts_at' => $row['overtime_starts_at'] === ''
                    ? null
                    : $row['overtime_starts_at'],
                'overtime_ends_at' => $row['overtime_ends_at'] === ''
                    ? null
                    : $row['overtime_ends_at'],
                'notes' => $row['notes'] === '' ? null : $row['notes'],
            ];

            if (($row['break_out'] === '') !== ($row['break_in'] === '')) {
                $errors[] = "Baris {$rowNumber}: jam keluar dan masuk istirahat harus diisi berpasangan.";

                continue;
            }

            if (
                ($row['break_out'] !== '' && ! preg_match('/^\d{2}:\d{2}$/', $row['break_out']))
                || ($row['break_in'] !== '' && ! preg_match('/^\d{2}:\d{2}$/', $row['break_in']))
            ) {
                $errors[] = "Baris {$rowNumber}: format jam istirahat harus HH:MM.";

                continue;
            }

            $validator = Validator::make($validated, [
                'name' => ['required', 'string', 'max:150'],
                'starts_on' => ['required', 'date'],
                'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
                'schedule_profile' => ['nullable', Rule::in(array_keys(SpecialWorkSchedule::PROFILES))],
                'day_type' => ['nullable', Rule::in(array_keys(SpecialWorkSchedule::DAY_TYPES))],
                'shift' => ['nullable', Rule::in(array_keys(SpecialWorkSchedule::SHIFTS))],
                'check_in' => ['required', 'date_format:H:i'],
                'check_out' => ['required', 'date_format:H:i'],
                'check_out_day_offset' => ['required', 'integer', 'between:0,2'],
                'standard_work_hours' => ['required', 'numeric', 'min:0.5', 'max:24'],
                'expected_punch_count' => ['required', 'integer', 'between:0,6'],
                'overtime_starts_at' => ['nullable', 'date_format:H:i'],
                'overtime_ends_at' => ['nullable', 'date_format:H:i'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);

            if ($validator->fails()) {
                $errors[] = "Baris {$rowNumber}: ".$validator->errors()->first();

                continue;
            }

            $schedule = [
                ...$validated,
                'company_id' => $companyId,
                'directorate_id' => null,
                'department_id' => null,
            ];
            $key = implode(':', [
                $schedule['name'],
                $schedule['starts_on'],
                $schedule['ends_on'],
                $companyId ?? '-',
                $profile ?? '-',
                $dayType ?? '-',
                $shift ?? '-',
            ]);

            if (isset($preparedSchedules[$key])) {
                $existingSchedule = $preparedSchedules[$key];
                $comparableFields = [
                    'name',
                    'starts_on',
                    'ends_on',
                    'company_id',
                    'schedule_profile',
                    'day_type',
                    'shift',
                    'check_in',
                    'check_out',
                    'check_out_day_offset',
                    'standard_work_hours',
                    'expected_punch_count',
                    'overtime_starts_at',
                    'overtime_ends_at',
                ];

                if (collect($comparableFields)->contains(
                    fn (string $field): bool => (string) $existingSchedule[$field] !== (string) $schedule[$field],
                )) {
                    $errors[] = "Baris {$rowNumber}: data jadwal kerja berbeda pada kombinasi periode, profile, tipe hari, dan shift yang sama.";

                    continue;
                }
            }

            $preparedSchedules[$key] = $schedule;
            $scheduleRowNumbers[$key] ??= $rowNumber;

            if ($row['break_out'] !== '' || $row['break_in'] !== '') {
                $breakSequence = $row['break_sequence'];

                if (
                    $breakSequence !== ''
                    && (
                        ! ctype_digit($breakSequence)
                        || (int) $breakSequence < 1
                    )
                ) {
                    $errors[] = "Baris {$rowNumber}: urutan istirahat harus berupa angka mulai dari 1.";

                    continue;
                }

                if ($breakSequence === '') {
                    $breakSequence = (string) (count($breaksByKey[$key] ?? []) + 1);
                }

                $breaksByKey[$key] ??= [];

                if (collect($breaksByKey[$key])->contains(
                    fn (array $break): bool => $break['sequence'] === (int) $breakSequence,
                )) {
                    $errors[] = "Baris {$rowNumber}: urutan istirahat {$breakSequence} duplikat.";

                    continue;
                }

                $breaksByKey[$key][] = [
                    'sequence' => (int) $breakSequence,
                    'break_out' => $row['break_out'],
                    'break_in' => $row['break_in'],
                    'break_out_day_offset' => 0,
                    'break_in_day_offset' => 0,
                ];
            }
        }

        foreach ($preparedSchedules as $key => $schedule) {
            if (
                in_array($schedule['schedule_profile'], ['general', 'qc_aging'], true)
                && ($breaksByKey[$key] ?? []) === []
            ) {
                $rowNumber = $scheduleRowNumbers[$key];
                $errors[] = "Baris {$rowNumber}: jadwal {$schedule['schedule_profile']} wajib memiliki minimal satu kelompok istirahat.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages([
                'schedule_file' => $errors,
            ]);
        }

        foreach ($breaksByKey as &$breaks) {
            usort(
                $breaks,
                fn (array $left, array $right): int => $left['sequence'] <=> $right['sequence'],
            );
        }
        unset($breaks);

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($preparedSchedules, $breaksByKey, &$created, &$updated): void {
            foreach ($preparedSchedules as $key => $schedule) {
                $specialSchedule = SpecialWorkSchedule::query()->updateOrCreate(
                    [
                        'name' => $schedule['name'],
                        'company_id' => $schedule['company_id'],
                        'directorate_id' => null,
                        'department_id' => null,
                        'starts_on' => $schedule['starts_on'],
                        'ends_on' => $schedule['ends_on'],
                        'schedule_profile' => $schedule['schedule_profile'],
                        'day_type' => $schedule['day_type'],
                        'shift' => $schedule['shift'],
                    ],
                    [
                        'check_in' => $schedule['check_in'],
                        'check_out' => $schedule['check_out'],
                        'check_out_day_offset' => $schedule['check_out_day_offset'],
                        'standard_work_hours' => $schedule['standard_work_hours'],
                        'expected_punch_count' => $schedule['expected_punch_count'],
                        'overtime_starts_at' => $schedule['overtime_starts_at'],
                        'overtime_ends_at' => $schedule['overtime_ends_at'],
                        'notes' => $schedule['notes'],
                    ],
                );
                $this->breakSynchronizer->sync($specialSchedule, $breaksByKey[$key] ?? []);

                if ($specialSchedule->wasRecentlyCreated) {
                    $created++;
                } else {
                    $updated++;
                }
            }
        });

        $startsOn = collect($preparedSchedules)->min('starts_on');
        $endsOn = collect($preparedSchedules)->max('ends_on');
        $companyIds = collect($preparedSchedules)->pluck('company_id')->filter()->unique()->values();
        $recalculated = $this->calendarRecalculator->recalculateDateRange(
            CarbonImmutable::parse($startsOn),
            CarbonImmutable::parse($endsOn),
            $companyIds->isEmpty() ? null : $companyIds->all(),
            $recordedBy,
        );

        return [
            'created' => $created,
            'updated' => $updated,
            'recalculated' => $recalculated,
        ];
    }

    private function profile(string $value): ?string
    {
        return match ($this->normalizedValue($value)) {
            '', 'semua', 'semuaprofile' => null,
            'general', 'produksiumum' => 'general',
            'security' => 'security',
            'qcaging' => 'qc_aging',
            default => $this->normalizedValue($value),
        };
    }

    private function dayType(string $value): ?string
    {
        return match ($this->normalizedValue($value)) {
            '', 'semua', 'semuahari' => null,
            'sundaythursday', 'minggukamis' => 'sunday_thursday',
            'friday', 'jumat' => 'friday',
            'saturday', 'sabtu' => 'saturday',
            default => $this->normalizedValue($value),
        };
    }

    private function shift(string $value): ?string
    {
        return match ($this->normalizedValue($value)) {
            '', 'semua', 'semuashift' => null,
            'day', 'shiftpagi', 'pagi' => 'day',
            'night', 'shiftmalam', 'malam' => 'night',
            default => $this->normalizedValue($value),
        };
    }

    /**
     * @param  list<string>  $errors
     */
    private function companyId(string $companyName, int $rowNumber, array &$errors): ?int
    {
        $companyName = trim($companyName);

        if ($companyName === '') {
            return null;
        }

        $companyId = Company::query()
            ->whereRaw('LOWER(name) = ?', [Str::lower($companyName)])
            ->value('id');

        if ($companyId === null) {
            $errors[] = "Baris {$rowNumber}: company '{$companyName}' tidak ditemukan.";
        }

        return $companyId;
    }

    private function normalizedValue(string $value): string
    {
        return Str::slug(Str::ascii(trim($value)), '');
    }
}
