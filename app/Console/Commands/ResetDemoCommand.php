<?php

namespace App\Console\Commands;

use App\Services\DemoResetService;
use App\Support\PublicDemo;
use Illuminate\Console\Command;

class ResetDemoCommand extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Undo what visitors changed on a public demo site';

    public function handle(DemoResetService $demo): int
    {
        if (! PublicDemo::isEnabled()) {
            $this->error('PUBLIC_DEMO_LOGIN is off, so there is nothing to reset.');

            return self::FAILURE;
        }

        $demo->reset();
        $this->info('The demo is back to how its owner left it.');

        return self::SUCCESS;
    }
}
