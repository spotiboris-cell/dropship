<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'shop:admin {email : e-mail za prijavu}';

    protected $description = 'Pravi administratora ili mu mijenja lozinku. Lozinka se unosi skriveno.';

    public function handle(): int
    {
        $password = $this->secret('Lozinka (najmanje 12 znakova)');
        $check = Validator::make(['email' => $this->argument('email'), 'password' => $password], [
            'email' => ['required', 'email'],
            'password' => ['required', 'min:12'],
        ]);

        if ($check->fails()) {
            $this->error('E-mail nije ispravan ili je lozinka kraća od 12 znakova.');

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $this->argument('email')], ['name' => 'Administrator']);
        $user->password = $password;
        $user->role = 'admin';
        $user->save();

        $this->info('Administrator je spreman. Prijava je na adresi /admin.');

        return self::SUCCESS;
    }
}
