<?php

namespace Tests\Unit;

use App\Support\InvoiceTemplate as T;
use PHPUnit\Framework\TestCase;

/**
 * App\Support\InvoiceTemplate::normalize() / defaults() without a database (both are pure):
 * vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Unit/InvoiceTemplateTest.php
 *
 * The test that matters most is classicAndFilamentShapesAgree(): it proves the classic designer
 * and the Filament designer cannot store different JSON for the same design.
 */
class InvoiceTemplateTest extends TestCase
{
    /** A fresh template must print the built-in sheet: switched off, legacy columns, legacy order. */
    public function test_defaults_reproduce_the_builtin_sheets(): void
    {
        $retail = T::defaults('retail');

        $this->assertFalse($retail['enabled']);
        $this->assertSame('A4', $retail['paper']);
        $this->assertSame('auto', $retail['font_family']);

        // Retail's legacy "while ($count <= 0)" pads an EMPTY invoice with exactly one blank row.
        $this->assertSame(1, $retail['min_rows']);
        $this->assertSame(8, T::defaults('wholesale')['min_rows']);

        $this->assertSame(
            ['qty', 'description', 'karat', 'weight', 'amount'],
            $this->visibleKeys($retail),
        );

        $this->assertSame(
            ['sn', 'description', 'gweight', 'purity', 'pweight', 'metalamount',
                'makingrate', 'makingamount', 'makingvat', 'totalmaking'],
            $this->visibleKeys(T::defaults('wholesale')),
        );
    }

    /** Every column of the registry is present, so nothing can be lost by a round trip. */
    public function test_defaults_list_every_registry_column(): void
    {
        foreach (['retail', 'wholesale'] as $doc) {
            $keys = array_column(T::defaults($doc)['columns'], 'key');
            $expected = array_keys(T::COLUMNS[$doc]);

            sort($keys);
            sort($expected);

            $this->assertSame($expected, $keys, $doc.' must list every registry column exactly once');
        }
    }

    /** Junk, null and the wrong type all mean "print the built-in sheet". */
    public function test_unusable_input_falls_back_to_defaults(): void
    {
        foreach (['{not json', '', null, 42, [], 'null'] as $raw) {
            $config = T::normalize('retail', $raw);

            $this->assertFalse($config['enabled'], 'enabled must stay false for '.var_export($raw, true));
            $this->assertSame(['qty', 'description', 'karat', 'weight', 'amount'], $this->visibleKeys($config));
        }
    }

    /** An unknown document key is treated as retail rather than throwing. */
    public function test_unknown_document_degrades_to_retail(): void
    {
        $this->assertSame(T::defaults('retail'), T::defaults('nope'));
    }

    public function test_unknown_keys_and_columns_are_dropped(): void
    {
        $config = T::normalize('retail', [
            'enabled' => true,
            'evil' => '<script>alert(1)</script>',
            'columns' => [
                ['key' => 'qty', 'visible' => true],
                ['key' => 'not_a_column', 'visible' => true],
            ],
        ]);

        $this->assertArrayNotHasKey('evil', $config);
        $this->assertNotContains('not_a_column', array_column($config['columns'], 'key'));
    }

    public function test_enums_and_numbers_are_whitelisted_and_clamped(): void
    {
        $config = T::normalize('retail', [
            'paper' => 'Papyrus',
            'font_family' => 'Comic Sans; } body { display:none',
            'stamp_align' => 'left',
            'font_size' => 999,
            'margin_top' => -5,
            'min_rows' => 10000,
            'stamp_offset_mm' => -9999,
        ]);

        $this->assertSame('A4', $config['paper']);
        $this->assertSame('auto', $config['font_family']);
        $this->assertSame('start', $config['stamp_align']);
        $this->assertSame(14, $config['font_size']);       // max
        $this->assertSame(0, $config['margin_top']);       // min
        $this->assertSame(20, $config['min_rows']);        // max
        $this->assertSame(-90, $config['stamp_offset_mm']); // min
    }

    public function test_only_hex_colours_survive(): void
    {
        $config = T::normalize('retail', [
            'colors' => [
                'accent' => '#abcdef',
                'text' => 'red',
                'border' => 'url(javascript:alert(1))',
                'heading_bg' => '#12345',
                'label_bg' => 'var(--x)',
            ],
        ]);

        $this->assertSame('#ABCDEF', $config['colors']['accent']);
        $this->assertSame('#000000', $config['colors']['text']);
        $this->assertSame('#000000', $config['colors']['border']);
        $this->assertSame('#DCDCDC', $config['colors']['heading_bg']);
        $this->assertSame('#DCDCDC', $config['colors']['label_bg']);
    }

