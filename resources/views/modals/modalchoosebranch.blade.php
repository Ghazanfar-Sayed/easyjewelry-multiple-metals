{{-- Port of modals/modalchoosebranch.php (no POST handler: the buttons navigate to #togopagemodalchoosebranch + branch id) --}}
@php($branchesChooseBranch = \Illuminate\Support\Facades\DB::table('tbl_branch')->get())
<form type="action" method="post">
@csrf
<div class="modal fade" id="choosebranchmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-store fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>

      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Choose Branch</b></h3>
        <br><br>
        <div class="row">

            @foreach ($branchesChooseBranch as $rowbranchchoosebranch)
                        <div class="col-md-6">
                            <br>
                            <button  class="btn btn-outline-danger btneacbranch" type="button" style="width:100%" id="{{ $rowbranchchoosebranch->id }}">
                            {{ $rowbranchchoosebranch->name }}
                            </button>
                        </div>
            @endforeach

          <input style="display:none" id="togopagemodalchoosebranch" class="togopagemodalchoosebranch">
          </div>


      </div>
      <div class="modal-footer">


      </div>
    </div>
  </div>
  </div>
  </form>
  <script>

    $(document).ready (function (){


        $('.btneacbranch').on('click', function() {

            location.href = $('#togopagemodalchoosebranch').val()+$(this).attr("id");

         });
    });

  </script>
