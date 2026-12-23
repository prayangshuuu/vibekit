<ol class="vk-thread">
    @forelse ($versions as $version)
        <li class="vk-message">
            <header>
                <strong>{{ $version['name'] }}</strong>
                <x-filament::badge :color="$version['status'] === 'published' ? 'success' : 'warning'" size="sm">{{ ucfirst($version['status']) }}</x-filament::badge>
                <span>{{ $version['note'] }}</span>
                <time datetime="{{ $version['date']?->toIso8601String() }}">{{ $version['date']?->toFormattedDateString() }}</time>
            </header>
            @isset($version['text'])
                <p>{{ $version['text'] }}</p>
            @endisset
        </li>
    @empty
        <li>No versions yet.</li>
    @endforelse
</ol>
