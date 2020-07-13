<?php

/***
 * Expected defines:
 *  $templateRoot = path to this file
 *  $singleImage = image to show
 *  $request
 *  
 */

if (!defined('VALID_ACCCESS')){
    die('Direct access not premitted');
}

if($_REQUEST['test']) {
    include('single.template2.php');
} else {
?>
<html>
<head>
    <title><?php echo $gallery->getTitle() ?></title>
    <meta name="viewport" content="width=device-width, user-scalable=no, initial-scale = 1.0, maximum-scale = 1.0, minimum-scale = 1.0" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black" />
    <link href="<?php echo $templateRoot ?>gallery.css" rel="stylesheet" type="text/css" />
    <link href="<?php echo $templateRoot ?>single.css" rel="stylesheet" type="text/css" />
	<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
    <script type="text/javascript">
    
        MyDebug = {};
        MyDebug.log = function(value) {
            if (window.console != undefined) {
                console.log(value);
            }
        }

    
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
            jQuery.support.cssTransitionsSupported = !!(div.style.webkitTransform || (div.style.MozTransform && div.style.MozTransition));
            
            delete div;
            //console.log(jQuery.support.cssTransitionsSupported);
            //console.log(jQuery.support.transitionPrefix);
        };

        function getImgSize(imgSrc) {
            var dimensions = {};
            if (imgSrc.naturalWidth) {
                dimensions['width'] = imgSrc.naturalWidth;
                dimensions['height'] = imgSrc.naturalHeight;
            } else {
                //var newImg = new Image();
                //newImg.src = imgSrc;
                dimensions['height'] = imgSrc.height;
                //imgSrc.naturalHeight = dimensions['height'];
                dimensions['width'] = imgSrc.width;
                //imgSrc.naturalWidth = dimensions['width'];
            }
            
            return dimensions;
        }

        //Direction = how far ahead/behind to make it: -1 is one frame to left
        function addSingleFrame(frameNumMod) {
        //return;
            var newFrameNum = curFrame + frameNumMod;
            //if (nextFrameNum > highestFrame && nextFrameNum < galImageList.length) {
            if (newFrameNum < galImageList.length && newFrameNum >= 0) {
                var nextFrame = $('<div/>', { 'class': "singleFrame",
                    'id': "image" + newFrameNum
                });
                var nextImg = $('<img/>', { 'src': '' });
                setTimeout(function() {
                   nextImg.attr("src", galImageList[newFrameNum]); 
                },1);
                nextImg.css({'width': galDimensionList[newFrameNum][0], 'height': galDimensionList[newFrameNum][1] });
                nextFrame.append(nextImg);
                nextFrame.data('frameNum', newFrameNum);
                if(frameNumMod > 0) {
                    $("#frames").append(nextFrame);
                }
                else{
                    $("#frames").prepend(nextFrame);
                    currentOffset++;
                }
                nextFrame.resizeFrame();
                nextFrame.bindFrameEvents();
                nextFrame.placeFrame();
            }
        }


        (function ($) {
            $.fn.bindFrameEvents = function () {
                return this.each(function () {
                    $this = $(this);
                       
                    if(isiPad) {
                        $this.bind('touchstart',function(e) {
                            var touch = e.originalEvent.touches[0]
                            startX = touch.pageX;
                            mouseDown = true;
                            eventDone = false;
                            e.originalEvent.preventDefault();
                        });
                        $this.bind('touchmove',moveHandler);
                        $this.bind('touchend',function(e) {
                            mouseDown = false;
                            e.originalEvent.preventDefault();
                        });
                    } else {
                        $this.bind('click', function () {
                            goNext($(this),true);
                        });
                    }
            

                });

            };
        })(jQuery);
        

        (function ($) {
            $.fn.placeFrame = function (type) {
                var $body = $('#body');
                var bodyWidth = $body.width();

                return this.each(function () {
                    var $this = $(this);
                        $this.css({ 'margin-left': (bodyWidth - $this.outerWidth()) / 2 });
                        $this.css({ 'margin-right': (bodyWidth - $this.outerWidth()) / 2 });
                    if (jQuery.support.cssTransitionsSupported) {
                        $this.css({ 'margin-left': (bodyWidth - $this.outerWidth()) / 2 });
                        $this.css({ 'margin-right': (bodyWidth - $this.outerWidth()) / 2 });
                        
                        var transitionPrefix = jQuery.support.transitionPrefix;
                        var o = {};
                        o[transitionPrefix + 'transition-delay'] = '0ms';
                        o[transitionPrefix + 'backface-visibility'] = 'hidden';
                        o[transitionPrefix + 'transition'] = transitionPrefix + 'transform  ' + placeDelay + 'ms linear';
                        o[transitionPrefix + 'transform'] = 'translate(' + (bodyWidth  * -currentOffset) + 'px, ' + 0 + 'px)';
                        $this.css(o);
                    } else {
                        $this.stop().css({'left': (bodyWidth  * -currentOffset)});
                    }
                });

            };
        })(jQuery);


        (function ($) {
            $.fn.resizeFrame= function (type) {
                    var parentWidth = $('#body').width();
                    var parentHeight = $('#body').height();
                    var winWidth = $(window).width();
                    var winHeight = $(window).height();
                    //parent element height not reliable, calculate from window - header
                    parentHeight = winHeight - $('#header').outerHeight();
                    var parentRatio = (parentWidth - widthPad) / (parentHeight - heightPad);

                return this.each(function () {
                    var $this = $(this);

                    //base on first (only!) image size
                    var imgDimensions = getImgSize($this.find('img')[0]);
                    if (parentWidth - widthPad < imgDimensions['width'] || parentHeight - heightPad < imgDimensions['height']) {
                        var imgRatio = imgDimensions['width'] / imgDimensions['height'];
                        var newWidth = imgDimensions['width'];
                        if (parentRatio > imgRatio) {
                            newWidth = (parentHeight - heightPad) * imgRatio;
                        } else {
                            newWidth = parentWidth - widthPad;
                        }
                        newHeight = newWidth / imgRatio;
                        $($this).css({ 'width': newWidth + 4 });
                        $($this).find('img').css({ 'width': newWidth,
                            'height': newHeight
                        });
                    } else {
                        $($this).css({ 'width': imgDimensions['width'] + 4 });
                        $($this).find('img').css({ 'width': imgDimensions['width'],
                            'height': imgDimensions['height']
                        });
                    }
                });

            };
        })(jQuery);

        function updatehitBoxes() {
            if(curFrame == galImageList.length - 1)
                $('#nextDisplay').fadeOut(200);
            if(curFrame == 0)
                $('#prevDisplay').fadeOut(200);
            
        }

        function goNext(obj, forward) {
            var winWidth = $(window).width();
            var $body = $('#body');
            var bodyWidth = $body.width();
            var frameThing = $("#frames");
            var nextFrame = forward ? curFrame + 1 : curFrame - 1;
            updatehitBoxes();
            
            if(forward) {
                if(nextFrame > galImageList.length - 1)
                    return;
                if(nextFrame < galImageList.length - 1) {
                    addSingleFrame(2);
                }
                if($('.singleFrame').size() > 3 || ($('.singleFrame').size() == 3 && nextFrame == galImageList.length - 1)) {
                    $('.singleFrame').first().remove();
                    currentOffset--;
                    $('.singleFrame').placeFrame();
                }
                currentOffset++;
            } else {
                if(nextFrame < 0)
                    return;
                if(nextFrame > 0) {
                    addSingleFrame(-2);
                }
                if($('.singleFrame').size() > 3 || ($('.singleFrame').size() == 3 && nextFrame == 0)) {
                    $('.singleFrame').last().remove();
                }
                
                $('.singleFrame').placeFrame();
                currentOffset--;
            }
            
            curFrame = nextFrame;
            updatehitBoxes();
            
            if (jQuery.support.cssTransitionsSupported) {
                var transitionPrefix = jQuery.support.transitionPrefix;
                var o = {};
                o[transitionPrefix + 'transition-delay'] = '0ms';
                o[transitionPrefix + 'backface-visibility'] = 'hidden';
                o[transitionPrefix + 'transition'] = transitionPrefix + 'transform  ' + 500 + 'ms';
                o[transitionPrefix + 'transform'] = 'translate(' + (bodyWidth  * -currentOffset) + 'px, ' + 0 + 'px)';
                setTimeout(function () {
                    //need to delay slightly to give previous placeFrame chance to take effect
                    $('.singleFrame').css(o);
                }, 1);
                
            } else {
                if (simpleSwitch) {
                    var allFrames = $('.singleFrame');
                    $('.singleFrame').fadeOut(300, function () {
                        $('#frames').animate({ 'left': '-' + (bodyWidth) }, 0, 'linear', function () {
                            allFrames.fadeIn(300);
                        });
                    }); 
                }
                else {
                    var mod = forward ? 1 : -1;
                    $('.singleFrame').animate({ 'left': '-=' + (mod * bodyWidth)}, 500);
                }
            }
            
        }

        $(window).resize(function () {
        //$('body').bind('orientationchange', function () {
            var winWidth = $(window).width();
            var winHeight = $(window).height();
            var headerSize = $('#header').outerHeight();
            $('#body, #nextHit, #nextDisplay, #prevHit, #prevDisplay').height(winHeight - headerSize);
            if (jQuery.support.cssTransitionsSupported) {
                //need to temporarily set visibility...
                var transitionPrefix = jQuery.support.transitionPrefix;
                var o = {};
                o[transitionPrefix + 'backface-visibility'] = 'visible';
                $('.singleFrame').css(o);
                $('.singleFrame').resizeFrame().placeFrame();
            } else {
                $('.singleFrame').resizeFrame().placeFrame();
            }
        });

        mouseDown = false;
        eventDone = false;
        startX = 0;
        startY = 0;
        lastX = 0;
        lastY = 0;
        function moveHandler(e) {
            e.originalEvent.preventDefault();
            if(mouseDown && !eventDone) {
                var touch = e.originalEvent.touches[0];
                var moveAmt = startX - touch.pageX;
                
                var distance = Math.abs(moveAmt);
                if( distance > 200 ) {
                    if(moveAmt > 0)
                        goNext($(this),true);
                    else
                        goNext($(this),false);
                    eventDone = true;
                } else {
                    var transitionPrefix = jQuery.support.transitionPrefix;
                    var bodyWidth = $('body').width();
                    var o = {};
                    o[transitionPrefix + 'transition-delay'] = '0ms';
                    o[transitionPrefix + 'backface-visibility'] = 'hidden';
                    o[transitionPrefix + 'transition'] = transitionPrefix + 'transform  ' + 0 + 'ms';
                    o[transitionPrefix + 'transform'] = 'translate(' + (bodyWidth  * -currentOffset - moveAmt ) + 'px, ' + 0 + 'px)';
                    $('.singleFrame').css(o);
                }
            }
        }
        
        $(document).ready(function () {
            checkTransforms();
            $('#nextDisplay').fadeOut(0);
            $('#prevDisplay').fadeOut(0);
            var winHeight = $(window).height();
            var headerSize = $('#header').outerHeight();
            $('#body, #nextHit, #nextDisplay, #prevHit, #prevDisplay').height(winHeight - headerSize);
                //$('#frames').width(bodyWidth * 3);
                
            $('.singleFrame').bind('touchstart',function(e) {
                var touch = e.originalEvent.touches[0];
                startX = touch.pageX;
                lastX = touch.pageX;
                mouseDown = true;
                eventDone = false;
                e.originalEvent.preventDefault();
            });
            $('.singleFrame').bind('touchmove',moveHandler);
            $('.singleFrame').bind('touchend',function(e) {
                mouseDown = false;
                    e.originalEvent.preventDefault();
            });
            $('.singleFrame').data('frameNum', curFrame);
        });

        placeDelay = 0;
        curFrame = 0;
        widthPad = 40;
        currentOffset = 0;
        heightPad = 70;
        simpleSwitch = false;
        isiPad = navigator.userAgent.match(/iPad/i) != null;
        
        document.ontouchmove = function(e){ e.preventDefault(); }
        $(window).load(function () {
            
            var bindstring = 'click';
            if(isiPad)
                bindstring = 'touchstart';
            
            
            $('.singleFrame').bindFrameEvents();
            
            $('#nextHit').bind(bindstring, function () {
                goNext($(this),true);
            });
            $('#prevHit').bind(bindstring, function () {
                goNext($(this),false);
            });
            if(!isiPad) {
                $('#nextHit').hover(function() {
                    if(curFrame < galImageList.length - 1)
                        $('#nextDisplay').fadeIn(200);
                }, function() {
                        $('#nextDisplay').fadeOut(200);
                });
                $('#prevHit').hover(function() {
                    if(curFrame > 0)
                        $('#prevDisplay').fadeIn(200);
                }, function() {
                        $('#prevDisplay').fadeOut(200);
                });
            }
            addSingleFrame(1);
            addSingleFrame(-1);
            $("#content").css({display: 'block'});  //repair ie fix
            $('.singleFrame').resizeFrame().placeFrame();
        });

