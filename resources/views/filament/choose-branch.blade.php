{{-- Cards of the "Choose Branch" modal (App\Filament\Support\BranchChooser); chooseBranch() lives on the page. --}}
<div>
    @include('filament.partials.choose-cards-style')

    @isset($wizardStep)
        @include('filament.partials.choose-steps', ['step' => 1])
    @endisset

    <div class="ej-branch-cards">
        @foreach ($branches as $id => $name)
            <button type="button" class="ej-branch-card" wire:click="chooseBranch({{ (int) $id }})" wire:loading.attr="disabled" wire:target="chooseBranch">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBuildingStorefront" />
                <span>{{ $name }}</span>
            </button>
        @endforeach
    </div>
</div>
