<?php

declare(strict_types=1);

/**
 * Collection of module helper functions migrated from legacy modules.php
 */

namespace Lotgd;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use Lotgd\Settings;
use Lotgd\MySQL\Database;
use Lotgd\Backtrace;
use Lotgd\Forms;
use Lotgd\Sanitize;
use Lotgd\Modules\Installer;
use Lotgd\Util\ScriptName;
use Lotgd\Modules\FailureGuard;
use Lotgd\Modules\HookHandler;
use Lotgd\Modules\ModuleManager;
use Lotgd\Translator;
use Lotgd\DataCache;
use Lotgd\Output;
use Lotgd\Http;
use Lotgd\Nav as Navigation;
use Lotgd\Random;

class Modules
{
    private static array $injectedModules = [1 => [], 0 => []];
    /** @var array<string,array<string,list<string>>> */
    private static array $partialDeclarations = [];
    private static array $modulehookQueries = [];
    private static array $modulePreload = [];
    private static array $blockedModules = [];
    private static array $unblockedModules = [];
    private static bool $blockAllModules = false;

    /**
     * Reset injected module tracking (primarily for tests).
     */
    public static function resetInjectedModules(): void
    {
        self::$injectedModules = [1 => [], 0 => []];
        self::$partialDeclarations = [];
    }

    /**
     * Reset all per-request module state (primarily for tests).
     *
     * Injection results, hook queries, preloads and the block lists are all
     * static and all scoped to a single request in production. Resetting only
     * the injection map left the other five to carry over between tests.
     */
    public static function resetState(): void
    {
        self::resetInjectedModules();
        self::$modulehookQueries = [];
        self::$modulePreload = [];
        self::$blockedModules = [];
        self::$unblockedModules = [];
        self::$blockAllModules = false;
    }

    /**
     * Replace injected module tracking (primarily for tests).
     *
     * @param array<int,array<string,bool>> $modules
     */
    public static function setInjectedModules(array $modules): void
    {
        self::$injectedModules = $modules;
    }

    /**
     * Retrieve injected module tracking (primarily for tests).
     *
     * @return array<int,array<string,bool>>
     */
    public static function getInjectedModules(): array
    {
        return self::$injectedModules;
    }

    /**
     * Reset module hook query cache (primarily for tests).
     */
    public static function clearModulehookQueries(): void
    {
        self::$modulehookQueries = [];
    }

    /**
     * Inject a module into runtime if available.
     *
     * When a stored module's metadata/file timestamp needs updating, wipe its
     * normal and event hooks before rerunning _install(). The callback must
     * redeclare every desired registration; omitted hooks stay removed.
     */
    public static function inject(string $moduleName, bool $force = false, bool $withDb = true): bool
    {
        $force = $force ? 1 : 0;
        $output = Output::getInstance();
        $result = null;

        if (isset(self::$injectedModules[$force][$moduleName])) {
            ModuleManager::setMostRecentModule($moduleName);
            return self::$injectedModules[$force][$moduleName];
        }

        $moduleName = Sanitize::modulenameSanitize($moduleName);
        $modulefilename = "modules/{$moduleName}.php";
        if (file_exists($modulefilename)) {
            Translator::getInstance()->setSchema("module-{$moduleName}");
            if ($withDb) {
                // SELECT *: filehash only exists once its migration ran.
                $sql    = 'SELECT * FROM ' . Database::prefix('modules')
                    . ' WHERE modulename = ' . Database::getDoctrineConnection()->quote($moduleName);
                $result = Database::queryCached($sql, "inject-$moduleName", 3600);
                if (! $force) {
                    if (Database::numRows($result) == 0) {
                        Translator::getInstance()->setSchema();
                        $output->debug(sprintf("`n`3Module `#%s`3 is not installed, but was attempted to be injected.`n", $moduleName));
                        DataCache::getInstance()->massinvalidate();
                        self::$injectedModules[$force][$moduleName] = false;
                        return false;
                    }
                    $row = Database::fetchAssoc($result);
                    if (! $row['active']) {
                        Translator::getInstance()->setSchema();
                        $output->debug(sprintf("`n`3Module `#%s`3 is not active, but was attempted to be injected.`n", $moduleName));
                        self::$injectedModules[$force][$moduleName] = false;
                        return false;
                    }
                }
            }
            require_once $modulefilename;
            ModuleManager::setMostRecentModule($moduleName);

            $installFname   = $moduleName . '_install';
            $uninstallFname = $moduleName . '_uninstall';
            if (! function_exists($installFname) || ! function_exists($uninstallFname)) {
                Translator::getInstance()->setSchema();
                self::$injectedModules[$force][$moduleName] = false;
                return false;
            }

            $info            = '';
            if (! $force) {
                $fname = $moduleName . '_getmoduleinfo';
                $info  = $fname();
                if (! isset($info['requires'])) {
                    $info['requires'] = [];
                }
                if (! is_array($info['requires'])) {
                    $info['requires'] = [];
                }
                if (! isset($info['download'])) {
                    $info['download'] = '';
                }
                if (! isset($info['description'])) {
                    $info['description'] = '';
                }
                if (! self::checkRequirements($info['requires'])) {
                    self::$injectedModules[$force][$moduleName] = false;
                    Translator::getInstance()->setSchema();
                    $output->outputNotl("`n`3Module `#%s`3 does not meet its prerequisites.`n", $moduleName);
                    return false;
                }
            }
            if ($withDb && Database::numRows($result) > 0) {
                if (! isset($row)) {
                    $row = Database::fetchAssoc($result);
                }
                $filemoddate = date('Y-m-d H:i:s', filemtime($modulefilename));
                if (self::onlyTouched($moduleName, $modulefilename, $row, $filemoddate)) {
                    $row['filemoddate'] = $filemoddate;
                } elseif ($row['filemoddate'] == $filemoddate && array_key_exists('filehash', $row) && empty($row['filehash'])) {
                    // Up to date, but from before the column: remember its
                    // content once, so the next deploy finds it unchanged.
                    self::rememberContent($moduleName, $modulefilename, $row);
                    DataCache::getInstance()->invalidatedatacache("inject-$moduleName");
                }
                if ($row['filemoddate'] != $filemoddate || $row['infokeys'] == '' || $row['infokeys'][0] != '|' || $row['version'] == '') {
                    $connection = Database::getDoctrineConnection();
                    $needsUpgrade = false;
                    Action::guardImplicitCommit('Refreshing module ' . $moduleName);
                    $connection->executeStatement('LOCK TABLES ' . Database::prefix('modules') . ' WRITE');
                    try {
                        $sql    = 'SELECT * FROM ' . Database::prefix('modules') . ' WHERE modulename = :modulename';
                        $result = $connection->executeQuery(
                            $sql,
                            ['modulename' => $moduleName],
                            ['modulename' => ParameterType::STRING]
                        );
                        $row    = Database::fetchAssoc($result);
                        if ($row['filemoddate'] != $filemoddate || ! isset($row['infokeys']) || $row['infokeys'] == '' || $row['infokeys'][0] != '|' || $row['version'] == '') {
                            $output->debug("The module $moduleName was found to have updated, upgrading the module now.");
                            if (! is_array($info)) {
                                $fname = $moduleName . '_getmoduleinfo';
                                $info  = $fname();
                                if (! isset($info['download'])) {
                                    $info['download'] = '';
                                }
                                if (! isset($info['version'])) {
                                    $info['version'] = '0.0';
                                }
                                if (! isset($info['description'])) {
                                    $info['description'] = '';
                                }
                            }
                            $keys = '|' . implode('|', array_keys($info)) . '|';
                            $sql = 'UPDATE ' . Database::prefix('modules')
                                . ' SET moduleauthor = :moduleauthor, category = :category, formalname = :formalname,'
                                . ' description = :description, filemoddate = :filemoddate, infokeys = :infokeys,'
                                . ' version = :version, download = :download WHERE modulename = :modulename';
                            $connection->executeStatement(
                                $sql,
                                [
                                    'moduleauthor' => (string) ($info['author'] ?? ''),
                                    'category' => (string) ($info['category'] ?? ''),
                                    'formalname' => (string) ($info['name'] ?? ''),
                                    'description' => (string) ($info['description'] ?? ''),
                                    'filemoddate' => $filemoddate,
                                    'infokeys' => $keys,
                                    'version' => (string) ($info['version'] ?? ''),
                                    'download' => (string) ($info['download'] ?? ''),
                                    'modulename' => $moduleName,
                                ],
                                [
                                    'moduleauthor' => ParameterType::STRING,
                                    'category' => ParameterType::STRING,
                                    'formalname' => ParameterType::STRING,
                                    'description' => ParameterType::STRING,
                                    'filemoddate' => ParameterType::STRING,
                                    'infokeys' => ParameterType::STRING,
                                    'version' => ParameterType::STRING,
                                    'download' => ParameterType::STRING,
                                    'modulename' => ParameterType::STRING,
                                ]
                            );
                            $output->debug($sql);
                            self::rememberContent($moduleName, $modulefilename, $row);
                            $needsUpgrade = true;
                        }
                    } finally {
                        $connection->executeStatement('UNLOCK TABLES');
                    }
                    if ($needsUpgrade) {
                        self::wipeHooks();
                        $fname = $moduleName . '_install';
                        $fname();
                        DataCache::getInstance()->invalidatedatacache("inject-$moduleName");
                    }
                }
            }
            if (! $force && $withDb && isset($row) && is_array($row) && is_array($info)) {
                self::rememberPartial($moduleName, $row, $info);
            }
            Translator::getInstance()->setSchema();
            self::$injectedModules[$force][$moduleName] = true;
            return true;
        }

        $output->output("`n`\$Module '`^%s`\$' (%s) was not found in the modules directory.`0`n", $moduleName, $modulefilename);
        if (ErrorHandler::canShowDetailedErrorToCurrentUser()) {
            $output->outputNotl(Backtrace::show(), true);
        }
        self::$injectedModules[$force][$moduleName] = false;
        return false;
    }

