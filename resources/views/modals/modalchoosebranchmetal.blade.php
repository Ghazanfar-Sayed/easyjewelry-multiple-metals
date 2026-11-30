{{--
  Branch → Metal type wizard (added with "one metal per document", no legacy file): the opt-in sibling of
  modals/modalchoosebranch for a document that is for ONE metal (App\Support\DocumentMetal) — first the
  purchase bill. Step 1 lists the branches exactly like the choose-branch modal; step 2 one button per metal
  the chosen branch trades. Picking navigates to $wizardUrl?branch=X&metal=Y, keeping every other query
  value of the page (party=, a received e-invoice …). A branch that trades a single metal skips step 2.

  A page opts in by including it OUTSIDE its own <form> and NOT opening #choosebranchmodal itself:

    @include('modals.modalchoosebranchmetal', [
        'wizardUrl' => url('/enterbill'),        // where a pick navigates to
        'wizardBranch' => $pagebranch,           // the page's ?branch= (0 / null = still to be chosen)
        'wizardMetalNeeded' => $billmetalneeded, // DocumentMetal::needsChoosing() for that branch
    ])

  It opens by itself on load: at step 1 when the page has no branch (the old branch == 0 rule, i.e. a user who
  sees every branch), at step 2 (no Back) when the branch is known but its metal is still to be chosen.
  window.ejBranchMetalWizard.change() reopens it at step 2 for the page's branch (a "Change" link), closable.
--}}
@php
    $wizardBranchId = is_numeric($wizardBranch ?? null) ? (int) $wizardBranch : 0;
    $wizardBranches = \Illuminate\Support\Facades\DB::table('tbl_branch')->get(['id', 'name']);
    $wizardMetals = [];
    foreach ($wizardBranches as $wizardRow) {
        $wizardMetals[(int) $wizardRow->id] = collect(\App\Support\DocumentMetal::choices((int) $wizardRow->id))
            ->map(fn ($name, $id) => ['id' => (int) $id, 'name' => $name])->values()->all();
    }
    if ($wizardBranchId !== 0 && ! isset($wizardMetals[$wizardBranchId])) {
        $wizardMetals[$wizardBranchId] = collect(\App\Support\DocumentMetal::choices($wizardBranchId))
            ->map(fn ($name, $id) => ['id' => (int) $id, 'name' => $name])->values()->all();
    }
    $wizardConfig = [
        'url' => (string) $wizardUrl,
        'branch' => $wizardBranchId,
        'needed' => (bool) ($wizardMetalNeeded ?? false),
        'metals' => (object) $wizardMetals,
        'branchNames' => (object) $wizardBranches->mapWithKeys(fn ($r) => [(int) $r->id => (string) $r->name])->all(),
    ];
@endphp
<div class="modal fade" id="choosebranchmetalmodal" tabindex="-1" role="dialog" aria-labelledby="choosebranchmetallabel"
  aria-hidden="true">

  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">

    <div class="modal-content">
      <div class="modal-header">
        <i class="fas fa-store fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" id="choosebranchmetallabel"></h4>
        <button type="button" class="close wizardclose" data-dismiss="modal" aria-label="Close" style="display:none"><span aria-hidden="true">&times;</span></button>
      </div>
      <div class="modal-body">

        <p class="text-center mb-2" id="wizardsteps">
          <span class="badge badge-pill wizardstep1">1 Branch</span>
          <span class="text-muted">&middot;</span>
          <span class="badge badge-pill wizardstep2">2 Metal type</span>
        </p>

        {{-- step 1: the branches, as the choose-branch modal --}}
        <div id="wizardstepbranch">
          <h3 style="text-align:center"><b>Choose Branch</b></h3>
          <br>
          <div class="row">
            @foreach ($wizardBranches as $wizardRow)
              <div class="col-md-6">
                <br>
                <button class="btn btn-outline-danger btnwizardbranch" type="button" style="width:100%" data-branch="{{ $wizardRow->id }}">
                  {{ $wizardRow->name }}
                </button>
              </div>
            @endforeach
          </div>
        </div>

        {{-- step 2: the metals the chosen branch trades (filled by the script below) --}}
        <div id="wizardstepmetal" style="display:none">
          <h3 style="text-align:center"><b>Choose Metal Type</b></h3>
          <p class="text-center text-muted mb-0" id="wizardmetalbranch"></p>
          <div class="row" id="wizardmetalbuttons"></div>
          <p class="text-center text-danger mt-3" id="wizardnometal" style="display:none">This branch trades no metal. Set its metals under Settings &rsaquo; Branches.</p>
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" id="wizardback" style="display:none"><i class="fas fa-arrow-left"></i> Back</button>
      </div>
    </div>
  </div>
