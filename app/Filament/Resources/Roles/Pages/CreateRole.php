<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Models\Role;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Services\RbacService;
use Filament\Resources\Pages\CreateRecord;
use Spatie\Permission\PermissionRegistrar;

class CreateRole extends CreateRecord
{
    protected static string $resource = RoleResource::class;

    /** @var list<string> */
    protected array $selectedPermissions = [];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->selectedPermissions = RoleForm::extractPermissionNames($data);
        unset($data['permission_groups']);

        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);
        RolePolicy::assertGrantablePermissions($actor, $this->selectedPermissions);

        $data['guard_name'] = RbacService::DEFAULT_GUARD;
        $data['is_system'] = false;

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var Role $role */
        $role = $this->getRecord();
        $role->syncPermissions($this->selectedPermissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        activity('rbac')
            ->causedBy(auth()->user())
            ->performedOn($role)
            ->withProperties(['permissions' => $this->selectedPermissions])
            ->log("Role baru {$role->name} dibuat dengan ".count($this->selectedPermissions).' hak akses');
    }
}
