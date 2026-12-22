<?php

namespace App\Services;

class BrandingService
{
    public function __construct(private readonly RuntimeSettingsService $settings) {}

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

        return [
            'name' => (string) $this->settings->get('branding_name'),
            'tagline' => (string) $this->settings->get('branding_tagline'),
            'theme' => [
                'primary_color' => (string) $this->settings->get('branding_primary_color'),
                'accent_color' => (string) $this->settings->get('branding_accent_color'),
            ],
            'logos' => [
                'light_url' => is_int($lightUploadId)
                    ? '/branding/asset/light'
                    : (string) config('vibekit.branding.logos.light_url', '/logo.svg'),
                'dark_url' => is_int($darkUploadId)
                    ? '/branding/asset/dark'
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
}
