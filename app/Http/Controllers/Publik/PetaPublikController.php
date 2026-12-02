<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Services\PetaPublikService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PetaPublikController extends Controller
{
    public function __construct(private readonly PetaPublikService $service) {}

    public function laporan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wilayah_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(PetaPublikService::STATUS_TAMPIL)],
            'south' => ['nullable', 'numeric', 'between:-90,90'],
            'west' => ['nullable', 'numeric', 'between:-180,180'],
            'north' => ['nullable', 'numeric', 'between:-90,90'],
            'east' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        return response()->json($this->service->titikBanjir($validated));
    }

    public function posko(): JsonResponse
    {
        return response()->json([
            'data' => $this->service->poskoPublik(),
        ]);
    }
}
