--------------------
controlErrorLog
--------------------
Author: Sergey Shlokov <sergant210@bk.ru>
--------------------

This Extra adds a new feature to manager interface - the ability to control the error log and view it in a popup window.

Email notifications
-------------------

Notifications are sent by the cron script
core/components/controlerrorlog/cron/checkerrorlog.php, not by the manager or
frontend widget. Add the script to crontab, for example:

    * * * * * php /path/to/site/core/components/controlerrorlog/cron/checkerrorlog.php

Settings that matter:

- controlerrorlog.admin_email — required; receives the notifications. Keep it
  set even when the frontend panel is disabled.
- emailsender (MODX system setting) — sender address used for the letters.
- controlerrorlog.control_frontend — only adds the log panel to the frontend
  site for authenticated users with the error_log_view permission. It does not
  affect cron notifications and may be left disabled.
- controlerrorlog.enable — only controls the manager interface. The cron script
  does not use it.

On every run the script compares the MD5 hash of the error log with the hash
cached by the previous run. The first run only stores the hash; a letter is
sent when the hash changes afterwards. The log location follows the MODX
error_log_filepath and error_log_filename settings, and an active log target if
one is set in the cron request.

Feel free to suggest ideas/improvements/bugs on GitHub:
http://github.com/sergant210/controlErrorLog/issues
