<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\User;

class AppointmentPolicy
{
    public function confirm(User $user, Appointment $appointment): bool
    {
        return $this->owns($user, $appointment);
    }

    public function cancel(User $user, Appointment $appointment): bool
    {
        return $this->owns($user, $appointment);
    }

    private function owns(User $user, Appointment $appointment): bool
    {
        return $appointment->patient()->where('user_id', $user->id)->exists();
    }
}
