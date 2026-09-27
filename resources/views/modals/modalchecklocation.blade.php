{{-- Port of modals/modalchecklocation.php (POST handler: Modals\ModalchecklocationController) --}}
@php($location_id = request()->query('id', ''))
<style>
  .iti { width: 88%; }
</style>
<form type="action" method="post" id="addpartyform" action="{{ url('/modals/modalchecklocation?id='.urlencode((string) $location_id)) }}">
@csrf
<div class="modal fade" id="checklocationmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success " role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-money-check fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Check Location</b></h3>






    <div class="row">

    <div class="col-md-3">

      <label>Location</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
              <div class="input-group">
              <input type="text"   class="form-control " name="" autocomplete="off" value="{{ $location_id !== '' ? fetchlocationcode($location_id) : '' }}" readonly>
              <div class="input-group-append">
                  <span class="input-group-text"><i class="nav-icon fas fa-map-pin" style="color:black"></i></span>
              </div>
      </div>

      </div>


    <div class="col-md-9">

            <label>Remarks</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                    <div class="input-group">
                    <input type="text"   class="form-control remarkschecklocation" name="remarkschecklocation" autocomplete="off" placeholder="Remarks" >
                    <div class="input-group-append">
                        <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                    </div>
            </div>

            </div>



          </div>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="checklocation" name="checklocation" value="checklocation">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
          $(document).ready (function (){

            $('#datechecklocation').datepicker({
              todayBtn: "linked",
              autoclose: true,
              todayHighlight: true,
              format: 'dd/mm/yyyy',

          }).datepicker('setDate', new Date());




          });
  </script>
