<?php

namespace App\Services;

use App\Enums\PermissionName;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Policies\UserPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

class RbacService
{
    public const string DEFAULT_GUARD = 'web';

    /**
     * Idempotently synchronize all permissions and system roles.
     *
     * @return array{permissions: int, roles: int}
     */
    public function sync(bool $resetRolePermissions = false): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissionCount = 0;
        $roleCount = 0;

        DB::transaction(function () use ($resetRolePermissions, &$permissionCount, &$roleCount): void {
            foreach (PermissionName::cases() as $permissionCase) {
                Permission::query()->firstOrCreate([
                    'name' => $permissionCase->value,
                    'guard_name' => self::DEFAULT_GUARD,
                ]);
                $permissionCount++;
            }

            foreach (SystemRole::cases() as $roleCase) {
                /** @var Role $role */
                $role = Role::query()->firstOrCreate(
                    [
                        'name' => $roleCase->value,
                        'guard_name' => self::DEFAULT_GUARD,
                    ],
                    [
                        'display_name' => $roleCase->label(),
                        'description' => $roleCase->description(),
                        'is_system' => true,
                    ],
                );

                if (! $role->is_system || $role->display_name === null || $role->description === null) {
                    $role->update([
                        'display_name' => $role->display_name ?: $roleCase->label(),
                        'description' => $role->description ?: $roleCase->description(),
                        'is_system' => true,
                    ]);
                }

                if ($role->wasRecentlyCreated || $resetRolePermissions || $roleCase->isProtected()) {
                    $role->syncPermissions($roleCase->defaultPermissionValues());
                }

                $roleCount++;
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [
            'permissions' => $permissionCount,
            'roles' => $roleCount,
        ];
    }

    /**
     * Promote legacy UserRole::Admin users who have no Spatie roles yet into Super Admin.
     */
    public function promoteLegacyAdmins(): int
    {
        $superAdminRole = Role::query()
            ->where('name', SystemRole::SuperAdmin->value)
            ->where('guard_name', self::DEFAULT_GUARD)
            ->first();

        if ($superAdminRole === null) {
            $this->sync();
            $superAdminRole = Role::query()
                ->where('name', SystemRole::SuperAdmin->value)
                ->where('guard_name', self::DEFAULT_GUARD)
                ->firstOrFail();
        }

        $legacyAdmins = User::query()
            ->where('role', UserRole::Admin->value)
            ->whereDoesntHave('roles')
            ->get();

        foreach ($legacyAdmins as $admin) {
            $admin->assignRole($superAdminRole);
        }

        if ($legacyAdmins->isNotEmpty()) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return $legacyAdmins->count();
    }

    /**
     * Synchronize a user's roles, keep legacy users.role aligned, and write an audit log entry.
     *
     * @param  list<string>  $roleNames
     *
     * @throws AuthorizationException
     */
    public function syncUserRoles(User $target, array $roleNames, ?User $actor = null): void
    {
        if (! $target instanceof Staff) {
            // RBAC lives in the staff `web` guard. Re-read the shared account row
            // as a plain user so a customer promoted from the buyer page is
            // assigned staff roles in the correct guard.
            $target = User::query()->whereKey($target->getKey())->firstOrFail();
        }

        $before = $target->getRoleNames()->values()->all();

        $normalizedRoles = array_values(array_unique(array_filter(
            $roleNames,
            static fn (string $name): bool => trim($name) !== '',
        )));

        if ($actor !== null && ! $actor->isSuperAdmin()) {
            if ($actor->is($target)) {
                throw new AuthorizationException('Anda tidak dapat mengubah role akun sendiri.');
            }

            if (! UserPolicy::actorOutranksOrMatches($actor, $target)) {
                throw new AuthorizationException('Anda tidak memiliki izin untuk mengubah role pengguna ini.');
            }

            if (in_array(SystemRole::SuperAdmin->value, $normalizedRoles, true)) {
                throw new AuthorizationException('Hanya Super Admin yang dapat menetapkan role Super Admin.');
            }

            $roles = Role::query()
                ->with('permissions')
                ->whereIn('name', $normalizedRoles)
                ->get();

            if ($roles->count() !== count($normalizedRoles)) {
                throw new AuthorizationException('Sebagian role yang dipilih tidak ditemukan.');
            }

            foreach ($roles as $role) {
                $rolePermissions = array_values(
                    $role->permissions
                        ->pluck('name')
                        ->map(static fn (mixed $value): string => (string) $value)
                        ->all(),
                );

                if (! RolePolicy::actorHoldsAllPermissions($actor, $rolePermissions)) {
                    throw new AuthorizationException('Anda tidak dapat menetapkan role dengan hak akses melebihi milik Anda.');
                }
            }
        }

        DB::transaction(static function () use ($target, $normalizedRoles): void {
            $target->syncRoles($normalizedRoles);
            $target->unsetRelation('roles');
            $target->unsetRelation('permissions');

            $hasSuperAdminRole = in_array(SystemRole::SuperAdmin->value, $normalizedRoles, true);
            $hasPanelPermission = $hasSuperAdminRole
                || $target->checkPermissionTo(PermissionName::PanelAccess->value);

            $desiredAccountRole = $hasPanelPermission ? UserRole::Admin : UserRole::Customer;

            if ($target->role !== $desiredAccountRole) {
                $target->forceFill(['role' => $desiredAccountRole])->save();
            }
        });

        $after = $target->refresh()->getRoleNames()->values()->all();

        if ($before !== $after) {
            activity('rbac')
                ->causedBy($actor)
                ->performedOn($target)
                ->withProperties([
                    'roles_before' => $before,
                    'roles_after' => $after,
                ])
                ->log("Role pengguna {$target->email} diperbarui");
        }
    }
}
