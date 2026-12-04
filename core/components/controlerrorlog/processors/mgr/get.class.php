<?php
include_once dirname(__DIR__) . '/controlerrorlog.php';

/**
 * Grab and output the error log
 */
class controlErrorLogGetProcessor extends controlErrorLogProcessor
{
    /** @var string $file */
    protected $file;
    /** @var int $size */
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

    public function checkPermissions()
    {
        return $this->modx->hasPermission('error_log_view');
    }

    public function process()
    {
        $this->modx->lexicon->load('controlerrorlog:default');
        $this->compileDir = MODX_CORE_PATH . 'cache/mgr/controlerrorlog/';

        $includeContent = $this->getProperty('includeContent', true);
        $this->file = $this->getRequestedLogFile($this->getProperty('file', $this->getLogFilename()));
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
                $content = $formatOutput
                    ? $this->getContent($this->file)
                    : $this->getRawContent($this->file);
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

        return $this->success('', $response);
    }

    /**
     * @param string $file
     * @return string
     */
    protected function getRawContent($file)
    {
        return file_get_contents($file);
    }

    /**
     * @param string $file
     * @return string
     */
    protected function getContent($file)
    {
        if ($content = $this->getFromCache()) {
            return $content;
        }
        $generator = $this->readFile($file);

        $messages = [];
        foreach ($generator as $line) {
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

        $content = $this->render($messages);
        $this->storeCache($content);

        return $content;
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
            $this->fileHash = md5_file($this->file);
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
     */
    protected function storeCache($content)
    {
        if (!$this->canUseCache()) {
            return;
        }
        $this->modx->getCacheManager()->set(self::CACHE_KEY, [
            'signature' => $this->getCacheSignature(),
            'count' => $this->count,
            'content' => $content,
        ]);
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
        if (preg_match('/^\(([A-Z]+)\)\s*(.*)/s', $logMessage->_content, $match)) {
            $logMessage->type = $match[1];
            $logMessage->message = $match[2];
        } elseif (preg_match('/\(([A-Z]+) (in (.+) )?@ (.*) : (\d+)\)\s+(.+)/s', $logMessage->_content, $match)) {
            $logMessage->type = $match[1];
            $logMessage->def = $match[3];
            $logMessage->file = $match[4];
            $logMessage->line = $match[5];
            $logMessage->message = $match[6];
            if (!empty($match[3])) {
                $this->defExists = true;
            }
        }
        unset($logMessage->_content);
    }

    protected function readFile($path) {
        $handle = fopen($path, "rb");

        while(!feof($handle)) {
            yield fgets($handle);
        }

        fclose($handle);
    }

    protected function getLastLines($lastLines)
    {
        $data = [];
        if ($this->file) {
            $handle = fopen($this->file, 'rb');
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
        $this->size = $size = isset($this->size) ? $this->size : @filesize($this->file);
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
        return '<table class="error-log-table">
    <thead>
    <tr>
        <th><i class="celicon celicon-minus-square toggle" id="toggle-total" onclick="controlErrorLog.toggleAll(this)"></i></th>
        <th class="date">Дата</th>
        <th class="time">Время</th>
        <th class="type">Тип</th>
        <th>Файл</th>
        <th>Строка</th>
    </tr>
    </thead>
    <tbody>
    </tbody>
</table>';
    }
}

return 'controlErrorLogGetProcessor';