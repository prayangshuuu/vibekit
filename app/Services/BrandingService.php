<?php

namespace App\Services;

class BrandingService
{
    /**
     * Return public branding defaults (overridable by runtime settings in Prompt 5).
     *
     * @return array{
     *     name: string,
     *     tagline: string,
     *     theme: array{primary_color: string, accent_color: string},
     *     logos: array{light_url: string, dark_url: string},
     *     favicon_url: string,
     *     announcement: null
     * }
     */
    public function publicBranding(): array
    {
        return [
            'name' => (string) config('vibekit.branding.name', config('app.name', 'vibekit')),
            'tagline' => (string) config('vibekit.branding.tagline', 'Production-ready Laravel 12 starter'),
            'theme' => [
                'primary_color' => (string) config('vibekit.branding.theme.primary_color', '#18181b'),
                'accent_color' => (string) config('vibekit.branding.theme.accent_color', '#2563eb'),
            ],
            'logos' => [
                'light_url' => (string) config('vibekit.branding.logos.light_url', '/logo.svg'),
                'dark_url' => (string) config('vibekit.branding.logos.dark_url', '/logo.svg'),
            ],
            'favicon_url' => (string) config('vibekit.branding.favicon_url', '/favicon.ico'),
            'announcement' => null,
        ];
    }
}
