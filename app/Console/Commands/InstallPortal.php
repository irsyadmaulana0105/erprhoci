<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Rochi\TeamService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class InstallPortal extends Command
{
    protected $signature = 'rochi:install
        {--company= : Nama perusahaan}
        {--name= : Nama admin}
        {--email= : Email admin untuk login}';

    protected $description = 'Buat perusahaan dan akun admin pertama';

    public function handle(TeamService $team): int
    {
        if (User::query()->exists()) {
            $this->error('Sudah ada pengguna. Tambahkan pengguna lain dari menu Data karyawan.');

            return self::FAILURE;
        }

        $data = [
            'company' => $this->option('company') ?? $this->ask('Nama perusahaan'),
            'name' => $this->option('name') ?? $this->ask('Nama admin'),
            'email' => $this->option('email') ?? $this->ask('Email admin untuk login'),
            // Tidak lewat opsi, supaya kata sandi tidak tersimpan di riwayat terminal.
            'password' => $this->secret('Kata sandi (minimal 8 karakter)'),
        ];

        $validator = Validator::make($data, [
            'company' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', Password::min(8)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = $team->installCompany($data['company'], $data['name'], $data['email'], $data['password']);

        $this->info("Selesai. Login di /company dengan {$user->email}.");

        return self::SUCCESS;
    }
}
