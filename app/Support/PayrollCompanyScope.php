<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class PayrollCompanyScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $companyId = app(PayrollCompanyContext::class)->companyId();

        if ($companyId === null) {
            return;
        }

        $builder->where($model->qualifyColumn('company_id'), $companyId);
    }
}
