{{-- FTA plan F23: the user manual in the panel (App\Filament\Pages\Help). Layout with inline styles and
     Filament's own classes only: the panel's CSS does not include arbitrary utility classes. --}}
<x-filament-panels::page>
    @php($chapters = $this->chapters())
    @php($html = $this->html())

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); gap: 1.5rem; align-items: start;">
        <x-filament::section heading="Chapters" style="grid-column: span 1;">
            <ol style="margin: 0; padding-left: 1.25rem; line-height: 2;">
                @foreach ($chapters as $slug => $chapterTitle)
                    <li>
                        <x-filament::link :href="\App\Filament\Pages\Help::getUrl(['chapter' => $slug])" :color="$chapter === $slug ? 'primary' : 'gray'" :weight="$chapter === $slug ? 'bold' : null">
                            {{ $chapterTitle }}
                        </x-filament::link>
                    </li>
                @endforeach
            </ol>
        </x-filament::section>

        <x-filament::section style="grid-column: span 2; min-width: 0;">
            @if ($html === null)
                <div class="fi-prose">
                    <p>Choose a chapter, or print the whole manual with the button above. Every page has a
                        <strong>?</strong> in the top bar that opens the chapter about that page.</p>
                </div>
            @else
                <div class="fi-prose" style="max-width: none;">{!! $html !!}</div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
