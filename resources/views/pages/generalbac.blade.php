{{-- Port of generalbac.php --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Settings</h1>

          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">
    <form method="post" action="{{ url('/generalbac') }}" enctype="multipart/form-data">
    @csrf
      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Backup</h3>


        </div>
        <div class="card-body">

        <label>Last Backup Sent On</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
        <div class="input-group">
                  <input class="form-control"  value="{{ $rowlastbackup->last_backup ?? '' }}"  readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                  </div>
          </div>




        <label>Email</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="email" class="form-control" name="backup_email" value="{{ $backup_email }}"  required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
                  </div>
          </div>

          <label>Every (Hours)</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="range">
                  <div class="row">
                    <div class="col-md-2" style="text-align:center">
                      <b>1 Hour</b>
                    </div>
                    <div class="col-md-8">
                    <input type="range" class="form-range" min="1" max="24" name="backup_frequency" style="width:100%" value="{{ $backup_frequency }}" />
                    </div>
                    <div class="col-md-2" style="text-align:center">
                      <b>24 Hours</b>
                    </div>
                  </div>
                </div>

        </div>
        <!-- /.card-body -->
        <div class="card-footer">

        <button type="submit" class="btn btn-success btn-flat" name="savebackupemail" value="savebackupemail" style="float:right;margin-left:2%">Save</button>
        <a role="button" href="{{ url('/downloadbackupnow') }}" class="btn btn-warning" style="float:right" ><b>Download Backup Now</b></a>
        <button type="submit" class="btn btn-primary" name="backupnow" value="1" formnovalidate style="float:right;margin-right:1%">Back up now</button>

        </div>
        <!-- /.card-footer-->
      </div>
      </form>
      <!-- /.card -->

      {{-- Port-era (FTA plan F20): the register of backups (App\Services\BackupService). Restoring a backup
           and archiving a year are on the panel's Settings > Backup page (administrators). --}}
      <div class="card">
        <div class="card-header"><h3 class="card-title">Backups</h3></div>
        <div class="card-body table-responsive p-0">
          <p class="px-3 pt-3 text-muted">Every backup is encrypted. Daily backups are kept {{ (int) config('backup.keep_daily_days') }} days, the first of each month
            {{ (int) config('backup.keep_monthly_months') }} months; manual, pre-restore and archive backups are kept. Restore a backup or archive a year from the
            <a href="{{ url('/admin/backup-settings') }}">Backup page of the panel</a>.</p>
          <table class="table table-sm table-striped">
            <thead><tr><th>Made</th><th>Kind</th><th>Size</th><th>Rows</th><th>Verified</th><th>Status</th><th></th></tr></thead>
            <tbody>
              @forelse (app(\App\Services\BackupService::class)->list() as $b)
                <tr>
                  <td>{{ date('d/m/Y H:i', strtotime($b->created_at)) }}<br><small class="text-muted">{{ $b->username ?? ($b->created_by ? '#'.$b->created_by : 'scheduled') }}</small></td>
                  <td><span class="badge badge-{{ $b->kind === 'archive' ? 'info' : ($b->kind === 'prerestore' ? 'warning' : 'success') }}">{{ $b->kind }}{{ $b->year ? ' '.$b->year : '' }}</span></td>
                  <td>{{ number_format($b->size / 1024) }} KB</td>
                  <td>{{ number_format($b->rows) }} <small class="text-muted">({{ $b->tables }} tables)</small></td>
                  <td>
                    @if ($b->verify_status)
                      <span class="badge badge-{{ $b->verify_status === 'ok' ? 'success' : 'danger' }}" title="{{ $b->verify_message }}">{{ $b->verify_status === 'ok' ? 'OK' : 'FAILED' }} {{ date('d/m/Y', strtotime($b->verified_at)) }}</span>
                    @else
                      <span class="text-muted">not yet</span>
                    @endif
                  </td>
                  <td>{{ $b->removed_at ? 'removed '.date('d/m/Y', strtotime($b->removed_at)) : 'kept' }}{{ $b->restored_at ? ' · restored '.date('d/m/Y', strtotime($b->restored_at)) : '' }}</td>
                  <td class="text-right" style="white-space:nowrap">
                    @if (! $b->removed_at)
                      <a href="{{ url('/downloadbackupnow?id='.$b->id) }}" class="btn btn-default btn-xs"><i class="fas fa-download"></i> Download</a>
                      <form method="post" action="{{ url('/generalbac') }}" style="display:inline">
                        @csrf
                        <button type="submit" name="verifybackup" value="{{ $b->id }}" class="btn btn-default btn-xs"><i class="fas fa-shield-alt"></i> Verify</button>
                      </form>
                    @endif
                  </td>
                </tr>
              @empty
                <tr><td colspan="7" class="text-center text-muted">No backup yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function() {

  $('input[type=file]').on('change', function() {

    var filename = $(this).val();
    var extension = filename.substr(filename.indexOf('.'));


    if($(this).attr("id") != 3){

      if ($(this).val != "" && extension == ".png"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","green");
      $(".labelforfileinput"+$(this).attr("id") ).text("File Chosen.");
    }else if ($(this).val != "" && extension != ".png"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","red");
      $(".labelforfileinput"+$(this).attr("id") ).text("Wrong File Extension.");
      $(this).val("");
    }

    }else{

      if ($(this).val != "" && extension == ".ico"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","green");
      $(".labelforfileinput"+$(this).attr("id") ).text("File Chosen.");
    }else if ($(this).val != "" && extension != ".ico"){
      $(".labelforfileinput"+$(this).attr("id")).css("color","red");
      $(".labelforfileinput"+$(this).attr("id") ).text("Wrong File Extension.");
      $(this).val("");
    }

    }


  });

});
</script>
@endpush