    /**
     * A module file whose modification time changed while its content did
     * not -- every file after a new image, a fresh checkout or a copy. Its
     * stored time is brought up to date and it is not upgraded: no lock, no
     * hooks wiped, no _install(), no caches emptied. Without this, the first
     * pages after a deploy re-ran every module's _install() one by one,
     * each emptying the hook caches the pages before had just built.
     *
     * Only when the module row is otherwise complete and carries the hash
     * of the content it was last upgraded with (column filehash), and no
     * reinstall was asked for.
     *
     * @param array<string,mixed> $row The module's row.
     */
    private static function onlyTouched(string $moduleName, string $modulefilename, array $row, string $filemoddate): bool
    {
        // A reinstall (ModuleManager::reinstall()) asks for the upgrade by
        // setting the time to DATETIME_DATEMIN.
        $currentOrForced = $row['filemoddate'] == $filemoddate || (string) $row['filemoddate'] === DATETIME_DATEMIN;
        $complete = !empty($row['filehash']) && $row['infokeys'] != '' && $row['infokeys'][0] == '|' && $row['version'] != '';
        if ($currentOrForced || !$complete) {
            return false;
        }
        $hash = sha1_file($modulefilename);
        if ($hash === false || !hash_equals((string) $row['filehash'], $hash)) {
            return false;
        }
        Database::getDoctrineConnection()->executeStatement(
            'UPDATE ' . Database::prefix('modules') . ' SET filemoddate = :filemoddate WHERE modulename = :modulename',
            ['filemoddate' => $filemoddate, 'modulename' => $moduleName],
            ['filemoddate' => ParameterType::STRING, 'modulename' => ParameterType::STRING]
        );
        DataCache::getInstance()->invalidatedatacache("inject-$moduleName");

        return true;
    }

    /**
     * The pages of a module that may change in place (runmodule.php):
     * method => allowed `op` values, '' meaning "no op", as the module
     * declares them under its info key `partial`, e.g.
     * `'partial' => ['GET' => ['', 'list'], 'POST' => ['buy']]`.
     *
     * Read from the module's stored row, never from the module itself: the
     * partial decision (PartialMode::preCheck()) is made before any module
     * code runs. Empty for a module that is unknown, inactive or declares
     * nothing, so its pages load in full as before.
     *
     * @return array<string,list<string>>
     */
    public static function partialDeclaration(string $moduleName): array
    {
        if ($moduleName === '' || Sanitize::modulenameSanitize($moduleName) !== $moduleName) {
            return [];
        }
        if (!array_key_exists($moduleName, self::$partialDeclarations)) {
            // The row inject() reads right after, under the same cache key.
            $rows = Database::queryCached(
                'SELECT * FROM ' . Database::prefix('modules')
                    . ' WHERE modulename = ' . Database::getDoctrineConnection()->quote($moduleName),
                "inject-$moduleName",
                3600
            );
            $row = $rows[0] ?? null;
            $declaration = [];
            if (is_array($row) && !empty($row['active']) && isset($row['partial']) && is_string($row['partial'])) {
                $decoded = json_decode($row['partial'], true);
                $declaration = self::normalizePartial($decoded) ?? [];
            }
            self::$partialDeclarations[$moduleName] = $declaration;
        }

        return self::$partialDeclarations[$moduleName];
    }

    /**
     * A `partial` declaration as it is stored: GET and POST only, op values
     * as strings, each once. Null when nothing is left.
     *
     * @return array<string,list<string>>|null
     */
    public static function normalizePartial(mixed $declaration): ?array
    {
        if (!is_array($declaration)) {
            return null;
        }
        $normalized = [];
        foreach ($declaration as $method => $ops) {
            $method = strtoupper((string) $method);
            if (!in_array($method, ['GET', 'POST'], true) || !is_array($ops)) {
                continue;
            }
            $list = [];
            foreach ($ops as $op) {
                if (is_string($op) && !in_array($op, $list, true)) {
                    $list[] = $op;
                }
            }
            if ($list !== []) {
                $normalized[$method] = array_merge($normalized[$method] ?? [], $list);
            }
        }
        ksort($normalized);

        return $normalized === [] ? null : $normalized;
    }

    /**
     * Keep the stored `partial` declaration in step with the module's info,
     * which inject() has read anyway. Writes only when they differ, so a
     * module's declaration arrives with its first use after a deploy,
     * without a reinstall; bin/modules-refresh brings it at start-up.
     *
     * @param array<string,mixed> $row  The module's row.
     * @param array<string,mixed> $info The module's info.
     */
    private static function rememberPartial(string $moduleName, array $row, array $info): void
    {
        if (!array_key_exists('partial', $row)) {
            // Before its migration.
            return;
        }
        $wanted = self::normalizePartial($info['partial'] ?? null);
        $encoded = $wanted === null ? null : (string) json_encode($wanted);
        if ($encoded === (isset($row['partial']) ? (string) $row['partial'] : null)) {
            return;
        }
        Database::getDoctrineConnection()->executeStatement(
            'UPDATE ' . Database::prefix('modules') . ' SET partial = :partial WHERE modulename = :modulename',
            ['partial' => $encoded, 'modulename' => $moduleName],
            ['partial' => $encoded === null ? ParameterType::NULL : ParameterType::STRING, 'modulename' => ParameterType::STRING]
        );
        DataCache::getInstance()->invalidatedatacache("inject-$moduleName");
        unset(self::$partialDeclarations[$moduleName]);
    }

    /**
     * Store the hash of the content a module was just upgraded with, where
     * the column exists (its migration may not have run yet).
     *
     * @param array<string,mixed> $row The module's row.
     */
    private static function rememberContent(string $moduleName, string $modulefilename, array $row): void
    {
        if (!array_key_exists('filehash', $row)) {
            return;
        }
        $hash = sha1_file($modulefilename);
        if ($hash === false) {
            return;
        }
        Database::getDoctrineConnection()->executeStatement(
            'UPDATE ' . Database::prefix('modules') . ' SET filehash = :filehash WHERE modulename = :modulename',
            ['filehash' => $hash, 'modulename' => $moduleName],
            ['filehash' => ParameterType::STRING, 'modulename' => ParameterType::STRING]
        );
    }

