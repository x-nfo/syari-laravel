<?php

namespace App\Policies;

use App\Enums\CatalogTransferType;
use App\Enums\PermissionName;
use App\Models\CatalogTransfer;
use App\Models\User;

class CatalogTransferPolicy
{
    public function view(User $user, CatalogTransfer $transfer): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($transfer->user_id !== $user->id) {
            return false;
        }

        return match ($transfer->type) {
            CatalogTransferType::ProductExport => $user->hasPermission(PermissionName::ProductsExport),
            CatalogTransferType::ProductImport => $user->hasPermission(PermissionName::ProductsImport),
        };
    }

    public function download(User $user, CatalogTransfer $transfer): bool
    {
        return $this->view($user, $transfer);
    }
}
