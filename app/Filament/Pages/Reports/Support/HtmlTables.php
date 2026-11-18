<?php

namespace App\Filament\Pages\Reports\Support;

use App\Services\Reports\ReportCell;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * The tables of a rendered report page as one export sheet (ExportsReport, pages without a Filament
 * table: Trial Balance, Assets & Liabilities, Trading P&L, Year-End Statement, Corporate Tax, Branch
 * Stock …). What the page prints is what the file holds: every <table> outside .ej-no-print, in page
 * order; the heading row of the first table becomes the column headings, every other heading or title
 * row a bold line; a colspan keeps the next cells under their own column.
 */
final class HtmlTables
{
    /**
     * @return array{title: string, headers: list<string>, rows: list<list<ReportCell>>}
     */
    public static function sheet(string $html, string $title): array
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $headers = null;
        $rows = [];
        // outermost tables only, outside anything the print hides
        $tables = $xpath->query('//table[not(ancestor::table)][not(ancestor-or-self::*[contains(concat(" ", normalize-space(@class), " "), " ej-no-print ")])]');
        foreach ($tables as $table) {
            /** @var DOMElement $table */
            $headRows = $xpath->query('./thead/tr', $table);
            $bodyRows = $xpath->query('./tbody/tr | ./tr | ./tfoot/tr', $table);
            $head = [];
            foreach ($headRows as $tr) {
                $head[] = self::cells($tr, $xpath);
            }
            $body = [];
            foreach ($bodyRows as $tr) {
                $body[] = self::cells($tr, $xpath);
            }
            // a table without <thead> whose first row is all <th>: that row is its heading
            if ($head === [] && $bodyRows->length > 0 && $xpath->query('./td', $bodyRows->item(0))->length === 0) {
                $head[] = array_shift($body);
            }
            if ($rows !== [] || $headers !== null) {
                $rows[] = [];
            }
            $columns = $head !== [] ? array_pop($head) : null;
            foreach ($head as $line) {
                // the report's own title band repeats the file's heading: left out
                $texts = array_values(array_filter(array_map(fn (ReportCell $c) => $c->text, $line), fn ($t) => $t !== ''));
                if (count($texts) === 1 && strcasecmp($texts[0], $title) === 0) {
                    continue;
                }
                $rows[] = self::bold($line);
            }
            if ($headers === null && $columns !== null) {
                $headers = array_map(fn (ReportCell $c) => $c->text, $columns);
            } elseif ($columns !== null && array_map(fn (ReportCell $c) => $c->text, $columns) !== $headers) {
                $rows[] = self::bold($columns);
            }
            array_push($rows, ...$body);
        }

        // the empty line before the first table's rows is not needed
        if ($rows !== [] && $rows[0] === []) {
            array_shift($rows);
        }

        return ['title' => $title, 'headers' => $headers ?? [''], 'rows' => $rows];
    }

    /** @return list<ReportCell> */
    private static function cells(DOMElement $tr, DOMXPath $xpath): array
    {
        $rowBold = (bool) preg_match('/(^|\s)[\w-]*(total|section|title|head)(\s|$)/i', $tr->getAttribute('class'))
            || (bool) preg_match('/font-weight\s*:\s*(bold|[6-9]00)/', $tr->getAttribute('style'));
        $cells = [];
        foreach ($xpath->query('./th | ./td', $tr) as $cell) {
            /** @var DOMElement $cell */
            if (preg_match('/\bej-no-print\b/', $cell->getAttribute('class'))) {
                continue;
            }
            $inner = '';
            foreach ($cell->childNodes as $child) {
                $inner .= $cell->ownerDocument->saveHTML($child);
            }
            // a form input shows its value
            foreach ($xpath->query('.//input[@value]', $cell) as $input) {
                /** @var DOMElement $input */
                $inner .= ' '.e($input->getAttribute('value'));
            }
            $parsed = ReportCell::fromHtml($inner);
            $bold = $parsed->bold || $rowBold || ($cell->nodeName === 'th' && $tr->parentNode?->nodeName !== 'thead')
                || (bool) preg_match('/font-weight\s*:\s*(bold|[6-9]00)/', $cell->getAttribute('style'));
            $cells[] = new ReportCell($parsed->text, $parsed->number, $parsed->format, $bold);
            for ($i = 1; $i < (int) ($cell->getAttribute('colspan') ?: 1); $i++) {
                $cells[] = new ReportCell('');
            }
        }

        return $cells;
    }

    /** @param list<ReportCell> $cells */
    private static function bold(array $cells): array
    {
        return array_map(fn (ReportCell $c) => new ReportCell($c->text, $c->number, $c->format, true), $cells);
    }
}
