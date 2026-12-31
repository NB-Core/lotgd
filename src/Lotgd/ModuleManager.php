<?php

declare(strict_types=1);

namespace Lotgd;

use Doctrine\DBAL\ParameterType;
use Lotgd\MySQL\Database;
use Lotgd\Modules\Installer;
use Lotgd\DataCache;
use Lotgd\Modules;
use Lotgd\GameLog;
use Lotgd\Sanitize;

class ModuleManager
{
    /**
     * Return list of installed modules optionally filtered by category.
     *
     * @param string|null $category  Filter results by category
     * @param string      $sortBy    Column to sort by
     * @param bool        $ascending Sort order
     *
     * @return array<string,mixed>[] List of installed modules
     */
    public static function listInstalled(?string $category = null, string $sortBy = 'installdate', bool $ascending = false): array
    {
        $sql = 'SELECT * FROM ' . Database::prefix('modules');
        $params = [];
        $types = [];
        if ($category !== null) {
            $sql .= ' WHERE category = :category';
            $params['category'] = $category;
            $types['category'] = ParameterType::STRING;
        }
        $sql .= ' ORDER BY ' . $sortBy . ' ' . ($ascending ? 'ASC' : 'DESC');
        $conn = Database::getDoctrineConnection();
        $result = $conn->executeQuery($sql, $params, $types);
        $modules = [];
        while ($row = $result->fetchAssociative()) {
            $modules[] = $row;
        }
        return $modules;
    }

    /**
     * Retrieve all uninstalled modules.
     *
     * @return array<string> List of module names
     */
    public static function listUninstalled(): array
    {
        $status = Installer::getInstallStatus(true);
        return $status['uninstalledmodules'] ?? [];
    }

    /**
     * Get the categories of installed modules.
     *
     * @return array<string,int> Mapping of category name to count
     */
    public static function getInstalledCategories(): array
    {
        $status = Installer::getInstallStatus(true);
        return $status['installedcategories'] ?? [];
    }

    /**
     * Install a module.
     *
     * @return bool True on success
     */
    public static function install(string $module): bool
    {
        global $session;
        if (Installer::install($module)) {
            DataCache::getInstance()->massinvalidate('hook');
            DataCache::getInstance()->massinvalidate('module-prepare');
        DataCache::getInstance()->massinvalidate('event-');
            GameLog::log(
                "Module {$module} installed",
                GameLog::CATEGORY_MODULES,
                false,
                $session['user']['acctid'] ?? 0
            );

            return true;
        }

        return false;
    }

    /**
     * Uninstall a module.
     *
     * @return bool True on success
     */
    public static function uninstall(string $module): bool
    {
        global $session;
        if (Installer::uninstall($module)) {
            DataCache::getInstance()->massinvalidate('hook');
            DataCache::getInstance()->massinvalidate('module-prepare');
        DataCache::getInstance()->massinvalidate('event-');
            DataCache::getInstance()->invalidatedatacache("inject-$module");
            GameLog::log(
                "Module {$module} uninstalled",
                GameLog::CATEGORY_MODULES,
                false,
                $session['user']['acctid'] ?? 0
            );

            return true;
        }

        return false;
    }

    /**
     * Activate a module.
     */
    public static function activate(string $module): bool
    {
        global $session;
        $res = Installer::activate($module);
        DataCache::getInstance()->invalidatedatacache("inject-$module");
        DataCache::getInstance()->massinvalidate('hook');
        DataCache::getInstance()->massinvalidate('module-prepare');
        DataCache::getInstance()->massinvalidate('event-');
        Modules::inject($module, true);

        if ($res) {
            GameLog::log(
                "Module {$module} activated",
                GameLog::CATEGORY_MODULES,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        return $res;
    }

    /**
     * Deactivate a module.
     */
    public static function deactivate(string $module): bool
    {
        global $session;
        $res = Installer::deactivate($module);
        DataCache::getInstance()->invalidatedatacache("inject-$module");
        DataCache::getInstance()->massinvalidate('module-prepare');
        DataCache::getInstance()->massinvalidate('event-');

        if ($res) {
            GameLog::log(
                "Module {$module} deactivated",
                GameLog::CATEGORY_MODULES,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        return $res;
    }

    /**
     * Force a module to reinstall.
     */
    public static function reinstall(string $module): bool
    {
        global $session;
        $normalized = Sanitize::modulenameSanitize($module);

        if ($normalized !== $module) {
            return false;
        }

        $conn = Database::getDoctrineConnection();
        $sql = 'UPDATE ' . Database::prefix('modules') . ' SET filemoddate = :filemoddate WHERE modulename = :modulename';
        $conn->executeStatement($sql, [
            'filemoddate' => DATETIME_DATEMIN,
            'modulename'  => $normalized,
        ]);

        $module = $normalized;
        DataCache::getInstance()->invalidatedatacache("inject-$module");
        DataCache::getInstance()->massinvalidate('hook');
        DataCache::getInstance()->massinvalidate('module-prepare');
        DataCache::getInstance()->massinvalidate('event-');
        Modules::inject($module, true);
        GameLog::log(
            "Module {$module} reinstalled",
            GameLog::CATEGORY_MODULES,
            false,
            $session['user']['acctid'] ?? 0
        );

        return true;
    }

    /**
     * Force remove a module without requiring the module file.
     */
    public static function forceUninstall(string $module): bool
    {
        global $session;
        if (Installer::forceUninstall($module)) {
            DataCache::getInstance()->massinvalidate('hook');
            DataCache::getInstance()->massinvalidate('module-prepare');
        DataCache::getInstance()->massinvalidate('event-');
            DataCache::getInstance()->invalidatedatacache("inject-$module");
            GameLog::log(
                "Module {$module} force-uninstalled",
                GameLog::CATEGORY_MODULES,
                false,
                $session['user']['acctid'] ?? 0
            );

            return true;
        }

        return false;
    }
}
