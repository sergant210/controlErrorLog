<?php

/**
 * Standalone regression test for the cron notifier (#43).
 *
 * Run: php tests/notifier-test.php
 */
require_once __DIR__ . '/checker.php';
require_once dirname(__DIR__) . '/core/components/controlerrorlog/errorlognotifier.php';

class celTestNotifierCache
{
    public $data = [];
    public $calls = 0;

    public function __construct($value = null)
    {
        if ($value !== null) {
            $this->data[controlErrorLogNotifier::CACHE_KEY] = $value;
        }
    }

    public function get($key)
    {
        return isset($this->data[$key]) ? $this->data[$key] : null;
    }

    public function set($key, $value, $ttl = 0)
    {
        $this->calls++;
        $this->data[$key] = $value;

        return true;
    }
}

class celTestNotifierMail
{
    public $sends = [];
    public $resets = 0;
    public $fail = false;
    public $error = null;

    public function send(celNotificationMessage $message)
    {
        $this->sends[] = [$message->subject, $message->body, $message->sender, $message->fromName, $message->to, $message->replyTo];

        return !$this->fail;
    }

    public function error()
    {
        if (!$this->fail) {
            return '';
        }

        return $this->error !== null ? $this->error : 'SMTP down';
    }

    public function reset()
    {
        $this->resets++;
    }
}

class celTestNotifierFilesystem
{
    public $exists;
    public $hash;
    public $size;

    public function __construct($exists, $hash, $size)
    {
        $this->exists = $exists;
        $this->hash = $hash;
        $this->size = $size;
    }

    public function exists($path)
    {
        return $this->exists;
    }

    public function hash($path)
    {
        return $this->hash;
    }

    public function size($path)
    {
        return $this->size;
    }
}

$check = celTestMakeChecker($failures);

$make = function ($old, $new, $size, $fail = false, $email = 'admin@example.com', $exists = true) {
    $cache = new celTestNotifierCache($old);
    $mail = new celTestNotifierMail();
    $mail->fail = $fail;
    $notifier = new controlErrorLogNotifier([
        'cache' => $cache,
        'mail' => $mail,
        'filesystem' => new celTestNotifierFilesystem($exists, $new, $size),
        'clock' => function () { return 123456; },
    ], [
        'file' => '/tmp/error.log',
        'email' => $email,
        'message' => $email === '' ? null : new celNotificationMessage(
            'Error log',
            'Site errors',
            'sender@example.com',
            'Example',
            $email,
            'sender@example.com'
        ),
    ]);

    return [$notifier, $cache, $mail];
};

$check(false, controlErrorLogNotifier::shouldNotify(null, 'new', 10), 'first run never notifies');
$check(false, controlErrorLogNotifier::shouldNotify('', 'new', 10), 'empty old hash never notifies');
$check(false, controlErrorLogNotifier::shouldNotify(false, 'new', 10), 'false old hash never notifies');
$check(false, controlErrorLogNotifier::shouldNotify('same', 'same', 10), 'unchanged hash never notifies');
$check(false, controlErrorLogNotifier::shouldNotify('old', 'new', 0), 'empty log never notifies');
$check(true, controlErrorLogNotifier::shouldNotify('old', 'new', 1), 'changed non-empty log notifies');

list($notifier, $cache, $mail) = $make(null, 'first', 20);
$result = $notifier->run();
$check(false, $result['notified'], 'first run does not send mail');
$check(0, count($mail->sends), 'first run has no mail calls');
$check(1, $cache->calls, 'first run stores the hash');
$check('first', $cache->get(controlErrorLogNotifier::CACHE_KEY), 'stored hash matches the log');
$check(123456, $result['checked_at'], 'injected clock is used');

list($notifier, $cache, $mail) = $make('old', 'changed', 20);
$result = $notifier->run();
$check(true, $result['notified'], 'changed log sends mail');
$check(1, count($mail->sends), 'mail is sent once');
$check(['Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'], $mail->sends[0], 'mail arguments come from settings');
$check(1, $mail->resets, 'mail service is reset');
$check(1, $cache->calls, 'changed hash is cached');

list($notifier, $cache, $mail) = $make('same', 'same', 20);
$result = $notifier->run();
$check(false, $result['notified'], 'unchanged log does not send mail');
$check(0, count($mail->sends), 'no mail call for unchanged log');
$check(0, $cache->calls, 'unchanged hash is not rewritten');

list($notifier, $cache, $mail) = $make('old', 'cleared', 0);
$result = $notifier->run();
$check(false, $result['notified'], 'cleared log does not send mail');
$check(0, count($mail->sends), 'no mail call for cleared log');
$check(1, $cache->calls, 'cleared log refreshes the hash');
$check('cleared', $cache->get(controlErrorLogNotifier::CACHE_KEY), 'cleared hash is stored');

