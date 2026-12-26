{{-- Users > Roles > New / Edit Role (classic UI); the panel has the same form at /admin/roles --}}
@extends('layouts.app')
@use('App\Support\Permissions')

@php
    $isAdminRole = $role?->isAdmin() ?? false;
    $checkedResources = (array) ($form['resources'] ?? []);
    $checkedPages = array_flip((array) ($form['pages'] ?? []));
    $checkedSpecial = array_flip((array) ($form['special'] ?? []));
@endphp

@push('head')
<style>
  .role-card .card-header { padding: .5rem .75rem; }
  .role-card .card-body { padding: .5rem .75rem; }
  .role-card .custom-control { display: inline-block; margin-right: 1rem; }
  .role-group { font-size: 80%; color: #6c757d; margin-left: .25rem; }
  .role-page { margin-bottom: .25rem; }
</style>
@endpush

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Roles</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

    <form method="post" action="{{ url('/editrole') }}" id="roleform">
      <x-edit-guard doc="role" :id="$role?->id" />
      @csrf
      <input type="hidden" name="roleid" value="{{ $role?->id }}">

      <div class="card">
        <div class="card-header">
          <h3 class="card-title">{{ $role ? 'Edit Role' : 'New Role' }}</h3>
        </div>
        <div class="card-body">

          <div class="row">
            <div class="col-md-6">
              <label>Name</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <input type="text" class="form-control" name="rolename" maxlength="50" required autocomplete="off"
                     value="{{ old('rolename', $role?->name) }}">
            </div>
          </div>

          @if ($isAdminRole)
            <div class="callout callout-info mt-3">
              <h5>Admin can do everything</h5>
              <p>The Admin role always has every permission; there is nothing to tick.</p>
            </div>
          @else
            <ul class="nav nav-tabs mt-4" role="tablist">
              <li class="nav-item">
                <a class="nav-link active" data-toggle="tab" href="#tabresources" role="tab">Resources <span class="badge badge-warning" id="countresources"></span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tabpages" role="tab">Pages <span class="badge badge-warning" id="countpages"></span></a>
              </li>
              <li class="nav-item">
                <a class="nav-link" data-toggle="tab" href="#tabspecial" role="tab">Special <span class="badge badge-warning" id="countspecial"></span></a>
              </li>
            </ul>

            <div class="tab-content pt-3">

              {{-- Resources: one card per resource with its actions --}}
              <div class="tab-pane fade show active" id="tabresources" role="tabpanel">
                <div class="mb-2">
                  <button type="button" class="btn btn-sm btn-outline-primary roleselectall" data-scope="#tabresources">Select all</button>
                  <button type="button" class="btn btn-sm btn-outline-secondary roleselectnone" data-scope="#tabresources">Deselect all</button>
                </div>
                <div class="row">
                  @foreach (Permissions::RESOURCES as $subject => [$label, $group])
                    @continue(\App\Support\LegacyAccess::permissionOff($subject.'.view'))
                    <div class="col-md-6 col-xl-4">
                      <div class="card card-outline card-warning role-card">
                        <div class="card-header">
                          <div class="custom-control custom-checkbox" style="display:inline-block">
                            <input type="checkbox" class="custom-control-input rolecardall" id="all_{{ $subject }}" data-card="{{ $subject }}">
                            <label class="custom-control-label" for="all_{{ $subject }}"><b>{{ $label }}</b></label>
                          </div>
                          @if ($group !== $label)<span class="role-group">{{ $group }}</span>@endif
                        </div>
                        <div class="card-body">
                          @foreach (Permissions::actionsOf($subject) as $action => $actionLabel)
                            <div class="custom-control custom-checkbox">
                              <input type="checkbox" class="custom-control-input rolecheck rolecheck-resources rolecard-{{ $subject }}"
                                     id="res_{{ $subject }}_{{ $action }}" name="resources[{{ $subject }}][]" value="{{ $action }}"
                                     {{ in_array($action, (array) ($checkedResources[$subject] ?? []), true) ? 'checked' : '' }}>
                              <label class="custom-control-label" for="res_{{ $subject }}_{{ $action }}">{{ $actionLabel }}</label>
                            </div>
                          @endforeach
                        </div>
                      </div>
                    </div>
                  @endforeach
                </div>
              </div>

              {{-- Pages: the legacy pages that are not part of a resource --}}
              <div class="tab-pane fade" id="tabpages" role="tabpanel">
                <p class="text-muted">Reports, settings, Shopify and the other pages that are not part of a resource (legacy page names).</p>
                <div class="row mb-2">
                  <div class="col-md-4">
                    <input type="search" class="form-control form-control-sm" id="rolepagesearch" placeholder="Search pages" autocomplete="off">
                  </div>
                  <div class="col-md-8">
                    <button type="button" class="btn btn-sm btn-outline-primary roleselectall" data-scope="#tabpages">Select all</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary roleselectnone" data-scope="#tabpages">Deselect all</button>
                  </div>
                </div>
                <div class="row">
                  @foreach ($pageOptions as $permission => $pageLabel)
                    <div class="col-md-6 col-xl-3 role-page" data-name="{{ $pageLabel }}">
                      <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input rolecheck rolecheck-pages" id="page_{{ $loop->index }}"
                               name="pages[]" value="{{ $permission }}" {{ isset($checkedPages[$permission]) ? 'checked' : '' }}>
                        <label class="custom-control-label" for="page_{{ $loop->index }}">{{ $pageLabel }}</label>
                      </div>
                    </div>
                  @endforeach
                </div>
              </div>

              {{-- Special --}}
              <div class="tab-pane fade" id="tabspecial" role="tabpanel">
                @foreach (Permissions::SPECIAL as $permission => $description)
                  <div class="custom-control custom-checkbox mb-2">
                    <input type="checkbox" class="custom-control-input rolecheck rolecheck-special" id="special_{{ $loop->index }}"
                           name="special[]" value="{{ $permission }}" {{ isset($checkedSpecial[$permission]) ? 'checked' : '' }}>
                    <label class="custom-control-label" for="special_{{ $loop->index }}">{{ $description }}</label>
                  </div>
                @endforeach
              </div>

            </div>
          @endif

        </div>
        <!-- /.card-body -->
        <div class="card-footer">
          <button type="submit" class="btn btn-success">Save</button>
          <a href="{{ url('/viewroles') }}" class="btn btn-default">Cancel</a>
        </div>
      </div>
      <!-- /.card -->

    </form>

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function () {

    function counts() {
        ['resources', 'pages', 'special'].forEach(function (kind) {
            var n = $('.rolecheck-' + kind + ':checked').length;
            $('#count' + kind).text(n > 0 ? n : '');
        });
        $('.rolecardall').each(function () {
            var boxes = $('.rolecard-' + $(this).data('card'));
            $(this).prop('checked', boxes.length > 0 && boxes.filter(':checked').length === boxes.length);
        });
    }

    $(document).on('change', '.rolecheck', counts);

    // the checkbox in a card header ticks / unticks all actions of that resource
    $(document).on('change', '.rolecardall', function () {
        $('.rolecard-' + $(this).data('card')).prop('checked', $(this).prop('checked'));
        counts();
    });

    $('.roleselectall, .roleselectnone').on('click', function () {
        var on = $(this).hasClass('roleselectall');
        $($(this).data('scope')).find('.rolecheck').filter(function () {
            return $(this).closest('.role-page').is(':visible') || !$(this).closest('.role-page').length;
        }).prop('checked', on);
        counts();
    });

    $('#rolepagesearch').on('keyup search', function () {
        var q = $(this).val().toLowerCase();
        $('.role-page').each(function () {
            $(this).toggle(String($(this).data('name')).toLowerCase().indexOf(q) !== -1);
        });
    });

    counts();
});
</script>
@endpush
