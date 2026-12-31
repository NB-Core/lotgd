<?php

declare(strict_types=1);

use Lotgd\MySQL\Database;
use Doctrine\DBAL\ParameterType;
use Lotgd\Translator;
use Lotgd\SuAccess;
use Lotgd\Nav\SuperuserNav;
use Lotgd\Dhms;
use Lotgd\Nav;
use Lotgd\Page\Header;
use Lotgd\Page\Footer;
use Lotgd\Http;
use Lotgd\Settings;

// translator ready
// addnews ready
// mail ready


use Lotgd\Output;

require_once __DIR__ . "/common.php";

$settings = Settings::getInstance();
$output = Output::getInstance();

Translator::getInstance()->setSchema("referers");

SuAccess::check(SU_EDIT_CONFIG);

$conn = Database::getDoctrineConnection();
$referersTable = Database::prefix('referers');
$expireContent = (int) $settings->getSetting('expirecontent', 180);
// 0 keeps content forever, here as everywhere else.
if ($expireContent > 0) {
    $conn->executeStatement(
        "DELETE FROM {$referersTable} WHERE last < :cutoff",
        ['cutoff' => date("Y-m-d H:i:s", strtotime("-$expireContent days"))],
        ['cutoff' => ParameterType::STRING]
    );
}
$op = Http::get('op');

if ($op == "rebuild") {
    $sql = "SELECT * FROM " . Database::prefix("referers");
    $result = Database::query($sql);
    while ($row = Database::fetchAssoc($result)) {
        $site = str_replace("http://", "", $row['uri']);
        if (strpos($site, "/")) {
            $site = substr($site, 0, strpos($site, "/"));
        }
        $conn->executeStatement(
            "UPDATE {$referersTable} SET site = :site WHERE refererid = :refererid",
            [
                'site' => $site,
                'refererid' => (int) $row['refererid'],
            ],
            [
                'site' => ParameterType::STRING,
                'refererid' => ParameterType::INTEGER,
            ]
        );
    }
}
SuperuserNav::render();
Nav::add("Referer Options");
Nav::add("", $_SERVER['REQUEST_URI']);
$sort = Http::get('sort');
$sort = $sort === false ? '' : (string) $sort;

$refreshUrl = 'referers.php' . ($sort === '' ? '' : '?sort=' . URLEncode($sort));
Nav::add("Refresh", $refreshUrl);

Nav::add("Rebuild Sites", "referers.php?op=rebuild");

Header::pageHeader("Referers");
/**
 * Resolve sort safely using a strict allowlist map.
 *
 * Accepted input formats:
 *  - "count", "uri", "last"
 *  - "count ASC|DESC", "uri ASC|DESC", "last ASC|DESC"
 *
 * Notes:
 *  - The direction (ASC|DESC) part is optional; when omitted for a valid key,
 *    the direction defaults to ASC.
 *  - Invalid sort keys or directions still fall back to "count DESC".
 *  - Summary/detail sort columns are separated so URL sorting can use `uri`
 *    for detail rows while grouped summary rows still sort by `site`.
 *  Defaults to "count DESC" for invalid/missing input.
 */
$summaryOrder = 'count DESC';
$detailOrder = 'count DESC';
$sortColumnMapSummary = [
    'count' => 'count',
    'uri'   => 'site',
    'last'  => 'last',
];
$sortColumnMapDetail = [
    'count' => 'count',
    'uri'   => 'uri',
    'last'  => 'last',
];
$sortDirectionMap = [
    'ASC'  => 'ASC',
    'DESC' => 'DESC',
];
$sortKey = 'count';
$sortDirection = 'DESC';
if ($sort !== '') {
    $parts = preg_split('/\s+/', trim(str_replace('+', ' ', $sort))) ?: [];
    $requestedSortKey = strtolower((string) ($parts[0] ?? ''));
    $requestedSortDirection = strtoupper((string) ($parts[1] ?? 'ASC'));

    if (
        isset(
            $sortColumnMapSummary[$requestedSortKey],
            $sortColumnMapDetail[$requestedSortKey],
            $sortDirectionMap[$requestedSortDirection]
        )
    ) {
        $sortKey = $requestedSortKey;
        $sortDirection = $requestedSortDirection;
        $summaryOrder = $sortColumnMapSummary[$sortKey] . ' ' . $sortDirection;
        $detailOrder = $sortColumnMapDetail[$sortKey] . ' ' . $sortDirection;
    }
}

/**
 * Build explicit sort links so the toggle behavior does not depend on implicit defaults.
 */
$nextCountDirection = ($sortKey === 'count' && $sortDirection === 'ASC') ? 'DESC' : 'ASC';
$nextUriDirection = ($sortKey === 'uri' && $sortDirection === 'ASC') ? 'DESC' : 'ASC';
$nextLastDirection = ($sortKey === 'last' && $sortDirection === 'ASC') ? 'DESC' : 'ASC';
Nav::add("C?Sort by Count", "referers.php?sort=count+{$nextCountDirection}");
Nav::add("U?Sort by URL", "referers.php?sort=uri+{$nextUriDirection}");
Nav::add("T?Sort by Time", "referers.php?sort=last+{$nextLastDirection}");

