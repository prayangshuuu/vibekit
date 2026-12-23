<?php

namespace App\Filament\Actions;

use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;

/**
 * An admin action that needs a stated reason. Unlike its API route, it does not ask the admin to confirm their identity again:
 * the panel relies on the two-factor sign-in alone.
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
            ->action(fn (Action $action, array $data) => ServiceAction::run($action, fn (User $admin) => $run($admin, $data, $action)));
    }
}
