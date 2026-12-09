<?php
    #require_once('/var/www/ascholer.org/phpexif/exif.php');

class Image {
    
    const JPG_QUALITY = 85;
    const RESIZE_DIR = '.resizes/';
    
    private $path;
    private $fileName;
    private $fileExt;
    private $fullName;
    private $exifArray;
    private $shootDate;
    
    private $width;
    private $height;
    
    
    /**
     * @param string $path absolute path to image
     */
    public function __construct($path) {
        if(!is_file($path)) {
            dbg($path);
            throw new Exception('Invalid file');
        }
        $path_parts = pathinfo($path);
        $this->path = $path_parts['dirname'] . '/';
        $this->fileName = $path_parts['filename'];
        $this->fileExt = $path_parts['extension'];
        $this->fullName = $this->path . $this->fileName . '.' . $this->fileExt;
        $this->exifArray = @read_exif_data($this->fullName, false);
    
        // echo("========================================================\n");
        // echo var_dump($this->exifArray);
        // echo("========================================================\n");
		
		if(isset($this->exifArray['DateTimeOriginal']))
			$this->shootDate = new DateTime($this->exifArray['DateTimeOriginal']);
		else 
			$this->shootDate = new DateTime('@'.filectime($path));
		//else 
		//	$this->shootDate = 

        //if($this->shootDate->format('Y') == '2010'){
            //$bigPath = '/home/ascholer/public_html/gallery2/' . $this->fullName;
            //exec("/home/ascholer/public_html/utils/ExifTool7.86/exiftool \"-DateTimeOriginal+=1:0:0 0:0:0\" " . $bigPath, $EXIF, $result);
            //die();
            //echo '/home/ascholer/public_html/gallery2/' . $this->fullName;
           
        //}
    //echo $path;
    //    echo var_dump($this->exifArray);
    //    echo "<hr/>";
    //    debug_print_backtrace ();
    //    die("");

    } 
    
    public function __wakeup(){
        //date does not serialize well - recreate it
		if(isset($this->exifArray['DateTimeOriginal']))
			$this->shootDate = new DateTime($this->exifArray['DateTimeOriginal']);
		else 
			$this->shootDate = new DateTime('@'.filectime($this->fullName));
    }
    
    public function getExifArray() {
        return $this->exifArray;
    }
    
    //Converts string fraction like"24/10" to 2.4
    private function toNum($str) {
        $parts = explode("/", $str);
        if( count($parts) == 2)
            return doubleval($parts[0]) / doubleval($parts[1]);
        else 
            return doubleval($parts[0]);
    }

    public function getShotInfo() {
        $ret = "";
        if(isset($this->exifArray['DateTimeOriginal']))
            $ret .= "<span class='infoItem date'>" . $this->shootDate->format('F j, Y') . "</span>";

        if(isset($this->exifArray['DateTimeOriginal']))
            $ret .= "<span class='infoItem time'>" . $this->shootDate->format('g:i A') . "</span>";

        if(isset($this->exifArray['Model']))
            $ret .= "<span class='infoItem camera'>" . $this->exifArray['Model'] . "</span>";

        if(isset($this->exifArray['UndefinedTag:0xA434']) && substr($this->exifArray['UndefinedTag:0xA434'], 0, 2) != "iP")
            $ret .= "<span class='infoItem lens'>" . $this->exifArray['UndefinedTag:0xA434'] . "</span>";

        if(isset($this->exifArray['FocalLength']))
            $ret .= "<span class='infoItem focal'>Shot at " . $this->toNum($this->exifArray['FocalLength']) . "mm</span>";

        if(isset($this->exifArray['ExposureTime']) && isset($this->exifArray['FNumber'])) {
            $ret .= "<span class='infoItem exposure'>" . $this->exifArray['ExposureTime'] . " @f";
            $ret .= $this->toNum($this->exifArray['FNumber']) . "</span>";
        }

        if(isset($this->exifArray['ISOSpeedRatings']))
            $ret .= "<span class='infoItem ISO'>" . $this->exifArray['ISOSpeedRatings'] . " ISO</span>";

        return $ret;
    }
    
