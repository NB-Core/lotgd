<?php

declare(strict_types=1);

/**
 * Centralized error handling utilities.
 */

namespace Lotgd;

use Lotgd\Backtrace;
use Lotgd\BootstrapErrorHandler;
use Lotgd\Sanitize;
use Lotgd\Settings;
use Lotgd\DataCache;
use Lotgd\Translator;
use Lotgd\Output;

class ErrorHandler
{
    /** @var array<string, array<string, true>> Module => failures reported in this request */
    private static array $reportedFailures = [];

    /**
     * Determine whether the current request context can view detailed errors.
     *
     * Security rationale: detailed exception data can expose file paths,
     * internals, and stack details that help attackers. We only reveal it to a
     * privileged megauser, or when an operator has explicitly opted in to
     * showing details to everyone.
     *
     * That opt-in is deliberately *not* the `debug` setting. `debug` turns on
     * page/hook profiling, and its description warns about load only, so an
     * operator switching it on to find a slow page had no reason to expect
     * backtraces to become public at the same time. `show_error_details` says
     * exactly what it does and defaults to off.
     */
    public static function canShowDetailedErrorToCurrentUser(): bool
    {
        global $session;

        $settings = Settings::hasInstance() ? Settings::getInstance() : null;
        $detailsArePublic = $settings instanceof Settings
            ? (bool) $settings->getSetting('show_error_details', 0)
            : false;

        // Publishing error detail is an explicit operator action of its own.
        if ($detailsArePublic) {
            return true;
        }

        $superuserFlags = (int) ($session['user']['superuser'] ?? 0);

        return ($superuserFlags & SU_MEGAUSER) === SU_MEGAUSER;
    }

    /**
     * Render a fatal error message in a simple HTML page.
     *
     * @param string $message   Error text to display
     * @param string $file      Originating filename
     * @param int    $line      Line number of the error
     * @param string $backtrace HTML representation of the stack trace
     */
    public static function renderError(string $message, string $file, int $line, string $backtrace): void
    {
        if ('cli' !== PHP_SAPI && !headers_sent()) {
            http_response_code(500);
        }
        echo "<!DOCTYPE html>\n";
        echo "<html lang='en'><head>\n";
        echo "<meta charset='UTF-8'>\n";
        echo "<title>Application Error</title>\n";
        echo "<style>body{background:#000;color:#fff;font-family:sans-serif;padding:20px;}a{color:#fff;}pre{background:#111;padding:10px;overflow:auto;}</style>\n";
        echo "</head><body>\n";
        echo "<h1>Application Error</h1>\n";

        if (self::canShowDetailedErrorToCurrentUser()) {
            echo sprintf('<p>%s</p>', htmlentities($message, ENT_COMPAT));
            echo sprintf('<p>in <b>%s</b> at <b>%s</b></p>', htmlentities($file, ENT_COMPAT), $line);
            echo $backtrace;
        } else {
            // Public output intentionally avoids raw exception details.
            echo sprintf(
                '<p>%s</p>',
                htmlentities((string) Translator::translateInline(
                    'An unexpected error occurred. Please try again later.',
                    'errorhandler'
                ), ENT_COMPAT)
            );
        }

        echo "<p>If the problem persists, please <a href='/petition.php'>submit a petition</a>.</p>\n";
        echo "</body></html>";
    }

