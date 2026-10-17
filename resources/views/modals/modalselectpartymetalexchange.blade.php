{{-- Port of modals/modalselectpartymetalexchange.php (view only; talks to /ajax/ajaxsetpartymetalexchange) --}}



<form type="action" method="post">
@csrf
<div class="modal fade" id="selectpartymetalexchangemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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


            <label>Party</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <select  class="form-control partymetalexchange"   id="partymetalexchange" autocomplete="off"   required><option value="0"  selected>Select Party</option>{!! fetchselectparty($branch) !!}</select>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-user" style="color:black"></i></span>
                  </div>
          </div>


        <br>
        <br>
        <br>
        <br>
        <br>
        <br>
        <br>
        <br>
        <br>





</div>


<input  id="metalexchangeidselectparty" value="" style="display:none" />


      </div>
  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){

        $("#partymetalexchange").selectize();


        // 'change' only: 'keyup' fired a save (and an audit entry) per arrow key press
        $('#partymetalexchange').on('change', function() {

            $.ajax({
            url:"{{ url('/ajax/ajaxsetpartymetalexchange') }}",
            method:"POST",
            data:{
                party:$(this).val(), id:$("#metalexchangeidselectparty").val()
            }
          });

        });



    });
  </script>
