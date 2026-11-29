<?php

namespace App\Support;

use App\Models\Company;
use LogicException;

class PayrollCompanyContext
{
    private ?Company $company = null;

    private bool $resolved = false;

    public function code(): ?string
    {
        $code = trim((string) config('payroll.company_code'));

        return $code === '' ? null : $code;
    }

    public function company(): ?Company
    {
        if ($this->resolved) {
            return $this->company;
        }

        $this->resolved = true;
        $code = $this->code();

        if ($code === null) {
            return null;
        }

        $this->company = Company::query()->where('code', $code)->first();

        return $this->company;
    }

    public function companyId(): ?int
    {
        return $this->company()?->id;
    }

    public function requireCompany(): Company
    {
        return $this->company()
            ?? throw new LogicException(
                'Kode payroll "'.($this->code() ?? '').'" belum terhubung ke company yang ada.',
            );
    }
}
