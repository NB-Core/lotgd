<?php

declare(strict_types=1);

use Lotgd\MySQL\Database;
use Doctrine\DBAL\ParameterType;
use Lotgd\Translator;
use Lotgd\Security\Csrf;
use Lotgd\Security\Escape;
use Lotgd\SuAccess;
use Lotgd\Nav\SuperuserNav;
use Lotgd\DateTime;
use Lotgd\Settings;
use Lotgd\Forms;
use Lotgd\Output;
use Lotgd\DataCache;
use Lotgd\Modules\ModuleManager;
use Lotgd\PhpGenericEnvironment;
use Lotgd\Mail;
use Lotgd\Nav;
use Lotgd\Page\Header;
use Lotgd\Page\Footer;
use Lotgd\Http;
use Lotgd\Modules\HookHandler;
use Lotgd\Reactive\Status;

// translator ready
// addnews ready
// mail ready


require_once __DIR__ . "/common.php";
$previous = Settings::getInstance();
$output = Output::getInstance();
// legacy wrapper removed, instantiate settings directly
$settings_extended = new Settings('settings_extended');
Settings::setInstance($previous);
$GLOBALS['settings'] = $settings = $previous;

SuAccess::check(SU_EDIT_CONFIG);

Translator::getInstance()->setSchema("configuration");

$opRequest = Http::get('op');
$op = is_string($opRequest) ? $opRequest : '';

// The core's own operations, and only those. A POST that does not carry this
// page's form token is treated as if nothing had been sent. An $op this page
// does not implement belongs to a module -- modules render into these pages
// through hooks and may post forms of their own, and an old one cannot carry a
// token it has never heard of -- so it passes through untouched.
//
// Here rather than in each branch: a delete keys off $op with its id in the
// query string, so blanking the body alone would not stop it, and this list is
// the page's inventory of what changes state.
// `testsmtp` is not listed: it is reached only by a nav link, so it has
// never been a token-carrying POST, and it writes nothing -- it sends one
// test mail to the address the admin just configured.
if (Forms::isUnverifiedCoreOp($op, ['save', 'enablereactive'])) {
    http_response_code(400);
    $op = '';
    $_POST = [];
}

// The tab a form was saved on (Forms::showFormTabbed() posts it as
// showFormTabIndex[<form>]), so the page comes back on it. It is never a
// setting: the save loops below skip it.
$tabIndex = Http::post('showFormTabIndex');
if (is_array($tabIndex)) {
    $tabIndex = reset($tabIndex);
}
if (is_scalar($tabIndex) && $tabIndex !== false) {
    Http::postSet('showFormTabIndex', (string) $tabIndex);
}

$moduleRequest = Http::get('module');
$module = is_string($moduleRequest) ? $moduleRequest : '';
$typeSettingRequest = Http::get('settings');
$type_setting = is_string($typeSettingRequest) ? $typeSettingRequest : '';
// Set by the SMTP test; the link goes under "Navigation" once that exists.
$backToSettingsList = false;

