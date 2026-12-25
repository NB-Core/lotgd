<?php

declare(strict_types=1);

/**
 * Collects formatted page output which can later be rendered by the template.
 * Refactored from the legacy output_collector class in lib/output.php.
 */

namespace Lotgd;

use Lotgd\DumpItem;
use Lotgd\HolidayText;
use Lotgd\Translator;
use Lotgd\Sanitize;
use Lotgd\Modules\ModuleManager;
use Lotgd\AssetManifest;

class Output
{
    public const VENDOR_BUCKET_PRE = 'pre';
    public const VENDOR_BUCKET_MID = 'mid';
    public const VENDOR_BUCKET_DEFAULT = 'default';

    private static ?self $instance = null;
    /** @var array<string, array<string, array{library: string, type: string, bucket: string}>> */
    private static array $vendorAssets = [
        self::VENDOR_BUCKET_PRE => [],
        self::VENDOR_BUCKET_MID => [],
        self::VENDOR_BUCKET_DEFAULT => [],
    ];
    /** @var string[] */
    private static array $headMarkup = [];

    private $output;             // text collected for display
    private $block_new_output;   // whether new output should be ignored
    private $colors;             // color code => CSS class
    private $colormap;           // color code keys
    private $colormap_esc;       // escaped color code keys
    private $nestedtags;         // open html tags during output
    private $nestedtags_eval;    // eval callbacks for special tags

    /**
     * Initialize with default color codes and tag tracking.
     */
    public function __construct()
    {
        $this->output           = '';
        $this->nestedtags       = [];
        $this->nestedtags_eval  = [];
        $this->block_new_output = false;
        $this->nestedtags['font'] = false;
        $this->nestedtags['div']  = false;
        $this->nestedtags['span'] = false;
        $this->nestedtags['i']    = false;
        $this->nestedtags['b']    = false;
        $this->nestedtags['<']    = false;
        $this->nestedtags['>']    = false;
        $this->nestedtags['B']    = false;
        $this->colors = [
            '1' => 'colDkBlue',
            '2' => 'colDkGreen',
            '3' => 'colDkCyan',
            '4' => 'colDkRed',
            '5' => 'colDkMagenta',
            '6' => 'colDkYellow',
            '7' => 'colDkWhite',
            '!' => 'colLtBlue',
            '@' => 'colLtGreen',
            '#' => 'colLtCyan',
            '$' => 'colLtRed',
            '%' => 'colLtMagenta',
            '^' => 'colLtYellow',
            '&' => 'colLtWhite',
            'q' => 'colDkOrange',
            'Q' => 'colLtOrange',
            ')' => 'colLtBlack',
            'R' => 'colRose',
            'V' => 'colBlueViolet',
            'v' => 'coliceviolet',
            'g' => 'colXLtGreen',
            'G' => 'colXLtGreen',
            'T' => 'colDkBrown',
            't' => 'colLtBrown',
            '~' => 'colBlack',
            'e' => 'colDkRust',
            'E' => 'colLtRust',
            'j' => 'colMdGrey',
            'J' => 'colMdBlue',
            'l' => 'colDkLinkBlue',
            'L' => 'colLtLinkBlue',
            'x' => 'colburlywood',
            'X' => 'colbeige',
            'y' => 'colkhaki',
            'Y' => 'coldarkkhaki',
            'k' => 'colaquamarine',
            'K' => 'coldarkseagreen',
            'p' => 'collightsalmon',
            'P' => 'colsalmon',
            'm' => 'colwheat',
            'M' => 'coltan',
        ];
        // build maps used by sanitize functions
        $this->setColorMap();
    }

