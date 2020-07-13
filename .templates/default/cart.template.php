<?php

/***
 * Expected defines:
 *  $templateRoot = path to this file
 *  $gallery = Gallery object representing this dir
 */

if (!defined('VALID_ACCCESS')){
    die('Direct access not premitted');
}

session_start();

require_once(APP_DIR . "sflyutils.php");


$cartText = $_COOKIE['cartImages'];
$cartText = substr($cartText, 1,strlen($cartText) - 2);
$cartText = str_replace("\\\"","",$cartText);
$cartImageNames = split(",",$cartText);

$cartImages = array();
foreach($cartImageNames as $imgName) {
    if(trim($imgName) != "") {
	$img = new Image($imgName);
        $cartImages[] = $img;
    }
}


if( isset($_REQUEST['oflyUserAuthToken']) && isset($_REQUEST['oflyUserid']))  {	
	$userAuth = $_REQUEST['oflyUserAuthToken'];
	$userID = $_REQUEST['oflyUserid'];
	SFly::storeAuthorization($userAuth, $userID);
}

if( isset($_REQUEST['order']))  {
	$result = SFly::orderPictures($cartImages);
	if($result !== "") {
	    SFly::setCurrentAlbum($result);
	    setcookie('cartImages','',30,'/gallery2');
	    $cartImages = array();
	}
}

?>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.1//EN" "http://www.w3.org/TR/xhtml11/DTD/xhtml11.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
    <title>Cart</title>
    <meta name="viewport" content="width=device-width, user-scalable=no, initial-scale = 1.0, maximum-scale = 1.0, minimum-scale = 1.0" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black" />
    <link href="<?php echo $templateRoot ?>cart.css" rel="stylesheet" type="text/css" />
    <!-- <script src="gallery_files/jquery-1.6.2-vsdoc.js" type="text/javascript"></script> -->
    <!-- <script type="text/javascript" src="http://code.jquery.com/jquery-latest.js"></script> -->
    <script type="text/javascript" src="http://code.jquery.com/jquery.min.js"></script> 
    <script type="text/javascript" src="<?php echo $templateRoot ?>json2.js"></script>
    <script type="text/javascript" src="<?php echo $templateRoot ?>jq-cookie.js"></script>
    <script type="text/javascript">
        //create a div to test css transition support
        checkTransforms = function () {
            jQuery.support.cssTransitionsSupported = false;
            var div = document.createElement('div');
            div.setAttribute('style', 'transform: translate(3em,0); -moz-transform: translate(3em,0); -moz-transition: all 200ms linear; -webkit-transform: translate(3em,0);');
            if (div.style.MozTransform)
                jQuery.support.transitionPrefix = '-moz-';
            else if (div.style.webkitTransform)
                jQuery.support.transitionPrefix = '-webkit-';
            
            //Disable generic transform attribute until better supported - ie gives false positive
            //else if (div.style.transform)
            //    jQuery.support.transitionPrefix = '';
            //jQuery.support.cssTransitionsSupported = !!(div.style.transform || div.style.webkitTransform || div.style.MozTransform);
            //jQuery.support.cssTransitionsSupported = !!(div.style.webkitTransform || (div.style.MozTransform && div.style.MozTransition));
            jQuery.support.cssTransitionsSupported = isiPad;
            delete div;
            //console.log(jQuery.support.cssTransitionsSupported);
            //console.log(jQuery.support.transitionPrefix);
        };

        layoutGrid = function (obj, delayAmt, duration, extraBottomMargin) {
            var layoutInfo = {};
            layoutInfo.curX = 0;
            layoutInfo.curY = 0;
            var itemList = obj.find("li");
            layoutInfo.numThumbs = itemList.length;
            layoutInfo.cellWidth = itemList.first().outerWidth(true);
            layoutInfo.areaWidth = $('body').width();
            layoutInfo.cols = Math.floor(layoutInfo.areaWidth / layoutInfo.cellWidth);
            layoutInfo.cols = Math.min(layoutInfo.cols, layoutInfo.numThumbs);
            layoutInfo.cols = Math.min(layoutInfo.cols, 10);
            obj.css({ 'width': layoutInfo.cols * layoutInfo.cellWidth }).css('overflow', 'visible');
            layoutInfo.startX = 0;
            if (obj.width < layoutInfo.areaWidth)
                layoutInfo.startX = (layoutInfo.startX - obj.width) / 2;
            layoutInfo.curHeights = new Array(layoutInfo.cols);
            
            for (var i = layoutInfo.cols - 1; i >= 0; --i) layoutInfo.curHeights[i] = 0;

            itemList.each(function () {
                var colNum = 0;
                var minHeight = layoutInfo.curHeights[0];
                for (var i = 0; i < layoutInfo.cols; i++) {
                    if (layoutInfo.curHeights[i] < minHeight) {
                        minHeight = layoutInfo.curHeights[i];
                        colNum = i;
                    }
                }

                var leftOffset = layoutInfo.startX + layoutInfo.cellWidth * colNum;
                var topOffset = layoutInfo.curHeights[colNum];
                if (jQuery.support.cssTransitionsSupported) {
                    var transitionPrefix = jQuery.support.transitionPrefix;
                    var o = {};
                    o[transitionPrefix + 'transition'] = transitionPrefix + 'transform ' + duration + 'ms linear';
                    o[transitionPrefix + 'transform'] = 'translate(' + leftOffset + 'px, ' + topOffset + 'px)';
                    var that = this;
                    setTimeout(function () {
                        $(that).css(o);
                    }, delayAmt);
                } else {
                    //if(delayAmt > 0) {
                        $(this).stop(true)
                           .delay(delayAmt)
                           .animate({ top: topOffset, left: leftOffset }, { 'duration': duration });
                    //} else {
                    //    $(this).stop(true)
                    //       .animate({ top: topOffset, left: leftOffset }, { 'duration': duration });
                    //}
                }

                var cellHeight = $(this).outerHeight(true);
                layoutInfo.curHeights[colNum] += cellHeight + extraBottomMargin;
            });

            var colNum = 0;
            var maxHeight = layoutInfo.curHeights[0];
            for (var i = 0; i < layoutInfo.cols; i++) {
                if (layoutInfo.curHeights[i] > maxHeight) {
                    maxHeight = layoutInfo.curHeights[i];
                    colNum = i;
                }
            }
            obj.css({ 'height': layoutInfo.curHeights[colNum] });
        };
    
        function removePic(idName, imgName) {
            var id = 'li#'+idName;
            $(id).remove();
            $("ul.galleryList").each(function () {
                    layoutGrid($(this), 0, 0, 0);
                });
            imgList.splice(imgList.indexOf(imgName), 1);
             
            var stringcook = JSON.stringify(imgList);
            $.cookie('cartImages', stringcook, { expires: 30, path: '/'});
        }

                isiPad = navigator.userAgent.match(/iPad/i) != null;
        $(document).ready(
            function () {
                
                var ck = $.cookie('cartImages');
                if(ck === null)
                    imgList = []; 
                else
                    imgList = JSON.parse(ck);
                
                var galleryList = $("ul.galleryList li");
                //hide to minimize flash before layout
                galleryList.css({ 'display': 'inline-block', position: 'absolute' });
                //galleryList.css({ 'display': 'inline-block' });
                checkTransforms();

                $("ul.galleryList").each(function () {
                    layoutGrid($(this), 0, 0, 0);
                });
                
                var isiPad = navigator.userAgent.match(/iPad/i) != null;
                var bindstring = 'click';
                //if(isiPad)
                //    bindstring = 'touchstart';
                //make whole li respond to clicks
                galleryList.find("a").unbind('click');
                galleryList.bind(bindstring,function () {
                    if ($(this).find("a").attr('href'))
                        window.location = $(this).find("a").attr('href');
                });

            }
        );

        $(window).load(function () {
            //once all the images are ready make sure we redo layout
            /*
            $("ul.galleryList li").css({ 'display': 'inline-block' });
            $("ul.galleryList").each(function () {
                layoutGrid($(this), 0, 0, 0);
            });
            */
        });

        $(window).resize(function () {
            $("ul.galleryList").each(function () {
                layoutGrid($(this), 500, 500, 0);
            });
        });

