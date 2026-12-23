<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\LegalDocument;
use App\Models\LegalDocumentVersion;
use App\Models\SupportTicket;
use App\Models\Upload;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\PublicDemo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Puts a public demo back to how its owner left it.
 * The owner's settings and content are copied as they are saved. A reset restores the copy, so only visitors' changes are lost.
 */
class DemoResetService
{
    private const COPY_KEY = 'demo_owner_copy';

    /** Parents come before the rows that point to them. */
    private const MODELS = [AppSetting::class, FaqCategory::class, FaqItem::class, LegalDocument::class, LegalDocumentVersion::class];

    private const PARENTS = ['faq_items' => ['category_id', 'faq_categories'], 'legal_document_versions' => ['document_id', 'legal_documents']];

    public function __construct(private readonly RuntimeSettingsService $settings, private readonly AuditService $audit) {}

    public static function register(): void
    {
        foreach (self::MODELS as $model) {
            $model::saved(static fn (Model $row) => self::copyOwnerChange($row, false));
            $model::deleted(static fn (Model $row) => self::copyOwnerChange($row, true));
        }
    }

    public function reset(): void
    {
        DB::transaction(function (): void {
            $copy = self::copy(true);
            if ($copy === null) {
                // Nothing is known about what belongs to the owner yet, so everything there now does.
                $copy = self::copyEverything();
            }

            $this->settings->replaceStored(static fn () => self::restore($copy));
            $this->resetAccounts();
            $this->audit->record(action: 'demo.reset', outcome: 'success', reason: 'Scheduled reset of the public demo.');
        });
    }

    private static function copyOwnerChange(Model $row, bool $isDeleted): void
    {
        if (! PublicDemo::isEnabled()) {
            return;
        }

        $actor = Auth::guard('web')->user();
        if ($actor instanceof User && ! in_array($actor->id, PublicDemo::ownerIds(), true)) {
            return;
        }

        DB::transaction(static function () use ($row, $isDeleted): void {
            $copy = self::copy(true);
            if ($copy === null) {
                self::copyEverything();

                return;
            }

            $table = $row->getTable();
            $id = (string) $row->getKey();
            unset($copy[$table][$id]);
            if (! $isDeleted) {
                $copy[$table][$id] = self::columns((array) DB::table($table)->where('id', $id)->first());
            }
            self::saveCopy($copy);
        });
    }

    /** @return array<string, array<array-key, array<string, mixed>>>|null */
    private static function copy(bool $isLocked): ?array
    {
        $json = DB::table('app_settings')->where('key', self::COPY_KEY)->when($isLocked, fn ($query) => $query->lockForUpdate())->value('value_jsonb');

        return is_string($json) ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /** @return array<string, array<array-key, array<string, mixed>>> */
    private static function copyEverything(): array
    {
        $copy = [];
        foreach (self::tables() as $table) {
            $copy[$table] = [];
            foreach (DB::table($table)->orderBy('id')->get() as $row) {
                $row = (array) $row;
                if (($row['key'] ?? null) !== self::COPY_KEY) {
                    $copy[$table][(string) $row['id']] = self::columns($row);
                }
            }
        }
        self::saveCopy($copy);

        return $copy;
    }

    /** @param  array<string, array<array-key, array<string, mixed>>>  $copy */
    private static function saveCopy(array $copy): void
    {
        DB::table('app_settings')->updateOrInsert(
            ['key' => self::COPY_KEY],
            ['value_jsonb' => json_encode($copy, JSON_THROW_ON_ERROR), 'updated_at' => now()],
        );
    }

    /** @param  array<string, array<array-key, array<string, mixed>>>  $copy */
    private static function restore(array $copy): void
    {
        foreach (array_reverse(self::tables()) as $table) {
            DB::table($table)
                ->whereNotIn('id', array_keys($copy[$table] ?? []))
                ->when($table === 'app_settings', fn ($query) => $query->where('key', '!=', self::COPY_KEY))
                ->delete();
        }

        foreach (self::tables() as $table) {
            foreach ($copy[$table] ?? [] as $id => $row) {
                [$column, $parent] = self::PARENTS[$table] ?? [null, null];
                if ($column !== null && ! isset($copy[$parent][(string) $row[$column]])) {
                    continue;
                }
                foreach (['updated_by', 'published_by'] as $person) {
                    if (isset($row[$person]) && DB::table('users')->where('id', $row[$person])->doesntExist()) {
                        $row[$person] = null;
                    }
                }
                DB::table($table)->updateOrInsert(['id' => $id], $row);
            }
        }

        // A visitor may have removed the owner's logo file. Then the default logo is better than a broken one.
        foreach (AppSetting::query()->where('key', 'like', 'branding%upload%id')->get() as $setting) {
            if (Upload::query()->whereKey($setting->value_jsonb['v'] ?? null)->where('status', 'ready')->doesntExist()) {
                DB::table('app_settings')->where('id', $setting->id)->delete();
            }
        }
    }

    private function resetAccounts(): void
    {
        $owners = PublicDemo::ownerIds();

        // Visitors can suspend or demote the owner, and make any account an admin.
        foreach (User::query()->whereKey($owners)->whereNull('deleted_at')->whereIn('status', ['active', 'suspended'])->get() as $owner) {
            $owner->forceFill(['role' => UserRole::Admin->value, 'status' => 'active', 'suspended_until' => null, 'reset_required_at' => null])->save();
        }
        foreach (User::query()->where('role', UserRole::Admin->value)->whereKeyNot($owners)->whereNotIn('email_normalized', PublicDemo::emails())->get() as $admin) {
            $admin->forceFill(['role' => UserRole::User->value])->save();
            $admin->revokeAllSessionsAndTokens();
        }

        foreach (User::query()->whereIn('email_normalized', PublicDemo::emails())->get() as $user) {
            $isAdmin = $user->email_normalized === config('vibekit.demo.admin_email');
            $user->forceFill([
                'name' => $isAdmin ? 'Demo Admin' : 'Demo User',
                'role' => ($isAdmin ? UserRole::Admin : UserRole::User)->value,
                'status' => 'active',
                'suspended_until' => null,
                'reset_required_at' => null,
                'avatar_upload_id' => null,
                'password' => Hash::make(Str::random(64)),
            ])->save();
            $user->passkeys()->delete();
            $user->revokeAllSessionsAndTokens();
            SupportTicket::query()->where('user_id', $user->id)->delete();
            WebhookEndpoint::query()->where('user_id', $user->id)->delete();
        }
    }

    /** @return list<string> */
    private static function tables(): array
    {
        return array_map(static fn (string $model): string => (new $model)->getTable(), self::MODELS);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function columns(array $row): array
    {
        // PostgreSQL fills this one itself and refuses a value.
        unset($row['search_vector']);

        return $row;
    }
}
