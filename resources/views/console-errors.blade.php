{{-- sessionStorage carries the errors over full page loads, and the guard stops SPA navigation wrapping console.error twice. --}}
<script data-navigate-once>
    (() => {
        if (window.frontdeskWidgetConsoleErrors) return

        const key = 'frontdesk-widget:console-errors'
        let errors = []

        try {
            errors = JSON.parse(sessionStorage.getItem(key) ?? '[]')
        } catch {}

        const describe = (value) => {
            if (Object.prototype.toString.call(value) === '[object Error]') return value.stack || `${value.name}: ${value.message}`
            if (typeof value === 'string') return value

            try {
                return JSON.stringify(value)
            } catch {
                return String(value)
            }
        }

        const keep = (message) => {
            errors = [...errors, message.slice(0, 1000)].slice(-20)

            try {
                sessionStorage.setItem(key, JSON.stringify(errors))
            } catch {}
        }

        const consoleError = console.error
        console.error = function (...values) {
            keep(values.map(describe).join(' '))

            return consoleError.apply(this, values)
        }

        window.addEventListener('error', (event) =>
            keep(event.error ? describe(event.error) : `${event.message} (${event.filename}:${event.lineno})`),
        )
        window.addEventListener('unhandledrejection', (event) => keep(`Unhandled rejection: ${describe(event.reason)}`))

        window.frontdeskWidgetConsoleErrors = () => [...errors]
    })()
</script>
