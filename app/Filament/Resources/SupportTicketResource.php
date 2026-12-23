<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupportTicketResource\Pages\ListSupportTickets;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\TicketService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SupportTicketResource extends Resource
{
    protected static ?string $model = SupportTicket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('status')
                ->options([
                    'open' => 'Open',
                    'in_progress' => 'In Progress',
                    'waiting_on_user' => 'Waiting on User',
                    'resolved' => 'Resolved',
                    'closed' => 'Closed',
                ])
                ->required(),
            Select::make('priority')
                ->options([
                    'low' => 'Low',
                    'normal' => 'Normal',
                    'high' => 'High',
                    'urgent' => 'Urgent',
                ])
                ->required(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('id'),
            TextEntry::make('subject'),
            TextEntry::make('user.email')->label('Requester'),
            TextEntry::make('status')->badge(),
            TextEntry::make('priority')->badge(),
            TextEntry::make('last_reply_at')->dateTime(),
            TextEntry::make('created_at')->dateTime(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('subject')->searchable()->limit(50)->wrap(),
                TextColumn::make('user.email')->label('Requester')->searchable()->wrap(),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'open' => 'info',
                    'in_progress', 'waiting_on_user' => 'warning',
                    'resolved' => 'success',
                    'closed' => 'gray',
                    default => 'gray',
                })->sortable(),
                TextColumn::make('priority')->badge()->color(fn (string $state): string => match ($state) {
                    'urgent', 'high' => 'danger',
                    'normal' => 'info',
                    'low' => 'gray',
                    default => 'gray',
                })->sortable(),
                TextColumn::make('last_reply_at')->dateTime()->sortable()->toggleable(),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'open' => 'Open',
                    'in_progress' => 'In Progress',
                    'waiting_on_user' => 'Waiting on User',
                    'resolved' => 'Resolved',
                    'closed' => 'Closed',
                ]),
                SelectFilter::make('priority')->options([
                    'low' => 'Low',
                    'normal' => 'Normal',
                    'high' => 'High',
                    'urgent' => 'Urgent',
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->using(function (SupportTicket $record, array $data): SupportTicket {
                    /** @var User $admin */
                    $admin = auth()->user();

                    return app(TicketService::class)->adminUpdate($admin, $record, (string) $data['status'], (string) $data['priority'], null);
                }),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupportTickets::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return true;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
