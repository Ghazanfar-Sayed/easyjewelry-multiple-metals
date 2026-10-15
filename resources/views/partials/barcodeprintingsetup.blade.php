{{-- Port of includes/barcodeprintingsetup.php (Zebra Browser Print) --}}
<script type="text/javascript" src="{{ asset('plugins/BarcodePrinting/BrowserPrint-3.0.216.min.js') }}"></script>
<script type="text/javascript" src="{{ asset('plugins/BarcodePrinting/BrowserPrint-Zebra-1.0.216.min.js') }}"></script>
<script type="text/javascript">
var selected_device;
var devices = [];

// The legacy setup alerted on page load when Zebra Browser Print was not running (a blank
// alert) or could not list printers; the printer dropdown shows that status instead.
function setPrinterStatus(html_select, text)
{
	html_select.innerHTML = '';
	var option = document.createElement("option");
	option.text = text;
	option.value = '';
	option.disabled = true;
	option.selected = true;
	html_select.add(option);
}

function addPrinterOption(html_select, device)
{
	// drop the status line once there is a printer to show
	if (html_select.options.length && html_select.options[0].disabled) {
		html_select.remove(0);
	}
	devices.push(device);
	var option = document.createElement("option");
	option.text = device.name;
	option.value = device.uid;
	html_select.add(option);
}

function setup()
{
	var html_select = document.getElementById("selected_device");
	if (!html_select) {
		return;
	}
	setPrinterStatus(html_select, "Looking for printers...");

	//Get the default device from the application as a first step. Discovery takes longer to complete.
	BrowserPrint.getDefaultDevice("printer", function(device)
			{
				// null = Browser Print is running but has no default printer
				if (device) {
					selected_device = device;
					addPrinterOption(html_select, device);
				}

				//Discover any other devices available to the application
				BrowserPrint.getLocalDevices(function(device_list){
					for(var i = 0; i < device_list.length; i++)
					{
						var other = device_list[i];
						if(!selected_device || other.uid != selected_device.uid)
						{
							addPrinterOption(html_select, other);
						}
					}
					if (!selected_device) {
						if (devices.length) {
							selected_device = devices[0];
						} else {
							setPrinterStatus(html_select, "No printer found in Zebra Browser Print");
						}
					}

				}, function(error){
					console.warn("Zebra Browser Print: could not list printers", error);
					if (!selected_device) {
						setPrinterStatus(html_select, "No printer found in Zebra Browser Print");
					}
				},"printer");

			}, function(error){
				console.warn("Zebra Browser Print not reachable", error);
				setPrinterStatus(html_select, "No printer - is Zebra Browser Print running?");
			})
}
function getConfig(){
	BrowserPrint.getApplicationConfiguration(function(config){
		alert(JSON.stringify(config))
	}, function(error){
		alert(JSON.stringify(new BrowserPrint.ApplicationConfiguration()));
	})
}
function writeToSelectedPrinter(dataToWrite)
{
	if (!selected_device) {
		alert("No printer selected. Is Zebra Browser Print running?");
		return;
	}
	selected_device.send(dataToWrite, undefined, errorCallback);
}

var readCallback = function(readData) {
	if(readData === undefined || readData === null || readData === "")
	{
		alert("No Response from Device");
	}
	else
	{
		alert(readData);
	}
}
var errorCallback = function(errorMessage){
	alert("Error: " + errorMessage);
}

function readFromSelectedPrinter()
{
	selected_device.read(readCallback, errorCallback);
}
function getDeviceCallback(deviceList)
{
	alert("Devices: \n" + JSON.stringify(deviceList, null, 4))
}

function sendImage(imageUrl)
{
	url = window.location.href.substring(0, window.location.href.lastIndexOf("/"));
	url = url + "/" + imageUrl;
	selected_device.convertAndSendFile(url, undefined, errorCallback)
}
function sendFile(fileUrl){
    url = window.location.href.substring(0, window.location.href.lastIndexOf("/"));
    url = url + "/" + fileUrl;
    selected_device.sendFile(url, undefined, errorCallback)
}
function onDeviceSelected(selected)
{
	for(var i = 0; i < devices.length; ++i){
		if(selected.value == devices[i].uid)
		{
			selected_device = devices[i];
			return;
		}
	}
}
window.onload = setup;


function generatezplandprint(){

  var labelzpl = '';
  var tag = 1;
  // a paginated DataTable keeps the other pages' rows out of the DOM, so ask it for every
  // checked row that passes the search (what the unpaginated legacy table showed)
  var checked = ($.fn.dataTable && $.fn.dataTable.isDataTable('#table'))
    ? $('#table').DataTable().$('input:checked', { search: 'applied' })
    : $('#table').find('input:checked');
  var totaltag = checked.length;

  checked.each(function () {

        var tr = $(this).parent().parent();
		var location = "";

		if(tr.find('.itemsubdetaillocation').val() != 0 && tr.find('.itemsubdetaillocation').val() ){
			location = tr.find('.itemsubdetaillocation option:selected').text();

		}else if ( tr.find('.eachitemsubdetaillocation option:selected').text() != "-" && tr.find('.eachitemsubdetaillocation').val() != 0 && tr.find('.eachitemsubdetaillocation').val()){
			location = tr.find('.eachitemsubdetaillocation option:selected').text();

		}

        if (tag % 2 == 1){

              labelzpl+='^XA';

              labelzpl+='^CF0,21^FWN^BY1,2,35^FO109,130^BCN,N,N^FD'+tr.find('.eachbarcode').val()+'^FS^FO130,175^FD'+tr.find('.eachbarcode').val()+'^FS^FWI^FO235,230,1^FD'+tr.find('.eachremarks').val()+'^FS^FO155,230,1^FD'+location+'^FS^FO235,253,1^FD'+tr.find('.eachgweighttag').val()+' g^FS^FO235,275,1^FD'+tr.find('.eachitem_code').val()+'^FS';

              if (tag == totaltag){
                labelzpl+='^XZ';
              }

        }else{

              labelzpl +='^FWN^BY1,2,35^FO609,45^BCN,N,N^FD'+tr.find('.eachbarcode').val()+'^FS^FO630,90^FD'+tr.find('.eachbarcode').val()+'^FS^FWI^FO730,135,1^FD'+tr.find('.eachremarks').val()+'^FS^FO650,135,1^FD'+location+'^FS^FO730,158,1^FD'+tr.find('.eachgweighttag').val()+' g^FS^FO730,180,1^FD'+tr.find('.eachitem_code').val()+'^FS'
              labelzpl+='^XZ';

        }

        tag++;

      });

	  console.log(labelzpl);

      writeToSelectedPrinter(labelzpl);

}
</script>
