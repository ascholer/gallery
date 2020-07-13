<?php
if (!defined('VALID_ACCCESS')){
    die('Direct access not premitted');
}
include_once("image.php");

$monthNums = array('January'=>1, 'February'=>2, 'March'=>3,'April'=>4,
                               'May'=>5, 'June'=>6, 'July'=>7,'August'=>8,
                               'September'=>9, 'October'=>10, 'November'=>11,'December'=>12);


//global $DIR_TIME;
//$DIR_TIME = 0;

class Gallery {
    
    const IMG_EXTS = '/^.*\.(jpg|png|gif)$/i';
    
    private $path;
    private $imgList;
    private $subDirs;
    private $title;
    
    /**
     * @param string $dirPath - absolute path to directory on disk
     */
    public function __construct($dirPath) {

        $path_parts = explode(DIRECTORY_SEPARATOR, $dirPath);
	   
        $this->title = $path_parts[count($path_parts) - 2];  //next to last is this item's title
	   
	   if(count($path_parts) == 1) {
	   
			var_dump($dirPath); echo "<br/>";

			die();
	   }
	   
	   
        if($this->title == 'gallery')   //fix title for root directory
            $this->title = 'Gallery';
			
        $this->path = $dirPath;
		$this->relativePath = str_replace(APP_DIR, "", $this->path);
		
		//var_dump($this);		echo '<br/>';    die();
        
        global $request;
        $options = $request->requestOptions();
        if(isset($options['preCache'])) {
            $imgList = $this->getImages();
            foreach($imgList as $img) {
                $img->getResizeURL(1000);
            }
        }
    }
    
    public function getDate() {
        if(file_exists($this->path . '.date')) {
            $dateString = file_get_contents($this->path . '.date');
        } else {
            $dateString = '@'.filectime($this->path);
        }
        return new DateTime($dateString);
    }
    
    public function hasSubDirs() {
        return count($this->getSubDirs()) > 0;
    }
    
    public function hasImages() {
        return count($this->getImages()) > 0;
    }
    
    public function getPath() {
        return $this->path;
    }
    
    public function getTitle() {
        return $this->title;
    }
    
    public function getURL() {
        return URL_BASE . $this->relativePath;
    }
    
    public function getBreadtrail() {
        $myPath = $this->relativePath;
		
        $breadTrail = array();
		
		if($myPath != "") {
            $breadTrail[] = new Gallery(APP_DIR);//gallery root
			$myPath = substr($myPath, 0, strrpos($myPath, DIRECTORY_SEPARATOR, -2) + 1);  //cut off last (current) directory 
		}
		
        $pos = strpos($myPath, DIRECTORY_SEPARATOR);
        while($pos !== false) {
            $ancestorPath = APP_DIR . substr($myPath, 0, $pos + 1);
            $temp = new Gallery($ancestorPath);
			$breadTrail[] = $temp;
            $pos = strpos($myPath, DIRECTORY_SEPARATOR, $pos + 1);
        }
		
		//var_dump($breadTrail); die();
        
        return $breadTrail;
    }
    
