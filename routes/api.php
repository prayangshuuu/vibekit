<?php

use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\AdminReferralController;
use App\Http\Controllers\Api\V1\AdminTicketController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AiRunController;
use App\Http\Controllers\Api\V1\BrandingController;
use App\Http\Controllers\Api\V1\FaqController;
use App\Http\Controllers\Api\V1\LegalController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PasskeyController as ApiPasskeyController;
use App\Http\Controllers\Api\V1\PrivacyController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReferralController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\TicketController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\UploadController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Middleware\EnsureCurrentAuthRevision;
use App\Http\Middleware\EnsureLegalAccepted;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RejectAmbiguousAuthentication;
use App\Http\Middleware\RequireAbilityOrSession;
use App\Http\Middleware\RequireFirstPartySession;
use App\Http\Middleware\RequireSudo;
use App\Http\Middleware\ValidateJsonBody;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware([
        ValidateJsonBody::class,
        RejectAmbiguousAuthentication::class,
        'throttle:api',
    ])
    ->group(function (): void {
        Route::get('/branding', [BrandingController::class, 'show'])->name('api.v1.branding');
        Route::get('/legal', [LegalController::class, 'index'])->name('api.v1.legal.index');
        Route::get('/faq/categories', [FaqController::class, 'categories'])->name('api.v1.faq.categories');
        Route::get('/faq', [FaqController::class, 'index'])->name('api.v1.faq.index');

        Route::middleware(['auth:sanctum', EnsureCurrentAuthRevision::class])->group(function (): void {
            Route::get('/me', [MeController::class, 'show'])
                ->middleware(RequireAbilityOrSession::class.':profile:read')
                ->name('api.v1.me');

            Route::middleware(EnsureLegalAccepted::class)->group(function (): void {
                Route::middleware(EnsureModuleEnabled::class.':tickets')->group(function (): void {
                    Route::get('/tickets', [TicketController::class, 'index'])
                        ->middleware(RequireAbilityOrSession::class.':tickets:read')
                        ->name('api.v1.tickets.index');
                    Route::get('/tickets/{ticket}', [TicketController::class, 'show'])
                        ->middleware(RequireAbilityOrSession::class.':tickets:read')
                        ->name('api.v1.tickets.show');
                    Route::get('/tickets/{ticket}/messages', [TicketController::class, 'messages'])
                        ->middleware(RequireAbilityOrSession::class.':tickets:read')
                        ->name('api.v1.tickets.messages.index');
                    Route::post('/tickets', [TicketController::class, 'store'])
                        ->middleware(RequireAbilityOrSession::class.':tickets:write')
                        ->name('api.v1.tickets.store');
                    Route::post('/tickets/{ticket}/messages', [TicketController::class, 'storeMessage'])
                        ->middleware(RequireAbilityOrSession::class.':tickets:write')
                        ->name('api.v1.tickets.messages.store');
                    Route::post('/tickets/{ticket}/close', [TicketController::class, 'close'])
                        ->middleware(RequireAbilityOrSession::class.':tickets:write')
                        ->name('api.v1.tickets.close');
                });

                Route::get('/webhooks', [WebhookController::class, 'index'])
                    ->middleware(RequireAbilityOrSession::class.':webhooks:read')
                    ->name('api.v1.webhooks.index');
                Route::get('/webhooks/{endpoint}/deliveries', [WebhookController::class, 'deliveries'])
                    ->middleware(RequireAbilityOrSession::class.':webhooks:read')
                    ->name('api.v1.webhooks.deliveries.index');
                Route::get('/webhooks/{endpoint}/deliveries/{delivery}', [WebhookController::class, 'showDelivery'])
                    ->middleware(RequireAbilityOrSession::class.':webhooks:read')
                    ->name('api.v1.webhooks.deliveries.show');

                Route::middleware(EnsureModuleEnabled::class.':ai')->group(function (): void {
                    Route::get('/ai/runs', [AiRunController::class, 'index'])
                        ->middleware(RequireAbilityOrSession::class.':ai:read')
                        ->name('api.v1.ai.runs.index');
                    Route::get('/ai/runs/{run}', [AiRunController::class, 'show'])
                        ->middleware(RequireAbilityOrSession::class.':ai:read')
                        ->name('api.v1.ai.runs.show');
                    Route::post('/ai/runs', [AiRunController::class, 'store'])
                        ->middleware(RequireAbilityOrSession::class.':ai:run')
                        ->name('api.v1.ai.runs.store');
                });
            });

            Route::middleware([RequireFirstPartySession::class, EnsureCurrentAuthRevision::class])->group(function (): void {
                Route::post('/me/legal-acceptances', [LegalController::class, 'accept'])->name('api.v1.me.legal-acceptances');

                Route::middleware(RequireSudo::class)->group(function (): void {
                    Route::get('/me/exports', [PrivacyController::class, 'indexExports'])->name('api.v1.me.exports.index');
                    Route::post('/me/exports', [PrivacyController::class, 'storeExport'])->name('api.v1.me.exports.store');
                    Route::get('/me/exports/{export}/download', [PrivacyController::class, 'downloadExport'])->name('api.v1.me.exports.download');
                    Route::post('/me/deletion', [PrivacyController::class, 'requestDeletion'])->name('api.v1.me.deletion');
                });

                Route::middleware(EnsureLegalAccepted::class)->group(function (): void {
                    Route::patch('/me', [ProfileController::class, 'update'])->name('api.v1.me.update');
                    Route::get('/me/sign-ins', [SessionController::class, 'signIns'])->name('api.v1.me.sign-ins');
                    Route::get('/me/sessions', [SessionController::class, 'sessions'])->name('api.v1.me.sessions.index');
                    Route::get('/me/passkeys', [ApiPasskeyController::class, 'index'])->name('api.v1.me.passkeys.index');
                    Route::post('/uploads', [UploadController::class, 'store'])->name('api.v1.uploads.store');
                    Route::get('/uploads/{upload}', [UploadController::class, 'show'])->name('api.v1.uploads.show');

                    Route::get('/notifications', [NotificationController::class, 'index'])->name('api.v1.notifications.index');
                    Route::patch('/notifications/{notification}', [NotificationController::class, 'markRead'])->name('api.v1.notifications.read');
                    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('api.v1.notifications.read-all');
                    Route::get('/me/notification-preferences', [NotificationController::class, 'preferences'])->name('api.v1.me.notification-preferences.index');
                    Route::patch('/me/notification-preferences', [NotificationController::class, 'updatePreferences'])->name('api.v1.me.notification-preferences.update');

                    Route::middleware(EnsureModuleEnabled::class.':referrals')->group(function (): void {
                        Route::get('/referrals/me', [ReferralController::class, 'me'])->name('api.v1.referrals.me');
                        Route::get('/referrals/invites', [ReferralController::class, 'invites'])->name('api.v1.referrals.invites.index');
                        Route::post('/referrals/invites', [ReferralController::class, 'sendInvite'])->name('api.v1.referrals.invites.store');
                    });

                    // make:module adds new modules above this line.

                    Route::middleware(RequireSudo::class)->group(function (): void {
                        Route::post('/webhooks', [WebhookController::class, 'store'])->name('api.v1.webhooks.store');
                        Route::patch('/webhooks/{endpoint}', [WebhookController::class, 'update'])->name('api.v1.webhooks.update');
                        Route::delete('/webhooks/{endpoint}', [WebhookController::class, 'destroy'])->name('api.v1.webhooks.destroy');
                        Route::post('/webhooks/{endpoint}/rotate-secret', [WebhookController::class, 'rotateSecret'])->name('api.v1.webhooks.rotate-secret');
                        Route::post('/webhooks/{endpoint}/deliveries/{delivery}/retry', [WebhookController::class, 'retryDelivery'])->name('api.v1.webhooks.deliveries.retry');
                        Route::get('/me/tokens', [TokenController::class, 'index'])->name('api.v1.me.tokens.index');
                        Route::post('/me/tokens', [TokenController::class, 'store'])->name('api.v1.me.tokens.store');
                        Route::delete('/me/tokens/{token}', [TokenController::class, 'destroy'])->name('api.v1.me.tokens.destroy');
                        Route::post('/me/email-change', [ProfileController::class, 'startEmailChange'])->name('api.v1.me.email-change');
                        Route::post('/me/email-change/confirm', [ProfileController::class, 'confirmEmailChange'])->name('api.v1.me.email-change.confirm');
                        Route::post('/me/password', [ProfileController::class, 'changePassword'])->name('api.v1.me.password');
                        Route::delete('/me/sessions/{sessionOpaqueId}', [SessionController::class, 'revokeSession'])->name('api.v1.me.sessions.destroy');
                        Route::patch('/me/passkeys/{passkeyId}', [ApiPasskeyController::class, 'update'])->name('api.v1.me.passkeys.update');
                        Route::delete('/me/passkeys/{passkeyId}', [ApiPasskeyController::class, 'destroy'])->name('api.v1.me.passkeys.destroy');
                    });

                    Route::prefix('admin')
                        ->middleware(EnsureRole::class.':'.UserRole::Admin->value)
                        ->group(function (): void {
                            Route::get('/users', [AdminUserController::class, 'index'])->name('api.v1.admin.users.index');
                            Route::get('/audit-events', [AdminUserController::class, 'auditEvents'])->name('api.v1.admin.audit-events.index');
                            Route::get('/tickets', [AdminTicketController::class, 'index'])->middleware(EnsureModuleEnabled::class.':tickets')->name('api.v1.admin.tickets.index');
                            Route::patch('/tickets/{ticket}', [AdminTicketController::class, 'update'])->middleware(EnsureModuleEnabled::class.':tickets')->name('api.v1.admin.tickets.update');
                            Route::get('/referrals/leaderboard', [AdminReferralController::class, 'leaderboard'])->middleware(EnsureModuleEnabled::class.':referrals')->name('api.v1.admin.referrals.leaderboard');

                            Route::middleware(RequireSudo::class)->group(function (): void {
                                Route::post('/users/{user}/actions', [AdminUserController::class, 'action'])->name('api.v1.admin.users.actions');
                                Route::post('/referrals/{conversion}/review', [AdminReferralController::class, 'review'])->middleware(EnsureModuleEnabled::class.':referrals')->name('api.v1.admin.referrals.review');
                            });
                        });
                });
            });
        });
    });
