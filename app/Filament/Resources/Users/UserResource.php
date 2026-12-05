<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\Staff;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = Staff::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Akses & Keamanan';

    protected static ?string $navigationLabel = 'Staf & Hak Akses';

    protected static ?string $modelLabel = 'Staf';

    protected static ?string $pluralModelLabel = 'Staf & Hak Akses';

    protected static ?int $navigationSort = 2;

    /**
     * Only accounts with admin panel access. Buyers live in {@see CustomerResource}.
     *
     * @return Builder<Staff>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Staff> $query */
        $query = parent::getEloquentQuery();

        return $query->staff();
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
