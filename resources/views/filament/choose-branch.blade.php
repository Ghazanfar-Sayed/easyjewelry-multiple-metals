{{-- Cards of the "Choose Branch" modal (App\Filament\Support\BranchChooser); chooseBranch() lives on the page. --}}
<div>
    <style>
        .ej-branch-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); gap: .75rem; }
        .ej-branch-card {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .5rem;
            min-height: 6.5rem; padding: 1rem .75rem; text-align: center; font-weight: 600; cursor: pointer;
            border: 1px solid rgba(128,128,128,.35); border-radius: .75rem; background: transparent;
            transition: border-color .15s, background-color .15s;
        }
        .ej-branch-card:hover, .ej-branch-card:focus-visible {
            border-color: var(--primary-500); background-color: color-mix(in oklab, var(--primary-500) 12%, transparent); outline: none;
        }
        .ej-branch-card:disabled { opacity: .6; cursor: progress; }
        .ej-branch-card svg { width: 1.75rem; height: 1.75rem; color: var(--primary-500); }
    </style>

    <div class="ej-branch-cards">
        @foreach ($branches as $id => $name)
            <button type="button" class="ej-branch-card" wire:click="chooseBranch({{ (int) $id }})" wire:loading.attr="disabled" wire:target="chooseBranch">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedBuildingStorefront" />
                <span>{{ $name }}</span>
            </button>
        @endforeach
    </div>
</div>
