<?php

namespace App\Filament\Actions;

use App\Models\User;
use App\Services\SudoService;
use App\Support\Api\ApiException;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * An admin action with the same rules as its API route: a recently confirmed identity and a stated reason.
 * The change itself must go through a service, which applies the business rules and writes the audit log.
 */
final class SensitiveAction
{
    /**
     * @template TModel of Model
     *
     * @param  Closure(User, TModel, array<string, mixed>): mixed  $run
     * @param  list<Component>  $fields
     */
    public static function make(string $name, Closure $run, array $fields = []): Action
    {
        return self::forPage($name, function (User $admin, array $data, Action $action) use ($run): void {
            /** @var TModel $record */
            $record = $action->getRecord();
            $run($admin, $record, $data);
        }, $fields);
    }

    /**
     * The same rules for a change that is not about one table row.
     *
     * @param  Closure(User, array<string, mixed>, Action): mixed  $run
     * @param  list<Component>  $fields
     */
    public static function forPage(string $name, Closure $run, array $fields = []): Action
    {
        return Action::make($name)
            ->requiresConfirmation()
            ->schema([
                ...$fields,
                Textarea::make('reason')->required()->maxLength(500)->helperText('Saved in the audit log.'),
            ])
            ->mountUsing(function (Action $action, ?Schema $schema, Page $livewire): void {
                self::requireSudo($action, $livewire);
                $schema?->fill();
            })
            ->action(function (Action $action, array $data, Page $livewire) use ($run): void {
                // Again on submit: the confirmation may have expired while the dialog was open.
                self::requireSudo($action, $livewire);

                /** @var User $admin */
                $admin = auth()->user();

                try {
                    $run($admin, $data, $action);
                } catch (ApiException|ValidationException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Done')->send();
            });
    }

    private static function requireSudo(Action $action, Page $livewire): void
    {
        if (app(SudoService::class)->isActive(request())) {
            return;
        }

        session()->put('url.intended', $livewire::getUrl());
        $livewire->redirect('/sudo');
        $action->cancel();
    }
}
