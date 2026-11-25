{{-- Filament replacement for modals/modaltransfermetal.php + modaltransfermetalmultiple.php: both forms are defined in App\Filament\Pages\TransferMetal. --}}
{{-- PORT-ERA ADDITION: Ctrl+S = Save & Close, Ctrl+Shift+S = Save & New of the form being typed in (the first one when none is) --}}
<x-filament-panels::page>
    <div
        x-data
        x-on:keydown.window="
            if (! ($event.ctrlKey || $event.metaKey) || ($event.key || '').toLowerCase() !== 's') return;
            const form = ($event.target.closest && $event.target.closest('[data-save-form]')) || $root.querySelector('[data-save-form]');
            const button = form && form.querySelector('[data-save-and=' + ($event.shiftKey ? 'new' : 'close') + ']');
            if (! button) return;
            $event.preventDefault();
            if (! button.disabled) button.click();
        "
        class="flex flex-col gap-y-6"
    >
        <div data-save-form>
            {{ $this->transferForm }}
        </div>

        <div data-save-form>
            {{ $this->multipleForm }}
        </div>
    </div>
</x-filament-panels::page>
