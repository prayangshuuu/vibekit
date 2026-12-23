<?php

namespace App\Filament\Pages;

use App\Filament\Actions\SensitiveAction;
use App\Models\User;
use App\Services\BrandingService;
use App\Services\RuntimeSettingsService;
use App\Services\UploadService;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\UploadedFile;

class AppSettings extends Page
{
    private const IMAGES = ['light' => 'Logo', 'dark' => 'Logo for dark mode', 'favicon' => 'Browser tab icon'];

    protected string $view = 'filament.settings-list';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'App settings';

    protected static ?string $title = 'App settings';

    protected static ?string $slug = 'app-settings';

    public function brandingAction(): Action
    {
        return $this->action('branding', 'Branding', 'Changes the look of the app for everyone.', [
            TextInput::make('name')->required()->maxLength(60)->default(fn (): string => $this->text('branding_name')),
            TextInput::make('tagline')->required()->maxLength(160)->default(fn (): string => $this->text('branding_tagline')),
            $this->colorField('primary_color', 'Main color')->helperText('Main buttons and links. A very dark color is only used in light mode.'),
            $this->colorField('accent_color', 'Highlight color')->helperText('The outline around the field or button in use.'),
            ...array_map(fn (string $kind): FileUpload => $this->imageField($kind), array_keys(self::IMAGES)),
            Toggle::make('reset_images')->label('Go back to the default logo and icon')->visible(fn (): bool => $this->hasImages()),
        ], function (User $admin, array $data): void {
            app(BrandingService::class)->update(
                $admin,
                [
                    'name' => (string) $data['name'],
                    'tagline' => (string) $data['tagline'],
                    'primary_color' => strtolower((string) $data['primary_color']),
                    'accent_color' => strtolower((string) $data['accent_color']),
                ],
                array_filter(
                    array_intersect_key($data, self::IMAGES),
                    static fn (mixed $file): bool => $file instanceof UploadedFile,
                ),
                (bool) ($data['reset_images'] ?? false),
                (string) $data['reason'],
            );
        });
    }

    public function announcementAction(): Action
    {
        return $this->action('announcement', 'Announcement', 'Shown at the top of every page, except sign-in and admin pages.', [
            Textarea::make('message')->maxLength(300)->rows(3)->default(fn (): string => $this->text('announcement_message'))->helperText('Leave empty to remove the announcement.'),
            Select::make('level')->label('Style')->options(['info' => 'Information', 'warning' => 'Warning'])->required()->selectablePlaceholder(false)->default(fn (): string => $this->text('announcement_level')),
        ], fn (User $admin, array $data) => $this->settings()->update([
            'announcement_level' => (string) $data['level'],
            'announcement_message' => trim((string) $data['message']) === '' ? null : trim(strip_tags((string) $data['message'])),
        ], $admin, (string) $data['reason']));
    }

    public function registrationsAction(): Action
    {
        return $this->switch('registrations', 'New sign-ups', 'flag_registrations_enabled', 'While off, the sign-up page is closed and nobody can create an account. Existing users are not affected.');
    }

    public function ticketsAction(): Action
    {
        return $this->switch('tickets', 'Support tickets', 'flag_tickets_enabled', 'While off, tickets disappear for users and admins, and nobody can read or answer them. Nothing is deleted.');
    }

    public function referralsAction(): Action
    {
        return $this->switch('referrals', 'Referrals', 'flag_referrals_enabled', 'While off, referrals disappear for users and admins, and referral links stop working. Nothing is deleted.');
    }

    public function aiAction(): Action
    {
        return $this->action('ai', 'AI', 'Uses your Google Gemini account, which may charge you. While off, AI disappears for users and admins, and queued runs stop. Nothing is deleted.', [
            $this->switchField('flag_ai_enabled'),
            TextInput::make('api_key')
                ->label('Gemini API key')
                ->password()
                ->maxLength(255)
                ->autocomplete('new-password')
                ->helperText(fn (): string => $this->text('gemini_api_key') !== '' ? 'One is saved. Leave empty to keep it.' : 'Stored encrypted and never shown again.'),
        ], function (User $admin, array $data): void {
            $key = trim((string) $data['api_key']);

            $this->settings()->update([
                ...($key === '' ? [] : ['gemini_api_key' => $key]),
                'flag_ai_enabled' => (bool) $data['enabled'],
            ], $admin, (string) $data['reason']);
        });
    }

