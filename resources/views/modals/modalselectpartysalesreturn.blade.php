{{-- Port of modals/modalselectpartysalesreturn.php (view only; navigates to /entersalesreturn1?party=&branch=) --}}



<form type="action" method="post">
@csrf
<div class="modal fade" id="selectpartysalesreturnmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-xl success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-arrow-left fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Select Party</b></h3>




            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control partyselectsalesreturn"  name="partyselectsalesreturn" id="partyselectsalesreturn" autocomplete="off"   required><option value="" disabled selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
          </div>


        <br>
        <br>
        <br>





</div>
      <div class="modal-footer">

      <button type="button" class="btn btn-success btn-flat" id="nextselectpartysalesreturn" name="nextselectpartysalesreturn" value="saveenterlayaway">Next</button>

      </div>

      </div>
  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){

        var branch = {{ (int) $branch }}


                $(".partyselectsalesreturn").selectize();

                $("#nextselectpartysalesreturn").on('click' , function(e){
                    e.preventDefault();

                    if($(".partyselectsalesreturn").val() != ""){
                      window.location = "{{ url('/entersalesreturn1') }}?party="+$(".partyselectsalesreturn").val()+"&branch="+branch;

                    }


                })

    });
  </script>
