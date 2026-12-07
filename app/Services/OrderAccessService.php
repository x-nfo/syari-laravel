<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Single source of truth for "who may act on this order" on the storefront.
 *
 * Two scopes are recognised:
 * - native ownership: the session that placed the order, or its account owner;
 * - tracking grant: a guest proved code + email on the public tracking page,
 *   which stores the order id in their session instead of rewriting
 *   orders.session_id (rebinding would lock the original device out).
 */
class OrderAccessService
{
    public const SESSION_KEY = 'tracked_order_ids';

    public function isGranted(Request $request, Order $order): bool
    {
        return $this->mayManage($request, $order) || $request->hasValidSignature();
    }

    /**
     * Write-level access: PII and action buttons. Signed links are excluded here
     * because the signed URL only covers the GET, while actions POST unsigned.
     */
    public function mayManage(Request $request, Order $order): bool
    {
        if ($order->isOwnedBy($request->user(), $request->session()->getId())) {
            return true;
        }

        return isset($this->trackedIds($request)[$order->id]);
    }

    /**
     * Session scope string to hand to domain services (CancelOrderAction,
     * OrderTransitionService) that only accept a scoped session id.
     */
    public function sessionScopeFor(Request $request, Order $order): ?string
    {
        $currentSessionId = $request->session()->getId();

        if ($order->isOwnedBy($request->user(), $currentSessionId)) {
            return $currentSessionId;
        }

        // Tracking grant: the order's own stored scope still authorises the
        // service, and joining the session list is what let us get here.
        return $this->mayManage($request, $order) ? $order->session_id : null;
    }

    public function grant(Request $request, Order $order): void
    {
        $ids = $this->trackedIds($request);
        $ids[$order->id] = true;
        $request->session()->put(self::SESSION_KEY, $ids);
    }

    /**
     * @return array<int, true>
     */
    private function trackedIds(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $raw = $request->session()->get(self::SESSION_KEY, []);

        if (! is_array($raw)) {
            return [];
        }

        $ids = [];

        foreach ($raw as $value) {
            $id = (int) $value;
            if ($id > 0) {
                $ids[$id] = true;
            }
        }

        return $ids;
    }
}
