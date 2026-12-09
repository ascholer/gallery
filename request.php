<?php
if (!defined('VALID_ACCCESS')){
    die('Direct access not premitted');
}
include_once("debug.php");

class Request {
    
    private $requestDir;
    private $resetDir;
    private $requestPic;
    private $requestOpts;
    
    public function __construct() {
        //print_r($_GET);
        if(isset($_REQUEST['dir'])) {
            $path = $_REQUEST['dir'];
			$path = preg_replace("/\/gallery\/?/", "", $path);
			$path_parts = pathinfo($path);

			$this->requestDir = APP_DIR;
			
		
			if(isset($path_parts['dirname']) && $path_parts['dirname'] != '.')
				$this->requestDir .= $path_parts['dirname'] . '/';
			
			if(isset($path_parts['basename']) && $path_parts['basename'] != '')
				$this->requestDir .= $path_parts['basename'] . '/';
				
		}
        else
            $this->requestDir = APP_DIR . "";
		
		
	  
	  
        if(isset($_REQUEST['reset'])) {
            $this->resetDir = true;
        }
        else
            $this->resetDir = false;

        if(isset($_REQUEST['showPic']))	  
		$this->requestPic = $_REQUEST['showPic'];
        
	   $this->requestOpts = $_REQUEST;
        //echo "QS: ", $_SERVER['QUERY_STRING'], '<br/>';
		
		//var_dump ($this); echo  '<br/>'; die();
		
    }
    
    public function requestOptions() {
        return $this->requestOpts;
    }
    
    public function requestDir() {
        return $this->requestDir;
    }
    
    public function resetGalleryList() {
        return $this->resetDir;
    }
    
    public function requestPic() {
        return $this->requestPic;
    }
    
    public function isSinglePic() {
        return isset($this->requestPic);
    }
    
    public function requestObjsValid () {
        if(!is_dir($this->requestDir))
            return false;
        return true;
    }
}
