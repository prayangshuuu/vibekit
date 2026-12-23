<?php

namespace App\Filament\Actions;

use App\Models\User;
use App\Support\Api\ApiException;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A panel action that calls a service. A rule the service enforces is shown as a message, and the dialog stays open.
 */
final class ServiceAction
{
    /**
     * For a table row. Use SensitiveAction when the change needs a reason.
     *
     * @template TModel of Model
     *
     * @param  Closure(User, TModel, array<string, mixed>): mixed  $run
     */
    public static function make(string $name, Closure $run): Action
    {
        return self::forPage($name, function (User $admin, array $data, Action $action) use ($run): void {
            /** @var TModel $record */
            $record = $action->getRecord();
            $run($admin, $record, $data);
        });
    }

    /**
     * @param  Closure(User, array<string, mixed>, Action): mixed  $run
     */
    public static function forPage(string $name, Closure $run): Action
    {
        return Action::make($name)->action(fn (Action $action, array $data) => self::run($action, fn (User $admin) => $run($admin, $data, $action)));
    }

    /**
     * @param  Closure(User): mixed  $run
     */
    public static function run(Action $action, Closure $run): void
    {
        /** @var User $admin */
        $admin = auth()->user();

        try {
            $run($admin);
        } catch (ApiException|ValidationException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title('Done')->send();
    }
}
