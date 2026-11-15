<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateUserCommand extends Command
{
    protected $signature = 'hesap:user
        {username : Giriş için kullanıcı adı}
        {--name= : Görünen ad (varsayılan: kullanıcı adı)}
        {--password= : Şifre (verilmezse sorulur)}';

    protected $description = 'Uygulamaya giriş yapacak kullanıcıyı oluşturur ya da şifresini değiştirir';

    public function handle(): int
    {
        $username = mb_strtolower(trim($this->argument('username')), 'UTF-8');
        $password = $this->option('password') ?? $this->secret('Şifre (en az 8 karakter)');

        $validator = Validator::make(
            ['username' => $username, 'password' => $password],
            ['username' => 'required|alpha_dash|max:50', 'password' => 'required|string|min:8']
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::firstWhere('username', $username);
        $isNew = $user === null;

        $user ??= new User(['username' => $username, 'email' => $username . '@hesap.local']);
        $user->name = $this->option('name') ?? $user->name ?? $username;
        $user->password = $password;
        $user->save();

        if (! $isNew) {
            // Şifre değiştiyse eski oturumlar kapansın.
            $user->tokens()->delete();
        }

        $this->info($isNew
            ? "Kullanıcı oluşturuldu: {$username}"
            : "Şifre güncellendi, eski oturumlar kapatıldı: {$username}");

        return self::SUCCESS;
    }
}
