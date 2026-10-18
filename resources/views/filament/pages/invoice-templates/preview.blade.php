{{-- The sample sheet of the template being edited.

     An iframe with srcdoc, so the sheet's own @page / @media print CSS and its 12pt body font
     cannot leak into the panel, and so no route or saved state is needed - $previewHtml is a
     Livewire property that InvoiceTemplates::refreshPreview() rebuilds from the unsaved form. --}}
<div>
    <div class="mb-2 text-sm text-warning-600 dark:text-warning-400">
        Sample data &mdash; not a real invoice.
    </div>

    <iframe title="Template preview"
            class="w-full rounded-lg border border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-gray-900"
            style="height: 900px"
            srcdoc="{{ $this->previewHtml }}"></iframe>
</div>
