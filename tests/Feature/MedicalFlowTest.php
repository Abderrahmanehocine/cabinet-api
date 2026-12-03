<?php

namespace Tests\Feature;

use App\Models\Appointment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MedicalFlowTest extends TestCase
{
    use RefreshDatabase;

    private function confirmedAppointment($doctor, $patient): Appointment
    {
        return Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id,
            'appointment_date' => $this->tomorrow(), 'start_time' => '09:00:00', 'end_time' => '09:30:00',
            'status' => Appointment::CONFIRMED]);
    }

    public function test_doctor_records_consultation_then_prescription_and_patient_reads_it(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $appointment = $this->confirmedAppointment($doctor, $patient);

        Sanctum::actingAs($doctor->user);
        $cid = $this->postJson('/api/consultations', ['appointment_id' => $appointment->id, 'diagnosis' => 'Grippe'])
            ->assertCreated()->json('id');
        $this->assertSame(Appointment::COMPLETED, $appointment->fresh()->status);

        $this->postJson('/api/prescriptions', [
            'consultation_id' => $cid,
            'items' => [['medication_name' => 'Paracétamol', 'dosage' => '1g', 'frequency' => '3/jour', 'duration' => '5 jours']],
        ])->assertCreated()->assertJsonCount(1, 'items');

        Sanctum::actingAs($patient->user);
        $this->getJson('/api/prescriptions')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/consultations')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_prescription_requires_at_least_one_item(): void
    {
        $doctor = $this->doctor();
        $appointment = $this->confirmedAppointment($doctor, $this->patient());
        Sanctum::actingAs($doctor->user);
        $cid = $this->postJson('/api/consultations', ['appointment_id' => $appointment->id, 'diagnosis' => 'X'])->json('id');

        $this->postJson('/api/prescriptions', ['consultation_id' => $cid, 'items' => []])
            ->assertStatus(422)->assertJsonValidationErrors('items');
    }

    public function test_consultation_requires_confirmed_appointment_and_owner_doctor(): void
    {
        $doctor = $this->doctor();
        $patient = $this->patient();
        $pending = Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id,
            'appointment_date' => $this->tomorrow(), 'start_time' => '10:00:00', 'end_time' => '10:30:00']);

        Sanctum::actingAs($doctor->user);
        $this->postJson('/api/consultations', ['appointment_id' => $pending->id, 'diagnosis' => 'X'])->assertStatus(422);

        $confirmed = $this->confirmedAppointment($doctor, $patient);
        Sanctum::actingAs($this->doctor()->user);
        $this->postJson('/api/consultations', ['appointment_id' => $confirmed->id, 'diagnosis' => 'X'])->assertForbidden();
    }

    public function test_patient_cannot_read_another_patients_consultation(): void
    {
        $doctor = $this->doctor();
        $appointment = $this->confirmedAppointment($doctor, $this->patient());
        Sanctum::actingAs($doctor->user);
        $cid = $this->postJson('/api/consultations', ['appointment_id' => $appointment->id, 'diagnosis' => 'X'])->json('id');

        Sanctum::actingAs($this->patient()->user);
        $this->getJson("/api/consultations/$cid")->assertForbidden();
    }

    public function test_role_based_access_to_management_routes(): void
    {
        Sanctum::actingAs($this->patient()->user);
        $this->getJson('/api/patients')->assertForbidden();
        $this->postJson('/api/doctors', [])->assertForbidden();

        Sanctum::actingAs($this->doctor()->user);
        $this->postJson('/api/patients', [])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/consultations')->assertForbidden(); // les dossiers médicaux ne sont pas pour l'administrateur
        $this->getJson('/api/patients')->assertOk();
    }

    public function test_admin_creates_doctor_and_deactivates_patient(): void
    {
        Sanctum::actingAs($this->admin());
        $this->postJson('/api/doctors', ['full_name' => 'Dr X', 'email' => 'x@c.dz', 'password' => 'secret123', 'specialty' => 'ORL'])
            ->assertCreated();

        $patient = $this->patient();
        $this->deleteJson("/api/patients/{$patient->id}")->assertOk();
        $this->assertFalse($patient->user->fresh()->is_active);
    }

    public function test_dashboard_depends_on_role(): void
    {
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('role', 'admin')->assertJsonStructure(['patients', 'doctors']);

        Sanctum::actingAs($this->doctor()->user);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('role', 'doctor');
    }
}
