<?php

namespace App\Filament\Pages;

use App\Support\Legacy;
use App\Support\Manual;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * "Help" (FTA plan F23): the user manual (App\Support\Manual) in the panel — ?chapter=<slug>; the
 * whole manual and the auditor guide open the classic printable pages. The "?" in the top bar opens
 * the chapter about the current page.
 */
class Help extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQuestionMarkCircle;

    protected static ?string $navigationLabel = 'Help';

    protected static ?string $title = 'User manual';

    protected static ?int $navigationSort = 99;

    protected static ?string $slug = 'help';

    protected string $view = 'filament.pages.help';

    #[Url]
    public ?string $chapter = null;

    /** @return array<string, string> */
    public function chapters(): array
    {
        return Manual::chapters();
    }

    public function html(): ?string
    {
        return $this->chapter !== null && $this->chapter !== '' ? Manual::chapter($this->chapter) : null;
    }

    /** The "?" link of a panel page: the Help page at the chapter about it. */
    public static function linkFor(string $path): string
    {
        $target = Manual::PAGES[trim($path, '/')] ?? (Manual::PAGES[preg_replace('#/(create|\d+(/edit)?)$#', '', trim($path, '/'))] ?? null);
        if ($target === null) {
            return static::getUrl();
        }
        [$chapter, $anchor] = array_pad(explode('#', $target, 2), 2, null);

        return static::getUrl(['chapter' => $chapter]).($anchor ? '#'.$anchor : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('print')->label('Print the whole manual')->icon(Heroicon::OutlinedPrinter)
                ->url(route('admin.print.help'), shouldOpenInNewTab: true),
            Action::make('auditor')->label('Auditor guide')->icon(Heroicon::OutlinedBriefcase)->color('gray')
                ->url(route('admin.print.auditor-guide'), shouldOpenInNewTab: true)
                ->visible(fn (): bool => Legacy::role() === 1),
        ];
    }
}
