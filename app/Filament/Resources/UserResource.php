<?php

namespace App\Filament\Resources;

use App\Filament\Actions\SensitiveAction;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use App\Services\AdminUserActionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 1;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('id'),
            TextEntry::make('name'),
            TextEntry::make('email'),
            TextEntry::make('role')->badge(),
            TextEntry::make('status')->badge(),
            IconEntry::make('email_verified_at')
                ->label('Verified')
                ->boolean()
                ->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null),
            TextEntry::make('created_at')->dateTime(),
            TextEntry::make('updated_at')->dateTime(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->searchable()->sortable()->wrap(),
                TextColumn::make('email')->searchable()->sortable()->wrap(),
                TextColumn::make('role')->badge()->color(fn (string $state): string => $state === 'admin' ? 'warning' : 'gray')->sortable(),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'active' => 'success',
                    'suspended' => 'warning',
                    'banned', 'deletion_pending' => 'danger',
                    default => 'gray',
                })->sortable(),
                IconColumn::make('email_verified_at')
                    ->label('Verified')
                    ->boolean()
                    ->getStateUsing(fn (User $record): bool => $record->email_verified_at !== null),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')->options([
                    'user' => 'User',
                    'admin' => 'Admin',
                ]),
                SelectFilter::make('status')->options([
                    'active' => 'Active',
                    'suspended' => 'Suspended',
                    'banned' => 'Banned',
                    'deletion_pending' => 'Deletion Pending',
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    self::accountAction('suspend', 'The user is signed out everywhere and cannot sign in.')
                        ->color('danger')
                        ->visible(fn (User $record): bool => $record->status === 'active' && $record->isNot(auth()->user())),
                    self::accountAction('unsuspend', 'The user can sign in again.')
                        ->label('Reactivate')
                        ->visible(fn (User $record): bool => in_array($record->status, ['suspended', 'banned'], true)),
                    self::accountAction('change_role', 'The user is signed out everywhere and returns with the new role.', [
                        Select::make('role')->options(['user' => 'User', 'admin' => 'Admin'])->required(),
                    ])->visible(fn (User $record): bool => $record->isNot(auth()->user())),
                    self::accountAction('require_reset', 'The user is signed out everywhere and must set a new password.')
                        ->label('Require password reset'),
                    self::accountAction('revoke_sessions', 'The user is signed out everywhere and their API tokens stop working.')
                        ->label('Sign out everywhere'),
                ]),
            ])
            ->defaultSort('id', 'desc');
    }

    /**
     * @param  list<Component>  $fields
     */
    private static function accountAction(string $name, string $effect, array $fields = []): Action
    {
        return SensitiveAction::make(
            $name,
            fn (User $admin, User $record, array $data): User => app(AdminUserActionService::class)
                ->execute($admin, $record, $name, (string) $data['reason'], $data),
            $fields,
        )->modalDescription($effect);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
        ];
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
}
