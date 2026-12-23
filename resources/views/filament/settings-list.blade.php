<x-filament-panels::page>
    <section class="vk-card vk-settings">
        @foreach ($rows as $row)
            <div class="vk-row">
                <div class="vk-row-text">
                    <strong>{{ $row['name'] }}</strong>
                    <small>
                        {{ $row['help'] }}
                        @isset($row['value'])
                            <code>{{ $row['value'] }}</code>
                        @endisset
                    </small>
                </div>
                <div class="vk-badges">
                    @isset($row['on'])
                        <x-filament::badge :color="$row['on'] ? ($row['color'] ?? 'success') : 'gray'">{{ $row['on'] ? 'On' : 'Off' }}</x-filament::badge>
                    @endisset
                    {{ $this->getAction($row['action']) }}
                </div>
            </div>
        @endforeach
    </section>
</x-filament-panels::page>
