@php
    // Adds a bar for coding agents to Scramble's own page, so updates of that page keep working.
    $page = view('scramble::docs', Illuminate\Support\Arr::except($__data, ['__env', 'app']))->render();
    $bar = view('docs.agent-bar')->render();
@endphp
{!! preg_replace_callback('/<body[^>]*>/', fn (array $match): string => $match[0].$bar, $page, 1) !!}
