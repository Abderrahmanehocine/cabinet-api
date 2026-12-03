<?php

namespace Tests\Feature;

use App\Models\Appointment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    private function payload($doctor, string $start, string $end): array
    {
        return ['doctor_id' => $doctor->id, 'appointment_date' => $this->tomorrow(),
            'start_time' => $start, 'end_time' => $end, 'reason' => 'Contrôle'];
    }

    public function test_patient_requests_appointment_with_pending_status(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        Sanctum::actingAs($patient->user);

        $this->postJson('/api/appointments', $this->payload($doctor, '09:00', '09:30'))
            ->assertCreated()->assertJsonPath('status', 'pending');
    }

    public function test_overlapping_appointment_for_same_doctor_is_rejected(): void
    {
        $doctor = $this->doctor();
        $p1 = $this->patient();
        $p2 = $this->patient();

        Sanctum::actingAs($p1->user);
        $this->postJson('/api/appointments', $this->payload($doctor, '09:00', '09:30'))->assertCreated();

        Sanctum::actingAs($p2->user);
        $this->postJson('/api/appointments', $this->payload($doctor, '09:15', '09:45'))
            ->assertStatus(422)->assertJsonValidationErrors('start_time');
        // Créneau adjacent : autorisé
        $this->postJson('/api/appointments', $this->payload($doctor, '09:30', '10:00'))->assertCreated();
    }

    public function test_same_slot_is_allowed_for_a_different_doctor(): void
    {
        $patient = $this->patient();
        Sanctum::actingAs($patient->user);

        $this->postJson('/api/appointments', $this->payload($this->doctor(), '09:00', '09:30'))->assertCreated();
        $this->postJson('/api/appointments', $this->payload($this->doctor(), '09:00', '09:30'))->assertCreated();
    }

    public function test_end_time_must_be_after_start_time_and_date_not_in_past(): void
    {
        $doctor = $this->doctor();
        Sanctum::actingAs($this->patient()->user);

        $this->postJson('/api/appointments', $this->payload($doctor, '10:00', '09:00'))
            ->assertStatus(422)->assertJsonValidationErrors('end_time');
        $this->postJson('/api/appointments', ['appointment_date' => now()->subDay()->toDateString()] + $this->payload($doctor, '09:00', '09:30'))
            ->assertStatus(422)->assertJsonValidationErrors('appointment_date');
    }

    public function test_admin_confirms_appointment_and_cancelled_slot_is_freed(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        Sanctum::actingAs($patient->user);
        $id = $this->postJson('/api/appointments', $this->payload($doctor, '09:00', '09:30'))->json('id');

        Sanctum::actingAs($this->admin());
        $this->postJson("/api/appointments/$id/confirm")->assertOk()->assertJsonPath('status', 'confirmed');
        $this->postJson("/api/appointments/$id/cancel")->assertOk()->assertJsonPath('status', 'cancelled');

        Sanctum::actingAs($this->patient()->user);
        $this->postJson('/api/appointments', $this->payload($doctor, '09:00', '09:30'))->assertCreated();
    }

    public function test_patient_cannot_confirm_or_see_others_appointments(): void
    {
        $doctor = $this->doctor();
        $owner = $this->patient();
        $other = $this->patient();
        $appointment = Appointment::create(['patient_id' => $owner->id, 'doctor_id' => $doctor->id,
            'appointment_date' => $this->tomorrow(), 'start_time' => '09:00:00', 'end_time' => '09:30:00']);

        Sanctum::actingAs($other->user);
        $this->postJson("/api/appointments/{$appointment->id}/confirm")->assertForbidden();
        $this->getJson("/api/appointments/{$appointment->id}")->assertForbidden();
        $this->getJson('/api/appointments')->assertOk()->assertJsonCount(0, 'data');
    }
}
