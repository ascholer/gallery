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
    <script type="text/javascript" src="<?php echo $templateRoot ?>json2.js"></script>
    <script type="text/javascript" src="<?php echo $templateRoot ?>jq-cookie.js"></script>
    <script type="text/javascript">
    
        MyDebug = {};
        MyDebug.log = function(value) {
           if (window.console != undefined) {
               console.log(value);
           }
        }

		function updateUrlParameter(uri, key, value) {
			// remove the hash part before operating on the uri
			var i = uri.indexOf('#');
			var hash = i === -1 ? ''  : uri.substr(i);
				 uri = i === -1 ? uri : uri.substr(0, i);

			var re = new RegExp("([?&])" + key + "=.*?(&|$)", "i");
			var separator = uri.indexOf('?') !== -1 ? "&" : "?";
			if (uri.match(re)) {
				uri = uri.replace(re, '$1' + key + "=" + value + '$2');
			} else {
				uri = uri + separator + key + "=" + value;
			}
			return uri + hash;  // finally append the hash as well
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
            jQuery.support.cssTransitionsSupported =  isiPad;// !!(div.style.webkitTransform || (div.style.MozTransform && div.style.MozTransition));
            
            delete div;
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
                
                setTimeout( function () {
                var insertText = '<div class="singleFrame" id=image"' + newFrameNum + '>' +
                                    '<img src="' +  galImageList[newFrameNum] + '" style="width: ' + galDimensionList[newFrameNum][0] + 'px; ' +
                                    'height: ' + galDimensionList[newFrameNum][1] + 'px;" />' +
                                    '</div>';
                                    
                
                var nextFrame = $(insertText);
                
                nextFrame.data('frameNum', newFrameNum);
				
                if(frameNumMod > 0) {
                    $("#frames").append(nextFrame);
                }
                else{
                    $("#frames").prepend(nextFrame);
                    currentOffset++;
                }
                //if (jQuery.support.cssTransitionsSupported)
                    nextFrame.css({'position':'absolute'});
                    
                nextFrame.resizeFrame();
                nextFrame.placeFrame();
                nextFrame.bindFrameEvents();
                }, 1);
            }
        }


        (function ($) {
            $.fn.bindFrameEvents = function () {
                return this.each(function () {
                    $this = $(this);
                       
                    if(isiPad) {
                        $this.bind('touchstart',function(e) {
                            moveStart = (new Date()).getTime();
                            var touch = e.originalEvent.touches[0]
                            startX = touch.pageX;
                            mouseDown = true;
                            eventDone = false;
                            e.originalEvent.preventDefault();
                        });
                        $this.bind('touchmove',moveHandler);
                        $this.bind('touchend',function(e) {
                            timerStart = (new Date()).getTime();
                            mouseDown = false;
                            eventDone = true;
                            
                            //$('#nextHit').text('here' + Math.random()); 
                            
                            var distance = Math.abs(moveAmt);
            
                            if( distance > 100 || (distance > 50 && timerStart - moveStart < 500)) {
                                if(moveAmt > 0)
                                    goNext($(this),true);
                                else
                                    goNext($(this),false);
                                eventDone = true;
                            } else {
                                $('.singleFrame').each(function() {
                                    var transitionPrefix = jQuery.support.transitionPrefix;
                                    var bodyWidth = $('body').width();
                                    var frameNum = $(this).data('frameNum');
                                    var o = {};
                                    o[transitionPrefix + 'transition-delay'] = '0ms';
                                    o[transitionPrefix + 'backface-visibility'] = 'hidden';
                                    o[transitionPrefix + 'transition'] = transitionPrefix + 'transform  ' + 500 + 'ms';
                                    o[transitionPrefix + 'transform'] = 'translate(' + (bodyWidth  * (frameNum - curFrame) ) + 'px, ' + 0 + 'px)';
                                    $(this).css(o);
                                    
                                });
                            }
                            MyDebug.log((new Date()).getTime() - timerStart);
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
                var frameWidth = $('#frames').width();
                var frameHeight = $('#body').height();
                var bodyWidth = $body.width();
                return this.each(function () {
                    var $this = $(this);
                    var frameNum = $this.data('frameNum');
                    $this.css({ 'margin-top': Math.max((frameHeight - $this.outerHeight()) / 2 - 10, 0)});
                    $this.css({ 'margin-left': (frameWidth - $this.outerWidth()) / 2 });
                    $this.css({ 'margin-right': (frameWidth - $this.outerWidth()) / 2 });
                    if (jQuery.support.cssTransitionsSupported) {
                        var transitionPrefix = jQuery.support.transitionPrefix;
                        var o = {};
                        o[transitionPrefix + 'transition-delay'] = '0ms';
                        o[transitionPrefix + 'backface-visibility'] = 'hidden';
                        o[transitionPrefix + 'transition'] = transitionPrefix + 'transform  ' + placeDelay + 'ms linear';
                        o[transitionPrefix + 'transform'] = 'translate(' + (bodyWidth  * (frameNum - curFrame)) + 'px, ' + 0 + 'px)';
                        $this.css(o);
                    } else {
                        $this.stop().css({'left': (bodyWidth  * (frameNum - curFrame))});
                    }
                });

            };
        })(jQuery);


        (function ($) {
            $.fn.resizeFrame= function (type) {
                    var parentWidth = $('#frames').width();
                    var parentHeight = $('#body').height();
                    var winWidth = $(window).width();
                    var winHeight = $(window).height();
					
					MyDebug.log(parentWidth);
					MyDebug.log(parentHeight);
					MyDebug.log(winWidth);
					MyDebug.log(winHeight);
					
                    //parent element height not reliable, calculate from window - header
                    parentHeight = winHeight - $('#header').outerHeight();
                    var parentRatio = (parentWidth - widthPad) / (parentHeight - heightPad);
					
					MyDebug.log(parentRatio);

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
						
						MyDebug.log(imgRatio);
						MyDebug.log("------------------------");
						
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

        function addImgToCart() {
            var ck = $.cookie('cartImages');
            var cook;
            if(ck === null)
                cook = [];
            else
                cook = JSON.parse(ck);
            
            var text = galFileList[curFrame];
            if($.inArray(text, cook) == -1) {
                cook.push(text);
                var stringcook = JSON.stringify(cook);

                $.cookie('cartImages', stringcook, { expires: 30, path: '/gallery2'});
                $('#addBox').slideDown(600).delay(1000).slideUp(600);
            } else {
                $('#addBox').slideDown(600).delay(1000).slideUp(600);
            }
        }

        function updatehitBoxes() {
            if(curFrame == galImageList.length - 1)
                $('#nextDisplay').fadeOut(200);
            if(curFrame == 0)
                $('#prevDisplay').fadeOut(200);
            
        }

        function downloadCurrent() {
            window.location.href = '/gallery/download.php?file=' + galFileList[curFrame];
        }

        function goNext(obj, forward) {
			
            var winWidth = $(window).width();
            var $body = $('#body');
            var bodyWidth = $body.width();
            var frameThing = $("#frames");
            var nextFrame = forward ? curFrame + 1 : curFrame - 1;
            var $singleFrames = $('.singleFrame');
            
                            MyDebug.log("  1-" + ((new Date()).getTime() - timerStart));
            //setTimeout(function() {
                if(forward) {
                    if(nextFrame > galImageList.length - 1)
                        return;
                    if(nextFrame < galImageList.length - 1) {
                        addSingleFrame(2);
                    }
                    if($singleFrames.length > 3 || ($singleFrames.length == 3 && nextFrame == galImageList.length - 1)) {
                        $singleFrames.first().remove();
                        currentOffset--;
                        //$('.singleFrame').placeFrame();
                    }
                    currentOffset++;
                } else {
                    if(nextFrame < 0)
                        return;
                    if(nextFrame > 0) {
                        addSingleFrame(-2);
                    }
                    if($singleFrames.length > 3 || ($singleFrames.length == 3 && nextFrame == 0)) {
                        $singleFrames.last().remove();
                    }
                    
                    //$('.singleFrame').placeFrame();
                    currentOffset--;
                }
                
            //}, 1);
            
                            MyDebug.log("  2-" + ((new Date()).getTime() - timerStart));
            curFrame = nextFrame;
            //window.location.hash = galFileList[curFrame];
			var fileName = galFileList[curFrame];
			var parts = fileName.split("/");
			fileName = parts[parts.length - 1];
			var newURI = updateUrlParameter(document.location.href, 'showPic', fileName)
			history.replaceState(null, null, newURI);
            updatehitBoxes();
            
            $("#infoBox").html( galInfoList[curFrame] );
            
            if (jQuery.support.cssTransitionsSupported) {
                var transitionPrefix = jQuery.support.transitionPrefix;
                //setTimeout(function () {
                    //need to delay slightly to give previous placeFrame chance to take effect
                    $singleFrames.each(function() {
                        var o = {};
                            var frameNum = $(this).data('frameNum');
                        o[transitionPrefix + 'transition-delay'] = '0ms';
                        o[transitionPrefix + 'backface-visibility'] = 'hidden';
                        o[transitionPrefix + 'transition'] = transitionPrefix + 'transform  ' + 700 + 'ms ease-out';
                        o[transitionPrefix + 'transform'] = 'translate(' + (bodyWidth  * (frameNum - curFrame)) + 'px, ' + 0 + 'px)';
                        $(this).css(o);
                    });
                //}, 1);
                
            } else {
                if (simpleSwitch) {
                    var mod = forward ? 1 : -1;
                    var allFrames = $('.singleFrame');
                            MyDebug.log("  bw" + bodyWidth);
                            //$('.singleFrame').animate({ 'left': '-=' + (mod * bodyWidth) }, 0);
                    $('.singleFrame').fadeOut(300, function () {
                        $(this).animate({ 'left': '-=' + (mod * bodyWidth) }, 0, 'linear', function () {
                            $(this).fadeIn(300);
                        });
                    }); 
                }
                else {
                    var mod = forward ? 1 : -1;
                    $('.singleFrame').animate({ 'left': '-=' + (mod * bodyWidth)}, 500);
                }
            }
            
                            MyDebug.log("  3-" + ((new Date()).getTime() - timerStart));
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
        timerStart = (new Date()).getTime();
        moveAmt = 0;
        startX = 0;
        startY = 0;
        lastX = 0;
        lastY = 0;
        function moveHandler(e) {
            e.originalEvent.preventDefault();
            if(mouseDown && !eventDone) {
                var touch = e.originalEvent.touches[0];
                moveAmt = startX - touch.pageX;
                
                var distance = Math.abs(moveAmt);
                /*
                if( distance > 200 ) {
                    if(moveAmt > 0)
                        goNext($(this),true);
                    else
                        goNext($(this),false);
                    eventDone = true;
                } else {
                */
                    $('.singleFrame').each(function () {
                    var transitionPrefix = jQuery.support.transitionPrefix;
                    var bodyWidth = $('body').width();
                    var frameNum = $(this).data('frameNum');
                    var o = {};
                    o[transitionPrefix + 'transition-delay'] = '0ms';
                    o[transitionPrefix + 'backface-visibility'] = 'hidden';
                    o[transitionPrefix + 'transition'] = transitionPrefix + 'transform  ' + 0 + 'ms';
                    o[transitionPrefix + 'transform'] = 'translate(' + (bodyWidth  * (frameNum - curFrame) - moveAmt ) + 'px, ' + 0 + 'px)';
                    $(this).css(o);
                        
                    });
                //}
            }
        }
        
        $(document).ready(function () {
            checkTransforms();
            startFrame = curFrame;
            
            $("#infoBox").html( galInfoList[curFrame] );
            
			
            $('#nextDisplay').fadeOut(0);
            $('#prevDisplay').fadeOut(0);
            var winHeight = $(window).height();
            var headerSize = $('#header').outerHeight();
            $('#body, #nextHit, #nextDisplay, #prevHit, #prevDisplay').height(winHeight - headerSize);
                //$('#frames').width(bodyWidth * 3);
               $('.singleFrame').css({'position':'absolute'}); 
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
        startFrame = 0;
        widthPad = 40;
        currentOffset = 0;
        heightPad = 70;
        simpleSwitch = false;
        isiPad = navigator.userAgent.match(/iPad/i) != null;
        
        document.ontouchmove = function(e){ e.preventDefault(); }
        $(window).on('load',function () {
            
            var bindstring = 'click';
            if(isiPad)
                bindstring = 'touchstart';
            
            
            $('.singleFrame').bindFrameEvents();
            
            $('#addButton').bind(bindstring, function () {
                addImgToCart();
            });
            $('#infoButton').bind(bindstring, function () {
                $('#infoBox').slideToggle('fast');
            });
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
            <span class="curDir"><a href="<?php echo $gallery->getURL() ?>"><?php echo $gallery->getTitle() ?></a></span>
        </span>
        <div id="rightGroup">
            <span class="navButton" id="dlButton">
                <a onclick="javascript:downloadCurrent(); return false;" href="">
                    <img src="<?php echo $templateRoot ?>disk.png" alt="Download high resolution image" />
                </a>
            </span>
			<!--
            <span class="navButton" id="cartButton">
                <a href="<?php echo URL_BASE ?>cart.php" target="cart">
                    <img src="<?php echo $templateRoot ?>cartNew.png" alt="See cart" />
                </a>
            </span>
            <span class="navButton" id="addButton">
                <img src="<?php echo $templateRoot ?>plusNew.png" alt="Add to cart" />
                <div id="addBox" class="popup" style="display: none;">Image added to cart.</div>
            </span>
			-->
            <span class="navButton"  id="infoButton">
                <img src="<?php echo $templateRoot ?>cameraNew.png" alt="Shot info" />
                <div id="infoBox" class="popup" style="display: none;"></div>
            </span>
        </div>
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
                $frameID = 'image' . '0';
                $dimensionsString = 'width:' .  $newDimensions['width'] . 'px; height: ' . $newDimensions['height'] . 'px;';
            ?>
            <div class="singleFrame" id="<?php echo $frameID ?>" frameNum="<?php echo 0 ?>" >
                <img alt="" src="<?php echo $img->getResizeURL(1000, 1000) ?>"
                    style="<?php echo $dimensionsString ?>"  />
            </div>
        </div>
    </div>
</div>
<script language="javascript">
    galFileList = [];
    galImageList = [];
    galDimensionList = [];
    galInfoList = [];
    
<?php ;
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
            echo "\tgalInfoList[" . $downCount . '] = "' . $img->getShotInfo() . '";';
            echo "\tgalFileList[" . $downCount . '] = "' . $img->getFullName() . '";';
        }
        
        if($upCount < $maxLength) {
            $img = $imgs[$upCount];
            echo "\tgalImageList[" . $upCount. '] = "' . $img->getResizeURL(1000,1000) . "\";\n";
            $newDimensions = $img->getScaledSize(1000, 1000);
            echo "\tgalDimensionList[" . $upCount. '] = [' . $newDimensions['width'] . ', ' . $newDimensions['height'] . "];\n";
            echo "\tgalInfoList[" . $upCount. '] = "' . $img->getShotInfo() . '";';
            echo "\tgalFileList[" . $upCount . '] = "' . $img->getFullName() . '";';
        }
        
        $upCount++;
        $downCount--;
    }
?>
</script>
</body>
</html>
