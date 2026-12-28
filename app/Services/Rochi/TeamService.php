<?php

namespace App\Services\Rochi;

use App\Actions\FilamentCompanies\AddCompanyEmployee;
use App\Enums\Common\AddressType;
use App\Enums\Rochi\MemberType;
use App\Enums\Setting\DateFormat;
use App\Models\Company;
use App\Models\Employeeship;
use App\Models\Rochi\Attendance;
use App\Models\User;
use App\Services\CompanyDefaultService;
use App\Services\CompanySettingsService;
use App\Support\PhoneNumber;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TeamService
{
    /**
     * @param  array{name: string, email: string, phone?: ?string, nik?: ?string, password?: string, role: string, apps: array<string>, member_type?: string}  $data
     */
    public function addMember(User $owner, Company $company, array $data): User
    {
        Gate::forUser($owner)->authorize('addCompanyEmployee', $company);

        return DB::transaction(static function () use ($owner, $company, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => PhoneNumber::normalize($data['phone'] ?? null),
                'password' => Hash::make($data['password'] ?? Str::random(40)),
            ]);

            app(AddCompanyEmployee::class)->add($owner, $company, $user->email, $data['role']);
            self::changeAccess($company, $user, $data['role'], $data['apps'], MemberType::from($data['member_type'] ?? MemberType::Employee->value), Arr::only($data, ['job_title', 'employee_number', 'start_date', 'nik']));

            $user->unsetRelations()->switchCompany($company);

            return $user;
        });
    }

    /**
     * @param  array<string>  $apps
     * @param  array{job_title?: ?string, employee_number?: ?string, start_date?: ?string, nik?: ?string}  $details
     */
    public static function changeAccess(Company $company, User $user, string $role, array $apps, MemberType $type, array $details = []): void
    {
        Employeeship::query()->whereBelongsTo($company)->whereBelongsTo($user)->sole()->update([
            ...array_map(static fn (?string $value) => blank($value) ? null : $value, $details),
            'role' => $role,
            'apps' => array_values($apps),
            'member_type' => $type,
        ]);

        // Absen hari ini ikut pindah, supaya jurnalnya langsung bisa diisi.
        Attendance::query()->whereBelongsTo($user)->whereDate('date', company_today()->toDateString())->update(['member_type' => $type]);
    }

    public function changePassword(User $user, string $password): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
            'remember_token' => Str::random(60),
            'must_change_password' => false,
        ])->save();
    }

    /**
     * Orang yang mengganti kata sandinya sendiri tetap masuk di HP yang sedang dipakai.
     */
    public function changeOwnPassword(string $password): void
    {
        $user = auth()->user();
        $remembered = request()->hasCookie(auth()->guard('web')->getRecallerName());

        $this->changePassword($user, $password);

        auth()->guard('web')->login($user, $remembered);
        session()->put('password_hash_web', $user->getAuthPassword());
    }

    /**
     * Kata sandi acak yang wajib diganti saat dipakai masuk. Tidak disimpan di mana pun selain sebagai hash.
     */
    public function issueTemporaryPassword(User $user): string
    {
        // Tanpa huruf dan angka yang mirip, supaya mudah diketik ulang dari pesan.
        $letters = 'abcdefghjkmnpqrstuvwxyz23456789';
        $part = static fn () => implode('', array_map(static fn () => $letters[random_int(0, strlen($letters) - 1)], range(1, 4)));
        $password = "{$part()}-{$part()}";

        $this->changePassword($user, $password);
        $user->forceFill(['must_change_password' => true])->save();

        return $password;
    }

    /**
     * @param  array{name: string, email: string, phone?: ?string}  $data
     */
    public function changeIdentity(User $user, array $data): void
    {
        $user->update(['name' => $data['name'], 'email' => $data['email'], 'phone' => PhoneNumber::normalize($data['phone'] ?? null)]);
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
