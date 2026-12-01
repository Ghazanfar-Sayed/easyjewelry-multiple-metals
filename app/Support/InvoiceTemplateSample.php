<?php

namespace App\Support;

use App\Filament\Pages\InvoiceTemplates;

/**
 * The sample invoice the Settings > Invoice Templates preview is drawn on.
 *
 * Literal PHP, ZERO queries: the designer's preview must render on an empty database, inside
 * php artisan ej:smoke, and without reading - let alone auditing - any real invoice. Nothing here
 * touches tbl_invoice, so previewing a template can never write a "Printed" or "Edited" row.
 *
 * Every visible string says "Sample", so a printed preview cannot be mistaken for a document.
 *
 * The figures are internally consistent (the lines add up to the invoice totals) and they
 * deliberately exercise the awkward paths:
 *   - a line with no weight, whose quantity legacy prints as "-" (karat and weight print "-" too),
 *   - a long description, so wrapping is visible,
 *   - a non-zero VAT, so the Subtotal / VAT lines appear even outside the UAE (PrintLocale::showVat),
 *   - invoicetype 1, so the wholesale sheet's "Debited" amount-in-words block renders,
 *   - every KYC field of tbl_party, so the retail sheet's second page is previewable.
 */
class InvoiceTemplateSample
{
    /** The full view-data contract of the generic sheet for one document. */
    public static function for(string $doc): array
    {
        $doc = InvoiceTemplate::isDocument($doc) ? $doc : 'retail';

        $invoice = self::invoice();
        $details = self::details();

        $shared = [
            'id' => 0,
            'type' => null,
            'to' => 0,
            'branch' => 1,
            'method' => 'Cash',
            'rowinvoice' => $invoice,
            'rowparty' => self::party(),
            'rowbranch' => self::branch(),
            'typeuf' => 'Sample Sales Voucher Unfix',
            'shortcut' => 'SAMPLE',
            'stamppath' => 'logo',
            // Back to the designer the preview was opened from: Classic's, or the panel's Invoice Templates
            'backUrl' => PanelLink::to('/invoicetemplate?doc='.$doc, fn () => InvoiceTemplates::getUrl()),
            // Pre-resolved so the sheet never calls fetchcurrencyabb() / fetchsalesmanname(),
            // which would be DB lookups returning null on an empty database.
            'currencyabb' => 'AED',
            'salesmanname' => 'Sample Salesman',
            'widelogopicid' => cfg('widelogopicid'),
            'widelogoarpicid' => cfg('widelogoarpicid'),
            'arlogoexists' => is_file(public_path('assets/logo/'.cfg('widelogoarpicid').'.png')),
        ];

        if ($doc === 'wholesale') {
            return $shared + [
                'invoicedetails' => $details,
                'duedatecalc' => pdate(strtotime('+3 days'), 'd/M/Y'),
                'fmt' => PrintLocale::spellout(),
            ];
        }

        return $shared + [
            'rows' => self::retailRows($details),
            'totalgweight' => 35.75,
            'fillerrows' => 0,
            'fmt' => PrintLocale::spellout(),
        ];
    }

    /** A tbl_invoice row carrying every field the sheets read. */
    protected static function invoice(): object
    {
        return (object) [
            'id' => 0,
            'date' => date('Y-m-d'),
            'party' => 0,
            'branch' => 1,
            'currency' => 0,
            'invoiceterm' => 2,
            'invoicetype' => 1,     // so the wholesale "Debited" block renders
            'salesreturntype' => 0,
            'salesman' => 0,
            'creator' => 0,
            'memo' => 'Sample memo - this preview is not a real invoice.',
            'subtotal' => 6260.00,
            'vat' => 5.50,          // non-zero, so the VAT lines show in any country
            'total' => 6265.50,
            'subtotalmaking' => 110.00,
            'totalmaking' => 115.50,
            'totalgweight' => 35.750,
            'totalpweight' => 28.556,
            'metalozrate' => 2350.00,
            'metalgrate' => 248.50,
        ];
    }

