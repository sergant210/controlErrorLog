<?php

/**
 * Stream a download described by a processor response.
 *
 * The processor only describes the file and its headers; this class is the
 * only place that emits real headers and reads the file. Both emitters are
 * injectable so the behaviour can be tested without ending the request.
 */

if (!function_exists('celDownloadHeaderFilename')) {
    /**
     * @param mixed $name
     * @return string
     */
    function celDownloadHeaderFilename($name)
    {
        $name = is_scalar($name) ? str_replace('\\', '/', (string)$name) : '';
        $base = basename($name);

        return $base === '' || $base === '.' || $base === '..' ? 'error.log' : $base;
    }
}

if (!function_exists('celDownloadContentDisposition')) {
    /**
     * Build a header value without CRLF, quotes or raw non-ASCII bytes.
     *
     * @param mixed $name
     * @return string
     */
    function celDownloadContentDisposition($name)
    {
        $base = celDownloadHeaderFilename($name);
        $ascii = str_replace(['"', '\\'], '_', preg_replace('/[^\x20-\x7E]/', '_', $base));
        $value = 'attachment; filename="' . $ascii . '"';
        if ($ascii !== $base) {
            $value .= "; filename*=UTF-8''" . rawurlencode($base);
        }

        return $value;
    }
}

if (!class_exists('celDownloadResponder')) {
    class celDownloadResponder
    {
        /** @var callable */
        protected $headerSender;
        /** @var callable */
        protected $streamSender;

        /**
         * @param callable|null $headerSender
         * @param callable|null $streamSender
         */
        public function __construct($headerSender = null, $streamSender = null)
        {
            $this->headerSender = $headerSender !== null
                ? $headerSender
                : function ($line) { header($line); };
            $this->streamSender = $streamSender !== null
                ? $streamSender
                : function ($file) { readfile($file); };
        }

        /**
         * @param string $file
         * @return array
         */
        public static function headersFor($file)
        {
            $size = is_string($file) && is_file($file) ? @filesize($file) : false;

            return [
                'Content-Type' => 'application/octet-stream',
                'Content-Length' => (string)($size === false ? 0 : $size),
                'Content-Disposition' => celDownloadContentDisposition($file),
                'X-Content-Type-Options' => 'nosniff',
            ];
        }

        /**
         * @param array $object Processor response object.
         * @return bool
         */
        public function send(array $object)
        {
            if (empty($object['download']) || empty($object['file'])
                || !is_string($object['file']) || !is_file($object['file'])) {
                return false;
            }
            $headers = isset($object['headers']) && is_array($object['headers'])
                ? $object['headers']
                : self::headersFor($object['file']);
            $lines = [];
            foreach ($headers as $name => $value) {
                if (!is_string($name) || !is_scalar($value)
                    || !preg_match('/^[A-Za-z0-9-]+$/', $name)
                    || strpos((string)$value, "\r") !== false || strpos((string)$value, "\n") !== false) {
                    return false;
                }
                $lines[] = $name . ': ' . (string)$value;
            }
            foreach ($lines as $line) {
                call_user_func($this->headerSender, $line);
            }
            call_user_func($this->streamSender, $object['file']);

            return true;
        }
    }
}
