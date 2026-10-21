<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Blade does not know what a JavaScript comment is.
 *
 * A directive written inside a `//` comment in a `<script>` block is still compiled, so a line as
 * innocent as
 *
 *     // modals through the layout's modal stack, which comes BEFORE @yield('content') - so ...
 *
 * re-rendered the WHOLE content section into the middle of that script. Everything after it
 * rendered as plain text on the page and nothing on the page worked. It hit
 * enterbillwholesale / editbillwholesale / viewbillwholesale, and the only symptom was "the page
 * has a problem" — no exception, no log line, and `ej:smoke` still reported 200 OK, because the
 * response is perfectly valid HTML. That is why this is a static test.
 *
 * The check is deliberately narrow: a directive is only compiled when Blade recognises it, and the
 * ones that do damage take an argument list. So this flags `@word(` inside a `//` comment and
 * ignores bare `@`-words, which keeps CSS (`@page`, `@media`), prose ("the @php block") and email
 * addresses out of it.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/BladeDirectiveInJsCommentTest.php
 */
class BladeDirectiveInJsCommentTest extends TestCase
{
    public function test_no_blade_view_hides_a_directive_in_a_js_line_comment(): void
    {
        $offenders = [];
        $checked = 0;

        foreach ($this->bladeFiles() as $path) {
            $checked++;

            foreach (explode("\n", (string) file_get_contents($path)) as $n => $line) {
                $trimmed = ltrim($line);

                // only a JS/CSS line comment; a Blade comment ({{-- --}}) is never compiled
                if (! str_starts_with($trimmed, '//')) {
                    continue;
                }

                if (preg_match('/@([a-zA-Z]+)\s*\(/', $trimmed, $m)) {
                    $offenders[] = sprintf(
                        '%s:%d  @%s(  ->  %s',
                        str_replace(base_path().DIRECTORY_SEPARATOR, '', $path),
                        $n + 1,
                        $m[1],
                        trim(mb_substr($trimmed, 0, 120))
                    );
                }
            }
        }

        $this->assertGreaterThan(100, $checked, 'the view glob is wrong - almost nothing was scanned');

        $this->assertSame([], $offenders, implode("\n", array_merge(
            ['A Blade directive is sitting inside a JavaScript comment. Blade compiles it anyway,',
                'which can dump a whole section into the middle of a <script> block and make the rest of',
                'the page render as plain text. Reword the comment so it does not name the directive:'],
            array_map(fn ($o) => '  - '.$o, $offenders)
        )));
    }

    /** @return array<int, string> */
    protected function bladeFiles(): array
    {
        $files = [];

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($it as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