</div>
<script>
$(document).ready(function () {

  var cfg = @json($wizardConfig);
  var $modal = $('#choosebranchmetalmodal');

  function escapeHtml(text) {
    return $('<div>').text(text).html();
  }

  function go(branch, metal) {
    var params = new URLSearchParams(window.location.search);
    params.delete('branch');
    params.delete('metal');
    var query = 'branch=' + encodeURIComponent(branch) + '&metal=' + encodeURIComponent(metal);
    var rest = params.toString();
    location.href = cfg.url + '?' + query + (rest ? '&' + rest : '');
  }

  function markStep(step) {
    $modal.find('.wizardstep1').toggleClass('badge-primary', step === 1).toggleClass('badge-success', step === 2);
    $modal.find('.wizardstep2').toggleClass('badge-primary', step === 2).toggleClass('badge-secondary', step === 1);
  }

  function showBranchStep() {
    markStep(1);
    $('#wizardstepmetal').hide();
    $('#wizardstepbranch').show();
    $('#wizardback').hide();
  }

  // false when the branch trades a single metal (navigating straight away)
  function showMetalStep(branch, canGoBack) {
    var metals = cfg.metals[branch] || [];

    if (metals.length === 1) {
      go(branch, metals[0].id);
      return false;
    }

    markStep(2);
    $('#wizardmetalbranch').text(cfg.branchNames[branch] || '');
    var html = '';
    $.each(metals, function (i, metal) {
      html += '<div class="col-md-6"><br><button class="btn btn-outline-danger btnwizardmetal" type="button" style="width:100%"'
        + ' data-branch="' + branch + '" data-metal="' + metal.id + '">' + escapeHtml(metal.name) + '</button></div>';
    });
    $('#wizardmetalbuttons').html(html);
    $('#wizardnometal').toggle(metals.length === 0);
    $('#wizardstepbranch').hide();
    $('#wizardstepmetal').show();
    $('#wizardback').toggle(!!canGoBack);
    return true;
  }

  function open(closable) {
    $modal.find('.wizardclose').toggle(!!closable);
    // Bootstrap 4 keeps the options of the first call: a page opens it either required (no branch /
    // no metal yet) or from its "Change" link, never both
    $modal.modal(closable ? { backdrop: true, keyboard: true, show: true } : { backdrop: 'static', keyboard: false, show: true });
  }

  $modal.on('click', '.btnwizardbranch', function () {
    showMetalStep(parseInt($(this).attr('data-branch'), 10), true);
  });

  $modal.on('click', '.btnwizardmetal', function () {
    go($(this).attr('data-branch'), $(this).attr('data-metal'));
  });

  $('#wizardback').on('click', showBranchStep);

  window.ejBranchMetalWizard = {
    // the "Change" link: step 2 for the page's branch, closable
    change: function () {
      if (cfg.branch && showMetalStep(cfg.branch, false)) {
        open(true);
      }
    }
  };

  if (!cfg.branch) {
    showBranchStep();
    open(false);
  } else if (cfg.needed && showMetalStep(cfg.branch, false)) {
    open(false);
  }
});
</script>
