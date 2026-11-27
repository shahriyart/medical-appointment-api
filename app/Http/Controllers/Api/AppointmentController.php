<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BookingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CancelAppointmentRequest;
use App\Http\Requests\ConfirmAppointmentRequest;
use App\Http\Requests\HoldAppointmentRequest;
use App\Http\Requests\MyAppointmentsRequest;
use App\Http\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use App\Services\Booking\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AppointmentController extends Controller
{
    public function __construct(private readonly BookingService $booking) {}

    public function hold(HoldAppointmentRequest $request): JsonResponse
    {
        $appointment = $this->booking->hold(
            $request->integer('doctor_id'),
            $this->patientOf($request->user())->id,
            $request->startsAtUtc(),
            $request->validated('idempotency_key'),
        );

        $headers = $appointment->wasRecentlyCreated ? [] : ['Idempotent-Replay' => 'true'];

        return (new AppointmentResource($appointment))
            ->response()
            ->setStatusCode(201)
            ->withHeaders($headers);
    }

    /**
     * هشدار: تا اتصال درگاه پرداخت (مرحله‌ی بعد)، صاحب نوبت بدون پرداخت می‌تواند تأیید کند.
     * پیش از انتشار، تأیید باید فقط پس از verify پرداخت در سرور انجام شود.
     */
    public function confirm(ConfirmAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        return new AppointmentResource($this->booking->confirm($appointment->id));
    }

    public function cancel(CancelAppointmentRequest $request, Appointment $appointment): AppointmentResource
    {
        return new AppointmentResource($this->booking->cancel($appointment->id, $request->user()->id));
    }

    public function mine(MyAppointmentsRequest $request): AnonymousResourceCollection
    {
        $scope = $request->validated('scope');

        $appointments = $this->patientOf($request->user())
            ->appointments()
            ->with('doctor.user')
            ->when($scope === 'upcoming', fn ($q) => $q->active(now())->orderBy('starts_at'))
            ->when($scope === 'past', fn ($q) => $q->where('ends_at', '<=', now()))
            ->when($scope !== 'upcoming', fn ($q) => $q->orderByDesc('starts_at'))
            ->orderBy('id')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return AppointmentResource::collection($appointments);
    }

    private function patientOf(User $user): Patient
    {
        return $user->patient ?? throw BookingException::patientProfileRequired();
    }
}
