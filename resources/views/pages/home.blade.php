{{--
  The home dashboard (Pages\HomeController; the panel's Home page shows the same). The tiles come
  with the page; every widget card loads its body from /home/widget/{key} on its own, with its own
  spinner and error message.
--}}
@extends('layouts.app')

@section('content')
  <div class="content-wrapper">
    <section class="content-header">
      <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center" style="gap:.5rem">
        <h1 class="m-0">Home</h1>
        @if ($pickBranch && $widgets)
          <form method="get" action="{{ url('/home') }}" class="form-inline" id="homebranchform">
            <label for="homebranch" class="mr-2 text-muted">Branch</label>
            <select name="branch" id="homebranch" class="form-control form-control-sm" onchange="this.form.submit()">
              <option value="0" @selected($homeBranch === 0)>All branches</option>
              @foreach ($branches as $id => $name)
                <option value="{{ $id }}" @selected($homeBranch === (int) $id)>{{ $name }}</option>
              @endforeach
            </select>
          </form>
        @elseif ($widgets)
          <span class="text-muted">{{ fetchbranchname($homeBranch) }}</span>
        @endif
      </div>
    </section>

    <section class="content">
      <div class="container-fluid">
        @if ($tiles)
          <div class="card ej-home-card">
            <div class="card-header"><h3 class="card-title">Quick actions</h3></div>
            <div class="card-body">
              @include('home.tiles', ['tiles' => $tiles, 'ui' => 'classic'])
            </div>
          </div>
        @endif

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

        @if (! $tiles && ! $widgets)
          <div class="card"><div class="card-body text-muted">Welcome. Use the menu on the left to open the pages your role may use.</div></div>
        @endif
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
          url: @json(url('/home/widget')) + '/' + card.dataset.homeWidget,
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
