<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AuditEventResource\Pages\ListAuditEvents;
use App\Models\AuditEvent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class AuditEventResource extends Resource
{
    protected static ?string $model = AuditEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('action')->searchable()->sortable(),
                TextColumn::make('outcome')->badge()->sortable(),
                TextColumn::make('actor_ref')->label('Actor')->searchable(),
                TextColumn::make('subject_type')->sortable(),
                TextColumn::make('subject_id')->searchable(),
                TextColumn::make('reason')->limit(40),
                TextColumn::make('occurred_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('outcome')->options([
                    'success' => 'Success',
                    'denied' => 'Denied',
                    'failure' => 'Failure',
                ]),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuditEvents::route('/'),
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
