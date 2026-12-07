<?php
include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Grab and output the error log
 */
class controlErrorLogGetProcessor extends controlErrorLogProcessor
{
    /** Bumped when the parsed message shape changes. */
    const MESSAGE_VERSION = 2;

    /** @var string $file */
    protected $file;
    /** @var int|float $size */
    protected $size;
    /** @var int $count */
    protected $count = 0;
    /** @var bool */
    protected $defExists = false;
    /** @var bool */
    protected $fromCache = false;
    /** @var string */
    protected $compileDir;
    /** @var string|null */
    protected $fileHash;
    /** @var array $messages Parsed log messages for the current request. */
    protected $messages = [];
    /** @var bool $messagesCached Whether the cache entry contains parsed messages. */
    protected $messagesCached = false;

    public function checkPermissions()
    {
        return $this->permissionFor('error_log_view');
    }

    public function process()
    {
        $this->modx->lexicon->load('controlerrorlog:default');
        $this->compileDir = MODX_CORE_PATH . 'cache/mgr/controlerrorlog/';

        $includeContent = $this->getProperty('includeContent', true);
        $includeMessages = filter_var($this->getProperty('includeMessages', false), FILTER_VALIDATE_BOOLEAN);
        $this->file = $this->resolveRequestedLog();
        if ($includeContent && $this->file !== '' && file_exists($this->file) && !is_readable($this->file)) {
            return $this->failure($this->modx->lexicon('errorlog_file_not_readable'), [
                'name' => basename($this->file),
            ]);
        }
        $content = '';
        $size = '0Kb';
        $empty = true;
        $tooLarge = false;
        $lastLines = (int)$this->modx->getOption('controlerrorlog.last_lines', null, 15);
        $formatOutput = $this->getFormatOutput();

        // A config-only request (the manager/web bootstrap) needs metadata only:
        // skip reading, parsing, rendering and cache writes in that case.
        if (file_exists($this->file)) {
            $size = $this->getSize(true);
            if ($this->size >= 1048576) {
                $tooLarge = true;
                if ($includeContent && $lastLines > 0) {
                    $content = $this->getLastLines($lastLines);
                }
            } elseif ($includeContent) {
                if (!$formatOutput && $includeMessages) {
                    $lines = $this->readLogLines($this->file);
                    $content = implode('', $lines);
                    $this->messages = $this->parseMessageLines($lines);
                } else {
                    $content = $formatOutput
                        ? $this->getContent($this->file, $includeMessages)
                        : $this->getRawContent($this->file);
                }
                if ($includeMessages && $formatOutput && $this->fromCache && !$this->messagesCached) {
                    // Cache entries written before messages were cached still
                    // have to satisfy an explicit structured-data request.
                    $this->messages = $this->parseMessages($this->file);
                    $this->storeCache($content, $this->messages);
                }
            }
            if ($this->getSize() > 0) {
                $empty = false;
            }

        }
        $connector_url = $this->modx->getOption('controlerrorlog_assets_url', null, $this->modx->getOption('assets_url') . 'components/controlerrorlog/') . 'connector.php';
        $response = [
            'name' => basename($this->file),
            'log_filename' => basename($this->getLogFilename()),
            'log_file' => $this->getLogFilename(),
            'tooLarge' => $tooLarge,
            'size' => $size,
            'empty' => $empty,
            'last' => $lastLines,
            'auto_refresh' => (bool)$this->modx->getOption('controlerrorlog.auto_refresh', null, true),
            'refresh_freq' => $this->modx->getOption('controlerrorlog.refresh_freq', null, 60) * 1000,
            'connector_url' => $connector_url,
            'log' => $includeContent ? $content : '',
            'allow_copy_deletion' => (bool)$this->modx->getOption('controlerrorlog.allow_copy_deletion', null, true),
            'messages_count' => $this->count ?: 0,
            'format_output' => (bool)$formatOutput,
            'collapsed' => false,
            'from_cache' => $this->fromCache,
            'tpl' => $this->getEmptyTpl(),
            'version_class' => (int)$this->modx->getOption('settings_version') === 3 ? 'modx3' : 'modx2',
        ];
        if ($includeContent && $includeMessages && !$tooLarge) {
            $response['messages'] = $this->messages;
        }

        return $this->success('', $response);
    }

    /**
     * @param string $file
     * @return string
     */
    protected function getRawContent($file)
    {
        if ($file === '' || !file_exists($file)) {
            return '';
        }
        $content = @file_get_contents($file);

        return $content === false ? '' : $content;
    }

    /**
     * @param string $file
     * @param bool $includeMessages
     * @return string
     */
    protected function getContent($file, $includeMessages = false)
    {
        if ($content = $this->getFromCache()) {
            return $content;
        }
        $messages = $this->parseMessages($file);
        $this->messages = $messages;
        $content = $this->render($messages);
        $this->storeCache($content, $includeMessages ? $messages : null);

        return $content;
    }

