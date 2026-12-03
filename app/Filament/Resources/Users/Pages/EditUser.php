<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\SystemRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\RbacService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Gate;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<string> */
    protected array $selectedRoles = [];

    protected bool $shouldSyncRoles = false;

    protected bool $passwordWasUpdated = false;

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
        /** @var User $user */
        $user = $this->getRecord();
        $data['rbac_roles'] = $user->getRoleNames()->values()->all();

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $target */
        $target = $this->getRecord();

        $rawRoles = $data['rbac_roles'] ?? null;
        unset($data['rbac_roles']);

        if (is_array($rawRoles) && Gate::allows('assignRoles', $target)) {
            $roles = array_values(array_filter($rawRoles, 'is_string'));
            $actor = auth()->user();

            if (! ($actor instanceof User && $actor->isSuperAdmin()) && in_array(SystemRole::SuperAdmin->value, $roles, true)) {
                abort(403, 'Hanya Super Admin yang dapat menetapkan role Super Admin.');
            }

            // Prevent a Super Admin from accidentally locking themselves out
            if ($actor instanceof User && $actor->is($target) && $target->hasRole(SystemRole::SuperAdmin->value) && ! in_array(SystemRole::SuperAdmin->value, $roles, true)) {
                $roles[] = SystemRole::SuperAdmin->value;
            }

            $this->selectedRoles = $roles;
            $this->shouldSyncRoles = true;
        }

        if (isset($data['password']) && is_string($data['password']) && $data['password'] !== '') {
            $this->passwordWasUpdated = true;
        }

        unset($data['role'], $data['has_password']);

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var User $user */
        $user = $this->getRecord();

        if ($this->passwordWasUpdated && ! $user->has_password) {
            $user->forceFill(['has_password' => true])->save();
        }

        if (! $this->shouldSyncRoles) {
            return;
        }

        $actor = auth()->user();

        app(RbacService::class)->syncUserRoles(
            target: $user,
            roleNames: $this->selectedRoles,
            actor: $actor instanceof User ? $actor : null,
        );
    }
}
