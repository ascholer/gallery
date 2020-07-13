<?php


define('VALID_ACCCESS', TRUE);

include_once("debug.php");

include_once("request.php");

include_once("image.php");

include_once("gallery.php");



define('APP_DIR', $_SERVER['DOCUMENT_ROOT'] . '/gallery/');

define('URL_BASE', '/gallery/');



#echo phpinfo();



#buffer all output

if(class_exists('Memcache')){
  echo "yes";
  exit();
} 

ob_start();



$request = new Request();


$templateRoot = URL_BASE . '.templates/default/';

$templateRelative = '.templates/default/';

set_time_limit(5);




if(!$request->requestObjsValid() || strpos($request->requestDir(), '.templates/') === 0 ) {
    include("404.html");  #go to die
    die();
}



$gallery = new Gallery($request->requestDir());

if(!$request->isSinglePic()) {
	
    include(".templates/default/gallery.template.php");

} else {

    $singleImage = new Image($request->requestDir() . $request->requestPic());
    
    include(".templates/default/single.template.php");

}



#send page

ob_end_flush();

 