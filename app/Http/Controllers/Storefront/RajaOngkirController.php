<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use App\Services\RajaOngkirService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RajaOngkirController extends Controller
{
    public function __construct(
        private readonly RajaOngkirService $rajaOngkirService,
        private readonly CartService $cartService,
    ) {}

    public function destinations(Request $request): JsonResponse
    {
        $search = (string) $request->query('search', '');
        $limit = (int) $request->query('limit', 10);

        $data = $this->rajaOngkirService->searchDestinations($search, $limit);
        $errorCode = $this->rajaOngkirService->lastErrorCode();

        if ($errorCode !== null) {
            return response()->json([
                'data' => [],
                'error_code' => $errorCode,
                'message' => $this->rajaOngkirService->lastErrorMessage(),
            ], $this->httpStatusForError($errorCode));
        }

        return response()->json([
            'data' => $data,
        ]);
    }

    public function cost(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'destination' => ['required', 'integer', 'min:1'],
            'weight' => ['nullable', 'integer', 'min:1'],
        ]);

        $weight = isset($validated['weight'])
            ? (int) $validated['weight']
            : $this->rajaOngkirService->calculateCartWeight(
                $this->cartService->resolveForRequest($request),
            );

        $options = $this->rajaOngkirService->calculateAllCouriers((int) $validated['destination'], $weight);
        $errorCode = $this->rajaOngkirService->lastErrorCode();

        if ($errorCode !== null && $options === []) {
            return response()->json([
                'weight' => $weight,
                'options' => [],
                'error_code' => $errorCode,
                'message' => $this->rajaOngkirService->lastErrorMessage(),
            ], $this->httpStatusForError($errorCode));
        }

        return response()->json([
            'weight' => $weight,
            'options' => $options,
        ]);
    }

    private function httpStatusForError(string $errorCode): int
    {
        return match ($errorCode) {
            'rate_limited' => 429,
            default => 503,
        };
    }
}
