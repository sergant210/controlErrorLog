<?php
/** @var modX $modx */
$corePath = $modx->getOption('controlerrorlog_core_path', null, $modx->getOption('core_path') . 'components/controlerrorlog/');
require_once $corePath . 'permissionpolicy.php';
require_once $corePath . 'token.php';
$celPolicy = new controlErrorLogPermissionPolicy($modx);

switch ($modx->event->name) {
    case 'OnManagerPageBeforeRender':
        if ($modx->getOption('controlerrorlog.enable', null, true) && $celPolicy->canView($modx)) {
            $modx->controller->addLexiconTopic('controlerrorlog:default');
            $assetsUrl = $modx->getOption('controlerrorlog_assets_url', null, $modx->getOption('assets_url') . 'components/controlerrorlog/') ;
            if (!isset($_SESSION['controlerrorlog']['token'])) {
                $_SESSION['controlerrorlog']['token'] = celCreateSessionToken();
            }
            $modx->controller->addCss($assetsUrl . 'css/mgr/main.css');
            $jsFile = $assetsUrl . 'js/mgr/cel.default.js';
            $jsPath = $modx->getOption('assets_path') . 'components/controlerrorlog/js/mgr/cel.default.js';
            if (file_exists($jsPath)) {
                $jsFile .= '?v=' . filemtime($jsPath);
            }
            $modx->controller->addJavascript($jsFile);


            $path = $modx->getOption('controlerrorlog_core_path', null, $modx->getOption('core_path') . 'components/controlerrorlog/') . 'processors/';
            $response = $modx->runProcessor('mgr/get', ['includeContent' => false], ['processors_path' => $path]);
            $resObj = $response->getObject();
            $resObj['token'] = $_SESSION['controlerrorlog']['token'];
            $resObj['api_url'] = $assetsUrl . 'api.php';
            $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
            $configJson = json_encode($resObj, $jsonFlags);
            $configJson = $configJson === false ? '{}' : $configJson;
            $_html = "<script>window.controlErrorLog = window.controlErrorLog || {}; window.controlErrorLog.config = " . $configJson . ";</script>";
            $modx->controller->addHtml($_html);
        }
        break;
    case 'OnBeforeRegisterClientScripts':
        $isAuth = $modx->user->isAuthenticated('mgr') && $modx->user->isAuthenticated($modx->context->key);
        if ($isAuth && $modx->getOption('controlerrorlog.control_frontend', null, false) && $celPolicy->canView($modx)) {
            $modx->lexicon->load('controlerrorlog:default');
            $modx->regClientHTMLBlock($modx->getChunk('errorLogPanel.tpl'));

            $assetsUrl = $modx->getOption('controlerrorlog_assets_url', null, $modx->getOption('assets_url') . 'components/controlerrorlog/') ;
            if ($css = $modx->getOption('controlerrorlog.css_file', null, $assetsUrl . 'css/web/default.css')) {
                $modx->regClientCSS($css);
            }
            if ($js = $modx->getOption('controlerrorlog.js_file', null, $assetsUrl . 'js/web/default.js')) {
                $modx->regClientScript($js);
            }

            if (!isset($_SESSION['controlerrorlog']['token'])) {
                $_SESSION['controlerrorlog']['token'] = celCreateSessionToken();
            }
            $path = $modx->getOption('controlerrorlog_core_path', null, $modx->getOption('core_path') . 'components/controlerrorlog/') . 'processors/';
            $response = $modx->runProcessor('web/get', ['includeContent' => false, 'token' => @$_SESSION['controlerrorlog']['token']], ['processors_path' => $path]);
            $rObject = $response->getObject();
            $connectorUrl = $assetsUrl . 'api.php';
            $inlineConfig = [
                'token' => $_SESSION['controlerrorlog']['token'],
                'config' => $rObject['config'],
                'collapsed' => false,
                'connectorUrl' => $connectorUrl,
                'tooLarge' => (bool)$rObject['tooLarge'],
                'size' => $rObject['size'],
                'empty' => (bool)$rObject['empty'],
                'log' => $rObject['log'],
                'messages_count' => $rObject['messages_count'],
            ];
            $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
            $inlineJson = json_encode($inlineConfig, $jsonFlags);
            $inlineJson = $inlineJson === false ? '{}' : $inlineJson;
            $_html = "<script>\r\n\twindow.controlErrorLog = window.controlErrorLog || {};\r\n\tObject.assign(window.controlErrorLog, " . $inlineJson . ");\r\n</script>";
            $modx->regClientStartupHTMLBlock($_html);
        }
        break;
}