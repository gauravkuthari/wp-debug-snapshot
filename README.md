# WP Debug Snapshot

A small, read-only WordPress plugin that puts the facts you need when debugging a site on one admin page, and lets you copy them as plain text for a support ticket or a message to a developer.

When a site breaks, the first questions are always the same: which PHP version, how much memory, which plugins are active, and what is in the error log? This plugin answers all of them in one place.

![WP Debug Snapshot admin page](assets/screenshot.png)

## What it shows

- WordPress, PHP and database versions, web server, HTTPS, multisite
- PHP limits: memory, execution time, upload size, input vars
- Debug settings: `WP_DEBUG`, `WP_DEBUG_LOG`, `WP_DEBUG_DISPLAY`, `SCRIPT_DEBUG`, `DISABLE_WP_CRON`
- Active theme (and parent theme, block theme or not)
- Active plugins with versions, plus must-use plugins
- Next scheduled cron event, and whether it is overdue
- The last lines of `debug.log` (only the end of the file is read, so large logs are safe)

## Install

1. Download this repository as a ZIP, or copy the `wp-debug-snapshot` folder into `wp-content/plugins/`.
2. In WordPress go to **Plugins** and activate **WP Debug Snapshot**.
3. Open **Tools > Debug Snapshot**.
4. Click **Copy as text** and paste the result where you need it.

## Notes on safety

- Only users with the `manage_options` capability (administrators) can open the page.
- The plugin only reads information. It never changes settings, files or the database.
- Every value is escaped on output.
- It does not show passwords, keys, salts or database credentials.
- The copied text can still contain your site URL and plugin list, so share it only with people you trust.

## Requirements

- WordPress 5.8 or newer
- PHP 7.4 or newer

## Turning on the debug log

If the log section says logging is off, add this to `wp-config.php` above the line that says "That's all, stop editing":

```php
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', true );
define( 'WP_DEBUG_DISPLAY', false );
```

Turn it off again when you have finished debugging.

## Author

Built by [Gaurav Kuthari](https://gauravkuthari.com), a freelance WordPress and PHP developer. I fix and maintain WordPress sites, build custom plugins and work on WooCommerce and Laravel projects.

## License

MIT. See `LICENSE`.
