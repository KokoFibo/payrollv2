<?php

namespace App\Support\Payroll;

use App\Models\Karyawan;
use App\Models\PayrollVariable;
use App\Models\User;
use App\Support\PayrollAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayrollAdjustmentImportService
{
    /** @var array<string, array{type: string, name: string}> */
    private const SourceFields = [
        'uang_makan' => ['type' => 'bonus', 'name' => 'Uang Makan'],
        'bonus_lain' => ['type' => 'bonus', 'name' => 'Bonus Lain'],
        'baju_esd' => ['type' => 'deduction', 'name' => 'Baju ESD'],
        'gelas' => ['type' => 'deduction', 'name' => 'Gelas'],
        'sandal' => ['type' => 'deduction', 'name' => 'Sandal'],
        'seragam' => ['type' => 'deduction', 'name' => 'Seragam'],
        'sport_bra' => ['type' => 'deduction', 'name' => 'Sport Bra'],
        'hijab_instan' => ['type' => 'deduction', 'name' => 'Hijab Instan'],
        'id_card_hilang' => ['type' => 'deduction', 'name' => 'ID Card Hilang'],
        'masker_hijau' => ['type' => 'deduction', 'name' => 'Masker Hijau'],
        'potongan_lain' => ['type' => 'deduction', 'name' => 'Potongan Lain'],
        'thr' => ['type' => 'bonus', 'name' => 'THR'],
    ];

    public function __construct(
        private readonly PayrollAdjustmentSourceReader $reader,
        private readonly PayrollService $payrollService,
        private readonly PayrollAuditService $audit,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(): array
    {
        $plan = $this->buildPlan();

        return [
            'source_database' => $this->reader->sourceDatabase(),
            'source_table' => 'bonuspotongans',
            ...$plan['summary'],
        ];
    }

    /**
     * @return array{
     *     source_database: string,
     *     source_rows: int,
     *     matched_rows: int,
     *     unmatched_rows: int,
     *     matched_employees: int,
     *     planned_adjustments: int,
     *     created: int,
     *     updated: int,
     *     unchanged: int,
     *     variables_created: int,
     *     draft_periods_refreshed: int
     * }
     */
    public function import(User $user): array
    {
        $plan = $this->buildPlan();

        return DB::transaction(function () use ($plan, $user): array {
            $variables = PayrollVariable::query()
                ->get()
                ->keyBy(fn (PayrollVariable $variable): string => $this->variableKey(
                    $variable->type,
                    $variable->name,
                ));
            $variablesCreated = 0;

            foreach ($plan['adjustments'] as &$adjustment) {
                $variableKey = $this->variableKey($adjustment['type'], $adjustment['name']);
                $variable = $variables->get($variableKey);

                if (! $variable instanceof PayrollVariable) {
                    $variable = PayrollVariable::query()->create([
                        'type' => $adjustment['type'],
                        'name' => $adjustment['name'],
                    ]);
                    $variables->put($variableKey, $variable);
                    $variablesCreated++;
                }

                $adjustment['payroll_variable_id'] = $variable->id;
            }
            unset($adjustment);

            $created = 0;
            $updated = 0;
            $unchanged = 0;
            $insertRows = [];
            $now = now();

            foreach ($plan['adjustments'] as $adjustment) {
                $existing = $plan['existing']->get($adjustment['identity']);

                if ($existing === null) {
                    $insertRows[] = [
                        'karyawan_id' => $adjustment['karyawan_id'],
                        'payroll_variable_id' => $adjustment['payroll_variable_id'],
                        'type' => $adjustment['type'],
                        'name' => $adjustment['name'],
                        'amount' => $adjustment['amount'],
                        'schedule_type' => $adjustment['schedule_type'],
                        'payout_period' => $adjustment['schedule_type'] === 'annual'
                            ? substr($adjustment['date'], 0, 7)
                            : null,
                        'start_date' => $adjustment['date'],
                        'end_date' => $adjustment['date'],
                        'is_active' => true,
                        'notes' => $adjustment['notes'],
                        'source_type' => 'bonuspotongans',
                        'source_id' => $adjustment['source_id'],
                        'source_field' => $adjustment['source_field'],
                        'created_by' => $user->id,
                        'updated_by' => $user->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $created++;

                    continue;
                }

                if ((int) $existing->amount === $adjustment['amount']) {
                    $unchanged++;

                    continue;
                }

                DB::table('payroll_adjustments')
                    ->where('id', $existing->id)
                    ->update([
                        'amount' => $adjustment['amount'],
                        'updated_by' => $user->id,
                        'updated_at' => $now,
                    ]);
                $updated++;
            }

            foreach (array_chunk($insertRows, 500) as $chunk) {
                DB::table('payroll_adjustments')->insert($chunk);
            }

            $draftPeriodsRefreshed = $created + $updated > 0
                ? $this->payrollService->refreshDraftPeriods()
                : 0;

            $this->audit->record(
                eventType: 'payroll_adjustment_imported',
                subjectType: 'payroll_adjustment_import',
                subjectId: null,
                subjectLabel: 'Import bonus/potongan dari '.$this->reader->sourceDatabase(),
                metadata: [
                    'source_database' => $this->reader->sourceDatabase(),
                    'source_table' => 'bonuspotongans',
                    'source_rows' => $plan['summary']['source_rows'],
                    'matched_rows' => $plan['summary']['matched_rows'],
                    'unmatched_rows' => $plan['summary']['unmatched_rows'],
                    'planned_adjustments' => $plan['summary']['planned_adjustments'],
                    'created' => $created,
                    'updated' => $updated,
                    'unchanged' => $unchanged,
                ],
                actor: $user,
            );

            return [
                'source_database' => $this->reader->sourceDatabase(),
                'source_rows' => $plan['summary']['source_rows'],
                'matched_rows' => $plan['summary']['matched_rows'],
                'unmatched_rows' => $plan['summary']['unmatched_rows'],
                'matched_employees' => $plan['summary']['matched_employees'],
                'planned_adjustments' => $plan['summary']['planned_adjustments'],
                'created' => $created,
                'updated' => $updated,
                'unchanged' => $unchanged,
                'variables_created' => $variablesCreated,
                'draft_periods_refreshed' => $draftPeriodsRefreshed,
            ];
        });
    }

    /**
     * @return array{
     *     adjustments: list<array{
     *         identity: string,
     *         karyawan_id: int,
     *         type: string,
     *         name: string,
     *         amount: int,
     *         date: string,
     *         notes: string
     *     }>,
     *     existing: Collection<string, object>,
     *     summary: array<string, mixed>
     * }
     */
    private function buildPlan(): array
    {
        $sourceRows = $this->reader->all();
        $sourceNips = $sourceRows
            ->pluck('source_nip')
            ->map(fn (mixed $nip): int => (int) $nip)
            ->unique()
            ->values();
        $employees = Karyawan::query()
            ->whereIn('nip', $sourceNips->all())
            ->get(['id', 'nip'])
            ->keyBy(fn (Karyawan $employee): string => (string) (int) $employee->nip);
        $matchedEmployeeIds = [];
        $adjustments = [];
        $matchedRows = 0;
        $unmatchedRows = 0;
        $categoryCounts = array_fill_keys(array_keys(self::SourceFields), 0);

        foreach ($sourceRows as $source) {
            $nip = (string) ((int) $source->source_nip);
            $employee = $employees->get($nip);
            $date = CarbonImmutable::parse($source->tanggal)->toDateString();
            $hasValue = false;

            foreach (self::SourceFields as $field => $definition) {
                $amount = (int) ($source->{$field} ?? 0);

                if ($amount <= 0) {
                    continue;
                }

                $hasValue = true;
                $categoryCounts[$field]++;

                if (! $employee instanceof Karyawan) {
                    continue;
                }

                $notes = "Import bonuspotongans #{$source->source_id}";
                $adjustments[] = [
                    'identity' => implode('|', [
                        $employee->id,
                        $definition['type'],
                        Str::lower($definition['name']),
                        $date,
                        $source->source_id,
                    ]),
                    'karyawan_id' => $employee->id,
                    'type' => $definition['type'],
                    'name' => $definition['name'],
                    'amount' => $amount,
                    'date' => $date,
                    'notes' => $notes,
                    'schedule_type' => $definition['name'] === 'THR' ? 'annual' : 'one_time',
                    'source_id' => (int) $source->source_id,
                    'source_field' => $field,
                ];
                $matchedEmployeeIds[$employee->id] = true;
            }

            if ($hasValue) {
                $employee instanceof Karyawan ? $matchedRows++ : $unmatchedRows++;
            }
        }

        $existing = collect();

        if ($matchedEmployeeIds !== []) {
            $existing = DB::table('payroll_adjustments')
                ->whereIn('karyawan_id', array_keys($matchedEmployeeIds))
                ->where('source_type', 'bonuspotongans')
                ->get([
                    'id',
                    'karyawan_id',
                    'type',
                    'name',
                    'amount',
                    'schedule_type',
                    'start_date',
                    'end_date',
                    'is_active',
                    'notes',
                    'payout_period',
                    'source_type',
                    'source_id',
                    'source_field',
                ])
                ->mapWithKeys(fn (object $adjustment): array => [
                    $this->existingIdentity($adjustment) => $adjustment,
                ]);
        }

        $planned = count($adjustments);
        $unchanged = 0;
        $existingInPlan = 0;

        foreach ($adjustments as $adjustment) {
            $current = $existing->get($adjustment['identity']);

            if ($current !== null) {
                $existingInPlan++;

                if ((int) $current->amount === $adjustment['amount']) {
                    $unchanged++;
                }
            }
        }

        $variableKeys = collect($adjustments)
            ->map(fn (array $adjustment): string => $this->variableKey(
                $adjustment['type'],
                $adjustment['name'],
            ))
            ->unique();
        $existingVariableCount = PayrollVariable::query()
            ->get(['type', 'name'])
            ->filter(fn (PayrollVariable $variable): bool => $variableKeys->contains(
                $this->variableKey($variable->type, $variable->name),
            ))
            ->count();
        $dates = $sourceRows->pluck('tanggal')->filter();

        return [
            'adjustments' => $adjustments,
            'existing' => $existing,
            'summary' => [
                'source_rows' => $sourceRows->count(),
                'matched_rows' => $matchedRows,
                'unmatched_rows' => $unmatchedRows,
                'matched_employees' => count($matchedEmployeeIds),
                'planned_adjustments' => $planned,
                'new_adjustments' => $planned - $existingInPlan,
                'updated_adjustments' => $existingInPlan - $unchanged,
                'unchanged_adjustments' => $unchanged,
                'variables_to_create' => max(0, $variableKeys->count() - $existingVariableCount),
                'date_from' => $dates->min(),
                'date_to' => $dates->max(),
                'categories' => collect(self::SourceFields)
                    ->map(fn (array $definition, string $field): array => [
                        'field' => $field,
                        'label' => $definition['name'],
                        'type' => $definition['type'],
                        'records' => $categoryCounts[$field],
                    ])
                    ->values()
                    ->all(),
            ],
        ];
    }

    private function existingIdentity(object $adjustment): string
    {
        preg_match('/#(\d+)$/', (string) $adjustment->notes, $matches);

        return implode('|', [
            $adjustment->karyawan_id,
            $adjustment->type,
            Str::lower($adjustment->name),
            CarbonImmutable::parse($adjustment->start_date)->toDateString(),
            (int) ($matches[1] ?? 0),
        ]);
    }

    private function variableKey(string $type, string $name): string
    {
        return $type.'|'.Str::lower(Str::squish($name));
    }
}
