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

        </div>
        <!-- /.card-footer-->
      </div>
      </form>
      <!-- /.card -->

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
