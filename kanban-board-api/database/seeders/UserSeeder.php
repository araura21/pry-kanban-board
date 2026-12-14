<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Cuentas de demostración. Se puede ejecutar varias veces sin duplicarlas.
     */
    public function run(): void
    {
        foreach (['Ana' => 'ana@kanban.test', 'Luis' => 'luis@kanban.test'] as $nombre => $correo) {
            User::updateOrCreate(['email' => $correo], ['name' => $nombre, 'password' => 'secreto123']);
        }
    }
}