    /**
     * Return status bitfield for a module.
     */
    /**
     * Return status bitfield for a module.
     *
     * @param string $moduleName Module short name
     * @param string|false $version Optional version check
     */
    public static function getStatus(string $moduleName, string|false $version = false): int
    {


        $moduleName     = Sanitize::modulenameSanitize($moduleName);
        $modulefilename = "modules/$moduleName.php";
        $status         = MODULE_NO_INFO;
        if (file_exists($modulefilename)) {
            // The same row inject() reads, under the same cache key.
            $sql    = 'SELECT * FROM ' . Database::prefix('modules')
                . ' WHERE modulename = ' . Database::getDoctrineConnection()->quote($moduleName);
            $result = Database::queryCached($sql, "inject-$moduleName", 3600);
            if (Database::numRows($result) > 0) {
                $status = MODULE_INSTALLED;
                $row    = Database::fetchAssoc($result);
                if ($row['active']) {
                    $status |= MODULE_ACTIVE;
                    if (array_key_exists($moduleName, self::$injectedModules[0]) && self::$injectedModules[0][$moduleName]) {
                        $status |= MODULE_INJECTED;
                    }
                    if (array_key_exists($moduleName, self::$injectedModules[1]) && self::$injectedModules[1][$moduleName]) {
                        $status |= MODULE_INJECTED;
                    }
                } else {
                    if (array_key_exists($moduleName, self::$injectedModules[1]) && self::$injectedModules[1][$moduleName]) {
                        $status |= MODULE_INJECTED;
                    }
                }
                if ($version === false) {
                    $status |= MODULE_VERSION_OK;
                } else {
                    if (self::compareVersions($row['version'], $version) < 0) {
                        $status |= MODULE_VERSION_TOO_LOW;
                    } else {
                        $status |= MODULE_VERSION_OK;
                    }
                }
            } else {
                $status = MODULE_NOT_INSTALLED;
            }
        } else {
            $status = MODULE_FILE_NOT_PRESENT;
        }
        return $status;
    }

    /**
     * Determine if a module is active.
     */
    /**
     * Check if a module is active.
     */
    public static function isActive(string $moduleName): bool
    {
        return (bool) (self::getStatus($moduleName) & MODULE_ACTIVE);
    }

    /**
     * Determine if a module is installed optionally checking version.
     */
    /**
     * Determine if a module is installed and optionally verify version.
     *
     * @param string      $moduleName Module short name
     * @param string|false $version    Required version or false
     */
    public static function isInstalled(string $moduleName, string|false $version = false): bool
    {
        $status = self::getStatus($moduleName, $version);
        return (bool) (($status & MODULE_INSTALLED) && ($status & MODULE_VERSION_OK));
    }

    /**
     * Validate module requirements and optionally inject dependencies.
     *
     * @param array $reqs        Module requirements
     * @param bool  $forceinject Inject missing modules if true
     */
    public static function checkRequirements(array $reqs, bool $forceinject = false): bool
    {
        $oldmodule = ModuleManager::getMostRecentModule();
        $result    = true;

        if (! is_array($reqs)) {
            return false;
        }

        foreach ($reqs as $key => $val) {
            if (is_int($key)) {
                [$key, $ver] = array_pad(explode('|', $val), 2, '');
            } else {
                [$ver] = explode('|', $val);
            }
            if (! self::isInstalled($key, $ver)) {
                return false;
            }
            $status = self::getStatus($key);
            if (
                ! (
                    $status & MODULE_INJECTED
                ) && $forceinject
            ) {
                $result = $result && self::inject($key);
            }
        }

        ModuleManager::setMostRecentModule($oldmodule);
        return $result;
    }

    /**
     * Block a module from participating in hooks during the current request.
     *
     * @param string $moduleName Module short name
     */
    public static function block(string $moduleName): void
    {
        self::$blockedModules[$moduleName] = 1;
    }

    /**
     * Allow a previously blocked module to participate in hooks again.
     *
     * @param string $moduleName Module short name
     */
    public static function unblock(string $moduleName): void
    {
        if ($moduleName === true) {
            self::$blockAllModules = false;
            return;
        }
        self::$unblockedModules[$moduleName] = 1;
    }

    /**
     * Check if a module is currently blocked.
     *
     * @param string $moduleName Module short name
     */
    public static function isModuleBlocked(string $moduleName): bool
    {
        return (self::$blockAllModules || (self::$blockedModules[$moduleName] ?? false))
            && !(self::$unblockedModules[$moduleName] ?? false);
    }

    /**
     * Prefetch hook information for a set of hooks.
     *
     * @param array $hookNames List of hook names
     */
    public static function massPrepare(array $hookNames): bool
    {
        sort($hookNames);
        $Pmodules          = Database::prefix('modules');
        $Pmodule_hooks     = Database::prefix('module_hooks');
        $Pmodule_settings  = Database::prefix('module_settings');
        $Pmodule_userprefs = Database::prefix('module_userprefs');

        $module_settings = &ModuleManager::settings();
        $module_prefs    = &ModuleManager::prefs();
        global $session;

        $namesStr = "'" . implode("', '", $hookNames) . "'";
        $sql  = 'SELECT '
            . "$Pmodule_hooks.modulename, $Pmodule_hooks.location, $Pmodule_hooks.hook_callback, $Pmodule_hooks.whenactive"
            . ' FROM ' . $Pmodule_hooks
            . ' INNER JOIN ' . $Pmodules
            . ' ON ' . $Pmodules . '.modulename = ' . $Pmodule_hooks . '.modulename'
            . " WHERE active = 1 AND location IN ($namesStr)"
            . ' ORDER BY '
            . "$Pmodule_hooks.location, $Pmodule_hooks.priority, $Pmodule_hooks.modulename";
        $result = Database::queryCached($sql, 'module_prepare-' . md5(implode('', $hookNames)));

        $moduleNames = [];
        while ($row = Database::fetchAssoc($result)) {
            $moduleNames[$row['modulename']] = $row['modulename'];
            if (!isset(self::$modulePreload[$row['location']])) {
                self::$modulePreload[$row['location']] = [];
                self::$modulehookQueries[$row['location']] = [];
            }
            self::$modulehookQueries[$row['location']][] = $row;
            self::$modulePreload[$row['location']][$row['modulename']] = $row['hook_callback'];
        }

        if ($moduleNames === []) {
            return true;
        }

        $connection = Database::getDoctrineConnection();
        $sql = 'SELECT modulename,setting,value FROM ' . $Pmodule_settings . ' WHERE modulename IN (:moduleNames)';
        $result = $connection->executeQuery(
            $sql,
            ['moduleNames' => array_values($moduleNames)],
            ['moduleNames' => ArrayParameterType::STRING]
        );
        while ($row = Database::fetchAssoc($result)) {
            $module_settings[$row['modulename']][$row['setting']] = $row['value'];
        }

        if (!isset($session['user']['acctid'])) {
            return true;
        }

        $sql = 'SELECT modulename,setting,userid,value FROM ' . $Pmodule_userprefs
            . ' WHERE modulename IN (:moduleNames)'
            . ' AND userid = :userid';
        $result = $connection->executeQuery(
            $sql,
            [
                'moduleNames' => array_values($moduleNames),
                'userid' => (int) $session['user']['acctid'],
            ],
            [
                'moduleNames' => ArrayParameterType::STRING,
                'userid' => ParameterType::INTEGER,
            ]
        );
        while ($row = Database::fetchAssoc($result)) {
            $module_prefs[$row['userid']][$row['modulename']][$row['setting']] = $row['value'];
        }
        return true;
    }

