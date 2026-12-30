<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Services\MidtransWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MidtransWebhookController extends Controller
{
    public function __invoke(Request $request, MidtransWebhookService $service): JsonResponse
    {
        $payload = $request->all();
        $hasil = $service->proses($payload, $request->ip());

        return response()->json([
            'ok' => $hasil['ok'],
            'message' => $hasil['pesan'],
            'status' => $hasil['status_pembayaran'] ?? null,
        ], $hasil['http_status']);
    }
}