    /**
     * Default PHP error handler that displays debug output and sends notifications.
     *
     * @param int    $errno     PHP error level constant
     * @param string $errstr    Error message
     * @param string $errfile   File the error originated from
     * @param int    $errline   Line in the file the error originated from
     * @return void
     */
    public static function handleError(int $errno, string $errstr, string $errfile, int $errline): void
    {
        global $session;
        static $inErrorHandler = 0;

        // Modern PHP may retain a nonzero restricted mask inside an @-suppressed operation,
        // so suppression must be checked against the severity currently being handled.
        if ((error_reporting() & $errno) === 0) {
            return;
        }
        $settings = Settings::hasInstance() ? Settings::getInstance() : null;
        $output   = Output::getInstance();
        $inErrorHandler++;
        if ($inErrorHandler > 1) {
            if (self::canShowDetailedErrorToCurrentUser()) {
                echo "PHP ERROR: \"$errstr\"<br>in <b>$errfile</b> at <b>$errline</b>.  Additionally this occurred while within logd_error_handler().<br>";
            }
            error_log("PHP ERROR: \"$errstr\" in $errfile at $errline (recursive error handler)");
            $inErrorHandler--;
            return;
        }
        switch ($errno) {
            case E_NOTICE:
            case E_USER_NOTICE:
                $showNotices = $settings instanceof Settings
                    ? $settings->getSetting('show_notices', 0)
                    : 0;
                if ($showNotices && ($session['user']['superuser'] & SU_SHOW_PHPNOTICE)) {
                    $output->debug("PHP Notice: \"$errstr\"<br>in <b>$errfile</b> at <b>$errline</b>.", true);
                }
                break;
            case E_WARNING:
            case E_USER_WARNING:
                Translator::getInstance()->setSchema('errorhandler');
                // Notices above are gated on SU_SHOW_PHPNOTICE; a warning carries the
                // same file paths and must not be forced onto every visitor's page.
                $output->debug(
                    sprintf('PHP Warning: "%s" in %s at %s.', $errstr, $errfile, $errline),
                    self::canShowDetailedErrorToCurrentUser()
                );
                Translator::getInstance()->setSchema();
                if (isset($session['user']['superuser']) && ($session['user']['superuser'] & SU_DEBUG_OUTPUT) == SU_DEBUG_OUTPUT) {
                    $backtrace = Backtrace::show();
                    $output->rawOutput($backtrace);
                } else {
                    $backtrace = '';
                }
                if ($settings instanceof Settings && ! empty($settings->getSetting('notify_on_warn', 0))) {
                    self::errorNotify($errno, $errstr, $errfile, $errline, $backtrace);
                }
                break;
            case E_ERROR:
            case E_USER_ERROR:
                $backtrace = Backtrace::show();
                self::renderError($errstr, $errfile, $errline, $backtrace);
                if ($settings instanceof Settings && ! empty($settings->getSetting('notify_on_error', 0))) {
                    self::errorNotify($errno, $errstr, $errfile, $errline, $backtrace);
                }
                die();
                break;
        }
        $inErrorHandler--;
    }

    /**
     * Translate a PHP error number into a readable label.
     */
    private static function errorLabel(int $errno): string
    {
        return match ($errno) {
            E_ERROR, E_USER_ERROR => 'Error',
            E_WARNING, E_USER_WARNING => 'Warning',
            E_NOTICE, E_USER_NOTICE => 'Notice',
            default => 'Unknown',
        };
    }

