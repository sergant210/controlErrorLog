<?php

if (!function_exists('celNormalizeRelativeLogName')) {
    /**
     * Normalize a relative log name: one separator, no empty or "." segments,
     * ".." resolved against the previous segment.
     *
     * @param mixed $value
     * @return string
     */
    function celNormalizeRelativeLogName($value)
    {
        if (!is_scalar($value)) {
            return '';
        }
        $segments = [];
        foreach (explode('/', str_replace('\\', '/', (string)$value)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }

        return implode('/', $segments);
    }
}

if (!function_exists('celIsSafeRelativeLogName')) {
    /**
     * Strict policy for relative names received from a request.
     *
     * @param mixed $name
     * @return bool
     */
    function celIsSafeRelativeLogName($name)
    {
        if (!is_scalar($name)) {
            return false;
        }
        $name = (string)$name;
        if ($name === '' || $name[0] === '/' || $name[0] === '\\'
            || strpos($name, '\\') !== false || strpos($name, "\0") !== false) {
            return false;
        }
        foreach (explode('/', $name) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        return true;
    }
}

if (!function_exists('celRelativeLogDirectory')) {
    /**
     * Normalized directory part of a relative log name, or an empty string.
     *
     * @param mixed $name
     * @return string
     */
    function celRelativeLogDirectory($name)
    {
        $directory = dirname(celNormalizeRelativeLogName($name));

        return $directory === '.' || $directory === '' ? '' : $directory;
    }
}

if (!function_exists('celGetLogTargetOptions')) {
    /**
     * Options of the active FILE log target, when it was set at runtime via setLogTarget().
     *
     * @param modX $modx
     * @return array
     */
    function celGetLogTargetOptions($modx)
    {
        if (!method_exists($modx, 'getLogTarget')) {
            return [];
        }
        $target = $modx->getLogTarget();
        if (!is_array($target) || !isset($target['target']) || $target['target'] !== 'FILE'
            || !isset($target['options'])) {
            return [];
        }
        $options = $target['options'];
        if (!is_array($options) && !($options instanceof \ArrayAccess)) {
            return [];
        }

        return $options;
    }
}

if (!class_exists('celLogLocation')) {
    /**
     * Resolves and lists the error log location as a single value object.
     *
     * An active FILE log target may provide a filepath prefix rather than a
     * directory: xPDO writes filepath . filename literally. In that mode only
     * files starting with the prefix belong to the location.
     */
    class celLogLocation
    {
        protected $modx;
        protected $prefix;
        protected $filename;
        protected $prefixMode;

        public function __construct($modx)
        {
            $this->modx = $modx;
            $this->prefix = $this->resolvePrefix();
            $this->filename = $this->resolveFilename();
            $last = substr($this->prefix, -1);
            $separators = (DIRECTORY_SEPARATOR === '\\') ? ['/', '\\'] : ['/'];
            $this->prefixMode = !in_array($last, $separators, true)
                && strpos($this->filename, '/') === false;
        }

        protected function resolvePrefix()
        {
            $options = celGetLogTargetOptions($this->modx);
            if (isset($options['filepath']) && is_scalar($options['filepath']) && $options['filepath'] !== '') {
                return (string)$options['filepath'];
            }

            $default = $this->modx->getOption(xPDO::OPT_CACHE_PATH) . xPDOCacheManager::LOG_DIR;
            $path = $this->modx->getOption('error_log_filepath', null, $default);
            if (!is_scalar($path) || empty($path)) {
                $path = $default;
            }
            $modx = $this->modx;
            $path = preg_replace_callback('/\{([^}]+)\}/', function ($match) use ($modx) {
                $value = $modx->getOption($match[1]);

                return (is_scalar($value) && $value !== '') ? (string)$value : $match[0];
            }, (string)$path);

            return rtrim($path, '/\\') . DIRECTORY_SEPARATOR;
        }

        /** Normalize a relative log name: separators and traversal segments. */
        protected function normalizeName($value)
        {
            return celNormalizeRelativeLogName($value);
        }

        protected function resolveFilename()
        {
            $options = celGetLogTargetOptions($this->modx);
            if (isset($options['filename']) && is_scalar($options['filename']) && $options['filename'] !== '') {
                $filename = $this->normalizeName($options['filename']);

                return $filename === '' ? 'error.log' : $filename;
            }

            $filename = $this->modx->getOption('error_log_filename', null, 'error.log');
            if (!is_scalar($filename) || empty($filename)) {
                return 'error.log';
            }
            $filename = $this->normalizeName($filename);

            return $filename === '' ? 'error.log' : $filename;
        }

        /** @return string */
        public function prefix()
        {
            return $this->prefix;
        }

        /** @return string */
        public function filename()
        {
            return $this->filename;
        }

        /** @return bool */
        public function isPrefixMode()
        {
            return $this->prefixMode;
        }

        /** Full path for a trusted relative name. */
        public function fullPath($relative)
        {
            $relative = is_scalar($relative) ? str_replace('\\', '/', (string)$relative) : '';

            return $this->prefix . ltrim($relative, '/');
        }

        /** Full path of the configured main log. */
        public function mainPath()
        {
            return $this->fullPath($this->filename);
        }

        /** Full path for an untrusted request value: only its basename is used. */
        public function rootPath($name)
        {
            $name = is_scalar($name) ? str_replace('\\', '/', (string)$name) : '';

            return $this->prefix . basename($name);
        }

        /** Directory to scan for log files. */
        public function directory()
        {
            if ($this->prefixMode) {
                return dirname(rtrim($this->prefix, '/\\'));
            }

            return dirname($this->mainPath());
        }

        /** File name prefix used in prefix mode. */
        public function namePrefix()
        {
            return $this->prefixMode ? basename($this->prefix) : '';
        }

        /** Relative id for a full path, inverse of fullPath(). */
        public function relativeName($fullPath)
        {
            $path = str_replace('\\', '/', (string)$fullPath);
            $prefix = str_replace('\\', '/', $this->prefix);
            if ($prefix !== '' && strpos($path, $prefix) === 0) {
                return substr($path, strlen($prefix));
            }

            return basename($path);
        }

        /** Safe relative log name from a request. */
        public function isSafeRelative($name)
        {
            return celIsSafeRelativeLogName($name);
        }

        /** Resolve a request value to a real log path, or an empty string. */
        public function resolve($name)
        {
            $name = is_scalar($name) ? (string)$name : '';
            if ($name === $this->filename) {
                return $this->mainPath();
            }
            if ($this->isSafeRelative($name) && substr($name, -4) === '.log') {
                return $this->fullPath($name);
            }
            $basename = basename(str_replace('\\', '/', $name));
            if (substr($basename, -4) !== '.log' && !is_file($this->rootPath($basename))) {
                return '';
            }

            return $this->rootPath($basename);
        }

        /** Canonical key for comparing paths on case-insensitive filesystems. */
        protected function canonicalPath($path)
        {
            $value = str_replace('\\', '/', (string)$path);
            $real = @realpath($value);
            $value = ($real !== false) ? $real : $value;

            return (DIRECTORY_SEPARATOR === '\\' || PHP_OS === 'Darwin') ? strtolower($value) : $value;
        }

        /** List the main log and its copies as id/name pairs. */
        public function listFiles()
        {
            $mainPath = str_replace('\\', '/', $this->mainPath());
            $mainKey = $this->canonicalPath($mainPath);
            $mainId = $this->relativeName($mainPath);
            $files = [['id' => $mainId, 'name' => basename($mainPath)]];
            $directory = $this->directory();
            if (!is_dir($directory) || !is_readable($directory)) {
                return $files;
            }

            $directoryPart = celRelativeLogDirectory($this->filename);
            $base = $directoryPart === '' ? '' : $directoryPart . '/';
            $namePrefix = $this->namePrefix();
            try {
                foreach (new DirectoryIterator($directory) as $fileInfo) {
                    if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'log') {
                        continue;
                    }
                    $name = $fileInfo->getFilename();
                    if ($this->prefixMode) {
                        if ($namePrefix === '' || strpos($name, $namePrefix) !== 0) {
                            continue;
                        }
                        $relative = substr($name, strlen($namePrefix));
                    } else {
                        $relative = $base . $name;
                    }
                    if ($relative === '' || !$this->isSafeRelative($relative) || substr($relative, -4) !== '.log') {
                        continue;
                    }
                    if ($this->canonicalPath($fileInfo->getPathname()) === $mainKey) {
                        continue;
                    }
                    $files[] = ['id' => $relative, 'name' => basename($relative)];
                }
            } catch (UnexpectedValueException $e) {
                // Directory exists but cannot be traversed: return the main log only.
            }

            return $files;
        }
    }
}

if (!function_exists('celGetLocation')) {
    /**
     * @param modX $modx
     * @return celLogLocation
     */
    function celGetLocation($modx)
    {
        return new celLogLocation($modx);
    }
}

if (!function_exists('celGetLogDir')) {
    /** @param modX $modx @return string */
    function celGetLogDir($modx)
    {
        return celGetLocation($modx)->prefix();
    }
}

if (!function_exists('celGetLogFilename')) {
    /** @param modX $modx @return string */
    function celGetLogFilename($modx)
    {
        return celGetLocation($modx)->filename();
    }
}

if (!function_exists('celGetLogFile')) {
    /** @param modX $modx @param string|null $filename @return string */
    function celGetLogFile($modx, $filename = null)
    {
        $location = celGetLocation($modx);

        return $location->fullPath($filename === null ? $location->filename() : $filename);
    }
}

if (!function_exists('celGetLogPath')) {
    /** @param modX $modx @param string $filename @return string */
    function celGetLogPath($modx, $filename = '')
    {
        return celGetLocation($modx)->rootPath($filename);
    }
}
