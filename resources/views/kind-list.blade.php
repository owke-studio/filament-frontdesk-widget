@php
    use Filament\Support\Enums\IconSize;
    use Filament\Support\Icons\Heroicon;

    use function Filament\Support\generate_icon_html;
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            async choose(kind) {
                const form = this.$root.closest('form')

                await this.$wire.set(@js($getStatePath()), kind)

                this.$nextTick(() => form?.querySelector('.frontdesk-widget-kind, input:not([type=hidden]), textarea')?.focus())
            },
        }"
    >
        @if (blank($getState()))
            <ul role="list" class="frontdesk-widget-kinds">
                @foreach ($kinds as $kind)
                    <li wire:key="frontdesk-widget-kind-{{ $kind['value'] }}">
                        <button type="button" class="frontdesk-widget-kind" x-on:click="choose(@js($kind['value']))">
                            <span class="frontdesk-widget-kind-icon">
                                {{ generate_icon_html($kind['icon'], size: IconSize::Small) }}
                            </span>
                            <span class="frontdesk-widget-kind-text">
                                <span class="frontdesk-widget-kind-action">{{ $kind['action'] }}</span>
                                <span class="frontdesk-widget-kind-description">{{ $kind['description'] }}</span>
                            </span>
                            {{ generate_icon_html(Heroicon::OutlinedChevronRight, size: IconSize::Small) }}
                        </button>
                    </li>
                @endforeach
            </ul>
        @else
            <button type="button" class="frontdesk-widget-all-kinds" x-on:click="choose(null)">
                {{ generate_icon_html(Heroicon::OutlinedArrowLeft, size: IconSize::Small) }}
                {{ __('frontdesk-widget::frontdesk-widget.form.all_kinds') }}
            </button>
        @endif
    </div>
</x-dynamic-component>