// The function_exists guard: this page is pulled in with require by its tests.
if (!function_exists('lotgd_configuration_reactive_status')) {
    /**
     * The live features at a glance, above the form: each with its state and
     * what keeps it off, and a button that turns on what can run here.
     */
    function lotgd_configuration_reactive_status(Settings $settings): void
    {
        $output = Output::getInstance();
        $status = new Status($settings);
        $colours = [Status::ON => '`@', Status::OFF => '`7', Status::BLOCKED => '`$'];
        $labels = [
            Status::ON => Translator::translateInline('on'),
            Status::OFF => Translator::translateInline('off'),
            Status::BLOCKED => Translator::translateInline('on, but cannot run'),
        ];
        $output->output("`b`^Live features`0`b`n");
        $output->rawOutput("<table class='lotgd-reactive-status' cellpadding='2' cellspacing='0'>");
        $output->rawOutput("<tr class='trhead'>");
        foreach (['Feature', 'State', 'What is missing'] as $heading) {
            $output->rawOutput('<td>' . Escape::html(Translator::translateInline($heading)) . '</td>');
        }
        $output->rawOutput('</tr>');
        $stripe = 0;
        foreach ($status->rows() as $row) {
            $missing = [];
            foreach ($row['missing'] as [$text, $args]) {
                $missing[] = Translator::getInstance()->sprintfTranslate($text, ...$args);
            }
            $output->rawOutput("<tr class='" . ($stripe++ % 2 ? 'trdark' : 'trlight') . "'><td>");
            $output->outputNotl("%s", Translator::translateInline($row['feature']));
            $output->rawOutput("</td><td>");
            $output->outputNotl("%s%s`0", $colours[$row['state']], $labels[$row['state']]);
            $output->rawOutput("</td><td>");
            $output->rawOutput(htmlspecialchars(implode('; ', $missing), ENT_QUOTES, 'UTF-8'));
            $output->rawOutput("</td></tr>");
        }
        $output->rawOutput("</table>");
        if ($status->recommended() !== []) {
            $url = 'configuration.php?op=enablereactive';
            Nav::add('', $url);
            $output->rawOutput(Forms::postButton(
                $url,
                Translator::translateInline('Turn on the recommended live features'),
                Translator::translateInline('Turn on guarded actions, partial rendering, realtime, grants and live duels where this server can run them?')
            ));
        }
        $output->output("`n`7Server-sent events depend on the host and stay a choice of their own (Realtime transport below).`0`n`n");
    }
}

