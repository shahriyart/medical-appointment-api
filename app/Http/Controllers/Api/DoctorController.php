<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DoctorIndexRequest;
use App\Http\Resources\DoctorResource;
use App\Models\Doctor;
use Illuminate\Http\JsonResponse;

class DoctorController extends Controller
{
    public function index(DoctorIndexRequest $request)
    {
        $query = Doctor::query()
            ->select('doctors.*')
            ->join('users', 'users.id', '=', 'doctors.user_id')
            ->with('user:id,name')
            ->where('doctors.is_active', true);

        if ($specialty = $request->validated('specialty')) {
            $query->where('doctors.specialty', $specialty);
        }

        if ($name = $request->nameQuery()) {
            $escaped = addcslashes($name, '\\%_');
            $query->where('users.name', 'like', "%{$escaped}%");
        }

        return DoctorResource::collection(
            $query->orderBy('users.name')
                ->orderBy('doctors.id')
                ->paginate($request->integer('per_page', 20))
                ->withQueryString()
        );
    }

    public function show(Doctor $doctor): DoctorResource
    {
        abort_unless($doctor->is_active, 404);

        return new DoctorResource($doctor->load('user:id,name'));
    }

    public function specialties(): JsonResponse
    {
        return response()->json([
            'data' => Doctor::query()
                ->where('is_active', true)
                ->distinct()
                ->orderBy('specialty')
                ->pluck('specialty')
                ->values(),
        ]);
    }
}