    /** styles() may only ever emit validated numbers, enums and hex colours. */
    public function test_styles_cannot_be_injected(): void
    {
        $css = T::styles('retail', T::normalize('retail', [
            'colors' => ['accent' => '#000000;} body{display:none}'],
            'font_family' => "'; } * { visibility: hidden",
            'paper' => '"><script>',
        ]));

        $this->assertStringNotContainsString('script', $css);
        $this->assertStringNotContainsString('visibility', $css);
        $this->assertStringNotContainsString('display:none', $css);
        $this->assertStringContainsString('--tpl-accent:#DAA520', $css);
        $this->assertStringContainsString('size:A4 portrait', $css);
    }

    public function test_free_text_is_escaped_and_keeps_newlines(): void
    {
        $html = (string) T::freeText("a <b>bold</b> claim\nsecond line");

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertStringContainsString('<br>', $html);
    }

    public function test_text_is_trimmed_stripped_and_capped(): void
    {
        $config = T::normalize('retail', [
            'terms' => "  keep\x00this\r\nand this  ",
            'header_note' => str_repeat('x', 900),
        ]);

        $this->assertSame("keepthis\nand this", $config['terms']);
        $this->assertSame(500, mb_strlen($config['header_note']));
    }

    /** A label equal to the built-in heading is stored as null, so re-wordings still reach users. */
    public function test_redundant_and_blank_labels_are_stored_as_null(): void
    {
        $config = T::normalize('retail', [
            'columns' => [
                ['key' => 'qty', 'visible' => true, 'label' => 'QTY'],
                ['key' => 'description', 'visible' => true, 'label' => '   '],
                ['key' => 'amount', 'visible' => true, 'label' => 'Total value'],
            ],
        ]);

        $byKey = array_column($config['columns'], null, 'key');

        $this->assertNull($byKey['qty']['label']);
        $this->assertNull($byKey['description']['label']);
        $this->assertSame('Total value', $byKey['amount']['label']);
    }

    public function test_duplicate_columns_keep_the_first_occurrence(): void
    {
        $config = T::normalize('retail', [
            'columns' => [
                ['key' => 'qty', 'visible' => true, 'label' => 'First'],
                ['key' => 'qty', 'visible' => false, 'label' => 'Second'],
            ],
        ]);

        $qty = array_values(array_filter($config['columns'], fn ($c) => $c['key'] === 'qty'));

        $this->assertCount(1, $qty);
        $this->assertSame('First', $qty[0]['label']);
    }

    /** A column added by a later release must arrive switched OFF. */
    public function test_missing_columns_are_appended_hidden(): void
    {
        $config = T::normalize('wholesale', [
            'columns' => [['key' => 'description', 'visible' => true]],
        ]);

        $byKey = array_column($config['columns'], null, 'key');

        $this->assertCount(count(T::COLUMNS['wholesale']), $byKey);
        $this->assertTrue($byKey['description']['visible']);
        $this->assertFalse($byKey['gweight']['visible']);
    }

    /** Hiding everything must not produce a blank sheet. */
    public function test_hiding_every_column_restores_the_defaults(): void
    {
        $config = T::normalize('retail', [
            'enabled' => true,
            'columns' => [
                ['key' => 'qty', 'visible' => false],
                ['key' => 'description', 'visible' => false],
            ],
        ]);

        $this->assertSame(['qty', 'description', 'karat', 'weight', 'amount'], $this->visibleKeys($config));
    }

    /** enabled is only true when the template can actually render. */
    public function test_enabled_requires_a_visible_column(): void
    {
        $this->assertTrue(T::normalize('retail', [
            'enabled' => true,
            'columns' => [['key' => 'amount', 'visible' => true]],
        ])['enabled']);

        $this->assertFalse(T::normalize('retail', ['enabled' => false])['enabled']);
    }

    /** An explicit [order] wins over array order, so POST ordering is never load-bearing. */
    public function test_explicit_order_is_honoured(): void
    {
        $config = T::normalize('retail', [
            'columns' => [
                'amount' => ['key' => 'amount', 'order' => 1, 'visible' => true],
                'qty' => ['key' => 'qty', 'order' => 3, 'visible' => true],
                'description' => ['key' => 'description', 'order' => 2, 'visible' => true],
            ],
        ]);

        $this->assertSame(['amount', 'description', 'qty'], $this->visibleKeys($config));
    }

