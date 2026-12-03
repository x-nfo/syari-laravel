<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Enums\PermissionName;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Roles\Schemas\RoleForm;
use App\Models\Role;
use App\Models\User;
use App\Policies\RolePolicy;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Spatie\Permission\PermissionRegistrar;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    /** @var list<string> */
    protected array $selectedPermissions = [];

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Role $role */
        $role = $this->getRecord();
        $data['permission_groups'] = RoleForm::groupPermissionsForForm($role);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Role $role */
        $role = $this->getRecord();

        $this->selectedPermissions = $role->isProtectedSystemRole()
            ? PermissionName::allValues()
            : RoleForm::extractPermissionNames($data);

        if (! $role->isProtectedSystemRole()) {
            $actor = auth()->user();
            abort_unless($actor instanceof User, 403);
            RolePolicy::assertGrantablePermissions($actor, $this->selectedPermissions);
        }

        unset($data['permission_groups']);

        if ($role->is_system) {
            unset($data['name'], $data['is_system']);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var Role $role */
        $role = $this->getRecord();
        $before = $role->permissions()->pluck('name')->map(static fn (mixed $v): string => (string) $v)->all();

        $role->syncPermissions($this->selectedPermissions);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        sort($before);
        $after = $this->selectedPermissions;
        sort($after);

        if ($before !== $after) {
            activity('rbac')
                ->causedBy(auth()->user())
                ->performedOn($role)
                ->withProperties([
                    'permissions_before' => $before,
                    'permissions_after' => $after,
                ])
                ->log("Hak akses role {$role->name} diperbarui");
        }
    }
}
