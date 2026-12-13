export default function frontdeskWidgetRaiseTicket() {
    return {
        busy: false,

        screenshot: null,

        screenshotUrl: null,

        async raise() {
            if (this.busy) return

            this.setBusy(true)

            try {
                this.forgetScreenshot()
                this.screenshot = await this.capture()
                this.screenshotUrl = this.screenshot && URL.createObjectURL(this.screenshot)

                await this.$wire.open(
                    {
                        url: window.location.href,
                        title: document.title,
                        viewport: `${window.innerWidth}×${window.innerHeight}`,
                        console_errors: window.frontdeskWidgetConsoleErrors?.() ?? [],
                    },
                    this.screenshot !== null,
                )
            } finally {
                this.setBusy(false)
            }
        },

        async capture() {
            try {
                const { snapdom } = await window.frontdeskWidgetSnapdom()
                const blob = await snapdom.toBlob(document.documentElement, { clip: 'viewport', format: 'png' })

                return new File([blob], 'screenshot.png', { type: 'image/png' })
            } catch (error) {
                console.warn('The ticket widget took no screenshot.', error)

                return null
            }
        },

        async uploadScreenshot() {
            const uploaded = this.screenshot !== null && (await this.upload(this.screenshot))

            if (! uploaded) await this.$wire.skipScreenshot()

            await this.$wire.callMountedAction()
        },

        upload(screenshot) {
            return new Promise((resolve) => {
                const timeout = setTimeout(() => this.$wire.$cancelUpload('screenshot'), 30000)
                const settle = (uploaded) => {
                    clearTimeout(timeout)
                    resolve(uploaded)
                }

                this.$wire.$upload(
                    'screenshot',
                    screenshot,
                    () => settle(true),
                    () => settle(false),
                    () => {},
                    () => settle(false),
                )
            })
        },

        forgetScreenshot() {
            if (this.screenshotUrl) URL.revokeObjectURL(this.screenshotUrl)

            this.screenshot = null
            this.screenshotUrl = null
        },

        setBusy(busy) {
            this.busy = busy
            window.dispatchEvent(new CustomEvent('frontdesk-widget-busy', { detail: busy }))
        },
    }
}
