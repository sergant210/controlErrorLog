<?php

/**
 * Standalone regression test for the opt-in structured log response.
 *
 * Run: php tests/messages-test.php
 */

require_once __DIR__ . '/checker.php';
require_once __DIR__ . '/stubs.php';

require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/mgr/get.class.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/processors/web/get.class.php';

class celMessagesTestGetProcessor extends controlErrorLogGetProcessor
{
    public $readCalls = 0;
    public $renderCalls = 0;

    public function signatureFor($file)
    {
        $this->file = $file;

        return $this->getCacheSignature();
    }

    protected function readFile($path)
    {
        $this->readCalls++;

        foreach (file($path) as $line) {
            yield $line;
        }
    }

    protected function render(array $data)
    {
        $this->renderCalls++;

        return 'HTML:' . count($data);
    }
}

class celMessagesTestModx extends modX
{
    public function runProcessor($action, array $properties = [], array $options = [])
    {
        $this->processorCalls[] = ['action' => $action, 'properties' => $properties];

        return new celTestProcessorResponse(['success' => true, 'object' => [
            'tooLarge' => false,
            'size' => '1Kb',
            'empty' => false,
            'log' => 'rendered',
            'messages_count' => 2,
            'format_output' => true,
            'last' => 15,
            'from_cache' => false,
            'tpl' => '<table></table>',
            'messages' => [['type' => 'ERROR']],
        ]]);
    }
}

$check = celTestMakeChecker($failures);

$tmp = sys_get_temp_dir() . '/cel-messages-test-' . getmypid();
mkdir($tmp, 0777, true);
$log = $tmp . '/error.log';
file_put_contents($log, "[2026-12-04 10:00:00] (ERROR) first\n[2026-12-04 10:01:00] (INFO @ /site/index.php : 42) second\n");
clearstatcache(true, $log);

$config = [
    'cache_path' => $tmp . '/',
    'error_log_filepath' => $tmp . '/',
    'error_log_filename' => 'error.log',
    'controlerrorlog.format_output' => true,
];

// The field is opt-in and never appears in the default response.
$defaultProcessor = new celMessagesTestGetProcessor(new modX($config));
$default = $defaultProcessor->process();
$check(false, array_key_exists('messages', $default['object']), 'structured messages are opt-in');
$check(1, $defaultProcessor->readCalls, 'default request parses the log once');
$check(true, strpos($default['object']['tpl'], 'en:errorlog_date') !== false, 'empty template uses the lexicon for the date header');
$check(true, strpos($default['object']['tpl'], 'en:errorlog_line') !== false, 'empty template uses the lexicon for the line header');
$check(false, strpos($default['object']['tpl'], 'Дата') !== false, 'empty template has no hardcoded Russian headers');

// An explicit request returns the same parsed objects used for rendering.
$processor = new celMessagesTestGetProcessor(new modX($config), ['includeMessages' => true]);
$response = $processor->process();
$messages = isset($response['object']['messages']) ? $response['object']['messages'] : [];
$check(true, is_array($messages), 'includeMessages adds a messages array');
$check(2, count($messages), 'both log messages are returned');
$check('ERROR', $messages[0]->type, 'first message keeps its type');
$check('first', trim($messages[0]->message), 'first message keeps its text');
$check('INFO', $messages[1]->type, 'second message keeps its type');
$check('/site/index.php', $messages[1]->file, 'second message keeps its file');
$check('42', $messages[1]->line, 'second message keeps its line');
$check(1, $processor->readCalls, 'HTML and messages share a single parse');
$check(1, $processor->renderCalls, 'the log is rendered only once');
$check(2, $response['object']['messages_count'], 'message count matches the parsed array');

// Config-only requests must not read the log at all.
$configProcessor = new celMessagesTestGetProcessor(new modX($config), [
    'includeContent' => false,
    'includeMessages' => true,
]);
$configResponse = $configProcessor->process();
$check(false, array_key_exists('messages', $configResponse['object']), 'config-only request has no messages');
$check(0, $configProcessor->readCalls, 'config-only request never reads the log');
$check('', $configResponse['object']['log'], 'config-only request keeps no content');

