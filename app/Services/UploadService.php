<?php

namespace App\Services;

use App\Contracts\MalwareScanner;
use App\Enums\Module;
use App\Jobs\ScanUploadJob;
use App\Models\Upload;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UploadService
{
    private const MAX_IMAGE_DIMENSION = 4096;

    public function __construct(private readonly RuntimeSettingsService $settings) {}

    /**
     * @var array<string, array{max_bytes: int, mimes: list<string>, admin_only: bool}>
     */
    public const PURPOSES = [
        'avatar' => [
            'max_bytes' => 5 * 1024 * 1024,
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
            'admin_only' => false,
        ],
        'ticket' => [
            'max_bytes' => 10 * 1024 * 1024,
            'mimes' => ['image/png', 'image/jpeg', 'image/webp', 'application/pdf', 'text/plain'],
            'admin_only' => false,
        ],
        'branding_light' => [
            'max_bytes' => 5 * 1024 * 1024,
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
            'admin_only' => true,
        ],
        'branding_dark' => [
            'max_bytes' => 5 * 1024 * 1024,
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
            'admin_only' => true,
        ],
        'branding_favicon' => [
            'max_bytes' => 2 * 1024 * 1024,
            'mimes' => ['image/png', 'image/jpeg', 'image/webp'],
            'admin_only' => true,
        ],
    ];

    public function store(User $owner, string $purpose, UploadedFile $file): Upload
    {
        if (! array_key_exists($purpose, self::PURPOSES)) {
            throw ValidationException::withMessages(['purpose' => ['Invalid upload purpose.']]);
        }

        $spec = self::PURPOSES[$purpose];
        if ($spec['admin_only'] && ! $owner->isAdmin()) {
            throw new ApiException(403, 'forbidden', 'Admin role is required for this upload purpose.');
        }

        if ($purpose === 'ticket' && ! Module::Tickets->isOn()) {
            throw new ApiException(403, 'feature_disabled', 'Support tickets are currently disabled.');
        }

        $rawBytes = $file->get();
        if ($rawBytes === false) {
            throw ValidationException::withMessages(['file' => ['Unable to read uploaded file.']]);
        }

        $size = strlen($rawBytes);
        if ($size === 0 || $size > $spec['max_bytes']) {
            throw new ApiException(413, 'payload_too_large', 'Uploaded file exceeds the maximum allowed size.');
        }

        $detectedMime = $this->detectMime($rawBytes);
        if (! in_array($detectedMime, $spec['mimes'], true)) {
            throw new ApiException(415, 'unsupported_media_type', 'Unsupported or forged file media type.');
        }

        if ($this->isImageMime($detectedMime)) {
            [$rawBytes, $detectedMime] = $this->normalizeImage($rawBytes, $detectedMime, $purpose === 'branding_favicon');
        }

        $disk = (string) config('vibekit.uploads.disk', 'local');
        $objectKey = 'uploads/'.date('Y/m').'/'.(string) Str::ulid();
        Storage::disk($disk)->put($objectKey, $rawBytes);

        // In production, quarantine as pending until scanner completes; in local/testing, mark ready.
        $isProduction = app()->isProduction();

        $upload = Upload::query()->create([
            'owner_id' => $owner->id,
            'purpose' => $purpose,
            'disk' => $disk,
            'object_key' => $objectKey,
            'file_name' => $this->sanitizeFilename($file->getClientOriginalName()),
            'detected_mime' => $detectedMime,
            'byte_size' => strlen($rawBytes),
            'sha256' => hash('sha256', $rawBytes),
            'status' => $isProduction ? 'pending' : 'ready',
            'expires_at' => now()->addHours(24),
            'scan_completed_at' => $isProduction ? null : now(),
        ]);

        if ($upload->status === 'pending') {
            ScanUploadJob::dispatch($upload->id);
        }

        return $upload;
    }

    /**
     * Verify a quarantined upload's integrity and transition it to ready (or failed/quarantined).
     */
    public function scanPendingUpload(Upload $upload): Upload
    {
        if ($upload->status !== 'pending') {
            return $upload;
        }

        $disk = Storage::disk($upload->disk);
        if (! $disk->exists($upload->object_key)) {
            $upload->forceFill([
                'status' => 'quarantined',
                'scan_completed_at' => now(),
            ])->save();

            return $upload->refresh();
        }

        $bytes = $disk->get($upload->object_key);
        $spec = self::PURPOSES[$upload->purpose] ?? null;

        if (
            ! is_string($bytes)
            || $spec === null
            || hash('sha256', $bytes) !== $upload->sha256
            || ! in_array($this->detectMime($bytes), $spec['mimes'], true)
            || ! $this->passesMalwareScan($bytes)
        ) {
            $upload->forceFill([
                'status' => 'quarantined',
                'scan_completed_at' => now(),
            ])->save();

            return $upload->refresh();
        }

        $upload->forceFill([
            'status' => 'ready',
            'scan_completed_at' => now(),
        ])->save();

        return $upload->refresh();
    }

    private function passesMalwareScan(string $bytes): bool
    {
        if (config('vibekit.malware_scan.driver') !== 'clamav') {
            return true;
        }

        // A scanner failure throws, leaving the upload pending and inaccessible while the job retries.
        return app(MalwareScanner::class)->isClean($bytes);
    }

    public function signedDownloadUrl(Upload $upload, int $minutes = 15): string
    {
        return URL::temporarySignedRoute(
            'uploads.download',
            now()->addMinutes($minutes),
            ['upload' => $upload->id],
        );
    }

    public function avatarUrl(User $user): ?string
    {
        $avatar = $user->avatar_upload_id === null
            ? null
            : Upload::query()->whereKey($user->avatar_upload_id)->where('status', 'ready')->first();

        return $avatar === null ? null : $this->signedDownloadUrl($avatar);
    }

    /**
     * Delete expired uploads that nothing uses: never scanned, quarantined, or ready but never attached.
     */
    public function cleanupExpired(): int
    {
        $count = 0;

        foreach ($this->expiredUnused()->pluck('id') as $id) {
            // Check again while claiming, in case the upload was attached since the list was read.
            if ($this->expiredUnused()->whereKey($id)->update(['status' => 'deleting']) === 0) {
                continue;
            }

            $upload = Upload::query()->whereKey($id)->firstOrFail();
            Storage::disk($upload->disk)->delete($upload->object_key);
            $upload->delete();
            $count++;
        }

        return $count;
    }

    /**
     * "deleting" is included so that a cleanup which was interrupted is finished by the next one.
     *
     * @return Builder<Upload>
     */
    private function expiredUnused(): Builder
    {
        $branding = array_filter(array_map(
            fn (string $key): mixed => $this->settings->get($key),
            ['branding_light_upload_id', 'branding_dark_upload_id', 'branding_favicon_upload_id'],
        ));

        // Plain table queries, so that files of soft-deleted users stay until the account is purged.
        return Upload::query()
            ->whereIn('status', ['pending', 'quarantined', 'ready', 'deleting'])
            ->where('expires_at', '<', now())
            ->whereNotIn('id', $branding)
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('users')->whereColumn('users.avatar_upload_id', 'uploads.id'))
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('support_message_uploads')->whereColumn('support_message_uploads.upload_id', 'uploads.id'))
            ->whereNotExists(fn (QueryBuilder $q) => $q->from('kb_document_revisions')->whereColumn('kb_document_revisions.upload_id', 'uploads.id'));
    }

    private function detectMime(string $bytes): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($bytes);

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    private function isImageMime(string $mime): bool
    {
        return in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true);
    }

    /**
     * Decode and re-encode image to strip metadata, enforce pixel bounds, and normalize favicon to PNG.
     *
     * @return array{0: string, 1: string}
     */
    private function normalizeImage(string $bytes, string $mime, bool $forcePng): array
    {
        $info = @getimagesizefromstring($bytes);
        if (! is_array($info) || $info[0] < 1 || $info[1] < 1) {
            throw new ApiException(415, 'unsupported_media_type', 'Invalid image payload.');
        }

        if ($info[0] > self::MAX_IMAGE_DIMENSION || $info[1] > self::MAX_IMAGE_DIMENSION) {
            throw ValidationException::withMessages(['file' => ['Image dimensions exceed maximum allowed pixels.']]);
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new ApiException(415, 'unsupported_media_type', 'Corrupted image payload.');
        }

        ob_start();
        if ($forcePng || $mime === 'image/png') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagepng($image);
            $targetMime = 'image/png';
        } elseif ($mime === 'image/webp') {
            imagewebp($image, null, 85);
            $targetMime = 'image/webp';
        } else {
            imagejpeg($image, null, 85);
            $targetMime = 'image/jpeg';
        }
        $encoded = (string) ob_get_clean();
        imagedestroy($image);

        return [$encoded, $targetMime];
    }

    private function sanitizeFilename(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[^\w.\- ]+/', '_', $base) ?? 'file';

        return Str::limit(trim($clean) ?: 'file', 180, '');
    }
}
