<?php

namespace Tests;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    protected function doctor(): Doctor
    {
        $user = User::factory()->create(['role' => User::ROLE_DOCTOR]);

        return Doctor::create(['user_id' => $user->id, 'specialty' => 'Médecine générale']);
    }

    protected function patient(): Patient
    {
        $user = User::factory()->create(['role' => User::ROLE_PATIENT]);

        return Patient::create(['user_id' => $user->id]);
    }

    /** Date de demain (les rendez-vous doivent être dans le futur). */
    protected function tomorrow(): string
    {
        return now()->addDay()->toDateString();
    }
}
