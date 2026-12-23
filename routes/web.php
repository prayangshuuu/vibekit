<?php

use App\Enums\UserRole;
use App\Http\Controllers\AgentGuideController;
use App\Http\Controllers\Auth\DemoLoginController;
use App\Http\Controllers\Auth\EmailOtpController;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\Auth\PasskeyController;
use App\Http\Controllers\Auth\SudoController;
use App\Http\Controllers\Auth\TotpController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\DemoInboxController;
use App\Http\Controllers\FaqController as WebFaqController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\LegalController as WebLegalController;
use App\Http\Controllers\ReferralRedirectController;
use App\Http\Controllers\UploadDownloadController;
use App\Http\Middleware\EnsureCurrentAuthRevision;
use App\Http\Middleware\EnsureLegalAccepted;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RequireSudo;
use App\Services\AiPromptService;
use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::post('/login/demo', [DemoLoginController::class, 'store'])
        ->middleware('throttle:auth-factor')
        ->name('login.demo');

    Route::get('/login/otp', [EmailOtpController::class, 'show'])->name('login.otp');
    Route::post('/login/otp', [EmailOtpController::class, 'issue'])
        ->middleware('throttle:auth-factor')
        ->name('login.otp.issue');
    Route::post('/login/otp/verify', [EmailOtpController::class, 'verify'])
        ->middleware('throttle:auth-factor')
        ->name('login.otp.verify');

    Route::get('/two-factor-challenge', [TwoFactorChallengeController::class, 'show'])->name('two-factor.login');
    Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
        ->middleware('throttle:auth-factor');

    Route::post('/login/passkey/options', [PasskeyController::class, 'authenticationOptions'])
        ->middleware('throttle:auth-factor')
        ->name('login.passkey.options');
    Route::post('/login/passkey/verify', [PasskeyController::class, 'authenticate'])
        ->middleware('throttle:auth-factor')
        ->name('login.passkey.verify');

    Route::get('/oauth/{provider}/redirect', [OAuthController::class, 'redirect'])->name('oauth.redirect');
});

Route::get('/oauth/{provider}/callback', [OAuthController::class, 'callback'])->name('oauth.callback');

Route::get('/demo/inbox', [DemoInboxController::class, 'index'])->name('demo.inbox');
Route::get('/branding/asset/{kind}', [UploadDownloadController::class, 'brandingAsset'])->name('branding.asset');
Route::get('/faq', [WebFaqController::class, 'index'])->name('faq.index');
Route::get('/r/{code}', [ReferralRedirectController::class, 'trackCode'])->middleware(EnsureModuleEnabled::class.':referrals,registrations')->name('referrals.track');
Route::get('/referrals/invite/{token}', [ReferralRedirectController::class, 'acceptInvite'])->middleware(EnsureModuleEnabled::class.':referrals,registrations')->name('referrals.invite');
Route::middleware(['auth', EnsureCurrentAuthRevision::class])->group(function (): void {
    Route::get('/legal/accept', [WebLegalController::class, 'acceptForm'])->name('legal.accept');
    Route::post('/legal/accept', [WebLegalController::class, 'accept'])->name('legal.accept.store');

    Route::get('/uploads/{upload}/download', [UploadDownloadController::class, 'download'])
        ->middleware('signed')
        ->name('uploads.download');
});

Route::get('/legal/{slug}', [WebLegalController::class, 'show'])->where('slug', '[a-z0-9\-]+')->name('legal.show');

