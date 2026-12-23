<?php

namespace App\Filament\Resources;

use App\Enums\Module;
use App\Filament\Actions\SensitiveAction;
use App\Filament\Actions\ServiceAction;
use App\Filament\Concerns\BelongsToModule;
use App\Filament\Resources\AiPromptResource\Pages\ListAiPrompts;
use App\Models\AiPrompt;
use App\Models\AiPromptVersion;
use App\Models\User;
use App\Services\AiPromptService;
use App\Support\Api\ApiException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;

class AiPromptResource extends Resource
{
    use BelongsToModule;

    private const STARTER_SCHEMA = [
        'type' => 'object',
        'properties' => ['answer' => ['type' => 'string']],
        'required' => ['answer'],
    ];

    protected static ?string $model = AiPrompt::class;

    protected static ?string $navigationParentItem = 'AI Runs';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'AI prompt';

    protected static ?string $pluralModelLabel = 'AI prompts';

    protected static ?string $navigationLabel = 'Prompts';

    protected static function module(): Module
    {
        return Module::Ai;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->wrap()->description(fn (AiPrompt $record): string => $record->key),
                IconColumn::make('enabled')->boolean()->falseColor('gray'),
                TextColumn::make('published')->label('Published version')->badge()->color('success')->placeholder('Not published')
                    ->state(fn (AiPrompt $record): ?string => ($v = self::published($record)) !== null ? "v{$v->version} · {$v->model}" : null),
                TextColumn::make('draft')->label('Draft')->badge()->color('warning')->placeholder('None')
                    ->state(fn (AiPrompt $record): ?string => ($v = self::draft($record)) !== null ? "v{$v->version}" : null),
            ])
            ->recordActions([
                ServiceAction::make('draft', fn (User $admin, AiPrompt $record, array $data): AiPromptVersion => app(AiPromptService::class)
                    ->saveDraft($record, (string) $data['system_prompt'], self::decodeSchema((string) $data['response_schema']), (string) $data['model']))
                    ->label(fn (AiPrompt $record): string => self::draft($record) !== null ? 'Edit draft' : 'New draft')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->slideOver()
                    ->modalDescription('Users keep getting the published version until you publish this draft.')
                    ->fillForm(function (AiPrompt $record): array {
                        $source = self::draft($record) ?? self::published($record);

                        return [
                            'system_prompt' => $source?->system_prompt,
                            'model' => $source->model ?? config('services.gemini.default_model'),
                            'response_schema' => json_encode($source->response_schema ?? self::STARTER_SCHEMA, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        ];
                    })
                    ->schema([
                        Textarea::make('system_prompt')->label('Instructions for the AI')->required()->maxLength(20000)->rows(10),
                        Select::make('model')->required()->selectablePlaceholder(false)
                            ->options(fn (): array => array_combine((array) config('services.gemini.allowed_models'), (array) config('services.gemini.allowed_models'))),
                        Textarea::make('response_schema')->label('Answer format (JSON schema)')->required()->maxLength(20000)->rows(10)
                            ->extraInputAttributes(['spellcheck' => 'false', 'style' => 'font-family: ui-monospace, monospace; font-size: 0.8125rem'])
                            ->helperText('Every answer has to match this. The starter format is one text field called "answer".'),
                    ])
                    ->modalSubmitActionLabel('Save draft'),
                SensitiveAction::make('publish', function (User $admin, AiPrompt $record, array $data): void {
                    $prompts = app(AiPromptService::class);
                    $draft = $prompts->currentDraft($record) ?? throw new ApiException(409, 'no_draft', 'There is no draft to publish.');
                    $prompts->publish($draft, $admin, (string) $data['reason']);
                })
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->visible(fn (AiPrompt $record): bool => self::draft($record) !== null)
                    ->modalDescription('New AI runs use this version right away. It can no longer be changed.'),
                ActionGroup::make([
                    Action::make('history')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (AiPrompt $record): View => view('filament.version-history', [
                            'versions' => $record->versions()->latest('version')->get()->map(fn (AiPromptVersion $v): array => [
                                'name' => 'v'.$v->version,
                                'status' => $v->status,
                                'date' => $v->published_at ?? $v->created_at,
                                'note' => $v->model,
                                'text' => $v->system_prompt,
                            ]),
                        ])),
                    ServiceAction::make('settings', fn (User $admin, AiPrompt $record, array $data): AiPrompt => app(AiPromptService::class)
                        ->savePrompt($record->key, (string) $data['name'], (bool) $data['enabled'], $admin))
                        ->fillForm(fn (AiPrompt $record): array => $record->only(['name', 'enabled']))
                        ->schema([self::nameField(), self::enabledField()]),
                ]),
            ])
            ->defaultSort('name')
            ->emptyStateHeading('No prompts yet')
            ->emptyStateDescription('Users can only run AI once a prompt is published.');
    }

    public static function createAction(): Action
    {
        return ServiceAction::forPage('create', fn (User $admin, array $data): AiPrompt => app(AiPromptService::class)
            ->createPrompt((string) $data['key'], (string) $data['name'], (bool) $data['enabled'], $admin))
            ->label('New prompt')
            ->schema([
                self::nameField(),
                TextInput::make('key')->required()->maxLength(64)->regex('/^[a-z0-9]+([._-][a-z0-9]+)*$/')
                    ->placeholder('support.triage')
                    ->helperText('What API clients send. Lowercase letters, numbers, dots and dashes. Cannot be changed later.'),
                self::enabledField(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAiPrompts::route('/'),
        ];
    }

    private static function nameField(): TextInput
    {
        return TextInput::make('name')->required()->maxLength(160)->helperText('Users pick the prompt by this name.');
    }

    private static function enabledField(): Toggle
    {
        return Toggle::make('enabled')->default(true)->helperText('While off, users cannot run this prompt.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function decodeSchema(string $json): array
    {
        $schema = json_decode($json, true, 32);

        return is_array($schema) ? $schema : throw new ApiException(422, 'invalid_json', 'The answer format is not valid JSON.');
    }

    private static function draft(AiPrompt $prompt): ?AiPromptVersion
    {
        return app(AiPromptService::class)->currentDraft($prompt);
    }

    private static function published(AiPrompt $prompt): ?AiPromptVersion
    {
        return $prompt->versions()->where('status', 'published')->latest('version')->first();
    }
}
