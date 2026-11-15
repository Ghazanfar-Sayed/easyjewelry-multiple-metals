<?php

namespace App\Services\VatReturnFile;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The VAT return file as a protected .xlsx (FTA plan F13), the software's own layout until the FTA
 * publishes its schema: the credentials, the taxpayer, the period and status, boxes 1a–11 (amount, VAT,
 * adjustment), boxes 12–14 and the SHA-256 of the return. The sheet and the workbook structure are
 * protected with a random password that is not kept, so the figures cannot be edited in Excel.
 */
class XlsxVatReturn implements VatReturnFormat
{
    public function contentType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    public function render(array $payload): string
    {
        $book = new Spreadsheet;
        $book->getProperties()
            ->setCreator($payload['credentials']['software_name'].' '.$payload['credentials']['software_version'])
            ->setCompany($payload['credentials']['vendor_name'])
            ->setTitle('VAT Return '.$payload['period']['from'].' – '.$payload['period']['to'])
            ->setKeywords($payload['format']);

        $sheet = $book->getActiveSheet()->setTitle('VAT201');
        $rows = [
            ['VAT Return (VAT 201)', $payload['status']],
            [],
            ['Credentials'],
            ['Vendor registration number', $payload['credentials']['vendor_registration_number']],
            ['Vendor name', $payload['credentials']['vendor_name']],
            ['Software name', $payload['credentials']['software_name']],
            ['Software version', $payload['credentials']['software_version']],
            ['Taxpayer TRN', $payload['credentials']['taxpayer_trn']],
            [],
            ['Taxable person'],
            ['TRN', $payload['taxpayer']['trn']],
            ['Name (English)', $payload['taxpayer']['name_en']],
            ['Name (Arabic)', $payload['taxpayer']['name_ar']],
            ['Address', $payload['taxpayer']['address']],
            ['Emirate', $payload['taxpayer']['emirate']],
            ['Tax agency name / TAN', trim($payload['taxpayer']['tax_agency_name'].' / '.$payload['taxpayer']['tan'], ' /')],
            ['Tax agent name / TAAN', trim($payload['taxpayer']['tax_agent_name'].' / '.$payload['taxpayer']['taan'], ' /')],
            [],
            ['Period', $payload['period']['from'].' to '.$payload['period']['to']],
            ['Filed on', $payload['filed_on']],
            ['FTA reference', $payload['fta_reference']],
            [],
            ['Box', 'Description', 'Amount (AED)', 'VAT amount (AED)', 'Adjustment (AED)'],
        ];
        $headerRow = count($rows);
        foreach ($payload['boxes'] as $box) {
            $rows[] = [$box['box'], $box['description'], $box['amount'], $box['vat'], $box['adjustment']];
        }
        $rows[] = [];
        $rows[] = ['12', 'Total value of due tax for the period', null, $payload['totals']['due']];
        $rows[] = ['13', 'Total value of recoverable tax for the period', null, $payload['totals']['recoverable']];
        $rows[] = ['14', 'Payable tax for the period (negative: refundable)', null, $payload['totals']['net']];
        $rows[] = [];
        $rows[] = ['Format', $payload['format']];
        $rows[] = ['Generated at', $payload['generated_at']];
        $rows[] = ['SHA-256', $payload['integrity']['sha256']];

        $sheet->fromArray($rows, null, 'A1', true);
        // the box numbers are text ("1a", "12"), not numbers Excel would reformat
        foreach ($rows as $i => $row) {
            if (isset($row[0]) && $i >= $headerRow) {
                $sheet->setCellValueExplicit('A'.($i + 1), (string) $row[0], DataType::TYPE_STRING);
            }
        }

        $last = count($rows);
        $sheet->getStyle('C'.($headerRow + 1).':E'.$last)->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle('C'.($headerRow + 1).':E'.$last)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        foreach (['A1', 'A3', 'A10', 'A'.$headerRow.':E'.$headerRow] as $bold) {
            $sheet->getStyle($bold)->getFont()->setBold(true);
        }
        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(70);
        foreach (['C', 'D', 'E'] as $column) {
            $sheet->getColumnDimension($column)->setWidth(18);
        }

        // non-editable: the sheet and the workbook structure, with a password nobody keeps
        $password = bin2hex(random_bytes(16));
        $sheet->getProtection()->setPassword($password)->setSheet(true)
            ->setFormatCells(true)->setFormatColumns(true)->setFormatRows(true)
            ->setInsertRows(true)->setDeleteRows(true)->setSort(true);
        $book->getSecurity()->setLockStructure(true)->setLockWindows(true)->setWorkbookPassword($password);

        $stream = fopen('php://memory', 'r+');
        (new Xlsx($book))->save($stream);
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);
        $book->disconnectWorksheets();

        return $content;
    }
}
