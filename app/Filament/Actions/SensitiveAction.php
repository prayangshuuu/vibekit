<?php

namespace App\Filament\Actions;

use App\Models\User;
use App\Services\SudoService;
use App\Support\Api\ApiException;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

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
        return Action::make($name)
            ->requiresConfirmation()
            ->schema([
                ...$fields,
                Textarea::make('reason')->required()->maxLength(500)->helperText('Saved in the audit log.'),
            ])
            ->mountUsing(function (Action $action, ?Schema $schema, ListRecords $livewire): void {
                self::requireSudo($action, $livewire);
                $schema?->fill();
            })
            ->action(function (Action $action, Model $record, array $data, ListRecords $livewire) use ($run): void {
                // Again on submit: the confirmation may have expired while the dialog was open.
                self::requireSudo($action, $livewire);

                /** @var User $admin */
                $admin = auth()->user();

                try {
                    $run($admin, $record, $data);
                } catch (ApiException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();
                    $action->halt();
                }

                Notification::make()->success()->title('Done')->send();
            });
    }

    private static function requireSudo(Action $action, ListRecords $livewire): void
    {
        if (app(SudoService::class)->isActive(request())) {
            return;
        }

        session()->put('url.intended', $livewire::getUrl());
        $livewire->redirect('/sudo');
        $action->cancel();
    }
}