    public function getDate() {
        return $this->shootDate;
    }
    
    public function getFullName() {
        return $this->fullName;
    }
    
    public function getName() {
        return $this->fileName . '.' . $this->fileExt;
    }
    
    public function getWidth() {
        return $this->width;
    }
    
    public function getURL($targetWidth = -1, $targetHeight = -1) {
        return URL_BASE. $this->fullName;
    }
    
    public function getScaledSize($targetWidth = -1, $targetHeight = -1, $upScaleAllowed = false) {
        if(!isset($this->width)) {
            list($width, $height) = getimagesize($this->fullName);
            $this->width = $width;
            $this->height = $height;
        }
        
        $width = $this->width;
        $height = $this->height;
        
        //have both dimensions - figure out critical one
        if($targetHeight != -1 && $targetWidth != -1) {
            $targetRatio = $targetWidth / $targetHeight;
            $imgRatio = $width / $height;
            if($imgRatio > $targetRatio)
                $targetHeight = -1;
            else
                $targetWidth = -1;
        }
        
        if($targetHeight == -1) {
            $scaleFactor = $targetWidth / $width;
            $targetHeight = round($height * $scaleFactor);
        } else if($targetWidth == -1) {
            $scaleFactor = $targetHeight / $height;
            $targetWidth = round($width * $scaleFactor);
        }
        if($targetWidth >= $width && !$upScaleAllowed)
            return array('width' => $width, 'height' => $height);
        
        return array('width' => $targetWidth, 'height' => $targetHeight);
    }
    
    public function getResizeURL($targetWidth = -1, $targetHeight = -1) {

        if($targetHeight == -1 && $targetWidth == -1)
            throw new Exception('Invalid image size');
            
        if(!isset($this->width)) {
            list($width, $height) = getimagesize($this->fullName);
            $this->width = $width;
            $this->height = $height;
        }

        $newDimensions = $this->getScaledSize($targetWidth, $targetHeight);
        
        $targetWidth = $newDimensions['width'];
        $targetHeight = $newDimensions['height'];

        if($targetWidth == $this->width) {
            //use original image
            return $this->getName();
        }
        
        $trimPath = str_replace(" ","",$this->path);
		
        $trimPath = str_replace(APP_DIR,"",$trimPath);
		
		//var_dump($this); 
        
        $targetName = URL_BASE . self::RESIZE_DIR . str_replace("/","_",$trimPath) . $this->fileName . '_' . $targetWidth . 'x' . $targetHeight . '.' . $this->fileExt;
		
        $fileName = $_SERVER['DOCUMENT_ROOT'] . $targetName;

        if( !file_exists($fileName) ) {
            //Force timeout to be 5 seconds from now - prevent multiple resizes from hitting the 30sec limit
            set_time_limit(5);
            
            // //imagemagik version
            $command = "convert " . '\'' . $this->fullName . '\'';
            $command .= " -resize '" . $targetWidth . "x" . $targetHeight . "' ";
            if($targetWidth > 500)
                $command .= " -unsharp 1.0x1.0+0.5+0.1 ";
            $command .= $fileName;
            
            $execResult = exec($command);

            //// GD based memory hog
            // $image_p = imagecreatetruecolor($targetWidth, $targetHeight);
            // if(strtolower($this->fileExt) == 'png' ) {
            //    $image = imagecreatefrompng($this->fullName);
            //    imagealphablending($image_p, false);
            //    imagesavealpha($image_p,true);
            //    imagecopyresampled($image_p, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $this->width, $this->height);
            //    imagepng($image_p, $fileName);
            // }
            // else { //assume jpeg
            //    $image = imagecreatefromjpeg($this->fullName);
            //    imagecopyresampled($image_p, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $this->width, $this->height);
            //    imagejpeg($image_p, $fileName, self::JPG_QUALITY);
            // }
            // imagedestroy($image);
            // imagedestroy($image_p);
            

        }
        return $targetName;
    }
    
    /**
     * @param Image $a
     * @param Image $b
     */
    public static function date_comparer($a, $b)
    {
        return $a->getDate()->format('U') - $b->getDate()->format('U');
    }    
}