list($notifier, $cache, $mail) = $make('old', 'changed', 20, true);
$result = $notifier->run();
$check(false, $result['notified'], 'failed send is not reported as notified');
$check('SMTP down', $result['mail_error'], 'mail error is returned');
$check(1, $mail->resets, 'failed mail service is reset');
$check(0, $cache->calls, 'hash is not cached when mail fails');
$check('old', $cache->get(controlErrorLogNotifier::CACHE_KEY), 'old hash is preserved after mail failure');

// After a failed send, the next run must retry using the same untouched cache.
$retryMail = new celTestNotifierMail();
$retryNotifier = new controlErrorLogNotifier([
    'cache' => $cache,
    'mail' => $retryMail,
    'filesystem' => new celTestNotifierFilesystem(true, 'changed', 20),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]);
$retryResult = $retryNotifier->run();
$check(true, $retryResult['notified'], 'retry after failed send sends mail');
$check(1, count($retryMail->sends), 'retry sends one mail');
$check('changed', $cache->get(controlErrorLogNotifier::CACHE_KEY), 'retry stores the hash after success');

// Empty adapter error must still be treated as a failure.
$emptyErrorMail = new celTestNotifierMail();
$emptyErrorMail->fail = true;
$emptyErrorMail->error = '';
$emptyCache = new celTestNotifierCache('old');
$emptyNotifier = new controlErrorLogNotifier([
    'cache' => $emptyCache,
    'mail' => $emptyErrorMail,
    'filesystem' => new celTestNotifierFilesystem(true, 'changed', 20),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]);
$emptyErrorResult = $emptyNotifier->run();
$check(false, $emptyErrorResult['notified'], 'empty mail error is still a failed send');
$check('Mail send failed', $emptyErrorResult['mail_error'], 'empty mail error gets a fallback message');
$check(1, controlErrorLogNotifier::exitCode($emptyErrorResult), 'empty mail error still produces non-zero exit code');
$check('old', $emptyCache->get(controlErrorLogNotifier::CACHE_KEY), 'empty mail error does not cache hash');

// Failure, then log cleared before retry: no late notification, but cleared hash is cached.
$clearedAfterFailCache = new celTestNotifierCache('old');
$failedMail = new celTestNotifierMail();
$failedMail->fail = true;
(new controlErrorLogNotifier([
    'cache' => $clearedAfterFailCache,
    'mail' => $failedMail,
    'filesystem' => new celTestNotifierFilesystem(true, 'changed', 20),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]))->run();
$clearedResult = (new controlErrorLogNotifier([
    'cache' => $clearedAfterFailCache,
    'mail' => new celTestNotifierMail(),
    'filesystem' => new celTestNotifierFilesystem(true, 'cleared', 0),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]))->run();
$check(false, $clearedResult['notified'], 'cleared log after failed send does not notify');
$check('cleared', $clearedAfterFailCache->get(controlErrorLogNotifier::CACHE_KEY), 'cleared hash is cached after failed send was not acknowledged');

// Failure, then log changes again before retry: notify for the new state.
$changedAgainCache = new celTestNotifierCache('old');
$failedMail2 = new celTestNotifierMail();
$failedMail2->fail = true;
(new controlErrorLogNotifier([
    'cache' => $changedAgainCache,
    'mail' => $failedMail2,
    'filesystem' => new celTestNotifierFilesystem(true, 'changed', 20),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]))->run();
$changedAgainMail = new celTestNotifierMail();
$changedAgainResult = (new controlErrorLogNotifier([
    'cache' => $changedAgainCache,
    'mail' => $changedAgainMail,
    'filesystem' => new celTestNotifierFilesystem(true, 'changed-again', 30),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]))->run();
$check(true, $changedAgainResult['notified'], 'log changed again after failed send still notifies');
$check('changed-again', $changedAgainCache->get(controlErrorLogNotifier::CACHE_KEY), 'new hash is cached after retry on changed log');

// Failed hash read must not poison the cached hash or notify.
$unreadableHashCache = new celTestNotifierCache('known-good');
$unreadableHashMail = new celTestNotifierMail();
$unreadableHashResult = (new controlErrorLogNotifier([
    'cache' => $unreadableHashCache,
    'mail' => $unreadableHashMail,
    'filesystem' => new celTestNotifierFilesystem(true, false, 20),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]))->run();
