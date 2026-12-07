<?php

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/errorlognotifier.php';
require_once dirname(__DIR__) . '/logpath.php';

try {
    $modx = celBootstrapModx([__DIR__]);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$notifier = controlErrorLogNotifier::fromModx($modx, celGetLogFile($modx));
$result = $notifier->run();
if (!empty($result['read_error'])) {
    print('Could not read the error log: ' . $result['read_error'] . "\n");
}
if ($result['mail_error'] !== '') {
    print('An error occurred while trying to send the email: ' . $result['mail_error'] . "\n");
}
exit(controlErrorLogNotifier::exitCode($result));
