{{-- PORT-ERA ADDITION: a form that carries a FormOnce token (App\Support\FormOnce) posts once.
     A second click on Save, or on Next, which clicks Save, used to post the form again and save
     the bill twice. The server refuses the repeat as well; this keeps the second request from
     being sent at all. The buttons are disabled only after the submit event, because a disabled
     submit button is left out of the post and the controllers look for its name. --}}
<script>
$(function () {
  var formSelector = 'form:has(input[name="{{ \App\Support\FormOnce::FIELD }}"])';

  $(document).on('submit', formSelector, function (event) {
    var $form = $(this);
    if (event.isDefaultPrevented()) {
      return;
    }
    if ($form.data('ejSubmitting')) {
      event.preventDefault();
      return false;
    }
    $form.data('ejSubmitting', true);
    setTimeout(function () {
      $form.find('button[type="submit"], input[type="submit"]').prop('disabled', true);
      $('#nextopenentersubdetails').prop('disabled', true);
    }, 0);
  });

  // back to a page the browser kept in memory: the form may be posted again
  $(window).on('pageshow', function (event) {
    if (event.originalEvent && event.originalEvent.persisted) {
      $(formSelector).removeData('ejSubmitting').find('button[type="submit"], input[type="submit"]').prop('disabled', false);
    }
  });
});
</script>
