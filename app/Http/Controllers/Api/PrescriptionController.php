<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\Prescription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PrescriptionController extends Controller
{
    private const ITEM_RULES = [
        'items' => 'required|array|min:1',
        'items.*.medication_name' => 'required|string|max:150',
        'items.*.dosage' => 'nullable|string|max:100',
        'items.*.frequency' => 'nullable|string|max:100',
        'items.*.duration' => 'nullable|string|max:100',
        'items.*.quantity' => 'nullable|string|max:50',
        'items.*.instructions' => 'nullable|string',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $prescriptions = Prescription::with(['items', 'consultation.appointment.doctor.user:id,full_name', 'consultation.appointment.patient.user:id,full_name'])
            ->whereHas('consultation.appointment', function ($q) use ($user, $request) {
                if ($user->isDoctor()) {
                    $q->where('doctor_id', $user->doctor->id);
                    if ($request->query('patient_id')) {
                        $q->where('patient_id', $request->query('patient_id'));
                    }
                } else {
                    $q->where('patient_id', $user->patient->id);
                }
            })
            ->orderByDesc('prescription_date')->orderByDesc('id')
            ->paginate(20);

        return response()->json($prescriptions);
    }

    public function show(Request $request, Prescription $prescription): JsonResponse
    {
        $this->authorizeAccess($request, $prescription);

        return response()->json($prescription->load(['items', 'consultation.appointment.patient.user', 'consultation.appointment.doctor.user']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'consultation_id' => 'required|exists:consultations,id',
            'instructions' => 'nullable|string',
        ] + self::ITEM_RULES);

        $consultation = Consultation::with('appointment')->findOrFail($data['consultation_id']);
        abort_unless($consultation->appointment->doctor_id === $request->user()->doctor->id, 403, 'Cette consultation ne vous appartient pas.');

        $prescription = DB::transaction(function () use ($data) {
            $prescription = Prescription::create([
                'consultation_id' => $data['consultation_id'],
                'prescription_date' => now()->toDateString(),
                'instructions' => $data['instructions'] ?? null,
            ]);
            $prescription->items()->createMany($data['items']);

            return $prescription;
        });

        return response()->json($prescription->load('items'), 201);
    }

    public function update(Request $request, Prescription $prescription): JsonResponse
    {
        $this->authorizeAccess($request, $prescription);

        $data = $request->validate(['instructions' => 'nullable|string'] + self::ITEM_RULES);

        DB::transaction(function () use ($prescription, $data) {
            $prescription->update(['instructions' => $data['instructions'] ?? null]);
            $prescription->items()->delete();
            $prescription->items()->createMany($data['items']);
        });

        return response()->json($prescription->fresh('items'));
    }

    private function authorizeAccess(Request $request, Prescription $prescription): void
    {
        $user = $request->user();
        $appointment = $prescription->consultation->appointment;
        $allowed = ($user->isDoctor() && $appointment->doctor_id === $user->doctor->id)
            || ($user->isPatient() && $appointment->patient_id === $user->patient->id);

        abort_unless($allowed, 403, 'Accès non autorisé à cette prescription.');
    }
}
