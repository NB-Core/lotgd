<?php

declare(strict_types=1);

require_once __DIR__ . '/autoload.php';

use Lotgd\BootstrapErrorHandler;
use Lotgd\ErrorHandler;
use Lotgd\Mail;
use Lotgd\Newday;
use Lotgd\Realtime;
use Lotgd\Realtime\Relay;
use Lotgd\Settings;

define('CRON_NEWDAY', 1);
define('CRON_DBCLEANUP', 2);
define('CRON_COMMENTCLEANUP', 4);
define('CRON_CHARCLEANUP', 8);
define('CRON_REALTIME', 16);

define("ALLOW_ANONYMOUS", true);

BootstrapErrorHandler::register();

$result = chdir(__DIR__);
if (!defined('CRON_TEST')) {
    try {
        require_once __DIR__ . '/common.php';
    } catch (\Throwable $e) {
        BootstrapErrorHandler::log(sprintf(
            'Cron common.php failure: %s in %s on line %d',
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));

        if (! Settings::hasInstance()) {
            exit(1);
        }

        $settingsInstance = Settings::getInstance();
        $email = $settingsInstance->getSetting('gameadminemail', '');
        if ($email === '') {
            exit(1);
        }

        $body = sprintf(
            'Cronjob at %s failed to load common.php: %s',
            $settingsInstance->getSetting('serverurl', ''),
            $e->getMessage()
        );
        $mailResult = Mail::send([$email => $email], $body, 'Cronjob Error', [$email => $email], false, 'text/plain', true);

        if (is_array($mailResult) && ! $mailResult['success']) {
            error_log('Cron notification mail failed: ' . $mailResult['error']);
        } elseif ($mailResult === false) {
            error_log('Cron notification mail failed to send.');
        }

        exit(1);
    }
}

ErrorHandler::register();

$cron_args = $_SERVER['argv'] ?? [];

if (! is_array($cron_args)) { // Handles web-triggered cron runs or register_argc_argv=Off
    if (! defined('CRON_TEST')) {
        error_log('[cron] Cron invoked without CLI arguments; check cron job configuration.');
    }
    $cron_args = [];
} else {
    array_shift($cron_args);
}

if (count($cron_args) < 1) {
    $usage = <<<'TXT'
Usage: php cron.php <execution_bitmask> [force_db]

Provide an integer bitmask combining:
  1  (CRON_NEWDAY)         Run the daily game reset
  2  (CRON_DBCLEANUP)      Perform database maintenance
  4  (CRON_COMMENTCLEANUP) Trim commentary tables
  8  (CRON_CHARCLEANUP)    Remove expired characters
 16  (CRON_REALTIME)       Relay realtime events a page request left behind

Set [force_db] to 1 to force database optimization even if not scheduled.
TXT;

    if (! defined('CRON_TEST')) {
        fwrite(STDERR, $usage . PHP_EOL);
        exit(1);
    }

    echo $usage . PHP_EOL;

    return;
}

// Write in the first argument the style - the defines above will guide your way.
$executionstyle = (int) $cron_args[0];

if (!$result) {
    //ERROR, could not change the directory or directory empty
    $email = $settings->getSetting('gameadminemail', '');
    if ($email === '') {
        if (!defined('CRON_TEST')) {
            exit(0); //well, we can't go further
        }
        return;
    }
    $body = sprintf(
        "Sorry, but the gamedir is not set for your cronjob setup at your game at %s.\n\nPlease correct the error or you will have *NO* server newdays.",
        $settings->getSetting('serverurl', '')
    );
    $mailResult = Mail::send([$email => $email], $body, 'Cronjob Setup Screwed', [$email => $email], false, 'text/plain', true);

    if (is_array($mailResult) && ! $mailResult['success']) {
        error_log('Cron setup warning mail failed: ' . $mailResult['error']);
    } elseif ($mailResult === false) {
        error_log('Cron setup warning mail failed to send.');
    }
    if (!defined('CRON_TEST')) {
        exit(0); //that's it.
    }
    return;
}

/* Prevent execution if no value has been entered... if it is a wrong value, it will still break!*/
if ($result) {
    if ($executionstyle & CRON_NEWDAY) {
        // Only the reset marks the day as done: a run for the relay alone must
        // not keep the first page view of the day from doing it.
        $settings->saveSetting('newdaySemaphore', gmdate('Y-m-d H:i:s'));
        Newday::runOnce();
    }
    if ($executionstyle & CRON_DBCLEANUP) {
        //db optimization every day, I think we should leave it here
        //edit: we may force this issue by setting the second argument to 1 in the commandline
        $force_db = 0;
        if (isset($cron_args[1])) {
            $force_db = (((int)$cron_args[1]) ? 1 : 0);
        }
        if (strtotime($settings->getSetting('lastdboptimize', date('Y-m-d H:i:s', strtotime('-1 day')))) < strtotime('-1 day') || $force_db) {
            Newday::dbCleanup();
        }
    }
    if ($executionstyle & CRON_COMMENTCLEANUP) {
        Newday::commentCleanup();
    }
    if ($executionstyle & CRON_CHARCLEANUP) {
        Newday::charCleanup();
    }
    if (($executionstyle & CRON_REALTIME) && Realtime::enabled()) {
        Relay::drain();
    }
}
