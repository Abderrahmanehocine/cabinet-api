<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DoctorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $doctors = Doctor::with('user:id,full_name,email,phone')
            ->whereHas('user', fn ($u) => $u->where('is_active', true))
            ->when($q !== '', fn ($query) => $query
                ->where('specialty', 'like', "%{$q}%")
                ->orWhereHas('user', fn ($u) => $u->where('full_name', 'like', "%{$q}%")))
            ->orderBy('id')
            ->paginate(20);

        return response()->json($doctors);
    }

    public function show(Doctor $doctor): JsonResponse
    {
        return response()->json($doctor->load('user:id,full_name,email,phone'));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => 'required|string|max:150',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'password' => 'required|string|min:8',
            'specialty' => 'required|string|max:100',
            'professional_identifier' => 'nullable|string|max:100',
            'working_hours' => 'nullable|string',
        ]);

        $doctor = DB::transaction(function () use ($data) {
            $user = User::create([
                'full_name' => $data['full_name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => User::ROLE_DOCTOR,
            ]);

            return Doctor::create([
                'user_id' => $user->id,
                'specialty' => $data['specialty'],
                'professional_identifier' => $data['professional_identifier'] ?? null,
                'working_hours' => $data['working_hours'] ?? null,
            ]);
        });

        return response()->json($doctor->load('user'), 201);
    }

    public function update(Request $request, Doctor $doctor): JsonResponse
    {
        $data = $request->validate([
            'full_name' => 'sometimes|string|max:150',
            'email' => 'sometimes|email|max:150|unique:users,email,'.$doctor->user_id,
            'phone' => 'nullable|string|max:20',
            'specialty' => 'sometimes|string|max:100',
            'professional_identifier' => 'nullable|string|max:100',
            'working_hours' => 'nullable|string',
        ]);

        DB::transaction(function () use ($doctor, $data) {
            $doctor->user->update(array_intersect_key($data, array_flip(['full_name', 'email', 'phone'])));
            $doctor->update(array_intersect_key($data, array_flip(['specialty', 'professional_identifier', 'working_hours'])));
        });

        return response()->json($doctor->fresh('user'));
    }
}
