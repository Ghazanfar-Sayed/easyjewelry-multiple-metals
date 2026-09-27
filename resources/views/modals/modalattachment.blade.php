{{-- Port of modals/modalattachment.php (upload handler: AttachmentController::upload, route POST /modals/modalattachment) --}}
<form type="action" method="post" enctype="multipart/form-data" action="{{ url('/modals/modalattachment') }}">
@csrf
<div class="modal fade" id="attachmentmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-paperclip fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">
      <h3 style="text-align:center"><b>Attachment(s)</b></h3>

    <div class="row">

                <div class="col-md-6">
                            <label>Download <i class="fas fa-chevron-circle-right"></i> </label><br>
                  <div class="filepaths"></div>
                </div>

                <div class="col-sm-6">
                                  <label>Upload <i class="fas fa-chevron-circle-right"></i> </label>
                                  <br><p><input name="file[]" multiple="multiple" type="file"/></p><br>
                </div>


                <input name="attachmentitemid" id="attachmentitemid" value="" style="display:none"/>
                <input name="attachmenttype" id="attachmenttype" value="" style="display:none"/>

      </div>
      </div>
      <div class="modal-footer">

      <button type="submit" name="btnuploadattachment" class="btn btn-warning">Upload</button>

      </div>
    </div>
  </div>
  </div>
  </form>

<script>

function deleteattachment(element){

        var filepath = $(element).attr("file-path");
        var attachmenttype = $(element).attr("attachmenttype");
        var parenta = $(element).parent();


        if(confirm('Are you sure you want to delete this attachment ?')){

                $.ajax({
                url: '{{ url('/ajax/ajaxdeleteattachment') }}',
                type: 'post',
                data: {path: filepath, type: attachmenttype},
                success: function(response){
                  location.reload();


                }
                });

        }
}
</script>
