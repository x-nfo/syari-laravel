<?php

namespace App\Console\Commands;

use App\Services\RbacService;
use Illuminate\Console\Command;

class SyncRbacCommand extends Command
{
    protected $signature = 'karima:rbac-sync
        {--reset-roles : Reset permission bawaan pada semua system role ke konfigurasi default}
        {--promote-admins : Tetapkan role super_admin ke user admin lama yang belum memiliki role RBAC}';

    protected $description = 'Sinkronisasi permission & role RBAC Karima Syari secara idempotent';

    public function handle(RbacService $rbac): int
    {
        $resetRoles = (bool) $this->option('reset-roles');
        $promoteAdmins = (bool) $this->option('promote-admins');

        $result = $rbac->sync(resetRolePermissions: $resetRoles);

        $this->info("RBAC synced: {$result['permissions']} permissions, {$result['roles']} system roles.");

        if ($promoteAdmins) {
            $promoted = $rbac->promoteLegacyAdmins();
            $this->info("Legacy admin dipromosikan ke Super Admin: {$promoted} user.");
        }

        return self::SUCCESS;
    }
}
