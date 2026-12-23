<?php

namespace App\Filament\Resources;

use App\Enums\Module;
use App\Filament\Actions\SensitiveAction;
use App\Filament\Concerns\BelongsToModule;
use App\Filament\Resources\ReferralConversionResource\Pages\ListReferralConversions;
use App\Models\ReferralConversion;
use App\Models\User;
use App\Services\ReferralService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ReferralConversionResource extends Resource
{
    use BelongsToModule;

    protected static ?string $model = ReferralConversion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserPlus;

    protected static ?int $navigationSort = 4;

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('id'),
            TextEntry::make('referrer.email')->label('Referrer'),
            TextEntry::make('referredUser.email')->label('Referred'),
            TextEntry::make('source')->badge(),
            TextEntry::make('status')->badge(),
            TextEntry::make('abuse_reason'),
            TextEntry::make('created_at')->dateTime(),
        ]);
    }

    protected static function module(): Module
    {
        return Module::Referrals;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('referrer.email')->label('Referrer')->searchable()->wrap(),
                TextColumn::make('referredUser.email')->label('Referred')->searchable()->wrap(),
                TextColumn::make('source')->badge()->sortable(),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'qualified', 'rewarded' => 'success',
                    'flagged' => 'warning',
                    'rejected' => 'danger',
                    default => 'gray',
                })->sortable(),
                TextColumn::make('abuse_reason')->limit(40)->wrap()->toggleable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'signed_up' => 'Signed Up',
                    'qualified' => 'Qualified',
                    'flagged' => 'Flagged',
                    'rejected' => 'Rejected',
                    'rewarded' => 'Rewarded',
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make([
                    self::reviewAction('approve')
                        ->visible(fn (ReferralConversion $record): bool => in_array($record->status, ['signed_up', 'flagged'], true)),
                    self::reviewAction('reward', [
                        TextInput::make('amount')->label('Amount (USD)')->numeric()->minValue(0.01)->maxValue(1000)->default(10)->required(),
                    ])->visible(fn (ReferralConversion $record): bool => $record->status === 'qualified'),
                    self::reviewAction('reject')
                        ->color('danger')
                        ->visible(fn (ReferralConversion $record): bool => ! in_array($record->status, ['rejected', 'rewarded'], true)),
                ]),
            ])
            ->defaultSort('id', 'desc');
    }

    /**
     * @param  list<Component>  $fields
     */
    private static function reviewAction(string $decision, array $fields = []): Action
    {
        return SensitiveAction::make(
            $decision,
            fn (User $admin, ReferralConversion $record, array $data): ReferralConversion => app(ReferralService::class)
                ->review($admin, $record, $decision, (string) $data['reason'], (int) round((float) ($data['amount'] ?? 0) * 100)),
            $fields,
        );
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReferralConversions::route('/'),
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
