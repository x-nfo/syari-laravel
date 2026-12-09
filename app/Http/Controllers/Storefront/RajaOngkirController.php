<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use App\Data\ShippingQuoteResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\ShippingCostRequest;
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
                'message' => $this->rajaOngkirService->lastErrorMessage()
                    ?? 'Gagal memuat daftar wilayah pengiriman. Silakan coba lagi beberapa saat.',
            ], $this->httpStatusForError($errorCode));
        }

        return response()->json([
            'data' => $data,
        ]);
    }

    public function cost(ShippingCostRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $weight = isset($validated['weight'])
            ? (int) $validated['weight']
            : $this->resolveCartWeightGrams($request);

        if ($weight <= 0) {
            return response()->json([
                'status' => ShippingQuoteResult::STATUS_ERROR,
                'weight' => 0,
                'options' => [],
                'error_code' => 'invalid_weight',
                'message' => 'Berat keranjang belanja tidak valid atau bernilai nol. Periksa kembali item di keranjang Anda.',
            ], 422);
        }

        $origin = isset($validated['origin']) ? (int) $validated['origin'] : null;
        $quote = $this->rajaOngkirService->quoteAllCouriers(
            destination: (int) $validated['destination'],
            weightGrams: $weight,
            origin: $origin,
        );

        $httpStatus = $quote->isError()
            ? $this->httpStatusForError((string) $quote->errorCode)
            : 200;

        return response()->json($quote->toArray(), $httpStatus);
    }

    private function resolveCartWeightGrams(Request $request): int
    {
        $cart = $this->cartService->resolveForRequest($request);
        $cart->loadMissing('items.variant.product');

        $totalWeight = 0;
        foreach ($cart->items as $item) {
            if ($item->variant !== null) {
                $totalWeight += $item->variant->effectiveWeight() * $item->quantity;
            }
        }

        return $totalWeight;
    }

    private function httpStatusForError(string $errorCode): int
    {
        return match ($errorCode) {
            'rate_limited' => 429,
            'invalid_origin', 'invalid_destination', 'invalid_weight' => 422,
            default => 503,
        };
    }
}