Route::middleware(['auth', 'verified', EnsureCurrentAuthRevision::class])->group(function (): void {
    Route::get('/sudo', [SudoController::class, 'show'])->name('sudo.confirm');
    Route::post('/sudo', [SudoController::class, 'store'])->middleware('throttle:auth-factor');
    Route::get('/sudo/methods', [SudoController::class, 'methods'])->name('sudo.methods');
    Route::post('/sudo/password-link', [SudoController::class, 'sendPasswordLink'])
        ->middleware('throttle:auth-factor')
        ->name('sudo.password-link');
    Route::post('/sudo/passkey/options', [PasskeyController::class, 'authenticationOptions'])
        ->middleware('throttle:auth-factor')
        ->name('sudo.passkey.options');
    Route::post('/sudo/passkey/verify', [PasskeyController::class, 'sudoVerify'])
        ->middleware('throttle:auth-factor')
        ->name('sudo.passkey.verify');

    Route::get('/security/mfa', [TotpController::class, 'show'])->name('security.mfa');

    // Page shells only: every change goes through the v1 API and its sudo and verification rules.
    Route::middleware(EnsureLegalAccepted::class)->group(function (): void {
        Route::get('/account/profile', fn () => Inertia::render('settings/profile'))->name('account.profile');
        Route::get('/account/appearance', fn () => Inertia::render('settings/appearance'))->name('account.appearance');
        Route::get('/security/password', fn () => Inertia::render('settings/password'))->name('security.password');
    });

    Route::middleware(RequireSudo::class)->group(function (): void {
        Route::post('/admin/users/{user}/impersonate', [ImpersonationController::class, 'start'])
            ->middleware(EnsureRole::class.':'.UserRole::Admin->value)
            ->name('admin.users.impersonate');
        Route::get('/oauth/{provider}/link', [OAuthController::class, 'linkRedirect'])->name('oauth.link');
        Route::delete('/oauth/{provider}', [OAuthController::class, 'unlink'])->name('oauth.unlink');
        Route::post('/security/passkeys/options', [PasskeyController::class, 'registrationOptions'])->name('security.passkeys.options');
        Route::post('/security/passkeys', [PasskeyController::class, 'register'])->name('security.passkeys.store');
        Route::post('/security/mfa/totp/begin', [TotpController::class, 'begin']);
        Route::post('/security/mfa/totp/confirm', [TotpController::class, 'confirm']);
        Route::post('/security/mfa/totp/recovery-codes', [TotpController::class, 'rotateRecovery']);
        Route::delete('/security/mfa/totp', [TotpController::class, 'disable']);
    });

    Route::post('/impersonation/exit', [ImpersonationController::class, 'exit'])->name('impersonation.exit');

    Route::middleware([EnsureRole::class.':'.UserRole::User->value, EnsureLegalAccepted::class])->group(function (): void {
        Route::get('/dashboard', fn () => Inertia::render('dashboard'))->name('dashboard');
        Route::get('/tickets', fn () => Inertia::render('tickets/index'))->middleware(EnsureModuleEnabled::class.':tickets')->name('tickets.index');
        Route::get('/developer/tokens', fn () => Inertia::render('developer/tokens'))->name('developer.tokens');
        Route::get('/developer/webhooks', fn () => Inertia::render('developer/webhooks'))->name('developer.webhooks');
        Route::get('/referrals', fn () => Inertia::render('referrals/index'))->middleware(EnsureModuleEnabled::class.':referrals')->name('referrals.index');
        Route::get('/ai', fn (AiPromptService $prompts) => Inertia::render('ai/index', ['prompts' => $prompts->available()]))
            ->middleware(EnsureModuleEnabled::class.':ai')
            ->name('ai.index');
        Route::get('/security/account', fn () => Inertia::render('security/account'))->name('security.account');
        // make:module adds new modules above this line.
    });
});

Scramble::registerUiRoute('docs/api')
    ->middleware(['web', RestrictedDocsAccess::class])
    ->name('api.docs.ui');

Scramble::registerJsonSpecificationRoute('docs/api/v1.json')
    ->middleware(['web', RestrictedDocsAccess::class])
    ->name('api.docs.json');

Route::get('/docs/api/AGENT.md', AgentGuideController::class)
    ->middleware(RestrictedDocsAccess::class)
    ->name('api.docs.agent');