$sql = "SELECT SUM(count) AS count, MAX(last) AS last,site FROM {$referersTable} GROUP BY site ORDER BY {$summaryOrder} LIMIT :summaryLimit";
$count = Translator::translate("Count");
$last = Translator::translate("Last");
$dest = Translator::translate("Destination");
$none = Translator::translate("`iNone`i");
$notset = Translator::translate("`iNot set`i");
$skipped = Translator::translate("`i%s records skipped (over a week old)`i");
$output->rawOutput(
    sprintf(
        "<table border=0 cellpadding=2 cellspacing=1><tr class='trhead'><td>%s</td><td>%s</td><td>URL</td><td>%s</td><td>IP</td></tr>",
        $count,
        $last,
        $dest
    )
);
$result = $conn->executeQuery(
    $sql,
    ['summaryLimit' => 100],
    ['summaryLimit' => ParameterType::INTEGER]
);
while ($row = $result->fetchAssociative()) {
    $output->rawOutput("<tr class='trdark'><td valign='top'>");
    $rowCount = $row['count'] ?? '';
    $output->outputNotl('`b%s`b', $rowCount);
    $output->rawOutput("</td><td valign='top'>");
    $diffsecs = strtotime("now") - strtotime($row['last']);
    //$output->output((int)($diffsecs/86400)."d ".(int)($diffsecs/3600%3600)."h ".(int)($diffsecs/60%60)."m ".(int)($diffsecs%60)."s");
    $output->outputNotl('`b%s`b', Dhms::format($diffsecs));
    $output->rawOutput("</td><td valign='top' colspan='3'>");
    $site = $row['site'] ?? '';
    $output->outputNotl('`b%s`b', $site === '' ? $none : $site);
    $output->rawOutput("</td></tr>");

    $sql = "SELECT count,last,uri,dest,ip FROM {$referersTable} WHERE site = :site ORDER BY {$detailOrder} LIMIT :detailLimit";
    $result1 = $conn->executeQuery(
        $sql,
        [
            'site' => (string) ($row['site'] ?? ''),
            'detailLimit' => 25,
        ],
        [
            'site' => ParameterType::STRING,
            'detailLimit' => ParameterType::INTEGER,
        ]
    );
    $skippedcount = 0;
    $skippedtotal = 0;
    $detailRows = $result1->fetchAllAssociative();
    $number = count($detailRows);
    for ($k = 0; $k < $number; $k++) {
        $row1 = $detailRows[$k];
        $diffsecs = strtotime("now") - strtotime($row1['last']);
        if ($diffsecs <= 604800) {
            $output->rawOutput("<tr class='trlight'><td>");
            $rowCountDetail = $row1['count'] ?? '';
            $output->outputNotl('%s', $rowCountDetail);
            $output->rawOutput("</td><td valign='top'>");
            //$output->output((int)($diffsecs/86400)."d".(int)($diffsecs/3600%3600)."h".(int)($diffsecs/60%60)."m".(int)($diffsecs%60)."s");
            $output->outputNotl('%s', Dhms::format($diffsecs));
            $output->rawOutput("</td><td valign='top'>");
            $uri = (string) ($row1['uri'] ?? '');
            if ($uri !== '') {
                $output->rawOutput(
                    sprintf(
                        "<a href='%s' target='_blank'>%s</a>",
                        HTMLEntities($uri, ENT_COMPAT, $settings->getSetting('charset', 'UTF-8')),
                        HTMLEntities(substr($uri, 0, 100))
                    )
                );
            } else {
                $output->outputNotl('%s', $none);
            }
            $output->outputNotl("`n");
            $output->rawOutput("</td><td valign='top'>");
            $destValue = $row1['dest'] ?? '';
            $output->outputNotl('%s', $destValue === '' ? $notset : $destValue);
            $output->rawOutput("</td><td valign='top'>");
            $ip = $row1['ip'] ?? '';
            $output->outputNotl('%s', $ip === '' ? $notset : $ip);
            $output->rawOutput("</td></tr>");
        } else {
            $skippedcount++;
            $skippedtotal += $row1['count'];
        }
    }
    if ($skippedcount > 0) {
        $output->rawOutput(
            sprintf(
                "<tr class='trlight'><td>%s</td><td valign='top' colspan='4'>",
                $skippedtotal
            )
        );
        $output->outputNotl(sprintf($skipped, $skippedcount));
        $output->rawOutput("</td></tr>");
    }
    //$output->output("</td></tr>",true);
}
$output->rawOutput("</table>");
Footer::pageFooter();
