<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\UpdatePatientProfileRequest;
use App\Models\Patient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PatientProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['profile' => $this->data($this->patient($request))]);
    }

    public function update(UpdatePatientProfileRequest $request): JsonResponse
    {
        $patient = $this->patient($request);
        $data = $request->validated();

        try {
            DB::transaction(function () use ($patient, $data, $request) {
                $patient->fill($data)->save();
                $request->user()->update(['name' => "{$patient->first_name} {$patient->last_name}"]);
            });
        } catch (UniqueConstraintViolationException) {
            // رقابت هم‌زمان بین دو درخواست با یک کد ملی
            throw ValidationException::withMessages(['national_code' => 'این کد ملی قابل استفاده نیست.']);
        }

        return response()->json(['profile' => $this->data($patient->fresh())]);
    }

    private function patient(Request $request): Patient
    {
        abort_unless($request->user()->role === 'patient', 403, 'این بخش فقط برای بیمار است.');

        return $request->user()->patient ?? abort(404);
    }

    /** کد ملی عمداً برگردانده نمی‌شود (حداقل‌سازی داده). */
    private function data(Patient $p): array
    {
        return [
            'first_name' => $p->first_name,
            'last_name' => $p->last_name,
            'phone' => $p->phone,
            'birth_date' => $p->birth_date?->toDateString(),
            'gender' => $p->gender,
            'has_national_code' => filled($p->national_code_encrypted),
            'profile_completed' => filled($p->first_name) && filled($p->last_name),
        ];
    }
}
