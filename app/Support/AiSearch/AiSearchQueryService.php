<?php

namespace App\Support\AiSearch;

use App\Enums\KaryawanStatus;
use App\Models\AttendanceRecord;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\AdminSalaryVisibility;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class AiSearchQueryService
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_EXPORT_ROWS = 50_000;

    public function __construct(
        private AiSearchSchema $schema,
        private AdminSalaryVisibility $salaryVisibility,
    ) {}

    /**
     * @param  array<string, mixed>  $rawPlan
     * @return array<string, mixed>
     */
    public function execute(
        string $scope,
        array $rawPlan,
        User $user,
        int $page = 1,
        int $perPage = self::DEFAULT_PER_PAGE,
    ): array {
        $plan = $this->normalizePlan($scope, $rawPlan, $user);
        [$query, $fields] = $this->compiledQuery($scope, $plan, $user);
        $paginator = (clone $query)->paginate(
            in_array($perPage, [15, 25, 50, 100], true) ? $perPage : self::DEFAULT_PER_PAGE,
            ['*'],
            'page',
            max(1, $page),
        );
        $rows = collect($paginator->items())
            ->map(fn (object $row): array => $this->transformRow($row, $fields, $user, true))
            ->values()
            ->all();

        return [
            'rows' => $rows,
            'columns' => $this->columnDefinitions($plan['select'], $fields),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'plan' => $plan,
            'query' => $this->developerQuery($query, $user),
        ];
    }

    /**
     * @param  array<string, mixed>  $rawPlan
     * @return iterable<int, array<string, mixed>>
     */
    public function exportRows(string $scope, array $rawPlan, User $user): iterable
    {
        $plan = $this->normalizePlan($scope, $rawPlan, $user);
        [$query, $fields] = $this->compiledQuery($scope, $plan, $user);
        $query->limit(self::MAX_EXPORT_ROWS);

        foreach ($query->cursor() as $row) {
            yield $this->transformRow($row, $fields, $user, false);
        }
    }

    /**
     * @param  array<string, mixed>  $rawPlan
     * @return array<string, mixed>
     */
    public function normalizePlan(string $scope, array $rawPlan, User $user): array
    {
        $fields = $this->schema->fields($scope, $user);
        if ($scope === AiSearchSchema::Attendance) {
            $select = $this->schema->attendanceTableSelect();
        } else {
            $select = is_array($rawPlan['select'] ?? null) ? $rawPlan['select'] : [];
            $select = array_values(array_unique(array_filter(
                $select,
                fn (mixed $key): bool => is_string($key) && isset($fields[$key]),
            )));
            $select = $select === []
                ? $this->schema->defaultSelect($scope)
                : array_slice($select, 0, 12);
        }
        $filters = [];

        foreach (array_slice(is_array($rawPlan['filters'] ?? null) ? $rawPlan['filters'] : [], 0, 10) as $filter) {
            if (! is_array($filter)) {
                continue;
            }

            $field = (string) ($filter['field'] ?? '');
            $operator = strtolower((string) ($filter['operator'] ?? '='));

            if (! isset($fields[$field])) {
                continue;
            }

            $this->assertSalaryRule($fields[$field], $field, $operator, $user);
            $value = $this->filterValue(
                $fields[$field],
                $operator,
                $filter['value'] ?? null,
            );

            if ($operator === 'in' && $value === []) {
                continue;
            }

            $filters[] = [
                'field' => $field,
                'operator' => $operator,
                'value' => $value,
            ];
        }

        $employeeStatusField = $scope === AiSearchSchema::Employee
            ? 'status_karyawan'
            : 'employee_status';
        $hasEmployeeStatusFilter = collect($filters)->contains(
            fn (array $filter): bool => $filter['field'] === $employeeStatusField,
        );

        if (! $hasEmployeeStatusFilter) {
            $filters[] = [
                'field' => $employeeStatusField,
                'operator' => 'in',
                'value' => KaryawanStatus::valuesForFilter('active'),
            ];
        }

        $sorts = [];

        foreach (array_slice(is_array($rawPlan['sorts'] ?? null) ? $rawPlan['sorts'] : [], 0, 3) as $sort) {
            if (! is_array($sort)) {
                continue;
            }

            $field = (string) ($sort['field'] ?? '');

            if (! isset($fields[$field]) || ! $fields[$field]['sortable']) {
                continue;
            }

            $this->assertSalaryRule($fields[$field], $field, 'sort', $user);
            $sorts[] = [
                'field' => $field,
                'direction' => strtolower((string) ($sort['direction'] ?? 'asc')) === 'desc'
                    ? 'desc'
                    : 'asc',
            ];
        }

        return compact('select', 'filters', 'sorts');
    }

    /**
     * @param  array<string, mixed>  $rawPlan
     * @return list<array<string, string>>
     */
    public function columnsForPlan(string $scope, array $rawPlan, User $user): array
    {
        $plan = $this->normalizePlan($scope, $rawPlan, $user);

        return $this->columnDefinitions(
            $plan['select'],
            $this->schema->fields($scope, $user),
        );
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function assertSalaryRule(array $field, string $key, string $usage, User $user): void
    {
        if ($field['restricted'] && (int) $user->role === 5) {
            throw ValidationException::withMessages([
                'prompt' => "Admin tidak dapat memakai field {$key} untuk filter atau sorting gaji.",
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function filterValue(array $field, string $operator, mixed $value): mixed
    {
        if (! in_array($operator, ['=', '!=', '>', '>=', '<', '<=', 'like', 'in', 'between', 'is_null', 'not_null'], true)) {
            throw ValidationException::withMessages(['prompt' => 'Operator query AI tidak diizinkan.']);
        }

        if ($operator === 'like') {
            $value = '%'.trim((string) $value, '%').'%';
        }

        if ($operator === 'in') {
            $value = $this->inValues($value);
        }

        if ($operator === 'between') {
            $value = is_array($value) && count($value) === 2 ? array_values($value) : [];

            if ($value === []) {
                throw ValidationException::withMessages(['prompt' => 'Filter BETWEEN AI harus memiliki dua nilai.']);
            }
        }

        if ($field['type'] === 'attendance_status'
            && in_array($operator, ['=', '!=', 'in'], true)) {
            $value = $this->attendanceStatusValues($value, $operator);
        }

        if ($field['type'] === 'attendance_shift'
            && in_array($operator, ['=', '!=', 'like', 'in'], true)) {
            $value = $this->attendanceShiftValues($value, $operator);
        }

        if (in_array($operator, ['=', '!=', '>', '>=', '<', '<='], true)
            && in_array($field['type'], ['integer', 'decimal', 'currency'], true)) {
            $value = is_numeric($value) ? $value + 0 : throw ValidationException::withMessages([
                'prompt' => 'Filter angka AI tidak valid.',
            ]);
        }

        return $value;
    }

    /**
     * @return list<mixed>
     */
    private function inValues(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = preg_split('/\s*[,;|]\s*/u', trim($value)) ?: [];
            }
        } elseif (! is_array($value)) {
            $value = $value === null ? [] : [$value];
        }

        $values = collect($value)
            ->flatten()
            ->map(fn (mixed $item): mixed => is_string($item) ? trim($item) : $item)
            ->filter(fn (mixed $item): bool => $item !== null && $item !== '')
            ->take(50)
            ->values()
            ->all();

        return $values;
    }

    private function attendanceStatusValues(mixed $value, string $operator): mixed
    {
        $aliases = [
            'hadir' => 'present',
            'present' => 'present',
            'masuk' => 'present',
            'terlambat' => 'late',
            'late' => 'late',
            'cuti' => 'leave',
            'leave' => 'leave',
            'sakit' => 'sick',
            'sick' => 'sick',
            'izin' => 'permission',
            'permission' => 'permission',
            'tidak hadir' => 'absent',
            'absen' => 'absent',
            'alpha' => 'absent',
            'absent' => 'absent',
            'remote' => 'remote',
            'wfh' => 'remote',
        ];
        $values = $operator === 'in' ? $value : [$value];
        $normalized = [];

        foreach ($values as $item) {
            $key = mb_strtolower(trim((string) $item));
            $status = $aliases[$key] ?? null;

            if ($status === null) {
                throw ValidationException::withMessages([
                    'prompt' => "Status attendance '{$item}' tidak dikenali.",
                ]);
            }

            $normalized[] = $status;
        }

        return $operator === 'in' ? array_values(array_unique($normalized)) : $normalized[0];
    }

    private function attendanceShiftValues(mixed $value, string $operator): mixed
    {
        $aliases = [
            'pagi' => 'day',
            'morning' => 'day',
            'day' => 'day',
            'day shift' => 'day',
            'shift pagi' => 'day',
            'shift 1' => 'day',
            '1' => 'day',
            'malam' => 'night',
            'night' => 'night',
            'night shift' => 'night',
            'shift malam' => 'night',
            'shift 2' => 'night',
            '2' => 'night',
        ];
        $values = $operator === 'in' ? $value : [$value];
        $normalized = [];

        foreach ($values as $item) {
            $key = mb_strtolower(trim(str_replace('%', '', (string) $item)));
            $shift = $aliases[$key] ?? null;

            if ($shift === null) {
                throw ValidationException::withMessages([
                    'prompt' => "Shift attendance '{$item}' tidak dikenali.",
                ]);
            }

            $normalized[] = $shift;
        }

        if ($operator === 'in') {
            return array_values(array_unique($normalized));
        }

        return $operator === 'like' ? '%'.$normalized[0].'%' : $normalized[0];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{0: Builder, 1: array<string, array<string, mixed>>}
     */
    private function compiledQuery(string $scope, array $plan, User $user): array
    {
        $fields = $this->schema->fields($scope, $user);
        $eloquent = $scope === AiSearchSchema::Employee
            ? $this->employeeBaseQuery()
            : $this->attendanceBaseQuery();
        $query = $eloquent->toBase();
        $selects = [
            $scope === AiSearchSchema::Employee
                ? 'karyawans.id as row_id'
                : 'attendance_records.id as row_id',
        ];

        foreach ($plan['select'] as $key) {
            $selects[] = $fields[$key]['expression'].' as '.$key;
        }

        $salaryFieldsSelected = array_intersect($plan['select'], ['gaji_pokok', 'gaji_tetap']) !== [];

        if ($scope === AiSearchSchema::Employee && $salaryFieldsSelected) {
            $selects[] = 'karyawans.gaji_pokok as __employee_gaji_pokok';
        }

        $query->selectRaw(implode(', ', $selects));

        foreach ($plan['filters'] as $filter) {
            $this->applyFilter($query, $fields[$filter['field']]['expression'], $filter);
        }

        foreach ($plan['sorts'] as $sort) {
            $query->orderByRaw(
                $fields[$sort['field']]['expression'].' '.strtoupper($sort['direction']),
            );
        }

        $query->orderBy(
            $scope === AiSearchSchema::Employee ? 'karyawans.id' : 'attendance_records.id',
        );

        return [$query, $fields];
    }

    private function employeeBaseQuery(): EloquentBuilder
    {
        return Karyawan::query()
            ->leftJoin('companies as ai_company', 'ai_company.id', '=', 'karyawans.company_id')
            ->leftJoin('directorates as ai_directorate', 'ai_directorate.id', '=', 'karyawans.directorate_id')
            ->leftJoin('departments as ai_department', 'ai_department.id', '=', 'karyawans.department_id')
            ->leftJoin('jabatans as ai_jabatan', 'ai_jabatan.id', '=', 'karyawans.jabatan_id')
            ->leftJoin('job_grades as ai_job_grade', 'ai_job_grade.id', '=', 'karyawans.job_grade_id')
            ->leftJoin('etnis as ai_etnis', 'ai_etnis.id', '=', 'karyawans.etnis_id');
    }

    private function attendanceBaseQuery(): EloquentBuilder
    {
        return AttendanceRecord::query()
            ->leftJoin('karyawans as employees', 'employees.id', '=', 'attendance_records.karyawan_id')
            ->leftJoin('companies as ai_company', 'ai_company.id', '=', 'employees.company_id')
            ->leftJoin('directorates as ai_directorate', 'ai_directorate.id', '=', 'employees.directorate_id')
            ->leftJoin('departments as ai_department', 'ai_department.id', '=', 'employees.department_id')
            ->leftJoin('jabatans as ai_jabatan', 'ai_jabatan.id', '=', 'employees.jabatan_id')
            ->leftJoin('attendance_imports as ai_import', 'ai_import.id', '=', 'attendance_records.attendance_import_id')
            ->leftJoin('calendar_overrides as ai_calendar', 'ai_calendar.id', '=', 'attendance_records.calendar_override_id')
            ->leftJoin('users as ai_recorder', 'ai_recorder.id', '=', 'attendance_records.recorded_by')
            ->leftJoin('users as ai_reviewer', 'ai_reviewer.id', '=', 'attendance_records.review_resolved_by');
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function applyFilter(Builder $query, string $expression, array $filter): void
    {
        $operator = $filter['operator'];
        $value = $filter['value'];

        match ($operator) {
            'is_null' => $query->whereRaw($expression.' IS NULL'),
            'not_null' => $query->whereRaw($expression.' IS NOT NULL'),
            'in' => $query->whereRaw(
                $expression.' IN ('.implode(',', array_fill(0, count($value), '?')).')',
                $value,
            ),
            'between' => $query->whereRaw(
                $expression.' BETWEEN ? AND ?',
                $value,
            ),
            'like' => $query->whereRaw($expression.' LIKE ?', [$value]),
            default => $query->whereRaw($expression.' '.$operator.' ?', [$value]),
        };
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return list<array<string, string>>
     */
    private function columnDefinitions(array $keys, array $fields): array
    {
        return array_map(
            fn (string $key): array => [
                'key' => $key,
                'label' => $fields[$key]['label'],
                'type' => $fields[$key]['type'],
            ],
            $keys,
        );
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function transformRow(
        object $row,
        array $fields,
        User $user,
        bool $forDisplay,
    ): array {
        $result = ['row_id' => (int) $row->row_id];
        $salaryRestricted = (int) $user->role === 5
            && (int) ($row->__employee_gaji_pokok ?? 0) > $this->salaryVisibility->limit();

        foreach ($fields as $key => $field) {
            if (! property_exists($row, $key)) {
                continue;
            }

            $value = $row->{$key};

            if ($salaryRestricted && $field['restricted']) {
                $result[$key] = 'Disembunyikan';

                continue;
            }

            $result[$key] = $this->displayValue($value, $field['type'], $forDisplay);
        }

        return $result;
    }

    private function displayValue(mixed $value, string $type, bool $forDisplay): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($type) {
            'identifier' => (string) $value,
            'integer' => $this->numericValue((float) $value, $forDisplay),
            'decimal', 'currency' => $this->numericValue((float) $value, $forDisplay),
            'boolean' => (bool) $value ? 'Ya' : 'Tidak',
            'date' => Carbon::parse($value)->format('Y-m-d'),
            'datetime' => Carbon::parse($value)->format('Y-m-d H:i:s'),
            'attendance_status' => AttendanceRecord::STATUSES[(string) $value] ?? (string) $value,
            'attendance_shift' => match ((string) $value) {
                'day' => 'Shift pagi',
                'night' => 'Shift malam',
                default => (string) $value,
            },
            'attendance_schedule' => match ((string) $value) {
                'general' => 'Produksi / Umum',
                'security' => 'Security',
                'qc_aging' => 'QC Aging',
                default => (string) $value,
            },
            'karyawan_status' => $this->employeeStatusLabel((string) $value),
            default => (string) $value,
        };
    }

    private function numericValue(float $value, bool $forDisplay): int|string
    {
        $rounded = (int) round($value);

        return $forDisplay
            ? number_format($rounded, 0, ',', '.')
            : $rounded;
    }

    private function employeeStatusLabel(string $status): string
    {
        return in_array($status, KaryawanStatus::valuesForFilter('active'), true)
            ? 'Aktif'
            : $status;
    }

    /**
     * @return array{sql: string, bindings: array<int, mixed>}|null
     */
    private function developerQuery(Builder $query, User $user): ?array
    {
        if ((int) $user->role !== 8) {
            return null;
        }

        return [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings(),
        ];
    }
}
