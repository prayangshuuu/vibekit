<?php

namespace App\Services;

use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Http\UploadedFile;

class BrandingService
{
    public function __construct(
        private readonly RuntimeSettingsService $settings,
        private readonly UploadService $uploads,
    ) {}

    /**
     * Return public branding resolved via DB overrides -> bootstrap config defaults.
     *
     * @return array{
     *     name: string,
     *     tagline: string,
     *     theme: array{primary_color: string, accent_color: string},
     *     logos: array{light_url: string, dark_url: string},
     *     favicon_url: string,
     *     announcement: array{message: string, level: string}|null
     * }
     */
    public function publicBranding(): array
    {
        $announcementMessage = $this->settings->get('announcement_message');
        $announcementLevel = (string) $this->settings->get('announcement_level');

        $lightUploadId = $this->settings->get('branding_light_upload_id');
        $darkUploadId = $this->settings->get('branding_dark_upload_id');
        $faviconUploadId = $this->settings->get('branding_favicon_upload_id');

        // One uploaded logo is enough: it stands in for the other theme.
        $lightLogo = is_int($lightUploadId) ? 'light' : 'dark';
        $darkLogo = is_int($darkUploadId) ? 'dark' : 'light';
        $hasLogo = is_int($lightUploadId) || is_int($darkUploadId);

        return [
            'name' => (string) $this->settings->get('branding_name'),
            'tagline' => (string) $this->settings->get('branding_tagline'),
            'theme' => [
                'primary_color' => (string) $this->settings->get('branding_primary_color'),
                'accent_color' => (string) $this->settings->get('branding_accent_color'),
            ],
            'logos' => [
                'light_url' => $hasLogo
                    ? '/branding/asset/'.$lightLogo
                    : (string) config('vibekit.branding.logos.light_url', '/logo.svg'),
                'dark_url' => $hasLogo
                    ? '/branding/asset/'.$darkLogo
                    : (string) config('vibekit.branding.logos.dark_url', '/logo.svg'),
            ],
            'favicon_url' => is_int($faviconUploadId)
                ? '/branding/asset/favicon'
                : (string) config('vibekit.branding.favicon_url', '/favicon.ico'),
            'announcement' => is_string($announcementMessage) && $announcementMessage !== ''
                ? [
                    'message' => $announcementMessage,
                    'level' => $announcementLevel,
                ]
                : null,
        ];
    }

    /**
     * Save branding. A new image replaces the current one; $resetImages goes back to the default ones.
     *
     * @param  array{name: string, tagline: string, primary_color: string, accent_color: string}  $text
     * @param  array<string, UploadedFile>  $images  keyed by light, dark or favicon
     */
    public function update(User $admin, array $text, array $images, bool $resetImages, string $reason): void
    {
        $changes = [];

        if ($resetImages) {
            foreach (['light', 'dark', 'favicon'] as $kind) {
                $changes["branding_{$kind}_upload_id"] = null;
            }
        }

        // Images first: a rejected file must leave everything as it was.
        foreach ($images as $kind => $file) {
            $upload = $this->uploads->store($admin, "branding_{$kind}", $file);

            // Production quarantines uploads until they are scanned. The admin is waiting, so scan now.
            if ($this->uploads->scanPendingUpload($upload)->status !== 'ready') {
                throw new ApiException(422, 'upload_rejected', 'This image did not pass the security scan. Nothing was changed.');
            }

            $changes["branding_{$kind}_upload_id"] = $upload->id;
        }

        foreach ($text as $key => $value) {
            $changes["branding_{$key}"] = $value;
        }

        $this->settings->update($changes, $admin, $reason);
    }

    /**
     * CSS for customized colors, or an empty string while they are the defaults.
     * A color too close to the dark background is only used in light mode.
     */
    public function themeCss(): string
    {
        $css = '';

        foreach (['primary' => ['--primary', '--primary-foreground'], 'accent' => ['--ring', '--sidebar-ring']] as $kind => [$main, $second]) {
            $color = strtolower((string) $this->settings->get("branding_{$kind}_color"));

            if ($color === strtolower((string) config("vibekit.branding.theme.{$kind}_color")) || preg_match('/^#[0-9a-f]{6}$/', $color) !== 1) {
                continue;
            }

            $other = $kind === 'accent' ? $color : ($this->contrast($color, '#ffffff') >= $this->contrast($color, '#0a0a0a') ? '#ffffff' : '#0a0a0a');
            $css .= "html:not(.dark){{$main}:{$color};{$second}:{$other}}";

            if ($this->contrast($color, '#0a0a0a') >= 3) {
                $css .= "html.dark{{$main}:{$color};{$second}:{$other}}";
            }
        }

        return $css;
    }

    /** WCAG contrast ratio, from 1 to 21. */
    private function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $channels = array_map(static function (string $pair): float {
                $value = hexdec($pair) / 255;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };

        [$x, $y] = [$luminance($a) + 0.05, $luminance($b) + 0.05];

        return max($x, $y) / min($x, $y);
    }
}
