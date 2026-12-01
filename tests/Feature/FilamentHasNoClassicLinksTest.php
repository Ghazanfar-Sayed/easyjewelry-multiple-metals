<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The Filament panel stands on its own: no panel class or panel view builds a URL to a Classic route
 * (a page of App\Http\Controllers\Pages, a modal of App\Http\Controllers\Modals, an endpoint of
 * App\Http\Controllers\Ajax), so the Classic UI can be switched off without breaking /admin.
 *
 * It reads app/Filament and resources/views/filament (comments left out) for literal links such as
 * url('/viewbills'), '/editinvoice?id=', href="/ajax/ajaxeditpresence". Code shared by both UIs
 * (services, print views) chooses its URL per UI and is covered by the feature tests.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FilamentHasNoClassicLinksTest.php
 */
class FilamentHasNoClassicLinksTest extends TestCase
{
    /** @return array<string, true> the Classic route paths ('viewbills', 'ajax/ajaxedit', 'modals/modaladditem', …) */
    private function classicPaths(): array
    {
        $paths = [];
        foreach (Route::getRoutes() as $route) {
            $action = (string) $route->getActionName();
            foreach (['Pages', 'Modals', 'Ajax'] as $kind) {
                if (str_starts_with($action, 'App\\Http\\Controllers\\'.$kind.'\\')) {
                    $paths[trim($route->uri(), '/')] = true;
                }
            }
        }

        return $paths;
    }

    private function withoutComments(string $source, bool $blade): string
    {
        if ($blade) {
            $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $source);
        }
        $source = (string) preg_replace('#/\*.*?\*/#s', '', $source);
        // a panel page's own path ($slug / $routePath = '/insights') is under /admin, not a link
        $source = (string) preg_replace('/\$(?:slug|routePath)\s*=\s*[^;]+;/', '', $source);

        return (string) preg_replace('#(^|[^:"\'])//[^\n]*#', '$1', $source);
    }

    public function test_no_panel_file_links_to_a_classic_route(): void
    {
        $classic = $this->classicPaths();
        $this->assertNotEmpty($classic);

        $found = [];
        $finder = Finder::create()->files()->name('*.php')->in([app_path('Filament'), resource_path('views/filament')]);
        foreach ($finder as $file) {
            $source = $this->withoutComments($file->getContents(), str_ends_with($file->getFilename(), '.blade.php'));
            // '/viewbills', '/viewbills?…', url('/ajax/ajaxeditpresence'), href="/editinvoice?id=…"
            preg_match_all('~[\'"(]/((?:ajax/|modals/)?[a-z0-9]+(?:/[a-z0-9]+)?)(?=[?\'"/#])~', $source, $matches);
            foreach (array_unique($matches[1]) as $path) {
                $candidates = [$path, explode('/', $path)[0]];
                foreach ($candidates as $candidate) {
                    if (isset($classic[$candidate]) && ! str_starts_with($candidate, 'admin')) {
                        $found[] = str_replace('\\', '/', $file->getRelativePathname()).' → /'.$candidate;
                        break;
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($found)), "Filament still links to Classic routes:\n".implode("\n", $found));
    }
}
