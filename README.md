# filament-frontdesk-widget

A Filament 5 plugin that puts a **Raise a ticket** button in a panel. Clicking it takes a screenshot of the page with [snapdom](https://github.com/zumerlab/snapdom) and opens frontdesk's Raise a ticket form, built from frontdesk's `GET /api/v1/ticket-form`. The host's server sends the ticket to `POST /api/v1/tickets` with the connected app's token, the page's URL and title, the browser, the OS, the viewport, the release and the last 20 console errors. The token stays on the server. ark's admin panel is the first host.

## Installing it

1. Require the package from Packagist:

   ```sh
   composer require owke-studio/filament-frontdesk-widget:^0.1
   ```

2. Register the plugin on each panel that shows the button:

   ```php
   use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidget;

   $panel->plugin(FrontdeskWidget::make());
   ```

3. Bundle snapdom, which takes the screenshot, in the host's Vite build.

   ```sh
   npm install @zumer/snapdom@^3.10
   ```

   Add the plugin's entry to `input` in `vite.config.js`, and rebuild:

   ```js
   'vendor/owke-studio/filament-frontdesk-widget/resources/js/snapdom.js',
   ```

   The plugin loads it only on pages that show the button. Until it's built, the plugin reports the missing entry to the error tracker and sends tickets with no screenshot. Vite puts snapdom in a chunk of its own, which the browser fetches only when someone clicks the button.

4. Publish the widget's script and stylesheet to `public/js/owke-studio/filament-frontdesk-widget/` and `public/css/owke-studio/filament-frontdesk-widget/` with `php artisan filament:assets`. A Filament app whose `post-autoload-dump` runs `filament:upgrade` publishes them on every Composer install.
5. Set the environment variables below. The button stays hidden until `FRONTDESK_URL` and `FRONTDESK_TOKEN` are both set.

## Config

| Variable | What it is |
| --- | --- |
| `FRONTDESK_URL` | frontdesk's address, such as `https://frontdesk.example.com`. It must use `https://`, except in the `local` environment, so the token never goes unencrypted. |
| `FRONTDESK_TOKEN` | the connected app's token, which an operator copies from the client's page in frontdesk. It needs the `tickets:raise` ability. |
| `FRONTDESK_RELEASE` | the host's release, sent with each ticket, such as a version or a commit |

To change the config file itself, publish it with `php artisan vendor:publish --tag=frontdesk-widget-config`.

## Options

```php
FrontdeskWidget::make()
    ->visible(fn (): bool => filament()->auth()->user()->isAdmin())
    ->renderHook(PanelsRenderHook::TOPBAR_END);
```

- `visible()` takes a boolean or a closure. The plugin evaluates it, only for a signed-in user, when the page renders and again on every request the form makes, which it refuses with a 403 once the answer is no. It shows the button to everyone who can use the panel by default, and never on the login page.
- `renderHook()` names the [render hook](https://filamentphp.com/docs/5.x/advanced/render-hooks) the button goes in. It defaults to `PanelsRenderHook::USER_MENU_BEFORE`, in the top bar beside the user menu.

The widget's stylesheet is plain CSS built on Filament's colour variables, so it follows the panel's colours and dark mode and needs no custom theme. frontdesk words the form's kinds, fields and priorities. A Bug's Where it happened is the page's URL unless the person picks Other and types one. The rest of the wording is in `resources/lang`: publish it with `php artisan vendor:publish --tag=frontdesk-widget-translations` to change or translate it. To change the button's icon, register the [icon alias](https://filamentphp.com/docs/5.x/styling/icons#replacing-the-default-icons) `frontdesk-widget::raise-ticket`.

When frontdesk can't be reached or turns the token away, the person sees a notification and the host's error tracker gets the exception. A ticket frontdesk refuses as invalid isn't reported.

The plugin sends the signed-in user's name, from Filament, and their `email` attribute as the reporter. frontdesk makes a person in the client with that confirmed email the reporter, and otherwise records a reporter without an account. The confirmation links to the ticket only when the reporter has an account. Once a ticket is sent, or the person logs out, the widget forgets the console errors it kept.

## Working on it

On home-lab, `worktree-up` runs `.lab/setup`, which installs the Composer packages in the checkout's container. Run every command through `.lab/exec`:

- `.lab/exec composer check` runs Pint, PHPStan and the Pest tests, as CI does.
- `resources/js/raise-ticket.js` is the modal's Alpine component and `resources/css/raise-ticket.css` its stylesheet, which Filament loads with `x-load` only on pages that show the button. Both are plain files with no imports, so the plugin has no build step.
- `resources/js/snapdom.js` is the entry a host's Vite build takes as an input, so snapdom's version is the host's to choose.

The tests run a Testbench workbench panel in `workbench/`, with frontdesk's API faked by `Http::fake()`.

## Where things live

| What | Where |
| --- | --- |
| The widget's spec | [frontdesk#215](https://github.com/owke-studio/frontdesk/issues/215) |
| frontdesk's API and its tests | [frontdesk's `routes/api.php`](https://github.com/owke-studio/frontdesk/blob/main/routes/api.php) |
| Work to do | [GitHub Issues](https://github.com/owke-studio/filament-frontdesk-widget/issues) |
