<?php

namespace Tests\Feature;

use App\Support\InvoiceTemplate;
use Tests\TestCase;

/**
 * Stones on a user-designed invoice sheet (App\Support\InvoiceTemplate): an invoice with stones prints Stone Wt and
 * Stone Value right after the gross weight and a Stone Value summary row, and its metal / total making figures
 * leave the stones out; an invoice without stones prints exactly the template's columns.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/StonesInvoiceTemplateTest.php
 */
class StonesInvoiceTemplateTest extends TestCase
{
    public function test_an_invoice_with_stones_adds_the_stone_columns_after_the_weight(): void
    {
        $tpl = InvoiceTemplate::defaults('wholesale');
        $invoice = (object) ['totalstoneweight' => 5, 'totalstonevalue' => 250, 'subtotal' => 10250,
            'subtotalmaking' => 500, 'totalmaking' => 775, 'vat' => 25, 'total' => 10275];

        $keys = array_column(InvoiceTemplate::activeColumns('wholesale', $tpl, $invoice), 'key');
        $this->assertSame(['sn', 'description', 'gweight', 'stoneweight', 'stonevalue', 'purity'], array_slice($keys, 0, 6));

        $ctx = ['aacc' => 2, 'wacc' => 3, 'iteration' => 1];
        $columns = collect(InvoiceTemplate::activeColumns('wholesale', $tpl, $invoice))->keyBy('key');
        $line = (object) ['stone_weight' => 5, 'stone_value' => 250, 'subtotal' => 10250, 'totalmaking' => 500, 'vat' => 25];
        $this->assertSame('5.000', $columns['stoneweight']['spec']['value']($line, $ctx));
        $this->assertSame('9,500.00', $columns['metalamount']['spec']['value']($line, $ctx));
        $this->assertSame('9,500.00', $columns['metalamount']['spec']['total']($invoice, $ctx));
        $this->assertSame('525.00', $columns['totalmaking']['spec']['total']($invoice, $ctx));

        $tpl['sections']['summary'] = true;
        $summary = InvoiceTemplate::activeSummary('wholesale', $tpl, 25, $invoice);
        $this->assertArrayHasKey('stonevalue', $summary);
        $this->assertSame('250.00', $summary['stonevalue']['value']($invoice, $ctx));
        $this->assertSame('9,500.00', $summary['totalmetal']['value']($invoice, $ctx));
    }

    public function test_an_invoice_without_stones_prints_the_template_columns_only(): void
    {
        $tpl = InvoiceTemplate::defaults('retail');
        $invoice = (object) ['totalstoneweight' => 0, 'totalstonevalue' => 0];

        $this->assertSame(
            array_column(InvoiceTemplate::activeColumns('retail', $tpl), 'key'),
            array_column(InvoiceTemplate::activeColumns('retail', $tpl, $invoice), 'key'),
        );

        $tpl['sections']['summary'] = true;
        $this->assertArrayNotHasKey('stonevalue', InvoiceTemplate::activeSummary('retail', $tpl, 0, $invoice));
    }
}
