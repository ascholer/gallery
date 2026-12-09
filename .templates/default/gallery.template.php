<?php

/***
 * Expected defines:
 *  $templateRoot = path to this file
 *  $gallery = Gallery object representing this dir
 */

if (!defined('VALID_ACCCESS')){
    die('Direct access not premitted');
}

?>

<html>
<head>
    <title><?php echo $gallery->getTitle() ?></title>
    <meta name="viewport" content="width=device-width, user-scalable=no, initial-scale = 1.0" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/fancybox/3.5.7/jquery.fancybox.min.css" integrity="sha512-H9jrZiiopUdsLpg94A333EfumgUBpO9MdbxStdeITo+KEIMaNfHNvwyjjDJb+ERPaRS6DpyRlKbvPUasNItRyw==" crossorigin="anonymous" />
   
    <link href="<?php echo $templateRoot ?>gallery.css" rel="stylesheet" type="text/css" />
    <script
        src="https://code.jquery.com/jquery-3.5.1.min.js"
        integrity="sha256-9/aliU8dGd2tb6OSsuzixeV4y/faTqgFtohetphbbj0="
        crossorigin="anonymous">
    </script>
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

                isiPad = navigator.userAgent.match(/iPad/i) != null;
        $(document).ready(
            function () {
                var galleryList = $("ul.galleryList li");
                //hide to minimize flash before layout
                galleryList.css({ 'display': 'inline-block', position: 'absolute' });
                //galleryList.css({ 'display': 'inline-block' });
                checkTransforms();

                $("ul.galleryList").each(function () {
                    layoutGrid($(this), 0, 0, 0);
                });
                
                // var isiPad = navigator.userAgent.match(/iPad/i) != null;
                // var bindstring = 'click';
                // //if(isiPad)
                // //    bindstring = 'touchstart';
                // //make whole li respond to clicks
                // galleryList.find("a").unbind('click');
                // galleryList.bind(bindstring,function () {
                //     if ($(this).find("a").attr('href'))
                //         window.location = $(this).find("a").attr('href');
                // });

            }
        );

        $(window).on('load',function () {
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
        <span id="breadtrail">
        <?php 
		     $breadTrail = $gallery->getBreadtrail();
			 $breadTrailSize = count($breadTrail);
			 for($i =  0; $i < $breadTrailSize; $i++) { 
				 $crumb = $breadTrail[$i]; 
				 $class = "";
				 if($i == $breadTrailSize - 1)
				 	$class = "parent";
				?>
            <a class="<?php echo $class ?>" href="<?php echo $crumb->getURL() ?>"><?php echo $crumb->getTitle() ?> :: </a>
        <?php } // end for ?>
            <span class="curDir"><?php echo $gallery->getTitle() ?></span>
        </span>
    </div>
    <div id="body">
        
<?php if($gallery->hasSubDirs()) { ?>
        <div id="subGalleries">
            <ul class="galleryList">
            <?php foreach($gallery->getSubDirs() as $subDir) { ?>
              <li>
                <div class="folderImg">
                <?php
                    $img = $subDir->getThumb();
                    $newDimensions = $img->getScaledSize(150);
                    $dimensionsString = 'width:' .  $newDimensions['width'] . 'px; height: ' . $newDimensions['height'] . 'px;';
                ?>
                <a href="<?php echo $subDir->getURL()?>"><img src="<?php echo $img->getResizeURL(150) ?>" style="<?php echo $dimensionsString ?>" /></a></div>
                <div class="folderTitle"><?php echo $subDir->getTitle()?></div>
              </li>
            <?php } // end foreach($imgList as $img) ?>
            </ul>
        </div>
<?php } //end if($subDirList) ?>
<?php if($gallery->hasSubDirs() && $gallery->hasImages()) { ?>
        <div class="splitter"></div>
<?php } //end if($subDirList) ?>
<?php if($gallery->hasImages()) { ?>
        <div id="images">
            <ul class="galleryList">
            <?php foreach($gallery->getImages() as $img) { ?>
                <li><div class="folderImg">
                <?php
                    $newDimensions = $img->getScaledSize(150);
                    $dimensionsString = 'width:' .  $newDimensions['width'] . 'px; height: ' . $newDimensions['height'] . 'px;';
                ?>
                <a data-srcset="<?php echo $img->getName(), ' ', $img->getWidth() ?>w, <?php echo $img->getResizeURL(1000), ' ', $img->getScaledSize($targetWidth=1000)['width']?>w" data-fancybox="image" data-caption="<?php echo $img->getShotInfo() ?>" href="<?php echo $img->getName() ?>">
                <img src="<?php echo $img->getResizeURL(150) ?>" style="<?php echo $dimensionsString ?>" />
                </a>
                </div></li>
            <?php } // end foreach($gallery->getImages() as $img) ?>
            </ul>
        </div>
<?php }//end if($imgList) ?>
    </div>    
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/fancybox/3.5.7/jquery.fancybox.min.js" integrity="sha512-uURl+ZXMBrF4AwGaWmEetzrd+J5/8NRkWAvJx5sbPSSuOb0bZLqf+tOzniObO00BjHa/dD7gub9oCGMLPQHtQA==" crossorigin="anonymous"></script>
<script>

    fancy = $('[data-fancybox="image"]').fancybox({
	// Options will go here
        closeExisting: true,
        toolbar: true,
	    smallBtn : true,
        idleTime: 10,
        preventCaptionOverlap: false,
        clickOutside: false,
        clickSlide: "toggleControls",
        transitionEffect: "slide",
          fullscreen: {
                autoStart: true,
            },
        buttons: [
            //"zoom",
            //"share",
            //"slideShow",
            //"fullScreen",
            "download",
            'toggleCaption',
            //"thumbs",
            "close"
        ],
        btnTpl: {
            toggleCaption:
            '<a data-fancybox-toggleCaption class="fancybox-button fancybox-button--toggleCaption" title="Info" href="javascript:;">' +
            '<svg version="1.1" id="Capa_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 23.625 23.625" style="enable-background:new 0 0 23.625 23.625;" xml:space="preserve"> <g> <path style="fill:#ffffff;" d="M11.812,0C5.289,0,0,5.289,0,11.812s5.289,11.813,11.812,11.813s11.813-5.29,11.813-11.813 S18.335,0,11.812,0z M14.271,18.307c-0.608,0.24-1.092,0.422-1.455,0.548c-0.362,0.126-0.783,0.189-1.262,0.189 c-0.736,0-1.309-0.18-1.717-0.539s-0.611-0.814-0.611-1.367c0-0.215,0.015-0.435,0.045-0.659c0.031-0.224,0.08-0.476,0.147-0.759 l0.761-2.688c0.067-0.258,0.125-0.503,0.171-0.731c0.046-0.23,0.068-0.441,0.068-0.633c0-0.342-0.071-0.582-0.212-0.717 c-0.143-0.135-0.412-0.201-0.813-0.201c-0.196,0-0.398,0.029-0.605,0.09c-0.205,0.063-0.383,0.12-0.529,0.176l0.201-0.828 c0.498-0.203,0.975-0.377,1.43-0.521c0.455-0.146,0.885-0.218,1.29-0.218c0.731,0,1.295,0.178,1.692,0.53 c0.395,0.353,0.594,0.812,0.594,1.376c0,0.117-0.014,0.323-0.041,0.617c-0.027,0.295-0.078,0.564-0.152,0.811l-0.757,2.68 c-0.062,0.215-0.117,0.461-0.167,0.736c-0.049,0.275-0.073,0.485-0.073,0.626c0,0.356,0.079,0.599,0.239,0.728 c0.158,0.129,0.435,0.194,0.827,0.194c0.185,0,0.392-0.033,0.626-0.097c0.232-0.064,0.4-0.121,0.506-0.17L14.271,18.307z M14.137,7.429c-0.353,0.328-0.778,0.492-1.275,0.492c-0.496,0-0.924-0.164-1.28-0.492c-0.354-0.328-0.533-0.727-0.533-1.193 c0-0.465,0.18-0.865,0.533-1.196c0.356-0.332,0.784-0.497,1.28-0.497c0.497,0,0.923,0.165,1.275,0.497 c0.353,0.331,0.53,0.731,0.53,1.196C14.667,6.703,14.49,7.101,14.137,7.429z"/> </g> </svg> ' +
            "</a>",
        },
    });

$('body').on('click', '[data-fancybox-toggleCaption]', function() {
    if(!$('.fancybox-caption').hasClass('toggled')) {
        $('.fancybox-caption').addClass('toggled'); 
    } else {
        $('.fancybox-caption').removeClass('toggled');
        fancy.scaleToFit( duration );
    }
});

</script>
</body>
</html>
