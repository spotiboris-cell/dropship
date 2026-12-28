<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Postavljanje na hostingu jednim zakazanim zadatkom, bez SSH-a.
 * Ponovno pokretanje je bezopasno: postojeći podaci se ne mijenjaju.
 */
class Install extends Command
{
    protected $signature = 'shop:install';

    protected $description = 'Pravi tablice, početne postavke i administratora iz podataka u .env';

    public function handle(): int
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->error('Baza nije dostupna. Provjeri DB_DATABASE, DB_USERNAME i DB_PASSWORD u .env. Poruka: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! config('app.key')) {
            $this->call('key:generate', ['--force' => true]);
        }

        $this->call('migrate', ['--force' => true]);

        $this->call('db:seed', ['--force' => true]);

        $adminReady = $this->admin();
        $this->call('view:cache');

        if (! $adminReady) {
            return self::FAILURE;
        }

        $this->info('GOTOVO. Trgovina je na '.config('app.url').', a administracija na '.config('app.url').'/admin');

        return self::SUCCESS;
    }

    private function admin(): bool
    {
        if (User::where('role', 'admin')->exists()) {
            $this->info('Administrator već postoji i nije mijenjan.');

            return true;
        }

        $email = (string) config('shop.admin_email');
        $password = (string) config('shop.admin_password');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 12) {
            $this->error('Administrator nije napravljen. Upiši ADMIN_EMAIL i ADMIN_PASSWORD (najmanje 12 znakova) u .env pa pokreni zadatak ponovno.');

            return false;
        }

        $user = new User(['name' => 'Administrator', 'email' => $email, 'password' => $password]);
        $user->role = 'admin';
        $user->save();
        $this->info("Administrator $email je napravljen. Obriši ADMIN_PASSWORD iz .env.");

        return true;
    }
}
