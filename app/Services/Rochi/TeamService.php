<?php

namespace App\Services\Rochi;

use App\Actions\FilamentCompanies\AddCompanyEmployee;
use App\Enums\Common\AddressType;
use App\Enums\Setting\DateFormat;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyDefaultService;
use App\Services\CompanySettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TeamService
{
    /**
     * @param  array{name: string, email: string, password: string, role: string}  $data
     */
    public function addMember(User $owner, Company $company, array $data): User
    {
        Gate::forUser($owner)->authorize('addCompanyEmployee', $company);

        return DB::transaction(static function () use ($owner, $company, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            app(AddCompanyEmployee::class)->add($owner, $company, $user->email, $data['role']);

            $user->unsetRelations()->switchCompany($company);

            return $user;
        });
    }

    public function changePassword(User $user, string $password): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
            'remember_token' => Str::random(60),
        ])->save();
    }

    public function removeMember(Company $company, User $user): void
    {
        $company->removeUser($user);
    }

    public function installCompany(string $companyName, string $name, string $email, string $password): User
    {
        return DB::transaction(static function () use ($companyName, $name, $email, $password) {
            $user = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make($password)]);

            auth()->setUser($user);

            /** @var Company $company */
            $company = $user->ownedCompanies()->create(['name' => $companyName, 'personal_company' => true]);

            session(['current_company_id' => $company->id]);

            $profile = $company->profile()->create(['email' => $email]);
            $profile->address()->create(['company_id' => $company->id, 'type' => AddressType::General, 'country_code' => 'ID']);

            $user->unsetRelations()->switchCompany($company);

            app(CompanyDefaultService::class)->createCompanyDefaults($company, $user, 'IDR', 'ID', 'id');

            $company->locale()->update([
                'timezone' => 'Asia/Jakarta',
                'date_format' => DateFormat::DMY_SHORT,
            ]);

            // Setelan sempat tersimpan di cache sebelum bahasa dan zona waktunya terisi.
            CompanySettingsService::invalidateSettings($company->id);

            return $user;
        });
    }
}
