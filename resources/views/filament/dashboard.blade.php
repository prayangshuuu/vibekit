@php
    use App\Enums\Module;
    use App\Filament\Resources\AiRunResource;
    use App\Filament\Resources\AuditEventResource;
    use App\Filament\Resources\SupportTicketResource;
    use App\Filament\Resources\UserResource;
    use App\Filament\Resources\WebhookDeliveryResource;
    use Illuminate\Support\Number;

    $failedOnly = ['filters' => ['status' => ['value' => 'failed']]];
    $modules = Module::states();
    $stats = array_filter([
        ['Users', $users, $newUsers ? "{$newUsers} new this week" : 'None new this week', false, 'heroicon-o-users', UserResource::getUrl()],
        $modules['tickets'] ? ['Unresolved tickets', $openTickets, $urgentTickets ? "{$urgentTickets} high priority" : 'None high priority', $urgentTickets > 0, 'heroicon-o-lifebuoy', SupportTicketResource::getUrl()] : null,
        $modules['ai'] ? ['AI runs, 24 h', $aiRuns, $failedAiRuns ? "{$failedAiRuns} failed" : 'None failed', $failedAiRuns > 0, 'heroicon-o-sparkles', AiRunResource::getUrl(parameters: $failedAiRuns ? $failedOnly : [])] : null,
        ['Webhooks, 24 h', $deliveries, $failedDeliveries ? "{$failedDeliveries} failed" : 'None failed', $failedDeliveries > 0, 'heroicon-o-paper-airplane', WebhookDeliveryResource::getUrl(parameters: $failedDeliveries ? $failedOnly : [])],
    ]);
    $checks = [
        'database' => 'Database',
        'redis' => 'Redis',
        'pgvector' => 'Vector search',
        'mail' => 'Mail',
        'otp_verifier_key' => 'Sign-in code key',
    ];
    $budgetPercent = min(100, (int) round($tokensUsed / $tokenCap * 100));
    $label = fn (string $value): string => str($value)->replace(['_', '.'], ' ')->ucfirst()->toString();
@endphp

<x-filament-panels::page>
    <div class="vk-stats">
        @foreach ($stats as [$name, $value, $note, $alert, $icon, $url])
            <a href="{{ $url }}" class="vk-stat">
                <span class="vk-stat-label">{{ $name }} <x-filament::icon :icon="$icon" /></span>
                <span class="vk-stat-value">{{ Number::format($value) }}</span>
                <span @class(['vk-note', 'vk-alert' => $alert])>{{ $note }}</span>
            </a>
        @endforeach
    </div>

    <div class="vk-columns">
        <div class="vk-stack">
            @if ($modules['tickets'])
            <section class="vk-card">
                <header>
                    <h2>Tickets needing attention</h2>
                    <a href="{{ SupportTicketResource::getUrl() }}">View all</a>
                </header>
                @forelse ($tickets as $ticket)
                    <a href="{{ SupportTicketResource::getUrl(parameters: ['search' => $ticket->subject]) }}" class="vk-row">
                        <span class="vk-row-text">
                            <strong>{{ $ticket->subject }}</strong>
                            <small>#{{ $ticket->id }} · {{ $ticket->user?->email ?? 'Deleted user' }} · opened {{ $ticket->created_at?->diffForHumans() }}</small>
                        </span>
                        <span class="vk-badges">
                            @if (in_array($ticket->priority, ['urgent', 'high'], true))
                                <x-filament::badge color="danger">{{ $label($ticket->priority) }}</x-filament::badge>
                            @endif
                            <x-filament::badge color="gray">{{ $label($ticket->status) }}</x-filament::badge>
                        </span>
                    </a>
                @empty
                    <p class="vk-empty">No unresolved tickets.</p>
                @endforelse
            </section>
            @endif

            <section class="vk-card">
                <header>
                    <h2>Recent activity</h2>
                    <a href="{{ AuditEventResource::getUrl() }}">View audit log</a>
                </header>
                @forelse ($activity as $event)
                    <div class="vk-row">
                        <span class="vk-row-text">
                            <strong>{{ $label($event->action) }}</strong>
                            <small>{{ $event->actor?->name ?? 'System' }} · <time datetime="{{ $event->occurred_at->toIso8601String() }}">{{ $event->occurred_at->diffForHumans() }}</time></small>
                        </span>
                        <x-filament::badge :color="$event->outcome === 'success' ? 'gray' : 'danger'">{{ $label($event->outcome) }}</x-filament::badge>
                    </div>
                @empty
                    <p class="vk-empty">No activity recorded yet.</p>
                @endforelse
            </section>
        </div>

        <div class="vk-stack">
            <section class="vk-card vk-panel">
                <h2>System health</h2>
                <dl>
                    <div>
                        <dt>Failed jobs</dt>
                        <dd @class(['vk-alert' => $failedJobs > 0])>{{ Number::format($failedJobs) }}</dd>
                    </div>
                    <div>
                        <dt>Failed sign-ins, 24 h</dt>
                        <dd>{{ Number::format($failedSignIns) }}</dd>
                    </div>
                    @foreach ($checks as $key => $name)
                        <div>
                            <dt>{{ $name }}</dt>
                            <dd @class(['vk-alert' => $diagnostics[$key] !== 'Configured'])>{{ $diagnostics[$key] === 'Configured' ? 'OK' : 'Missing' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            @if ($modules['ai'])
            <section class="vk-card vk-panel">
                <h2>AI tokens today</h2>
                <p class="vk-stat-value">{{ Number::abbreviate($tokensUsed, maxPrecision: 1) }}</p>
                <div class="vk-meter" role="meter" aria-label="AI tokens used today" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $budgetPercent }}">
                    <span style="width: {{ $budgetPercent }}%"></span>
                </div>
                <p class="vk-note">{{ $budgetPercent }}% of the {{ Number::abbreviate($tokenCap) }} daily limit</p>
            </section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
