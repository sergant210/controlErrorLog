[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)

## controlErrorLog

This Extra adds new features
* an ability to control the error log and view it in a popup window in the backend.
* email notification about changes in the error log, sent by the cron script core/components/controlerrorlog/cron/checkerrorlog.php. Loading pages or opening the log panel does not send email.

[![controlErrorLog](https://file.modx.pro/files/5/7/9/5794dfef698b9cf5a17ae209ff31d4d5s.jpg)](https://file.modx.pro/files/5/7/9/5794dfef698b9cf5a17ae209ff31d4d5.jpg)

Now you will not miss any errors.

If the log is too large you can see only the specified number of the last lines (by default 15). 
[![](https://file.modx.pro/files/8/d/9/8d9d3142f073b544cb17200cf4f279dds.jpg)](https://file.modx.pro/files/8/d/9/8d9d3142f073b544cb17200cf4f279dd.jpg)

You can specify any number of lines in the system settings. 

## Error log on the frontend
[![](https://modzone.ru/assets/images/controlerrorlog_front.png)](https://modzone.ru/assets/images/controlerrorlog_front.png)
It's very useful in development mode. It's available only for users authenticated in the manager and the current context with the "error_log_view" permission (see control_frontend).

## System settings
* **admin_email** - Address that receives cron email notifications when the error log changes. If empty, notifications are disabled.
* **allow_copy_deletion** - Allow to delete copies of the error log instead of clearing them.
* **auto_refresh** - Check the state of the error log with the specified frequency.
* **cache_table** - Cache the rendered log; the cache is invalidated when the log file, template, date format, language or output format changes.
* **control_frontend** - If true, adds the log panel to the frontend for users authenticated in the manager and the current context who have the "error_log_view" permission. Does not affect cron email notifications.
* **format_output** - Displays error log in formatted form.
* **last_lines** - Displays the specified number of last lines when the error log is too large to display.   
* **refresh_freq** - Error log refresh frequency in seconds. By default, set to 60 seconds.
* **tpl** - Smarty template for displaying messages from the error log.
* **css_file** - URL of a css file for the frontend.
* **js_file** - URL of a javascript file for the frontend.

The log panel uses the global MODX **date_format** setting (strftime style). The obsolete `controlerrorlog.date_format` setting has been removed; delete any leftover record manually when upgrading.

## Error log paths

Runtime names (from `setLogTarget()`) and the configured `error_log_filename` use the same normalization: backslashes become slashes, empty and `.` segments are dropped, and `..` is resolved against the previous segment. Names received from a request are stricter: they must be non-empty relative paths with single slashes and no `.`, `..`, empty segments or NUL bytes. An unsafe value falls back to its basename inside the configured log directory when that basename ends in `.log` or an existing file with that basename is present; otherwise the request is rejected. Trusted relative names are resolved through `celGetLogFile()` and the same location resolver; unsafe request values are not.

## Processor response

`mgr/get` accepts an optional `includeMessages: true` property. It adds a `messages` array of parsed entries (`date`, `time`, `type`, `message` and, when present, `def`, `file`, `line`) to the response. The field is opt-in, reuses the same parse as the rendered log and the render cache, and is omitted for config-only requests, large logs and `web/get`. For custom manager output, use the `tpl` Smarty template instead.

## Cron task
Use the script *core/components/controlerrorlog/cron/checkerrorlog.php* to check the error log for new errors. Set **admin_email** first; the cron script does not use **control_frontend** or **enable**.

    * * * * * /usr/bin/php /path/to/site/core/components/controlerrorlog/cron/checkerrorlog.php

The first run only stores the current hash. Later a notification is sent when the hash changes and the log is non-empty. Use the absolute path to CLI PHP in crontab. All entry points (cron, web API and connector) use the same `bootstrap.php`, which finds `config.core.php` by walking upwards from the script directory, so the site root can be deeper than the standard layout. The notification logic lives in an injectable `controlErrorLogNotifier` and is covered by isolated unit tests without a fake global `modX` or SMTP.

## Permissions
* error_log_view - to view the error log and to download it.
* error_log_erase - to clear the error log.
* error_copy_erase - to clear/delete copies.
* error_log_copy - to make a copy.

#### Important!
The error indicator is displayed only for users with permission "error_log_view" and administrators with "sudo".


## Bugs and improvements

Feel free to suggest ideas/improvements/bugs on GitHub:
http://github.com/sergant210/controlErrorLog/issues