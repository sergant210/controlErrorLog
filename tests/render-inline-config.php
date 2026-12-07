<?php

/**
 * Render the plugin's inline scripts with stubbed MODX objects.
 *
 * Consumed by tests/controlerrorlog-global-test.js so the JS test can assert
 * behaviour instead of matching the plugin source with regular expressions.
 * Each event is rendered in its own process via CEL_EVENT.
 */

ini_set('display_errors', 'stderr');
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
    public $authChecks = [];

    public function isAuthenticated($context)
    {
        $this->authChecks[] = $context;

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
    public $permissionChecks = [];
    public $processorCalls = [];
    public $chunkName = '';
    protected $badUtf8;

    public function __construct($eventName, $badUtf8)
    {
        $this->event = new celHarnessEvent($eventName);
        $this->controller = new celHarnessController();
        $this->user = new celHarnessUser();
        $this->context = new celHarnessContext();
        $this->lexicon = new celHarnessLexicon();
        $this->badUtf8 = $badUtf8;
    }

    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        $optionsMap = [
            'assets_path' => dirname(__DIR__) . '/assets/',
            'assets_url' => '/assets/',
            'core_path' => dirname(__DIR__) . '/core/',
            'controlerrorlog.enable' => true,
            'controlerrorlog.control_frontend' => true,
        ];
        if (array_key_exists($key, $optionsMap)) {
            return $optionsMap[$key];
        }

        return $default;
    }

    public function hasPermission($permission)
    {
        $this->permissionChecks[] = $permission;

        return true;
    }

    public function runProcessor($action, array $properties = [], array $options = [])
    {
        $this->processorCalls[] = ['action' => $action, 'properties' => $properties];
        $payload = $this->badUtf8 ? "\xB1\x31" : '</script><script>window.__celXss = 1 & \'" </script>';
        if ($action === 'mgr/get') {
            return new celHarnessResponse([
                'name' => $payload,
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
            'log' => $payload,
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
        $this->chunkName = $name;
        $path = dirname(__DIR__) . '/core/components/controlerrorlog/elements/chunks/chunk.errorlogpanel.tpl';

        return $name === 'errorLogPanel.tpl' ? file_get_contents($path) : '';
    }
}

function celRenderPluginEvent($eventName, $badUtf8)
{
    $modx = new celHarnessModx($eventName, $badUtf8);
    include dirname(__DIR__) . '/core/components/controlerrorlog/elements/plugins/plugin.controlerrorlog.php';

    return $modx;
}

function celEncodeList(array $items)
{
    return array_map('base64_encode', $items);
}

function celLoadLexicon($language)
{
    $_lang = [];
    include dirname(__DIR__) . '/core/components/controlerrorlog/lexicon/' . $language . '/default.inc.php';

    return [
        'title' => isset($_lang['cel_copy_prompt_title']) ? $_lang['cel_copy_prompt_title'] : '',
        'text' => isset($_lang['cel_copy_prompt_text']) ? $_lang['cel_copy_prompt_text'] : '',
    ];
}

$badUtf8 = getenv('CEL_BAD_UTF8') === '1';
$event = getenv('CEL_EVENT');
$manager = $event === 'web' ? null : celRenderPluginEvent('OnManagerPageBeforeRender', $badUtf8);
$web = $event === 'manager' ? null : celRenderPluginEvent('OnBeforeRegisterClientScripts', $badUtf8);

echo json_encode([
    'manager' => $manager ? [
        'html' => celEncodeList($manager->controller->html),
        'js' => $manager->controller->js,
        'css' => $manager->controller->css,
        'permissionChecks' => $manager->permissionChecks,
        'processorCalls' => $manager->processorCalls,
    ] : ['html' => [], 'js' => [], 'css' => [], 'permissionChecks' => [], 'processorCalls' => []],
    'web' => $web ? [
        'startup' => celEncodeList($web->startup),
        'blocks' => celEncodeList($web->blocks),
        'scripts' => $web->scripts,
        'css' => $web->css,
        'chunkName' => $web->chunkName,
        'permissionChecks' => $web->permissionChecks,
        'processorCalls' => $web->processorCalls,
        'authChecks' => $web->user->authChecks,
    ] : [
        'startup' => [], 'blocks' => [], 'scripts' => [], 'css' => [],
        'chunkName' => '', 'permissionChecks' => [], 'processorCalls' => [], 'authChecks' => [],
    ],
    'token' => $_SESSION['controlerrorlog']['token'],
    'malicious' => '</script><script>window.__celXss = 1 & \'" </script>',
    'lexicon' => [
        'en' => celLoadLexicon('en'),
        'ru' => celLoadLexicon('ru'),
        'nl' => celLoadLexicon('nl'),
    ],
]);
