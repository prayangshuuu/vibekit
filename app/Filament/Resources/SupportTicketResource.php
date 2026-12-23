<?php

namespace App\Filament\Resources;

use App\Enums\Module;
use App\Filament\Actions\ServiceAction;
use App\Filament\Concerns\BelongsToModule;
use App\Filament\Resources\SupportTicketResource\Pages\ListSupportTickets;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\TicketService;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

class SupportTicketResource extends Resource
{
    use BelongsToModule;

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

    protected static function module(): Module
    {
        return Module::Tickets;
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
                ServiceAction::make('conversation', fn (User $admin, SupportTicket $record, array $data): SupportMessage => app(TicketService::class)
                    ->reply($admin, $record, (string) $data['body'], (bool) $data['is_internal']))
                    ->label('Open')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->slideOver()
                    ->modalHeading(fn (SupportTicket $record): string => $record->subject)
                    ->modalDescription(fn (SupportTicket $record): string => 'From '.($record->user->email ?? 'a deleted user'))
                    ->modalContent(fn (SupportTicket $record): View => view('filament.ticket-conversation', [
                        'messages' => $record->messages()->with(['sender', 'uploads'])->orderBy('id')->get(),
                        'requesterId' => $record->user_id,
                    ]))
                    ->schema([
                        Textarea::make('body')->label('Reply')->required()->maxLength(10000)->rows(5),
                        Toggle::make('is_internal')->label('Internal note')->helperText('Only admins see internal notes. The user is not notified.'),
                    ])
                    ->modalSubmitActionLabel('Send'),
                EditAction::make()->using(function (SupportTicket $record, array $data): SupportTicket {
                    /** @var User $admin */
                    $admin = auth()->user();

                    return app(TicketService::class)->adminUpdate($admin, $record, (string) $data['status'], (string) $data['priority'], null);
                }),
            ])
            ->recordAction('conversation')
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
