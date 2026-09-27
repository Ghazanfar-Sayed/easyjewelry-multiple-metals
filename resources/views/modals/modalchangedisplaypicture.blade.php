{{-- Port of modals/modalchangedisplaypicture.php (POST handler: Modals\ModalchangedisplaypictureController) --}}
<form type="action" method="post" enctype="multipart/form-data" action="{{ url('/modals/modalchangedisplaypicture') }}">
@csrf
<div class="modal fade" id="changedisplaypicturemodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-portrait fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Display Picture</b></h3>

                        <div class="form-group">
                            <label for="exampleInputFile">Display Picture</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <div class="input-group">
                            <div class="custom-file">
                                <input type="file" class="custom-file-input displaypicture" name="displaypicture">
                                <label class="custom-file-label" >Choose file (.jpeg)</label>
                            </div>
                            </div>
                            <div style="text-align:center;color:red" class="labelfordisplaypictureinput">
                            No File Chosen.
                          </div>
                        </div>


      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="savedisplaypicure" name="savedisplaypicure" value="savedisplaypicure">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
  <script>
$(document).ready (function (){
  $("#savedisplaypicure").attr("disabled",true);

    $('.displaypicture').on('change', function() {

                var filename = $(this).val();
                var extension = filename.substr(filename.lastIndexOf('.'));



                if ($(this).val != "" && extension == ".jpeg"){
                $(".labelfordisplaypictureinput").css("color","green");
                $(".labelfordisplaypictureinput" ).text("File Chosen.");
                $("#savedisplaypicure").attr("disabled",false);
                }else if ($(this).val != "" && extension != ".jpeg"){
                $(".labelfordisplaypictureinput").css("color","red");
                $(".labelfordisplaypictureinput").text("Wrong File Extension.");
                $(this).val("");
                $("#savedisplaypicure").attr("disabled",true);
                }
     });

});
</script>
