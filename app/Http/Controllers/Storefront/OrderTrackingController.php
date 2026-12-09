<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderTrackingController extends Controller
{
    public function show(Request $request, string $lang): Response
    {
        return Inertia::render('storefront/track-order', [
            'prefilledCode' => substr(trim((string) $request->query('code', '')), 0, 64),
        ]);
    }

    /**
     * Guest order lookup by order code + email. Success records the order id in
     * the session (never rewrites orders.session_id) so the existing ownership
     * guards on confirmation, receipt upload, cancel and confirm-delivery apply.
     */
    public function lookup(Request $request, string $lang, OrderAccessService $access): RedirectResponse
    {
        $validated = $request->validate([
            'order_code' => ['required', 'string', 'max:64'],
            'email' => ['required', 'email', 'max:150'],
        ]);

        $orderCode = trim((string) $validated['order_code']);

        // Generated codes are uppercase; legacy Vendure imports keep their own case.
        // Try the indexed exact match first. MySQL's collation already compares
        // case-insensitively, so the LOWER() fallback (which cannot use the index)
        // only runs when the submitted code is not uppercase.
        $order = Order::query()->where('code', strtoupper($orderCode))->first();

        if (! $order instanceof Order && $orderCode !== strtoupper($orderCode)) {
            $order = Order::query()->whereRaw('LOWER(code) = ?', [strtolower($orderCode)])->first();
        }

        // Orders owned by a real account must be reached through login, never through
        // the guest lookup. Guest checkout auto-creates a passwordless "shadow" account,
        // so a set user_id alone does not mean a usable login exists.
        // Imported orders without a mapped customer carry a public placeholder email,
        // which must not pass as the second factor.
        $isMatch = $order instanceof Order
            && $order->user?->has_password !== true
            && $order->customer_email !== Order::LEGACY_PLACEHOLDER_EMAIL
            && strcasecmp(trim($order->customer_email), trim((string) $validated['email'])) === 0;

        // Single generic message: no oracle for "code exists" or "email differs".
        if (! $isMatch) {
            throw ValidationException::withMessages([
                'order_code' => $lang === 'en'
                    ? 'No guest order matches this order code and email. Orders placed with an account are available after signing in.'
                    : 'Tidak ada pesanan tamu yang cocok dengan kode pesanan dan email ini. Pesanan yang dibuat dengan akun dapat dilihat setelah masuk.',
            ]);
        }

        $access->grant($request, $order);

        return redirect()->route('storefront.checkout.confirmation', [
            'lang' => $lang,
            'orderCode' => $order->code,
        ]);
    }
}
