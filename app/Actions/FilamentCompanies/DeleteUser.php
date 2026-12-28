<?php

namespace App\Actions\FilamentCompanies;

use App\Models\Company;
use App\Models\Rochi\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Wallo\FilamentCompanies\Contracts\DeletesCompanies;
use Wallo\FilamentCompanies\Contracts\DeletesUsers;

class DeleteUser implements DeletesUsers
{
    /**
     * The company deleter implementation.
     */
    protected DeletesCompanies $deletesCompanies;

    /**
     * Create a new action instance.
     */
    public function __construct(DeletesCompanies $deletesCompanies)
    {
        $this->deletesCompanies = $deletesCompanies;
    }

    /**
     * Delete the given user.
     */
    public function delete(User $user): void
    {
        // Rekap absen harus tetap utuh. Cabut akses di Data karyawan sudah cukup untuk menutup akunnya.
        if (Attendance::withoutGlobalScopes()->whereBelongsTo($user)->exists()) {
            throw ValidationException::withMessages(['password' => 'Akun ini punya catatan absen, jadi tidak bisa dihapus. Minta superadmin mencabut aksesnya di Data karyawan.'])->errorBag('deleteUser');
        }

        DB::transaction(function () use ($user) {
            $this->deleteCompanies($user);
            $user->deleteProfilePhoto();
            $user->connectedAccounts->each(static fn ($account) => $account->delete());
            $user->tokens->each(static fn ($token) => $token->delete());
            $user->delete();
        });
    }

    /**
     * Delete the companies and company associations attached to the user.
     */
    protected function deleteCompanies(User $user): void
    {
        $user->companies()->detach();

        $user->ownedCompanies->each(function (Company $company) {
            $this->deletesCompanies->delete($company);
        });
    }
}