// Raw output can still request messages, parsed once.
$rawConfig = array_merge($config, ['controlerrorlog.format_output' => false]);
$rawProcessor = new celMessagesTestGetProcessor(new modX($rawConfig), ['includeMessages' => true]);
$rawResponse = $rawProcessor->process();
$check(file_get_contents($log), $rawResponse['object']['log'], 'raw output is unchanged');
$check(2, count($rawResponse['object']['messages']), 'raw output can include messages');
$check(1, $rawProcessor->readCalls, 'raw output parses the log once');

// The three supported MODX log line shapes, plus two edge cases (#62).
$shapesLog = $tmp . '/shapes.log';
file_put_contents($shapesLog, implode("\n", [
    '[2026-12-04 10:00:00] (WARN) Something happened',
    '[2026-12-04 10:01:00] (ERROR @ /site/file.php : 12) boom',
    '[2026-12-04 10:02:00] (ERROR in modTemplate::getChunk @ /site/modtemplate.class.php : 45) Chunk not found',
    '[2026-12-04 10:03:00] (ERROR @ /x.php : 1) ',
    '[2026-12-04 10:04:00] (ERROR @ /x.php : 1) Failed at /y.php : 2) retry',
    '[2026-12-04 10:05:00] (ERROR in modTemplate::getChunk) Chunk not found',
    '[2026-12-04 10:06:00] (ERROR @ /x.php) no line',
    '[2026-12-04 10:07:00] (ERROR : 7) no file',
]) . "\n");
clearstatcache(true, $shapesLog);
$shapesConfig = array_merge($config, ['error_log_filename' => 'shapes.log']);
$shapes = new celMessagesTestGetProcessor(new modX($shapesConfig), ['includeMessages' => true]);
$shapesMessages = $shapes->process()['object']['messages'];
$check(8, count($shapesMessages), 'all log line shapes are parsed');
$check('Something happened', $shapesMessages[0]->message, '(WARN) message has no leftover bracket');
$check('/site/file.php', $shapesMessages[1]->file, '(ERROR @ file : line) keeps its file');
$check('12', $shapesMessages[1]->line, '(ERROR @ file : line) keeps its line');
$check('boom', $shapesMessages[1]->message, '(ERROR @ file : line) keeps its message');
$check('modTemplate::getChunk', $shapesMessages[2]->def, '(ERROR in def @ file : line) keeps its def');
$check('/site/modtemplate.class.php', $shapesMessages[2]->file, '(ERROR in def @ file : line) keeps its file');
$check('45', $shapesMessages[2]->line, '(ERROR in def @ file : line) keeps its line');
$check('Chunk not found', $shapesMessages[2]->message, '(ERROR in def @ file : line) keeps its message');
$check('ERROR', $shapesMessages[3]->type, 'empty xPDO message keeps its type');
$check('/x.php', $shapesMessages[3]->file, 'empty xPDO message keeps its file');
$check('1', $shapesMessages[3]->line, 'empty xPDO message keeps its line');
$check('', $shapesMessages[3]->message, 'empty xPDO message stays empty');
$check('/x.php', $shapesMessages[4]->file, 'nested " : N)" does not corrupt the file');
$check('1', $shapesMessages[4]->line, 'nested " : N)" does not corrupt the line');
$check('Failed at /y.php : 2) retry', $shapesMessages[4]->message, 'nested " : N)" stays in the message');
$check('modTemplate::getChunk', $shapesMessages[5]->def, 'def without file/line is parsed');
$check('', $shapesMessages[5]->file, 'def without file/line keeps file empty');
$check('Chunk not found', $shapesMessages[5]->message, 'def without file/line keeps its message');
$check('/x.php', $shapesMessages[6]->file, 'file without line is parsed');
$check('', $shapesMessages[6]->line, 'file without line keeps line empty');
$check('no line', $shapesMessages[6]->message, 'file without line keeps its message');
$check('7', $shapesMessages[7]->line, 'line without file is parsed');
$check('no file', $shapesMessages[7]->message, 'line without file keeps its message');

