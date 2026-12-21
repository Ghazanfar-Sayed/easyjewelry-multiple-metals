{{--
  Insights (Pages\HomeController::insights; the panel's Insights page shows the same): the four widgets of
  App\Services\HomeDashboard, each loading its body from /insights/widget/{key} on its own, with its own
  spinner and error message. QuickBooks Desktop's "Insights" tab next to the home page.
--}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid">
        @include('home.tabs', ['active' => 'insights', 'homeUrl' => url('/home'), 'insightsUrl' => url('/insights'), 'postDatedUrl' => $hasPostDated ? url('/postdatedtransactions') : null])
        <div class="d-flex flex-wrap justify-content-between align-items-center" style="gap:.5rem">
          <h1 class="m-0">Insights</h1>
          @if ($pickBranch)
            <form method="get" action="{{ url('/insights') }}" class="form-inline" id="homebranchform">
              <label for="homebranch" class="mr-2 text-muted">Branch</label>
              <select name="branch" id="homebranch" class="form-control form-control-sm" onchange="this.form.submit()">
                <option value="0" @selected($homeBranch === 0)>All branches</option>
                @foreach ($branches as $id => $name)
                  <option value="{{ $id }}" @selected($homeBranch === (int) $id)>{{ $name }}</option>
                @endforeach
              </select>
            </form>
          @else
            <span class="text-muted">{{ fetchbranchname($homeBranch) }}</span>
          @endif
        </div>
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        <div class="row">
          @foreach ($widgets as $key => $title)
            <div class="col-lg-6 d-flex">
              <div class="card ej-home-card w-100" data-home-widget="{{ $key }}">
                <div class="card-header"><h3 class="card-title">{{ $title }}</h3></div>
                <div class="card-body" data-home-body>
                  <div class="ej-home-loading"><i class="fas fa-spinner fa-spin"></i> Loading…</div>
                </div>
              </div>
            </div>
          @endforeach
        </div>
      </div>
    </section>
  </div>
@endsection

@push('scripts')
<script>
  (function () {
    var branch = @json($homeBranch);
    document.querySelectorAll('[data-home-widget]').forEach(function (card) {
      var body = card.querySelector('[data-home-body]');
      var load = function () {
        body.innerHTML = '<div class="ej-home-loading"><i class="fas fa-spinner fa-spin"></i> Loading…</div>';
        $.ajax({
          url: @json(url('/insights/widget')) + '/' + card.dataset.homeWidget,
          data: { branch: branch },
          dataType: 'html',
          timeout: 60000
        }).done(function (html) {
          body.innerHTML = html;
        }).fail(function () {
          body.innerHTML = '<div class="text-danger">This widget could not be loaded. <a href="#" data-home-retry>Try again</a></div>';
          body.querySelector('[data-home-retry]').addEventListener('click', function (e) { e.preventDefault(); load(); });
        });
      };
      load();
    });
  })();
</script>
@endpush
