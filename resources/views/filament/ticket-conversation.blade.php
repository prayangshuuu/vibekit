@inject('uploads', 'App\Services\UploadService')

<ol class="vk-thread">
    @foreach ($messages as $message)
        <li @class(['vk-message', 'vk-message-internal' => $message->is_internal, 'vk-message-staff' => $message->sender_id !== $requesterId])>
            <header>
                <strong>{{ $message->sender->name ?? 'Deleted user' }}</strong>
                @if ($message->is_internal)
                    <x-filament::badge color="warning" size="sm">Internal note</x-filament::badge>
                @elseif ($message->sender_id !== $requesterId)
                    <x-filament::badge color="gray" size="sm">Support</x-filament::badge>
                @endif
                <time datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->diffForHumans() }}</time>
            </header>
            <p>{{ $message->body }}</p>
            @foreach ($message->uploads->where('status', 'ready') as $upload)
                <a href="{{ $uploads->signedDownloadUrl($upload) }}" target="_blank" rel="noopener">{{ $upload->file_name }}</a>
            @endforeach
        </li>
    @endforeach
</ol>
