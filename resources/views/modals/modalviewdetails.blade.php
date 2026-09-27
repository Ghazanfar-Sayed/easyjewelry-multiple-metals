{{-- Port of modals/modalviewdetails.php (POST handler: Modals\ModalviewdetailsController) --}}
<form type="action" method="post" action="{{ url('/modals/modalviewdetails') }}">
@csrf
<div class="modal fade" id="viewdetailsmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-folder fa-3x" style="color:white"></i>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b></b></h3>

        <label>Item</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group" style="flex:1">

                  <input  class="form-control itemviewdetails" data-width="100%" name="itemviewdetails" id="itemviewdetails" autocomplete="off"   required readonly>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-gem" style="color:black"></i></span>
                  </div>
          </div>

          <br>

          <label for="categoryviewdetails">Category</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <select id="categoryviewdetails" name="categoryviewdetails" class="form-control">
            <option value="" disabled selected>Select Category</option>
                <option value="1">Set</option>
                <option value="2">Necklace</option>
                <option value="4">Bangle</option>
                <option value="5">Pendant</option>
                <option value="6">Earring</option>
                <option value="7">Chain</option>
                <option value="8">Ring</option>
                <option value="9">Bracelet</option>

            </select>

            <br>

            <br>



            <div id="custom-fields" class="row">




            </div>

            <br>




            <ul id="field-values-list"></ul>







</div>
<div class="modal-footer">

      <button type="submit"  class="btn btn-success btn-flat" id="savedetails" name="savedetails" value="savedetails">Save</button>


      </div>


      </div>

  </div>
  </div>
  </form>


  <script>
      $(document).ready (function (){




        $('#categoryviewdetails').on('change', function() {
        let category = $(this).val();
        let barcode = $("#itemviewdetails").val();

        // Make an AJAX request to get the fields for the selected category
        $.ajax({
            url: '{{ url('/ajax/ajaxgetfields') }}', // PHP file to fetch fields
            type: 'GET',
            data: {category: category, barcode: barcode},
            dataType: 'json',
            success: function(response) {
                $('#custom-fields').html(''); // Clear existing fields
                $('#field-values-list').html(''); // Clear existing fields


                // Loop through the fields and create input elements
                $.each(response.fields, function(index, field) {
                    let inputValue = field.value !== null ? field.value : ''; // If there's a value, use it

                    $('#custom-fields').append(`
                            <div class="col-md-6" >
                            <label>${field.name}</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                            <input type="text" class="form-control" name="viewdetails_${field.id}" value="${inputValue}" data-field-name="${field.name}">
                            </div>
                    `);

                    if(inputValue) {
                        $('#field-values-list').append(`
                            <li data-field-name="${field.name}"><b>${field.name}</b>: ${inputValue}</li>
                        `);
                    }

                    $('#custom-fields input').on('input', function() {
                    let fieldName = $(this).data('field-name');
                    let fieldValue = $(this).val();

                    // Check if the list item already exists
                    let listItem = $(`#field-values-list li[data-field-name='${fieldName}']`);

                    if (fieldValue) {
                        if (listItem.length > 0) {
                            // Update the existing list item
                            listItem.html(`<b>${fieldName}</b>: ${fieldValue}`);
                        } else {
                            // Add a new list item if it doesn't exist
                            $('#field-values-list').append(`
                                <li data-field-name="${fieldName}"><b>${fieldName}</b>: ${fieldValue}</li>
                            `);
                        }
                    } else {
                        // If the field is empty, remove the corresponding list item
                        if (listItem.length > 0) {
                            listItem.remove();
                        }
                    }

                });


                });
            }
        });
    });



       });
  </script>
