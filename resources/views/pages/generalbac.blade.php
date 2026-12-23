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




        <label>Emails</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="email" multiple class="form-control" name="backup_email" value="{{ $backup_email }}" placeholder="name@example.com, other@example.com" required>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-envelope" style="color:black"></i></span>
                  </div>
          </div>
          <small class="form-text text-muted mb-2">The backup is e-mailed to each address: separate several with commas (at most {{ \App\Services\Reports\ReportScheduler::MAX_RECIPIENTS }}).</small>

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

      @php($isAdmin = \App\Support\Legacy::role() === 1)
      {{-- Port-era (FTA plan F20): an administrator uploads a backup file (from this site or another one running
           this app); it is checked and added to the list as "uploaded", then restored from the list. --}}
      @if ($isAdmin)
        <div class="card">
          <div class="card-header"><h3 class="card-title">Upload a backup</h3></div>
          <form method="post" action="{{ url('/generalbacupload') }}" enctype="multipart/form-data" id="uploadbackupform" autocomplete="off">
            @csrf
            <div class="card-body">
              <p class="text-muted mb-2">A backup file (.ejbk) downloaded earlier from this site or from another site running Easy Jewelry. It is checked
                (header, decryption, structure, that it is a backup of this app and not of a newer version) and added to the list below; nothing is
                restored until you press <b>Restore</b> on it.</p>
              <div class="form-group">
                <label for="backupfile">Backup file</label>
                <input type="file" class="form-control-file" id="backupfile" name="backupfile" accept=".ejbk" required data-max="{{ \App\Services\BackupService::uploadLimit() }}">
                <small class="form-text text-muted">Largest file: {{ \App\Services\BackupService::uploadLimitText() }}.</small>
              </div>
              <div class="form-group mb-0">
                <label for="backupkey">Backup key <small class="text-muted">(only for a backup made on another server)</small></label>
                <input type="password" class="form-control" id="backupkey" name="backupkey" autocomplete="new-password">
                <small class="form-text text-muted">That server's BACKUP_KEY, or its APP_KEY when BACKUP_KEY is blank. It is used only to open this file: never stored or logged.</small>
              </div>
            </div>
            <div class="card-footer">
              <button type="submit" class="btn btn-primary" style="float:right"><i class="fas fa-upload"></i> Upload and check</button>
            </div>
          </form>
        </div>
      @endif

      {{-- FTA plan F20: an administrator archives a closed year (the panel's "Archive a year"): the same
           BackupService::archive(), the same years; the archive backup then shows in the list below. --}}
      @if ($isAdmin)
        <div class="card">
          <div class="card-header"><h3 class="card-title">Archive a year</h3></div>
          <form method="post" action="{{ url('/generalbacarchive') }}" id="archiveyearform" autocomplete="off">
            @csrf
            <div class="card-body">
              <p class="text-muted mb-2">Keeps the year's FTA Audit File, its filed VAT return files and a backup read-only on the server, for the five years the FTA can ask for them.</p>
              <div class="form-group mb-0">
                <label for="archiveyear">Year</label>
                <select class="form-control" id="archiveyear" name="archiveyear" required style="max-width:200px">
                  <option value="" disabled selected>Select Year</option>
                  @foreach (\App\Services\BackupService::archivableYears() as $archiveYear)
                    <option value="{{ $archiveYear }}">{{ $archiveYear }}</option>
                  @endforeach
                </select>
              </div>
            </div>
            <div class="card-footer">
              <button type="submit" class="btn btn-default" style="float:right"><i class="fas fa-archive"></i> Archive a year</button>
            </div>
          </form>
        </div>
      @endif

      {{-- Port-era (FTA plan F20): the register of backups (App\Services\BackupService). Restore and
           Archive a year are for administrators (Restore: password + RESTORE). --}}
      <div class="card">
        <div class="card-header"><h3 class="card-title">Backups</h3></div>
        <div class="card-body table-responsive p-0">
          <p class="px-3 pt-3 text-muted">Every backup is encrypted. Daily backups are kept {{ (int) config('backup.keep_daily_days') }} days, the first of each month
            {{ (int) config('backup.keep_monthly_months') }} months; manual, uploaded, pre-restore and archive backups are kept.</p>
          <table class="table table-sm table-striped">
            <thead><tr><th>Made</th><th>Kind</th><th>Size</th><th>Rows</th><th>Verified</th><th>Status</th><th></th></tr></thead>
            <tbody>
              @forelse (app(\App\Services\BackupService::class)->list() as $b)
                <tr>
                  <td>{{ date('d/m/Y H:i', strtotime($b->created_at)) }}<br><small class="text-muted">{{ $b->username ?? ($b->created_by ? '#'.$b->created_by : 'scheduled') }}</small></td>
                  <td><span class="badge badge-{{ $b->kind === 'archive' ? 'info' : ($b->kind === 'prerestore' ? 'warning' : ($b->kind === 'uploaded' ? 'primary' : 'success')) }}">{{ $b->kind }}{{ $b->year ? ' '.$b->year : '' }}</span>
                    @if ($b->original_name ?? null)<br><small class="text-muted">{{ $b->original_name }}{{ ($b->made_at ?? null) ? ' · made '.date('d/m/Y H:i', strtotime($b->made_at)) : '' }}</small>@endif</td>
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
                      @if ($isAdmin)
                        <button type="button" class="btn btn-danger btn-xs restorebackupbtn" data-id="{{ $b->id }}" data-file="{{ ($b->original_name ?? null) ?: $b->file }}"
                          data-when="{{ date('d/m/Y H:i', strtotime((string) (($b->made_at ?? null) ?: $b->created_at))) }}"><i class="fas fa-undo"></i> Restore</button>
                      @endif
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

      @if ($isAdmin)
        {{-- FTA plan F20: restore a listed backup (the same BackupService::restore() as the panel) --}}
        <div class="modal fade" id="restorebackupmodal" tabindex="-1" role="dialog" aria-labelledby="restorebackuplabel" aria-hidden="true">
          <div class="modal-dialog" role="document">
            <form method="post" action="{{ url('/generalbacrestore') }}" class="modal-content" autocomplete="off">
              @csrf
              <input type="hidden" name="restorebackup" id="restorebackupid">
              <div class="modal-header">
                <h5 class="modal-title" id="restorebackuplabel">Restore this backup?</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
              </div>
              <div class="modal-body">
                <p class="text-danger">EVERY table is replaced with the backup <b id="restorebackupfile"></b> of <b id="restorebackupwhen"></b>. Everything saved
                  since then is replaced. A backup of the current data is taken first.</p>
                <div class="form-group">
                  <label for="restorepassword">Your password</label>
                  <input type="password" class="form-control" id="restorepassword" name="password" required autocomplete="current-password">
                </div>
                <div class="form-group mb-0">
                  <label for="restoreconfirm">Type RESTORE</label>
                  <input type="text" class="form-control" id="restoreconfirm" name="confirm" required pattern="RESTORE" autocomplete="off">
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Restore</button>
              </div>
            </form>
          </div>
        </div>
      @endif

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready(function() {

  // FTA plan F20: the Restore button opens the confirmation (password + RESTORE)
  $('.restorebackupbtn').on('click', function() {
    $('#restorebackupid').val($(this).data('id'));
    $('#restorebackupfile').text($(this).data('file'));
    $('#restorebackupwhen').text($(this).data('when'));
    $('#restorepassword, #restoreconfirm').val('');
    $('#restorebackupmodal').modal('show');
  });

  // FTA plan F20: Archive a year asks first (it cannot be undone: the year's files stay read-only)
  $('#archiveyearform').on('submit', function(e) {
    var form = this;
    if ($(form).data('confirmed')) { return; }
    e.preventDefault();
    var year = $('#archiveyear').val();
    if (!year) { return; }
    swal({
      title: 'Archive ' + year + '?',
      text: 'The FTA Audit File of ' + year + ', its filed VAT return files and a backup are kept read-only on the server. A year is archived once.',
      icon: 'warning',
      buttons: ['Cancel', 'Archive'],
    }).then(function (ok) {
      if (!ok) { return; }
      $(form).data('confirmed', true);
      $('#loader').show();
      form.submit();
    });
  });

  // a backup bigger than the upload limit is stopped before it is sent (PHP would drop it)
  $('#uploadbackupform').on('submit', function(e) {
    var input = document.getElementById('backupfile');
    var max = parseInt($(input).data('max'), 10);
    if (input.files.length && max && input.files[0].size > max) {
      e.preventDefault();
      swal({ title: 'File too big', text: 'The largest backup that can be uploaded here is ' + Math.round(max / 1048576) + ' MB.', icon: 'error' });
    }
  });

  $('input[type=file]').not('#backupfile').on('change', function() {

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
