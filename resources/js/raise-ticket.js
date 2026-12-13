export default function frontdeskWidgetRaiseTicket({ snapdomSrc }) {
    return {
        busy: false,

        async raise() {
            if (this.busy) return

            this.setBusy(true)

            try {
                const screenshot = await this.capture()
                const hasScreenshot = screenshot !== null && (await this.upload(screenshot))

                await this.$wire.open(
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
                const { snapdom } = await import(snapdomSrc)
                const blob = await snapdom.toBlob(document.documentElement, { clip: 'viewport', format: 'png' })

                return new File([blob], 'screenshot.png', { type: 'image/png' })
            } catch (error) {
                console.warn('The ticket widget took no screenshot.', error)

                return null
            }
        },

        upload(screenshot) {
            return Promise.race([
                new Promise((resolve) => {
                    this.$wire.upload(
                        'screenshot',
                        screenshot,
                        () => resolve(true),
                        () => resolve(false),
                        () => {},
                        () => resolve(false),
                    )
                }),
                new Promise((resolve) => setTimeout(() => resolve(false), 30000)),
            ])
        },

        setBusy(busy) {
            this.busy = busy
            window.dispatchEvent(new CustomEvent('frontdesk-widget-busy', { detail: busy }))
        },
    }
}