    /** Without [order], array order is kept - which is how the Filament repeater posts. */
    public function test_array_order_is_kept_when_no_order_is_given(): void
    {
        $config = T::normalize('retail', [
            'columns' => [
                'a1b2' => ['key' => 'amount', 'visible' => true],
                'c3d4' => ['key' => 'karat', 'visible' => true],
                'e5f6' => ['key' => 'qty', 'visible' => true],
            ],
        ]);

        $this->assertSame(['amount', 'karat', 'qty'], $this->visibleKeys($config));
    }

    /**
     * The parity guarantee: the classic POST shape (keyed by column, with [order]) and the
     * Filament repeater shape (keyed by uuid, ordered) describing the SAME design must normalise
     * to byte-identical JSON. If this fails, the two designers have drifted.
     */
    public function test_classic_and_filament_shapes_agree(): void
    {
        $classic = [
            'enabled' => '1',
            'paper' => 'A5',
            'font_size' => '10',
            'min_rows' => '4',
            'colors' => ['accent' => '#112233'],
            'sections' => ['logo' => '1', 'kyc' => '0'],
            'party_fields' => ['party_name' => '1', 'party_email' => '0'],
            'terms' => 'Goods once sold are not returnable.',
            'columns' => [
                'description' => ['key' => 'description', 'order' => '1', 'visible' => '1', 'label' => 'Item', 'align' => 'start'],
                'qty' => ['key' => 'qty', 'order' => '2', 'visible' => '1', 'label' => '', 'align' => 'center'],
                'amount' => ['key' => 'amount', 'order' => '3', 'visible' => '1', 'label' => 'Value', 'align' => 'end'],
                'karat' => ['key' => 'karat', 'order' => '4', 'visible' => '0', 'label' => '', 'align' => 'center'],
                'weight' => ['key' => 'weight', 'order' => '5', 'visible' => '0', 'label' => '', 'align' => 'center'],
            ],
        ];

        $filament = [
            'enabled' => true,
            'paper' => 'A5',
            'font_size' => 10,
            'min_rows' => 4,
            'colors' => ['accent' => '#112233'],
            'sections' => ['logo' => true, 'kyc' => false],
            'party_fields' => ['party_name' => true, 'party_email' => false],
            'terms' => 'Goods once sold are not returnable.',
            'columns' => [
                '0a1b2c3d' => ['key' => 'description', 'visible' => true, 'label' => 'Item', 'align' => 'start'],
                '1b2c3d4e' => ['key' => 'qty', 'visible' => true, 'label' => null, 'align' => 'center'],
                '2c3d4e5f' => ['key' => 'amount', 'visible' => true, 'label' => 'Value', 'align' => 'end'],
                '3d4e5f6a' => ['key' => 'karat', 'visible' => false, 'label' => null, 'align' => 'center'],
                '4e5f6a7b' => ['key' => 'weight', 'visible' => false, 'label' => null, 'align' => 'center'],
            ],
        ];

        $this->assertSame(
            T::normalize('retail', $classic),
            T::normalize('retail', $filament),
            'the classic and Filament designers must store identical JSON',
        );

        // And the agreed result is the design that was described.
        $config = T::normalize('retail', $classic);

        $this->assertTrue($config['enabled']);
        $this->assertSame('A5', $config['paper']);
        $this->assertSame(['description', 'qty', 'amount'], $this->visibleKeys($config));
        $this->assertFalse($config['sections']['kyc']);
        $this->assertFalse($config['party_fields']['party_email']);
    }

    /** Re-normalising a stored template changes nothing (the write path is idempotent). */
    public function test_normalising_is_idempotent(): void
    {
        foreach (['retail', 'wholesale'] as $doc) {
            $once = T::normalize($doc, ['enabled' => true] + T::defaults($doc));
            $twice = T::normalize($doc, $once);

            $this->assertSame($once, $twice, $doc.' must survive a round trip unchanged');
            $this->assertSame($once, T::normalize($doc, json_encode($once)));
        }
    }

    private function visibleKeys(array $config): array
    {
        return array_values(array_column(
            array_filter($config['columns'], fn (array $c) => $c['visible']),
            'key',
        ));
    }

}