// Edge cases reported by review.
$edgeLog = $tmp . '/edge.log';
file_put_contents($edgeLog, implode('', [
    "[2026-12-04 10:00:00] (ERROR in foo @ bar @ /x.php : 1) msg\r\n",
    "[2026-12-04 10:01:00] (ERROR @ /x.php : 1) first line\nsecond line\n",
    "[2026-12-04 10:02:00] (warn) lowercase\n",
    "[2026-12-04 10:03:00] (ERROR @ /x.php : 1)no-space\n",
]));
clearstatcache(true, $edgeLog);
$edgeConfig = array_merge($config, ['error_log_filename' => 'edge.log']);
$edge = new celMessagesTestGetProcessor(new modX($edgeConfig), ['includeMessages' => true]);
$edgeMessages = $edge->process()['object']['messages'];
$check(4, count($edgeMessages), 'edge-case lines are parsed as separate entries');
$check('foo @ bar', $edgeMessages[0]->def, 'def containing " @ " keeps the full def');
$check('/x.php', $edgeMessages[0]->file, 'def containing " @ " keeps the file');
$check('1', $edgeMessages[0]->line, 'def containing " @ " keeps the line');
$check('msg', $edgeMessages[0]->message, 'def containing " @ " keeps the message');
$check("/x.php", $edgeMessages[1]->file, 'multiline message keeps metadata file');
$check("1", $edgeMessages[1]->line, 'multiline message keeps metadata line');
$check("first line\nsecond line", $edgeMessages[1]->message, 'multiline continuation stays in the message');
$check('', $edgeMessages[2]->type, 'lowercase type falls back');
$check('(warn) lowercase', $edgeMessages[2]->message, 'lowercase type fallback keeps content');
$check('', $edgeMessages[3]->type, 'malformed no-space separator falls back');
$check('(ERROR @ /x.php : 1)no-space', $edgeMessages[3]->message, 'malformed no-space separator keeps content');

// A payload signed with an older message version must be rejected.
$versionConfig = array_merge($config, ['controlerrorlog.cache_table' => true]);
$versionCache = new celTestCacheManager();
$versionModx = new modX($versionConfig, null, $versionCache);
$versionProcessor = new celMessagesTestGetProcessor($versionModx);
$versionProcessor->signatureFor($log); // sets file
$inputsMethod = new ReflectionMethod(controlErrorLogGetProcessor::class, 'getRenderInputs');
$inputsMethod->setAccessible(true);
$inputs = $inputsMethod->invoke($versionProcessor);
$check(true, isset($inputs['message_version']), 'render inputs contain the message version');
$oldInputs = $inputs;
$oldInputs['message_version'] = 1;
$versionCache->data[controlErrorLogProcessor::CACHE_KEY] = [
    'signature' => md5(serialize($oldInputs)),
    'count' => 1,
    'content' => 'stale html',
];
$stale = new celMessagesTestGetProcessor(new modX($versionConfig, null, $versionCache));
$check(false, $stale->process()['object']['from_cache'], 'payload with an older message version is not used');

// Cached responses return the same messages without reading the file.
$cache = new celTestCacheManager();
$cacheConfig = array_merge($config, ['controlerrorlog.cache_table' => true]);
$first = new celMessagesTestGetProcessor(new modX($cacheConfig, null, $cache), ['includeMessages' => true]);
$firstResponse = $first->process();
$check(true, isset($cache->data[controlErrorLogProcessor::CACHE_KEY]['messages']), 'cache payload stores parsed messages');
$second = new celMessagesTestGetProcessor(new modX($cacheConfig, null, $cache), ['includeMessages' => true]);
$secondResponse = $second->process();
$check(true, $secondResponse['object']['from_cache'], 'structured response can be served from cache');
$check(0, $second->readCalls, 'cached messages do not read the log');
$check(
    json_encode($firstResponse['object']['messages']),
    json_encode($secondResponse['object']['messages']),
    'cached messages match the parsed ones'
);

// Cache entries written before this field existed are parsed on demand.
$legacyCache = new celTestCacheManager();
$legacyModx = new modX($cacheConfig, null, $legacyCache);
$legacySignature = (new celMessagesTestGetProcessor($legacyModx))->signatureFor($log);
$legacyCache->data[controlErrorLogProcessor::CACHE_KEY] = [
    'signature' => $legacySignature,
    'count' => 2,
    'content' => 'old html',
];
$legacy = new celMessagesTestGetProcessor($legacyModx, ['includeMessages' => true]);
$legacyResponse = $legacy->process();
$check(true, $legacyResponse['object']['from_cache'], 'legacy cache is still valid');
$check(2, count($legacyResponse['object']['messages']), 'legacy cache is re-parsed for messages');
$legacyAgain = new celMessagesTestGetProcessor($legacyModx, ['includeMessages' => true]);
$legacyAgainResponse = $legacyAgain->process();
$check(0, $legacyAgain->readCalls, 'legacy cache is healed after the first re-parse');
$check(2, count($legacyAgainResponse['object']['messages']), 'healed cache still returns messages');

