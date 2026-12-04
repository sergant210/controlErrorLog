[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)

## controlErrorLog

Shows the MODX error log in a popup window in the manager, with support for log copies, downloads and email notifications. Page loads and opening the panel do not send notifications — only the cron script does.

[![controlErrorLog](https://file.modx.pro/files/5/7/9/5794dfef698b9cf5a17ae209ff31d4d5s.jpg)](https://file.modx.pro/files/5/7/9/5794dfef698b9cf5a17ae209ff31d4d5.jpg)

### Features

- Formatted or raw log view, copy, clear and download from the manager panel.
- For large logs only the last **last_lines** lines are shown; the full file can still be downloaded.
- Optional frontend panel for authenticated manager users (development mode).
- Email notifications when the log changes, sent by the cron script.
- Rendered-log cache with invalidation by log file, template, date format, language and output format.

[![](https://file.modx.pro/files/8/d/9/8d9d3142f073b544cb17200cf4f279dds.jpg)](https://file.modx.pro/files/8/d/9/8d9d3142f073b544cb17200cf4f279dd.jpg)

### Requirements

MODX 2.x or 3.x, PHP 7.4–8.5. Running the test suite also requires Node 20+.

## Error log on the frontend

Useful in development mode. It is available only to users authenticated in both the manager and the current context who have the **error_log_view** permission (see **control_frontend**).

[![](https://modzone.ru/assets/images/controlerrorlog_front.png)](https://modzone.ru/assets/images/controlerrorlog_front.png)

## System settings

* **admin_email** — address that receives cron email notifications when the error log changes. Empty means notifications are disabled.
* **allow_copy_deletion** — delete copies instead of clearing them.
* **auto_refresh** — check the log state periodically.
* **cache_table** — cache the rendered log. The cache is invalidated when the log file, template, date format, language, output format or parsed message shape changes.
* **control_frontend** — show the log panel on the frontend for authenticated users with **error_log_view**. Does not affect cron notifications.
* **css_file** — URL of the frontend CSS file.
* **enable** — enable the manager panel and its assets.
* **format_output** — render the log with the Smarty template instead of showing raw text.
* **js_file** — URL of the frontend JavaScript file.
* **last_lines** — number of last lines shown when the log is too large.
* **refresh_freq** — refresh interval in seconds (default 60).
* **tpl** — Smarty template used to render log messages.

The panel uses the global MODX **date_format** setting (strftime style). The obsolete `controlerrorlog.date_format` setting has been removed from the package; delete any leftover record manually on upgrade.

## Error log location

The component uses the core MODX settings **error_log_filepath** and **error_log_filename**, or the options of an active FILE log target set at runtime with `setLogTarget()`. A target set by a template snippet is not visible to later AJAX requests.

Runtime names and the configured `error_log_filename` share one normalization: backslashes become slashes, empty and `.` segments are dropped, and `..` is resolved against the previous segment. Names received from a request are stricter: they must be non-empty relative paths with single slashes and no `.`, `..`, empty segments or NUL bytes. An unsafe value falls back to its basename inside the configured log directory when that basename ends in `.log` or an existing file with that basename is present; otherwise the request is rejected.

## Endpoints and processor response

* `assets/components/controlerrorlog/connector.php` serves the manager actions `mgr/get`, `mgr/getfiles`, `mgr/copy` and `mgr/clear`.
* `assets/components/controlerrorlog/api.php` serves the token-protected actions `web/get`, `web/clear` and `web/download`. The per-session token is sent in the POST body and never appears in the URL; a denied request returns a JSON failure with HTTP 403.
* `mgr/download` only describes the download (headers and file). `api.php` streams it through `celDownloadResponder`, so the processor can be called through `runProcessor()` and tested without ending the request or sending real headers.

`mgr/get` accepts an optional `includeMessages: true` property. It adds a `messages` array of parsed entries (`date`, `time`, `type`, `message` and, when present, `def`, `file`, `line`) to the response. The field is opt-in, reuses the same parse and cache as the rendered log, and is omitted for config-only requests, large logs and `web/get`. For custom manager output, use the **tpl** Smarty template instead.

## Cron task

Use *core/components/controlerrorlog/cron/checkerrorlog.php* to check the error log for new errors. Set **admin_email** first; the cron script does not use **control_frontend** or **enable**.

    * * * * * /usr/bin/php /path/to/site/core/components/controlerrorlog/cron/checkerrorlog.php

The first run only stores the current hash. Later a notification is sent when the hash changes and the log is non-empty. Use the absolute path to CLI PHP in crontab. All entry points (cron, web API and connector) share `bootstrap.php`, which finds `config.core.php` by walking upwards from the script directory, so the site root can be deeper than the standard layout. Notification logic lives in an injectable `controlErrorLogNotifier` and is covered by isolated tests without a global `modX` or SMTP.

## Permissions

* **error_log_view** — view and download the log.
* **error_log_erase** — clear the main log.
* **error_copy_erase** — clear or delete copies.
* **error_log_copy** — make a copy.

The permission matrix applies to the main log and to copies through one shared policy. The error indicator is shown only to users with **error_log_view** and to administrators with `sudo`.

## Development

`make test` runs PHP lint, the isolated PHP test suites, `node --check`, the JavaScript regression test and `git diff --check`. See `tests/README.md` for details.

Pushing a `v*` tag runs `.github/workflows/release.yml`: it installs MODX 2.8.8-pl, builds the transport package and publishes a GitHub Release with notes from the changelog.

## Bugs and improvements

Feel free to suggest ideas, improvements and bugs on GitHub:
https://github.com/sergant210/controlErrorLog/issues
