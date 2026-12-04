--------------------
controlErrorLog
--------------------
Author: Sergey Shlokov <sergant210@bk.ru>
--------------------

This Extra adds a new feature to the manager interface - the ability to control the error log and view it in a popup window.

Email notifications
-------------------

Notifications are sent by the cron script
core/components/controlerrorlog/cron/checkerrorlog.php. Page loads and the log
panel do not send email. Add the script to crontab, for example:

    * * * * * /usr/bin/php /path/to/site/core/components/controlerrorlog/cron/checkerrorlog.php

Use the absolute path to the CLI PHP binary of your environment; cron usually
has a limited PATH.

Settings that matter:

- controlerrorlog.admin_email - required; receives the notifications. Keep it
  set even when the frontend panel is disabled.
- emailsender (MODX system setting) - sender address used for the notifications.
- controlerrorlog.control_frontend - only adds the log panel to the frontend
  site for users authenticated in the manager and the current context who have
  the error_log_view permission. It does not affect cron notifications and may
  be left disabled.
- controlerrorlog.enable - only controls the manager interface. The cron script
  does not use it.

On every run the script compares the MD5 hash of the error log with the hash
cached by the previous run. The first run only stores the hash. A notification
is sent when the hash changes afterwards and the log is non-empty; if the log
was cleared to zero bytes, only the cached hash is refreshed. The comparison
and mail sending live in injectable controlErrorLogNotifier, so they are
unit-tested without a fake global modX or SMTP server. All entry points share
bootstrap.php, which walks upwards to find config.core.php and also works
when the site root is deeper than the standard layout.

The log location uses the active FILE log target options when present (they
override the settings); otherwise it falls back to the MODX error_log_filepath
and error_log_filename settings. Only options resolved in the current cron
process are considered: a target set during a web request is not visible to
cron.

Feel free to suggest ideas/improvements/bugs on GitHub:
http://github.com/sergant210/controlErrorLog/issues