// An empty parse result is still a cached result, not a reason to re-parse.
$emptyLog = $tmp . '/empty.log';
file_put_contents($emptyLog, "plain line\n");
$emptyConfig = array_merge($cacheConfig, ['error_log_filename' => 'empty.log']);
$emptyCache = new celTestCacheManager();
$emptyModx = new modX($emptyConfig, null, $emptyCache);
$emptyFirst = new celMessagesTestGetProcessor($emptyModx, ['includeMessages' => true]);
$emptyFirstResponse = $emptyFirst->process();
$check(0, count($emptyFirstResponse['object']['messages']), 'unmatched lines produce no messages');
$emptySecond = new celMessagesTestGetProcessor($emptyModx, ['includeMessages' => true]);
$emptySecondResponse = $emptySecond->process();
$check(true, $emptySecondResponse['object']['from_cache'], 'empty messages are cached');
$check(0, $emptySecond->readCalls, 'empty cached messages do not trigger a re-parse');
// Requests that did not ask for messages do not bloat the shared cache.
$plainCache = new celTestCacheManager();
$plain = new celMessagesTestGetProcessor(new modX($cacheConfig, null, $plainCache));
$plain->process();
$check(false, array_key_exists('messages', $plainCache->data[controlErrorLogProcessor::CACHE_KEY]), 'default request does not cache messages');

// HTTP-style string values must not be treated as truthy.
$stringFalse = new celMessagesTestGetProcessor(new modX($config), ['includeMessages' => 'false']);
$check(false, array_key_exists('messages', $stringFalse->process()['object']), "string 'false' does not enable messages");
$stringTrue = new celMessagesTestGetProcessor(new modX($config), ['includeMessages' => 'true']);
$check(true, array_key_exists('messages', $stringTrue->process()['object']), "string 'true' enables messages");

// Lines without a type still get a complete public shape.
$weirdLog = $tmp . '/weird.log';
file_put_contents($weirdLog, "[2026-12-04 10:02:00] plain without type\n");
$weirdConfig = array_merge($config, ['error_log_filename' => 'weird.log']);
$weird = new celMessagesTestGetProcessor(new modX($weirdConfig), ['includeMessages' => true]);
$weirdMessages = $weird->process()['object']['messages'];
$check(1, count($weirdMessages), 'unmatched line is still parsed');
$check('', $weirdMessages[0]->type, 'unmatched line has an empty type');
$check(true, strpos($weirdMessages[0]->message, 'plain without type') !== false, 'unmatched line keeps its text');

// Large logs keep the existing last-lines behaviour without a huge JSON array.
$bigLog = $tmp . '/big.log';
file_put_contents($bigLog, str_repeat('x', 1048576));
$bigConfig = array_merge($config, ['error_log_filename' => 'big.log']);
$bigProcessor = new celMessagesTestGetProcessor(new modX($bigConfig), ['includeMessages' => true]);
$bigResponse = $bigProcessor->process();
$check(true, $bigResponse['object']['tooLarge'], 'large log stays in last-lines mode');
$check(false, array_key_exists('messages', $bigResponse['object']), 'large log does not expose a messages array');

// The public web processor keeps its whitelist of response fields.
$webModx = new celMessagesTestModx();
$webProcessor = new controlErrorLogWebGetProcessor($webModx, ['includeMessages' => true]);
$webResponse = $webProcessor->process();
$check(false, array_key_exists('messages', $webResponse['object']), 'web/get does not expose structured messages');
$forwarded = isset($webModx->processorCalls[0]['properties'])
    ? $webModx->processorCalls[0]['properties']
    : [];
$check(false, array_key_exists('includeMessages', $forwarded), 'web/get does not forward includeMessages to mgr/get');

foreach ([$log, $bigLog, $emptyLog, $weirdLog, $shapesLog, $edgeLog] as $file) {
    unlink($file);
}
rmdir($tmp);

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
