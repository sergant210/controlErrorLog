<?php

/**
 * Cron notification logic with injectable dependencies.
 */
class controlErrorLogNotifier
{
    const CACHE_KEY = 'error_log';

    protected $cache;
    protected $mail;
    protected $filesystem;
    protected $clock;
    protected $file;
    protected $email;
    protected $message;

    /**
     * @param array $services cache, mail, filesystem, clock
     * @param array $settings file, email, message (celNotificationMessage)
     */
    public function __construct(array $services, array $settings)
    {
        $this->cache = $services['cache'];
        $this->mail = $services['mail'];
        $this->filesystem = $services['filesystem'];
        $this->clock = $services['clock'];
        $this->file = $settings['file'];
        $this->email = $settings['email'];
        $this->message = $settings['message'];
    }

    /**
     * Pure decision: notify only after a previous hash exists, the log changed
     * and the log is not empty.
     *
     * @param mixed $oldHash
     * @param mixed $newHash
     * @param int $size
     * @return bool
     */
    public static function shouldNotify($oldHash, $newHash, $size)
    {
        return $oldHash !== null && $oldHash !== '' && $oldHash !== false
            && $oldHash !== $newHash && (int)$size > 0;
    }

    /**
     * @param array $result
     * @return int
     */
    public static function exitCode(array $result)
    {
        return (isset($result['mail_error']) && $result['mail_error'] !== '') ? 1 : 0;
    }

    /**
     * @param modX $modx
     * @param string $file
     * @return self
     */
    public static function fromModx($modx, $file)
    {
        $siteName = (string)$modx->getOption('site_name');
        $sender = (string)$modx->getOption('emailsender');
        $email = (string)$modx->getOption('controlerrorlog.admin_email');
        $message = null;
        if ($email !== '') {
            $modx->lexicon->load('controlerrorlog:default');
            $message = new celNotificationMessage(
                (string)$modx->lexicon('errorlog_email_subject'),
                (string)$modx->lexicon('errorlog_email_body', ['siteName' => $siteName]),
                $sender,
                $siteName,
                $email,
                $sender
            );
        }

        return new self([
            'cache' => $modx->getCacheManager(),
            'mail' => new celModxMailAdapter(function () use ($modx) {
                return $modx->getService('mail', 'mail.modPHPMailer');
            }),
            'filesystem' => new celNativeFilesystem(),
            'clock' => function () { return time(); },
        ], [
            'file' => $file,
            'email' => $email,
            'message' => $message,
        ]);
    }

    /**
     * @return array
     */
    public function run()
    {
        $result = [
            'notified' => false,
            'mail_error' => '',
            'read_error' => '',
            'checked_at' => call_user_func($this->clock),
            'old_hash' => null,
            'new_hash' => null,
        ];
        // Without a recipient the cron script used to exit before touching
        // the log, cache or mail service; keep that behaviour.
        if ($this->email === '' || !$this->filesystem->exists($this->file)) {
            return $result;
        }

        $hash = $this->filesystem->hash($this->file);
        $size = $this->filesystem->size($this->file);
        $old = $this->cache->get(self::CACHE_KEY);
        $result['old_hash'] = $old;
        $result['new_hash'] = $hash;
        if ($hash === false || $size === false) {
            // File disappeared between exists() and read: same as missing log.
            if (!$this->filesystem->exists($this->file)) {
                $result['old_hash'] = null;
                $result['new_hash'] = null;

                return $result;
            }
            $result['read_error'] = 'Log file could not be read.';

            return $result;
        }

        $sentOrNotNeeded = true;
        if (self::shouldNotify($old, $hash, $size)) {
            if ($this->mail->send($this->message)) {
                $result['notified'] = true;
            } else {
                $error = $this->mail->error();
                $result['mail_error'] = ($error !== '') ? $error : 'Mail send failed';
                $sentOrNotNeeded = false;
            }
            $this->mail->reset();
        }
        if ($old !== $hash && $sentOrNotNeeded) {
            $this->cache->set(self::CACHE_KEY, $hash, 0);
        }

        return $result;
    }
}

class celNotificationMessage
{
    public $subject;
    public $body;
    public $sender;
    public $fromName;
    public $to;
    public $replyTo;

    public function __construct($subject, $body, $sender, $fromName, $to, $replyTo)
    {
        $this->subject = $subject;
        $this->body = $body;
        $this->sender = $sender;
        $this->fromName = $fromName;
        $this->to = $to;
        $this->replyTo = $replyTo;
    }
}

class celModxMailAdapter
{
    protected $factory;
    protected $mail;
    protected $error = '';

    public function __construct(callable $factory)
    {
        $this->factory = $factory;
    }

    public function send(celNotificationMessage $message)
    {
        $this->error = '';
        $this->mail = call_user_func($this->factory);
        $this->mail->setHTML(true);
        $this->mail->set(modMail::MAIL_SUBJECT, $message->subject);
        $this->mail->set(modMail::MAIL_BODY, $message->body);
        $this->mail->set(modMail::MAIL_SENDER, $message->sender);
        $this->mail->set(modMail::MAIL_FROM, $message->sender);
        $this->mail->set(modMail::MAIL_FROM_NAME, $message->fromName);
        $this->mail->address('to', $message->to);
        $this->mail->address('reply-to', $message->replyTo);

        $sent = $this->mail->send();
        if (!$sent) {
            $this->error = $this->currentError();
        }

        return $sent;
    }

    /**
     * @return string
     */
    protected function currentError()
    {
        return isset($this->mail->mailer->ErrorInfo) ? (string)$this->mail->mailer->ErrorInfo : '';
    }

    public function error()
    {
        return $this->error;
    }

    public function reset()
    {
        $this->error = '';
        if ($this->mail !== null && is_object($this->mail) && method_exists($this->mail, 'reset')) {
            $this->mail->reset();
        }
        $this->mail = null;
    }
}

class celNativeFilesystem
{
    public function exists($path)
    {
        return file_exists($path);
    }

    public function hash($path)
    {
        if ($path === '' || !is_file($path)) {
            return false;
        }
        set_error_handler(static function () {
            return true;
        });
        try {
            $hash = md5_file($path);
        } finally {
            restore_error_handler();
        }

        return $hash === false ? false : $hash;
    }

    public function size($path)
    {
        if ($path === '' || !is_file($path)) {
            return false;
        }
        set_error_handler(static function () {
            return true;
        });
        try {
            $size = filesize($path);
        } finally {
            restore_error_handler();
        }

        return $size === false ? false : $size;
    }
}