</script> 
</head>
<body>
<div id="content">
    <div id="header">
        <span id="breadtrail">
        <?php foreach($gallery->getBreadtrail() as $crumb) { ?>
            <a href="<?php echo $crumb->getURL() ?>"><?php echo $crumb->getTitle() ?></a>::
        <?php } // end foreach($gallery->getBreadtrail() as $crumb) ?>
            <span class="curDir"><a href="<?php echo $gallery->getURL() ?>"><?php echo $gallery->getTitle() ?></a></span>
        </span>
    </div>
    <div id="body">
        <div id="prevHit"></div>
        <div id="nextHit"></div>
        <div id="prevDisplay"></div>
        <div id="nextDisplay"></div>
        <div id="frames">
            <?php
                $img = $singleImage;
                $newDimensions = $img->getScaledSize(1000, 1000);
                $frameID = 'image' . $curNum;
                $dimensionsString = 'width:' .  $newDimensions['width'] . 'px; height: ' . $newDimensions['height'] . 'px;';
            ?>
            <div class="singleFrame" id="<?php echo $frameID ?>" frameNum="<?php echo $curNum ?>" >
                <img alt="" src="<?php echo $img->getResizeURL(1000, 1000) ?>"
                    style="<?php echo $dimensionsString ?>"  />
            </div>
        </div>
    </div>
