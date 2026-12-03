<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Enums\PermissionName;
use App\Filament\Resources\ActivityLogs\Pages\ListActivityLogs;
use App\Filament\Resources\ActivityLogs\Pages\ViewActivityLog;
use App\Filament\Resources\ActivityLogs\Schemas\ActivityLogInfolist;
use App\Filament\Resources\ActivityLogs\Tables\ActivityLogsTable;
use App\Models\Activity;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ActivityLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Akses & Keamanan';

    protected static ?string $navigationLabel = 'Audit Log';

    protected static ?string $modelLabel = 'Aktivitas';

    protected static ?string $pluralModelLabel = 'Audit Log Aktivitas';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'description';

    /**
     * @return Builder<Activity>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Activity> $query */
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        $restrictedLogs = [];
        if (! $user->hasPermission(PermissionName::RolesView)) {
            $restrictedLogs[] = 'rbac';
        }
        if (! $user->hasPermission(PermissionName::UsersView)) {
            $restrictedLogs[] = 'users';
        }
        if (! $user->hasPermission(PermissionName::SettingsView)) {
            $restrictedLogs[] = 'site_settings';
        }

        if ($restrictedLogs !== []) {
            $query->where(static function (Builder $q) use ($restrictedLogs): void {
                $q->whereNull('log_name')
                    ->orWhereNotIn('log_name', $restrictedLogs);
            });
        }

        return $query;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return ActivityLogInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ActivityLogsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivityLogs::route('/'),
            'view' => ViewActivityLog::route('/{record}'),
        ];
    }
}
