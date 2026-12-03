<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Services\AppointmentScheduler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function __construct(private AppointmentScheduler $scheduler)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $appointments = Appointment::with(['patient.user:id,full_name,phone', 'doctor.user:id,full_name'])
            ->when($user->isDoctor(), fn ($q) => $q->where('doctor_id', $user->doctor->id))
            ->when($user->isPatient(), fn ($q) => $q->where('patient_id', $user->patient->id))
            ->when($request->query('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('date'), fn ($q, $v) => $q->whereDate('appointment_date', $v))
            ->when($request->query('doctor_id') && $user->isAdmin(), fn ($q) => $q->where('doctor_id', $request->query('doctor_id')))
            ->orderBy('appointment_date')->orderBy('start_time')
            ->paginate(30);

        return response()->json($appointments);
    }

    public function show(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorizeAccess($request, $appointment);

        return response()->json($appointment->load(['patient.user', 'doctor.user', 'consultation']));
    }

    /** Patient : demande pour lui-même ; administrateur : pour le patient de son choix. */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'patient_id' => [$user->isAdmin() ? 'required' : 'prohibited', 'exists:patients,id'],
            'doctor_id' => 'required|exists:doctors,id',
            'appointment_date' => 'required|date|after_or_equal:today',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'reason' => 'nullable|string|max:1000',
        ]);

        $data['patient_id'] = $user->isPatient() ? $user->patient->id : $data['patient_id'];
        $this->assertAvailable($data['doctor_id'], $data['appointment_date'], $data['start_time'], $data['end_time']);

        $appointment = Appointment::create($data + ['status' => Appointment::PENDING]);

        return response()->json($appointment->load(['patient.user', 'doctor.user']), 201);
    }

    public function update(Request $request, Appointment $appointment): JsonResponse
    {
        abort_unless(in_array($appointment->status, [Appointment::PENDING, Appointment::CONFIRMED], true),
            422, 'Ce rendez-vous ne peut plus être modifié.');

        $data = $request->validate([
            'doctor_id' => 'sometimes|exists:doctors,id',
            'appointment_date' => 'sometimes|date|after_or_equal:today',
            'start_time' => 'sometimes|date_format:H:i',
            'end_time' => 'sometimes|date_format:H:i',
            'reason' => 'nullable|string|max:1000',
        ]);

        $merged = array_merge([
            'doctor_id' => $appointment->doctor_id,
            'appointment_date' => $appointment->appointment_date->toDateString(),
            'start_time' => substr($appointment->start_time, 0, 5),
            'end_time' => substr($appointment->end_time, 0, 5),
        ], $data);

        if (AppointmentScheduler::time($merged['end_time']) <= AppointmentScheduler::time($merged['start_time'])) {
            throw ValidationException::withMessages(['end_time' => ['L\'heure de fin doit être après l\'heure de début.']]);
        }
        $this->assertAvailable($merged['doctor_id'], $merged['appointment_date'], $merged['start_time'], $merged['end_time'], $appointment->id);

        $appointment->update($data);

        return response()->json($appointment->fresh(['patient.user', 'doctor.user']));
    }

    public function confirm(Appointment $appointment): JsonResponse
    {
        abort_unless($appointment->status === Appointment::PENDING, 422, 'Seul un rendez-vous en attente peut être confirmé.');

        // Re-vérification de la disponibilité du médecin avant confirmation.
        $this->assertAvailable($appointment->doctor_id, $appointment->appointment_date->toDateString(),
            $appointment->start_time, $appointment->end_time, $appointment->id);

        $appointment->update(['status' => Appointment::CONFIRMED]);

        return response()->json($appointment->fresh(['patient.user', 'doctor.user']));
    }

    public function cancel(Request $request, Appointment $appointment): JsonResponse
    {
        $this->authorizeAccess($request, $appointment);
        abort_unless(in_array($appointment->status, [Appointment::PENDING, Appointment::CONFIRMED], true),
            422, 'Ce rendez-vous ne peut plus être annulé.');

        $appointment->update(['status' => Appointment::CANCELLED]);

        return response()->json($appointment->fresh(['patient.user', 'doctor.user']));
    }

    private function authorizeAccess(Request $request, Appointment $appointment): void
    {
        $user = $request->user();
        $allowed = $user->isAdmin()
            || ($user->isDoctor() && $appointment->doctor_id === $user->doctor->id)
            || ($user->isPatient() && $appointment->patient_id === $user->patient->id);

        abort_unless($allowed, 403, 'Accès non autorisé à ce rendez-vous.');
    }

    private function assertAvailable(int $doctorId, string $date, string $start, string $end, ?int $ignoreId = null): void
    {
        if ($this->scheduler->hasConflict($doctorId, $date, $start, $end, $ignoreId)) {
            throw ValidationException::withMessages([
                'start_time' => ['Le médecin a déjà un rendez-vous sur ce créneau.'],
            ]);
        }
    }
}
