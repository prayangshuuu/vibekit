<?php

namespace App\Filament\Resources;

use App\Filament\Actions\SensitiveAction;
use App\Filament\Actions\ServiceAction;
use App\Filament\Resources\LegalDocumentResource\Pages\ListLegalDocuments;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\User;
use App\Services\LegalService;
use App\Support\Api\ApiException;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;

class LegalDocumentResource extends Resource
{
    protected static ?string $model = LegalDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 8;

    protected static ?string $slug = 'legal';

    protected static ?string $modelLabel = 'legal document';

    protected static ?string $navigationLabel = 'Legal';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->wrap()->description(fn (LegalDocument $record): string => '/legal/'.$record->slug),
                IconColumn::make('is_required')->label('Must accept')->boolean()->falseColor('gray'),
                TextColumn::make('published')->label('Published version')->badge()->color('success')->placeholder('Not published')
                    ->state(fn (LegalDocument $record): ?string => self::published($record)?->version),
                TextColumn::make('draft')->label('Draft')->badge()->color('warning')->placeholder('None')
                    ->state(fn (LegalDocument $record): ?string => self::draft($record)?->version),
            ])
            ->recordActions([
                ServiceAction::make('draft', fn (User $admin, LegalDocument $record, array $data): LegalDocumentVersion => app(LegalService::class)
                    ->saveDraft($record, (string) $data['version'], (string) $data['body']))
                    ->label(fn (LegalDocument $record): string => self::draft($record) !== null ? 'Edit draft' : 'New draft')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->slideOver()
                    ->modalDescription('Visitors keep seeing the published version until you publish this draft.')
                    ->fillForm(function (LegalDocument $record): array {
                        $source = self::draft($record) ?? self::published($record);

                        return [
                            'version' => self::draft($record)->version ?? now()->toDateString(),
                            'body' => $source?->body_markdown,
                        ];
                    })
                    ->schema([
                        TextInput::make('version')->required()->maxLength(64),
                        MarkdownEditor::make('body')->label('Text')->required()->maxLength(200000)->fileAttachments(false)->disableToolbarButtons(['attachFiles']),
                    ])
                    ->modalSubmitActionLabel('Save draft'),
                SensitiveAction::make('publish', function (User $admin, LegalDocument $record, array $data): void {
                    $legal = app(LegalService::class);
                    $draft = $legal->currentDraft($record) ?? throw new ApiException(409, 'no_draft', 'There is no draft to publish.');
                    $legal->publish($draft, $admin, (string) $data['reason']);
                })
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (LegalDocument $record): bool => self::draft($record) !== null)
                    ->modalDescription(fn (LegalDocument $record): string => 'A published version can never be changed or deleted.'
                        .($record->is_required ? ' Every user must accept it before they can continue.' : '')),
                ActionGroup::make([
                    Action::make('view')->label('View public page')->url(fn (LegalDocument $record): string => '/legal/'.$record->slug)
                        ->visible(fn (LegalDocument $record): bool => self::published($record) !== null),
                    Action::make('history')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (LegalDocument $record): View => view('filament.version-history', [
                            'versions' => $record->versions()->withCount('acceptances')->latest('id')->get()->map(fn (LegalDocumentVersion $v): array => [
                                'name' => $v->version,
                                'status' => $v->status,
                                'date' => $v->published_at ?? $v->created_at,
                                'note' => $v->acceptances_count.' accepted',
                            ]),
                        ])),
                    ServiceAction::make('settings', fn (User $admin, LegalDocument $record, array $data): LegalDocument => app(LegalService::class)
                        ->updateDocument($record, (string) $data['title'], (bool) $data['is_required'], $admin))
                        ->fillForm(fn (LegalDocument $record): array => $record->only(['title', 'is_required']))
                        ->schema(self::settingsFields()),
                    ServiceAction::make('delete', fn (User $admin, LegalDocument $record) => app(LegalService::class)->deleteDocument($record, $admin))
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('The document and its draft are deleted for good.')
                        ->visible(fn (LegalDocument $record): bool => self::published($record) === null),
                ]),
            ])
            ->defaultSort('title')
            ->emptyStateHeading('No legal documents yet')
            ->emptyStateDescription('Start with your terms and your privacy policy.');
    }

    public static function createAction(): Action
    {
        return ServiceAction::forPage('create', fn (User $admin, array $data): LegalDocument => app(LegalService::class)
            ->createDocument((string) $data['title'], (bool) $data['is_required'], $admin))
            ->label('New document')
            ->modalDescription('For the terms and privacy pages that API clients expect, use the titles "Terms" and "Privacy". You can rename them later.')
            ->schema(self::settingsFields());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLegalDocuments::route('/'),
        ];
    }

    /**
     * @return list<TextInput|Toggle>
     */
    private static function settingsFields(): array
    {
        return [
            TextInput::make('title')->required()->maxLength(160),
            Toggle::make('is_required')->label('Users must accept it')->default(true)->helperText('Users are asked to accept every new version before they can continue.'),
        ];
    }

    private static function draft(LegalDocument $document): ?LegalDocumentVersion
    {
        return app(LegalService::class)->currentDraft($document);
    }

    private static function published(LegalDocument $document): ?LegalDocumentVersion
    {
        return $document->versions()->where('status', 'published')->latest('published_at')->latest('id')->first();
    }
}
