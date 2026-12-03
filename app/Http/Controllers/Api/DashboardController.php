<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Prescription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Indicateurs adaptés au rôle de l'utilisateur. */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $today = now()->toDateString();

        if ($user->isAdmin()) {
            return response()->json([
                'role' => 'admin',
                'patients' => Patient::count(),
                'doctors' => Doctor::count(),
                'appointments' => Appointment::count(),
                'pending_appointments' => Appointment::where('status', Appointment::PENDING)->count(),
                'confirmed_appointments' => Appointment::where('status', Appointment::CONFIRMED)->count(),
                'today_appointments' => Appointment::whereDate('appointment_date', $today)
                    ->whereIn('status', [Appointment::PENDING, Appointment::CONFIRMED])->count(),
            ]);
        }

        if ($user->isDoctor()) {
            $mine = Appointment::where('doctor_id', $user->doctor->id);

            return response()->json([
                'role' => 'doctor',
                'today_appointments' => (clone $mine)->whereDate('appointment_date', $today)->where('status', Appointment::CONFIRMED)->count(),
                'upcoming_appointments' => (clone $mine)->whereDate('appointment_date', '>', $today)->where('status', Appointment::CONFIRMED)->count(),
                'consultations_done' => Consultation::whereHas('appointment', fn ($q) => $q->where('doctor_id', $user->doctor->id))->count(),
            ]);
        }

        $mine = Appointment::where('patient_id', $user->patient->id);

        return response()->json([
            'role' => 'patient',
            'upcoming_appointments' => (clone $mine)->whereDate('appointment_date', '>=', $today)
                ->whereIn('status', [Appointment::PENDING, Appointment::CONFIRMED])->count(),
            'prescriptions' => Prescription::whereHas('consultation.appointment', fn ($q) => $q->where('patient_id', $user->patient->id))->count(),
        ]);
    }
}
