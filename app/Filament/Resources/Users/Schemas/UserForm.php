<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\SystemRole;
use App\Models\Role;
use App\Models\User;
use App\Policies\RolePolicy;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Akun')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label('Nama Lengkap')
                        ->required()
                        ->maxLength(120),
                    TextInput::make('email')
                        ->label('Alamat Email')
                        ->email()
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->maxLength(255),
                    TextInput::make('phone')
                        ->label('Nomor Telepon / WhatsApp')
                        ->tel()
                        ->maxLength(40),
                    Select::make('locale')
                        ->label('Bahasa Default')
                        ->options([
                            'id' => 'Bahasa Indonesia',
                            'en' => 'English',
                        ])
                        ->default('id')
                        ->required(),
                    TextInput::make('password')
                        ->label('Kata Sandi')
                        ->password()
                        ->revealable()
                        ->required(static fn (string $operation): bool => $operation === 'create')
                        ->dehydrated(static fn (?string $state): bool => filled($state))
                        ->rule(Password::defaults())
                        ->helperText(static fn (string $operation): string => $operation === 'edit'
                            ? 'Kosongkan jika tidak ingin mengubah kata sandi.'
                            : 'Minimal sesuai kebijakan keamanan password aplikasi.')
                        ->columnSpanFull(),
                ]),

            Section::make('Role & Hak Akses (RBAC)')
                ->description('Tetapkan satu atau lebih role RBAC untuk staf. Mengosongkan semua role menurunkan akun menjadi pelanggan storefront tanpa akses panel.')
                ->columnSpanFull()
                ->visible(static fn (?User $record): bool => Gate::allows('assignRoles', $record ?? User::class))
                ->schema([
                    CheckboxList::make('rbac_roles')
                        ->label('Role RBAC Aktif')
                        ->options(static fn (): array => self::assignableRoleOptions())
                        ->descriptions(static fn (): array => self::assignableRoleDescriptions())
                        ->required(static fn (string $operation): bool => $operation === 'create')
                        ->validationMessages([
                            'required' => 'Pilih minimal satu role RBAC agar akun staf dapat mengakses panel.',
                        ])
                        ->columns(2),
                ]),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function assignableRoleOptions(): array
    {
        $actor = auth()->user();
        $canAssignSuperAdmin = $actor instanceof User && $actor->isSuperAdmin();

        return Role::query()
            ->with('permissions')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->filter(static function (Role $role) use ($actor, $canAssignSuperAdmin): bool {
                if ($canAssignSuperAdmin) {
                    return true;
                }

                if ($role->isProtectedSystemRole() || ! ($actor instanceof User)) {
                    return false;
                }

                $permissions = array_values(
                    $role->permissions
                        ->pluck('name')
                        ->map(static fn (mixed $value): string => (string) $value)
                        ->all(),
                );

                return RolePolicy::actorHoldsAllPermissions($actor, $permissions);
            })
            ->mapWithKeys(static fn (Role $role): array => [$role->name => $role->displayLabel()])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function assignableRoleDescriptions(): array
    {
        $actor = auth()->user();
        $canAssignSuperAdmin = $actor instanceof User && $actor->isSuperAdmin();

        return Role::query()
            ->with('permissions')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get()
            ->filter(static function (Role $role) use ($actor, $canAssignSuperAdmin): bool {
                if ($canAssignSuperAdmin) {
                    return true;
                }

                if ($role->isProtectedSystemRole() || ! ($actor instanceof User)) {
                    return false;
                }

                $permissions = array_values(
                    $role->permissions
                        ->pluck('name')
                        ->map(static fn (mixed $value): string => (string) $value)
                        ->all(),
                );

                return RolePolicy::actorHoldsAllPermissions($actor, $permissions);
            })
            ->mapWithKeys(static fn (Role $role): array => [
                $role->name => (string) ($role->description ?: (SystemRole::tryFrom($role->name)?->description() ?? '')),
            ])
            ->all();
    }
}
