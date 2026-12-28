<?php

namespace App\Services\Rochi;

use App\Models\Company;
use App\Models\Employeeship;
use App\Models\Rochi\EmployeeSetting;
use App\Models\Rochi\WorkCertificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkCertificateService
{
    /**
     * Data yang harus ada sebelum surat bisa terbit.
     *
     * @return array<string>
     */
    public function missing(User $user, Company $company): array
    {
        $member = $this->member($user, $company);
        $setting = EmployeeSetting::current();

        return array_keys(array_filter([
            'jabatan' => blank($member?->job_title),
            'tanggal mulai bekerja' => blank($member?->start_date),
            'nama dan jabatan penanda tangan' => blank($setting->signer_name) || blank($setting->signer_title),
        ]));
    }

    public function issue(User $user, Company $company, ?string $purpose): WorkCertificate
    {
        abort_if($this->missing($user, $company) !== [], 422);

        return DB::transaction(function () use ($user, $company, $purpose) {
            // Dikunci supaya dua surat yang terbit bersamaan tidak memakai nomor yang sama.
            Company::query()->whereKey($company->id)->lockForUpdate()->first();
            $member = $this->member($user, $company);

            return WorkCertificate::create([
                'user_id' => $user->id,
                'date' => company_today()->toDateString(),
                'purpose' => $purpose,
                'name' => $user->name,
                ...$member->only(['job_title', 'employee_number', 'member_type', 'start_date']),
                ...EmployeeSetting::current()->only(['signer_name', 'signer_title']),
            ]);
        });
    }

    private function member(User $user, Company $company): ?Employeeship
    {
        return Employeeship::query()->whereBelongsTo($company)->whereBelongsTo($user)->first();
    }
}
