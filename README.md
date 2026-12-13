# filament-frontdesk-widget

A Filament 5 plugin that puts a **Raise a ticket** button in a panel. Clicking it takes a screenshot of the page with [snapdom](https://github.com/zumerlab/snapdom) and opens frontdesk's Raise a ticket form, built from frontdesk's `GET /api/v1/ticket-form`. The host's server sends the ticket to `POST /api/v1/tickets` with the connected app's token, the page's URL and title, the browser, the OS, the viewport, the release and the last 20 console errors. The token stays on the server. ark's admin panel is the first host.

## Installing it

1. Require the package. It isn't on Packagist, so add the repository to the host's `composer.json` first:

   ```json
   "repositories": [
       { "type": "vcs", "url": "https://github.com/owke-studio/filament-frontdesk-widget" }
   ]
   ```

   While the repository is private, Composer also needs a GitHub token that can read it, in the host's `auth.json` or set with `composer config github-oauth.github.com <token>`. Then require a tagged release:

   ```sh
   composer require owke-studio/filament-frontdesk-widget:^0.1
   ```

2. Register the plugin on each panel that shows the button:

   ```php
   use OwkeStudio\FilamentFrontdeskWidget\FrontdeskWidget;

   $panel->plugin(FrontdeskWidget::make());
   ```

3. If the panel has a custom theme, add the package's views to its CSS file, such as `resources/css/filament/admin/theme.css`, and rebuild it:

   ```css
   @source '../../../../vendor/owke-studio/filament-frontdesk-widget/resources/views/**/*';
   ```

4. Bundle snapdom, which takes the screenshot, in the host's Vite build. Without it, the widget sends tickets with no screenshot.

   ```sh
   npm install @zumer/snapdom@^3.10
   ```

   Create `resources/js/filament/frontdesk-widget.js`, add it to `input` in `vite.config.js`, and rebuild:

   ```js
   import '../../../vendor/owke-studio/filament-frontdesk-widget/resources/js/snapdom.js'
   ```

   Load it on each panel that shows the button:

   ```php
   use Filament\View\PanelsRenderHook;
   use Illuminate\Support\Facades\Blade;

   $panel->renderHook(PanelsRenderHook::HEAD_END, fn (): string => Blade::render("@vite('resources/js/filament/frontdesk-widget.js')"));
   ```

   Vite puts snapdom in a chunk of its own, which the browser fetches only when someone clicks the button.

5. Publish the widget's script to `public/js/owke-studio/filament-frontdesk-widget/` with `php artisan filament:assets`. A Filament app whose `post-autoload-dump` runs `filament:upgrade` publishes it on every Composer install.
6. Set the environment variables below. The button stays hidden until `FRONTDESK_URL` and `FRONTDESK_TOKEN` are both set.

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

- `visible()` takes a boolean or a closure. The plugin evaluates it, only for a signed-in user, when the page renders and again when the ticket is sent. It shows the button to everyone who can use the panel by default, and never on the login page.
- `renderHook()` names the [render hook](https://filamentphp.com/docs/5.x/advanced/render-hooks) the button goes in. It defaults to `PanelsRenderHook::USER_MENU_BEFORE`, in the top bar beside the user menu.

The plugin sends the signed-in user's name, from Filament, and their `email` attribute as the reporter. frontdesk makes a person in the client with that confirmed email the reporter, and otherwise records a reporter without an account. The confirmation links to the ticket only when the reporter has an account. Once a ticket is sent, or the person logs out, the widget forgets the console errors it kept.

## Working on it

On home-lab, `worktree-up` runs `.lab/setup`, which installs the Composer packages in the checkout's container. Run every command through `.lab/exec`:

- `.lab/exec composer check` runs Pint, PHPStan and the Pest tests, as CI does.
- `resources/js/raise-ticket.js` is the modal's Alpine component, which Filament loads with `x-load`. It's plain JavaScript with no imports, so the plugin has no build step.
- `resources/js/snapdom.js` is the file a host's Vite build imports, so snapdom's version is the host's to choose.

The tests run a Testbench workbench panel in `workbench/`, with frontdesk's API faked by `Http::fake()`.

## Where things live

| What | Where |
| --- | --- |
| The widget's spec | [frontdesk#215](https://github.com/owke-studio/frontdesk/issues/215) |
| frontdesk's API and its tests | [frontdesk's `routes/api.php`](https://github.com/owke-studio/frontdesk/blob/main/routes/api.php) |
| Work to do | [GitHub Issues](https://github.com/owke-studio/filament-frontdesk-widget/issues) |