//standardsettings
switch ($type_setting) {
    case "extended":
        switch ($op) {
            case "save":
                include_once("lib/gamelog.php");
                $post = Csrf::stripFrom(httpallpost());
                $old = $settings_extended->getArray();
                $current = $settings_extended->getArray();
                foreach ($post as $key => $val) {
                    if (!is_string($key) || 'charset' === $key || 'showFormTabIndex' === $key) {
                        continue;
                    }
                    if (is_array($val)) {
                        continue;
                    }
                    $value = is_string($val) ? stripslashes($val) : (string) $val;

                    if (!array_key_exists($key, $current) || ($value != $current[$key])) {
                        if (!isset($old[$key])) {
                            $old[$key] = "";
                        }
                        $hasSaved = $settings_extended->saveSetting($key, $value);
                        $output->output(
                            "Setting %s to %s (Saved: %s)`n",
                            $key,
                            $value,
                            $hasSaved ? "`2Yes`0" : '`$No`0'
                        );
                        gamelog("`@Changed core setting (extended)`^$key`@ from `#" . substr($old[$key], 25) . "...`@ to `&" . substr($value, 25) . "...`0", "settings");
                        // Notify every module
                        HookHandler::hook(
                            "changesetting",
                            array("module" => "core", "setting" => $key,
                                    "old" => $old[$key],
                            "new" => $value),
                            true
                        );
                    }
                }
                $output->output("`^Extended Settings saved.`0");
                $op = "";
                break;
        }
        break;
    default:
        switch ($op) {
            case "enablereactive":
                // The live features whose tables are ready, in the order they
                // need each other; logged and announced like a saved form.
                include_once("lib/gamelog.php");
                $enabled = (new Status($settings))->recommended();
                foreach ($enabled as $key) {
                    $old = (string) $settings->getSetting($key, '0');
                    $hasSaved = $settings->saveSetting($key, '1');
                    $output->output("Setting %s to %s (Saved: %s)`n", $key, '1', $hasSaved ? "`2Yes`0" : '`$No`0');
                    gamelog("`@Changed core setting `^$key`@ from `#{$old}`@ to `&1`0", "settings");
                    HookHandler::hook(
                        "changesetting",
                        array("module" => "core", "setting" => $key, "old" => $old, "new" => '1'),
                        true
                    );
                }
                if ($enabled === []) {
                    $output->output("`7Nothing more can be turned on here; see what is missing below.`0`n");
                }
                $op = "";
                break;

            case "save":
                include_once("lib/gamelog.php");
                $blockDupEmail = Http::post('blockdupeemail');
                $requireValidEmail = Http::post('requirevalidemail');
                $requireEmail = Http::post('requireemail');

                if (
                    (int) $blockDupEmail === 1 &&
                        (int) $requireValidEmail !== 1
                ) {
                    httppostset('requirevalidemail', "1");
                    $requireValidEmail = 1;
                    $output->output("`brequirevalidemail has been set since blockdupeemail was set.`b`n");
                }
                if (
                    (int) $requireValidEmail === 1 &&
                        (int) $requireEmail !== 1
                ) {
                    httppostset('requireemail', "1");
                    $output->output("`brequireemail has been set since requirevalidemail was set.`b`n");
                }
                $defsup = Http::post("defaultsuperuser");
                if (is_array($defsup) && $defsup !== []) {
                    $value = 0;
                    foreach ($defsup as $k => $v) {
                        if ($v) {
                            $value += (int)$k;
                        }
                    }
                    httppostset('defaultsuperuser', $value);
                }
                $rawVillageName = Http::post("villagename");
                $villageName = is_string($rawVillageName) ? stripslashes($rawVillageName) : '';
                if ($villageName !== '' && $villageName != $settings->getSetting('villagename', LOCATION_FIELDS)) {
                    $output->debug("Updating village name -- moving players");
                    $conn = Database::getDoctrineConnection();
                    $accountsTable = Database::prefix('accounts');
                    $conn->executeStatement(
                        "UPDATE {$accountsTable} SET location = :newLocation WHERE location = :oldLocation",
                        [
                            'newLocation' => $villageName,
                            'oldLocation' => $settings->getSetting('villagename', LOCATION_FIELDS),
                        ],
                        [
                            'newLocation' => ParameterType::STRING,
                            'oldLocation' => ParameterType::STRING,
                        ]
                    );
                    if ($session['user']['location'] == $settings->getSetting('villagename', LOCATION_FIELDS)) {
                        $session['user']['location'] = $villageName;
                    }
                }
                $rawInnName = Http::post("innname");
                $innName = is_string($rawInnName) ? stripslashes($rawInnName) : '';
                if ($innName !== '' && $innName != $settings->getSetting('innname', LOCATION_INN)) {
                    $output->debug("Updating inn name -- moving players");
                    $conn = Database::getDoctrineConnection();
                    $accountsTable = Database::prefix('accounts');
                    $conn->executeStatement(
                        "UPDATE {$accountsTable} SET location = :newLocation WHERE location = :oldLocation",
                        [
                            'newLocation' => $innName,
                            'oldLocation' => $settings->getSetting('innname', LOCATION_INN),
                        ],
                        [
                            'newLocation' => ParameterType::STRING,
                            'oldLocation' => ParameterType::STRING,
                        ]
                    );
                    if ($session['user']['location'] == $settings->getSetting('innname', LOCATION_INN)) {
                        $session['user']['location'] = $innName;
                    }
                }
                $motdItemsPost = Http::post("motditems");
                $motdItems = is_string($motdItemsPost) ? stripslashes($motdItemsPost) : null;
                if ($motdItems !== null && $motdItems != $settings->getSetting('motditems', 5)) {
                    DataCache::getInstance()->invalidatedatacache("motd");
                }
                $expArrayPost = Http::post('exp-array');
                $expArray = is_string($expArrayPost) ? stripslashes($expArrayPost) : null;
                if ($expArray !== null && $expArray != $settings->getSetting('exp-array', '100,400,1002,1912,3140,4707,6641,8985,11795,15143,19121,23840,29437,36071,43930')) {
                    DataCache::getInstance()->massinvalidate("exp_array_dk");
                }
                $post = Csrf::stripFrom(httpallpost());

                $old = $settings->getArray();
                $current = $settings->getArray();
                foreach ($post as $key => $val) {
                    if (!is_string($key) || 'charset' === $key || 'showFormTabIndex' === $key) {
                        continue;
                    }
                    if (is_array($val)) {
                        continue;
                    }

                    $value = is_string($val) ? stripslashes($val) : (string) $val;

                    if (!array_key_exists($key, $current) || ($value != $current[$key])) {
                        if (!isset($old[$key])) {
                            $old[$key] = "";
                        }
                        // If key and old key have empty content, don't save it
                        if ($value === '' && $old[$key] === '') {
                            continue;
                        }
                        $hasSaved = $settings->saveSetting($key, $value);
                        $output->output("Setting %s to %s (Saved: %s)`n", $key, $value, $hasSaved ? "`2Yes`0" : '`$No`0');
                        // The game log is read by more people than this page.
                        if ('gamemailpassword' === $key) {
                            gamelog("`@Changed core setting `^$key`0", "settings");
                        } else {
                            gamelog("`@Changed core setting `^$key`@ from `#{$old[$key]}`@ to `&$value`0", "settings");
                        }
                        // Notify every module
                        HookHandler::hook(
                            "changesetting",
                            array("module" => "core", "setting" => $key,
                                    "old" => $old[$key],
                            "new" => $value),
                            true
                        );
                    }
                }
                $output->output("`^Settings saved.`0");
                $op = "";
                break;

            case "testsmtp":
                Nav::add('', 'configuration.php?op=testsmtp');

                $adminEmail = trim($settings->getSetting('gameadminemail', ''));

                if ($adminEmail === '') {
                    $output->output(Translator::translate('`$No admin email is configured. Update the Game Settings first.`0'));
                    $backToSettingsList = true;
                    Nav::add('', 'configuration.php');
                    break;
                }

                $charset = $settings->getSetting('charset', 'UTF-8');

                if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                    $output->output(
                        Translator::translate('`$The configured admin email %s is not a valid address.`0'),
                        htmlentities($adminEmail, ENT_COMPAT, $charset)
                    );
                    $backToSettingsList = true;
                    Nav::add('', 'configuration.php');
                    break;
                }

                $gameName = $settings->getSetting('servername', 'Legend of the Green Dragon');
                $subjectTemplate = Translator::translate('SMTP diagnostics for %s');
                $subject = sprintf($subjectTemplate, $gameName);
                $bodyTemplate = Translator::translate(
                    'This diagnostics email was generated from the Game Settings page for %s. Receiving it confirms the SMTP configuration is working.'
                );
                $body = sprintf($bodyTemplate, $gameName);
                $serverUrl = $settings->getSetting('serverurl', '');

                if ($serverUrl !== '') {
                    $body .= "\n" . sprintf(Translator::translate('Game URL: %s'), $serverUrl);
                }

                $body .= "\n" . sprintf(Translator::translate('Request time: %s'), date('c'));

                $sent = Mail::send(
                    [$adminEmail => $gameName],
                    $body,
                    $subject,
                    [$adminEmail => $gameName],
                    false,
                    'text/plain'
                );

                if ($sent) {
                    $output->output(
                        Translator::translate('`@A diagnostics email was sent to %s.`0'),
                        htmlentities($adminEmail, ENT_COMPAT, $charset)
                    );
                } else {
                    $output->output(
                        Translator::translate('`$The diagnostics email could not be sent. Please review the SMTP configuration.`0')
                    );
                }

                $backToSettingsList = true;
                Nav::add('', 'configuration.php');
                break;

            case "modulesettings":
                include_once("lib/gamelog.php");
                if (injectmodule($module, true)) {
                    $saveRequest = Http::get('save');
                    $save = is_string($saveRequest) ? $saveRequest : '';
                    // op=modulesettings is also the *view* that opens this
                    // form, reached by a link from modules.php, so it cannot be
                    // guarded as a whole. The write is the branch below.
                    if ($save != "" && Forms::isUnverifiedRequest()) {
                        http_response_code(400);
                        $save = "";
                    }
                    if ($save != "") {
                        load_module_settings($module);
                        $module_settings = ModuleManager::settings();
                        $old = $module_settings[$module];
                        $post = Csrf::stripFrom(httpallpost());
                        $post = HookHandler::hook("validatesettings", $post, true, $module);
                        if (isset($post['validation_error'])) {
                            $post['validation_error'] =
                                Translator::translateInline($post['validation_error']);
                            $output->output(
                                "Unable to change settings:`\$%s`0",
                                $post['validation_error']
                            );
                        } else {
                            foreach ($post as $key => $val) {
                                if (!is_string($key) || 'showFormTabIndex' === $key) {
                                    continue;
                                }
                                $key = stripslashes($key);
                                if (is_array($val)) {
                                    continue;
                                }
                                $val = is_string($val) ? stripslashes($val) : (string) $val;
                                set_module_setting($key, $val);
                                if (!isset($old[$key]) || $old[$key] != $val) {
                                    $output->output("Setting %s to %s`n", $key, $val);
                                    // Notify modules
                                    $oldval = "";
                                    if (isset($old[$key])) {
                                        $oldval = $old[$key];
                                    }
                                    gamelog("`@Changed module(`5$module`@) setting `^$key`@ from `#$oldval`@ to `&$val`0", "settings");
                                    HookHandler::hook(
                                        "changesetting",
                                        array("module" => $module, "setting" => $key,
                                                "old" => $oldval,
                                        "new" => $val),
                                        true
                                    );
                                }
                            }
                            $output->output("`^Module %s settings saved.`0`n", $module);
                        }
                        $save = "";
                        Http::set('save', "");
                    }
                    if ($save == "") {
                        $info = get_module_info($module);
                        if (count($info['settings']) > 0) {
                            load_module_settings(ModuleManager::getMostRecentModule());
                            $module_settings = ModuleManager::settings();
                            $msettings = array();
                            foreach ($info['settings'] as $key => $val) {
                                if (is_array($val)) {
                                    $v = $val[0];
                                    $x = explode("|", $v);
                                    $val[0] = $x[0];
                                    $x[0] = $val;
                                } else {
                                    $x = explode("|", $val);
                                }
                                $msettings[$key] = $x[0];
                                if (
                                    !isset($module_settings[ModuleManager::getMostRecentModule()][$key]) &&
                                        isset($x[1])
                                ) {
                                    $module_settings[ModuleManager::getMostRecentModule()][$key] = $x[1];
                                }
                            }
                            $msettings = HookHandler::hook("mod-dyn-settings", $msettings);
                            if (is_module_active($module)) {
                                $output->output("This module is currently active: ");
                                $deactivate = Translator::translateInline("Deactivate");
                                $output->rawOutput(Forms::postButton("modules.php?op=deactivate&module={$module}&cat={$info['category']}", $deactivate, null, 'button'));
                                Nav::add("", "modules.php?op=deactivate&module={$module}&cat={$info['category']}");
                            } else {
                                $output->output("This module is currently deactivated: ");
                                $deactivate = Translator::translateInline("Activate");
                                $output->rawOutput(Forms::postButton("modules.php?op=activate&module={$module}&cat={$info['category']}", $deactivate, null, 'button'));
                                Nav::add("", "modules.php?op=activate&module={$module}&cat={$info['category']}");
                            }
                            $output->rawOutput("<form action='configuration.php?op=modulesettings&module=$module&save=1' method='POST'>", true);
                            Nav::add("", "configuration.php?op=modulesettings&module=$module&save=1");
                            Translator::getInstance()->setSchema("module-$module");
                            Forms::showFormTabbed($msettings, $module_settings[ModuleManager::getMostRecentModule()]);
                            Translator::getInstance()->setSchema();
                            $output->rawOutput("</form>", true);
                        } else {
                            $output->output("The %s module does not appear to define any module settings.", $module);
                        }
                    }
                } else {
                    $output->output("I was not able to inject the module %s. Sorry it didn't work out.", htmlentities($module, ENT_COMPAT, $settings->getSetting('charset', 'UTF-8')));
                }
                break;
        }
}