    /**
     * Parse the log once for both the rendered output and structured responses.
     *
     * @param string $file
     * @return array
     */
    protected function parseMessages($file)
    {
        return $this->parseMessageLines($this->readLogLines($file));
    }

    /**
     * @param string $file
     * @return array
     */
    protected function readLogLines($file)
    {
        $lines = [];
        foreach ($this->readFile($file) as $line) {
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * @param array $lines
     * @return array
     */
    protected function parseMessageLines(array $lines)
    {
        $messages = [];
        foreach ($lines as $line) {
            if (preg_match('/^\[(\d{4}-\d{2}-\d{2})\s(\d{2}:\d{2}:\d{2})\]\s+(.+)/s', $line, $match)) {
                if (isset($logMessage) && is_object($logMessage)) {
                    $this->parseLogMessage($logMessage);
                    $messages[] = $logMessage;
                }
                $logMessage = new stdClass;
                $logMessage->date = $match[1];
                $logMessage->time = $match[2];
                $logMessage->_content = $match[3];
            } elseif (isset($logMessage) && is_object($logMessage)) {
                $logMessage->_content .= $line;
            }
        }
        if (isset($logMessage)) {
            // The last message
            $this->parseLogMessage($logMessage);
            $this->count = count($messages) + 1;
            $messages[] = $logMessage;
        }

        return $messages;
    }

    /**
     * @return string
     */
    protected function getFromCache()
    {
        if (!$this->canUseCache()) {
            return '';
        }
        $data = $this->modx->getCacheManager()->get(self::CACHE_KEY);
        if (!is_array($data) || !isset($data['signature']) || $data['signature'] !== $this->getCacheSignature()) {
            return '';
        }
        $this->fromCache = true;
        $this->count = isset($data['count']) ? (int)$data['count'] : 0;
        $this->messagesCached = array_key_exists('messages', $data) && is_array($data['messages']);
        $this->messages = $this->messagesCached ? $data['messages'] : [];

        return isset($data['content']) ? $data['content'] : '';
    }

    /**
     * @return string
     */
    protected function getTemplateName()
    {
        return $this->modx->getOption('controlerrorlog.tpl', null, 'error_table.tpl', true);
    }

    /**
     * @param string $tpl
     * @return string
     */
    protected function getTemplatePath($tpl)
    {
        return dirname(dirname(__DIR__)) . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $tpl;
    }

    /**
     * @return bool
     */
    protected function getFormatOutput()
    {
        return (bool)$this->modx->getOption('controlerrorlog.format_output', null, true);
    }

    /**
     * @return string
     */
    protected function getDateFormat()
    {
        return $this->modx->getOption('date_format', null, '%d.%m.%Y', true);
    }

    /**
     * @return bool
     */
    protected function canUseCache()
    {
        return $this->isCacheEnabled() && file_exists($this->file);
    }

    /**
     * @return array
     */
    protected function getLexiconStrings()
    {
        return [
            'date' => $this->modx->lexicon('errorlog_date'),
            'time' => $this->modx->lexicon('errorlog_time'),
            'type' => $this->modx->lexicon('errorlog_type'),
            'def' => $this->modx->lexicon('errorlog_def'),
            'file' => $this->modx->lexicon('errorlog_file'),
            'line' => $this->modx->lexicon('errorlog_line'),
        ];
    }

    /**
     * @return string
     */
    protected function getFileHash()
    {
        if ($this->fileHash === null) {
            if ($this->file === '') {
                $this->fileHash = '';
            } else {
                $hash = @md5_file($this->file);
                $this->fileHash = $hash === false ? '' : $hash;
            }
        }

        return $this->fileHash;
    }

    /**
     * All inputs that affect the rendered HTML.
     *
     * @return array
     */
    protected function getRenderInputs()
    {
        $tpl = $this->getTemplateName();
        $templatePath = $this->getTemplatePath($tpl);

        return [
            'file' => $this->getFileHash(),
            'tpl' => $tpl,
            'template_path' => $templatePath,
            'template' => file_exists($templatePath) ? md5_file($templatePath) : '',
            'date_format' => $this->getDateFormat(),
            'lexicon' => $this->getLexiconStrings(),
            'format_output' => $this->getFormatOutput(),
            'message_version' => self::MESSAGE_VERSION,
        ];
    }

    /**
     * @return string
     */
    protected function getCacheSignature()
    {
        return md5(serialize($this->getRenderInputs()));
    }

    /**
     * @param string $content
     * @param array|null $messages Null omits the field from the cache payload.
     */
    protected function storeCache($content, $messages = null)
    {
        if (!$this->canUseCache()) {
            return;
        }
        $payload = [
            'signature' => $this->getCacheSignature(),
            'count' => $this->count,
            'content' => $content,
        ];
        if ($messages !== null) {
            $payload['messages'] = $messages;
        }
        $this->modx->getCacheManager()->set(self::CACHE_KEY, $payload);
    }

    /**
     * @param array $data
     * @return string
     * @throws \SmartyException
     */
    protected function render(array $data)
    {
        $inputs = $this->getRenderInputs();
        $smarty = class_exists(Smarty::class) ? new Smarty : $this->modx->getService('smarty', 'smarty.modSmarty');
        $compileDir = $smarty->getCompileDir();
        $smarty->setCompileDir($this->compileDir);
        $content = '';

        if (file_exists($inputs['template_path'])) {
            $smarty->assign('messages', $data);
            $smarty->assign('defExists', $this->defExists);
            $smarty->assign('lexicon', $inputs['lexicon']);
            $smarty->assign('dateFormat', $inputs['date_format']);
            $smarty->assign('fromCache', $this->fromCache);

            $content = $smarty->fetch($inputs['template_path']);
        }

        $smarty->setCompileDir($compileDir);

        return $content ?: '';
    }

    private function parseLogMessage($logMessage)
    {
        // xPDO writes (LEVEL[ in DEF][ @ FILE][ : LINE]) MESSAGE, where each
        // component is optional and the message may be empty. Strip the line
        // ending first so an empty message stays empty.
        $content = rtrim($logMessage->_content, "\r\n");
        if (preg_match('/^\(([A-Z]+)(?: in (.+?))?(?: @ (.+?))?(?: : (\d+))?\)(?:\s(.*))?$/s', $content, $match)) {
            $logMessage->type = $match[1];
            $logMessage->def = isset($match[2]) ? $match[2] : '';
            $logMessage->file = isset($match[3]) ? $match[3] : '';
            $logMessage->line = isset($match[4]) ? $match[4] : '';
            $logMessage->message = isset($match[5]) ? $match[5] : '';
            // Lazy def can stop too early when def itself contains " @ ".
            if ($logMessage->def !== '' && strpos($logMessage->file, ' @ ') !== false) {
                $pos = strrpos($logMessage->file, ' @ ');
                $logMessage->def .= ' @ ' . substr($logMessage->file, 0, $pos);
                $logMessage->file = substr($logMessage->file, $pos + 3);
            }
            if ($logMessage->def !== '') {
                $this->defExists = true;
            }
        } elseif (preg_match('/^\(([A-Z]+)\)\s?(.*)$/s', $content, $match)) {
            $logMessage->type = $match[1];
            $logMessage->def = '';
            $logMessage->file = '';
            $logMessage->line = '';
            $logMessage->message = $match[2];
        } else {
            $logMessage->type = '';
            $logMessage->message = $content;
        }
        unset($logMessage->_content);
    }

    protected function readFile($path)
    {
        if ($path === '') {
            return;
        }
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            return;
        }

        while (!feof($handle)) {
            $line = fgets($handle);
            if ($line === false) {
                break;
            }
            yield $line;
        }

        fclose($handle);
    }

    protected function getLastLines($lastLines)
    {
        $data = [];
        if ($this->file) {
            $handle = @fopen($this->file, 'rb');
            if (!is_resource($handle)) {
                return '';
            }
            $pos = $this->size - 2048;
            fseek($handle, $pos);
            while (($line = fgets($handle)) !== false) {
                $data[] = $line;
            }
            $data = array_slice($data, -$lastLines);

            fclose($handle);
        }
        return implode('', $data);
    }

    protected function getSize($convert = false)
    {
        $raw = isset($this->size)
            ? $this->size
            : (($this->file === '') ? false : @filesize($this->file));
        $this->size = ($raw === false) ? 0 : $raw;
        $size = $this->size;
        if ($convert) {
            if ($this->size >= 1048576) {
                $size = round($this->size / 1024 / 1024, 2) . 'Mb';
            } else {
                $size = round($this->size / 1024, 2) . 'Kb';
            }
        }
        return $size;
    }

    protected function getEmptyTpl()
    {
        $lexicon = array_map(function ($value) {
            return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        }, $this->getLexiconStrings());

        return '<table class="error-log-table">
    <thead>
    <tr>
        <th><i class="celicon celicon-minus-square toggle" id="toggle-total" onclick="controlErrorLog.toggleAll(this)"></i></th>
        <th class="date">' . $lexicon['date'] . '</th>
        <th class="time">' . $lexicon['time'] . '</th>
        <th class="type">' . $lexicon['type'] . '</th>
        <th>' . $lexicon['file'] . '</th>
        <th>' . $lexicon['line'] . '</th>
    </tr>
    </thead>
    <tbody>
    </tbody>
</table>';
    }
}

return 'controlErrorLogGetProcessor';