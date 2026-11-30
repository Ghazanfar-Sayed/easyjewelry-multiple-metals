{{-- Card grid of the "Choose Branch" / "Choose Metal Type" modal (choose-branch, choose-metal). --}}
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
    .ej-branch-card.is-current { border-color: var(--primary-500); }
    .ej-branch-card:disabled { opacity: .6; cursor: progress; }
    .ej-branch-card svg { width: 1.75rem; height: 1.75rem; color: var(--primary-500); }
    .ej-choice-steps { display: flex; align-items: center; gap: .5rem; margin-bottom: 1rem; font-size: .875rem; color: rgb(107 114 128); }
    .ej-choice-step { display: inline-flex; align-items: center; gap: .375rem; }
    .ej-choice-step b {
        display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 9999px;
        border: 1px solid rgba(128,128,128,.45); font-size: .75rem;
    }
    .ej-choice-step.is-current { color: var(--primary-600); font-weight: 600; }
    .ej-choice-step.is-current b { border-color: var(--primary-500); background-color: var(--primary-500); color: #fff; }
    .ej-choice-bar { display: flex; align-items: center; justify-content: space-between; gap: .75rem; flex-wrap: wrap; }
</style>
