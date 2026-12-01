{{-- Step 2 of the branch → metal wizard (App\Filament\Support\ChoosesBranchFirst): one card per metal the branch trades; chooseMetal() lives on the page. --}}
<div>
    @include('filament.partials.choose-cards-style')

    <div class="ej-choice-bar">
        @include('filament.partials.choose-steps', ['step' => 2])

        @if ($canGoBack)
            <x-filament::button color="gray" size="sm" :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowLeft" wire:click="backToBranchChoice" wire:loading.attr="disabled" wire:target="backToBranchChoice">
                Back
            </x-filament::button>
        @endif
    </div>

    <p style="margin-bottom: .75rem; font-size: .875rem;">Branch: <b>{{ $branchName }}</b> &mdash; a document is for one metal; only its items can be picked.</p>

    <div class="ej-branch-cards">
        @foreach ($metals as $id => $name)
            <button type="button" @class(['ej-branch-card', 'is-current' => (int) $id === $current]) wire:click="chooseMetal({{ (int) $id }})" wire:loading.attr="disabled" wire:target="chooseMetal">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedCube" />
                <span>{{ $name }}</span>
            </button>
        @endforeach
    </div>
</div>
