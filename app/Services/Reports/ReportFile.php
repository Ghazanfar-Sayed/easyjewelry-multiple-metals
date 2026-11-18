<?php

namespace App\Services\Reports;

use App\Support\SoftwareIdentity;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A report's sheets as a file (FTA plan F22, R1.8): .xlsx (one worksheet per sheet), .csv (the sheets one
 * after the other) or .pdf (a printable table per sheet, mPDF). Every file starts with the company, its
 * TRN, the report, the period, when it was made and by which software; the PDF also numbers its pages.
 *
 * The sheets come from ReportCatalog (scheduled / ad-hoc reports) or from a panel report page's Export
 * action (App\Filament\Pages\Reports\Support\ExportsReport). A cell is a plain value or a ReportCell
 * (the text a page shows and, for a figure, its number and Excel number format).
 */
class ReportFile
{
    public const FORMATS = ['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV (.csv)', 'pdf' => 'PDF (.pdf)'];

    /** Rows written to the PDF at a time. */
    private const PDF_CHUNK = 250;

    /**
     * A PDF lists at most this many rows of a sheet (about 6 ms a row, so a minute); the rest is named in a
     * last line and is in the .xlsx / .csv of the same report, which have no limit.
     */
    public const PDF_MAX_ROWS = 10000;

    public const MIME = [
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv; charset=UTF-8',
        'pdf' => 'application/pdf',
    ];

    /** A format of FORMATS, xlsx when unknown. */
    public static function format(?string $format): string
    {
        return isset(self::FORMATS[(string) $format]) ? (string) $format : 'xlsx';
    }

    /** "01/01/2026 – 31/03/2026" (either end may be missing). */
    public static function periodLabel(?string $from, ?string $to): string
    {
        $d = fn (?string $v): string => $v ? date('d/m/Y', strtotime($v)) : '';

        return match (true) {
            (bool) $from && (bool) $to => $d($from).' – '.$d($to),
            (bool) $to => 'To '.$d($to),
            (bool) $from => 'From '.$d($from),
            default => 'As of '.date('d/m/Y'),
        };
    }

    /**
     * A ReportCatalog report.
     *
     * @param  list<array{title: string, headers: list<string>, rows: list<list<mixed>>}>  $sheets
     * @return array{0: string, 1: string, 2: string} [file name, MIME type, content]
     */
    public function render(string $format, string $report, string $from, string $to, array $sheets): array
    {
        return $this->document($format, ReportCatalog::label($report), self::periodLabel($from, $to), $sheets, 'report_'.$report.'_'.$from.'_'.$to);
    }

    /**
     * Any report: its title, its period as text and its sheets.
     *
     * @param  list<array{title: string, headers: list<string>, rows: list<list<mixed>>}>  $sheets
     * @return array{0: string, 1: string, 2: string} [file name, MIME type, content]
     */
    public function document(string $format, string $title, string $period, array $sheets, string $basename): array
    {
        $format = self::format($format);
        $name = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $basename).'.'.$format;
        $heading = $this->heading($title, $period);

        $content = match ($format) {
            'csv' => $this->csv($heading, $sheets),
            'pdf' => $this->pdf($title, $period, $sheets),
            default => $this->xlsx($title, $heading, $sheets),
        };