    /**
     * Send an e-mail notification about a PHP error.
     *
     * The progress messages this method emits (which address is being notified,
     * the throttle state, the cached error map) are operator plumbing: they name
     * the game's notification addresses and its recent failure history. They go
     * through Output::debug() *without* the force flag so they stay behind
     * SU_DEBUG_OUTPUT, whatever triggered the notification.
     *
     * @param int   $errno     PHP error level
     * @param mixed $errstr    Error message
     * @param string $errfile  File in which the error occurred
     * @param int    $errline  Line number of the error
     * @param string $backtrace HTML stack trace
     * @return void
     */
    public static function errorNotify(int $errno, $errstr, string $errfile, int $errline, string $backtrace): void
    {
        global $session;
        if (! Settings::hasInstance()) {
            return;
        }

        try {
            $settings = Settings::getInstance();
        } catch (\Throwable $exception) {
            self::logBootstrapFailure(
                'Error notification skipped: unable to bootstrap Settings singleton.',
                $exception
            );

            return;
        }

        $output   = Output::getInstance();
        
        $msg = is_string($errstr) ? $errstr : json_encode($errstr);
        if (strlen($msg) <= 0) {
            return;
        }

        $addressList = (string) $settings->getSetting('notify_address', '');
        $sendto = array_filter(array_map('trim', explode(';', $addressList)));
        if (empty($sendto)) {
            $sendto = [$settings->getSetting('gameadminemail', 'postmaster@localhost')];
        }

        $howoften = (int) $settings->getSetting('notify_every', 30);
        $data = DataCache::getInstance()->datacache('error_notify', 86400);
        if (!is_array($data)) {
            $data = ['firstrun' => false, 'errors' => []];
            if (
                $settings->getSetting('usedatacache', 0)
                && !DataCache::getInstance()->updatedatacache('error_notify', $data)
            ) {
                error_log('Unable to write datacache for error_notify');
            }
        } else {
            if (!isset($data['errors']) || !is_array($data['errors'])) {
                $data['errors'] = [];
            }
            if (!array_key_exists('firstrun', $data)) {
                $data['firstrun'] = false;
            }
        }
        $doNotice = false;
        if (!array_key_exists($msg, $data['errors'])) {
            $doNotice = true;
        } elseif (strtotime('now') - ($data['errors'][$msg]) > $howoften * 60) {
            $doNotice = true;
        }
        if (!isset($data['firstrun'])) {
            $data['firstrun'] = false;
        }
        if ($data['firstrun']) {
            $output->debug('First run, not notifying users.');
        } else {
            if ($doNotice) {
                $userstr = '';
                if ($session && isset($session['user']['name']) && isset($session['user']['acctid'])) {
                    $userstr = 'Error triggered by user ' . $session['user']['name'] . ' (' . $session['user']['acctid'] . ")\n";
                }
                $label = self::errorLabel($errno);
                $hostname = $_SERVER['HTTP_HOST'] ?? 'CLI execution – hostname unavailable';
                $plain_text = "Host: $hostname\nType: $label\n$userstr$msg in $errfile ($errline)\n" . Sanitize::sanitizeHtml($backtrace);
                $html_text = "<html><body>Host: $hostname<br>Type: $label<br>$msg in $errfile ($errline)<hr>$backtrace</body></html>";
                $subject = sprintf('LotGD %s on %s', $label, $hostname);
                $body = $html_text;
                foreach ($sendto as $email) {
                    $output->debug("Notifying $email of this error.");
                    $admin = $settings->getSetting('gameadminemail', 'postmaster@localhost');
                    $from = [$admin => $admin];
                    try {
                        $mailResult = \Lotgd\Mail::send([
                            $email => $email,
                        ], $body, $subject, $from, false, 'text/html', true);
                    } catch (\Throwable $exception) {
                        self::logBootstrapFailure(
                            'Mail notification skipped: unable to bootstrap mail transport.',
                            $exception
                        );
                        $output->debug(
                            'Mail notification skipped: unable to bootstrap mail transport.'
                        );

                        return;
                    }

                    if (is_array($mailResult) && ! $mailResult['success']) {
                        $output->debug('Mail notification failed: ' . $mailResult['error']);
                    } elseif ($mailResult === false) {
                        $output->debug('Mail notification failed: delivery returned false.');
                    }
                }
                $data['errors'][$msg] = strtotime('now');
            } else {
                $output->debug('Not notifying users for this error, it\'s only been ' . round((strtotime('now') - $data['errors'][$msg]) / 60, 2) . ' minutes.');
            }
        }
        if (
            $settings->getSetting('usedatacache', 0)
            && ! DataCache::getInstance()->updatedatacache('error_notify', $data)
        ) {
            error_log('Unable to write datacache for error_notify');
        }
        $output->debug($data);
    }

    /**
     * Persist bootstrap failures to the dedicated log file.
     */
    private static function logBootstrapFailure(string $message, \Throwable $exception): void
    {
        BootstrapErrorHandler::log(sprintf(
            '%s %s%s%s',
            $message,
            $exception->getMessage(),
            PHP_EOL,
            $exception->getTraceAsString()
        ));
    }

