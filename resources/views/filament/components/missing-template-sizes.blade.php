@props([
    'sizes',
    'widthPath' => 'mountedActions.0.data.width',
    'heightPath' => 'mountedActions.0.data.height',
])

@if ($sizes === [])
    <p class="text-sm text-gray-500 dark:text-gray-400" data-test="missing-template-sizes">
        Every size from {{ \App\Support\TemplateTargets::MIN_SIZE }}×{{ \App\Support\TemplateTargets::MIN_SIZE }} to {{ \App\Filament\Pages\Commands::MAX_GENERATE_SIZE }}×{{ \App\Filament\Pages\Commands::MAX_GENERATE_SIZE }} has an accepted template.
    </p>
@else
    <div
        x-data="{
            widthPath: @js($widthPath),
            heightPath: @js($heightPath),
            selectSize(width, height) {
                $wire.set(this.widthPath, width, false);
                $wire.set(this.heightPath, height, false);
            },
        }"
    >
        <div
            data-test="missing-template-sizes"
            style="max-height: 9rem; overflow-y: auto; display: flex; flex-wrap: wrap; gap: 0.375rem; padding: 0.5rem; border-radius: 0.5rem; border: 1px solid rgba(128, 128, 128, 0.25);"
        >
            @foreach ($sizes as $size)
                <x-filament::badge
                    tag="button"
                    color="gray"
                    size="sm"
                    class="font-mono"
                    style="cursor: pointer;"
                    data-size="{{ $size['label'] }}"
                    x-on:click="selectSize({{ $size['width'] }}, {{ $size['height'] }})"
                >{{ $size['label'] }}</x-filament::badge>
            @endforeach
        </div>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            {{ count($sizes) }} width×height {{ str('combination')->plural(count($sizes)) }} without an accepted template. Click any size to fill Width and Height.
        </p>
    </div>
@endif
