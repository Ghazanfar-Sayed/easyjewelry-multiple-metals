<?php

namespace App\Services\Reports;

use App\Support\SoftwareIdentity;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A report's sheets (ReportCatalog) as a file (FTA plan F22): .xlsx (one worksheet per sheet) or .csv (the
 * sheets one after the other). Every sheet starts with the company, the report, the period, when it was
 * made and by which software.
 */
class ReportFile
{
    public const FORMATS = ['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV (.csv)'];

    /**
     * @param  list<array{title: string, headers: list<string>, rows: list<list<mixed>>}>  $sheets
     * @return array{0: string, 1: string, 2: string} [file name, MIME type, content]
     */
    public function render(string $format, string $report, string $from, string $to, array $sheets): array
    {
        $name = 'report_'.$report.'_'.$from.'_'.$to.'.'.($format === 'csv' ? 'csv' : 'xlsx');
        $heading = [
            [(string) cfg('company_name').((string) cfg('trn') !== '' ? ' · TRN '.cfg('trn') : '')],
            [ReportCatalog::label($report).' · '.date('d/m/Y', strtotime($from)).' – '.date('d/m/Y', strtotime($to))],
            ['Made '.date('d/m/Y H:i').' by '.SoftwareIdentity::productVersion()],
        ];

        if ($format === 'csv') {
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
                    fputcsv($out, array_map(fn ($v) => is_float($v) ? number_format($v, 2, '.', '') : $v, $row));
                }
            }
            rewind($out);

            return [$name, 'text/csv; charset=UTF-8', (string) stream_get_contents($out)];
        }

        $book = new Spreadsheet;
        $book->getProperties()->setCreator(SoftwareIdentity::productVersion())->setTitle(ReportCatalog::label($report));
        foreach ($sheets as $i => $sheet) {
            $ws = $i === 0 ? $book->getActiveSheet() : $book->createSheet();
            $ws->setTitle(mb_substr(preg_replace('#[\\\\/?*\[\]:]#', ' ', $sheet['title']), 0, 31));
            $ws->fromArray($heading, null, 'A1');
            $ws->fromArray($sheet['headers'], null, 'A5');
            $ws->getStyle('A5:'.$ws->getHighestColumn().'5')->getFont()->setBold(true);
            $ws->getStyle('A1')->getFont()->setBold(true);
            if ($sheet['rows'] !== []) {
                $ws->fromArray($sheet['rows'], null, 'A6', true);
            }
            foreach (range(1, count($sheet['headers'])) as $col) {
                $ws->getColumnDimensionByColumn($col)->setAutoSize(true);
            }
            $ws->freezePane('A6');
        }
        $book->setActiveSheetIndex(0);

        $tmp = tempnam(sys_get_temp_dir(), 'ejrp');
        (new Xlsx($book))->save($tmp);
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return [$name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $content];
    }
}
