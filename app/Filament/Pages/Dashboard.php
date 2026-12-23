<?php

namespace App\Filament\Pages;

use App\Models\AiRun;
use App\Models\AiTokenBudget;
use App\Models\AuditEvent;
use App\Models\SignInEvent;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Services\AiRunService;
use App\Services\DiagnosticsService;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.dashboard';

    public function getHeading(): string
    {
        return 'Welcome back, '.auth()->user()?->name;
    }

    public function getSubheading(): string
    {
        $brand = filament()->getBrandName();

        return ($brand instanceof Htmlable ? $brand->toHtml() : $brand).' admin — what needs attention, and how the platform is doing.';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $unresolved = fn (): Builder => SupportTicket::query()->whereNotIn('status', ['resolved', 'closed']);
        $dayAgo = now()->subDay();
        $budget = AiTokenBudget::query()->where('scope', 'global')->where('budget_date', now()->toDateString())->first();

        return [
            'users' => User::query()->count(),
            'newUsers' => User::query()->where('created_at', '>=', now()->subWeek())->count(),
            'openTickets' => $unresolved()->count(),
            'urgentTickets' => $unresolved()->whereIn('priority', ['urgent', 'high'])->count(),
            'aiRuns' => AiRun::query()->where('created_at', '>=', $dayAgo)->count(),
            'failedAiRuns' => AiRun::query()->where('created_at', '>=', $dayAgo)->where('status', 'failed')->count(),
            'deliveries' => WebhookDelivery::query()->where('created_at', '>=', $dayAgo)->count(),
            'failedDeliveries' => WebhookDelivery::query()->where('created_at', '>=', $dayAgo)->where('status', 'failed')->count(),
            'tickets' => $unresolved()
                ->with('user:id,email')
                ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderBy('id')
                ->limit(5)
                ->get(),
            'activity' => AuditEvent::query()->with('actor:id,name')->latest('occurred_at')->latest('id')->limit(6)->get(),
            'failedJobs' => DB::table('failed_jobs')->count(),
            'failedSignIns' => SignInEvent::query()->where('occurred_at', '>=', $dayAgo)->whereIn('status', ['failed', 'locked'])->count(),
            'diagnostics' => app(DiagnosticsService::class)->bootstrapDiagnostics(),
            'tokensUsed' => (int) $budget?->tokens_used + (int) $budget?->tokens_reserved,
            'tokenCap' => AiRunService::DAILY_GLOBAL_CAP,
        ];
    }
}