Header::pageHeader("Game Settings");
SuperuserNav::render();
if ($module) {
    $cat = $info['category'];
    Nav::add(array("Module Category - `^%s`0", Translator::translateInline($cat)), "modules.php?cat=$cat");
}
if ($backToSettingsList) {
    Nav::add(Translator::translate('Back to settings list'), 'configuration.php');
}

Nav::add("Game Settings");
Nav::add("Standard settings", "configuration.php");
Nav::add("Extended settings", "configuration.php?settings=extended");
Nav::add(Translator::translate("Test SMTP settings"), "configuration.php?op=testsmtp");
Nav::add("Modules");
Nav::add("Module Manager", "modules.php");
Nav::add('', 'configuration.php?op=testsmtp');
Nav::add("", PhpGenericEnvironment::getRequestUri());

//get arrays
require __DIR__ . "/src/Lotgd/Config/configuration.php";
require __DIR__ . "/src/Lotgd/Config/configuration_extended.php";


module_editor_navs('settings', 'configuration.php?op=modulesettings&module=');

switch ($type_setting) {
    case "extended":
        switch ($op) {
            case "":
                $useful_vals = array();

                //this is just a way to check and insert a setting I deem necessary without going through the installer
                foreach ($setup_extended as $key => $val) {
                    $settings_extended->getSetting($key);
                }

                //

                $vals = $settings_extended->getArray() + $useful_vals;

                $output->rawOutput("<form action='configuration.php?settings=extended&op=save' method='POST'>");
                Nav::add("", "configuration.php?settings=extended&op=save");
                Forms::showFormTabbed($setup_extended, $vals);
                $output->rawOutput("</form>");
                break;
        }
        break;
    default:
        switch ($op) {
            case "":
                $enum = "enumpretrans";
                $details = gametimedetails();
                $offset = $settings->getSetting('gameoffsetseconds', 0);
                for ($i = 0; $i <= 86400 / $settings->getSetting('daysperday', 4); $i += 300) {
                    $off = ($details['realsecstotomorrow'] - ($offset - $i));
                    if ($off < 0) {
                        $off += 86400;
                    }
                    $x = strtotime("+" . $off . " secs");
                    $str = Translator::getInstance()->sprintfTranslate(
                        "In %s at %s (+%s)",
                        reltime($x),
                        date("h:i a", $x),
                        date("H:i", $i)
                    );
                    $enum .= ",$i,$str";
                }
                $setup['gameoffsetseconds'] = "Real time to offset new day,{$enum}";
                $output->rawOutput(Translator::clearButton());

                $secstonewday = secondstonextgameday($details);
                $useful_vals = array(
                    "datacachepath" => $DB_DATACACHEPATH,
                    "usedatacache" => $DB_USEDATACACHE,
                    "charset" => $settings->getSetting('charset', 'UTF-8'),
                    "defaultsuperuser" => $settings->getSetting('defaultsuperuser', 0), // this needs to be there as the showform loads from the database; so a value has to be present if it's not set, and this is a technical field
                    "dayduration" => round(($details['dayduration'] / 60 / 60), 0) . " hours",
                    "databasetype" => "MySQLi",
                    "curgametime" => getgametime(),
                    "curservertime" => date("Y-m-d h:i:s a"),
                    "lastnewday" => date(
                        "h:i:s a",
                        strtotime("-{$details['realsecssofartoday']} seconds")
                    ),
                    "nextnewday" => date(
                        "h:i:s a",
                        strtotime("+{$details['realsecstotomorrow']} seconds")
                    ) . " (" . date("H\\h i\\m s\\s", $secstonewday) . ")"
                );

                //this is just a way to check and insert a setting I deem necessary without going through the installer
                if ($settings->getSetting('dpointspercurrencyunit', 100)) {
                }
                // Read once so an unset minimum is stored as its default before
                // the form shows it; the range field would otherwise start at 4.
                \Lotgd\PasswordHelper::minLength($settings);
                $settings->getSetting(\Lotgd\Update\UpstreamVersion::SETTING_ENABLED, 1);
                // Default on: stored before the form shows it, so saving
                // unrelated settings does not turn it off.
                $settings->getSetting('partial_render_default', 1);
                // The same for the text formatting switches that are on by
                // default (Sanitize::formattingAllowed()); an absent one that
                // is off by default already shows as off.
                foreach (['formatting_mail', 'formatting_clan'] as $defaultOn) {
                    $settings->getSetting($defaultOn, 1);
                }

                //


                $vals = $settings->getArray() + $useful_vals;

                lotgd_configuration_reactive_status($settings);
                $output->rawOutput("<form action='configuration.php?op=save' method='POST'>");
                Nav::add("", "configuration.php?op=save");
                Forms::showFormTabbed($setup, $vals);
                $output->rawOutput("</form>");
                break;
        }
        break;
}
Footer::pageFooter();
