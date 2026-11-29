<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Enums\PermissionName;
use App\Models\Role;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        $permissionSections = [];

        foreach (PermissionName::grouped() as $groupLabel => $permissions) {
            $groupKey = self::groupKey($groupLabel);

            $options = [];
            foreach ($permissions as $permission) {
                $options[$permission->value] = $permission->label();
            }

            $permissionSections[] = Section::make($groupLabel)
                ->compact()
                ->collapsible()
                ->schema([
                    CheckboxList::make("permission_groups.{$groupKey}")
                        ->hiddenLabel()
                        ->options($options)
                        ->columns(2)
                        ->bulkToggleable()
                        ->disabled(static fn (?Role $record): bool => $record !== null && $record->isProtectedSystemRole()),
                ]);
        }

        return $schema->components([
            Section::make('Informasi Role')
                ->description('Definisikan nama role dan ruang lingkup tanggung jawabnya.')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('display_name')
                        ->label('Nama Tampilan')
                        ->placeholder('Contoh: Admin Operasional')
                        ->required()
                        ->maxLength(120),
                    TextInput::make('name')
                        ->label('Identifier / Slug Role')
                        ->placeholder('contoh: admin_operasional')
                        ->helperText('Gunakan huruf kecil, angka, dan garis bawah (_). Slug role sistem tidak dapat diubah.')
                        ->required()
                        ->maxLength(80)
                        ->regex('/^[a-z0-9_]+$/')
                        ->unique(ignoreRecord: true)
                        ->disabled(static fn (?Role $record): bool => $record !== null && $record->is_system)
                        ->dehydrated(static fn (?Role $record): bool => $record === null || ! $record->is_system),
                    TextInput::make('description')
                        ->label('Deskripsi Singkat')
                        ->placeholder('Jelaskan tugas dan batasan akses role ini.')
                        ->maxLength(255)
                        ->columnSpanFull(),
                ]),

            Section::make('Matriks Hak Akses (Permissions)')
                ->description(static fn (?Role $record): string => $record !== null && $record->isProtectedSystemRole()
                    ? 'Super Admin selalu memiliki seluruh hak akses sistem dan tidak dapat dibatasi.'
                    : 'Centang hak akses granular yang diberikan ke role ini. Aktifkan "Akses Panel Admin" jika role perlu masuk ke /admin.')
                ->columnSpanFull()
                ->schema($permissionSections),
        ]);
    }

    public static function groupKey(string $groupLabel): string
    {
        return Str::slug($groupLabel, '_');
    }

    /**
     * Build nested permission_groups form state from a Role model.
     *
     * @return array<string, list<string>>
     */
    public static function groupPermissionsForForm(Role $role): array
    {
        $assigned = $role->isProtectedSystemRole()
            ? PermissionName::allValues()
            : $role->permissions()->pluck('name')->map(static fn (mixed $v): string => (string) $v)->all();

        $assignedLookup = array_flip($assigned);
        $grouped = [];

        foreach (PermissionName::grouped() as $groupLabel => $permissions) {
            $groupKey = self::groupKey($groupLabel);
            $grouped[$groupKey] = [];

            foreach ($permissions as $permission) {
                if (isset($assignedLookup[$permission->value])) {
                    $grouped[$groupKey][] = $permission->value;
                }
            }
        }

        return $grouped;
    }

    /**
     * Flatten permission_groups form payload into a unique list of valid permission names.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function extractPermissionNames(array $data): array
    {
        $validLookup = array_flip(PermissionName::allValues());
        $groups = $data['permission_groups'] ?? [];

        if (! is_array($groups)) {
            return [];
        }

        $selected = [];

        foreach ($groups as $items) {
            if (! is_array($items)) {
                continue;
            }

            foreach ($items as $item) {
                if (is_string($item) && isset($validLookup[$item])) {
                    $selected[$item] = $item;
                }
            }
        }

        return array_values($selected);
    }
}
