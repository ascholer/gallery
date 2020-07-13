<?php

define('VALID_ACCCESS', TRUE);

include_once("debug.php");
include_once("request.php");
include_once("image.php");
include_once("gallery.php");

define('APP_DIR', $_SERVER['DOCUMENT_ROOT'] . '/gallery2/');
define('URL_BASE', '/gallery2/');


ob_start();
$request = new Request();
$templateRoot = URL_BASE . '.templates/default/';
$templateRelative = '.templates/default/';

include(".templates/default/cart.template.php");

ob_end_flush();