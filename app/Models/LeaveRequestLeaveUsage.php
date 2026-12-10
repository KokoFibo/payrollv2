<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['leave_request_id', 'employee_leave_balance_id', 'days'])]
class LeaveRequestLeaveUsage extends Model
{
    protected function casts(): array
    {
        return [
            'days' => 'decimal:1',
        ];
    }

    public function leaveRequest(): BelongsTo
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function balance(): BelongsTo
    {
        return $this->belongsTo(EmployeeLeaveBalance::class, 'employee_leave_balance_id');
    }
}