    /**
     * Retrieve the global Output instance.
     */
    public static function getInstance(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * Override the global Output instance (primarily for tests).
     */
    public static function setInstance(?self $instance): void
    {
        self::$instance = $instance;
    }

    /**
     * Queue a vendor asset for inclusion in the page header.
     */
    public static function requireVendorAsset(string $library, string $type, string $bucket = self::VENDOR_BUCKET_DEFAULT): void
    {
        $bucket = self::normalizeVendorBucket($bucket);
        $key = sprintf('%s:%s', $library, $type);
        self::$vendorAssets[$bucket][$key] = ['library' => $library, 'type' => $type, 'bucket' => $bucket];
    }

    /**
     * Render queued vendor assets as link/script tags.
     */
    public static function renderVendorAssets(string $bucket = self::VENDOR_BUCKET_DEFAULT): string
    {
        $bucket = self::normalizeVendorBucket($bucket);
        if (self::$vendorAssets[$bucket] === []) {
            return '';
        }

        $markup = [];
        foreach (self::$vendorAssets[$bucket] as $asset) {
            $url = AssetManifest::url($asset['library'], $asset['type']);
            if ($url === '') {
                continue;
            }
            $safeUrl = htmlspecialchars($url, ENT_QUOTES);
            if ($asset['type'] === 'css') {
                $markup[] = sprintf('<link rel="stylesheet" href="%s">', $safeUrl);
                continue;
            }
            if ($asset['type'] === 'js') {
                $markup[] = sprintf('<script src="%s"></script>', $safeUrl);
            }
        }

        return $markup === [] ? '' : implode("\n", $markup) . "\n";
    }

    private static function normalizeVendorBucket(string $bucket): string
    {
        $bucket = strtolower($bucket);
        if (in_array($bucket, [self::VENDOR_BUCKET_PRE, self::VENDOR_BUCKET_MID, self::VENDOR_BUCKET_DEFAULT], true)) {
            return $bucket;
        }

        return self::VENDOR_BUCKET_DEFAULT;
    }

    /**
     * Queue raw markup for inclusion in the page head.
     */
    public static function addHeadMarkup(string $markup): void
    {
        if (trim($markup) === '') {
            return;
        }

        self::$headMarkup[] = $markup;
    }

    /**
     * Render queued head markup.
     */
    public static function renderHeadMarkup(): string
    {
        if (self::$headMarkup === []) {
            return '';
        }

        return implode("\n", self::$headMarkup) . "\n";
    }

    /**
     * Append raw text to the output buffer.
     */
    public function rawOutput(string $indata): void
    {
        if ($this->block_new_output) {
            return;
        }
        $this->output .= $indata . "\n";
    }

    /**
     * Handle color encoding and append to the output buffer.
     */
    public function outputNotl()
    {
        if ($this->block_new_output) {
            return;
        }

        $args = func_get_args();

        if (! $args) {
            return;
        }

        $priv = false;
        if (end($args) === true) {
            array_pop($args);
            $priv = true;
        }

        $args = array_values($args);
        $out  =& $args[0];

        if (count($args) > 1) {
            $out    = str_replace("`%", "`%%", $out);
            $values = [];

            foreach (array_slice($args, 1) as $param) {
                if (is_array($param) && array_is_list($param) && $param !== [] && isset($param[0]) && is_string($param[0])) {
                    $format      = str_replace("`%", "`%%", $param[0]);
                    $replacements = array_slice($param, 1);

                    $values[] = vsprintf($format, $replacements);
                } else {
                    $values[] = $param;
                }
            }

            $out = vsprintf($out, $values);
        }

        if ($priv == false) {
            $out = HolidayText::holidayize($out, 'output');
        }
        $out = $this->appoencode($out, $priv);
        $this->output .= Translator::tlbuttonPop() . $out . "\n";
    }

    /**
     * Translate a string and add it to the buffer with formatting.
     */
    public function output()
    {
        if ($this->block_new_output) {
            return;
        }
        $args = func_get_args();
        if ($args !== [] && is_array($args[0])) {
            // A message with its arguments, as Substitute::applyArray() and
            // module texts give it: the format is what gets translated.
            $args = array_values($args[0]);
        }
        if ($args === []) {
            return;
        }
        $schema = false;
        if (is_bool($args[0]) && array_shift($args)) {
            $schema = array_shift($args);
        }
        if ($args === []) {
            return;
        }
        // A message that is missing (null) or a number is shown as text; the
        // translator only takes strings.
        if (!is_string($args[0]) && !is_array($args[0])) {
            $args[0] = is_scalar($args[0]) ? (string) $args[0] : '';
        }
        $args[0] = Translator::translate($args[0], is_string($schema) ? $schema : false);
        call_user_func_array([$this, 'outputNotl'], $args);
    }

    /**
     * Reset buffered output and related state for clean test runs.
     */
    public function resetOutput(): void
    {
        $this->output = '';
        $this->block_new_output = false;
        $this->nestedtags = [
            'font' => false,
            'div'  => false,
            'span' => false,
            'i'    => false,
            'b'    => false,
            '<'    => false,
            '>'    => false,
            'B'    => false,
        ];
        $this->nestedtags_eval = [];
    }

    /**
     * Get the formatted output closing any left open tags.
     */
    public function getOutput()
    {
        $output = $this->output;
        // What each code opened, so a page that leaves one open still ends
        // with balanced markup. openTag() keeps them in the order they were
        // opened, so the reverse closes innermost first.
        $closers = [
            'font' => '</span>', 'span' => '</span>', 'div' => '</div>',
            '<' => '</div>', '>' => '</div>', 'B' => '</em>', 'i' => '</i>', 'b' => '</b>',
        ];
        foreach (array_reverse($this->nestedtags, true) as $key => $val) {
            if ($val === true && isset($closers[$key])) {
                $output .= $closers[$key];
            }
        }
        return $output;
    }

    /**
     * Return raw buffered output without adding closing tags.
     */
    public function getRawOutput()
    {
        return $this->output;
    }

    /**
     * Where the output stands now, for restore().
     *
     * @return array{length: int, nestedtags: array, nestedtags_eval: array, blocked: bool}
     */
    public function capture(): array
    {
        return [
            'length' => strlen((string) $this->output),
            'nestedtags' => $this->nestedtags,
            'nestedtags_eval' => $this->nestedtags_eval,
            'blocked' => $this->block_new_output,
        ];
    }

    /**
     * Take back everything added since capture().
     *
     * @param array{length: int, nestedtags: array, nestedtags_eval: array, blocked: bool} $state
     */
    public function restore(array $state): void
    {
        $this->output = substr((string) $this->output, 0, $state['length']);
        $this->nestedtags = $state['nestedtags'];
        $this->nestedtags_eval = $state['nestedtags_eval'];
        $this->block_new_output = $state['blocked'];
    }

    /**
     * Enable or disable output collection.
     */
    public function setBlockNewOutput($block)
    {
        $this->block_new_output = ($block ? true : false);
    }

    /**
     * Determine whether new output is blocked.
     */
    public function getBlockNewOutput()
    {
        return $this->block_new_output;
    }

    /**
     * Add debug information to the output stream.
     */
    public function debug($text, $force = false)
    {
        global $session;

        $temp = $this->getBlockNewOutput();
        $this->setBlockNewOutput(false);

        if ($force || (isset($session['user']['superuser']) && ($session['user']['superuser'] & SU_DEBUG_OUTPUT))) {
            if (is_array($text)) {
                $text = $this->appoencode(DumpItem::dump($text), true);
            }

            $origin = ModuleManager::getMostRecentModule() ?? '';

            if ('' === $origin) {
                $trace  = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
                $origin = basename($trace[2]['file'] ?? '');
            }

            $text = "{$origin}: {$text}";

            // Toggle visibility of debug output to make the page cleaner if you want to
            $this->rawOutput("<button onclick=\"this.nextElementSibling.classList.toggle('hidden');\">Show Debug Output</button><div class='debug'>$text</div>");
        }

        $this->setBlockNewOutput($temp);
    }

    /**
     * Replace lotgd colour codes within a string by HTML tags.
     */
    public function appoencode($data, $priv = false)
    {
        $settings = Settings::hasInstance() ? Settings::getInstance() : null;
        $charset = $settings instanceof Settings
            ? $settings->getSetting('charset', 'UTF-8')
            : 'UTF-8';
        $start = 0;
        $out   = '';
        if (($pos = strpos($data, '`')) !== false) {
            do {
                ++$pos;
                if (!isset($data[$pos])) {
                    continue;
                }
                if ($priv === false) {
                    $out .= HTMLEntities(substr($data, $start, $pos - $start - 1), ENT_COMPAT, $charset);
                } else {
                    $out .= substr($data, $start, $pos - $start - 1);
                }
                $start = $pos + 1;
                if (isset($data[$pos]) && isset($this->colors[$data[$pos]])) {
                    if ($this->nestedtags['font']) {
                        $out .= '</span>';
                    }
                    // Always: the new span is the most recently opened tag, so
                    // getOutput() closes it before a tag opened after the old one.
                    $this->openTag('font');
                    $out .= "<span class='" . $this->colors[$data[$pos]] . "'>";
                } else {
                    if (isset($this->nestedtags_eval[$data[$pos]])) {
                        $func = $this->nestedtags_eval[$data[$pos]];
                        eval($func);
                        continue;
                    }
                    switch ($data[$pos]) {
                        case 'n':
                            $out .= "<br>\n";
                            break;
                        case '0':
                            if ($this->nestedtags['font']) {
                                $out .= '</span>';
                            }
                            $this->nestedtags['font'] = false;
                            break;
                        case 'b':
                            if ($this->nestedtags['b']) {
                                $out .= '</b>';
                                $this->nestedtags['b'] = false;
                            } else {
                                $this->openTag('b');
                                $out .= '<b>';
                            }
                            break;
                        case 'i':
                            if ($this->nestedtags['i']) {
                                $out .= '</i>';
                                $this->nestedtags['i'] = false;
                            } else {
                                $this->openTag('i');
                                $out .= '<i>';
                            }
                            break;
                        case 'c':
                            if ($this->nestedtags['div']) {
                                $out .= '</div>';
                                $this->nestedtags['div'] = false;
                            } else {
                                $this->openTag('div');
                                $out .= "<div align='center'>";
                            }
                            break;
                        case 'B':
                            if ($this->nestedtags['B']) {
                                $out .= '</em>';
                                $this->nestedtags['B'] = false;
                            } else {
                                $this->openTag('B');
                                $out .= '<em>';
                            }
                            break;
                        case '>':
                            if ($this->nestedtags['>']) {
                                $this->nestedtags['>'] = false;
                                $out .= '</div>';
                            } else {
                                $this->openTag('>');
                                $out .= "<div style='float: right; clear: right;'>";
                            }
                            break;
                        case '<':
                            if ($this->nestedtags['<']) {
                                $this->nestedtags['<'] = false;
                                $out .= '</div>';
                            } else {
                                $this->openTag('<');
                                $out .= "<div style='float: left; clear: left;'>";
                            }
                            break;
                        case 'H':
                            if ($this->nestedtags['span']) {
                                $out .= '</span>';
                                $this->nestedtags['span'] = false;
                            } else {
                                $this->openTag('span');
                                $out .= "<span class='navhi'>";
                            }
                            break;
                        case 'w':
                            global $session;
                            if (!isset($session['user']['weapon'])) {
                                $session['user']['weapon'] = '';
                            }
                            $out .= Sanitize::sanitize($session['user']['weapon']);
                            break;
                        case '`':
                            $out .= '`';
                            ++$pos;
                            break;
                        default:
                            $out .= '`' . $data[$pos];
                    }
                }
            } while (($pos = strpos($data, '`', $pos)) !== false);
        }
        if ($priv === false) {
            $out .= HTMLEntities(substr($data, $start), ENT_COMPAT, $charset);
        } else {
            $out .= substr($data, $start);
        }
        return $out;
    }

    public function setColorMap()
    {
        $escape = [')', '$', '(', '[', ']', '{', '}'];
        $cols   = $this->colors;
        foreach ($escape as $letter) {
            if (isset($cols[$letter])) {
                $cols['\\' . $letter] = $cols[$letter];
            }
            unset($cols[$letter]);
        }
        $this->colormap_esc = array_keys($cols); // codes used for sanitizing
        $this->colormap     = array_keys($this->colors);
    }

    public function getColors()
    {
        return $this->colors;
    }

    public function setColors($colors)
    {
        $this->colors = $colors;
        $this->setColorMap();
    }

    /**
     * Mark a tag open and move it to the end, so the open tags stay in the
     * order they were opened and getOutput() can close innermost first.
     */
    private function openTag(string $tag): void
    {
        unset($this->nestedtags[$tag]);
        $this->nestedtags[$tag] = true;
    }

    public function getNestedTags()
    {
        return $this->nestedtags;
    }

    public function setNestedTags($tags)
    {
        $this->nestedtags = $tags;
    }

    public function setNestedTagEval($nested_eval)
    {
        $this->nestedtags_eval = $nested_eval;
    }

    public function getNestedTagEval()
    {
        return $this->nestedtags_eval;
    }

    public function hasOpenFont(): bool
    {
        return !empty($this->nestedtags['font']);
    }

    public function closeOpenFont(): void
    {
        if ($this->hasOpenFont()) {
            $this->appoencode('`0');
        }
    }

    public function getColormap()
    {
        return implode('', $this->colormap);
    }

    public function getColormapEscaped()
    {
        return implode('', $this->colormap_esc);
    }

    public function getColormapEscapedArray()
    {
        return $this->colormap_esc;
    }
}
