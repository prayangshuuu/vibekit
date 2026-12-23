<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Models\Upload;
use App\Models\User;
use App\Services\RuntimeSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UploadDownloadController extends Controller
{
    public function download(Request $request, Upload $upload): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($upload->owner_id !== $user->id && ! $user->isAdmin()) {
            abort(403, 'Forbidden.');
        }

        abort_if($upload->purpose === 'ticket' && ! Module::Tickets->isOn(), 404);

        if ($upload->status !== 'ready') {
            abort(403, 'Upload is not ready for download.');
        }

        if (! Storage::disk($upload->disk)->exists($upload->object_key)) {
            abort(404, 'Upload object not found.');
        }

        $disposition = str_starts_with($upload->detected_mime, 'image/') ? 'inline' : 'attachment';

        return Storage::disk($upload->disk)->response($upload->object_key, $upload->file_name, [
            'Content-Type' => $upload->detected_mime,
            'Content-Disposition' => $disposition.'; filename="'.$upload->file_name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function brandingAsset(string $kind, RuntimeSettingsService $settings): StreamedResponse|RedirectResponse
    {
        $map = [
            'light' => [
                'setting' => 'branding_light_upload_id',
                'purpose' => 'branding_light',
                'fallback' => (string) config('vibekit.branding.logos.light_url', '/logo.svg'),
            ],
            'dark' => [
                'setting' => 'branding_dark_upload_id',
                'purpose' => 'branding_dark',
                'fallback' => (string) config('vibekit.branding.logos.dark_url', '/logo.svg'),
            ],
            'favicon' => [
                'setting' => 'branding_favicon_upload_id',
                'purpose' => 'branding_favicon',
                'fallback' => (string) config('vibekit.branding.favicon_url', '/favicon.ico'),
            ],
        ];

        if (! array_key_exists($kind, $map)) {
            abort(404);
        }

        $spec = $map[$kind];
        $uploadId = $settings->get($spec['setting']);
        if (! is_int($uploadId) && ! is_numeric($uploadId)) {
            return redirect()->to($spec['fallback']);
        }

        $upload = Upload::query()
            ->where('id', (int) $uploadId)
            ->where('purpose', $spec['purpose'])
            ->where('status', 'ready')
            ->first();

        if ($upload === null || ! Storage::disk($upload->disk)->exists($upload->object_key)) {
            return redirect()->to($spec['fallback']);
        }

        return Storage::disk($upload->disk)->response($upload->object_key, $upload->file_name, [
            'Content-Type' => $upload->detected_mime,
            'Content-Disposition' => 'inline; filename="'.$upload->file_name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
