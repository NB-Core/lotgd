# Legacy Wrapper Functions

Many older modules rely on global functions defined in `lib/*.php`. These files now act as thin wrappers around the namespaced classes in `src/Lotgd`. New code should call the classes directly.

## Which files are already loaded

`common.php` loads `output.php`, `dbwrapper.php` (and with it `dbmysqli.php`), `modules.php`, `translator.php`, `sanitize.php`, `holiday_texts.php`, `nav.php`, `http.php`, `e_rand.php`, `pageparts.php`, `tempstat.php`, `su_access.php`, `datetime.php`, `playerfunctions.php`, `serialization.php`, `settings.php`, `buffs.php`, `addnews.php`, `template.php`, `redirect.php`, `censor.php`, `saveuser.php`, `arrayutil.php`, `sql.php`, `mounts.php`, `debuglog.php`, `datacache.php`, `fightnav.php` and `villagenav.php`. Any other file has to be required before its functions are used (`require_once 'lib/pvpsupport.php';`), unless a file in this list already includes it.

## Available Wrappers

The following wrappers exist for backwards compatibility. Class names are relative to `\Lotgd`; an arrow shows the method a function calls.

| File | Functions and notes |
|------|---------------------|
| `lib/addnews.php` | `addnews()` → `AddNews::add()`<br>`addnews_for_user()` → `AddNews::addForUser()` |
| `lib/arraytourl.php` | `arraytourl()`<br>`urltoarray()`<br>own implementation: array to URL query string and back |
| `lib/arrayutil.php` | `createstring()` → `CreateString::run()` |
| `lib/battle-buffs.php` | `activate_buffs()` → `Buffs::activateBuffs()`<br>`process_lifetaps()` → `Buffs::processLifetaps()`<br>`process_dmgshield()` → `Buffs::processDmgshield()`<br>`expire_buffs()` → `Buffs::expireBuffs()`<br>`expire_buffs_afterbattle()` → `Buffs::expireBuffsAfterbattle()` |
| `lib/battle-functions.php` | `battle_spawn()` → `Battle::battleSpawn()`<br>`battle_heal()` → `Battle::battleHeal()`<br>`show_enemies()` → `Battle::showEnemies()`<br>`prepare_fight()` → `Battle::prepareFight()`<br>`prepare_companions()` → `Battle::prepareCompanions()`<br>`suspend_companions()` → `Battle::suspendCompanions()`<br>`unsuspend_companions()` → `Battle::unsuspendCompanions()`<br>`auto_set_target()` → `Battle::autoSetTarget()`<br>`report_companion_move()` → `Battle::reportCompanionMove()`<br>`roll_companion_damage()` → `Battle::rollCompanionDamage()`<br>`execute_ai_script()` → `Battle::executeAiScript()`<br>also aliases `FightBar` as `fightbar` |
| `lib/battle-skills.php` | `rolldamage()` → `Battle::rollDamage()`<br>`report_power_move()` → `Battle::reportPowerMove()`<br>`is_buff_active()` → `Battle::isBuffActive()`<br>`apply_bodyguard()` → `Battle::applyBodyguard()`<br>`apply_skill()` → `Battle::applySkill()` |
| `lib/bell_rand.php` | `bell_rand()` → `BellRand::generate()` |
| `lib/buffs.php` | `calculate_buff_fields()` → `Buffs::calculateBuffFields()`<br>`restore_buff_fields()` → `Buffs::restoreBuffFields()`<br>`apply_buff()` → `Buffs::applyBuff()`<br>`strip_companion()` → `Buffs::stripCompanion()`<br>`strip_companions()` → `Buffs::stripCompanions()`<br>`apply_companion()` → `Buffs::applyCompanion()`<br>`strip_buff()` → `Buffs::stripBuff()`<br>`strip_all_buffs()` → `Buffs::stripAllBuffs()`<br>`has_buff()` → `Buffs::hasBuff()`<br>`unsuspend_buffs()` → `Battle::unsuspendBuffs()`<br>`suspend_buffs()` → `Battle::suspendBuffs()`<br>`suspend_buff_by_name()` → `Battle::suspendBuffByName()`<br>`unsuspend_buff_by_name()` → `Battle::unsuspendBuffByName()`<br>also sets up `$buffreplacements` and `$debuggedbuffs` |
| `lib/censor.php` | `soap()` → `Censor::soap()`<br>`good_word_list()` → `Censor::goodWordList()`<br>`nasty_word_list()` → `Censor::nastyWordList()` |
| `lib/charcleanup.php` | `char_cleanup()` → `PlayerFunctions::charCleanup()` |
| `lib/checkban.php` | `checkban()` → `CheckBan::check()` |
| `lib/commentary.php` | `commentarylocs()` → `Commentary::commentaryLocs()`<br>`addcommentary()` → `Commentary::addCommentary()`<br>`injectsystemcomment()` → `Commentary::injectSystemComment()`<br>`injectrawcomment()` → `Commentary::injectRawComment()`<br>`injectcommentary()` → `Commentary::injectCommentary()`<br>`commentdisplay()` → `Commentary::commentDisplay()`<br>`viewcommentary()` → `Commentary::viewCommentary()`<br>`talkline()` → `Commentary::talkLine()`<br>`talkform()` → `Commentary::talkForm()`<br>also sets up `$comsecs` |
| `lib/datacache.php` | `datacache()` → `DataCache::datacache()`<br>`updatedatacache()` → `DataCache::updatedatacache()`<br>`invalidatedatacache()` → `DataCache::invalidatedatacache()`<br>`massinvalidate()` → `DataCache::massinvalidate()`<br>`makecachetempname()` → `DataCache::makecachetempname()` |
| `lib/datetime.php` | `reltime()` → `DateTime::relTime()`<br>`readabletime()` → `DateTime::readableTime()`<br>`relativedate()` → `DateTime::relativeDate()`<br>`checkday()` → `DateTime::checkDay()`<br>`is_new_day()` → `DateTime::isNewDay()`<br>`getgametime()` → `DateTime::getGameTime()`<br>`gametime()` → `DateTime::gameTime()`<br>`convertgametime()` → `DateTime::convertGameTime()`<br>`gametimedetails()` → `DateTime::gameTimeDetails()`<br>`secondstonextgameday()` → `DateTime::secondsToNextGameDay()`<br>`getmicrotime()` → `DateTime::getMicroTime()`<br>`datedifference()` → `DateTime::dateDifference()`<br>`datedifference_events()` → `DateTime::dateDifferenceEvents()` |
| `lib/dbmysqli.php` | `db_set_charset()` → `MySQL\Database::setCharset()`<br>`db_query()` → `MySQL\Database::query()`<br>`db_query_cached()` → `MySQL\Database::queryCached()`<br>`db_error()` → `MySQL\Database::error()`<br>`db_fetch_assoc()` → `MySQL\Database::fetchAssoc()`<br>`db_insert_id()` → `MySQL\Database::insertId()`<br>`db_num_rows()` → `MySQL\Database::numRows()`<br>`db_affected_rows()` → `MySQL\Database::affectedRows()`<br>`db_pconnect()` → `MySQL\Database::pconnect()`<br>`db_connect()` → `MySQL\Database::connect()`<br>`db_get_server_version()` → `MySQL\Database::getServerVersion()`<br>`db_select_db()` → `MySQL\Database::selectDb()`<br>`db_real_escape_string()` → `MySQL\Database::escape()`<br>`db_free_result()` → `MySQL\Database::freeResult()`<br>`db_table_exists()` → `MySQL\Database::tableExists()`<br>`db_prefix()` → `MySQL\Database::prefix()` |
| `lib/dbwrapper.php` | no functions. On load: `ErrorHandling::configure()`, includes an old `settings.php` if there is one, otherwise loads `dbconnect.php` into `$GLOBALS['config']`, includes `dbmysqli.php` |
| `lib/deathmessage.php` | `select_deathmessage()` → `DeathMessage::select()`<br>`select_deathmessage_array()` → `DeathMessage::selectArray()` |
| `lib/debuglog.php` | `debuglog()` → `DebugLog::add()` |
| `lib/dhms.php` | `dhms()` → `Dhms::format()` |
| `lib/dump_item.php` | `dump_item()` → `DumpItem::dump()`<br>`dump_item_ascode()` → `DumpItem::dumpAsCode()` |
| `lib/e_dom.php` | no functions. On load: `EDom::includeScript()` prints the script tag |
| `lib/e_rand.php` | `e_rand()` → `Random::eRand()`<br>`r_rand()` → `Random::rRand()`<br>casts the arguments to int/float first |
| `lib/errorhandler.php` | `lotgd_render_error()` → `ErrorHandler::renderError()`<br>`logd_error_handler()` → `ErrorHandler::handleError()`<br>`logd_error_notify()` → `ErrorHandler::errorNotify()`<br>`lotgd_exception_handler()` → `ErrorHandler::handleException()`<br>`lotgd_fatal_shutdown()` → `ErrorHandler::fatalShutdown()`<br>on load also calls `ErrorHandler::register()` |
| `lib/events.php` | `handle_event()` → `Events::handleEvent()` |
| `lib/experience.php` | `exp_for_next_level()` → `PlayerFunctions::expForNextLevel()` |
| `lib/expire_chars.php` | no functions. On load: `ExpireChars::expire()` |
| `lib/fightnav.php` | `fightnav()` → `Battle::fightnav()` |
| `lib/forcednavigation.php` | `do_forced_nav()` → `ForcedNavigation::doForcedNav()`<br>also sets `$baseaccount = []` |
| `lib/forest.php` | `forest()` → `Forest::forest()` |
| `lib/forestoutcomes.php` | `forestvictory()` → `Forest\Outcomes::victory()`<br>`forestdefeat()` → `Translator::sprintfTranslate()`, `Forest\Outcomes::defeat()`<br>`buffbadguy()` → `Forest\Outcomes::buffBadguy()`<br>`forestdefeat()` translates an array `$where` first; includes `output.php`, `nav.php`, `playerfunctions.php` if needed |
| `lib/forms.php` | `previewfield()` → `Forms::previewField()` |
| `lib/gamelog.php` | `gamelog()` → `GameLog::log()` |
| `lib/holiday_texts.php` | `holidayize()` → `HolidayText::holidayize()` |
| `lib/http.php` | `httpget()` → `Http::get()`<br>`httpallget()` → `Http::allGet()`<br>`httpset()` → `Http::set()`<br>`httppost()` → `Http::post()`<br>`httppostisset()` → `Http::postIsset()`<br>`httppostset()` → `Http::postSet()`<br>`httpallpost()` → `Http::allPost()`<br>`postparse()` → `Http::postParse()`<br>**the read functions return values passed through `addslashes()`**; `Http` returns raw values |
| `lib/increment_specialty.php` | `increment_specialty()` → `Specialty::increment()` |
| `lib/is_email.php` | `is_email()` → `EmailValidator::isValid()` |
| `lib/local_config.php` | no functions. On load: `LocalConfig::apply()` |
| `lib/lookup_user.php` | `lookup_user()` → `UserLookup::lookup()` |
| `lib/mail.php` | `mail_delete_message()` → `Mail::deleteMessage()`<br>`mail_delete_messages()` → `Mail::deleteMessages()`<br>`mail_mark_unread()` → `Mail::markUnread()`<br>`mail_inbox_count()` → `Mail::inboxCount()`<br>`mail_is_inbox_full()` → `Mail::isInboxFull()`<br>includes `sendmail.php`, `systemmail.php`, `is_email.php` |
| `lib/moderate.php` | `commentmoderate()` → `Moderate::commentmoderate()`<br>`viewmoderatedcommentary()` → `Moderate::viewmoderatedcommentary()`<br>includes `sanitize.php`, `http.php` |
| `lib/modules.php` | `injectmodule()` → `Modules::inject()`<br>`module_status()` → `Modules::getStatus()`<br>`is_module_active()` → `Modules::isActive()`<br>`is_module_installed()` → `Modules::isInstalled()`<br>`module_check_requirements()` → `Modules::checkRequirements()`<br>`blockmodule()` → `Modules\HookHandler::block()`<br>`unblockmodule()` → `Modules\HookHandler::unblock()`<br>`mass_module_prepare()` → `Modules\HookHandler::massPrepare()`<br>`modulehook()` → `Modules\HookHandler::hook()`<br>`get_all_module_settings()` → `Modules\HookHandler::getAllModuleSettings()`<br>`get_module_setting()` → `Modules\HookHandler::getModuleSetting()`<br>`set_module_setting()` → `Modules\HookHandler::setModuleSetting()`<br>`increment_module_setting()` → `Modules\HookHandler::incrementModuleSetting()`<br>`clear_module_settings()` → `Modules\HookHandler::clearModuleSettings()`<br>`load_module_settings()` → `Modules\HookHandler::loadModuleSettings()`<br>`module_delete_objprefs()` → `Modules\HookHandler::deleteObjPrefs()`<br>`get_module_objpref()` → `Modules\HookHandler::getObjPref()`<br>`set_module_objpref()` → `Modules\HookHandler::setObjPref()`<br>`increment_module_objpref()` → `Modules\HookHandler::incrementObjPref()`<br>`module_delete_userprefs()` → `Modules\HookHandler::deleteUserPrefs()`<br>`get_all_module_prefs()` → `Modules\HookHandler::getAllModulePrefs()`<br>`get_module_pref()` → `Modules\HookHandler::getModulePref()`<br>`set_module_pref()` → `Modules\HookHandler::setModulePref()`<br>`increment_module_pref()` → `Modules\HookHandler::incrementModulePref()`<br>`clear_module_pref()` → `Modules\HookHandler::clearModulePref()`<br>`load_module_prefs()` → `Modules\HookHandler::loadModulePrefs()`<br>`get_module_info()` → `Modules::getModuleInfo()`<br>`module_wipehooks()` → `Modules\HookHandler::wipeHooks()`<br>`module_addeventhook()` → `Modules\HookHandler::addEventHook()`<br>`module_dropeventhook()` → `Modules\HookHandler::dropEventHook()`<br>`module_drophook()` → `Modules\HookHandler::dropHook()`<br>`module_addhook()` → `Modules\HookHandler::addHook()`<br>`module_addhook_priority()` → `Modules\HookHandler::addHookPriority()`<br>`module_sem_acquire()` → `Modules\HookHandler::semAcquire()`<br>`module_sem_release()` → `Modules\HookHandler::semRelease()`<br>`module_collect_events()` → `Modules\HookHandler::collectEvents()`<br>`module_events()` → `Modules\HookHandler::moduleEvents()`<br>`module_do_event()` → `Modules\HookHandler::doEvent()`<br>`event_sort()` → `Modules\HookHandler::eventSort()`<br>`module_display_events()` → `Modules\HookHandler::displayEvents()`<br>`module_editor_navs()` → `Modules\HookHandler::editorNavs()`<br>`module_objpref_edit()` → `Modules\HookHandler::objprefEdit()`<br>`module_compare_versions()` → `Modules\HookHandler::compareVersions()`<br>`activate_module()` → `Modules\Installer::activate()`<br>`deactivate_module()` → `Modules\Installer::deactivate()`<br>`uninstall_module()` → `Modules\Installer::uninstall()`<br>`install_module()` → `Modules\Installer::install()`<br>`module_condition()` → `Modules\Installer::condition()`<br>`get_module_install_status()` → `Modules\Installer::getInstallStatus()`<br>`get_racename()` → `Modules::getRaceName()`<br>includes `arraytourl.php`; `get_module_info()` sanitizes the name first |
| `lib/motd.php` | `motd_admin()` → `Motd::motdAdmin()`<br>`motditem()` → `Motd::motdItem()`<br>`pollitem()` → `Motd::pollItem()`<br>`motd_form()` → `Motd::motdForm()`<br>`motd_poll_form()` → `Motd::motdPollForm()`<br>`motd_del()` → `Motd::motdDel()` |
| `lib/mountname.php` | `getmountname()` → `MountName::getmountname()` |
| `lib/mounts.php` | `getmount()` → `Mounts::getmount()` |
| `lib/names.php` | `get_player_title()` → `Names::getPlayerTitle()`<br>`get_player_basename()` → `Names::getPlayerBasename()`<br>`change_player_name()` → `Names::changePlayerName()`<br>`change_player_ctitle()` → `Names::changePlayerCtitle()`<br>`change_player_title()` → `Names::changePlayerTitle()` |
| `lib/nav.php` | `blocknav()` → `Nav::blockNav()`<br>`unblocknav()` → `Nav::unblockNav()`<br>`appendcount()` → `Nav::appendCount()`<br>`appendlink()` → `Nav::appendLink()`<br>`set_block_new_navs()` → `Nav::setBlockNewNavs()`<br>`addnavheader()` → `Nav::addHeader()`<br>`addnavsubheader()` → `Nav::addSubHeader()`<br>`addnavcoloredsubheader()` → `Nav::addColoredSubHeader()`<br>`addnav_notl()` → `Nav::addNotl()`<br>`addnav()` → `Nav::add()`<br>`is_blocked()` → `Nav::isBlocked()`<br>`count_viable_navs()` → `Nav::countViableNavs()`<br>`checknavs()` → `Nav::checkNavs()`<br>`buildnavs()` → `Nav::buildNavs()`<br>`navcount()` → `Nav::navCount()`<br>`clearnav()` → `Nav::clearNav()`<br>`navsort()` → `Nav::navSort()`<br>`clearoutput()` → `Nav::clearOutput()` |
| `lib/nltoappon.php` | `nltoappon()` → `Nltoappon::convert()` |
| `lib/output.php` | `set_block_new_output()` → `Output::setBlockNewOutput()`<br>`rawoutput()` → `Output::rawOutput()`<br>`output_notl()` → `Output::outputNotl()`<br>`output()` → `Output::output()`<br>`debug()` → `Output::debug()`<br>`appoencode()` → `Output::appoencode()`<br>also defines `Lotgd\OutputCollector` (alias `output_collector`); the functions act on `Output::getInstance()` |
| `lib/output_array.php` | `output_array()` → `OutputArray::output()`<br>`code_array()` → `OutputArray::code()` |
| `lib/pageparts.php` | `page_header()` → `Page\Header::pageHeader()`<br>`popup()` → `PageParts::popup()`<br>`page_footer()` → `Page\Footer::pageFooter()`<br>`popup_header()` → `Page\Header::popupHeader()`<br>`popup_footer()` → `Page\Footer::popupFooter()`<br>`wipe_charstats()` → `Page\CharStats::wipe()`<br>`addcharstat()` → `Page\CharStats::add()`<br>`getcharstat()` → `Page\CharStats::get()`<br>`setcharstat()` → `Page\CharStats::set()`<br>`getcharstats()` → `Page\CharStats::render()`<br>`getcharstat_value()` → `Page\CharStats::value()`<br>`charstats()` → `Page\CharStats::display()`<br>`loadtemplate()` → `Template::loadTemplate()`<br>`maillink()` → `PageParts::mailLink()`<br>`maillinktabtext()` → `PageParts::mailLinkTabText()`<br>`motdlink()` → `PageParts::motdLink()` |
| `lib/partner.php` | `get_partner()` → `Partner::getPartner()` |
| `lib/php_generic_environment.php` | `sanitize_uri()` → `PhpGenericEnvironment::sanitizeUri()`<br>`php_generic_environment()` → `PhpGenericEnvironment::setup()` |
| `lib/playerfunctions.php` | `get_player_attack()` → `PlayerFunctions::getPlayerAttack()`<br>`explained_get_player_attack()` → `PlayerFunctions::explainedGetPlayerAttack()`<br>`get_player_defense()` → `PlayerFunctions::getPlayerDefense()`<br>`explained_get_player_defense()` → `PlayerFunctions::explainedGetPlayerDefense()`<br>`get_player_speed()` → `PlayerFunctions::getPlayerSpeed()`<br>`get_player_physical_resistance()` → `PlayerFunctions::getPlayerPhysicalResistance()`<br>`is_player_online()` → `PlayerFunctions::isPlayerOnline()`<br>`mass_is_player_online()` → `PlayerFunctions::massIsPlayerOnline()`<br>`get_player_dragonkillmod()` → `PlayerFunctions::getPlayerDragonkillmod()` |
| `lib/playersearch.php` | `playersearch_service()` → shared `PlayerSearch`<br>`playersearch_find_exact_login()` → `PlayerSearch::findExactLogin()`<br>`playersearch_find_by_display_name_pattern()` → `PlayerSearch::findByDisplayNamePattern()`<br>`playersearch_find_by_display_name_fuzzy()` → `PlayerSearch::findByDisplayNameFuzzy()`<br>`playersearch_find_for_transfer()` → `PlayerSearch::findForTransfer()` |
| `lib/pullurl.php` | `pullurl()` → `PullUrl::pull()` |
| `lib/pvplist.php` | `pvplist()` → `Pvp::listTargets()` |
| `lib/pvpsupport.php` | `setup_target()` → `Pvp::setupTarget()`<br>`pvpvictory()` → `Pvp::victory()`<br>`pvpdefeat()` → `Pvp::defeat()` |
| `lib/pvpwarning.php` | `pvpwarning()` → `Pvp::warn()` |
| `lib/redirect.php` | `redirect()` → `Redirect::redirect()` |
| `lib/safeescape.php` | `safeescape()` → `SafeEscape::escape()` |
| `lib/sanitize.php` | `sanitize()` → `Sanitize::sanitize()`<br>`newline_sanitize()` → `Sanitize::newlineSanitize()`<br>`color_sanitize()` → `Sanitize::colorSanitize()`<br>`comment_sanitize()` → `Sanitize::commentSanitize()`<br>`logdnet_sanitize()` → `Sanitize::logdnetSanitize()`<br>`full_sanitize()` → `Sanitize::stripAllColorCodes()`<br>`cmd_sanitize()` → `Sanitize::cmdSanitize()`<br>`comscroll_sanitize()` → `Sanitize::comscrollSanitize()`<br>`prevent_colors()` → `Sanitize::preventColors()`<br>`translator_uri()` → `Sanitize::translatorUri()`<br>`translator_page()` → `Sanitize::translatorPage()`<br>`modulename_sanitize()` → `Sanitize::modulenameSanitize()`<br>`stripslashes_array()` → `Sanitize::stripslashesArray()`<br>`sanitize_name()` → `Sanitize::sanitizeName()`<br>`sanitize_colorname()` → `Sanitize::sanitizeColorname()`<br>`sanitize_html()` → `Sanitize::sanitizeHtml()`<br>`sanitize_mb()` → `Sanitize::sanitizeMb()` |
| `lib/saveuser.php` | `saveuser()` → `Accounts::saveUser()` |
| `lib/sendmail.php` | `send_email()` → `Mail::send()` |
| `lib/serialization.php` | `safe_unserialize()` → `Serialization::safeUnserialize()`<br>`is_valid_serialized()` → `Serialization::isValidSerialized()` |
| `lib/serverfunctions.class.php` | no functions. Class alias `LotgdServerFunctions` = `ServerFunctions` |
| `lib/settings.class.php` | no functions. Class alias `settings` = `Settings` |
| `lib/settings.php` | `savesetting()` → `Settings::saveSetting()`<br>`loadsettings()`<br>`clearsettings()` → `Settings::clearSettings()`<br>`getsetting()` → `Settings::getSetting()`<br>`get_admin_email()` → `Settings::getSetting('gameadminemail')`<br>`getsetting()` returns the default when the `settings` table is missing; `loadsettings()` does nothing (settings load on demand); `clearsettings()` also replaces the `Settings` instance |
| `lib/show_backtrace.php` | `show_no_backtrace()` → `Backtrace::showNoBacktrace()`<br>`show_backtrace()` → `Backtrace::show()`<br>`backtrace_getType()` → `Backtrace::getType()` |
| `lib/showform.php` | `showform()` → `Forms::showForm()` |
| `lib/spell.php` | `spell()` → `Spell::check()` |
| `lib/sql.php` | `sql_error()` → `Sql::error()` |
| `lib/stripslashes_deep.php` | `stripslashes_deep()` → `Stripslashes::deep()` |
| `lib/su_access.php` | `check_su_access()` → `SuAccess::check()` |
| `lib/substitute.php` | `substitute()` → `Substitute::apply()`<br>`substitute_array()` → `Substitute::applyArray()` |
| `lib/superusernav.php` | `superusernav()` → `Nav\SuperuserNav::render()` |
| `lib/systemmail.php` | `systemmail()` → `Mail::systemMail()` |
| `lib/tabledescriptor.php` | `synctable()` → `MySQL\TableDescriptor::synctable()`<br>`table_create_from_descriptor()` → `MySQL\TableDescriptor::tableCreateFromDescriptor()`<br>`table_create_descriptor()` → `MySQL\TableDescriptor::tableCreateDescriptor()`<br>`descriptor_createsql()` → `MySQL\TableDescriptor::descriptorCreateSql()`<br>`descriptor_sanitize_type()` → `MySQL\TableDescriptor::descriptorSanitizeType()` |
| `lib/taunt.php` | `select_taunt()` → `Battle::selectTaunt()`<br>`select_taunt_array()` → `Battle::selectTauntArray()` |
| `lib/template.php` | `templatereplace()` → `Template::templateReplace()`<br>`prepare_template()` → `Template::prepareTemplate()` |
| `lib/tempstat.php` | `apply_temp_stat()` → `PlayerFunctions::applyTempStat()`<br>`check_temp_stat()` → `PlayerFunctions::checkTempStat()`<br>`suspend_temp_stats()` → `PlayerFunctions::suspendTempStats()`<br>`restore_temp_stats()` → `PlayerFunctions::restoreTempStats()`<br>also sets up `$temp_user_stats` |
| `lib/titles.php` | `valid_dk_title()` → `PlayerFunctions::validDkTitle()`<br>`get_dk_title()` → `PlayerFunctions::getDkTitle()` |
| `lib/translator.php` | `translator_setup()` → `Translator::translatorSetup()`<br>`translate()` → `Translator::translate()`<br>`translate_inline()` → `Translator::translateInline()`<br>`translate_mail()` → `Translator::translateMail()`<br>`tl()` → `Translator::tl()`<br>`translate_loadnamespace()` → `Translator::translateLoadNamespace()`<br>`tlschema()` → `Translator::tlschema()`<br>`tlbutton_push()` → `Translator::tlbuttonPush()`<br>`tlbutton_pop()` → `Translator::tlbuttonPop()`<br>`enable_translation()` → `Translator::enableTranslation()`<br>`translator_check_collect_texts()` → `Translator::translatorCheckCollectTexts()`<br>`sprintf_translate()` → `Translator::sprintfTranslate()` |
| `lib/villagenav.php` | `villagenav()` → `Nav\VillageNav::render()` |

## Migration Guide

1. Identify calls to global functions from `lib/`. For example `addnav()` or `mail_delete_message()`; the table above names the target.
2. Replace the function call with the equivalent method on the namespaced class. Example:

```php
// Old
addnav('Return', 'village.php');

// New
\Lotgd\Nav::add('Return', 'village.php');
```

3. Remove any `require_once 'lib/xyz.php'` lines when the class is autoloaded via Composer.
4. Test the module. Most wrappers only forward the call. Differences to watch:
   - `httpget()`, `httppost()`, `httpallget()`, `httpallpost()` and `postparse()` add slashes; `Lotgd\Http` does not. Bind the raw values as query parameters instead of building SQL strings.
   - `output()`, `rawoutput()`, `debug()`, `appoencode()` become methods of `Lotgd\Output::getInstance()`, and `getsetting()`/`savesetting()` of `Lotgd\Settings::getInstance()`; they are not static.
   - The `datacache` functions become methods of `Lotgd\DataCache::getInstance()`.

Dropping the wrappers entirely will reduce global function usage and makes dependencies explicit. New modules should avoid including `lib/*.php` and instead rely solely on the namespaced API.

