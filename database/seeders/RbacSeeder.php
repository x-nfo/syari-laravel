<?php

namespace Database\Seeders;

use App\Services\RbacService;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $rbac = app(RbacService::class);
        $rbac->sync(resetRolePermissions: true);
        $rbac->promoteLegacyAdmins();
    }
}