</div>
<script language="javascript">
    galImageList = [];
    galDimensionList = [];
<?php
    $imgs = $gallery->getImages();
    $curNum = 0;
    foreach($imgs as $img) {
        if($img->getName() == $singleImage->getName())
            break;
        $curNum++;
    }
    
    echo "\tcurFrame = " . $curNum . "\n";
    
    $maxLength = count($imgs);
    $downCount = $curNum;
    $upCount = $curNum + 1;
    while($downCount >= 0 || $upCount < $maxLength) {
        if($downCount >= 0) {
            $img = $imgs[$downCount];
            echo "\tgalImageList[" . $downCount. '] = "' . $img->getResizeURL(1000,1000) . "\";\n";
            $newDimensions = $img->getScaledSize(1000, 1000);
            echo "\tgalDimensionList[" . $downCount. '] = [' . $newDimensions['width'] . ', ' . $newDimensions['height'] . "];\n";
        }
        
        if($upCount < $maxLength) {
            $img = $imgs[$upCount];
            echo "\tgalImageList[" . $upCount. '] = "' . $img->getResizeURL(1000,1000) . "\";\n";
            $newDimensions = $img->getScaledSize(1000, 1000);
            echo "\tgalDimensionList[" . $upCount. '] = [' . $newDimensions['width'] . ', ' . $newDimensions['height'] . "];\n";
        }
        
        $upCount++;
        $downCount--;
    }
?>
</script>
</body>
</html>
<?php } ?>
