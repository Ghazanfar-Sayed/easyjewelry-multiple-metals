{{-- Port of modals/modalgeneratepassword.php (POST handler: Modals\ModalgeneratepasswordController) --}}
<form type="action" method="post" action="{{ url('/modals/modalgeneratepassword') }}">
@csrf
<div class="modal fade" id="generatepasswordmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-lock fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Generate Password</b></h3>

           <label>Password</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <input type="text" class="form-control" name="password" id="password" readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-lock" style="color:black"></i></span>
                  </div>
          </div>

          <input type="text" class="form-control" id="useridforpassword"  name="useridforpassword" value="" style="display:none;">

          <button type="button" class="btn btn-warning" id="generatepassword" data-size="{{ max(12, \App\Support\PasswordPolicy::setting('password_min_length')) }}" data-character-set="a-z,A-Z,0-9,#" style="float:right" >Generate Passowrd</button>

          <br>

          <label ><font color="red"> Note: </font> Copy the password and keep it safe !</label>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id= "savegeneratedpassword" name="savegeneratedpassword" value="savegeneratedpassword" disabled>Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>

  <script>
      $(document).ready(function() {

function randString(){
  var dataSet = $('#generatepassword').attr('data-character-set').split(',');
  var possible = '';
  if($.inArray('a-z', dataSet) >= 0){
    possible += 'abcdefghijklmnopqrstuvwxyz';
  }
  if($.inArray('A-Z', dataSet) >= 0){
    possible += 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
  }
  if($.inArray('0-9', dataSet) >= 0){
    possible += '0123456789';
  }
  if($.inArray('#', dataSet) >= 0){
    possible += '![]{}()%&*$#^<>~@|';
  }
  // FTA plan F18: one of each kind, so the password policy accepts it
  var text = '';
  do {
    text = '';
    for(var i=0; i < $('#generatepassword').attr('data-size'); i++) {
      text += possible.charAt(Math.floor(Math.random() * possible.length));
    }
  } while (!(/[a-z]/.test(text) && /[A-Z]/.test(text) && /[0-9]/.test(text) && /[^A-Za-z0-9]/.test(text)));

  return text;

}

$('#generatepassword').on('click', function() {
  var password = randString();
  $('#password').val(password);
  $('#savegeneratedpassword').attr("disabled",false);
});


});
  </script>
