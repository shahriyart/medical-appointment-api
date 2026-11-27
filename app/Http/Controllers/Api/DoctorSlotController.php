<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SlotIndexRequest;
use App\Http\Resources\SlotResource;
use App\Models\Doctor;
use App\Services\Booking\SlotGenerator;

class DoctorSlotController extends Controller
{
    public function __invoke(SlotIndexRequest $request, Doctor $doctor, SlotGenerator $generator)
    {
        abort_unless($doctor->is_active, 404);

        $slots = $generator->generate($doctor->id, $request->validated('from'), $request->validated('to'));

        return SlotResource::collection($slots)->additional([
            'meta' => [
                'doctor_id' => $doctor->id,
                'timezone' => config('booking.timezone'),
                'from' => $request->validated('from'),
                'to' => $request->validated('to'),
                'count' => count($slots),
            ],
        ]);
    }
}