    public function maintenanceAction(): Action
    {
        return $this->switch('maintenance', 'Maintenance mode', 'flag_maintenance_mode', 'While on, everyone sees a maintenance page and the API stops answering. Admins can still sign in and use this panel.')
            ->modalSubmitAction(fn (Action $action): Action => $action->color('danger'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $on = $this->settings()->flag(...);

        return [
            'rows' => [
                ['name' => 'Branding', 'help' => 'Name, tagline, colors, logo and browser icon.', 'value' => $this->text('branding_name'), 'action' => 'branding'],
                ['name' => 'Announcement', 'help' => 'A message at the top of every page.', 'on' => $this->text('announcement_message') !== '', 'action' => 'announcement'],
                ['name' => 'New sign-ups', 'help' => 'Let people create an account.', 'on' => $on('flag_registrations_enabled'), 'action' => 'registrations'],
                ['name' => 'Support tickets', 'help' => 'Let users open tickets.', 'on' => $on('flag_tickets_enabled'), 'action' => 'tickets'],
                ['name' => 'Referrals', 'help' => 'Let users invite others and earn rewards.', 'on' => $on('flag_referrals_enabled'), 'action' => 'referrals'],
                ['name' => 'AI', 'help' => 'Let users run AI requests. Needs a Google Gemini API key.', 'on' => $on('flag_ai_enabled'), 'action' => 'ai'],
                ['name' => 'Maintenance mode', 'help' => 'Close the app to everyone except admins.', 'on' => $on('flag_maintenance_mode'), 'color' => 'danger', 'action' => 'maintenance'],
            ],
        ];
    }

    private function switch(string $name, string $title, string $flag, string $effect): Action
    {
        return $this->action($name, $title, $effect, [$this->switchField($flag)], fn (User $admin, array $data) => $this->settings()->update(
            [$flag => (bool) $data['enabled']],
            $admin,
            (string) $data['reason'],
        ));
    }

    /**
     * @param  list<Component>  $fields
     * @param  Closure(User, array<string, mixed>): mixed  $save
     */
    private function action(string $name, string $title, string $effect, array $fields, Closure $save): Action
    {
        return SensitiveAction::forPage($name, fn (User $admin, array $data) => $save($admin, $data), $fields)
            ->label('Configure')
            ->color('gray')
            ->modalHeading($title)
            ->modalDescription($effect)
            ->modalSubmitActionLabel('Save');
    }

    private function switchField(string $flag): Toggle
    {
        return Toggle::make('enabled')->label('Switched on')->default(fn (): bool => $this->settings()->flag($flag));
    }

    private function colorField(string $name, string $label): ColorPicker
    {
        return ColorPicker::make($name)->label($label)->required()->regex('/^#[0-9A-Fa-f]{6}$/')->default(fn (): string => $this->text("branding_{$name}"));
    }

    private function imageField(string $kind): FileUpload
    {
        $spec = UploadService::PURPOSES["branding_{$kind}"];

        return FileUpload::make($kind)
            ->label(self::IMAGES[$kind])
            ->storeFiles(false)
            ->acceptedFileTypes($spec['mimes'])
            ->maxSize(intdiv($spec['max_bytes'], 1024))
            ->helperText($kind === 'dark'
                ? 'Optional. Without it, dark mode uses the other logo.'
                : 'Square PNG, JPEG or WebP. Leave empty to keep the current one.');
    }

    private function hasImages(): bool
    {
        foreach (array_keys(self::IMAGES) as $kind) {
            if ($this->settings()->get("branding_{$kind}_upload_id") !== null) {
                return true;
            }
        }

        return false;
    }

    private function text(string $key): string
    {
        return (string) $this->settings()->get($key);
    }

    private function settings(): RuntimeSettingsService
    {
        return app(RuntimeSettingsService::class);
    }
}
