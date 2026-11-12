<?php

namespace Tests\Feature;

use App\Filament\Pages\Help;
use App\Models\User;
use App\Support\Manual;
use App\Support\SoftwareIdentity;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * FTA plan F23: the user manual and the auditor guide (App\Support\Manual) in both UIs, the facts filled
 * in from the software, and the "?" links of the pages.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/FtaManualTest.php
 */
class FtaManualTest extends TestCase
{
    public function test_every_chapter_renders_without_placeholders_and_every_page_link_finds_its_section(): void
    {
        $chapters = Manual::chapters();
        $this->assertGreaterThanOrEqual(14, count($chapters));
        foreach (array_keys($chapters) as $slug) {
            $html = Manual::chapter($slug);
            $this->assertNotNull($html, $slug);
            $this->assertStringNotContainsString('{{', $html, $slug.' has a placeholder left');
        }

        foreach (Manual::PAGES as $page => $target) {
            [$chapter, $anchor] = array_pad(explode('#', $target, 2), 2, null);
            $this->assertArrayHasKey($chapter, $chapters, $page.' links to a missing chapter');
            if ($anchor !== null) {
                $this->assertStringContainsString('id="'.$anchor.'"', Manual::chapter($chapter), $page.' links to a missing section');
            }
        }
    }

    public function test_the_auditor_guide_carries_the_facts_of_the_software(): void
    {
        $html = Manual::auditorGuide();
        $this->assertStringNotContainsString('{{', $html);
        foreach (['Reverse Charge', 'Standard rated supplies in Dubai', 'CompInfo', 'TaxablePersonNameEn', 'CREDITNOTE-n', 'half up'] as $fact) {
            $this->assertStringContainsString($fact, $html);
        }
        $this->assertStringContainsString(SoftwareIdentity::productVersion(), $html);
    }

    public function test_both_uis_and_the_help_links(): void
    {
        $admin = User::where('role', 1)->firstOrFail();

        $this->actingAs($admin)->get('/help')->assertOk()->assertSee('User manual')->assertSee('Closing the books');
        $this->actingAs($admin)->get('/help/tax-codes')->assertOk()->assertSee('How a sales line gets its code')->assertSee('Intra-GCC Supply');
        $this->actingAs($admin)->get('/help/print')->assertOk()->assertSee('Voiding a document')->assertSee('Users and passwords');
        $this->actingAs($admin)->get('/help/auditor')->assertOk()->assertSee('VAT return box mapping');
        $this->actingAs($admin)->get('/help/no-such-chapter')->assertNotFound();
        $this->actingAs($admin)->get('/vatreturn')->assertOk()->assertSee(url('/help/vat-reports-and-the-vat-return').'#the-vat-return', false);

        $clerk = User::where('role', '<>', 1)->first();
        if ($clerk) {
            $this->actingAs($clerk)->get('/help/auditor')->assertForbidden();
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin)->test(Help::class, ['chapter' => 'closing-the-books'])
            ->assertSee('Correcting a closed period')->assertSee('Parties');
        $this->assertStringEndsWith('help?chapter=audit-logs#system-audit-log', Help::linkFor('admin/system-audit-log'));
    }
}
