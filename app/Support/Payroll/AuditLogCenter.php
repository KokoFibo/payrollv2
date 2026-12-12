<?php

namespace App\Support\Payroll;

use App\Models\PayrollAuditLog;
use App\Models\User;
use App\Support\PayrollAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AuditLogCenter
{
    public const CATEGORIES = [
        'payroll' => 'Perubahan Gaji & Payroll',
        'adjustment' => 'Bonus & Potongan',
        'all' => 'Semua Audit',
    ];

    /**
     * @return array{
     *     logs: mixed,
     *     filters: array{search: string, event: string, category: string, from: string, to: string},
     *     eventOptions: array<int, array{value: string, label: string}>
     * }
     */
    public function build(Request $request): array
    {
        $filters = [
            'search' => trim((string) $request->query('audit_search', '')),
            'event' => (string) $request->query('audit_event', ''),
            'category' => (string) $request->query('audit_category', 'payroll'),
            'from' => $this->validDateTime($request->query('audit_from')),
            'to' => $this->validDateTime($request->query('audit_to')),
        ];

        if (! array_key_exists($filters['category'], self::CATEGORIES)) {
            $filters['category'] = 'payroll';
        }

        $logs = PayrollAuditLog::query()
            ->where('actor_role', '!=', User::ROLE_DEVELOPER)
            ->where('event_type', '!=', 'attendance_imported')
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where('actor_name', 'like', "%{$filters['search']}%")
                        ->orWhere('employee_nip', 'like', "%{$filters['search']}%")
                        ->orWhere('employee_name', 'like', "%{$filters['search']}%")
                        ->orWhere('subject_label', 'like', "%{$filters['search']}%");
                });
            })
            ->when(
                array_key_exists($filters['event'], PayrollAuditService::EVENT_LABELS),
                fn (Builder $query): Builder => $query->where('event_type', $filters['event']),
            )
            ->when(
                $filters['category'] === 'payroll',
                fn (Builder $query): Builder => $query->where(function (Builder $query): void {
                    foreach (['employee_', 'attendance_', 'payroll_period_', 'payroll_item_', 'payroll_setting_'] as $prefix) {
                        $query->orWhere('event_type', 'like', "{$prefix}%");
                    }
                }),
            )
            ->when(
                $filters['category'] === 'adjustment',
                fn (Builder $query): Builder => $query->where(function (Builder $query): void {
                    foreach (['payroll_adjustment_', 'payroll_variable_'] as $prefix) {
                        $query->orWhere('event_type', 'like', "{$prefix}%");
                    }
                }),
            )
            ->when($filters['from'] !== '', fn (Builder $query): Builder => $query
                ->where('occurred_at', '>=', CarbonImmutable::parse($filters['from'])))
            ->when($filters['to'] !== '', fn (Builder $query): Builder => $query
                ->where('occurred_at', '<=', CarbonImmutable::parse($filters['to'])))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'audit_page')
            ->withQueryString()
            ->through(fn (PayrollAuditLog $auditLog): array => [
                'id' => $auditLog->id,
                'actor_name' => $auditLog->actor_name,
                'actor_role' => $auditLog->actor_role,
                'event_type' => $auditLog->event_type,
                'event_label' => PayrollAuditService::EVENT_LABELS[$auditLog->event_type]
                    ?? $auditLog->event_type,
                'subject_type' => $auditLog->subject_type,
                'subject_id' => $auditLog->subject_id,
                'subject_label' => $auditLog->subject_label,
                'employee_nip' => $auditLog->employee_nip,
                'employee_name' => $auditLog->employee_name,
                'changes' => $auditLog->changes ?? [],
                'metadata' => $auditLog->metadata ?? [],
                'ip_address' => $auditLog->ip_address,
                'occurred_at' => $auditLog->occurred_at?->toISOString(),
            ]);

        return [
            'logs' => $logs,
            'filters' => $filters,
            'eventOptions' => collect(PayrollAuditService::EVENT_LABELS)
                ->map(fn (string $label, string $value): array => compact('value', 'label'))
                ->values()
                ->all(),
            'categoryOptions' => collect(self::CATEGORIES)
                ->map(fn (string $label, string $value): array => compact('value', 'label'))
                ->values()
                ->all(),
        ];
    }

    private function validDateTime(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        try {
            return CarbonImmutable::parse($value)->format('Y-m-d\TH:i');
        } catch (\Throwable) {
            return '';
        }
    }
}
