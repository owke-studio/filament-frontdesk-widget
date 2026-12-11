@php
    use Filament\Support\Facades\FilamentAsset;
    use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidgetServiceProvider;
@endphp

<div
    x-data="{
        busy: false,

        async raise() {
            if (this.busy) return

            this.setBusy(true)

            try {
                const screenshot = await this.capture()
                const hasScreenshot = screenshot !== null && await Promise.race([
                    new Promise((resolve) => {
                        $wire.upload('screenshot', screenshot, () => resolve(true), () => resolve(false), () => {}, () => resolve(false))
                    }),
                    new Promise((resolve) => setTimeout(() => resolve(false), 30000)),
                ])

                await $wire.open(
                    {
                        url: window.location.href,
                        title: document.title,
                        viewport: `${window.innerWidth}×${window.innerHeight}`,
                        console_errors: window.frontdeskWidgetConsoleErrors?.() ?? [],
                    },
                    hasScreenshot,
                )
            } finally {
                this.setBusy(false)
            }
        },

        async capture() {
            try {
                const { snapdom } = await import(@js(FilamentAsset::getScriptSrc('snapdom', FrontdeskWidgetServiceProvider::ASSET_PACKAGE)))
                const blob = await snapdom.toBlob(document.documentElement, { clip: 'viewport', format: 'png' })

                return new File([blob], 'screenshot.png', { type: 'image/png' })
            } catch (error) {
                console.warn('The ticket widget took no screenshot.', error)

                return null
            }
        },

        setBusy(busy) {
            this.busy = busy
            window.dispatchEvent(new CustomEvent('frontdesk-widget-busy', { detail: busy }))
        },
    }"
    x-on:frontdesk-widget-raise.window="raise()"
>
    <x-filament-actions::modals />
</div>
