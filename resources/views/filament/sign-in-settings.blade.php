<x-filament-panels::page>
    <section class="vk-card vk-settings">
        @foreach ($features as [$name, $help, $value, $state, $action])
            <div class="vk-row">
                <div class="vk-row-text">
                    <strong>{{ $name }}</strong>
                    <small>{{ $help }} <code>{{ $value }}</code></small>
                </div>
                <div class="vk-badges">
                    <x-filament::badge :color="$state['enabled'] ? 'success' : 'gray'">{{ $state['enabled'] ? 'On' : 'Off' }}</x-filament::badge>
                    {{ $action }}
                </div>
            </div>
        @endforeach
    </section>
</x-filament-panels::page>
