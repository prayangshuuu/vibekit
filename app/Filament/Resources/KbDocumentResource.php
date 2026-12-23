<?php

namespace App\Filament\Resources;

use App\Enums\Module;
use App\Filament\Actions\ServiceAction;
use App\Filament\Concerns\BelongsToModule;
use App\Filament\Resources\KbDocumentResource\Pages\ListKbDocuments;
use App\Models\KbDocument;
use App\Models\User;
use App\Services\KbDocumentService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;

class KbDocumentResource extends Resource
{
    use BelongsToModule;

    protected static ?string $model = KbDocument::class;

    protected static ?string $navigationParentItem = 'AI Runs';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'ai-knowledge';

    protected static ?string $modelLabel = 'knowledge document';

    protected static ?string $pluralModelLabel = 'AI knowledge';

    protected static ?string $navigationLabel = 'Knowledge';

    protected static function module(): Module
    {
        return Module::Ai;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('latestRevision'))
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->wrap(),
                IconColumn::make('visible')->label('Used in answers')->boolean()->falseColor('gray')
                    ->state(fn (KbDocument $record): bool => $record->visibility !== 'hidden' && $record->active_revision_id !== null),
                TextColumn::make('latestRevision.status')->label('Indexing')->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'pending', 'processing' => 'In progress',
                        'active' => 'Ready',
                        default => 'Failed',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'pending', 'processing' => 'warning',
                        'active' => 'success',
                        default => 'danger',
                    })
                    ->tooltip(fn (KbDocument $record): ?string => $record->latestRevision?->status === 'failed'
                        ? 'Check the Gemini key in App settings, then use Replace text to try again.'
                        : null),
                TextColumn::make('latestRevision.chunk_count')->label('Pieces')->numeric(),
                TextColumn::make('updated_at')->since()->sortable(),
            ])
            ->recordActions([
                ServiceAction::make('replace', fn (User $admin, KbDocument $record, array $data) => app(KbDocumentService::class)
                    ->replaceText($admin, $record, self::text($data)))
                    ->label('Replace text')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->modalDescription('The current text stays in use until the new one is ready.')
                    ->schema(self::textFields()),
                ActionGroup::make([
                    ServiceAction::make('settings', fn (User $admin, KbDocument $record, array $data): KbDocument => app(KbDocumentService::class)
                        ->update($admin, $record, (string) $data['title'], (bool) $data['visible']))
                        ->fillForm(fn (KbDocument $record): array => ['title' => $record->title, 'visible' => $record->visibility !== 'hidden'])
                        ->schema(self::settingsFields()),
                    ServiceAction::make('delete', fn (User $admin, KbDocument $record) => app(KbDocumentService::class)->delete($admin, $record))
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('The document is deleted for good, and AI answers stop using it.'),
                ]),
            ])
            ->defaultSort('id', 'desc')
            // Indexing runs in the background, so keep the status current.
            ->poll('10s')
            ->emptyStateHeading('No documents yet')
            ->emptyStateDescription('Add text that the AI should use when it answers, such as your help articles.');
    }

    public static function createAction(): Action
    {
        return ServiceAction::forPage('create', fn (User $admin, array $data): KbDocument => app(KbDocumentService::class)
            ->create($admin, (string) $data['title'], (bool) $data['visible'], self::text($data)))
            ->label('New document')
            ->modalDescription('The text is sent to Google Gemini to be indexed, and any user may see parts of it in an AI answer.')
            ->schema([...self::settingsFields(), ...self::textFields()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKbDocuments::route('/'),
        ];
    }

    /**
     * @return list<TextInput|Toggle>
     */
    private static function settingsFields(): array
    {
        return [
            TextInput::make('title')->required()->maxLength(200),
            Toggle::make('visible')->label('Use in AI answers')->default(true),
        ];
    }

    /**
     * @return list<Textarea|FileUpload>
     */
    private static function textFields(): array
    {
        return [
            Textarea::make('text')->rows(10)->maxLength(KbDocumentService::MAX_CHARS)->requiredWithout('file')->validationMessages(['required_without' => 'Paste the text or choose a file.']),
            FileUpload::make('file')->label('Or a text file')->storeFiles(false)->maxSize(1024)
                ->acceptedFileTypes(['text/plain', 'text/markdown', 'text/x-markdown'])
                ->mimeTypeMap(['md' => 'text/markdown'])
                ->helperText('Plain text or Markdown, up to 1 MB. A file is used instead of pasted text.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function text(array $data): string
    {
        $file = $data['file'] ?? null;

        return $file instanceof UploadedFile ? (string) $file->get() : (string) ($data['text'] ?? '');
    }
}
