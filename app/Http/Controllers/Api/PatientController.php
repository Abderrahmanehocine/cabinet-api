<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PatientController extends Controller
{
    /** Admin : tous les patients ; médecin : ses patients (ayant un rendez-vous avec lui). */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));

        $patients = Patient::with('user')
            ->when($user->isDoctor(), fn ($query) => $query->whereIn('id',
                Appointment::where('doctor_id', $user->doctor->id)->select('patient_id')))
            ->when($q !== '', fn ($query) => $query->whereHas('user', fn ($u) => $u
                ->where('full_name', 'like', "%{$q}%")
                ->orWhere('email', 'like', "%{$q}%")
                ->orWhere('phone', 'like', "%{$q}%")))
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($patients);
    }

    public function show(Request $request, Patient $patient): JsonResponse
    {
        $user = $request->user();

        if ($user->isDoctor()) {
            $linked = Appointment::where('doctor_id', $user->doctor->id)
                ->where('patient_id', $patient->id)->exists();
            abort_unless($linked, 403, 'Ce patient n\'est pas suivi par vous.');
        }

        return response()->json($patient->load('user'));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:150',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:8',
            'date_of_birth' => 'nullable|date|before:today',
            'gender' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255',
            'blood_group' => 'nullable|string|max:5',
        ]);

        $patient = DB::transaction(function () use ($data) {
            $user = User::create([
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => User::ROLE_PATIENT,
            ]);

            return Patient::create([
                'user_id' => $user->id,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? null,
                'address' => $data['address'] ?? null,
                'blood_group' => $data['blood_group'] ?? null,
            ]);
        });

        return response()->json($patient->load('user'), 201);
    }

    public function update(Request $request, Patient $patient): JsonResponse
    {
        $data = $request->validate([
            'full_name' => 'sometimes|string|max:150',
            'email' => 'sometimes|email|max:150|unique:users,email,'.$patient->user_id,
            'phone' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date|before:today',
            'gender' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:255',
            'blood_group' => 'nullable|string|max:5',
        ]);

        DB::transaction(function () use ($patient, $data) {
            $patient->user->update(array_intersect_key($data, array_flip(['full_name', 'email', 'phone'])));
            $patient->update(array_intersect_key($data, array_flip(['date_of_birth', 'gender', 'address', 'blood_group'])));
        });

        return response()->json($patient->fresh('user'));
    }

    /** Désactivation du compte (les données médicales sont conservées). */
    public function destroy(Patient $patient): JsonResponse
    {
        $patient->user->update(['is_active' => false]);
        $patient->user->tokens()->delete();

        return response()->json(['message' => 'Compte patient désactivé.']);
    }
}
