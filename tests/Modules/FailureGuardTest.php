<?php

declare(strict_types=1);

namespace Lotgd\Tests\Modules;

use Lotgd\ErrorHandler;
use Lotgd\Modules;
use Lotgd\Modules\FailureGuard;
use Lotgd\Modules\ModuleManager;
use Lotgd\Nav;
use Lotgd\Output;
use Lotgd\Tests\Stubs\Database;
use Lotgd\Tests\Stubs\DummySettings;
use Lotgd\Tests\Stubs\PHPMailer;
use Lotgd\Translator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A module that throws in a hook or an event is left out and reported; it does
 * not take the page down -- except where going on without it would be unsafe.
 */
final class FailureGuardTest extends TestCase
{
    private const MODULES = ['fgbroken', 'fgfine', 'fgasks'];

    protected function setUp(): void
    {
        global $session, $settings, $mail_sent_count;

        $mail_sent_count = 0;
        new PHPMailer();
        $settings = new DummySettings([
            'notify_on_error' => 1,
            'notify_address' => 'admin@example.com',
            'gameadminemail' => 'admin@example.com',
            'usedatacache' => 0,
            'charset' => 'UTF-8',
        ]);
        $session = [
            'user' => ['acctid' => 1, 'name' => 'Tester', 'superuser' => 0, 'gold' => 100, 'specialinc' => '', 'specialmisc' => ''],
            'allowednavs' => [],
        ];

        Output::getInstance()->resetOutput();
        ErrorHandler::resetReportedFailures();
        Modules::resetState();
        Nav::resetState();

        $throwing = <<<'PHP'
            global $session;
            $session['user']['gold'] = 0;
            $session['user']['specialinc'] = 'module:fgbroken';
            \Lotgd\Translator::getInstance()->setSchema('leaked');
            if (\Lotgd\Modules\ModuleManager::getCurrentHook() === 'resets') {
                \Lotgd\Output::getInstance()->resetOutput();
            }
            \Lotgd\Output::getInstance()->rawOutput('<table>HALF DONE');
            \Lotgd\Nav::add('Leap', 'forest.php?op=leap');
            ob_start();
            throw new \RuntimeException('secret <detail>');
            PHP;
        $this->writeModule('fgbroken', $throwing);
        $this->writeModule('fgfine', '');
    }

    protected function tearDown(): void
    {
        foreach (self::MODULES as $module) {
            @unlink($this->path($module));
            unset(Database::$queryCacheResults['inject-' . $module]);
        }
        foreach (array_keys(Database::$queryCacheResults) as $key) {
            if (str_starts_with((string) $key, 'hook-') || str_starts_with((string) $key, 'event-')) {
                unset(Database::$queryCacheResults[$key]);
            }
        }
        Output::getInstance()->resetOutput();
        ErrorHandler::resetReportedFailures();
        Modules::resetState();
        Nav::resetState();
        unset($GLOBALS['settings']);
    }

    public function testBrokenHookIsLeftOutAndTheOthersRun(): void
    {
        $this->expectErrorLog();
        global $session;

        $this->hook('village');
        Output::getInstance()->rawOutput('before');
        $buffers = ob_get_level();
        $schema = Translator::getNamespace();
        ModuleManager::setMostRecentModule('caller');

        $result = Modules::hook('village', ['seen' => []]);

        self::assertSame(['fgfine'], $result['seen']);
        self::assertSame(100, $session['user']['gold']);
        self::assertSame($buffers, ob_get_level());
        self::assertSame($schema, Translator::getNamespace());
        self::assertSame('caller', ModuleManager::getMostRecentModule());

        $output = (string) Output::getInstance()->getOutput();
        self::assertStringStartsWith('before', $output);
        self::assertStringNotContainsString('HALF DONE', $output);
    }

    public function testPlayerSeesOnlyTheModuleNameAndTheOperatorIsTold(): void
    {
        $this->expectErrorLog();
        $this->hook('village');

        Modules::hook('village', ['seen' => []]);
        Modules::hook('village', ['seen' => []]);

        $output = (string) Output::getInstance()->getOutput();
        self::assertSame(1, substr_count($output, "An error occurred in the module 'fgbroken'."));
        self::assertStringContainsString('colLtRed', $output);
        self::assertStringNotContainsString('secret', $output);
        self::assertStringNotContainsString('fgbroken.php', $output);
        self::assertStringNotContainsString('stacktrace', $output);

        self::assertSame(1, $GLOBALS['mail_sent_count']);
    }

