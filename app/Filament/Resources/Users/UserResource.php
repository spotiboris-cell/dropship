<?php

namespace App\Filament\Resources\Users;

use App\Filament\Concerns\AdminOnly;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = User::class;

    protected static ?string $modelLabel = 'korisnik';

    protected static ?string $pluralModelLabel = 'Korisnici';

    protected static string|UnitEnum|null $navigationGroup = 'Podešavanja';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Ime')->required()->maxLength(190),
            TextInput::make('email')->label('E-mail')->email()->required()->unique()->maxLength(190),
            TextInput::make('password')->label('Lozinka')->password()->revealable()->minLength(12)
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn (?string $state) => filled($state))
                ->helperText('Najmanje 12 znakova. Kod izmjene ostavi prazno ako se ne mijenja.'),
            Select::make('role')->label('Uloga')->options(['admin' => 'Administrator', 'operater' => 'Operater'])->required()
                ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false),
        ]);
    }

    /** Uloga namjerno nije u $fillable, pa se upisuje samo ovdje, gdje pristup ima samo administrator. */
    public static function store(User $user, array $data): User
    {
        $user->fill($data);

        if (isset($data['role'])) {
            $user->role = $data['role'];
        }

        $user->save();

        return $user;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Ime'),
                TextColumn::make('email')->label('E-mail'),
                TextColumn::make('role')->label('Uloga')->formatStateUsing(fn (string $state) => $state === 'admin' ? 'Administrator' : 'Operater'),
            ])
            ->recordActions([EditAction::make()->using(fn (User $record, array $data) => self::store($record, $data)), DeleteAction::make()->hidden(fn (User $record) => $record->is(auth()->user()))]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