    /**
     * Execute hooks registered for a location.
     */
    public static function hook(string $hookName, array $args = [], bool $allowInactive = false, $only = false)
    {
        global $session;
        $settings = Settings::getInstance();
        $output   = Output::getInstance();
        $nav      = Navigation::getInstance();

        if (defined('IS_INSTALLER') && IS_INSTALLER) {
            return $args;
        }

        $lasthook   = ModuleManager::getCurrentHook();
        ModuleManager::setCurrentHook($hookName);
        static $hookcomment = [];

        if ($args === false) {
            $args = [];
        }
        $active = '';
        if (!$allowInactive) {
            $active = ' ' . Database::prefix('modules') . '.active=1 AND';
        }

        if (!is_array($args)) {
            $where = ModuleManager::getMostRecentModule() ?: ScriptName::current();
            $output->debug("Args parameter to modulehook $hookName from $where is not an array.");
        }

        if (isset($session['user']['superuser']) && ($session['user']['superuser'] & SU_DEBUG_OUTPUT) && !isset($hookcomment[$hookName])) {
            $output->rawOutput("<!--Module Hook: $hookName; allow inactive: " . ($allowInactive ? 'true' : 'false') . '; only this module: ' . ($only !== false ? $only : 'any module'));
            if (!is_array($args)) {
                $arg = $args . ' (NOT AN ARRAY!)';
                $output->rawOutput('  arg: ' . $arg);
            } else {
                foreach ($args as $key => $val) {
                    $arg = $key . ' = ';
                    if (is_array($val)) {
                        $arg .= 'array(' . count($val) . ')';
                    } elseif (is_object($val)) {
                        $arg .= 'object(' . get_class($val) . ')';
                    } else {
                        $arg .= htmlentities(substr((string) $val, 0, 25), ENT_COMPAT, $settings->getSetting('charset', 'UTF-8'));
                    }
                    $output->rawOutput('  arg: ' . $arg);
                }
            }
            $output->rawOutput('  -->');
            $hookcomment[$hookName] = true;
        }

        $result = null;
        if (isset(self::$modulehookQueries[$hookName]) && $allowInactive == false) {
            $result = self::$modulehookQueries[$hookName];
        } else {
            $sql = 'SELECT '
                . Database::prefix('module_hooks') . '.modulename,'
                . Database::prefix('module_hooks') . '.location,'
                . Database::prefix('module_hooks') . '.hook_callback,'
                . Database::prefix('module_hooks') . '.whenactive'
                . ' FROM ' . Database::prefix('module_hooks')
                . ' INNER JOIN ' . Database::prefix('modules')
                . ' ON ' . Database::prefix('modules') . '.modulename = ' . Database::prefix('module_hooks') . '.modulename'
                . " WHERE $active " . Database::prefix('module_hooks') . ".location='$hookName'"
                . ' ORDER BY ' . Database::prefix('module_hooks') . '.priority,'
                . Database::prefix('module_hooks') . '.modulename';
            $result = Database::queryCached($sql, 'hook-' . $hookName);
        }

        if (!is_array($args)) {
            $args = ['bogus_args' => $args];
        }

        $mod = ModuleManager::getMostRecentModule();

        while ($row = Database::fetchAssoc($result)) {
            if ($only !== false && $row['modulename'] != $only) {
                continue;
            }

            if (!array_key_exists($row['modulename'], self::$blockedModules)) {
                self::$blockedModules[$row['modulename']] = false;
            }
            if (!array_key_exists($row['modulename'], self::$unblockedModules)) {
                self::$unblockedModules[$row['modulename']] = false;
            }
            if ((self::$blockAllModules || self::$blockedModules[$row['modulename']]) && !self::$unblockedModules[$row['modulename']]) {
                continue;
            }

            $before = FailureGuard::capture();
            $navsection = $nav->getNavSection();
            try {
                if (self::inject($row['modulename'], $allowInactive)) {
                    $oldnavsection = $nav->getNavSection();
                    Translator::getInstance()->setSchema('module-' . $row['modulename']);

                    if (!array_key_exists('whenactive', $row)) {
                        $row['whenactive'] = '';
                    }
                    $cond = trim($row['whenactive']);
                    if ($cond == '' || self::condition($cond) === true) {
                        $starttime = microtime(true);
                        $res = $args;
                        if (function_exists($row['hook_callback'])) {
                            if (isset($session['user']['superuser']) && ($session['user']['superuser'] & SU_DEBUG_OUTPUT)) {
                                $output->rawOutput('<!-- Hook: ' . $hookName . ' on module ' . $row['hook_callback'] . ' called... -->');
                            }
                            $res = $row['hook_callback']($hookName, $args);
                        } else {
                            trigger_error('Unknown function ' . $row['hook_callback'] . ' for hookname ' . $hookName . ' in module ' . $row['modulename'] . '.', E_USER_WARNING);
                        }
                        $endtime = microtime(true);
                        if (($endtime - $starttime >= 1.00 && isset($session['user']['superuser']) && ($session['user']['superuser'] & SU_DEBUG_OUTPUT))) {
                            $output->debug('Slow Hook (' . round($endtime - $starttime, 2) . 's): ' . $hookName . ' - ' . $row['modulename'] . '`n');
                        }
                        if ($settings->getSetting('debug', 0)) {
                            $sql = 'INSERT INTO ' . Database::prefix('debug')
                                . ' (id, type, category, subcategory, value, date)'
                                . ' VALUES (0, :type, :category, :subcategory, :value, :date)';
                            Database::getDoctrineConnection()->executeStatement(
                                $sql,
                                [
                                    'type' => 'hooktime',
                                    'category' => $hookName,
                                    'subcategory' => (string) $row['modulename'],
                                    'value' => (string) ($endtime - $starttime),
                                    'date' => date('Y-m-d H:i:s'),
                                ],
                                [
                                    'type' => ParameterType::STRING,
                                    'category' => ParameterType::STRING,
                                    'subcategory' => ParameterType::STRING,
                                    'value' => ParameterType::STRING,
                                    'date' => ParameterType::STRING,
                                ]
                            );
                        }

                        if (!is_array($res)) {
                            trigger_error($row['hook_callback'] . ' did not return an array in the module ' . $row['modulename'] . ' for hook ' . $hookName . '.', E_USER_WARNING);
                            $res = $args;
                        }

                        $args = $res;
                        $nav->setNavSection($oldnavsection);
                        Translator::getInstance()->setSchema();
                    }
                }
            } catch (\Throwable $error) {
                // The module is left out, $args stay as they were before it.
                FailureGuard::recover($error, $before, $row['modulename'], 'hook ' . $hookName, $hookName);
                $nav->setNavSection($navsection);
            }
        }

        ModuleManager::setMostRecentModule($mod);
        ModuleManager::setCurrentHook($lasthook);
        return $args;
    }

    /**
     * Retrieve all settings for a module.
     */
    public static function getAllModuleSettings(?string $module = null): array
    {
        $module_settings = &ModuleManager::settings();

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }

        self::loadModuleSettings($module);

