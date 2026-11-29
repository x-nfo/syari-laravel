<?php

namespace App\Policies;

use App\Enums\PermissionName;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(PermissionName::OrdersView);
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersView);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersUpdate);
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function verifyPayment(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersVerifyPayment);
    }

    public function rejectReceipt(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersRejectReceipt);
    }

    public function process(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersProcess);
    }

    public function ship(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersShip);
    }

    public function deliver(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersDeliver);
    }

    public function cancel(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersCancel);
    }

    public function refund(User $user, Order $order): bool
    {
        return $user->hasPermission(PermissionName::OrdersRefund);
    }

    public function export(User $user): bool
    {
        return $user->hasPermission(PermissionName::OrdersExport);
    }
}
