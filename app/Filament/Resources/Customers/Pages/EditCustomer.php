<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Users\Pages\EditUser;

/**
 * Reuses the staff edit workflow so a buyer can be promoted by assigning a
 * panel RBAC role. Deletion is disabled: orders and addresses depend on the
 * buyer account.
 */
class EditCustomer extends EditUser
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
