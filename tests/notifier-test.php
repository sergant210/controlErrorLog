<?php

/**
 * Standalone regression test for the cron notifier (#43).
 *
 * Run: php tests/notifier-test.php
 */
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
    public $error = '';

    public function send($subject, $body, $sender, $fromName, $to, $replyTo)
    {
        $this->sends[] = [$subject, $body, $sender, $fromName, $to, $replyTo];

        return !$this->fail;
    }

    public function error()
    {
        return $this->fail ? 'SMTP down' : '';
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

$failures = 0;
$check = function ($expected, $actual, $label) use (&$failures) {
    if ($expected !== $actual) {
        $failures++;
        echo "not ok - {$label}\n";
        echo '  expected: ' . var_export($expected, true) . "\n";
        echo '  actual:   ' . var_export($actual, true) . "\n";
    } else {
        echo "ok - {$label}\n";
    }
};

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
        'subject' => 'Error log',
        'body' => 'Site errors',
        'sender' => 'sender@example.com',
        'siteName' => 'Example',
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
$check(1, $cache->calls, 'hash is cached even when mail fails');

list($notifier, $cache, $mail) = $make('old', 'changed', 20, false, '');
$result = $notifier->run();
$check(false, $result['notified'], 'no recipient means no notification');
$check(0, count($mail->sends), 'no mail call without a recipient');
$check(1, $cache->calls, 'hash is cached without a recipient');

list($notifier, $cache, $mail) = $make(null, 'ignored', 20, false, 'admin@example.com', false);
$result = $notifier->run();
$check(null, $result['old_hash'], 'missing log has no old hash');
$check(null, $result['new_hash'], 'missing log has no new hash');
$check(0, $cache->calls, 'missing log does not touch the cache');
$check(0, count($mail->sends), 'missing log does not send mail');

echo $failures ? "\n{$failures} test(s) failed.\n" : "\nAll tests passed.\n";
exit($failures ? 1 : 0);