    /** Three tbl_invoice_details rows: an ordinary line, a weightless line, a long description. */
    protected static function details(): array
    {
        return [
            (object) [
                'id' => 0,
                'invoice_id' => 0,
                'item_id' => 0,
                'item_details_id' => 0,
                'description' => 'Sample gold chain 22K',
                'quantity' => 1,
                'gweight' => 10.500,
                'purity' => 0.916,
                'pweight' => 9.618,
                'unitmaking' => 50.00,
                'totalmaking' => 50.00,
                'vat' => 2.50,
                'subtotal' => 2050.00,
                'total' => 2052.50,
            ],
            (object) [
                'id' => 0,
                'invoice_id' => 0,
                'item_id' => 0,
                'item_details_id' => 0,
                'description' => 'Sample polishing service (no weight)',
                'quantity' => 0,
                'gweight' => 0,
                'purity' => 0,
                'pweight' => 0,
                'unitmaking' => 0,
                'totalmaking' => 0,
                'vat' => 0,
                'subtotal' => 150.00,
                'total' => 150.00,
            ],
            (object) [
                'id' => 0,
                'invoice_id' => 0,
                'item_id' => 0,
                'item_details_id' => 0,
                'description' => 'Sample 18K bracelet with a deliberately long description to show wrapping',
                'quantity' => 2,
                'gweight' => 25.250,
                'purity' => 0.750,
                'pweight' => 18.938,
                'unitmaking' => 30.00,
                'totalmaking' => 60.00,
                'vat' => 3.00,
                'subtotal' => 4060.00,
                'total' => 4063.00,
            ],
        ];
    }

    /**
     * The retail $rows array as both invoice controllers build it: a zero-weight line sets
     * 'noweight' and prints its quantity as "-", and 'details' carries the raw row so the
     * optional making / purity columns have something to show.
     */
    protected static function retailRows(array $details): array
    {
        $rows = [];

        foreach ($details as $detail) {
            if ((float) $detail->gweight == 0) {
                $rows[] = [
                    'noweight' => true,
                    'quantity' => (float) $detail->quantity == 0 ? '-' : $detail->quantity,
                    'description' => $detail->description,
                    'total' => $detail->total,
                    'details' => $detail,
                ];

                continue;
            }

            $rows[] = [
                'noweight' => false,
                'quantity' => $detail->quantity,
                'description' => $detail->description,
                'karat' => $detail->purity >= 0.9 ? 22 : 18,
                'gweight' => (float) $detail->gweight,
                'total' => $detail->total,
                'details' => $detail,
            ];
        }

        return $rows;
    }

    /** A tbl_party row including every field the retail KYC page prints. */
    protected static function party(): object
    {
        return (object) [
            'id' => 0,
            'party_name' => 'Sample Customer',
            'contact_number' => '+971 50 000 0000',
            'email' => 'sample.customer@example.com',
            'trn' => '100000000000003',
            'address' => 'Sample Address, Gold Souk, Deira',
            'birthday' => date('Y-m-d', strtotime('-30 years')),
            'placeofbirth' => 'Sample City',
            'pid' => 'SAMPLE-ID-0000',
            'resedentialstatus' => 'Resident',
            'sourceoffund' => 'Salary',
            'politicalconnection' => 'No',
            'employmentstatus' => 'Employed',
            'employmentdetails' => 'Sample Employer LLC',
            'nationality' => 'Sample Nationality',
        ];
    }

    /** A tbl_branch row for the printed footer. */
    protected static function branch(): object
    {
        // Column names exactly as tbl_branch has them (the footer reads mobile_number, not mobile).
        return (object) [
            'id' => 1,
            'name' => 'Sample Branch',
            'email' => 'sample.branch@example.com',
            'landline_number' => '+971 4 000 0000',
            'mobile_number' => '+971 50 000 0000',
            'address' => 'Sample Branch Address, Dubai',
            'closing_date' => null,
        ];
    }
}