        return $module_settings[$module] ?? [];
    }

    /**
     * Fetch a specific module setting value.
     */
    public static function getModuleSetting(string $name, ?string $module = null)
    {
        $module_settings = &ModuleManager::settings();

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }

        self::loadModuleSettings($module);

        if (isset($module_settings[$module][$name])) {
            return $module_settings[$module][$name];
        }

        $info = self::getModuleInfo($module);
        if (isset($info['settings'][$name])) {
            $val = $info['settings'][$name];
            if (is_array($val)) {
                $val = $val[0];
            }
            $x = explode('|', $val);
            if (isset($x[1])) {
                return $x[1];
            }
        }

        return null;
    }

    /**
     * Persist a module setting value.
     */
    public static function setModuleSetting(string $name, $value, ?string $module = null): void
    {
        $module_settings = &ModuleManager::settings();

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }

        self::loadModuleSettings($module);

        $conn = Database::getDoctrineConnection();
        if (isset($module_settings[$module][$name])) {
            $conn->executeStatement(
                'UPDATE ' . Database::prefix('module_settings')
                . ' SET value = :value WHERE modulename = :module AND setting = :setting',
                [
                    'value' => (string) $value,
                    'module' => $module,
                    'setting' => $name,
                ],
                [
                    'value' => ParameterType::STRING,
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                ]
            );
        } else {
            $conn->executeStatement(
                'INSERT INTO ' . Database::prefix('module_settings')
                . ' (modulename, setting, value) VALUES (:module, :setting, :value)',
                [
                    'module' => $module,
                    'setting' => $name,
                    'value' => (string) $value,
                ],
                [
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'value' => ParameterType::STRING,
                ]
            );
        }

        DataCache::getInstance()->invalidatedatacache("modulesettings-$module");
        $module_settings[$module][$name] = $value;
    }

    /**
     * Increment a numeric module setting.
     */
    public static function incrementModuleSetting(string $name, $value = 1, ?string $module = null): void
    {
        $module_settings = &ModuleManager::settings();

        $value = (float) $value;

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }

        self::loadModuleSettings($module);

        $conn = Database::getDoctrineConnection();
        if (isset($module_settings[$module][$name])) {
            $conn->executeStatement(
                'UPDATE ' . Database::prefix('module_settings')
                . ' SET value = value + :value WHERE modulename = :module AND setting = :setting',
                [
                    'value' => $value,
                    'module' => $module,
                    'setting' => $name,
                ],
                [
                    'value' => Types::FLOAT,
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                ]
            );
        } else {
            $conn->executeStatement(
                'INSERT INTO ' . Database::prefix('module_settings')
                . ' (modulename, setting, value) VALUES (:module, :setting, :value)',
                [
                    'module' => $module,
                    'setting' => $name,
                    'value' => (string) $value,
                ],
                [
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'value' => ParameterType::STRING,
                ]
            );
        }

        DataCache::getInstance()->invalidatedatacache("modulesettings-$module");
        $module_settings[$module][$name] = ($module_settings[$module][$name] ?? 0) + $value;
    }

    /**
     * Remove cached module settings for a module.
     */
    public static function clearModuleSettings(?string $module = null): void
    {
        $module_settings = &ModuleManager::settings();

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }

        if (isset($module_settings[$module])) {
            unset($module_settings[$module]);
            DataCache::getInstance()->invalidatedatacache("modulesettings-$module");
        }
    }

    /**
     * Load module settings from the database.
     */
    public static function loadModuleSettings(string $module): void
    {
        $module_settings = &ModuleManager::settings();

        if (!isset($module_settings[$module])) {
            $module_settings[$module] = [];
            $sql    = 'SELECT * FROM ' . Database::prefix('module_settings') . " WHERE modulename='$module'";
            $result = Database::queryCached($sql, "modulesettings-$module");
            while ($row = Database::fetchAssoc($result)) {
                $module_settings[$module][$row['setting']] = $row['value'];
            }
        }
    }

    /**
     * Delete all object preferences for a specific type/id.
     */
    public static function deleteObjPrefs(string $objtype, $objid): void
    {
        /**
         * Normalize object IDs the same way as getObjPref()/setObjPref() so
         * DataCache invalidation keys remain consistent across numeric-string
         * caller inputs (for example "001" versus 1).
         *
         * @var int $objid
         */
        $objid = (int) $objid;

        $sql = 'DELETE FROM ' . Database::prefix('module_objprefs') . ' WHERE objtype = :objtype AND objid = :objid';
        Database::getDoctrineConnection()->executeStatement(
            $sql,
            [
                'objtype' => $objtype,
                'objid'   => $objid,
            ],
            [
                'objtype' => ParameterType::STRING,
                'objid'   => ParameterType::INTEGER,
            ]
        );
        DataCache::getInstance()->massinvalidate("objpref-$objtype-$objid");
    }

    /**
     * Retrieve an object preference.
     */
    public static function getObjPref(string $type, $objid, string $name, ?string $module = null)
    {
        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }

        /** @var int $objid */
        $objid = (int) $objid;
        $cacheKey = "objpref-$type-$objid-$name-$module";
        $cache = DataCache::getInstance();

        /**
         * Keep the legacy objpref cache behavior so repeated reads can be served
         * from DataCache, while SQL safety is enforced at the DBAL query sink.
         *
         * @var array{found:bool,value?:string|null}|false $cachedValue
         */
        $cachedValue = $cache->datacache($cacheKey, 86400);
        if (is_array($cachedValue) && array_key_exists('found', $cachedValue)) {
            return $cachedValue['found'] ? ($cachedValue['value'] ?? null) : null;
        }

        $result = Database::getDoctrineConnection()->executeQuery(
            'SELECT value FROM ' . Database::prefix('module_objprefs')
            . ' WHERE modulename = :module AND objtype = :objtype AND setting = :setting AND objid = :objid',
            [
                'module' => $module,
                'objtype' => $type,
                'setting' => $name,
                'objid' => $objid,
            ],
            [
                'module' => ParameterType::STRING,
                'objtype' => ParameterType::STRING,
                'setting' => ParameterType::STRING,
                'objid' => ParameterType::INTEGER,
            ]
        );
        $row = $result->fetchAssociative();

        if ($row !== false) {
            /** @var string|null $rawValue */
            $rawValue = $row['value'];
            $cache->updatedatacache($cacheKey, ['found' => true, 'value' => $rawValue]);
            return $rawValue;
        }

        $cache->updatedatacache($cacheKey, ['found' => false]);

        $info = self::getModuleInfo($module);
        if (isset($info['prefs-' . $type][$name])) {
            $val = $info['prefs-' . $type][$name];
            if (is_array($val)) {
                $val = $val[0];
            }
            $x = explode('|', $val);
            if (isset($x[1])) {
                self::setObjPref($type, $objid, $name, $x[1], $module);
                return $x[1];
            }
        }

        return null;
    }

    /**
     * Persist an object preference value.
     */
    public static function setObjPref(string $objtype, $objid, string $name, $value, ?string $module = null): void
    {
        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }
        /** @var int $objid */
        $objid = (int) $objid;

        Database::getDoctrineConnection()->executeStatement(
            'REPLACE INTO ' . Database::prefix('module_objprefs')
            . ' (modulename, objtype, setting, objid, value) VALUES (:module, :objtype, :setting, :objid, :value)',
            [
                'module' => $module,
                'objtype' => $objtype,
                'setting' => $name,
                'objid' => $objid,
                'value' => (string) $value,
            ],
            [
                'module' => ParameterType::STRING,
                'objtype' => ParameterType::STRING,
                'setting' => ParameterType::STRING,
                'objid' => ParameterType::INTEGER,
                'value' => ParameterType::STRING,
            ]
        );
        DataCache::getInstance()->invalidatedatacache("objpref-$objtype-$objid-$name-$module");
    }

    /**
     * Increase an object preference value numerically.
     */
    public static function incrementObjPref(string $objtype, $objid, string $name, $value = 1, ?string $module = null): void
    {
        $value = (float) $value;

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }
        /** @var int $objid */
        $objid = (int) $objid;

        $conn = Database::getDoctrineConnection();
        $affected = $conn->executeStatement(
            'UPDATE ' . Database::prefix('module_objprefs')
            . ' SET value = value + :value WHERE modulename = :module AND setting = :setting'
            . ' AND objtype = :objtype AND objid = :objid',
            [
                'value' => $value,
                'module' => $module,
                'setting' => $name,
                'objtype' => $objtype,
                'objid' => $objid,
            ],
            [
                'value' => Types::FLOAT,
                'module' => ParameterType::STRING,
                'setting' => ParameterType::STRING,
                'objtype' => ParameterType::STRING,
                'objid' => ParameterType::INTEGER,
            ]
        );
        if ($affected === 0) {
            $conn->executeStatement(
                'INSERT INTO ' . Database::prefix('module_objprefs')
                . ' (modulename, objtype, setting, objid, value) VALUES (:module, :objtype, :setting, :objid, :value)'
                // An unchanged value reports no affected row either.
                . ' ON DUPLICATE KEY UPDATE value = value + VALUES(value)',
                [
                    'module' => $module,
                    'objtype' => $objtype,
                    'setting' => $name,
                    'objid' => $objid,
                    'value' => (string) $value,
                ],
                [
                    'module' => ParameterType::STRING,
                    'objtype' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'objid' => ParameterType::INTEGER,
                    'value' => ParameterType::STRING,
                ]
            );
        }

        DataCache::getInstance()->invalidatedatacache("objpref-$objtype-$objid-$name-$module");
    }

    /**
     * Delete all user preferences for a user.
     */
    public static function deleteUserPrefs(int $user): void
    {
        $module_prefs = &ModuleManager::prefs();

        Database::getDoctrineConnection()->executeStatement(
            'DELETE FROM ' . Database::prefix('module_userprefs') . ' WHERE userid = :userid',
            ['userid' => $user],
            ['userid' => ParameterType::INTEGER]
        );

        unset($module_prefs[$user]);
        DataCache::getInstance()->massinvalidate("module_userprefs-$user");
    }

    /**
     * Retrieve all module preferences for a user.
     */
    public static function getAllModulePrefs(?string $module = null, ?int $user = null): array
    {
        $module_prefs = &ModuleManager::prefs();
        global $session;

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }
        if ($user === null) {
            $user = $session['user']['acctid'] ?? 0;
        }

        // No need to cast $user to (int) as it is already typed as ?int
        // and PHP's type system ensures it is either null or an integer.


        self::loadModulePrefs($module, $user);

        return $module_prefs[$user][$module] ?? [];
    }

    /**
     * Get a specific module preference value for a user.
     */
    public static function getModulePref(string $name, ?string $module = null, ?int $user = null)
    {
        $module_prefs = &ModuleManager::prefs();
        global $session;

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }
        if ($user === null && isset($session['user']['acctid'])) {
            $user = $session['user']['acctid'];
        }

        if ($user !== null) {
            $user = (int) $user;
        }

        if ($user !== null && isset($module_prefs[$user][$module][$name])) {
            return $module_prefs[$user][$module][$name];
        }

        if ($user !== null) {
            self::loadModulePrefs($module, $user);
        }

        if ($user !== null && isset($module_prefs[$user][$module][$name])) {
            return $module_prefs[$user][$module][$name];
        }

        if (!self::isActive($module)) {
            return null;
        }

        $info = self::getModuleInfo($module);
        if (isset($info['prefs'][$name])) {
            $val = $info['prefs'][$name];
            if (is_array($val)) {
                $val = $val[0];
            }
            $x = explode('|', $val);
            if ($user !== null && isset($x[1])) {
                self::setModulePref($name, $x[1], $module, $user);
                return $x[1];
            }
        }

        return null;
    }

    /**
     * Persist a module preference value for a user.
     */
    public static function setModulePref(string $name, $value, ?string $module = null, ?int $user = null): void
    {
        $module_prefs = &ModuleManager::prefs();
        global $session;

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }
        if ($user === null) {
            $uid = $session['user']['acctid'] ?? 0;
        } else {
            $uid = $user;
        }

        if ($uid !== null) {
            $uid = (int) $uid;
        }

        self::loadModulePrefs($module, $uid);

        if (!$user && !$session['user']['loggedin']) {
            $module_prefs[$uid][$module][$name] = $value;
            return;
        }

        $conn = Database::getDoctrineConnection();
        if (isset($module_prefs[$uid][$module][$name])) {
            $conn->executeStatement(
                'UPDATE ' . Database::prefix('module_userprefs')
                . ' SET value = :value WHERE modulename = :module AND setting = :setting AND userid = :userid',
                [
                    'value' => (string) $value,
                    'module' => $module,
                    'setting' => $name,
                    'userid' => (int) $uid,
                ],
                [
                    'value' => ParameterType::STRING,
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'userid' => ParameterType::INTEGER,
                ]
            );
        } else {
            $conn->executeStatement(
                'INSERT INTO ' . Database::prefix('module_userprefs')
                . ' (modulename, setting, userid, value) VALUES (:module, :setting, :userid, :value)',
                [
                    'module' => $module,
                    'setting' => $name,
                    'userid' => (int) $uid,
                    'value' => (string) $value,
                ],
                [
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'userid' => ParameterType::INTEGER,
                    'value' => ParameterType::STRING,
                ]
            );
        }

        $module_prefs[$uid][$module][$name] = $value;
    }

    /**
     * Increment a numeric module preference value.
     */
    public static function incrementModulePref(string $name, $value = 1, ?string $module = null, ?int $user = null): void
    {
        $module_prefs = &ModuleManager::prefs();
        global $session;

        $value = (float) $value;

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }
        if ($user === null) {
            $uid = $session['user']['acctid'];
        } else {
            $uid = $user;
        }

        if ($uid !== null) {
            $uid = (int) $uid;
        }

        self::loadModulePrefs($module, $uid);

        if (!$session['user']['loggedin'] && !$user) {
            $module_prefs[$uid][$module][$name] = ($module_prefs[$uid][$module][$name] ?? 0) + $value;
            return;
        }

        if (isset($module_prefs[$uid][$module][$name])) {
            Database::getDoctrineConnection()->executeStatement(
                'UPDATE ' . Database::prefix('module_userprefs')
                . ' SET value = value + :value WHERE modulename = :module AND setting = :setting AND userid = :userid',
                [
                    'value' => $value,
                    'module' => $module,
                    'setting' => $name,
                    'userid' => $uid,
                ],
                [
                    'value' => Types::FLOAT,
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'userid' => ParameterType::INTEGER,
                ]
            );
        } else {
            Database::getDoctrineConnection()->executeStatement(
                'INSERT INTO ' . Database::prefix('module_userprefs')
                . ' (modulename,setting,userid,value) VALUES (:module,:setting,:userid,:value)',
                [
                    'module' => $module,
                    'setting' => $name,
                    'userid' => $uid,
                    'value' => (string) $value,
                ],
                [
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'userid' => ParameterType::INTEGER,
                    'value' => ParameterType::STRING,
                ]
            );
        }

        $module_prefs[$uid][$module][$name] = ($module_prefs[$uid][$module][$name] ?? 0) + $value;
    }

    /**
     * Clear a module preference for a user.
     */
    public static function clearModulePref(string $name, ?string $module = null, ?int $user = null): void
    {
        $module_prefs = &ModuleManager::prefs();
        global $session;

        if ($module === null) {
            $module = ModuleManager::getMostRecentModule();
        }
        if ($user === null) {
            $uid = $session['user']['acctid'];
        } else {
            $uid = $user;
        }
        if ($uid !== null) {
            $uid = (int) $uid;
        }

        self::loadModulePrefs($module, $uid);

        if (!$session['user']['loggedin'] && !$user) {
            unset($module_prefs[$uid][$module][$name]);
            return;
        }

        if (isset($module_prefs[$uid][$module][$name])) {
            Database::getDoctrineConnection()->executeStatement(
                'DELETE FROM ' . Database::prefix('module_userprefs')
                . ' WHERE modulename = :module AND setting = :setting AND userid = :userid',
                [
                    'module' => $module,
                    'setting' => $name,
                    'userid' => $uid,
                ],
                [
                    'module' => ParameterType::STRING,
                    'setting' => ParameterType::STRING,
                    'userid' => ParameterType::INTEGER,
                ]
            );
        }

        unset($module_prefs[$uid][$module][$name]);
    }

    /**
     * Load user preferences for a module.
     */
    public static function loadModulePrefs(string $module, ?int $user = null): void
    {
        $module_prefs = &ModuleManager::prefs();
        global $session;

        if ($user === null) {
            $user = $session['user']['acctid'];
        }

        if ($user !== null) {
            $user = (int) $user;
        }

        if (!isset($module_prefs[$user])) {
            $module_prefs[$user] = [];
        }

        if (!isset($module_prefs[$user][$module])) {
            $module_prefs[$user][$module] = [];
            $sql    = 'SELECT setting,value FROM ' . Database::prefix('module_userprefs') . ' WHERE modulename = :module AND userid = :userid';
            $result = Database::getDoctrineConnection()->executeQuery(
                $sql,
                ['module' => $module, 'userid' => (int) $user],
                ['module' => ParameterType::STRING, 'userid' => ParameterType::INTEGER]
            );
            while ($row = Database::fetchAssoc($result)) {
                $module_prefs[$user][$module][$row['setting']] = $row['value'];
            }
        }
    }

    /**
     * Retrieve module information by executing its info function.
     */
    public static function getModuleInfo(string $shortname, bool $withDb = true): array
    {
        $moduleinfo = [];
        $mod        = ModuleManager::getMostRecentModule();

        if (self::inject($shortname, true, $withDb)) {
            $fname = $shortname . '_getmoduleinfo';
            if (function_exists($fname)) {
                Translator::getInstance()->setSchema("module-$shortname");
                $moduleinfo = $fname();
                Translator::getInstance()->setSchema();
                $ns = Translator::translateInline('Not specified', 'common');
                if (!isset($moduleinfo['name'])) {
                    $moduleinfo['name'] = "$ns ($shortname)";
                }
                if (!isset($moduleinfo['category'])) {
                    $moduleinfo['category'] = "$ns ($shortname)";
                }
                if (!isset($moduleinfo['author'])) {
                    $moduleinfo['author'] = "$ns ($shortname)";
                }
                if (!isset($moduleinfo['version'])) {
                    $moduleinfo['version'] = '0.0';
                }
                if (!isset($moduleinfo['download'])) {
                    $moduleinfo['download'] = '';
                }
                if (!isset($moduleinfo['description'])) {
                    $moduleinfo['description'] = '';
                }
            }
            if (!is_array($moduleinfo) || count($moduleinfo) < 2) {
                $mf         = Translator::translateInline('Missing function', 'common');
                $moduleinfo = [
                    'name'        => "$mf ({$shortname}_getmoduleinfo)",
                    'version'     => '0.0',
                    'author'      => "$mf ({$shortname}_getmoduleinfo)",
                    'category'    => "$mf ({$shortname}_getmoduleinfo)",
                    'download'    => '',
                    'description' => '',
                ];
            }
        } else {
            return [];
        }

        ModuleManager::setMostRecentModule($mod);

        if (!isset($moduleinfo['requires'])) {
            $moduleinfo['requires'] = [];
        }

        return $moduleinfo;
    }

    /**
     * Remove all hooks and event hooks for the current module.
     *
     * Core lifecycle cleanup used before automatic upgrades and on uninstall.
     * The module comes from ModuleManager::getMostRecentModule(); this does not
     * wipe registrations belonging to other modules. It removes persistent
     * registrations, not just callbacks/output for the current request.
     */
    public static function wipeHooks(): void
    {
        $module = ModuleManager::getMostRecentModule();

        Database::getDoctrineConnection()->executeStatement(
            'DELETE FROM ' . Database::prefix('module_hooks') . ' WHERE modulename = :module',
            ['module' => $module],
            ['module' => ParameterType::STRING]
        );
        Database::getDoctrineConnection()->executeStatement(
            'DELETE FROM ' . Database::prefix('module_event_hooks') . ' WHERE modulename = :module',
            ['module' => $module],
            ['module' => ParameterType::STRING]
        );

        // Cached hook lists can include multiple modules and survive removal
        // of a registration that _install() no longer adds. Rebuild all hook
        // families, including the current request's preloaded dispatch lists.
        self::$modulehookQueries = [];
        self::$modulePreload = [];
        $cache = DataCache::getInstance();
        $cache->massinvalidate('hook-');
        $cache->massinvalidate('module_prepare');
        $cache->massinvalidate('event-');
    }

    /**
     * Register an event hook for a module.
     *
     * Any existing event hook for the same module and event type is removed
     * first to avoid duplicate entries in the database which would lead to
     * duplicated rows in the developer event list.
     */
    public static function addEventHook(string $type, string $chance): void
    {
        $module = ModuleManager::getMostRecentModule();

        self::dropEventHook($type);

        Database::getDoctrineConnection()->executeStatement(
            'INSERT INTO ' . Database::prefix('module_event_hooks')
            . ' (modulename, event_type, event_chance) VALUES (:module, :eventType, :eventChance)',
            [
                'module' => $module,
                'eventType' => $type,
                'eventChance' => $chance,
            ],
            [
                'module' => ParameterType::STRING,
                'eventType' => ParameterType::STRING,
                'eventChance' => ParameterType::STRING,
            ]
        );
        DataCache::getInstance()->invalidatedatacache("event-$type-0");
        DataCache::getInstance()->invalidatedatacache("event-$type-1");
    }

    /**
     * Remove an existing event hook for the current module.
     *
     * This is called from {@see addEventHook()} before inserting a new hook so
     * the table never contains duplicate rows.
     * Module code should use the registration API in _install(); automatic
     * upgrades remove obsolete hooks through wipeHooks().
     */
    public static function dropEventHook(string $type): void
    {
        $module = ModuleManager::getMostRecentModule();

        Database::getDoctrineConnection()->executeStatement(
            'DELETE FROM ' . Database::prefix('module_event_hooks')
            . ' WHERE modulename = :module AND event_type = :eventType',
            [
                'module' => $module,
                'eventType' => $type,
            ],
            [
                'module' => ParameterType::STRING,
                'eventType' => ParameterType::STRING,
            ]
        );
        DataCache::getInstance()->invalidatedatacache("event-$type-0");
        DataCache::getInstance()->invalidatedatacache("event-$type-1");
    }

    /**
     * Remove one persistent registration for ModuleManager's current module.
     *
     * Used internally by addHookPriority() to replace a registration matching
     * module, location and callback (default: <module>_dohook). Module authors
     * should declare desired hooks in _install() and rely on automatic upgrade
     * cleanup, rather than invoke this helper. Page-specific output suppression
     * belongs in the callback. Kept callable for backward compatibility.
     */
    public static function dropHook(string $hookname, $functioncall = false): void
    {
        $module = ModuleManager::getMostRecentModule();

        if ($functioncall === false) {
            $functioncall = $module . '_dohook';
        }

        Database::getDoctrineConnection()->executeStatement(
            'DELETE FROM ' . Database::prefix('module_hooks')
            . ' WHERE modulename = :module AND location = :location AND hook_callback = :callback',
            [
                'module' => $module,
                'location' => $hookname,
                'callback' => (string) $functioncall,
            ],
            [
                'module' => ParameterType::STRING,
                'location' => ParameterType::STRING,
                'callback' => ParameterType::STRING,
            ]
        );
        DataCache::getInstance()->invalidatedatacache("hook-$hookname");
        DataCache::getInstance()->invalidatedatacache('module_prepare');
    }

    /**
     * Register a hook for the current module at default priority 50.
     *
     * Call from _install(); replaces the same module/location/callback.
     */
    public static function addHook(string $hookname, $functioncall = false, $whenactive = false): void
    {
        self::addHookPriority($hookname, 50, $functioncall, $whenactive);
    }

    /**
     * Register a hook with explicit priority for the current module.
     *
     * Call from _install(); dropHook() replaces only the matching registration.
     * Full obsolete-hook cleanup is handled by the automatic upgrade lifecycle.
     */
    public static function addHookPriority(string $hookname, int $priority = 50, $functioncall = false, $whenactive = false): void
    {
        $module = ModuleManager::getMostRecentModule();

        self::dropHook($hookname, $functioncall);

        if ($functioncall === false) {
            $functioncall = $module . '_dohook';
        }
        if ($whenactive === false) {
            $whenactive = '';
        }

        Database::getDoctrineConnection()->executeStatement(
            'REPLACE INTO ' . Database::prefix('module_hooks')
            . ' (modulename, location, hook_callback, whenactive, priority)'
            . ' VALUES (:module, :location, :callback, :whenactive, :priority)',
            [
                'module' => $module,
                'location' => $hookname,
                'callback' => (string) $functioncall,
                'whenactive' => (string) $whenactive,
                'priority' => $priority,
            ],
            [
                'module' => ParameterType::STRING,
                'location' => ParameterType::STRING,
                'callback' => ParameterType::STRING,
                'whenactive' => ParameterType::STRING,
                'priority' => ParameterType::INTEGER,
            ]
        );
        DataCache::getInstance()->invalidatedatacache("hook-$hookname");
        DataCache::getInstance()->invalidatedatacache('module_prepare');
    }

    /**
     * Acquire a module semaphore using table locking.
     */
    public static function semAcquire(): void
    {
        Action::guardImplicitCommit('module_sem_acquire()');
        Database::getDoctrineConnection()->executeStatement('LOCK TABLES ' . Database::prefix('module_settings') . ' WRITE');
    }

    /**
     * Release a previously acquired semaphore lock.
     */
    public static function semRelease(): void
    {
        Database::getDoctrineConnection()->executeStatement('UNLOCK TABLES');
    }

    /**
     * Collect available events for a given type.
     */
    public static function collectEvents(string $type, bool $allowinactive = false): array
    {
        global $session;

        $active = '';
        $events = [];
        if (!$allowinactive) {
            $active = ' active=1 AND';
        }

        $sql = 'SELECT ' . Database::prefix('module_event_hooks') . '.* FROM ' . Database::prefix('module_event_hooks')
            . ' INNER JOIN ' . Database::prefix('modules') . ' ON ' . Database::prefix('modules') . '.modulename = ' . Database::prefix('module_event_hooks') . '.modulename'
            . " WHERE $active event_type='$type' ORDER BY RAND(" . Random::eRand() . ')';
        $result = Database::queryCached($sql, 'event-' . $type . '-' . ((int) $allowinactive));
        while ($row = Database::fetchAssoc($result)) {
            $before = FailureGuard::capture();
            try {
                ob_start();
                $chance = eval($row['event_chance'] . ';');
                $err    = ob_get_contents();
                ob_end_clean();
            } catch (\Throwable $error) {
                // The event cannot happen; the others can.
                FailureGuard::recover($error, $before, $row['modulename'], 'chance of its ' . $type . ' event');
                $chance = 0;
                $err    = '';
            }
            if ($err > '') {
                Output::getInstance()->debug(['error' => $err, 'Eval code' => $row['event_chance']]);
            }
            if ($chance < 0) {
                $chance = 0;
            }
            if ($chance > 100) {
                $chance = 100;
            }
            if (self::isModuleBlocked($row['modulename'])) {
                $chance = 0;
            }
            $events[] = ['modulename' => $row['modulename'], 'rawchance' => $chance];
        }

        $sum = 0;
        foreach ($events as $event) {
            $sum += $event['rawchance'];
        }
        foreach ($events as $index => $event) {
            if ($sum == 0) {
                $events[$index]['normchance'] = 0;
            } else {
                $events[$index]['normchance'] = round($event['rawchance'] / $sum * 100, 3);
                if ($events[$index]['normchance'] > $event['rawchance']) {
                    $events[$index]['normchance'] = $event['rawchance'];
                }
            }
        }

        return HookHandler::hook('collect-events', $events);
    }

    /**
     * Trigger a module event if the base chance allows.
     */
    public static function moduleEvents(string $eventtype, int $basechance, ?string $baseLink = null): int
    {
        if ($baseLink === null) {
            $baseLink = ScriptName::current() . '.php?';
        }

        $output = Output::getInstance();
        if (Random::eRand(1, 100) <= $basechance) {
            $events = self::collectEvents($eventtype, false);
            $chance = Random::rRand(1, 100);
            // debug("C:" . $chance); return 0; // debugging line from original
            $sum = 0;
            foreach ($events as $event) {
                if ($event['rawchance'] == 0) {
                    continue;
                }
                if ($chance > $sum && $chance <= $sum + $event['normchance']) {
                    $_POST['i_am_a_hack'] = 'true';
                    Translator::getInstance()->setSchema('events');
                    $output->output('`^`c`bSomething Special!`c`b`0');
                    Translator::getInstance()->setSchema();
                    $op = Http::get('op');
                    Http::set('op', '');
                    self::doEvent($eventtype, $event['modulename'], false, $baseLink);
                    Http::set('op', $op);
                    return 1;
                }
                $sum += $event['normchance'];
            }
        }

        return 0;
    }

    /**
     * Execute a specific module event.
     */
    public static function doEvent(string $type, string $module, bool $allowinactive = false, ?string $baseLink = null): void
    {
        global $session;

        if ($baseLink === null) {
            $baseLink = ScriptName::current() . '.php?';
        }

        $mod = ModuleManager::getMostRecentModule();
        $nav = Navigation::getInstance();

        $_POST['i_am_a_hack'] = 'true';
        $before = FailureGuard::capture(true);
        try {
            if (self::inject($module, $allowinactive)) {
                $oldnavsection = $nav->getNavSection();
                Translator::getInstance()->setSchema("module-$module");
                $fname = $module . '_runevent';
                $fname($type, $baseLink);
                Translator::getInstance()->setSchema();
                HookHandler::hook("runevent_$module", ['type' => $type, 'baselink' => $baseLink, 'get' => Http::allGet(), 'post' => Http::allPost()]);
                $nav->setNavSection($oldnavsection);
            }
        } catch (\Throwable $error) {
            FailureGuard::recover($error, $before, $module, $type . ' event');
            // Do not send the player back into the event that just broke.
            $session['user']['specialinc'] = '';
            $session['user']['specialmisc'] = '';
        }

        ModuleManager::setMostRecentModule($mod);
    }

    public static function eventSort($a, $b)
    {
        return strcmp($a['modulename'], $b['modulename']);
    }

    /**
     * Display available events for debugging purposes.
     */
    public static function displayEvents(string $eventtype, $forcescript = false): void
    {
        global $session;

        if (!($session['user']['superuser'] & SU_DEVELOPER)) {
            return;
        }

        if ($forcescript === false) {
            $script = ScriptName::current() . '.php';
        } else {
            $script = $forcescript;
        }

        $events = self::collectEvents($eventtype, true);

        if (!is_array($events) || count($events) == 0) {
            return;
        }

        usort($events, [self::class, 'eventSort']);

        $output = Output::getInstance();
        Translator::getInstance()->setSchema('events');
        $output->output("`n`nSpecial event triggers:`n");
        $name    = Translator::translateInline('Name');
        $rchance = Translator::translateInline('Raw Chance');
        $nchance = Translator::translateInline('Normalized Chance');
        $output->rawOutput("<table cellspacing='1' cellpadding='2' border='0' bgcolor='#999999'>");
        $output->rawOutput("<tr class='trhead'>");
        $output->rawOutput("<td>$name</td><td>$rchance</td><td>$nchance</td><td>Filename</td><td>exists</td>");
        $output->rawOutput('</tr>');
        $i = 0;
        foreach ($events as $event) {
            $output->rawOutput("<tr class='" . ($i % 2 == 0 ? 'trdark' : 'trlight') . "'>");
            $i++;
            $link = '';
            $filename = '';
            $exists = 0;
            $name = $event['modulename'];
            if ($event['modulename']) {
                $link     = 'module-' . $event['modulename'];
                $filename = $event['modulename'] . '.php';
                $fullpath = dirname(__DIR__, 2) . '/modules/' . $filename;
                $exists   = (int) file_exists($fullpath);
            }
            $rlink = "$script?eventhandler=$link";
            $rlink = str_replace('?&', '?', $rlink);
            $first = strpos($rlink, '?');
            $rl1   = substr($rlink, 0, $first + 1);
            $rl2   = substr($rlink, $first + 1);
            $rl2   = str_replace('?', '&', $rl2);
            $rlink = $rl1 . $rl2;
            $output->rawOutput("<td><a href='$rlink'>$name</a></td>");
            Navigation::add('', $rlink);
            $output->rawOutput("<td>{$event['rawchance']}</td>");
            $output->rawOutput("<td>{$event['normchance']}</td>");
            $output->rawOutput("<td>{$filename}</td>");
            $output->rawOutput("<td>{$exists}</td>");
            $output->rawOutput('</tr>');
        }
        $output->rawOutput('</table>');
    }

    /**
     * Build navigation options for the module editor.
     */
    public static function editorNavs(string $like, string $linkprefix): void
    {
        $sql = 'SELECT formalname,modulename,active,category FROM ' . Database::prefix('modules')
            . ' WHERE infokeys LIKE :needle ORDER BY category,formalname';
        $result = Database::getDoctrineConnection()->executeQuery(
            $sql,
            ['needle' => '%|' . $like . '|%'],
            ['needle' => ParameterType::STRING]
        );
        $curcat = '';
        while ($row = Database::fetchAssoc($result)) {
            if ($curcat != $row['category']) {
                $curcat = $row['category'];
                Navigation::add(["%s Modules", $curcat]);
            }
            // Prefix inactive modules with a valid colour code so the name
            // does not start with an unescaped backtick. Without a colour
            // letter the first character of the name would be parsed as one,
            // causing unbalanced HTML tags like `<em>`.
            Navigation::addNotl(($row['active'] ? '' : '`&') . $row['formalname'] . '`0', $linkprefix . $row['modulename']);
        }
    }

    /**
     * Display an editing form for object preferences.
     */
    public static function objprefEdit(string $type, string $module, $id): void
    {
        $info = self::getModuleInfo($module);
        if (count($info['prefs-' . $type]) > 0) {
            $data      = [];
            $msettings = [];
            foreach ($info['prefs-' . $type] as $key => $val) {
                if (is_array($val)) {
                    $v       = $val[0];
                    $x       = explode('|', $v);
                    $val[0]  = $x[0];
                    $x[0]    = $val;
                } else {
                    $x = explode('|', $val);
                }
                $msettings[$key] = $x[0];
                if (isset($x[1])) {
                    $data[$key] = $x[1];
                }
            }
            $sql    = 'SELECT setting, value FROM ' . Database::prefix('module_objprefs')
                . ' WHERE modulename = :module AND objtype = :objtype AND objid = :objid';
            $result = Database::getDoctrineConnection()->executeQuery(
                $sql,
                [
                    'module' => $module,
                    'objtype' => $type,
                    'objid' => (int) $id,
                ],
                [
                    'module' => ParameterType::STRING,
                    'objtype' => ParameterType::STRING,
                    'objid' => ParameterType::INTEGER,
                ]
            );
            while ($row = Database::fetchAssoc($result)) {
                $data[$row['setting']] = $row['value'];
            }
            Translator::getInstance()->setSchema("module-$module");
            Forms::showForm($msettings, $data);
            Translator::getInstance()->setSchema();
        }
    }

    /**
     * Compare two module version strings.
     */
    public static function compareVersions($a, $b): int
    {
        return version_compare($a, $b);
    }

    /**
     * Activate a module, installing it if necessary.
     */
    public static function activate(string $module): bool
    {
        return Installer::activate($module);
    }

    /**
     * Deactivate a module.
     */
    public static function deactivate(string $module): bool
    {
        return Installer::deactivate($module);
    }

    /**
     * Uninstall a module completely.
     */
    public static function uninstall(string $module): bool
    {
        return Installer::uninstall($module);
    }

    /**
     * Install a module optionally forcing re-install.
     */
    public static function install(string $module, bool $force = true): bool
    {
        return Installer::install($module, $force);
    }

    /**
     * Evaluate a PHP condition in module context.
     */
    public static function condition(string $condition): bool
    {
        return Installer::condition($condition);
    }

    /**
     * Get information about installed and uninstalled modules.
     */
    public static function getInstallStatus(bool $withDb = true): array
    {
        return Installer::getInstallStatus($withDb);
    }

    /**
     * Translate a race code to its display name.
     */
    public static function getRaceName($thisuser = true)
    {
        if ($thisuser === true) {
            global $session;
            return Translator::translateInline($session['user']['race'], 'race');
        }
        return Translator::translateInline($thisuser, 'race');
    }
}