$check(false, $unreadableHashResult['notified'], 'failed hash read does not notify');
$check('', $unreadableHashResult['mail_error'], 'failed hash read is not a mail error');
$check(true, isset($unreadableHashResult['read_error']) && $unreadableHashResult['read_error'] !== '', 'failed hash read reports a read error');
$check(0, count($unreadableHashMail->sends), 'failed hash read sends no mail');
$check(0, $unreadableHashCache->calls, 'failed hash read does not cache hash');
$check('known-good', $unreadableHashCache->get(controlErrorLogNotifier::CACHE_KEY), 'failed hash read preserves old hash');

$unreadableSizeCache = new celTestNotifierCache('known-good');
$unreadableSizeResult = (new controlErrorLogNotifier([
    'cache' => $unreadableSizeCache,
    'mail' => new celTestNotifierMail(),
    'filesystem' => new celTestNotifierFilesystem(true, 'changed', false),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]))->run();
$check(false, $unreadableSizeResult['notified'], 'failed size read does not notify');
$check(0, $unreadableSizeCache->calls, 'failed size read does not cache hash');
$check('known-good', $unreadableSizeCache->get(controlErrorLogNotifier::CACHE_KEY), 'failed size read preserves old hash');

$unreadableNoOldCache = new celTestNotifierCache();
$unreadableNoOldResult = (new controlErrorLogNotifier([
    'cache' => $unreadableNoOldCache,
    'mail' => new celTestNotifierMail(),
    'filesystem' => new celTestNotifierFilesystem(true, false, 10),
    'clock' => function () { return 1700000000; },
], [
    'file' => '/tmp/error.log',
    'email' => 'admin@example.com',
    'message' => new celNotificationMessage('Error log', 'Site errors', 'sender@example.com', 'Example', 'admin@example.com', 'sender@example.com'),
]))->run();
$check(false, $unreadableNoOldResult['notified'], 'failed hash read with no old hash does not notify');
$check(0, $unreadableNoOldCache->calls, 'failed hash read with no old hash does not cache false');

// Native filesystem should not emit warnings for an unreadable existing file.
$native = new celNativeFilesystem();
$unreadableTmp = sys_get_temp_dir() . '/cel-notifier-unreadable-' . getmypid();
@mkdir($unreadableTmp, 0777, true);
$unreadableFile = $unreadableTmp . '/error.log';
file_put_contents($unreadableFile, "line\n");
@chmod($unreadableFile, 0000);
clearstatcache(true, $unreadableFile);
if (DIRECTORY_SEPARATOR !== '\\' && is_file($unreadableFile) && !is_readable($unreadableFile)) {
    $warnings = [];
    set_error_handler(function ($errno, $errstr) use (&$warnings) {
        $warnings[] = $errno . ':' . $errstr;
        return true;
    });
    $hash = $native->hash($unreadableFile);
    $size = $native->size($unreadableFile);
    restore_error_handler();
    $check(false, $hash, 'native hash returns false for an unreadable file');
    $check(true, $size === false || is_int($size), 'native size returns false or an int for an unreadable file');
    $check([], $warnings, 'native hash/size emit no warnings for an unreadable file');
} else {
    echo "ok - native unreadable file checks skipped\n";
}
@chmod($unreadableFile, 0644);
@unlink($unreadableFile);
@rmdir($unreadableTmp);

$check(1, controlErrorLogNotifier::exitCode(['mail_error' => 'SMTP down']), 'mail error produces non-zero exit code');
$check(0, controlErrorLogNotifier::exitCode(['mail_error' => '']), 'clean run produces zero exit code');
$check(1, controlErrorLogNotifier::exitCode(['mail_error' => '0']), 'string zero mail error produces non-zero exit code');
$check(0, controlErrorLogNotifier::exitCode([]), 'missing mail_error produces zero exit code');
$check(0, controlErrorLogNotifier::exitCode(['mail_error' => '', 'read_error' => 'Log file could not be read.']), 'read error alone does not produce non-zero exit code');

$adapter = new celModxMailAdapter(function () { return null; });
$adapter->reset();
$check(true, method_exists($adapter, 'reset'), 'mail adapter exposes reset()');

list($notifier, $cache, $mail) = $make('old', 'changed', 20, false, '');
$result = $notifier->run();
$check(false, $result['notified'], 'no recipient means no notification');
$check(0, count($mail->sends), 'no mail call without a recipient');
$check(0, $cache->calls, 'no recipient leaves the hash untouched');

list($notifier, $cache, $mail) = $make(null, 'ignored', 20, false, 'admin@example.com', false);
$result = $notifier->run();
$check(null, $result['old_hash'], 'missing log has no old hash');
$check(null, $result['new_hash'], 'missing log has no new hash');
$check(0, $cache->calls, 'missing log does not touch the cache');
$check(0, count($mail->sends), 'missing log does not send mail');

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