</script> 
</head>
<body>
<div id="content">
    <div id="header">
        <span id="breadtrail" class="curDir">
            <a href="http://www.ascholer.org/gallery2/">Back to the gallery</a>
        </span>
    </div>
    <div id="body">
        <div id="images">
            <ul class="galleryList">
        
            <?php
            $inum = 0;
            foreach($cartImages as $img) {
            ?>
                <li id="img<?php echo $inum ?>"><div class="folderImg">
                <?php
                    $newDimensions = $img->getScaledSize(150);
                    $dimensionsString = 'width:' .  $newDimensions['width'] . 'px; height: ' . $newDimensions['height'] . 'px;';
                ?>
                <img src="<?php echo $img->getResizeURL(150) ?>" style="<?php echo $dimensionsString ?>" />
                </div>
                <div class="removePic" onclick="removePic('img<?php echo $inum ?>', '<?php echo $img->getFullName() ?>' );">x</div></li>
            <?php
                $inum++;    
            } // end foreach($gallery->getImages() as $img) ?>
            </ul>
        </div>
        <div id="sFlyLinks">
 <?php       
if( !SFly::isAuthorized() ) {
	echo '<a href="' . SFly::getAuthLink() . '" class="sfly">Log in to Shutterfly</a><br />';
} else {
	if( count($cartImages) > 0 )
		echo "<a href='{$_SERVER['PHP_SELF']}?order=true' class='sfly'>Upload these pictures to Shutterfly</a><br />";	
	echo '<a href="' . SFly::getAlbumLink(SFly::getCurrentAlbum()) . '" target="_blank" class="sfly">See your uploaded pictures at Shutterfly</a><br />';
}
?>      </div>
    </div>    
</div>
</body>
</html>
