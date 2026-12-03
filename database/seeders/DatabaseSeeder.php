<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Données de démonstration FICTIVES (mot de passe : password123). */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create(['full_name' => 'Secrétaire Cabinet', 'email' => 'admin@cabinet.test', 'phone' => '0550000000',
            'password' => 'password123', 'role' => User::ROLE_ADMIN]);

        foreach ([
            ['Dr. Karim Benali', 'karim@cabinet.test', 'Médecine générale', 'Dim-Jeu 08:00-16:00'],
            ['Dr. Samira Haddad', 'samira@cabinet.test', 'Pédiatrie', 'Dim-Mer 09:00-17:00'],
        ] as [$name, $email, $specialty, $hours]) {
            $u = User::create(['full_name' => $name, 'email' => $email, 'password' => 'password123', 'role' => User::ROLE_DOCTOR]);
            Doctor::create(['user_id' => $u->id, 'specialty' => $specialty, 'working_hours' => $hours]);
        }

        foreach ([
            ['Amine Touati', 'amine@cabinet.test', '1990-04-12', 'M', 'O+'],
            ['Lina Messaoudi', 'lina@cabinet.test', '1985-09-30', 'F', 'A+'],
        ] as [$name, $email, $dob, $gender, $blood]) {
            $u = User::create(['full_name' => $name, 'email' => $email, 'password' => 'password123', 'role' => User::ROLE_PATIENT]);
            Patient::create(['user_id' => $u->id, 'date_of_birth' => $dob, 'gender' => $gender, 'blood_group' => $blood]);
        }
    }
}
