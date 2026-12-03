<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Consultation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConsultationController extends Controller
{
    /** Médecin : ses consultations (filtrables par patient) ; patient : son historique. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $consultations = Consultation::with(['appointment.patient.user:id,full_name', 'appointment.doctor.user:id,full_name', 'prescriptions.items'])
            ->whereHas('appointment', function ($q) use ($user, $request) {
                if ($user->isDoctor()) {
                    $q->where('doctor_id', $user->doctor->id);
                    if ($request->query('patient_id')) {
                        $q->where('patient_id', $request->query('patient_id'));
                    }
                } else {
                    $q->where('patient_id', $user->patient->id);
                }
            })
            ->orderByDesc('consultation_date')
            ->paginate(20);

        return response()->json($consultations);
    }

    public function show(Request $request, Consultation $consultation): JsonResponse
    {
        $this->authorizeAccess($request, $consultation);

        return response()->json($consultation->load(['appointment.patient.user', 'appointment.doctor.user', 'prescriptions.items']));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'appointment_id' => 'required|exists:appointments,id|unique:consultations,appointment_id',
            'diagnosis' => 'required|string',
            'notes' => 'nullable|string',
        ]);

        $appointment = Appointment::findOrFail($data['appointment_id']);
        abort_unless($appointment->doctor_id === $user->doctor->id, 403, 'Ce rendez-vous ne vous est pas attribué.');
        abort_unless($appointment->status === Appointment::CONFIRMED, 422, 'La consultation requiert un rendez-vous confirmé.');

        $consultation = DB::transaction(function () use ($data, $appointment) {
            $consultation = Consultation::create($data + ['consultation_date' => now()]);
            $appointment->update(['status' => Appointment::COMPLETED]);

            return $consultation;
        });

        return response()->json($consultation->load('appointment'), 201);
    }

    public function update(Request $request, Consultation $consultation): JsonResponse
    {
        $this->authorizeAccess($request, $consultation);

        $data = $request->validate([
            'diagnosis' => 'sometimes|string',
            'notes' => 'nullable|string',
        ]);
        $consultation->update($data);

        return response()->json($consultation->fresh());
    }

    private function authorizeAccess(Request $request, Consultation $consultation): void
    {
        $user = $request->user();
        $appointment = $consultation->appointment;
        $allowed = ($user->isDoctor() && $appointment->doctor_id === $user->doctor->id)
            || ($user->isPatient() && $appointment->patient_id === $user->patient->id);

        abort_unless($allowed, 403, 'Accès non autorisé à cette consultation.');
    }
}
