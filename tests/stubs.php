<?php

/**
 * Shared MODX stubs for the standalone PHP tests.
 *
 * Each test runs in its own process (see tests/README.md); this file only
 * removes the duplicated class declarations, not the process isolation.
 */

if (!defined('MODX_CORE_PATH')) {
    define('MODX_CORE_PATH', '/site/core/');
}

/**
 * Shared assertion closure factory for the standalone tests.
 *
 * @param int $failures
 * @return callable
 */
function celTestMakeChecker(&$failures)
{
    $failures = 0;

    return function ($expected, $actual, $label) use (&$failures) {
        if ($expected !== $actual) {
            $failures++;
            echo "not ok - {$label}\n";
            echo '  expected: ' . var_export($expected, true) . "\n";
            echo '  actual:   ' . var_export($actual, true) . "\n";
        } else {
            echo "ok - {$label}\n";
        }
    };
}

class xPDO
{
    const OPT_CACHE_PATH = 'cache_path';
}

class xPDOCacheManager
{
    const LOG_DIR = 'logs/';
}

class celTestCacheManager
{
    public $data = [];
    public $calls = ['writeFile' => 0, 'delete' => 0, 'set' => 0, 'get' => 0];

    public function writeFile($file, $content)
    {
        $this->calls['writeFile']++;

        return file_put_contents($file, $content) !== false;
    }

    public function delete($key)
    {
        $this->calls['delete']++;
        unset($this->data[$key]);

        return true;
    }

    public function set($key, $value, $ttl = 0)
    {
        $this->calls['set']++;
        $this->data[$key] = $value;

        return true;
    }

    public function get($key)
    {
        $this->calls['get']++;

        return isset($this->data[$key]) ? $this->data[$key] : null;
    }
}

class celTestNoWriteCacheManager extends celTestCacheManager
{
    public function writeFile($file, $content)
    {
        $this->calls['writeFile']++;

        return true;
    }
}

class celTestLexicon
{
    public $language = 'en';

    public function load($topic)
    {
        return true;
    }

    public function translate($key)
    {
        return $this->language . ':' . $key;
    }
}

class celTestOptions implements ArrayAccess
{
    private $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return isset($this->data[$offset]);
    }

    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return isset($this->data[$offset]) ? $this->data[$offset] : null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        $this->data[$offset] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        unset($this->data[$offset]);
    }
}

class celTestProcessorResponse
{
    public $response;

    public function __construct(array $response)
    {
        $this->response = $response;
    }
}

class modX
{
    protected $config;
    /** @var celTestLexicon */
    public $lexicon;
    /** @var celTestCacheManager */
    public $cacheManager;
    protected $logTarget;
    /** @var array Empty means all permissions are granted. */
    public $permissions = [];
    public $processorCalls = [];

    public function __construct(array $config = [], $logTarget = null, $cacheManager = null)
    {
        $this->config = $config;
        $this->logTarget = $logTarget;
        $this->cacheManager = $cacheManager ?: new celTestCacheManager();
        $this->lexicon = new celTestLexicon();
    }

    /** Mirrors xPDO::getOption() semantics, including $skipEmpty. */
    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        $option = null;
        if (is_string($key) && !empty($key)) {
            $found = false;
            if (isset($options[$key])) {
                $found = true;
                $option = $options[$key];
            }
            if ((!$found || ($skipEmpty && $option === '')) && isset($this->config[$key])) {
                $found = true;
                $option = $this->config[$key];
            }
            if (!$found || ($skipEmpty && $option === '')) {
                $option = $default;
            }
        }

        return $option;
    }

    public function getLogTarget()
    {
        return $this->logTarget;
    }

    public function hasPermission($permission)
    {
        return empty($this->permissions) || !empty($this->permissions[$permission]);
    }

    public function getCacheManager()
    {
        return $this->cacheManager;
    }

    public function lexicon($key, array $params = [])
    {
        return $this->lexicon->translate($key);
    }

    public function runProcessor($action, array $properties = [], array $options = [])
    {
        $this->processorCalls[] = ['action' => $action, 'properties' => $properties, 'options' => $options];

        return new celTestProcessorResponse(['object' => [
            'tooLarge' => false,
            'size' => '0Kb',
            'empty' => true,
            'log' => '',
            'messages_count' => 0,
            'format_output' => true,
            'last' => 15,
            'from_cache' => false,
            'tpl' => '<table></table>',
        ]]);
    }
}

class modProcessor
{
    /** @var modX */
    protected $modx;
    protected $properties = [];

    public function __construct($modx, array $properties = [])
    {
        $this->modx = $modx;
        $this->properties = $properties;
    }

    public function getProperty($key, $default = null)
    {
        return array_key_exists($key, $this->properties) ? $this->properties[$key] : $default;
    }

    public function setProperty($key, $value)
    {
        $this->properties[$key] = $value;
    }

    public function getProperties()
    {
        return $this->properties;
    }

    public function outputArray($array, $total = 0)
    {
        return ['success' => true, 'object' => $array, 'total' => $total];
    }

    public function success($message = '', $object = [])
    {
        return ['success' => true, 'message' => $message, 'object' => $object];
    }

    public function failure($message = '', $object = [])
    {
        return ['success' => false, 'message' => $message, 'object' => $object];
    }
}
