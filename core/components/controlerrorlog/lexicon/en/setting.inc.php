<?php
$_lang['area_controlerrorlog.main'] = 'Main';

$_lang['setting_controlerrorlog.last_lines'] = 'Last lines';
$_lang['setting_controlerrorlog.last_lines_desc'] = 'Displays specified number of last lines, when the error log is too large to display.';
$_lang['setting_controlerrorlog.refresh_freq'] = 'Refresh frequency (sec)';
$_lang['setting_controlerrorlog.refresh_freq_desc'] = 'Error log refresh frequency in seconds.';
$_lang['setting_controlerrorlog.auto_refresh'] = 'Enable auto refresh';
$_lang['setting_controlerrorlog.auto_refresh_desc'] = 'On/off auto refresh of error log with specified frequency.';
$_lang['setting_controlerrorlog.control_frontend'] = 'Control on site';
$_lang['setting_controlerrorlog.control_frontend_desc'] = 'Adds the log panel to the frontend for users authenticated in the manager and the current context who have the error_log_view permission. Does not affect cron email notifications.';
$_lang['setting_controlerrorlog.admin_email'] = 'Admin email';
$_lang['setting_controlerrorlog.admin_email_desc'] = 'Address that receives email notifications sent by core/components/controlerrorlog/cron/checkerrorlog.php when the error log changes.';
$_lang['setting_controlerrorlog.allow_copy_deletion'] = 'Enable deletion of copies';
$_lang['setting_controlerrorlog.allow_copy_deletion_desc'] = 'True - delete log copy. False - only clear the content.';
$_lang['setting_controlerrorlog.tpl'] = 'Template';
$_lang['setting_controlerrorlog.tpl_desc'] = 'Smarty template for displaying messages from the error log.';
$_lang['setting_controlerrorlog.format_output'] = 'Format output';
$_lang['setting_controlerrorlog.format_output_desc'] = 'Displays messages from the error log in formatted form.';
$_lang['setting_controlerrorlog.cache_table'] = 'Cache rendered log';
$_lang['setting_controlerrorlog.cache_table_desc'] = 'Cache the rendered error log and reuse it while the log file and rendering inputs are unchanged.';
$_lang['setting_controlerrorlog.css_file'] = 'Css file';
$_lang['setting_controlerrorlog.css_file_desc'] = 'URL of a css file for the frontend.';
$_lang['setting_controlerrorlog.js_file'] = 'Js file';
$_lang['setting_controlerrorlog.js_file_desc'] = 'URL of a javascript file for the frontend.';
$_lang['setting_controlerrorlog.enable'] = 'Enable';
$_lang['setting_controlerrorlog.enable_desc'] = 'Enable the component in the manager. Does not affect cron notifications.';