    /**
     * Handle uncaught exceptions.
     *
     * @param \Throwable $exception Exception instance
     * @return void
     */
    public static function handleException(\Throwable $exception): void
    {
        $trace = Backtrace::show($exception->getTrace());
        self::renderError($exception->getMessage(), $exception->getFile(), $exception->getLine(), $trace);
        self::notifyException($exception, $exception->getMessage(), $trace);
    }

    /**
     * Send the notification mail for an exception, when the operator wants one.
     */
    private static function notifyException(\Throwable $exception, string $message, string $trace): void
    {
        $settings = Settings::hasInstance() ? Settings::getInstance() : null;
        if ($settings instanceof Settings && (bool) $settings->getSetting('notify_on_error', 0)) {
            self::errorNotify(E_ERROR, $message, $exception->getFile(), $exception->getLine(), $trace);
        }
    }

    /**
     * Report a module that threw in a hook or an event while the page goes on.
     *
     * Everyone gets one short line per module that names it. Whoever may see
     * error details (canShowDetailedErrorToCurrentUser()) also gets what the
     * "Application Error" page would have shown, inside the page. The failure
     * goes to the PHP error log and, with notify_on_error, out by mail.
     *
     * @param string $where What the module was doing ("hook village")
     */
    public static function reportModuleFailure(string $module, string $where, \Throwable $exception): void
    {
        // A broken module may throw in every hook of a page: once is enough.
        $fingerprint = implode('|', [$module, get_class($exception), $exception->getFile(), $exception->getLine()]);
        if (isset(self::$reportedFailures[$module][$fingerprint])) {
            return;
        }
        $firstOfModule = !isset(self::$reportedFailures[$module]);
        self::$reportedFailures[$module][$fingerprint] = true;

        $message = sprintf('Module %s failed (%s): %s', $module, $where, $exception->getMessage());
        error_log(sprintf('%s: %s in %s:%d', get_class($exception), $message, $exception->getFile(), $exception->getLine()));

        // Reporting must never be what breaks the page after all.
        try {
            $output = Output::getInstance();
            if ($firstOfModule) {
                Translator::getInstance()->setSchema('errorhandler');
                $output->output("`n`\$`bAn error occurred in the module '%s'.`b`0`n", $module);
                Translator::getInstance()->setSchema();
            }

            $trace = Backtrace::show($exception->getTrace());
            if (self::canShowDetailedErrorToCurrentUser()) {
                $output->rawOutput(sprintf(
                    "<div class='debug'><b>Application Error</b> (%s)<br>%s: %s<br>in <b>%s</b> at <b>%d</b>%s</div>",
                    htmlentities($where, ENT_QUOTES),
                    htmlentities(get_class($exception), ENT_QUOTES),
                    htmlentities($exception->getMessage(), ENT_QUOTES),
                    htmlentities($exception->getFile(), ENT_QUOTES),
                    $exception->getLine(),
                    $trace
                ));
            }
            self::notifyException($exception, $message, $trace);
        } catch (\Throwable $reportError) {
            error_log('Reporting the failure of module ' . $module . ' failed: ' . $reportError->getMessage());
        }
    }

    /**
     * Forget which failures were reported (for tests).
     */
    public static function resetReportedFailures(): void
    {
        self::$reportedFailures = [];
    }

    /**
     * Catch fatal errors on shutdown.
     *
     * @return void
     */
    public static function fatalShutdown(): void
    {
        $error = error_get_last();
        if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            $trace = Backtrace::show();
            self::renderError($error['message'], $error['file'], $error['line'], $trace);
        }
    }

    /**
     * Register the handlers with PHP.
     *
     * @return void
     */
    public static function register(): void
    {
        set_error_handler([self::class, 'handleError']);
        set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'fatalShutdown']);
    }
}