        return [$name, self::MIME[$format], $content];
    }

    /** @return list<list<string>> the three lines above every sheet */
    private function heading(string $title, string $period): array
    {
        $company = trim((string) cfg('company_name'));
        $arabic = trim((string) cfg('company_name_ar'));

        return [
            [$company.($arabic !== '' ? ' · '.$arabic : '').((string) cfg('trn') !== '' ? ' · TRN '.cfg('trn') : '')],
            [$title.' · '.$period],
            ['Made '.date('d/m/Y H:i').' by '.SoftwareIdentity::productVersion()],
        ];
    }

    private function csv(array $heading, array $sheets): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // Excel reads the Arabic text as UTF-8
        foreach ($heading as $line) {
            fputcsv($out, $line);
        }
        foreach ($sheets as $sheet) {
            fputcsv($out, []);
            fputcsv($out, [$sheet['title']]);
            fputcsv($out, $sheet['headers']);
            foreach ($sheet['rows'] as $row) {
                fputcsv($out, array_map(function ($v) {
                    $text = ReportCell::of($v)->text;

                    // a text Excel would run as a formula is kept as text
                    return self::looksLikeFormula($text) ? "'".$text : $text;
                }, $row));
            }
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * A text a spreadsheet would run as a formula ("=…", "@…", "+cmd…", "-cmd…"); a dash, a signed
     * figure ("-12.50 AED") or a "+ Add-backs" label is not one.
     */
    private static function looksLikeFormula(string $text): bool
    {
        if (preg_match('/^[=@\t\r]/', $text)) {
            return true;
        }

        return (bool) preg_match('/^[+\-]/', $text) && ! preg_match('/^[+\-](\s|$|\d[\d,.]*(\s.*)?$)/s', $text);
    }

    private function xlsx(string $title, array $heading, array $sheets): string
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator(SoftwareIdentity::productVersion())->setTitle($title);
        foreach ($sheets as $i => $sheet) {
            $ws = $i === 0 ? $book->getActiveSheet() : $book->createSheet();
            $ws->setTitle(mb_substr(trim((string) preg_replace('#[\\\\/?*\[\]:]#', ' ', $sheet['title'])) ?: 'Sheet '.($i + 1), 0, 31));
            foreach ($heading as $r => $line) {
                $ws->setCellValueExplicit('A'.($r + 1), $line[0], DataType::TYPE_STRING);
            }
            foreach (array_values($sheet['headers']) as $c => $header) {
                $ws->setCellValueExplicit(Coordinate::stringFromColumnIndex($c + 1).'5', (string) $header, DataType::TYPE_STRING);
            }
            $last = Coordinate::stringFromColumnIndex(max(count($sheet['headers']), 1));
            $ws->getStyle('A5:'.$last.'5')->getFont()->setBold(true);
            $ws->getStyle('A1')->getFont()->setBold(true);

            $r = 6;
            foreach ($sheet['rows'] as $row) {
                foreach (array_values($row) as $c => $value) {
                    $cell = ReportCell::of($value);
                    $coordinate = Coordinate::stringFromColumnIndex($c + 1).$r;
                    if ($cell->number !== null) {
                        $ws->setCellValueExplicit($coordinate, $cell->number, DataType::TYPE_NUMERIC);
                        if ($cell->format !== null) {
                            $ws->getStyle($coordinate)->getNumberFormat()->setFormatCode($cell->format);
                        }
                    } elseif ($cell->text !== '') {
                        $ws->setCellValueExplicit($coordinate, $cell->text, DataType::TYPE_STRING);
                        if (str_contains($cell->text, "\n")) {
                            $ws->getStyle($coordinate)->getAlignment()->setWrapText(true);
                        }
                    }
                    if ($cell->bold) {
                        $ws->getStyle($coordinate)->getFont()->setBold(true);
                    }
                }
                $r++;
            }
            foreach (range(1, max(count($sheet['headers']), 1)) as $col) {
                $ws->getColumnDimensionByColumn($col)->setAutoSize(true);
            }
            $ws->freezePane('A6');
        }
        $book->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'ejrp');
        (new Xlsx($book))->save($tmp);
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $content;
    }

    /**
     * The PDF: a header (company in English and Arabic, TRN, report, period), one table per sheet whose
     * column headings repeat on every page, and a footer with when it was made and "Page n of m".
     * mPDF shapes Arabic and lays it right to left (DejaVu Sans with OpenType layout, which mPDF's font
     * configuration switches on for it); pure PHP, no binary. The table is written 250 rows at a time with
     * fixed column widths, which keeps a long report within memory.
     */
    private function pdf(string $title, string $period, array $sheets): string
    {
        $columns = max(array_map(fn ($s) => count($s['headers']), $sheets ?: [['headers' => []]]));
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            @mkdir($tmp, 0750, true);
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $columns > 6 ? 'A4-L' : 'A4',
            'default_font' => 'dejavusans',
            'default_font_size' => $columns > 8 ? 7 : 8,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 30, 'margin_bottom' => 16,
            'margin_header' => 8, 'margin_footer' => 7,
            'tempDir' => $tmp,
            'simpleTables' => true,
            'packTableData' => true,
        ]);
        // more time for a long report, but never a limit where there was none (a CLI run, the scheduler,
        // the test suite): set_time_limit(300) there would stop the whole process 300 s later
        if ((int) ini_get('max_execution_time') !== 0) {
            @set_time_limit(300);
        }
        $mpdf->SetCreator(SoftwareIdentity::productVersion());
        $mpdf->SetTitle($title);

        $e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $company = trim((string) cfg('company_name'));
        $arabic = trim((string) cfg('company_name_ar'));
        $trn = trim((string) cfg('trn'));

        $mpdf->SetHTMLHeader('<table width="100%" style="border-bottom:0.6pt solid #444;font-size:8.5pt"><tr>'
            .'<td style="width:60%"><b style="font-size:11pt">'.$e($company).'</b>'.($trn !== '' ? '<br>TRN '.$e($trn) : '').'</td>'
            .'<td style="width:40%;text-align:right" dir="rtl"><b style="font-size:11pt">'.$e($arabic).'</b></td></tr>'
            .'<tr><td colspan="2" style="padding-top:2pt"><b>'.$e($title).'</b> · '.$e($period).'</td></tr></table>');
        $mpdf->SetHTMLFooter('<table width="100%" style="border-top:0.4pt solid #999;font-size:7pt;color:#555"><tr>'
            .'<td>Made '.$e(date('d/m/Y H:i')).' by '.$e(SoftwareIdentity::productVersion()).'</td>'
            .'<td style="text-align:right">Page {PAGENO} of {nbpg}</td></tr></table>');

        $mpdf->WriteHTML('table.r{border-collapse:collapse;width:100%} table.r th{background:#eee;border-bottom:0.6pt solid #444;text-align:left;padding:2pt 3pt;font-weight:bold}'
            .' table.r td{border-bottom:0.2pt solid #ccc;padding:1.5pt 3pt;vertical-align:top} td.n{text-align:right;white-space:nowrap} h3{font-size:10pt;margin:6pt 0 3pt 0}',
            HTMLParserMode::HEADER_CSS);

        foreach ($sheets as $sheet) {
            if (count($sheets) > 1 || $sheet['title'] !== $title) {
                $mpdf->WriteHTML('<h3>'.$e($sheet['title']).'</h3>', HTMLParserMode::HTML_BODY);
            }
            // fixed column widths, so the table can be written in parts (a long report stays within memory)
            $widths = $this->columnWidths($sheet);
            $head = '<thead><tr>';
            foreach (array_values($sheet['headers']) as $c => $header) {
                $head .= '<th style="width:'.$widths[$c].'%">'.$e((string) $header).'</th>';
            }
            $head .= '</tr></thead>';
            if ($sheet['rows'] === []) {
                $mpdf->WriteHTML('<table class="r">'.$head.'<tbody><tr><td colspan="'.max(count($sheet['headers']), 1).'"><i>No rows for this period.</i></td></tr></tbody></table>', HTMLParserMode::HTML_BODY);
            }
            $rows = array_slice($sheet['rows'], 0, self::PDF_MAX_ROWS);
            foreach (array_chunk($rows, self::PDF_CHUNK) as $chunk) {
                $html = '<table class="r" repeat_header="1">'.$head.'<tbody>';
                foreach ($chunk as $row) {
                    $html .= '<tr>';
                    foreach (array_values($row) as $c => $value) {
                        $cell = ReportCell::of($value);
                        $text = nl2br($e($cell->text));
                        $html .= '<td'.($cell->number !== null ? ' class="n"' : '').'>'.($cell->bold ? '<b>'.$text.'</b>' : $text).'</td>';
                    }
                    $html .= '</tr>';
                }
                $mpdf->WriteHTML($html.'</tbody></table>', HTMLParserMode::HTML_BODY);
            }
            if (count($sheet['rows']) > self::PDF_MAX_ROWS) {
                $mpdf->WriteHTML('<p><i>'.number_format(count($sheet['rows']) - self::PDF_MAX_ROWS).' more rows are not printed: a PDF lists '.number_format(self::PDF_MAX_ROWS)
                    .' rows at most. The Excel and CSV files of this report have every row.</i></p>', HTMLParserMode::HTML_BODY);
            }
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * Each column's share of the page width (%), from the longest text of its heading and first rows.
     *
     * @return list<float>
     */
    private function columnWidths(array $sheet): array
    {
        $count = max(count($sheet['headers']), 1);
        $lengths = array_fill(0, $count, 4);
        foreach (array_values($sheet['headers']) as $c => $header) {
            $lengths[$c] = max($lengths[$c], min(mb_strlen((string) $header), 24));
        }
        foreach (array_slice($sheet['rows'], 0, 500) as $row) {
            foreach (array_values($row) as $c => $value) {
                if ($c < $count) {
                    $longest = max(array_map('mb_strlen', explode('
', ReportCell::of($value)->text)) ?: [0]);
                    $lengths[$c] = max($lengths[$c], min($longest, 60));
                }
            }
        }
        $total = array_sum($lengths);

        return array_map(fn ($l) => round($l * 100 / $total, 2), $lengths);
    }
}
