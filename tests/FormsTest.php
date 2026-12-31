<?php

declare(strict_types=1);

namespace Lotgd\Tests;

use Lotgd\Forms;
use Lotgd\Output;
use PHPUnit\Framework\TestCase;

final class FormsTest extends TestCase
{
    protected function setUp(): void
    {
        global $forms_output;
        $forms_output = '';
        Output::setInstance(null);
    }

    public function testCheckboxChecked(): void
    {
        Forms::showForm(['flag' => 'Flag,checkbox'], ['flag' => 1]);
        $output = Output::getInstance()->getRawOutput();
        $this->assertStringContainsString("type='checkbox' name='flag' value='1' checked", $output);
    }

    public function testCheckboxUnchecked(): void
    {
        Forms::showForm(['flag' => 'Flag,checkbox'], ['flag' => 0]);
        $output = Output::getInstance()->getRawOutput();
        $this->assertStringContainsString("type='checkbox' name='flag' value='1'", $output);
        $this->assertStringNotContainsString('checked', $output);
    }

    public function testAnUncheckedCheckboxIsSentAsOff(): void
    {
        Forms::showForm(['flag' => 'Flag,checkbox'], ['flag' => 1]);
        $output = Output::getInstance()->getRawOutput();

        $off = strpos($output, "type='hidden' name='flag' value='0'");
        $box = strpos($output, "type='checkbox' name='flag'");
        $this->assertIsInt($off);
        $this->assertIsInt($box);
        // The last value of a name counts, so the box has to follow.
        $this->assertLessThan($box, $off);
    }

    public function testAnOptionWithTheValueZeroDoesNotEndTheList(): void
    {
        Forms::showForm(['pick' => 'Pick,radio,0,Never,1,Always'], ['pick' => '0']);
        $output = Output::getInstance()->getRawOutput();

        $this->assertStringContainsString("name='pick' value='0' checked", $output);
        $this->assertStringContainsString("name='pick' value='1'", $output);
    }

    public function testThemeFieldSkipsInvalidDirectories(): void
    {
        $base = dirname(__DIR__) . '/templates_twig';
        $tempDir = $base . '/test_no_config';
        $hiddenDir = $base . '/.git';

        mkdir($tempDir);
        mkdir($hiddenDir);

        try {
            Forms::showForm(['skin' => 'Skin,theme'], ['skin' => 'aurora']);
        } finally {
            rmdir($tempDir);
            rmdir($hiddenDir);
        }
        $output = Output::getInstance()->getRawOutput();
        $this->assertStringNotContainsString("value='twig:test_no_config'", $output);
        $this->assertStringNotContainsString("value='twig:.git'", $output);
    }

    public function testThemeFieldHandlesNullValue(): void
    {
        Forms::showForm(['skin' => 'Skin,theme'], ['skin' => null]);
        $output = Output::getInstance()->getRawOutput();
        $this->assertStringContainsString("<option value='' selected>---</option>", $output);
    }
}
