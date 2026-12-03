<?php

namespace App\Services;

use App\Models\Appointment;
use Carbon\Carbon;

class AppointmentScheduler
{
    /** Normalise "H:i" ou "H:i:s" en "H:i:s" pour comparer correctement les heures. */
    public static function time(string $value): string
    {
        return strlen($value) === 5 ? $value.':00' : $value;
    }

    /**
     * Règle de gestion : deux rendez-vous actifs (en attente ou confirmés)
     * d'un même médecin ne doivent pas se chevaucher.
     */
    public function hasConflict(int $doctorId, string $date, string $start, string $end, ?int $ignoreId = null): bool
    {
        $date = Carbon::parse($date)->toDateString();
        $start = self::time($start);
        $end = self::time($end);

        return Appointment::query()
            ->where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $date)
            ->whereIn('status', [Appointment::PENDING, Appointment::CONFIRMED])
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('start_time', '<', $end)
            ->where('end_time', '>', $start)
            ->exists();
    }
}
