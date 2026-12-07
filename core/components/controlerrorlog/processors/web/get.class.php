<?php

include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Grab and output the error log
 */
class controlErrorLogWebGetProcessor extends controlErrorLogProcessor
{
    public function checkPermissions()
    {
        return $this->checkToken() && $this->canView();
    }

    public function process()
    {
        $path = dirname(__DIR__) . '/';
        $properties = [];
        foreach (['includeContent', 'token', 'file'] as $key) {
            $value = $this->getProperty($key);
            if ($value !== null) {
                $properties[$key] = $value;
            }
        }
        /** @var modProcessorResponse $response */
        $response = $this->modx->runProcessor('mgr/get', $properties, ['processors_path' => $path]);
        if ($response->isError()) {
            return $response->response;
        }
        $source = isset($response->response['object']) && is_array($response->response['object'])
            ? $response->response['object']
            : [];
        $object = [];
        foreach (['tooLarge', 'size', 'empty', 'log', 'messages_count'] as $key) {
            $object[$key] = array_key_exists($key, $source) ? $source[$key] : null;
        }
        $object['config'] = [
            'format_output' => array_key_exists('format_output', $source) ? $source['format_output'] : null,
            'last' => array_key_exists('last', $source) ? $source['last'] : null,
            'from_cache' => array_key_exists('from_cache', $source) ? $source['from_cache'] : null,
            'tpl' => array_key_exists('tpl', $source) ? $source['tpl'] : null,
        ];
        $response->response['object'] = $object;
        if (!empty($object['tooLarge'])) {
            $response->response['message'] = $this->modx->lexicon('errorlog_web_too_large');
            $response->response['message'] .= $this->modx->lexicon('errorlog_web_last_lines', ['last' => $object['config']['last']]);
        }

        return $response->response;
    }
}

return 'controlErrorLogWebGetProcessor';