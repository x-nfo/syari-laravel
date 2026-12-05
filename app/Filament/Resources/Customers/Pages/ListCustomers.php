<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    /**
     * Buyers register from the storefront, so the panel does not create customer accounts.
     */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
