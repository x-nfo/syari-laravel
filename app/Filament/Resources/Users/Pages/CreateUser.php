<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\RbacService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<string> */
    protected array $selectedRoles = [];

    protected bool $shouldSyncRoles = false;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $rawRoles = $data['rbac_roles'] ?? null;
        unset($data['rbac_roles']);

        if (! is_array($rawRoles) || $rawRoles === []) {
            throw ValidationException::withMessages([
                'rbac_roles' => 'Pilih minimal satu role RBAC agar akun staf dapat mengakses panel.',
            ]);
        }

        if (Gate::allows('assignRoles', User::class)) {
            $roles = array_values(array_filter($rawRoles, 'is_string'));
            $actor = auth()->user();

            if (! ($actor instanceof User && $actor->isSuperAdmin()) && in_array(SystemRole::SuperAdmin->value, $roles, true)) {
                abort(403, 'Hanya Super Admin yang dapat menetapkan role Super Admin.');
            }

            $this->selectedRoles = $roles;
            $this->shouldSyncRoles = true;
        }

        unset($data['role'], $data['has_password']);

        return $data;
    }

    protected function afterCreate(): void
    {
        /** @var User $user */
        $user = $this->getRecord();

        $user->forceFill([
            'role' => UserRole::Customer,
            'has_password' => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        if ($this->shouldSyncRoles) {
            $actor = auth()->user();
            app(RbacService::class)->syncUserRoles(
                target: $user,
                roleNames: $this->selectedRoles,
                actor: $actor instanceof User ? $actor : null,
            );
        }
    }
}
