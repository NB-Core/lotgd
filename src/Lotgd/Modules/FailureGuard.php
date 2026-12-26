<?php

declare(strict_types=1);

namespace Lotgd\Modules;

use Lotgd\Action;
use Lotgd\ErrorHandler;
use Lotgd\MySQL\Database;
use Lotgd\Nav;
use Lotgd\Output;
use Lotgd\Translator;

/**
 * Keeps a module that throws in a hook or an event from taking the page down.
 *
 * capture() remembers the request state before the module runs. When the module
 * throws, recover() puts that state back, so its half-done work (text, the
 * player's gold, open buffers) does not reach the page or the account, and has
 * ErrorHandler report the failure. The page then goes on without the module.
 *
 * Only the state of this request is put back: what the module already wrote to
 * the database (preferences, news) stays, as it did when the page died.
 */
final class FailureGuard
{
    /**
     * Hooks whose answer is a permission, a check or a step that must not be
     * skipped. Going on without the module would let through what it exists to
     * stop (two-factor login, a mute, a private room) or lose data for good, so
     * here the error reaches the caller: the core page ends. When a module
     * fired the hook, that module is left out, before it does what it asked for.
     */
    public const CRITICAL_HOOKS = [
        'addpetition',
        'blockcommentarea',
        'check-create',
        'check-login',
        'check_su_access',
        'clan-setrank',
        'delete_character',
        'dk-preserve',
        'donation_adjustments',
        'everyhit',
        'header-mail',
        'insertcomment',
        'newday-intercept',
        'player-login',
        'pre-login',
        'process-createclan',
        'pvpmodifytargets',
        'rawsql-execphp',
        'rawsql-execsql',
        'validateprefs',
        'validatesettings',
    ];

    /**
     * @param bool $withNav Also remember the navigation. Only events need it:
     *                      their links lead back into the event that is gone.
     *
     * @return array<string,mixed>
     */
    public static function capture(bool $withNav = false): array
    {
        global $session, $companions;

        return [
            'session' => array_intersect_key(
                is_array($session ?? null) ? $session : [],
                ['user' => true, 'bufflist' => true]
            ),
            'companions' => $companions ?? null,
            'module' => ModuleManager::getMostRecentModule(),
            'hook' => ModuleManager::getCurrentHook(),
            'schema' => Translator::captureNamespace(),
            'output' => Output::getInstance()->capture(),
            'buffers' => ob_get_level(),
            'nav' => $withNav ? Nav::capture() : null,
        ];
    }

    /**
     * Undo what the module left behind and report its failure, or rethrow the
     * error where the page must not go on.
     *
     * @param array<string,mixed> $state From capture()
     * @param string              $where What ran, for the report ("hook village")
     *
     * @throws \Throwable
     */
    public static function recover(\Throwable $error, array $state, string $module, string $where, string $hook = ''): void
    {
        global $session, $companions;

        if (self::mustPropagate($hook)) {
            throw $error;
        }

        // ob_end_clean() fails on a buffer opened as not removable: leave that one.
        while (ob_get_level() > $state['buffers'] && ob_end_clean()) {
            continue;
        }
        foreach ($state['session'] as $key => $value) {
            $session[$key] = $value;
        }
        $companions = $state['companions'];
        ModuleManager::setMostRecentModule($state['module']);
        ModuleManager::setCurrentHook($state['hook']);
        Translator::restoreNamespace($state['schema']);
        Output::getInstance()->restore($state['output']);
        if ($state['nav'] !== null) {
            Nav::restore($state['nav']);
        }

        ErrorHandler::reportModuleFailure($module, $where, $error);
    }

    /**
     * Whether the error has to end the page: in a critical hook, and inside an
     * open transaction, which has to be rolled back by whoever opened it.
     */
    private static function mustPropagate(string $hook): bool
    {
        if (in_array($hook, self::CRITICAL_HOOKS, true) || Action::isRunning()) {
            return true;
        }

        try {
            return Database::getDoctrineConnection()->isTransactionActive();
        } catch (\Throwable) {
            // No connection, so no transaction either.
            return false;
        }
    }
}
