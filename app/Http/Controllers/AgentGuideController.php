<?php

namespace App\Http\Controllers;

use App\Support\Api\AgentGuide;
use Dedoc\Scramble\CacheableGenerator;
use Dedoc\Scramble\Scramble;
use Illuminate\Http\Response;

class AgentGuideController extends Controller
{
    public function __invoke(CacheableGenerator $generator): Response
    {
        /** @var array<string, mixed> $spec */
        $spec = json_decode((string) json_encode($generator(Scramble::getGeneratorConfig('default'))), true, flags: JSON_THROW_ON_ERROR);

        return response((new AgentGuide($spec))->toMarkdown(), 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }
}
