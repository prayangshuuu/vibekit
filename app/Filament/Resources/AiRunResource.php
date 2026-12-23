<?php

namespace App\Filament\Resources;

use App\Enums\Module;
use App\Filament\Concerns\BelongsToModule;
use App\Filament\Resources\AiRunResource\Pages\ListAiRuns;
use App\Models\AiRun;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AiRunResource extends Resource
{
    use BelongsToModule;

    protected static ?string $model = AiRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'AI run';

    protected static ?string $navigationLabel = 'AI Runs';

    protected static ?string $pluralModelLabel = 'AI runs';

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('id'),
            TextEntry::make('model'),
            TextEntry::make('status')->badge(),
            TextEntry::make('input_tokens')->numeric(),
            TextEntry::make('output_tokens')->numeric(),
            IconEntry::make('cache_hit')->boolean(),
            TextEntry::make('error_code'),
            TextEntry::make('created_at')->dateTime(),
        ]);
    }

    protected static function module(): Module
    {
        return Module::Ai;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('model')->sortable()->wrap(),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'succeeded' => 'success',
                    'queued', 'running' => 'warning',
                    'failed' => 'danger',
                    default => 'gray',
                })->sortable(),
                TextColumn::make('input_tokens')->numeric()->sortable(),
                TextColumn::make('output_tokens')->numeric()->sortable(),
                IconColumn::make('cache_hit')->boolean(),
                TextColumn::make('created_at')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'queued' => 'Queued',
                    'running' => 'Running',
                    'succeeded' => 'Succeeded',
                    'failed' => 'Failed',
                ]),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiRuns::route('/'),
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
