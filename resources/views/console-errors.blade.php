@php
    use Illuminate\Support\Facades\Vite;
    use OwkeStudio\FilamentFrontdeskWidget\Livewire\RaiseTicket;
@endphp

{{-- sessionStorage carries the errors over full page loads, and the guard stops SPA navigation wrapping console.error twice. --}}
<script data-navigate-once @if (Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
    (() => {
        if (window.frontdeskWidgetConsoleErrors) return

        const key = 'frontdesk-widget:console-errors'
        let errors = []

        try {
            const stored = JSON.parse(sessionStorage.getItem(key) ?? '[]')
            errors = Array.isArray(stored) ? stored.filter((error) => typeof error === 'string') : []
        } catch {}

        const describe = (value) => {
            if (value instanceof Error || Object.prototype.toString.call(value) === '[object Error]') {
                return value.stack || `${value.name}: ${value.message}`
            }
            if (typeof value === 'string') return value

            try {
                return JSON.stringify(value) ?? String(value)
            } catch {
                return String(value)
            }
        }

        const keep = (describeError) => {
            try {
                errors = [...errors, describeError().slice(0, 1000)].slice(-20)
                sessionStorage.setItem(key, JSON.stringify(errors))
            } catch {}
        }

        const forget = () => {
            errors = []

            try {
                sessionStorage.removeItem(key)
            } catch {}
        }

        const consoleError = console.error
        console.error = function (...values) {
            const result = consoleError.apply(this, values)
            keep(() => values.map(describe).join(' '))

            return result
        }

        window.addEventListener('error', (event) =>
            keep(() => (event.error ? describe(event.error) : `${event.message} (${event.filename}:${event.lineno})`)),
        )
        window.addEventListener('unhandledrejection', (event) => keep(() => `Unhandled rejection: ${describe(event.reason)}`))
        window.addEventListener(@js(RaiseTicket::SENT_EVENT), forget)
        document.addEventListener('submit', (event) => {
            if (event.target.action === @js(filament()->getLogoutUrl())) forget()
        })

        window.frontdeskWidgetConsoleErrors = () => [...errors]
    })()
</script>
