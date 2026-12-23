<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FaqItemResource\Pages\ListFaqItems;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\User;
use App\Services\FaqService;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\MarkdownEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class FaqItemResource extends Resource
{
    protected static ?string $model = FaqItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'faq';

    protected static ?string $modelLabel = 'question';

    protected static ?string $pluralModelLabel = 'FAQ';

    protected static ?string $navigationLabel = 'FAQ';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('category_id')
                ->label('Category')
                ->relationship('category', 'name')
                ->required()
                ->helperText(fn (): ?string => FaqCategory::query()->exists() ? null : 'Add a category first, under FAQ > Categories.'),
            TextInput::make('question')->required()->maxLength(255),
            MarkdownEditor::make('answer_markdown')
                ->label('Answer')
                ->required()
                ->maxLength(20000)
                ->fileAttachments(false)
                ->disableToolbarButtons(['attachFiles']),
            TextInput::make('sort_order')->label('Position')->integer()->minValue(0)->maxValue(100000)->default(0)->required()->helperText('Lower numbers come first.'),
            Toggle::make('is_published')->label('Published')->helperText('Visitors see it once its category is published too.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('question')->searchable()->sortable()->wrap(),
                TextColumn::make('category.name')->badge()->color('gray'),
                IconColumn::make('is_published')->label('Published')->boolean(),
                TextColumn::make('sort_order')->label('Position')->sortable(),
                TextColumn::make('updated_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('category')->relationship('category', 'name'),
                TernaryFilter::make('is_published')->label('Published'),
            ])
            ->recordActions([
                EditAction::make()->using(fn (FaqItem $record, array $data): FaqItem => app(FaqService::class)->updateItem(
                    $record,
                    (string) $data['question'],
                    (string) $data['answer_markdown'],
                    (int) $data['sort_order'],
                    (bool) $data['is_published'],
                    self::admin(),
                    FaqCategory::query()->findOrFail((int) $data['category_id']),
                )),
                DeleteAction::make()->using(function (FaqItem $record): bool {
                    app(FaqService::class)->deleteItem($record, self::admin());

                    return true;
                }),
            ])
            ->defaultSort('sort_order')
            ->emptyStateHeading('No questions yet')
            ->emptyStateDescription('Published questions appear on the public FAQ page.');
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->label('New question')->using(fn (array $data): FaqItem => app(FaqService::class)->createItem(
            FaqCategory::query()->findOrFail((int) $data['category_id']),
            (string) $data['question'],
            (string) $data['answer_markdown'],
            (int) $data['sort_order'],
            (bool) $data['is_published'],
            self::admin(),
        ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFaqItems::route('/'),
        ];
    }

    private static function admin(): User
    {
        /** @var User $admin */
        $admin = auth()->user();

        return $admin;
    }
}
