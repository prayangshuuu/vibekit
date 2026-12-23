<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FaqCategoryResource\Pages\ListFaqCategories;
use App\Models\FaqCategory;
use App\Models\User;
use App\Services\FaqService;
use App\Support\Api\ApiException;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FaqCategoryResource extends Resource
{
    protected static ?string $model = FaqCategory::class;

    protected static ?string $navigationParentItem = 'FAQ';

    protected static ?int $navigationSort = 8;

    protected static ?string $modelLabel = 'category';

    protected static ?string $pluralModelLabel = 'FAQ categories';

    protected static ?string $navigationLabel = 'Categories';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('sort_order')->label('Position')->integer()->minValue(0)->maxValue(100000)->default(0)->required()->helperText('Lower numbers come first.'),
            Toggle::make('is_published')->label('Published')->helperText('While off, every question in it is hidden from visitors.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable()->wrap(),
                TextColumn::make('items_count')->label('Questions')->counts('items')->sortable(),
                IconColumn::make('is_published')->label('Published')->boolean(),
                TextColumn::make('sort_order')->label('Position')->sortable(),
            ])
            ->recordActions([
                EditAction::make()->using(fn (FaqCategory $record, array $data): FaqCategory => app(FaqService::class)->upsertCategory(
                    $record->slug,
                    (string) $data['name'],
                    (int) $data['sort_order'],
                    (bool) $data['is_published'],
                    self::admin(),
                )),
                DeleteAction::make()->using(function (FaqCategory $record, DeleteAction $action): bool {
                    try {
                        app(FaqService::class)->deleteCategory($record, self::admin());
                    } catch (ApiException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                        $action->cancel();
                    }

                    return true;
                }),
            ])
            ->defaultSort('sort_order')
            ->emptyStateHeading('No categories yet')
            ->emptyStateDescription('Every question belongs to a category, so start here.');
    }

    public static function createAction(): CreateAction
    {
        return CreateAction::make()->label('New category')->using(fn (array $data): FaqCategory => app(FaqService::class)->createCategory(
            (string) $data['name'],
            (int) $data['sort_order'],
            (bool) $data['is_published'],
            self::admin(),
        ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFaqCategories::route('/'),
        ];
    }

    private static function admin(): User
    {
        /** @var User $admin */
        $admin = auth()->user();

        return $admin;
    }
}
