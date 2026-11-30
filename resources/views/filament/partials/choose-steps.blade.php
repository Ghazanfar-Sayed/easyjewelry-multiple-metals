{{-- Step indicator of the branch → metal wizard (App\Filament\Support\ChoosesBranchFirst::choosesMetal()). --}}
<div class="ej-choice-steps" aria-label="Steps">
    <span @class(['ej-choice-step', 'is-current' => $step === 1])><b>1</b> Branch</span>
    <span aria-hidden="true">&middot;</span>
    <span @class(['ej-choice-step', 'is-current' => $step === 2])><b>2</b> Metal type</span>
</div>
