<?php

/**
 * Render the plugin's inline scripts with stubbed MODX objects.
 *
 * Consumed by tests/controlerrorlog-global-test.js so the JS test can assert
 * behaviour instead of matching the plugin source with regular expressions.
 * This script is intentionally run in its own PHP process.
 */

define('MODX_HTTP_HOST', 'example.test');
$_SESSION = ['controlerrorlog' => ['token' => 'test-token']];

class celHarnessEvent
{
    public $name;

    public function __construct($name)
    {
        $this->name = $name;
    }
}

class celHarnessController
{
    public $html = [];
    public $js = [];
    public $css = [];

    public function addLexiconTopic($topic)
    {
    }

    public function addCss($url)
    {
        $this->css[] = $url;
    }

    public function addJavascript($url)
    {
        $this->js[] = $url;
    }

    public function addHtml($html)
    {
        $this->html[] = $html;
    }
}

class celHarnessResponse
{
    private $object;

    public function __construct(array $object)
    {
        $this->object = $object;
    }

    public function getObject()
    {
        return $this->object;
    }
}

class celHarnessUser
{
    public function isAuthenticated($context)
    {
        return true;
    }
}

class celHarnessContext
{
    public $key = 'web';
}

class celHarnessLexicon
{
    public function load($topic)
    {
        return true;
    }
}

class celHarnessModx
{
    public $event;
    public $controller;
    public $user;
    public $context;
    public $lexicon;
    public $startup = [];
    public $blocks = [];
    public $scripts = [];
    public $css = [];

    public function __construct($eventName)
    {
        $this->event = new celHarnessEvent($eventName);
        $this->controller = new celHarnessController();
        $this->user = new celHarnessUser();
        $this->context = new celHarnessContext();
        $this->lexicon = new celHarnessLexicon();
    }

    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        $optionsMap = [
            'assets_path' => dirname(__DIR__) . '/assets/',
            'assets_url' => '/assets/',
            'core_path' => dirname(__DIR__) . '/core/',
        ];
        if (array_key_exists($key, $optionsMap)) {
            return $optionsMap[$key];
        }

        return $default;
    }

    public function hasPermission($permission)
    {
        return true;
    }

    public function runProcessor($action, array $properties = [], array $options = [])
    {
        $malicious = '</script><script>window.__celXss = 1</script>';
        if ($action === 'mgr/get') {
            return new celHarnessResponse([
                'name' => $malicious,
                'connector_url' => '/assets/components/controlerrorlog/connector.php',
                'log_filename' => 'error.log',
                'log_file' => '/logs/error.log',
                'allow_copy_deletion' => true,
                'format_output' => true,
                'auto_refresh' => false,
                'refresh_freq' => 60,
                'tpl' => 'error_table.tpl',
                'version_class' => 'modx3',
                'empty' => false,
                'tooLarge' => false,
                'size' => '1Kb',
                'last' => 15,
                'from_cache' => false,
                'messages_count' => 2,
                'collapsed' => false,
            ]);
        }

        return new celHarnessResponse([
            'config' => ['format_output' => true, 'last' => 15, 'from_cache' => false, 'tpl' => 'error_table.tpl'],
            'tooLarge' => false,
            'empty' => false,
            'log' => $malicious,
            'messages_count' => 2,
            'size' => '1Kb',
        ]);
    }

    public function regClientHTMLBlock($html)
    {
        $this->blocks[] = $html;
    }

    public function regClientCSS($url)
    {
        $this->css[] = $url;
    }

    public function regClientScript($url)
    {
        $this->scripts[] = $url;
    }

    public function regClientStartupHTMLBlock($html)
    {
        $this->startup[] = $html;
    }

    public function getChunk($name)
    {
        return '<div id="side-panel-wrapper"></div>';
    }
}

function celRenderPluginEvent($eventName)
{
    $modx = new celHarnessModx($eventName);
    include dirname(__DIR__) . '/core/components/controlerrorlog/elements/plugins/plugin.controlerrorlog.php';

    return $modx;
}

$manager = celRenderPluginEvent('OnManagerPageBeforeRender');
$web = celRenderPluginEvent('OnBeforeRegisterClientScripts');

echo json_encode([
    'manager' => [
        'html' => $manager->controller->html,
        'js' => $manager->controller->js,
        'css' => $manager->controller->css,
    ],
    'web' => [
        'startup' => $web->startup,
        'scripts' => $web->scripts,
        'css' => $web->css,
    ],
    'token' => $_SESSION['controlerrorlog']['token'],
    'malicious' => '</script><script>window.__celXss = 1</script>',
]);
