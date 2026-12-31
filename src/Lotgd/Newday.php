<?php

declare(strict_types=1);

namespace Lotgd;

use Doctrine\DBAL\ParameterType;
use Lotgd\Translator;
use Lotgd\MySQL\Database;
use Lotgd\GameLog;
use Lotgd\ExpireChars;
use Lotgd\Modules\HookHandler;
use Lotgd\DataCache;
use Lotgd\Settings;
use Lotgd\Output;
use Lotgd\Nav as Navigation;
use Lotgd\Http;
use Lotgd\PageParts;

class Newday
{
    public static function dbCleanup(): void
    {
        global $session;
        Action::guardImplicitCommit('Newday::dbCleanup()');
        Settings::getInstance()->saveSetting("lastdboptimize", date("Y-m-d H:i:s"));
        // Fetch all table names at once to avoid leaving an unbuffered
        // result active which can cause "Cannot execute queries while other
        // unbuffered queries are active" errors with PDO MySQL.
        $conn = Database::getDoctrineConnection();
        $rows = $conn->fetchAllAssociative('SHOW TABLES');

        $tables = [];
        $start = microtime(true);
        foreach ($rows as $row) {
            foreach ($row as $val) {
                // OPTIMIZE TABLE returns a result set in MySQL. We explicitly
                // consume and free that result before issuing any further SQL
                // to avoid SQLSTATE[HY000]: 2014 from unbuffered cursor carryover.
                $result = $conn->executeQuery('OPTIMIZE TABLE ' . $conn->quoteIdentifier((string) $val));
                $result->fetchAllAssociative();
                $result->free();
                $tables[] = $val;
            }
        }
        $time = round(microtime(true) - $start, 2);
        GameLog::log(
            'Optimized tables: ' . join(', ', $tables) . " in $time seconds.",
            GameLog::CATEGORY_MAINTENANCE,
            false,
            $session['user']['acctid'] ?? 0
        );
    }

