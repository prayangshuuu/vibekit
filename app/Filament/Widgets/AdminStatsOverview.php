<?php

namespace App\Filament\Widgets;

use App\Models\AiRun;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WebhookDelivery;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AdminStatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make('Total Users', (string) User::query()->count())
                ->description('Registered accounts')
                ->descriptionIcon(Heroicon::OutlinedUsers)
                ->color('primary'),
            Stat::make('Open Tickets', (string) SupportTicket::query()->where('status', 'open')->count())
                ->description('Awaiting response')
                ->descriptionIcon(Heroicon::OutlinedLifebuoy)
                ->color('warning'),
            Stat::make('AI Runs', (string) AiRun::query()->count())
                ->description('Total executions')
                ->descriptionIcon(Heroicon::OutlinedSparkles)
                ->color('info'),
            Stat::make('Webhook Deliveries', (string) WebhookDelivery::query()->count())
                ->description('Dispatched events')
                ->descriptionIcon(Heroicon::OutlinedPaperAirplane)
                ->color('success'),
        ];
    }
}
