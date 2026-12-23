<?php

namespace App\Filament\Pages;

use App\Filament\Actions\SensitiveAction;
use App\Models\User;
use App\Services\SignInSettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class SignInSettings extends Page
{
    protected string $view = 'filament.sign-in-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Sign-in settings';

    protected static ?string $title = 'Sign-in settings';

    protected static ?string $slug = 'sign-in-settings';

    public function turnstileAction(): Action
    {
        return $this->configure('turnstile', 'Cloudflare Turnstile', 'Site key')
            ->modalDescription('After switching this on, stay signed in here and test the login page in a private window. A wrong site key blocks password sign-in.');
    }

    public function googleAction(): Action
    {
        return $this->configure('google', 'Google sign-in', 'Client ID');
    }

    public function githubAction(): Action
    {
        return $this->configure('github', 'GitHub sign-in', 'Client ID');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $settings = app(SignInSettingsService::class);

        return [
            'features' => [
                ['Cloudflare Turnstile', 'Blocks bots on login, sign-up and email codes. Allow this hostname in Cloudflare:', (string) parse_url((string) config('app.url'), PHP_URL_HOST), $settings->current('turnstile'), $this->getAction('turnstile')],
                ['Google sign-in', 'Add this redirect URL in Google Cloud:', url('/oauth/google/callback'), $settings->current('google'), $this->getAction('google')],
                ['GitHub sign-in', 'Add this callback URL in your GitHub OAuth app:', url('/oauth/github/callback'), $settings->current('github'), $this->getAction('github')],
            ],
        ];
    }

    private function configure(string $feature, string $title, string $idLabel): Action
    {
        $current = fn (): array => app(SignInSettingsService::class)->current($feature);
        $secretLabel = $feature === 'turnstile' ? 'Secret key' : 'Client secret';

        return SensitiveAction::forPage(
            $feature,
            fn (User $admin, array $data) => app(SignInSettingsService::class)->save(
                $admin,
                $feature,
                (bool) $data['enabled'],
                (string) $data['key_id'],
                (string) $data['secret'],
                (string) $data['reason'],
            ),
            [
                Toggle::make('enabled')->label('Switched on')->default(fn (): bool => $current()['enabled']),
                TextInput::make('key_id')->label($idLabel)->maxLength(255)->autocomplete(false)->default(fn (): string => $current()['id']),
                TextInput::make('secret')
                    ->label($secretLabel)
                    ->password()
                    ->maxLength(255)
                    ->autocomplete('new-password')
                    ->helperText(fn (): string => $current()['has_secret'] ? 'One is saved. Leave empty to keep it.' : 'Stored encrypted and never shown again.'),
            ],
        )
            ->label('Configure')
            ->color('gray')
            ->modalHeading($title)
            ->modalDescription(null)
            ->modalSubmitActionLabel('Save');
    }
}