    /**
     * @return Image
     */
    public function getImages() {
        if(isset($this->imgList)) {
            return $this->imgList;
        }
        $this->imgList = array();
        
        //$time_start = microtime(true);
        
        
        global $request;
        $reset = $request->resetGalleryList();
        
        //check for cached directories
        $addToCache = false; //TODO - FIXME
        $found = false;
        
        if($reset == false) {
            $mysqli = @new mysqli("localhost", "ascholer_gal2", "ascholer_gal2", "ascholer_gallery");
            if ($mysqli->connect_error == null) {
                $encPath = $mysqli->real_escape_string($this->path);
                //$result = $mysqli->query("SELECT * FROM imgListCache WHERE path='$encPath'");
                //echo $encPath . "=====";
                $result = $mysqli->query("SELECT * FROM imgListCache WHERE path='$encPath' AND cacheTime > DATE_SUB( NOW(), INTERVAL 1 MONTH)");
                if($result->num_rows > 0) {
                    $row = $result->fetch_assoc();
                    //echo $row['imgList'] . "---";
                    $this->imgList = unserialize($row['imgList']);
                    $found = true;
                    $addToCache = false;
                }   
            }
        }
		
        if(!$found) {
            $myDirectory = opendir($this->path);

            while(false !== ($entryName = readdir($myDirectory))) {
                $path_parts = pathinfo($entryName);
                if(preg_match(self::IMG_EXTS,$entryName))
                    $this->imgList[] = new Image($this->path . $entryName);
            }
            closedir($myDirectory);
        }
        
        usort($this->imgList, 'Image::date_comparer');
		
        

        
        //cache for later
        if($addToCache) {
            $mysqli = @new mysqli("localhost", "ascholer_gal2", "ascholer_gal2", "ascholer_gallery");
            if ($mysqli->connect_error == null) {
                $encPath = $mysqli->real_escape_string($this->path);
                $mysqli->query("DELETE FROM imgListCache WHERE path='$encPath'");
                $encImgs = serialize($this->imgList);
                $result = $mysqli->query("INSERT INTO imgListCache (path, imgList, cacheTime) VALUES ('$encPath', '$encImgs', NOW())");
            }
        }
        
        
	//$time_end = microtime(true);
	//$time = $time_end - $time_start;
	//global $DIR_TIME;
	//$DIR_TIME = $time;
	//echo $DIR_TIME. "<br />";
        
        return $this->imgList;
    }
    
    
    public function getSubDirs() {
       
        if(isset($this->subDirs)) {
            return $this->subDirs;
        }
        $this->subDirs = array();
        
        $myDirectory = opendir($this->path);
        
        $pathStart = $this->path;
		
		
        while(false !== ($entryName = readdir($myDirectory))) {
            $subDirPath = $pathStart . $entryName . '/';
            if(is_dir($subDirPath) && $entryName{0} != '.' && $entryName{0} != '..') {
                $this->subDirs[] = new Gallery($subDirPath);
            }
        }
        closedir($myDirectory);

		//var_dump($this->subDirs);		echo '<br/>';  die();

        usort($this->subDirs, 'Gallery::gal_comparer');
        //usort($this->subDirs, 'Gallery::date_comparer');



        return $this->subDirs;	
    }
    
    
    public function getThumb() {
        //Make list of this dir (if has pictures) and all subdirs
        //pick one at random and get a thumb from it
        $choices = array();
        if($this->hasImages())
            $choices[] = $this;
            
        $choices += $this->getSubDirs();
        
        $pick = $choices[array_rand($choices)];
        
        if(!$pick) {
            global $templateRelative;  //from index.php
            return new Image($templateRelative . 'noImage.png');
        } else if($pick == $this) {
            $imgs = $this->getImages();
            return $imgs[array_rand($imgs)];
        } else {
            return $pick->getThumb();
        }
    }
    
    
    
    private static $monthNums = array('January'=>1, 'February'=>2, 'March'=>3,'April'=>4,
                               'May'=>5, 'June'=>6, 'July'=>7,'August'=>8,
                               'September'=>9, 'October'=>10, 'November'=>11,'December'=>12);
    /**
     * @param Image $a
     * @param Image $b
     */
    public static function gal_comparer($a, $b)
    {
        if(array_key_exists($a->title, self::$monthNums) && array_key_exists($b->title, self::$monthNums)) {
            return self::$monthNums[$b->title] - self::$monthNums[$a->title];
        }
        return strcmp($b->title, $a->title);
    }
    
    /**
     * @param Image $a
     * @param Image $b
     */
    public static function date_comparer($a, $b)
    {
        return $b->getDate()->format('U') - $a->getDate()->format('U');
    }    
    
}
