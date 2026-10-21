<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * modals/modalentersubdetails.blade.php holds the Save button that submits the page it belongs to
 * (#saveenterbill, #saveeditbill, #saveexchangemetal, ...). The legacy pages wrapped that modal
 * inside their own <form>; the port renders modals through the layout's modal stack
 * (layouts/app.blade.php: @stack('modals') comes BEFORE @yield('content')), so a page that pushes
 * the modal without also opening its <form> in that push block ends up with the Save button
 * OUTSIDE the form.
 *
 * A submit button outside the form posts nothing, so the page's
 * `if (! $request->has('save...')) return back();` guard sends the user straight back to an empty
 * form — which is exactly how enterbillwholesale / editbillwholesale failed.
 *
 * Two shapes are correct:
 *   a) the push block opens the <form> and the content closes it (enterbill, editbill, exchangemetal);
 *   b) the page moves the modal back into its form at runtime
 *      ($('#entersubdetailsmodal').prependTo('#<form id>'), the sales-return family);
 *   c) or the modal is included inline inside the <form> and never pushed at all (openmetal).
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/EnterSubDetailsModalInFormTest.php
 */
class EnterSubDetailsModalInFormTest extends TestCase
{
    /** Every page whose Save button comes from modalentersubdetails keeps it inside its form. */
    public function test_pages_pushing_the_subdetails_modal_keep_its_save_button_in_the_form(): void
    {
        $broken = [];
        $checked = 0;

        foreach (glob(resource_path('views/pages/*.blade.php')) as $path) {
            $source = (string) file_get_contents($path);

            if (! str_contains($source, 'modals.modalentersubdetails')) {
                continue;
            }

            $checked++;
            $page = basename($path, '.blade.php');

            // the @push('modals') ... @endpush block, if the modal is rendered through the stack
            if (! preg_match('/@push\(\s*[\'"]modals[\'"]\s*\)(.*?)@endpush/s', $source, $m)) {
                // shape (c): included inline, so it is already inside whatever wraps it
                continue;
            }

            $pushBlock = $m[1];

            if (! str_contains($pushBlock, 'modals.modalentersubdetails')) {
                // the modal is included outside the stack - shape (c)
                continue;
            }

            // shape (a): the push block opens the form that the content later closes
            if (str_contains($pushBlock, '<form')) {
                continue;
            }

            // shape (b): the page moves the modal into its form at runtime
            if (str_contains($source, "\$('#entersubdetailsmodal').prependTo(")) {
                continue;
            }

            $broken[] = $page;
        }

        $this->assertGreaterThan(0, $checked, 'no page includes modalentersubdetails - the glob is wrong');

        $this->assertSame([], $broken, implode("\n", [
            'These pages push modals.modalentersubdetails into the layout stack without opening',
            'their <form> in that block and without moving it back in at runtime, so the modal\'s',
            'Save button sits outside the form and submitting posts nothing:',
            '  - '.implode("\n  - ", $broken),
        ]));
    }
}
