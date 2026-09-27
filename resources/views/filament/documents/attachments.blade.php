{{--
    Read-only version of modals/modalattachment.php for the Filament document view pages.
    $files come from App\Filament\Resources\Support\DocumentViewActions::files() and use the same
    /downloadattachment?file=<id>/<name>&type=<n> links as ajax/ajaxgetattachmentpath.php.
--}}
<div class="space-y-3">
    @forelse ($files as $file)
        <div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-3 py-2 dark:border-white/10">
            <div class="flex min-w-0 items-center gap-2">
                <x-filament::icon icon="heroicon-o-document" class="h-5 w-5 shrink-0 text-gray-400" />
                <span class="truncate text-sm font-medium">{{ $file['name'] }}</span>
            </div>

            <div class="flex shrink-0 items-center gap-3">
                <span class="text-xs text-gray-500">{{ number_format($file['size'] / 1024, 1) }} KB</span>
                <x-filament::link :href="$file['url']" icon="heroicon-o-arrow-down-tray" size="sm">
                    Download
                </x-filament::link>
            </div>
        </div>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">No attachment(s).</p>
    @endforelse

    @if ($manageUrl)
        <p class="text-xs text-gray-500 dark:text-gray-400">
            Upload or remove attachments on the
            <x-filament::link :href="$manageUrl" target="_blank">classic list page</x-filament::link>.
        </p>
    @endif
</div>
