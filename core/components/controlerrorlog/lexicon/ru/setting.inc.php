<?php
$_lang['area_controlerrorlog.main'] = 'Основные';

$_lang['setting_controlerrorlog.last_lines'] = 'Количество строчек';
$_lang['setting_controlerrorlog.last_lines_desc'] = 'Показывает указанное количество последних строчек, когда журнал слишком большой для отображения.';
$_lang['setting_controlerrorlog.refresh_freq'] = 'Частота обновления (сек)';
$_lang['setting_controlerrorlog.refresh_freq_desc'] = 'Частота обновления журнала ошибок в секундах.';
$_lang['setting_controlerrorlog.auto_refresh'] = 'Обновлять автоматически';
$_lang['setting_controlerrorlog.auto_refresh_desc'] = 'Включает автоматическую проверку состояния журнала ошибок с указанной частотой.';
$_lang['setting_controlerrorlog.control_frontend'] = 'Контролировать на сайте';
$_lang['setting_controlerrorlog.control_frontend_desc'] = 'Добавляет панель журнала ошибок на сайте для пользователей, авторизованных в менеджере (mgr) и текущем контексте, с правом error_log_view. Не влияет на email-уведомления из cron-скрипта.';
$_lang['setting_controlerrorlog.admin_email'] = 'Email для уведомления';
$_lang['setting_controlerrorlog.admin_email_desc'] = 'Адрес для уведомлений, которые отправляет cron-скрипт core/components/controlerrorlog/cron/checkerrorlog.php при изменении журнала ошибок.';
$_lang['setting_controlerrorlog.allow_copy_deletion'] = 'Удалять копии';
$_lang['setting_controlerrorlog.allow_copy_deletion_desc'] = 'Режим работы с копиями журнала - удалять или очищать.';
$_lang['setting_controlerrorlog.tpl'] = 'Шаблон';
$_lang['setting_controlerrorlog.tpl_desc'] = 'Smarty шаблон для вывода сообщений из лога ошибок.';
$_lang['setting_controlerrorlog.format_output'] = 'Форматировать вывод';
$_lang['setting_controlerrorlog.format_output_desc'] = 'Выводит сообщения из журнала ошибок в форматированном виде.';
$_lang['setting_controlerrorlog.cache_table'] = 'Кэшировать отрендеренный лог';
$_lang['setting_controlerrorlog.cache_table_desc'] = 'Кэшировать отрендеренный журнал ошибок и использовать кэш, пока файл лога и входные данные рендера не изменились.';
$_lang['setting_controlerrorlog.css_file'] = 'Css файл';
$_lang['setting_controlerrorlog.css_file_desc'] = 'URL файла стилей для фронтэнда.';
$_lang['setting_controlerrorlog.js_file'] = 'Js файл';
$_lang['setting_controlerrorlog.js_file_desc'] = 'URL файла скриптов для фронтэнда.';
$_lang['setting_controlerrorlog.enable'] = 'Включить';
$_lang['setting_controlerrorlog.enable_desc'] = 'Включает компонент в админке. На работу cron-скрипта не влияет.';