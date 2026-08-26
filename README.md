# VRED Turnstile Login

Lightweight Must-Use plugin that protects the native WordPress login and password recovery forms with Cloudflare Turnstile.

## Features

- Protects the native WordPress login form.
- Protects the native password recovery form.
- Server-side Turnstile validation.
- Compatible with custom login URLs served through `wp-login.php`.
- Does not interfere with WPForms, WooCommerce or other frontend forms.
- No settings page.
- No database data.
- No external dependencies.

## Installation

Copy:

```text
vred-turnstile-login.php
```

to:

```text
wp-content/mu-plugins/vred-turnstile-login.php
```

Must-Use plugins are loaded automatically by WordPress and do not need to be activated.

The PHP file must be placed directly inside `wp-content/mu-plugins/`.

## Configuration

Set your Cloudflare Turnstile credentials in `vred-turnstile-login.php`:

```php
define( 'VRED_TURNSTILE_SITE_KEY', 'YOUR_SITE_KEY' );
define( 'VRED_TURNSTILE_SECRET_KEY', 'YOUR_SECRET_KEY' );
```

Turnstile is enabled by default.

To disable it temporarily, add this to `wp-config.php`:

```php
define( 'VRED_TURNSTILE_ENABLE', false );
```

To explicitly enable it:

```php
define( 'VRED_TURNSTILE_ENABLE', true );
```

If the constant is not defined, protection remains enabled.

## Cloudflare mode

The plugin works with Cloudflare Turnstile widget modes such as Managed or Invisible.

Invisible mode is a good fit for WordPress login because it keeps the authentication screen clean while retaining server-side verification.

## Scope

This plugin only protects the native WordPress authentication forms handled by `wp-login.php`:

- Login
- Password recovery

Forms provided by plugins such as WPForms or WooCommerce should use their own Turnstile integration.

## Requirements

- WordPress 6.6+
- PHP 8.1+
- Cloudflare Turnstile site and secret keys

## License

GPL-2.0-or-later
