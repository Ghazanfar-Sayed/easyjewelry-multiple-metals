{{-- Port of includes/barcodeprintingsetup.php (Zebra Browser Print) --}}
<script type="text/javascript" src="{{ asset('plugins/BarcodePrinting/BrowserPrint-3.0.216.min.js') }}"></script>
<script type="text/javascript" src="{{ asset('plugins/BarcodePrinting/BrowserPrint-Zebra-1.0.216.min.js') }}"></script>
<script type="text/javascript">
var selected_device;
var devices = [];
function setup()
{
	//Get the default device from the application as a first step. Discovery takes longer to complete.
	BrowserPrint.getDefaultDevice("printer", function(device)
			{
				//Add device to list of devices and to html select element
				selected_device = device;
				devices.push(device);
				var html_select = document.getElementById("selected_device");
				var option = document.createElement("option");
				option.text = device.name;
				html_select.add(option);

				//Discover any other devices available to the application
				BrowserPrint.getLocalDevices(function(device_list){
					for(var i = 0; i < device_list.length; i++)
					{
						//Add device to list of devices and to html select element
						var device = device_list[i];
						if(!selected_device || device.uid != selected_device.uid)
						{
							devices.push(device);
							var option = document.createElement("option");
							option.text = device.name;
							option.value = device.uid;
							html_select.add(option);
						}
					}

				}, function(){alert("Error getting local devices")},"printer");

			}, function(error){
				alert(error);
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
  var totaltag = $('#table').find('input:checked').length;

  $('#table').find('input:checked').each(function () {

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