    public function testMegauserSeesTheApplicationErrorInThePage(): void
    {
        $this->expectErrorLog();
        global $session;

        $session['user']['superuser'] = SU_MEGAUSER;
        $this->hook('village');

        Modules::hook('village', ['seen' => []]);

        $output = (string) Output::getInstance()->getOutput();
        self::assertStringContainsString('Application Error', $output);
        self::assertStringContainsString('secret &lt;detail&gt;', $output);
        self::assertStringContainsString('fgbroken.php', $output);
        self::assertStringContainsString('stacktrace', $output);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function criticalHooks(): array
    {
        $cases = [];
        foreach (FailureGuard::CRITICAL_HOOKS as $hook) {
            $cases[$hook] = [$hook];
        }

        return $cases;
    }

    #[DataProvider('criticalHooks')]
    public function testCriticalHookStillEndsThePage(string $hook): void
    {
        $this->hook($hook);
        $buffers = ob_get_level();

        try {
            Modules::hook($hook, ['seen' => []]);
            self::fail('The error was swallowed.');
        } catch (\RuntimeException $error) {
            self::assertSame('secret <detail>', $error->getMessage());
        } finally {
            while (ob_get_level() > $buffers) {
                ob_end_clean();
            }
        }
    }

    /**
     * A module that asks a critical hook itself and gets the error must not go
     * on to what it asked permission for.
     */
    public function testModuleAskingABrokenCriticalHookStopsThere(): void
    {
        $this->expectErrorLog();
        $this->writeModule('fgasks', <<<'PHP'
            \Lotgd\Modules::hook('insertcomment', ['seen' => []]);
            $GLOBALS['fgasks_went_on'] = true;
            PHP);
        $this->hook('insertcomment', ['fgbroken']);
        $this->hook('village', ['fgasks', 'fgfine']);

        $result = Modules::hook('village', ['seen' => []]);

        self::assertArrayNotHasKey('fgasks_went_on', $GLOBALS);
        self::assertSame(['fgfine'], $result['seen']);
    }

    public function testOutputResetByTheBrokenModuleComesBack(): void
    {
        $this->expectErrorLog();
        $this->hook('resets');
        Output::getInstance()->rawOutput('before');

        Modules::hook('resets', ['seen' => []]);

        $output = (string) Output::getInstance()->getOutput();
        self::assertStringStartsWith('before', $output);
        self::assertStringNotContainsString('HALF DONE', $output);
    }

    public function testErrorInsideATransactionReachesWhoeverOpenedIt(): void
    {
        $this->hook('village');
        $connection = Database::getDoctrineConnection();
        $connection->beginTransaction();
        $buffers = ob_get_level();

        try {
            Modules::hook('village', ['seen' => []]);
            self::fail('The error was swallowed.');
        } catch (\RuntimeException $error) {
            self::assertSame('secret <detail>', $error->getMessage());
        } finally {
            $connection->rollBack();
            while (ob_get_level() > $buffers) {
                ob_end_clean();
            }
        }
    }

    /**
     * The registration of a module whose file was deleted without uninstalling
     * it: its chance requires a file that is gone.
     */
    public function testEventOfADeletedModuleDoesNotStopTheOthers(): void
    {
        $this->expectErrorLog();
        Database::$queryCacheResults['event-forest-0'] = [
            ['modulename' => 'fggone', 'event_chance' => "@require_once('modules/fggone.php'); return 100;"],
            ['modulename' => 'fgfine', 'event_chance' => 'return 40;'],
        ];
        Database::$queryCacheResults['hook-collect-events'] = [];
        $buffers = ob_get_level();

        $events = Modules::collectEvents('forest');

        self::assertSame([0, 40], array_column($events, 'rawchance'));
        self::assertSame($buffers, ob_get_level());
        self::assertStringContainsString("in the module 'fggone'", (string) Output::getInstance()->getOutput());
    }

    public function testBrokenEventLeavesThePlayerFree(): void
    {
        $this->expectErrorLog();
        global $session;

        Nav::add('Other');
        Nav::add('Healer', 'healer.php');
        $count = Nav::navCount();

        Modules::doEvent('forest', 'fgbroken', false, 'forest.php?');

        self::assertSame('', $session['user']['specialinc']);
        self::assertSame(100, $session['user']['gold']);
        self::assertSame($count, Nav::navCount());
        self::assertCount(1, Nav::getSections()['Other']->getItems());
        self::assertStringContainsString("in the module 'fgbroken'", (string) Output::getInstance()->getOutput());
    }

    /**
     * @param list<string> $modules
     */
    private function hook(string $name, array $modules = ['fgbroken', 'fgfine']): void
    {
        $rows = [];
        foreach ($modules as $module) {
            $rows[] = ['modulename' => $module, 'location' => $name, 'hook_callback' => $module . '_dohook', 'whenactive' => ''];
        }
        Database::$queryCacheResults['hook-' . $name] = $rows;
    }

    private function path(string $module): string
    {
        return dirname(__DIR__, 2) . '/modules/' . $module . '.php';
    }

    private function writeModule(string $module, string $body): void
    {
        file_put_contents($this->path($module), <<<PHP
            <?php
            function {$module}_getmoduleinfo(): array
            {
                return ['name' => '$module', 'version' => '1.0', 'author' => 'Test', 'category' => 'Test', 'download' => ''];
            }
            function {$module}_install(): bool
            {
                return true;
            }
            function {$module}_uninstall(): bool
            {
                return true;
            }
            function {$module}_dohook(string \$hookname, array \$args): array
            {
                $body
                \$args['seen'][] = '$module';
                return \$args;
            }
            function {$module}_runevent(string \$type, string \$link): void
            {
                $body
            }
            PHP);
        Database::$queryCacheResults['inject-' . $module] = [[
            'modulename' => $module,
            'active' => 1,
            'filemoddate' => date('Y-m-d H:i:s', (int) filemtime($this->path($module))),
            'infokeys' => '|name|version|author|category|download|',
            'version' => '1.0',
        ]];
    }
}