    public static function commentCleanup(): void
    {
        global $session;
        $settings = Settings::getInstance();
        $connection = Database::getDoctrineConnection();

        $timestamp = self::calculateExpirationTimestamp('2 month');
        $affectedRows = $connection->executeStatement(
            'DELETE FROM ' . Database::prefix('referers') . ' WHERE last < :timestamp',
            ['timestamp' => $timestamp],
            ['timestamp' => ParameterType::STRING]
        );
        GameLog::log(
            'Deleted ' . $affectedRows . ' records from ' . Database::prefix('referers') . " older than $timestamp.",
            GameLog::CATEGORY_MAINTENANCE,
            false,
            $session['user']['acctid'] ?? 0
        );

        $moveCutoff = date('Y-m-d H:i:s', strtotime('now'));
        try {
            $movedToArchive = $connection->executeStatement(
                'INSERT IGNORE INTO ' . Database::prefix('debuglog_archive') .
                ' SELECT * FROM ' . Database::prefix('debuglog') . ' WHERE date < :timestamp',
                ['timestamp' => $moveCutoff],
                ['timestamp' => ParameterType::STRING]
            );
            $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('debuglog') . ' WHERE date < :timestamp',
                ['timestamp' => $moveCutoff],
                ['timestamp' => ParameterType::STRING]
            );

            $purgeCutoff = self::calculateExpirationTimestamp($settings->getSetting('expiredebuglog', 18) . ' days');
            $expiredArchiveRows = 0;
            if ($settings->getSetting('expiredebuglog', 18) > 0) {
                $expiredArchiveRows = $connection->executeStatement(
                    'DELETE FROM ' . Database::prefix('debuglog_archive') . ' WHERE date < :timestamp',
                    ['timestamp' => $purgeCutoff],
                    ['timestamp' => ParameterType::STRING]
                );
            }

            GameLog::log(
                'Moved ' . $movedToArchive . ' from ' . Database::prefix('debuglog') . ' to ' . Database::prefix('debuglog_archive')
                . " older than $moveCutoff. Purged $expiredArchiveRows archived rows older than $purgeCutoff.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        } catch (\Exception $e) {
            GameLog::log(
                'Problems with moving the debuglog to the archive: ' . $e->getMessage(),
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0,
                GameLog::SEVERITY_ERROR
            );
        }

        // 0 keeps mail forever, like expirecontent.
        if ((int) $settings->getSetting('oldmail', 14) > 0) {
            $timestamp = self::calculateExpirationTimestamp($settings->getSetting('oldmail', 14) . ' days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('mail') . ' WHERE sent < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('mail') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
            DataCache::getInstance()->massinvalidate('mail');
        }

        if ((int) $settings->getSetting('expirecontent', 180) > 0) {
            $timestamp = self::calculateExpirationTimestamp($settings->getSetting('expirecontent', 180) . ' days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('news') . ' WHERE newsdate < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('news') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        $timestamp = self::calculateExpirationTimestamp($settings->getSetting('expiregamelog', 30) . ' days');
        if ($settings->getSetting('expiregamelog', 30) > 0) {
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('gamelog') . ' WHERE date < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Cleaned up ' . Database::prefix('gamelog') . ' table removing ' . $affectedRows . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        if ($settings->getSetting('expirecontent', 180) > 0) {
            $timestamp = self::calculateExpirationTimestamp($settings->getSetting('expirecontent', 180) . ' days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('commentary') . ' WHERE postdate < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('commentary') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        if ($settings->getSetting('expirecontent', 180) > 0) {
            $timestamp = self::calculateExpirationTimestamp($settings->getSetting('expirecontent', 180) . ' days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('moderatedcomments') . ' WHERE moddate < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('moderatedcomments') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        if ($settings->getSetting('expirefaillog', 1) > 0) {
            $timestamp = self::calculateExpirationTimestamp($settings->getSetting('expirefaillog', 1) . ' days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('faillog') . ' WHERE date < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('faillog') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        // Guarded actions only need their log while a form could still be sent
        // again: a day is ample. The table exists once the migration has run.
        if (Database::tableExists(Database::prefix('action_log'))) {
            $timestamp = self::calculateExpirationTimestamp('1 days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('action_log') . ' WHERE created < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('action_log') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        // Realtime events only need to outlive the longest a player stays on
        // one page; a poll older than that resynchronises. Both tables exist
        // once the migration has run.
        if (Database::tableExists(Database::prefix('event_deliveries'))) {
            $timestamp = self::calculateExpirationTimestamp((int) $settings->getSetting('realtime_retention_hours', 24) . ' hours');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('event_deliveries') . ' WHERE created < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            $affectedRows += $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('events') . ' WHERE relayed_at IS NOT NULL AND relayed_at < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' realtime events older than ' . $timestamp . '.',
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        // A used, voided or expired grant is only kept to answer for itself
        // for a while. The table exists once the migration has run.
        if (Database::tableExists(Database::prefix('granted_navs'))) {
            $timestamp = self::calculateExpirationTimestamp('7 days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('granted_navs') . ' WHERE (used_at IS NOT NULL AND used_at < :timestamp) OR expires_at < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('granted_navs') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        // Encounters answer for themselves for a day; an open one past its
        // time frees its players. Presence rows of players gone for a day go.
        if (Database::tableExists(Database::prefix('encounters'))) {
            $timestamp = self::calculateExpirationTimestamp('1 day');
            $affectedRows = \Lotgd\Encounter::cleanup($timestamp);
            $affectedRows += $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('presence') . ' WHERE seen < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . " encounter and presence records older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }

        // DEBUG mode writes two rows per page view plus one per module hook. It
        // was the only log table with no retention at all, so a forgotten debug
        // session grew it without bound.
        if ((int) $settings->getSetting('expiredebug', 7) > 0) {
            $timestamp = self::calculateExpirationTimestamp($settings->getSetting('expiredebug', 7) . ' days');
            $affectedRows = $connection->executeStatement(
                'DELETE FROM ' . Database::prefix('debug') . ' WHERE date < :timestamp',
                ['timestamp' => $timestamp],
                ['timestamp' => ParameterType::STRING]
            );
            GameLog::log(
                'Deleted ' . $affectedRows . ' records from ' . Database::prefix('debug') . " older than $timestamp.",
                GameLog::CATEGORY_MAINTENANCE,
                false,
                $session['user']['acctid'] ?? 0
            );
        }
    }

    private static function calculateExpirationTimestamp(string $offset): string
    {
        return date('Y-m-d H:i:s', strtotime("-$offset"));
    }

    public static function charCleanup(): void
    {
        ExpireChars::expire();
    }

    public static function runOnce(): void
    {
        $settings = Settings::getInstance();

        HookHandler::hook('newday-runonce', []);

        if ($settings->getSetting('usedatacache', 0)) {
            $path = $settings->getSetting('datacachepath', '/tmp');
            $handle = @opendir($path);
            if ($handle === false) {
                trigger_error("Unable to open datacache directory: $path", E_USER_WARNING);
            } else {
                while (($file = readdir($handle)) !== false) {
                    if (substr($file, 0, strlen(DATACACHE_FILENAME_PREFIX)) == DATACACHE_FILENAME_PREFIX) {
                        $fn = $path . '/' . $file;
                        $fn = str_replace('//', DIRECTORY_SEPARATOR, $fn);
                        $fn = str_replace('\\\\', DIRECTORY_SEPARATOR, $fn);
                        if (is_file($fn) && filemtime($fn) < strtotime('-24 hours')) {
                            unlink($fn);
                        }
                    }
                }
                closedir($handle);
            }
        }

        if (! $settings->getSetting('newdaycron', 0)) {
            self::dbCleanup();
            self::commentCleanup();
            self::charCleanup();
        }
    }

    public static function dragonPointRecalc(array $labels, int $dkills, int &$dp): void
    {
        global $session;
        $pdks = [];
        $pdkneg = false;
        foreach ($labels as $type => $label) {
            $head = explode(',', $label);
            if (count($head) > 1) {
                continue;
            }
            $pdks[$type] = (int) Http::post($type);
        }
        HookHandler::hook('pdkpointrecalc');
        $pdktotal = 0;
        foreach ($labels as $type => $label) {
            $head = explode(',', $label);
            if (count($head) > 1) {
                continue;
            }
            $pdktotal += (int) ($pdks[$type] ?? 0);
            if ((int) ($pdks[$type] ?? 0) < 0) {
                $pdkneg = true;
            }
        }
        if ($pdktotal == $dkills - $dp && !$pdkneg) {
            $dp += $pdktotal;
            $session['user']['maxhitpoints'] += 5 * ($pdks['hp'] ?? 0);
            $session['user']['attack'] += $pdks['at'] ?? 0;
            $session['user']['defense'] += $pdks['de'] ?? 0;
            $session['user']['strength'] += $pdks['str'] ?? 0;
            $session['user']['dexterity'] += $pdks['dex'] ?? 0;
            $session['user']['intelligence'] += $pdks['int'] ?? 0;
            $session['user']['constitution'] += $pdks['con'] ?? 0;
            $session['user']['wisdom'] += $pdks['wis'] ?? 0;
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if (count($head) > 1) {
                    continue;
                }
                $count = $pdks[$type] ?? 0;
                while ($count > 0) {
                    $session['user']['dragonpoints'][] = $type;
                    --$count;
                }
            }
        } else {
            Output::getInstance()->output("`\$Error: Please spend the correct total amount of dragon points.`n`n");
        }
    }

    public static function dragonPointSpend(array $labels, array $canbuy, int $dkills, int $dp, string $resline): void
    {
        global $session;
        if ($dkills - $dp > 1) {
            PageParts::pageHeader('Dragon Points');
            $output = Output::getInstance();
            $output->output("`@You earn one dragon point each time you slay the dragon.");
            $output->output('Advancements made by spending dragon points are permanent!');
            $output->output("`n`nYou have `^%s`@ unspent dragon points.", $dkills - $dp);
            $output->output('How do you wish to spend them?`n`n');
            $output->output('Be sure that your allocations add up to your total unspent dragon points.');
            $text = "<script type='text/javascript' language='Javascript'>\n";
            $text .= "<!--\n";
            $text .= "function pointsLeft() {\n";
            $text .= "var form = document.getElementById(\\\"dkForm\\\");\n";
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if (count($head) > 1) {
                    continue;
                }
                if (isset($canbuy[$type]) && $canbuy[$type]) {
                    $text .= "var $type = parseInt(form.$type.value);\n";
                }
            }
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if (count($head) > 1) {
                    continue;
                }
                if (isset($canbuy[$type]) && $canbuy[$type]) {
                    $text .= "if (isNaN($type)) $type = 0;\n";
                }
            }
            $text .= "var val = $dkills - $dp ";
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if (count($head) > 1) {
                    continue;
                }
                if (isset($canbuy[$type]) && $canbuy[$type]) {
                    $text .= "- $type";
                }
            }
            $text .= ";\n";
            $text .= "var absval = Math.abs(val);\n";
            $text .= "var points = 'points';\n";
            $text .= "if (absval == 1) points = 'point';\n";
            $text .= "if (val >= 0)\n";
            $text .= "document.getElementById(\\\"amtLeft\\\").innerHTML = \"<span class='colLtWhite'>You have </span><span class='colLtYellow'>\"+absval+\"</span><span class='colLtWhite'> \"+points+\" left to spend.</span><br />\";\n";
            $text .= "else\n";
            $text .= "document.getElementById(\\\"amtLeft\\\").innerHTML = \"<span class='colLtWhite'>You have spent </span><span class='colLtRed'>\"+absval+\"</span><span class='colLtWhite'> \"+points+\" too many!</span><br />\";\n";
            $text .= "}\n";
            $text .= "// -->\n";
            $text .= "</script>\n";
            $output->rawOutput($text);
            Navigation::add('Reset', "newday.php?pdk=0$resline");
            $link = Navigation::appendCount("newday.php?pdk=1$resline");
            $output->rawOutput("<form id='dkForm' action='$link' method='POST'>");
            Navigation::add('', $link);
            $output->rawOutput("<br><table cellpadding='0' cellspacing='0' border='0' width='200'>");
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if (count($head) > 1) {
                    $output->rawOutput("<tr><td colspan='2' nowrap>");
                    $output->output("`b`4%s`0`b`n", Translator::translateInline($head[0]));
                    $output->rawOutput("</td></tr>");
                    continue;
                }
                if (isset($canbuy[$type]) && $canbuy[$type]) {
                    $output->rawOutput("<tr><td nowrap>");
                    $output->output($label);
                    $output->outputNotl(":");
                    $output->rawOutput("</td><td>");
                    $output->rawOutput("<input id='$type' name='$type' size='4' maxlength='4' value='{$canbuy[$type]}' onKeyUp='pointsLeft();' onBlur='pointsLeft();' onFocus='pointsLeft();'>");
                    $output->rawOutput("</td></tr>");
                }
            }
            $output->rawOutput("<tr><td colspan='2'>&nbsp;</td></tr><tr><td colspan='2' align='center'>");
            $click = Translator::translateInline('Spend');
            $output->rawOutput("<input id='dksub' type='submit' class='button' value='$click'>");
            $output->rawOutput("</td></tr><tr><td colspan='2'>&nbsp;</td></tr><tr><td colspan='2' align='center'>");
            $output->rawOutput('<div id="amtLeft"></div>');
            $output->rawOutput('</td></tr></table></form>');
            $count = 0;
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if (count($head) > 1) {
                    continue;
                }
                if ($count > 0) {
                    break;
                }
                if (isset($canbuy[$type]) && $canbuy[$type]) {
                    $output->rawOutput("<script language='JavaScript'>document.getElementById('$type').focus();</script>");
                    $count++;
                }
            }
        } else {
            PageParts::pageHeader('Dragon Points');
            $dist = [];
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if (count($head) > 1) {
                    Navigation::add($head[0]);
                    continue;
                }
                $dist[$type] = 0;
                if (isset($canbuy[$type]) && $canbuy[$type]) {
                    Navigation::add($label, "newday.php?dk=$type$resline");
                }
            }
            $output = Output::getInstance();
            $output->output("`@You have `&1`@ unspent dragon point.");
            $output->output('How do you wish to spend it?`n`n');
            $output->output('You earn one dragon point each time you slay the dragon.');
            $output->output('Advancements made by spending dragon points are permanent!');
            $player_dkpoints = count($session['user']['dragonpoints']);
            for ($i = 0; $i < $player_dkpoints; $i++) {
                if (isset($dist[$session['user']['dragonpoints'][$i]])) {
                    $dist[$session['user']['dragonpoints'][$i]]++;
                } else {
                    $dist['unknown']++;
                }
            }
            $output->output("`n`nCurrently, the dragon points you have already spent are distributed in the following manner.");
            $output->rawOutput('<blockquote><table>');
            foreach ($labels as $type => $label) {
                $head = explode(',', $label);
                if ($type > 0 && (!isset($dist[$type]) || $dist[$type] == 0)) {
                    continue;
                }
                if (count($head) > 1) {
                    $output->rawOutput("<tr><td colspan='2' nowrap>");
                    $output->output("`b`4%s`0`b`n", Translator::translateInline($head[0]));
                    $output->rawOutput('</td></tr>');
                    continue;
                }
                if ($type == 'unknown' && $dist[$type] == 0) {
                    continue;
                }
                $output->rawOutput('<tr><td nowrap>');
                $output->output($label);
                $output->outputNotl(':');
                $output->rawOutput('</td><td>&nbsp;&nbsp;</td><td>');
                $output->outputNotl("`@%s", $dist[$type]);
                $output->rawOutput('</td></tr>');
            }
            $output->rawOutput('</table></blockquote>');
        }
    }

    public static function setRace(string $resline): void
    {
        global $session;
        $settings = Settings::getInstance();
        $output = Output::getInstance();
        $setrace = Http::get('setrace');
        if ($setrace != '') {
            $vname = $settings->getSetting('villagename', LOCATION_FIELDS);
            $session['user']['race'] = $setrace;
            $session['user']['location'] = $vname;
            HookHandler::hook('setrace');
            Navigation::add('Continue', "newday.php?continue=1$resline");
        } else {
            $output->output('Where do you recall growing up?`n`n');
            HookHandler::hook('chooserace');
        }
        if (Navigation::navCount() == 0) {
            Navigation::clearOutput();
            PageParts::pageHeader('No Races Installed');
            $output->output("No races were installed in this game.");
            $output->output("So we'll call you a 'human' and get on with it.");
            if ($session['user']['superuser'] & (SU_MEGAUSER | SU_MANAGE_MODULES)) {
                $output->output('You should go into the module manager off of the super user grotto, install and activate some races.');
            } else {
                $output->output("You might want to ask your admin to install some races, they're really quite fun.");
            }
            $session['user']['race'] = 'Human';
            Navigation::add('Continue', "newday.php?continue=1$resline");
            PageParts::pageFooter();
        } else {
            PageParts::pageHeader('A little history about yourself');
            PageParts::pageFooter();
        }
    }

    public static function setSpecialty(string $resline): void
    {
        global $session;
        $output = Output::getInstance();
        $setspecialty = Http::get('setspecialty');
        if ($setspecialty != '') {
            $session['user']['specialty'] = $setspecialty;
            HookHandler::hook('set-specialty');
            Navigation::add('Continue', "newday.php?continue=1$resline");
        } else {
            PageParts::pageHeader('A little history about yourself');
            $output->output('What do you recall doing as a child?`n`n');
            HookHandler::hook('choose-specialty');
        }
        if (Navigation::navCount() == 0) {
            Navigation::clearOutput();
            PageParts::pageHeader('No Specialties Installed');
            $output->output("Since there are no suitable specialties available, we'll make you a student of the mystical powers and get on with it.");
            if ($session['user']['superuser'] & (SU_MEGAUSER | SU_MANAGE_MODULES)) {
                $output->output('You should go into the module manager off of the super user grotto, install and activate some specialties.');
            } else {
                $output->output('You might want to ask your admin to install some specialties, as they are quite fun (and helpful).');
            }
            $session['user']['specialty'] = 'MP';
            Navigation::add('Continue', "newday.php?continue=1$resline");
            PageParts::pageFooter();
        } else {
            PageParts::pageFooter();
        }
    }
}
