function reloadRightmenu(url) {
  $.get(url, {}, displayRightmenu);
}

function displayRightmenu(data) {
  $("#rechts").replaceWith(data);
  initPlanetSorting();
}

function ajaxFormSubmit(form, url, okFunction, additionalParams) {
  var params = $("#" + form + "").serialize();

  if (typeof additionalParams === 'object') {
    for (var key in additionalParams) {
      if (!additionalParams.hasOwnProperty(key)) {
        continue;
      }

      params += '&' + key + '=' + additionalParams[key];
    }
  }

  var successFunction = null;

  if (okFunction != null && typeof okFunction == "function") {
    successFunction = okFunction;
  }

  $.ajax({
    type: "POST",
    url: url,
    data: params,
    success: successFunction
  });
}

function initConnectionErrorFunction() {
  if (isMobile) {
    document.addEventListener("deviceready", function () {
      $(document).ajaxError(function (e, xhr, settings, exception) {
        HostApp.ShowNoConnectionScreen();
      });
    }, false);
  }
}
// page: ainfo.js
function initAllianceInfo() {
  initConnectionErrorFunction();
  initTooltips();
  initOverlays();
  initHideElements();
}

$('[data-homepage-link]').on('click', function (e) {
  e.preventDefault();
  errorBoxDecision(LocalizationStrings.attention, LocalizationStrings.redirectMessage, LocalizationStrings.yes, LocalizationStrings.no, function () {
    window.location.href = 'redir.php?url=' + encodeURIComponent(allyHome);
  }, false, false);
});
// ----------------------------------------------------------------------------
// markItUp!
// ----------------------------------------------------------------------------
// Copyright (C) 2011 Jay Salvat
// http://markitup.jaysalvat.com/
// ----------------------------------------------------------------------------
// Html tags
// http://en.wikipedia.org/wiki/html
// ----------------------------------------------------------------------------
// Basic set. Feel free to add more tags
// ----------------------------------------------------------------------------

/**
 * Ogame specific initialisation code for the markItUp Editor
 *
 * @param locaKeys { Object }
 * @param itemArray { Object }
 * @param imagesAllowed { Boolean }
 * @param selector { String } - is specified, only init editor for this selector
 * @param maxChars { Number } - maximum length of entered text
 * @param lite { bool } - limits possible functions
 **/
function initBBCodeEditor(locaKeys, itemArray, imagesAllowed, selector, maxChars, lite) {
  var $textareas;

  if (typeof selector == 'undefined' || selector == null) {
    $textareas = $('textarea:not(.markItUpEditor)');
  } else {
    $textareas = $(selector).filter(':not(.markItUpEditor)');
  }

  if ($textareas.length == 0) {
    return;
  }

  var imagesAllowed = imagesAllowed || false;
  var fontSizeArray = [];

  for (var fontSizeCounter = 6; fontSizeCounter <= 30; fontSizeCounter += 2) {
    fontSizeArray.push({
      name: fontSizeCounter,
      openWith: '[size=' + fontSizeCounter + ']',
      closeWith: '[/size]',
      placeHolder: 'Text',
      className: 'fontSize' + fontSizeCounter
    });
  }

  var itemDropdownArray = [];
  $.each(itemArray, function (uuid, name) {
    itemDropdownArray.push({
      name: name,
      replaceWith: '[item]' + uuid + '[/item]'
    });
  });

  function multiInsertSelectionFix(e) {
    if (e.selection.length == 0) {
      return;
    }

    var $textarea = $(e.textarea);
    var range = $textarea.getSelection();
    var listItemStart = $textarea.val().indexOf(e.openWith, range.start);
    var rangeValue = listItemStart + e.openWith.length;
    var placeHolderLength = typeof e.placeHolder == 'string' ? e.placeHolder.length : 0;
    var newRange = {
      start: rangeValue,
      end: rangeValue + placeHolderLength
    };
    $textarea.setSelection(newRange);
  }

  function colorPicker(e) {
    var openWith = e.openWith;
    var $textarea = $(e.textarea);
    var selection = $textarea.getSelection();
    $textarea.siblings('.colorpicker').val('').colorpicker('open').colorpicker('option', 'close', function (e, color) {
      var replaceBy = openWith.replace(/%colorCode%/, color.formatted); // determine new text selection

      var selectionOffset = "%colorCode%".length - color.formatted.length;
      selection.start = selection.start - selectionOffset;
      selection.end = selection.end - selectionOffset;
      $textarea.val($textarea.val().replace(openWith, replaceBy)).setSelection(selection);
    });
    var $button = $textarea.siblings('.markItUpHeader').find('.' + e.className);
    $('.ui-colorpicker:visible').css('top', $button.offset().top + $button.height()).css('left', $button.offset().left);
    $('.ui-colorpicker').draggable();
    $('.ui-colorpicker-rgb-r .ui-colorpicker-number').focus();
    return e;
  }

  function backgroundImage(e) {
    var $textarea = $(e.textarea);
    var selection = $textarea.getSelection();
    var openWith = e.openWith;
    var $imagePickerOverlay = $('#backgroundImagePicker');

    if ($imagePickerOverlay.is(':visible')) {
      $imagePickerOverlay.dialog('close');
    }

    $imagePickerOverlay.find('input:checked').prop('checked', false);
    $imagePickerOverlay.find('.url').val('http://').focus();
    openOverlay($imagePickerOverlay, {
      type: 'inline',
      title: locaKeys.backgroundImage,
      close: function () {
        var imageText = $imagePickerOverlay.find('.url').val();
        var checkedX = $imagePickerOverlay.find('.repeatX:checked').length;
        var checkedY = $imagePickerOverlay.find('.repeatY:checked').length;
        var repeat = "";

        if (checkedX && checkedY) {
          repeat = "yes";
        } else if (checkedX) {
          repeat = "yes-x";
        } else if (checkedY) {
          repeat = "yes-y";
        }

        if (repeat.length) {
          imageText += " image-repeat=" + repeat;
        }

        var replaceBy = openWith.replace(/%image%/, imageText); // determine new text selection

        var selectionOffset = "%image%".length - imageText.length;
        selection.start = selection.start - selectionOffset;
        selection.end = selection.end - selectionOffset;
        $textarea.val($textarea.val().replace(openWith, replaceBy)).setSelection(selection);
      }
    });
    var $button = $textarea.siblings('.markItUpHeader').find('.' + e.className);
    $imagePickerOverlay.parent().css('top', $button.offset().top + $button.height()).css('left', $button.offset().left);
    return e;
  } // END function backgroundImage(e)


  var markupSetBasic = lite ? [{
    name: locaKeys.bold,
    key: 'B',
    openWith: '[b]',
    closeWith: '[/b]',
    className: 'bold'
  }, {
    name: locaKeys.italic,
    key: 'I',
    openWith: '[i]',
    closeWith: '[/i]',
    className: 'italic'
  }, {
    name: locaKeys.fontColor,
    afterInsert: colorPicker,
    openWith: '[color=%colorCode%]',
    closeWith: '[/color]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'fontColor'
  }, {
    name: locaKeys.fontSize,
    className: 'fontSize',
    dropMenu: fontSizeArray
  }, {
    name: locaKeys.list,
    openWith: '[*]',
    multiline: true,
    openBlockWith: '[list]\n',
    closeBlockWith: '\n[/list]',
    className: 'list',
    afterMultiInsert: multiInsertSelectionFix,
    placeHolder: locaKeys.textPlaceHolder
  }, {
    name: locaKeys.coordinates,
    openWith: '[coordinates]',
    closeWith: '[/coordinates]',
    placeHolder: locaKeys.coordinatePlaceHolder,
    className: 'coordinates'
  }] : [{
    name: locaKeys.bold,
    key: 'B',
    openWith: '[b]',
    closeWith: '[/b]',
    className: 'bold'
  }, {
    name: locaKeys.italic,
    key: 'I',
    openWith: '[i]',
    closeWith: '[/i]',
    className: 'italic'
  }, {
    name: locaKeys.fontColor,
    afterInsert: colorPicker,
    openWith: '[color=%colorCode%]',
    closeWith: '[/color]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'fontColor'
  }, {
    name: locaKeys.fontSize,
    className: 'fontSize',
    dropMenu: fontSizeArray
  }, {
    name: locaKeys.list,
    openWith: '[*]',
    multiline: true,
    openBlockWith: '[list]\n',
    closeBlockWith: '\n[/list]',
    className: 'list',
    afterMultiInsert: multiInsertSelectionFix,
    placeHolder: locaKeys.textPlaceHolder
  }, {
    name: locaKeys.link,
    key: 'L',
    openWith: '[url=[![' + locaKeys.link + ':!:http://]!]]',
    closeWith: '[/url]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'link'
  }, {
    name: locaKeys.coordinates,
    openWith: '[coordinates]',
    closeWith: '[/coordinates]',
    placeHolder: locaKeys.coordinatePlaceHolder,
    className: 'coordinates'
  }];
  var markupSetAdvanced = lite ? [{
    name: locaKeys.underline,
    key: 'U',
    openWith: '[u]',
    closeWith: '[/u]',
    className: 'underline'
  }, {
    name: locaKeys.stroke,
    key: 'S',
    openWith: '[s]',
    closeWith: '[/s]',
    className: 'strikeThrough'
  }, {
    name: locaKeys.sub,
    openWith: '[sub]',
    closeWith: '[/sub]',
    className: 'sub'
  }, {
    name: locaKeys.sup,
    openWith: '[sup]',
    closeWith: '[/sup]',
    className: 'sup'
  }, {
    separator: '-'
  }, {
    name: locaKeys.item,
    className: 'item',
    dropMenu: itemDropdownArray
  }, {
    name: locaKeys.player,
    openWith: '[player]',
    closeWith: '[/player]',
    placeHolder: locaKeys.playerPlaceHolder,
    className: 'player'
  }, {
    separator: '-'
  }, {
    name: locaKeys.alignLeft,
    openWith: '[align=left]',
    closeWith: '[/align]',
    className: 'leftAlign'
  }, {
    name: locaKeys.alignCenter,
    openWith: '[align=center]',
    closeWith: '[/align]',
    className: 'centerAlign'
  }, {
    name: locaKeys.alignRight,
    openWith: '[align=right]',
    closeWith: '[/align]',
    className: 'rightAlign'
  }, {
    name: locaKeys.alignJustify,
    openWith: '[align=justify]',
    closeWith: '[/align]',
    className: 'justifyAlign'
  }, {
    separator: '-'
  }, {
    name: locaKeys.code,
    openWith: '[code]',
    closeWith: '[/code]',
    className: 'code'
  }, {
    separator: '-'
  }, {
    name: locaKeys.email,
    key: 'E',
    openWith: '[email=[![' + locaKeys.email + ':!:]!]]',
    closeWith: '[/email]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'email'
  }, {
    name: locaKeys.preview,
    className: 'preview',
    call: 'preview'
  }] : [{
    name: locaKeys.underline,
    key: 'U',
    openWith: '[u]',
    closeWith: '[/u]',
    className: 'underline'
  }, {
    name: locaKeys.stroke,
    key: 'S',
    openWith: '[s]',
    closeWith: '[/s]',
    className: 'strikeThrough'
  }, {
    name: locaKeys.sub,
    openWith: '[sub]',
    closeWith: '[/sub]',
    className: 'sub'
  }, {
    name: locaKeys.sup,
    openWith: '[sup]',
    closeWith: '[/sup]',
    className: 'sup'
  }, {
    name: locaKeys.backgroundColor,
    afterInsert: colorPicker,
    openWith: '[background color=%colorCode%]',
    closeWith: '[/background]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'backgroundColor'
  }, {
    name: locaKeys.backgroundImage,
    afterInsert: backgroundImage,
    openWith: '[background image=%image%]',
    closeWith: '[/background]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'backgroundImage'
  }, {
    separator: '-'
  }, {
    name: locaKeys.item,
    className: 'item',
    dropMenu: itemDropdownArray
  }, {
    name: locaKeys.player,
    openWith: '[player]',
    closeWith: '[/player]',
    placeHolder: locaKeys.playerPlaceHolder,
    className: 'player'
  }, {
    name: locaKeys.tooltip,
    openWith: '[tooltip position="top" text="[![Tooltip Text:!:Tooltip Text]!]"]',
    closeWith: '[/tooltip]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'tooltip'
  }, {
    separator: '-'
  }, {
    name: locaKeys.alignLeft,
    openWith: '[align=left]',
    closeWith: '[/align]',
    className: 'leftAlign'
  }, {
    name: locaKeys.alignCenter,
    openWith: '[align=center]',
    closeWith: '[/align]',
    className: 'centerAlign'
  }, {
    name: locaKeys.alignRight,
    openWith: '[align=right]',
    closeWith: '[/align]',
    className: 'rightAlign'
  }, {
    name: locaKeys.alignJustify,
    openWith: '[align=justify]',
    closeWith: '[/align]',
    className: 'justifyAlign'
  }, {
    separator: '-'
  }, {
    name: locaKeys.block,
    openWith: '[p]',
    closeWith: '[/p]',
    className: 'block'
  }, {
    name: locaKeys.code,
    openWith: '[code]',
    closeWith: '[/code]',
    className: 'code'
  }, {
    name: locaKeys.spoiler,
    openWith: '[spoiler]',
    closeWith: '[/spoiler]',
    className: 'spoiler'
  }, {
    separator: '-'
  }, {
    name: locaKeys.hr,
    openWith: '[hr]',
    className: 'hr'
  }, {
    separator: '-'
  }, {
    name: locaKeys.picture,
    key: 'Z',
    replaceWith: '[img][![' + locaKeys.picture + ':!:http://]!][/img]',
    className: 'picture'
  }, {
    name: locaKeys.email,
    key: 'E',
    openWith: '[email=[![' + locaKeys.email + ':!:]!]]',
    closeWith: '[/email]',
    placeHolder: locaKeys.textPlaceHolder,
    className: 'email'
  }, {
    name: locaKeys.preview,
    className: 'preview',
    call: 'preview'
  }];

  if (!imagesAllowed) {
    $.each(markupSetAdvanced, function (index) {
      if (this.className == 'picture' || this.className == 'backgroundImage') {
        markupSetAdvanced.splice(index, 1);
      }
    });
  }

  if (isMobile) {
    // dont show colorpickers on ipad
    $.each(markupSetBasic, function (index) {
      if (this.className == 'fontColor' || this.className == 'backgroundColor') {
        markupSetBasic.splice(index, 1);
      }
    });
    $.each(markupSetAdvanced, function (index) {
      if (this.className == 'fontColor' || this.className == 'backgroundColor') {
        markupSetAdvanced.splice(index, 1);
      }
    });
  }

  var editorSettings = {
    onShiftEnter: {
      keepDefault: false,
      replaceWith: '\n'
    },
    onCtrlEnter: {
      keepDefault: false,
      openWith: '\n[p]',
      closeWith: '[/p]'
    },
    onTab: {
      keepDefault: false,
      replaceWith: '\t'
    },
    markupSet: [markupSetBasic, markupSetAdvanced],
    resizeHandle: false,
    previewParserPath: bbcodePreviewUrl ? (bbcodePreviewUrl + "&imgAllowed=" + (imagesAllowed ? 1 : 0)) : '',
    previewAutoRefresh: true,
    previewParserVar: 'text',
    previewInElement: $('<div class="miu_preview_container"></div>'),
    afterInsert: function (e) {
      $(e.textarea).trigger('keyup');
    }
  };
  $.colorpicker.regional['custom'] = locaKeys.colorPicker;
  $textareas.each(function () {
    var $this = $(this);
    $this.markItUp(editorSettings) // create colorpicker
      .after($('<input type="hidden" class="colorpicker"/>').colorpicker({
        color: '#000000',
        colorFormat: "#HEX",
        hsv: false,
        parts: 'popup',
        regional: 'custom',
        showCancelButton: false
      })); // The preview element needs to be inserted after creation of editor to be in the right place

    editorSettings.previewInElement.insertAfter($this); // preview action as link and not as set button

    $('.miu_advanced .preview').hide(); // create a footer for char count and preview link

    var $miuFooter = $('<div class="miu_footer clearfix"></div>');
    $miuFooter.append('<a role="button" class="fright txt_link btn_blue preview_link">' + locaKeys.preview + '</a>').append('<span class="fleft"><span class="cnt_chars">' + maxChars + '</span> ' + locaKeys.charsLeft + '</span>');
    $miuFooter.insertAfter($this);
    $this.on('keyup.bbCodeEditor', function () {
      if ($this.val().length > maxChars) {
        $this.val($this.val().substr(0, maxChars));
      }

      $this.closest('.markItUpContainer').find('.cnt_chars').html(maxChars - $this.val().length);
    });
    $('.miu_preview_container').hide();
    $('.preview_link').on('click.bbCodeEditor', function () {
      editorSettings.previewInElement.insertAfter($(event.target).closest('.markItUpContainer').find('.miu_footer'));
      $(event.target).closest('.markItUpContainer').find('.miu_preview_container').show();
      $(event.target).closest('.markItUpContainer').find('.preview').click();
    });

    if (isMobile) {
      $this.siblings(".markItUpHeader").find("a").attr('title', '');
      $this.siblings(".markItUpHeader").find("li:not(.markItUpDropMenu) a").bind('mouseup', function () {
        // open keyboard again
        $this.focus();
      });
    } else {
      $this.siblings(".markItUpHeader").find("ul ul a").attr('title', '');
    }

    if ($('#backgroundImagePicker').length == 0) {
      $("body").append($('<div id="backgroundImagePicker" style="display: none;"><table>' + '<tr><td>' + locaKeys.backgroundImage + ':</td><td><input type="text" class="url"/></td></tr>' + '<tr><td>' + locaKeys.backgroundImagePicker.repeatX + ':</td><td><input type="checkbox" class="repeatX"/></td></tr>' + '<tr><td>' + locaKeys.backgroundImagePicker.repeatY + ':</td><td><input type="checkbox" class="repeatY"/></td></tr>' + '</table>' + '<div><a href="javascript:void(0);" class="btn_blue">' + locaKeys.backgroundImagePicker.ok + '</a></div>' + '</div>'));
      $('#backgroundImagePicker').find('a').bind('click', function () {
        $('#backgroundImagePicker').dialog('close');
      });
    }
  });
  /* *** adding additional event listeners *** */

  $('.toggle_miu_advanced').on('click.bbCodeEditor', function () {
    if ($('.miu_advanced').is(':visible')) {
      $('.miu_advanced').hide();
      $(this).removeClass('hide_miu_advanced').addClass('show_miu_advanced');
    } else {
      $('.miu_advanced').show();
      $(this).removeClass('show_miu_advanced').addClass('hide_miu_advanced');
    }
  });
}

function initBBCodes() {
  $(document).undelegate('.spoilerHeader', 'click').delegate('.spoilerHeader', 'click', function () {
    var thisObj = this;
    $(this).next('.spoilerText').toggle(0, function () {
      Tipped.refresh(thisObj);
    });
  });
}
ogame.buddies = {
  initBuddyList: function () {
    $.tablesorter.addParser({
      id: 'coordinates',
      is: function (s) {
        return false;
      },
      format: function (s) {
        // format your data for normalization
        var res = $.trim(s).slice(1, -1).split(':');
        var result = res[0] * 16384 + res[1] * 32 + res[2] * 1;
        return result;
      },
      type: 'numeric'
    });
    $.tablesorter.addParser({
      id: "commaDigit",
      is: function (s, table) {
        var c = table.config;
        return jQuery.tablesorter.isDigit(s.replace(/\./g, ""), c);
      },
      format: function (s) {
        return jQuery.tablesorter.formatFloat(s.replace(/\./g, ""));
      },
      type: "numeric"
    });
    $('.content_table').tablesorter({
      widgets: ['zebra'],
      headers: {
        0: {
          sorter: false
        },
        2: {
          sorter: 'commaDigit'
        },
        5: {
          sorter: 'coordinates'
        },
        6: {
          sorter: false
        }
      },
      cssHeader: 'ct_sortable_title',
      cssAsc: 'ct_sort_asc',
      cssDesc: 'ct_sort_desc'
    });
    $('#buddylist').off('.buddyList');
    $('#buddylist').on('click.buddyList', '.deleteBuddy', deleteBuddy);
    $('#chatContent').on('click.chat_info', '.deleteBuddy', deleteBuddy);
  },

  /*
  * Initializes that is needed for the buddies page
  * @returns {undefined}
  */
  initBuddies: function () {
    // adding hover style for tables
    $('.zebra tr').mouseover(function () {
      $(this).addClass("over");
    }).mouseout(function () {
      $(this).removeClass("over");
    }); // toggles the buddy requests section

    $('.js_accordion').accordion({
      collapsible: true,
      heightStyle: 'content'
    }); // for buddy requests

    $('.js_tabs').tabs();
    $(".js_scrollbar").mCustomScrollbar({
      theme: "ogame"
    });
  }
};

function initInviteCodes() {
  $("#buddyinvite .code").click(function () {
    $(this).selectText();
  });
}

function incrementBuddyCount() {
  var buddyCount = parseInt($("#buddyCount").text()) + 1;
  var requestCount = parseInt($("#newRequestCount").text()) - 1;
  updateRequestCount(requestCount);
  updateBuddyCount(buddyCount);
}

function updateRequestCount(count) {
  $("#newRequestCount").html(count);
}

function updateBuddyCount(count) {
  $("#buddyCount").html(count);
}

function reportMessage(id, fromPlayer, toPlayer) {
  $.ajax({
    type: 'POST',
    url: '?page=reportSpam_ajax',
    dataType: 'json',
    data: {
      messageId: id,
      from: fromPlayer,
      to: toPlayer
    },
    success: function (data) {
      fadeBox(data.message, !data.result);
    },
    error: function () { }
  });
}

function reportAllyMessage(id, fromPlayer) {
  $.ajax({
    type: 'POST',
    url: '?page=reportSpam_ajax',
    dataType: 'json',
    data: {
      messageId: id,
      from: fromPlayer
    },
    success: function (data) {
      fadeBox(data.message, !data.result);
    },
    error: function () { }
  });
}

var elem, messageId, senderId;

function reportAllyRoundMessage(_elem, _messageId, _senderId, _question) {
  elem = _elem;
  messageId = _messageId;
  senderId = _senderId;
  errorBoxDecision(LocalizationStrings.attention, _question, LocalizationStrings.yes, LocalizationStrings.no, reportMessageCallback);
}

function reportMessageCallback() {
  elem.hide();
  reportAllyMessage(messageId, senderId);
}

function requestsReady() {
  $(document).on('click', '.acceptRequest', acceptRequest);
  $(document).on('click', '.rejectRequest', rejectRequest);
  $(document).on('click', '.cancelRequest', cancelRequest);
  $(document).on('click', '.reportRequest', reportRequest);
}

function initBuddyRequestForm() {
  $(".overlayDiv .buddyRequest form").unbind('submit').bind('submit', function (e) {
    var $thisObj = $(this);
    e.preventDefault();
    $.post($thisObj.attr('action'), $thisObj.serialize(), "html").done(function (data) {
      document.open();
      document.write(data);
      document.close();
    }).fail(function () {
      var currentlocation = window.location.href;
      window.location = currentlocation.substring(0, currentlocation.indexOf('?')) + '?page=ingame&component=buddies';
    }).always(function () {
      return false;
    });
  });
  $('.buddyRequest').each(function () {
    var $thisObj = $(this);
    var $overlayTitle = $thisObj.parents('.ui-dialog').find('.ui-dialog-title');

    if (!$overlayTitle.find('span.buddyName').length) {
      $overlayTitle.append($(document.createElement('span')).addClass('buddyName').text(' (' + $thisObj.attr('data-title') + ')'));
    }
  });
}
function initBuyResourceOverlay(isLastBuildingSlot, showLastBuildingSlotWarning, localization) {
  $('.close_buyResourceOverlay').on('click', function () {
    $('#buyResourceOverlayBody').closest('.ui-dialog').find('.ui-icon-closethick').click();
  });

  var sendStuff = function () {
    if (isLastBuildingSlot && showLastBuildingSlotWarning) {
      errorBoxDecision(localization.allNetworkAttention, localization.slotWarning, localization.allYes, localization.allNo, sendDMAcceptanceForm);
    } else {
      sendDMAcceptanceForm();
    }
  };

  $('#premiumConfirmButton').on('click', function (event) {
    event.preventDefault();
    sendStuff();
  });
  $(document).on("ajaxShowOverlay", function (event) {
    $('#premiumConfirmButton').focus();
  });
  $('#premiumConfirmButton').on('keyup', function (event) {
    event.stopPropagation();

    if (event.keyCode == 13) {
      sendStuff();
    }
  });
}

function sendDMAcceptanceForm() {
  $('#premiumAcceptForm').submit();
}

function openBuyResourceDialog(buyResourceDialogLink) {
  openOverlay(buyResourceDialogLink, {
    'class': "buyResourceDialog"
  });
}

function abortBuyResource() {
  $('.overlaydiv .abort_button').on('click', function () {
    $('.overlaydiv').dialog('close');
  });
}

function initBuyResources() {
  refreshBars('bar_container', 'filllevel_bar');
  $('.fill_resource').on('click', '.fillup', onChangeToPremium).on('click', '.btn_premium', submitBuyRequest);
  $('.fillup').on('keyup', '.resource_name input', handleInputForResourcePackages);
  initThousandSeparator();
}

function onChangeToPremium(e) {
  var $btn = $(e.currentTarget).find('.btn_blue'),
    $fillup = $btn.closest('.fillup'),
    $premiumBar = $btn.closest('.fill_resource_ctn').find('.premium_bar'); // reset

  $('.fillup').removeClass('premium').parent().find('.current_stock span').removeClass('premium_txt').each(function () {
    // color of the current amount of the selected resource
    var $this = $(this);
    $this.text($this.data('currentAmount')); // reset stock text to current amount
  });
  $('.fill_resource .btn_premium').html(loca.fillUpResource).attr('class', 'btn_blue');
  $('.premium_bar').css('width', '0%').data('premiumPercent', 0); // do not highlight disabled buttons

  if ($btn.attr('disabled') === 'disabled') {
    return;
  }

  updateBuyTextAndActivatePackage($btn, $fillup);
  $fillup.parent().find('.current_stock span').addClass('premium_txt') // color of the current amount of the selected resource
    .text($btn.data('newValueFormatted')); // set stock text to the amount the player will have after buying the package

  $premiumBar.data('premiumPercent', $btn.data('premiumPercent'));
  changeTooltip($premiumBar, '+' + tsdpkt(Math.floor($btn.data('premiumValue'))));
  refreshBars('bar_container', 'filllevel_bar', 'premium_bar');
}

function submitBuyRequest(event, confirmedProductionLoweredWarning) {
  let $btn = $(event.currentTarget),
    userInputAmounts = {},
    changed = false;

  if ($('.buy_resources.content_inner').hasClass('productionBasedPackages') && $btn.data('sufficientDarkMatter') === 0) {
    redirectBuyPremium();
    return;
  }

  if (typeof confirmedProductionLoweredWarning === 'undefined') {
    confirmedProductionLoweredWarning = false;
  } else {
    $btn = confirmedProductionLoweredWarning;
    confirmedProductionLoweredWarning = true;
  }

  let isCapped = parseInt($btn.data('isCapped')),
    productionLowered = parseInt($btn.data('productionLowered'));
  $btn.parents('.fillup').find('.resource_box').each(function () {
    let $elem = $(this);
    let resourceName = $elem.find('.resource_name > input').data('resourceType');
    let $input = $elem.find('.resource_name input');
    userInputAmounts[resourceName] = parseInt($input.val().split(LocalizationStrings.thousandSeperator).join(''));
    changed = changed || $input.data('original') !== userInputAmounts[resourceName];
  });

  if (changed === false) {
    userInputAmounts = {};
  }

  if (productionLowered && confirmedProductionLoweredWarning !== true) {
    errorBoxDecision(loca.buyNow, loca.warnProductionLowered, loca.yes, loca.no, function () {
      submitBuyRequest(event, $btn);
    });
    return;
  }

  if (isCapped === 1 && changed === false) {
    // this can only happen for production based packages
    errorBoxDecision(loca.buyNow, loca.warnCapped, loca.yes, loca.no, function () {
      reallySubmitBuyRequest($btn);
    });
    return;
  }

  reallySubmitBuyRequest($btn, userInputAmounts);
}

function reallySubmitBuyRequest($btn, userInputAmounts) {
  let costs = $btn.data('premiumCosts'),
    itemuuid = $btn.data('itemuuid');
  var csrfToken = (typeof token !== 'undefined' ? token : $('meta[name="csrf-token"]').attr('content'));
  $.ajax({
    url: buyResourcesLink,
    data: {
      itemUuid: itemuuid,
      costs: costs,
      _token: csrfToken,
      userInputAmounts: userInputAmounts
    },
    type: "POST",
    dataType: "json",
    success: function (dataFromBuy) {
      if (dataFromBuy && dataFromBuy.newAjaxToken) {
        if (typeof token !== 'undefined') {
          token = dataFromBuy.newAjaxToken;
        }
        window.token = dataFromBuy.newAjaxToken;
        $('meta[name="csrf-token"]').attr('content', dataFromBuy.newAjaxToken);
      }

      if (dataFromBuy.status === 'failure') {
        let error = (dataFromBuy.errors && dataFromBuy.errors[0]) ? dataFromBuy.errors[0] : undefined;

        if (error && error.message) {
          fadeBox(error.message, true);
        } else {
          fadeBox(loca["error"], true);
        }

        return;
      } else {
        if (dataFromBuy && dataFromBuy.message && typeof fadeBox === 'function') {
          fadeBox(dataFromBuy.message, false);
        }
        window.location.reload();
      }
    },
    error: function (xhr) {
      var resp = xhr && xhr.responseJSON ? xhr.responseJSON : null;
      if (resp && resp.newAjaxToken) {
        if (typeof token !== 'undefined') {
          token = resp.newAjaxToken;
        }
        window.token = resp.newAjaxToken;
        $('meta[name="csrf-token"]').attr('content', resp.newAjaxToken);
      }
      if (typeof fadeBox === 'function') {
        var msg = (resp && resp.errors && resp.errors[0] && resp.errors[0].message) ? resp.errors[0].message : loca["error"];
        fadeBox(msg, true);
      }
    }
  });
}

function handleInputForResourcePackages(e) {
  let regex;

  if (LocalizationStrings.thousandSeperator === '.') {
    regex = new RegExp('\\' + LocalizationStrings.thousandSeperator, 'g');
  } else {
    regex = new RegExp(LocalizationStrings.thousandSeperator, 'g');
  }

  let $input = $(e.target),
    val = parseInt($input.val().replace(regex, '')) || 0,
    original = $input.data('original'),
    modified = false;

  if (e.which !== 75 && e.which >= 65 && e.which <= 90) {
    // prevent a-z. "k" is handled before.
    val = 0;
    modified = true;
  }

  if (val > original) {
    val = original;
    modified = true;
  }

  if (modified === true) {
    $input.val(tsdpkt(val));
  }

  updateCostsAfterUserModification($input);
}

function updateCostsAfterUserModification($clickedInput) {
  let $package = $clickedInput.parents('.fillup'),
    $button = $package.find('.btn_wrap>a'),
    $priceDisplay = $package.find('.premium_txt'),
    $resourceBoxes = $package.find('.resource_box'),
    newPrice = 0,
    darkMatter = $('.buy_resources').data('darkMatter');
  $resourceBoxes.each(function () {
    let $input = $(this).find('.resource_name input');
    let currentInputValue = parseInt($input.val().split(LocalizationStrings.thousandSeperator).join('')) || 0;
    let currentPrice = 0;

    if ($input.data('original') > 0) {
      currentPrice = Math.round($input.data('originalPrice') * currentInputValue / $input.data('dailyProduction'));
    }

    if (currentInputValue > 0 && currentPrice < $button.data('minPremiumCosts')) {
      currentPrice = $button.data('minPremiumCosts');
    }

    newPrice += currentPrice;
  });
  $priceDisplay.html(tsdpkt(newPrice));
  $button.data('premiumCosts', newPrice);

  if (darkMatter < newPrice) {
    $priceDisplay.addClass('overmark');
    $button.data('sufficientDarkMatter', 0);
  } else {
    $priceDisplay.removeClass('overmark');
    $button.data('sufficientDarkMatter', 1);
  } // switch text and set to premium


  updateBuyTextAndActivatePackage($button, $package);
}

function updatePercentageBasedPackages(dataFromBuy, myPackageType, $myButton, $currentPackage, $largePackageNumber) {
  if (!dataFromBuy['isBuyable']) {
    $myButton.attr('disabled', 'disabled');
    $currentPackage.attr('disabled', 'disabled');
    $currentPackage.addClass('disabled');
  }

  $myButton.data('premiumCosts', dataFromBuy['costs']);
  $myButton.data('premiumValue', dataFromBuy['resources']);
  $myButton.data('newValueFormatted', dataFromBuy['newValueFormatted']);

  if (dataFromBuy['displayCosts']) {
    $currentPackage.find('.fillup_cost .premium_txt').html(dataFromBuy['formattedCosts']);
  } else {
    $currentPackage.find('.fillup_cost').addClass('overmark').html('-'); // also kills span with .premium_txt
  }

  if (myPackageType === $largePackageNumber) {
    var buyButtonClass = $myButton.data('buyButtonClass');

    if (!dataFromBuy['isCapped'] && $currentPackage.children("." + buyButtonClass).length) {
      // package was capped but isn't capped anymore
      $currentPackage.children("." + buyButtonClass).removeClass(buyButtonClass).addClass('fillup_100percent');
      $currentPackage.children('.fillup_txt').html(loca.fillUpTo);
    }
  }
}

function updateProductionBasedPackages(collectionData, myPackageType, $myButton, $currentPackage, darkMatter) {
  if (!collectionData['isBuyable']) {
    $myButton.attr('disabled', 'disabled');
    $currentPackage.attr('disabled', 'disabled');
    $currentPackage.addClass('disabled');
    $currentPackage.find('.fillup_cost').addClass('overmark').html('-');
  } else if (darkMatter < collectionData['displayCosts']) {
    $currentPackage.find('.fillup_cost .premium_txt').addClass('overmark').html(tsdpkt(collectionData['displayCosts']));
    $currentPackage.find('.btn_wrap>a').data('sufficientDarkMatter', 0);
  } else {
    $currentPackage.find('.fillup_cost .premium_txt').html(tsdpkt(collectionData['displayCosts']));
  }

  $myButton.data('premiumCosts', collectionData['displayCosts']);
  $currentPackage.find('.resource_box').each(function () {
    let $box = $(this);

    for (let resourceName in collectionData['amounts']) {
      if ($box.find('.resource_img').hasClass(resourceName)) {
        let $amountDisplay = $box.find('.resource_name');
        $amountDisplay.find('input').val(collectionData['amounts'][resourceName]).data('original', collectionData['amounts'][resourceName]);

        if (collectionData['isResourceCapped'][resourceName]) {
          $amountDisplay.addClass('overmark');
        }

        if (collectionData['isCapped']) {
          $myButton.data('isCapped', 1);
        } else {
          $myButton.data('isCapped', 0);
        }
      }
    }
  });
}

function updateBuyTextAndActivatePackage($buttonElem, $package) {
  $buttonElem.html(!$('.buy_resources.content_inner').hasClass('productionBasedPackages') || $buttonElem.data('sufficientDarkMatter') ? loca.buyNow : loca.getDM).attr('class', 'btn_premium small');
  $package.addClass('premium');
}
/**/
var characterClassArr = ['neutral', 'miner', 'warrior', 'explorer'];
var allianceClassArr = ['neutral', 'warrior', 'trader', 'explorer'];
var characterClassBonuses = {
  warrior: {
    109: 2,
    110: 2,
    111: 2
  }
};
var allianceClassBonuses = {
  warrior: {
    109: 1,
    110: 1,
    111: 1
  }
};

function isJsonString(str) {
  try {
    JSON.parse(str);
  } catch (e) {
    return false;
  }

  return true;
}

function isReportString(str) {
  let [reportType, lang, serverId, apiKey] = str.split('-');

  if (str.length !== 50 || reportType !== 'sr' || lang !== js_serverlang || serverId !== js_serverid || str.match('/sr-' + js_serverlang + '-' + js_serverid + '[A-Z]{40}/g') === false || apiKey.length !== 40) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_INVALID_DATA + ' ' + combatSimLoca.LOCA_COMBATSIM_INVALID_API, 'warning');
    return false;
  }

  return true;
}

function loadPlanetAction(planetId, currentTarget, isBaseDefender, attackType) {
  let body = {
    _token: token
  };

  if (planetId) {
    body["planetId"] = planetId;
  }

  $.ajax({
    url: simBackendUrl + '&action=loadPlanet',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      if (typeof json.planetData == 'object') {
        token = json.newAjaxToken;
        fillData($(currentTarget.closest("fleet-content")[0]), json.planetData, isBaseDefender, attackType);
        showNotification(combatSimLoca.LOCA_COMBATSIM_PLANET_LOADED, 'success');
      } else {
        token = json.newAjaxToken;

        if (json.errors && json.errors.length) {
          showNotification(json.errors[0].message, 'error');
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function loadSpyReport(hashId, currentTarget, isBaseDefender, attackType) {
  if (!currentTarget || !currentTarget.length) {
    return;
  }

  let body = {
    _token: token
  };

  if (hashId) {
    body["reportHash"] = hashId;
  }

  $.ajax({
    url: simBackendUrl + '&action=loadReport',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      if (typeof json.planetData == 'object') {
        token = json.newAjaxToken;
        adjustResearchClassBonuses(json.planetData);
        fillData($(currentTarget.closest("fleet-content")[0]), json.planetData, isBaseDefender, attackType);
        $("fleet-content[data-participant-id=0][data-attack-type=2] input[name='apikey']").val(hashId);
        showNotification(json.message, 'success');
        simChanged(currentTarget);
      } else {
        token = json.newAjaxToken;

        if (json.errors && json.errors.length) {
          showNotification(json.errors[0].message, 'error');
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function adjustResearchClassBonuses(planetData) {
  let className = findClassName(characterClassArr, planetData.characterClassId ?? 0);

  if (characterClassBonuses[className]) {
    Object.keys(characterClassBonuses[className]).forEach(researchId => {
      if (planetData.researches[researchId] > 0) {
        planetData.researches[researchId] = Math.max(0, planetData.researches[researchId] - characterClassBonuses[className][researchId]);
      }
    });
  }

  className = findClassName(allianceClassArr, planetData.allianceClassId ?? 0);

  if (allianceClassBonuses[className]) {
    Object.keys(allianceClassBonuses[className]).forEach(researchId => {
      if (planetData.researches[researchId] > 0) {
        planetData.researches[researchId] = Math.max(0, planetData.researches[researchId] - allianceClassBonuses[className][researchId]);
      }
    });
  }
}

function simChanged(obj) {
  if ($(obj).attr('max')) {
    $(obj).val(Math.min(parseInt($(obj).attr('max')), parseInt($(obj).val())) || 0);
  }

  if ($(obj).attr('min')) {
    $(obj).val(Math.max(parseInt($(obj).attr('min')), parseInt($(obj).val())) || $(obj).attr('min'));
  } else {
    $(obj).val(Math.max(0, $(obj).val()));
  }

  if ($("gradient-button button#saveCombatPlanning div.emoji").length === 0) {
    $('<div class="emoji warningsign tooltipLeft" title="' + combatSimLoca.LOCA_COMBATSIM_DATA_CHANGED + '"></div>').insertBefore($("gradient-button button#saveCombatPlanning span"));
  }

  combatSimChanged = true;
  $('#showCombatResultShortInfo').prop('disabled', true).data('target', '');
  $("#saveCombatPlanning").removeAttr('disabled');
  $("#simulateCombatPlanning").prop('disabled', true);
}

function switchSpaceObject(obj) {
  let currentTarget = $(obj);

  if (currentTarget.hasClass("selected")) {
    return false;
  }

  let basicData = $(currentTarget.closest("basic-data")[0]);
  basicData.find('.togglePanel ul').hide().removeClass('active');
  basicData.find('.planetSelection div').removeClass('selected');
  currentTarget.addClass('selected');
  let className = 'planet';

  if (currentTarget.hasClass("moon")) {
    className = 'moon';
  }

  basicData.find('.togglePanel ul.' + className).show().addClass('active');
  let spaceObject = basicData.find('.togglePanel').find('ul.' + className + ' li:first');
  basicData.find('.toggleLink').attr('data-selected-planetid', spaceObject.data('planetid')).data('selectedPlanetid', spaceObject.data('planetid'));
  basicData.find('.togglePanel').hide();
  basicData.find('.togglePanel li').removeClass('selected');
  basicData.find('.togglePanel ul #' + spaceObject.data('planetid')).addClass('selected');
  basicData.find('.toggleLink').html(spaceObject.html());
}

function changeClass(target, selectedClass, type) {
  let classArr = characterClassArr;
  let classBonusArr = characterClassBonuses;

  if (type === 'allianceclass') {
    classArr = allianceClassArr;
    classBonusArr = allianceClassBonuses;
  }

  const classId = findClassId(classArr, selectedClass);
  const classSelection = $(target).closest("class-selection");
  const inputField = classSelection.find("input").first();
  const fleetSection = target.closest('fleet-content');
  const currentClass = findClassName(classArr, inputField.data('classId') === '' ? 0 : parseInt(inputField.data('classId')));
  inputField.data("classId", classId);
  inputField.attr("data-class-id", classId);
  inputField.prop('checked', false);
  const icons = classSelection.find(type + '-icon');
  icons.each((idx, icon) => {
    classArr.forEach(className => {
      $(icon).removeAttr(className);
    });
    targetId = idx + 1;

    if (targetId === classId) {
      targetId = 0;
    }

    $(icon).attr(classArr[targetId], true);
  });

  if (classBonusArr[currentClass]) {
    Object.keys(classBonusArr[currentClass]).forEach(techId => {
      const researchInput = $(fleetSection).find(".technology-row input[name='amount[" + techId + "]']").first();
      const currentValue = researchInput.val().length === 0 ? 0 : parseInt(researchInput.val());
      const currentMin = (researchInput.attr('min') ?? '').length === 0 ? 0 : parseInt(researchInput.attr('min'));
      researchInput.val(Math.max(0, currentValue - classBonusArr[currentClass][techId]));
      researchInput.attr('min', Math.max(0, currentMin - classBonusArr[currentClass][techId]));
    });
  }

  if (classBonusArr[selectedClass]) {
    Object.keys(classBonusArr[selectedClass]).forEach(techId => {
      const researchInput = $(fleetSection).find(".technology-row input[name='amount[" + techId + "]']").first();
      const currentValue = researchInput.val().length === 0 ? 0 : parseInt(researchInput.val());
      const currentMin = (researchInput.attr('min') ?? '').length === 0 ? 0 : parseInt(researchInput.attr('min'));
      researchInput.val(currentValue + classBonusArr[selectedClass][techId]);
      researchInput.attr('min', currentMin + classBonusArr[selectedClass][techId]);
    });
  }

  simChanged(classSelection);
}

function fillData(fleetSection, jsonObj, isBaseDefender, attackType) {
  changeClass(fleetSection.find('characterclass-icon'), characterClassArr[0], 'characterclass');
  changeClass(fleetSection.find('allianceclass-icon'), allianceClassArr[0], 'allianceclass');
  let inputField;
  $.each(jsonObj.researches, function (index, value) {
    inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
    inputField.val(value);
  });
  let selection = 0;

  if (characterClassArr[parseInt(jsonObj.characterClassId)]) {
    selection = parseInt(jsonObj.characterClassId);
  }

  changeClass(fleetSection.find('characterclass-icon'), characterClassArr[selection], 'characterclass');

  if (allianceClassArr[parseInt(jsonObj.allianceClassId)]) {
    selection = parseInt(jsonObj.allianceClassId);
  }

  changeClass(fleetSection.find('allianceclass-icon'), allianceClassArr[selection], 'allianceclass');
  $.each(jsonObj.ships, function (index, value) {
    inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
    inputField.val(value.amount);
    inputField = $(fleetSection.find(".technology-fullrow input[name='weapon[" + index + "]']")[0]);
    inputField.val((Math.floor(value.weapon * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='shield[" + index + "]']")[0]);
    inputField.val((Math.floor(value.shield * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='armor[" + index + "]']")[0]);
    inputField.val((Math.floor(value.armor * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='cargo[" + index + "]']")[0]);
    inputField.val((Math.floor(value.cargo * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='speed[" + index + "]']")[0]);
    inputField.val((Math.floor(value.speed * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='fuel[" + index + "]']")[0]);
    inputField.val((Math.floor(value.fuel * 10000) / 100).toFixed(2));
  });
  inputField = $(fleetSection.find(".technology-fullrow input[name='classBonus[1]']")[0]);
  inputField.val((Math.floor(jsonObj.bonuses.characterClassBooster[1] * 10000) / 100).toFixed(2));
  inputField = $(fleetSection.find(".technology-fullrow input[name='classBonus[2]']")[0]);
  inputField.val((Math.floor(jsonObj.bonuses.characterClassBooster[2] * 10000) / 100).toFixed(2));
  inputField = $(fleetSection.find(".technology-fullrow input[name='classBonus[3]']")[0]);
  inputField.val((Math.floor(jsonObj.bonuses.characterClassBooster[3] * 10000) / 100).toFixed(2));
  inputField = $(fleetSection.find("fleetspeed-section input[value='" + jsonObj.fleetspeed + "']")[0]);
  inputField.prop('checked', true);
  let coords = {};

  if (typeof jsonObj.coords == 'object') {
    coords[0] = jsonObj.coords.galaxy;
    coords[1] = jsonObj.coords.system;
    coords[2] = jsonObj.coords.position;
  } else {
    coords = jsonObj.coords.split(':');
  }

  $(fleetSection.find("coordinates-section input[name='galaxy']")[0]).val(coords[0]);
  $(fleetSection.find("coordinates-section input[name='system']")[0]).val(coords[1]);
  $(fleetSection.find("coordinates-section input[name='position']")[0]).val(coords[2]);

  if (isBaseDefender === true) {
    fleetSection = $("combatsim-section[base-defender] fleet-content");
    $.each(jsonObj.resources, function (index, value) {
      inputField = $(fleetSection.find(".resource-row input[name='resource[" + index + "]']")[0]);
      inputField.val(value);
    });
    $.each(jsonObj.ships, function (index, value) {
      inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
      inputField.val(value.amount);
    });
    $.each(jsonObj.defenses, function (index, value) {
      inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
      inputField.val(value.amount);
      inputField = $(fleetSection.find(".technology-fullrow input[name='weapon[" + index + "]']")[0]);
      inputField.val((Math.floor(value.weapon * 10000) / 100).toFixed(2));
      inputField = $(fleetSection.find(".technology-fullrow input[name='shield[" + index + "]']")[0]);
      inputField.val((Math.floor(value.shield * 10000) / 100).toFixed(2));
      inputField = $(fleetSection.find(".technology-fullrow input[name='armor[" + index + "]']")[0]);
      inputField.val((Math.floor(value.armor * 10000) / 100).toFixed(2));
    });
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[11112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.lifeformProtection * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[12112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.spaceDockExtender * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[13112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.recycleAttackerFleet * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='special[14112]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.moonChanceIncrease * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='denCapacity[22]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.denCapacity.metal * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='denCapacity[23]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.denCapacity.crystal * 10000) / 100).toFixed(2));
    inputField = $(fleetSection.find(".technology-fullrow input[name='denCapacity[24]']")[0]);
    inputField.val((Math.floor(jsonObj.bonuses.denCapacity.deuterium * 10000) / 100).toFixed(2));
    $.each(jsonObj.missiles, function (index, value) {
      inputField = $(fleetSection.find(".technology-row input[name='amount[" + index + "]']")[0]);
      inputField.val(value.amount);
    });
  }

  simChanged(fleetSection);
}

function clearPlayer(obj) {
  let participantId = $(obj).data('participantId');
  let attackType = $(obj).data('attackType');
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] fleetspeed-section input").prop('checked', false);
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] fleetspeed-section input[value='10']").prop('checked', true);
  let fleetSection = $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "]");
  changeClass(fleetSection.find('characterclass-icon'), characterClassArr[0], 'characterclass');
  changeClass(fleetSection.find('allianceclass-icon'), allianceClassArr[0], 'allianceclass');
  fleetSection.find("research-section input").val('');
  fleetSection.find("ship-section input").val('');
  fleetSection.find("defense-section input").val('');
  fleetSection.find("coordinates-section input").val('');
  fleetSection.find("lifeform-data input").val('');
  simChanged(obj);
}

function clearTechnologies(obj) {
  let participantId = $(obj).data('participantId');
  let attackType = $(obj).data('attackType');
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] ship-section input").val('');
  $("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "] defense-section input").val('');
  simChanged(obj);
}

function expandLifeforms(obj) {
  let combatsimSection = $(obj).closest("combatsim-section");

  if (combatsimSection.attr("show-lifeform") === "1") {
    combatsimSection.attr("show-lifeform", "0");
  } else {
    combatsimSection.attr("show-lifeform", "1");
  }
}

function showSpaceObjectSelection(obj) {
  let basicData = $($(obj).closest("basic-data")[0]);
  let togglePanel = basicData.find('.js_togglePanel');
  togglePanel.toggle();
}

function selectSpaceObject(obj) {
  let currentTarget = $(obj);
  let basicData = currentTarget.closest("basic-data");
  basicData.find('.toggleLink').attr('data-selected-planetid', currentTarget.data('planetid')).data('selectedPlanetid', currentTarget.data('planetid'));
  basicData.find('.togglePanel').hide();
  basicData.find('.togglePanel li').removeClass('selected');
  basicData.find('.togglePanel ul #' + currentTarget.data('planetid')).addClass('selected');
  basicData.find('.toggleLink').html(currentTarget.html());
}

function loadPlanetInfo(obj) {
  let loadDataSection = $(obj).closest("div.selectWrapper");
  let inputField = loadDataSection.find(".toggleLink").first();
  let attackType = $(obj).data('attackType');
  let isBaseDefender = attackType === 2 && $(obj).data('participantId') === $('fleet-content[data-attack-type=2]').first().data('participantId');
  loadPlanetAction(inputField.data('selectedPlanetid'), $(obj), isBaseDefender, attackType);
  simChanged(obj);
}

function loadInfoParticipant(obj) {
  let loadDataSection = $(obj).closest("div.load_data");
  let inputField = loadDataSection.find("input").first();
  let attackType = inputField.data('attackType');
  let isBaseDefender = attackType === 2 && inputField.data('participantId') === $('fleet-content[data-attack-type=2]').first().data('participantId');

  if (isJsonString(inputField.val())) {
    fillData($(obj).closest("fleet-content"), JSON.parse(inputField.val()), isBaseDefender, attackType);
  } else if (isReportString(inputField.val())) {
    loadSpyReport(inputField.val(), $(obj), isBaseDefender, attackType);
  }
}

function selectCharacterClass(obj) {
  let selection = 'neutral';
  characterClassArr.forEach(characterClass => {
    if (obj.attributes[characterClass]) selection = characterClass;
  });
  changeClass(obj, selection, 'characterclass');
}

function selectAllianceClass(obj) {
  let selection = 'neutral';
  allianceClassArr.forEach(allianceClass => {
    if (obj.attributes[allianceClass]) selection = allianceClass;
  });
  changeClass(obj, selection, 'allianceclass');
}

function switchParticipant(obj) {
  if ($(obj).hasClass('active')) {
    return;
  }

  let attackType = $(obj).data('attackType');
  let participantId = $(obj).data('participantId');
  let combatsimSection = $(obj).closest("combatsim-section");
  $('participant-header[data-attack-type="' + attackType + '"]').removeClass('active');
  $('participant-header[data-attack-type="' + attackType + '"][data-participant-id="' + participantId + '"]').addClass('active');
  $('fleet-content[data-attack-type="' + attackType + '"]:not(fleet-content[base-defender])').hide();
  $('fleet-content[data-attack-type="' + attackType + '"][data-participant-id="' + participantId + '"]').show(); //adjust buttons

  $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
  $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
}

function deleteRequest(obj) {
  let simId = $(obj).data('simulationId');

  if (simId === 0) {
    return;
  }

  let creation = $("single-simulation[data-simulation-id=" + simId + "] .creation").html();
  let target = $("single-simulation[data-simulation-id=" + simId + "] .target span").html();
  let question = combatSimLoca.LOCA_COMBATSIM_DELETE_REQUEST.replace('#date#', creation).replace('#target#', target);
  errorBoxDecision(combatSimLoca.LOCA_COMBATSIM_DELETE, question, jsloca.LOCA_ALL_YES, jsloca.LOCA_ALL_NO, function () {
    deleteSim(simId);
  });
}

function deleteSim(simId) {
  let body = {
    _token: token,
    simId: simId
  };
  $.ajax({
    url: simBackendUrl + '&action=deleteSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        $("combatsim-list single-simulation[data-simulation-id=" + json.simId + "]").remove();
        showNotification(json.message, 'success');

        if (combatSimId === json.simId) {
          combatSimId = 0;
          loadSimDetails();
          $('#deleteCombatPlanning').attr('disabled', true).attr('data-simulation-id', 0).data('simulationId', 0);
          newCombatPlanning();
        }

        if ($("combatsim-list owned-sims single-simulation").length === 0) {
          $("combatsim-list owned-sims").append('<div className="noentries">' + combatSimLoca.LOCA_COMBATSIM_NO_SIMS_FOUND + '</div>');
        }

        $("combatsim-list .entryCount .current").html($("combatsim-list single-simulation").length);
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function saveSimName(obj) {
  let simId = $(obj).data('simulationId');

  if (simId === 0 || simId !== combatSimId) {
    return;
  }

  let simName = $('combatsim-name input[name=simulationName]').val();
  let body = {
    _token: token,
    simId: simId,
    simName: simName
  };
  $.ajax({
    url: simBackendUrl + '&action=saveSimName',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .state span.simName").text(' - ' + json.simData.simName);
        $("combatsim-shortinfo .shortName span").text(json.simData.simName);
        showNotification(json.message, 'success');
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function filterPlayerNames(obj) {
  if ($(obj).val().length >= 3) {
    const filtered = Object.values(playerNames).filter(user => user.name.toLowerCase().includes($(obj).val().toLowerCase())).filter(function (user) {
      if (this.count < 5 && user.id > 0) {
        this.count++;
        return true;
      }

      return false;
    }, {
      count: 0
    });
    showUsers(filtered);
  }
}

function loadSimInfo(obj) {
  let simId = $(obj).data('simulationId');

  if (combatSimChanged === true) {
    let creation = $("single-simulation[data-simulation-id=" + simId + "] .creation").html();
    let target = $("single-simulation[data-simulation-id=" + simId + "] .target span").html();
    let question = combatSimLoca.LOCA_COMBATSIM_UNSAVED.replace('#date#', creation).replace('#target#', target);
    errorBoxDecision(jsloca.LOCA_NOTIFY_WARNING, question, jsloca.LOCA_ALL_YES, jsloca.LOCA_ALL_NO, function () {
      loadSim(simId);
    });
  } else {
    loadSim(simId);
  }
}

function saveRequest() {
  let simId = combatSimId;

  if (combatSimProgress === true) {
    let creation = $("single-simulation[data-simulation-id=" + simId + "] .creation").html();
    let target = $("single-simulation[data-simulation-id=" + simId + "] .target span").html();
    let question = combatSimLoca.LOCA_COMBATSIM_RESULTS_ERASE.replace('#date#', creation).replace('#target#', target);
    errorBoxDecision(jsloca.LOCA_NOTIFY_WARNING, question, jsloca.LOCA_ALL_YES, jsloca.LOCA_ALL_NO, function () {
      saveSim();
    });
  } else {
    saveSim();
  }
}

function saveSim() {
  let completeCombatsSim = $("div#combatsim");
  let fleetContent, participantId, attackType;
  let attackerObj = {},
    defenderObj = {};
  let currentObject;
  let totalShipCount = 0;
  let firstDefender = $(completeCombatsSim.find("combatsim-section[base-defender] fleet-content")[0]);
  let mainDefenderParticipantId = firstDefender.data('participantId');
  firstDefender = $('fleet-content[data-attack-type="2"][data-participant-id="' + mainDefenderParticipantId + '"]:not(fleet-content[base-defender])');

  if ($(firstDefender.find("coordinates-section input[name='galaxy']")[0]).val().length === 0 || $(firstDefender.find("coordinates-section input[name='system']")[0]).val().length === 0 || $(firstDefender.find("coordinates-section input[name='position']")[0]).val().length === 0) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_INVALID_TARGET, 'warning');
    return;
  }

  completeCombatsSim.find("fleet-content").each(function () {
    fleetContent = $(this);
    participantId = fleetContent.data('participantId');

    if (typeof participantId === 'undefined') {
      return;
    }

    attackType = fleetContent.data('attackType');

    if (attackType === 1) {
      currentObject = attackerObj;
    } else {
      currentObject = defenderObj;
    }

    if (!currentObject[participantId]) {
      currentObject[participantId] = {
        resources: {},
        researches: {},
        ships: {},
        defenses: {},
        missiles: {},
        bonuses: {},
        fleetspeed: 10,
        allianceClassId: $(fleetContent.find("basic-data class-selection input.allianceClass")[0]).data('classId'),
        characterClassId: $(fleetContent.find("basic-data class-selection input.characterClass")[0]).data('classId'),
        coords: {
          galaxy: $(fleetContent.find("coordinates-section input[name='galaxy']")[0]).val(),
          system: $(fleetContent.find("coordinates-section input[name='system']")[0]).val(),
          position: $(fleetContent.find("coordinates-section input[name='position']")[0]).val()
        }
      };
    }

    let fleetSpeedElement = $(fleetContent.find("fleetspeed-section")[0]);

    if (fleetSpeedElement.length) {
      currentObject[participantId].fleetspeed = fleetSpeedElement.find("input[name='speed[" + attackType + "][" + participantId + "]']:checked").val();
    }

    let technologyId, classId;
    $(fleetContent.find("research-section")[0]).find("input").each(function () {
      technologyId = $(this).data('technologyId');

      if (technologyId >= 100 && technologyId < 200) {
        currentObject[participantId].researches[technologyId] = parseInt($(this).val().length === 0 ? 0 : $(this).val());
        const characterClassName = findClassName(characterClassArr, currentObject[participantId]['characterClassId']);

        if (characterClassBonuses[characterClassName] && characterClassBonuses[characterClassName][technologyId]) {
          currentObject[participantId].researches[technologyId] = Math.max(0, currentObject[participantId].researches[technologyId] - characterClassBonuses[characterClassName][technologyId]);
        }

        const allianceClassName = findClassName(allianceClassArr, currentObject[participantId]['allianceClassId']);

        if (allianceClassBonuses[allianceClassName] && allianceClassBonuses[allianceClassName][technologyId]) {
          currentObject[participantId].researches[technologyId] = Math.max(0, currentObject[participantId].researches[technologyId] - allianceClassBonuses[allianceClassName][technologyId]);
        }
      }
    });
    let lfData = fleetContent.find("lifeform-data").first();
    $(fleetContent.find("ship-section")[0]).find("input").each(function () {
      technologyId = $(this).data('technologyId');

      if (technologyId >= 200 && technologyId < 300) {
        totalShipCount += parseInt($(this).val().length === 0 ? 0 : $(this).val());
        currentObject[participantId].ships[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val()),
          weapon: lfData.find("input[name='weapon[" + technologyId + "]']").val() / 100,
          shield: lfData.find("input[name='shield[" + technologyId + "]']").val() / 100,
          armor: lfData.find("input[name='armor[" + technologyId + "]']").val() / 100,
          cargo: lfData.find("input[name='cargo[" + technologyId + "]']").val() / 100,
          speed: lfData.find("input[name='speed[" + technologyId + "]']").val() / 100,
          fuel: lfData.find("input[name='fuel[" + technologyId + "]']").val() / 100
        };
      }
    });
    fleetContent.find(".resource-row input").each(function () {
      if ($(this).data('resource')) {
        currentObject[participantId].resources[$(this).data('resource')] = parseInt($(this).val().length === 0 ? 0 : $(this).val());
      }
    });
    lfData.find("characterclass-bonus input").each(function () {
      classId = $(this).data('classId');

      if (classId > 0) {
        currentObject[participantId].bonuses.characterClassBooster = {
          1: parseFloat(lfData.find("input[name='classBonus[1]']").val().length === 0 ? 0 : lfData.find("input[name='classBonus[1]']").val() / 100),
          2: parseFloat(lfData.find("input[name='classBonus[2]']").val().length === 0 ? 0 : lfData.find("input[name='classBonus[2]']").val() / 100),
          3: parseFloat(lfData.find("input[name='classBonus[3]']").val().length === 0 ? 0 : lfData.find("input[name='classBonus[3]']").val() / 100)
        };
      }
    });
    $(fleetContent.find("defense-section")[0]).find("input").each(function () {
      technologyId = $(this).data('technologyId');

      if (technologyId >= 200 && technologyId < 300) {
        totalShipCount += parseInt($(this).val().length === 0 ? 0 : $(this).val());
        currentObject[participantId].ships[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val()),
          weapon: firstDefender.find("lifeform-data input[name='weapon[" + technologyId + "]']").val() / 100,
          shield: firstDefender.find("lifeform-data input[name='shield[" + technologyId + "]']").val() / 100,
          armor: firstDefender.find("lifeform-data input[name='armor[" + technologyId + "]']").val() / 100,
          cargo: firstDefender.find("lifeform-data input[name='cargo[" + technologyId + "]']").val() / 100,
          speed: firstDefender.find("lifeform-data input[name='speed[" + technologyId + "]']").val() / 100,
          fuel: firstDefender.find("lifeform-data input[name='fuel[" + technologyId + "]']").val() / 100
        };
      }

      if (technologyId >= 400 && technologyId < 500) {
        totalShipCount += parseInt($(this).val().length === 0 ? 0 : $(this).val());
        currentObject[participantId].defenses[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val()),
          weapon: lfData.find("input[name='weapon[" + technologyId + "]']").val() / 100,
          shield: lfData.find("input[name='shield[" + technologyId + "]']").val() / 100,
          armor: lfData.find("input[name='armor[" + technologyId + "]']").val() / 100
        };
      }

      if (technologyId >= 500 && technologyId < 600) {
        currentObject[participantId].missiles[technologyId] = {
          amount: parseInt($(this).val().length === 0 ? 0 : $(this).val())
        };
      }

      currentObject[participantId].bonuses.denCapacity = {
        metal: parseFloat(lfData.find("input[name='denCapacity[22]']").val().length === 0 ? 0 : lfData.find("input[name='denCapacity[22]']").val() / 100),
        crystal: parseFloat(lfData.find("input[name='denCapacity[23]']").val().length === 0 ? 0 : lfData.find("input[name='denCapacity[23]']").val() / 100),
        deuterium: parseFloat(lfData.find("input[name='denCapacity[24]']").val().length === 0 ? 0 : lfData.find("input[name='denCapacity[24]']").val() / 100)
      };
      currentObject[participantId].bonuses.lifeformProtection = parseFloat(lfData.find("input[name='special[11112]']").val().length === 0 ? 0 : lfData.find("input[name='special[11112]']").val() / 100);
      currentObject[participantId].bonuses.moonChanceIncrease = parseFloat(lfData.find("input[name='special[12112]']").val().length === 0 ? 0 : lfData.find("input[name='special[12112]']").val() / 100);
      currentObject[participantId].bonuses.recycleAttackerFleet = parseFloat(lfData.find("input[name='special[13112]']").val().length === 0 ? 0 : lfData.find("input[name='special[13112]']").val() / 100);
      currentObject[participantId].bonuses.spaceDockExtender = parseFloat(lfData.find("input[name='special[14112]']").val().length === 0 ? 0 : lfData.find("input[name='special[14112]']").val() / 100);
    });
    let miscSection = $(fleetContent.find("misc-section")[0]);

    if (miscSection.length) {
      currentObject[participantId].engineerActive = $("#square-checkboxEngineer").is(':checked');
      currentObject[participantId].lootFood = $("#square-checkboxFoodLoot").is(':checked');
      currentObject[participantId].lootModifier = $('misc-section input[name=lootModifier]:checked').val();
    }

    if (attackType === 1) {
      attackerObj = currentObject;
    } else {
      defenderObj = currentObject;
    }
  });

  if (Object.keys(attackerObj).length + Object.keys(defenderObj).length > combatSimMaxParticipants) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_PARTICIPANTS.replace("#number#", combatSimMaxParticipants), 'error');
    return;
  }

  if (totalShipCount > combatSimMaxShips) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_SHIPS.replace("#number#", combatSimMaxShips.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".")), 'error');
    return;
  }

  let body = {
    _token: token,
    simId: combatSimId,
    participants: JSON.stringify({
      attacker: attackerObj,
      defender: defenderObj
    })
  };
  $.ajax({
    url: simBackendUrl + '&action=saveSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (typeof json.simData == 'object') {
        combatSimChanged = false;
        let combatSimIdBeforeSave = combatSimId;
        $("gradient-button button#saveCombatPlanning div.emoji").remove();
        $("#saveCombatPlanning").prop('disabled', true);
        showNotification(json.message, 'success'); // update short info

        $('combatsim-shortinfo .shortSimId span').html(json.simData.simId);
        $('combatsim-shortinfo .shortTarget span').html(json.simData.simName + ' ' + json.simData.target);
        $('combatsim-shortinfo .shortAttackerCount span').html(json.simData.attackerCount);
        $('combatsim-shortinfo .shortDefenderCount span').html(json.simData.defenderCount);
        $('combatsim-shortinfo .shortShipCount span').html(json.simData.shipCount);
        combatSimId = json.simData.simId;
        $('#deleteCombatPlanning').attr('data-simulation-id', combatSimId).data('simulationId', combatSimId);

        if (json.simData.isOwner === 0) {
          $('#deleteCombatPlanning').removeAttr('disabled');
          $("#simulateCombatPlanning").removeAttr('disabled');

          if ($("combatsim-list owned-sims .noentries").length === 1) {
            $("combatsim-list owned-sims .noentries").remove();
          }
        } else {
          $("#deleteCombatPlanning").prop('disabled', true);
          $("#simulateCombatPlanning").prop('disabled', true);
        } // update overview


        if ($("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "]").length === 0) {
          if (json.simData.isOwner === 0) {
            $("combatsim-list owned-sims").append(json.simData.singleSimTemplate);
          }
        } else {
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .target span").html(json.simData.target);
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .attackerCount span").html(json.simData.attackerCount);
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .defenderCount span").html(json.simData.defenderCount);
          $("combatsim-list single-simulation[data-simulation-id=" + json.simData.simId + "] .shipCount span").html(json.simData.shipCount);
        }

        $("combatsim-list .entryCount .current").html($("combatsim-list owned-sims single-simulation").length);

        if (combatSimIdBeforeSave !== combatSimId) {
          loadSimDetails();
        }
      }

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');

        if (json.errors[0].error === 280001) {
          newCombatPlanning();
          $("combatsim-list single-simulation[data-simulation-id=" + body.simId + "]").remove();
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function removeCombatSim(simId) {
  if (combatSimId === simId) {
    combatSimId = 0;
    newCombatPlanning();
  }

  $(`combatsim-list single-simulation[data-simulation-id="${simId}"]`).remove();
}

function changeCombatSimState(simId, state) {
  let element = $(`combatsim-section[overview] single-simulation[data-simulation-id='${simId}'] .state .status`);
  let action = $(`combatsim-section[overview] single-simulation[data-simulation-id='${simId}'] sim-actions button.overlay`);
  let shortAction = $('#showCombatResultShortInfo');
  action.hide();

  switch (state) {
    case 1:
      element.text(jsloca.COMBATSIM_PENDING).removeClass('planning done').addClass('pending');
      break;

    case 2:
      element.text(jsloca.COMBATSIM_DONE).removeClass('planning pending').addClass('done');
      action.show();
      shortAction.removeAttr('disabled').attr('data-target', action.data('target'));
      break;

    default:
      element.text(jsloca.COMBATSIM_PLANNING).removeClass('pending done').addClass('planning');
  }
}

function loadSim(simId) {
  let body = {
    _token: token,
    simId: simId
  };
  $.ajax({
    url: simBackendUrl + '&action=loadSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'success') {
        newCombatPlanning(); // update short info

        $('combatsim-shortinfo .shortSimId span').html(json.simData.simId);
        $('combatsim-shortinfo .shortName span').html(json.simData.simName);
        $('combatsim-shortinfo .shortTarget span').html('[' + json.simData.galaxy + ':' + json.simData.system + ':' + json.simData.position + ']');
        $('combatsim-shortinfo .shortAttackerCount span').html(json.simData.attackerCount);
        $('combatsim-shortinfo .shortDefenderCount span').html(json.simData.defenderCount);
        $('combatsim-shortinfo .shortShipCount span').html(json.simData.shipCount);
        combatSimId = json.simData.simId;
        $('#deleteCombatPlanning').removeAttr('disabled').attr('data-simulation-id', combatSimId).data('simulationId', combatSimId);
        let combatSimSection;

        if (json.simData.attackerCount > 1) {
          combatSimSection = $("combatsim-section[data-attack-type=1]").first();
          Object.keys(json.simData.data.attacker).slice(1).forEach(participantId => {
            addParticipant(combatSimSection, participantId);
          });
        }

        if (json.simData.defenderCount > 1) {
          combatSimSection = $("combatsim-section[data-attack-type=2]").first();
          Object.keys(json.simData.data.defender).slice(1).forEach(participantId => {
            addParticipant(combatSimSection, participantId);
          });
        }

        let attackType = 1;
        let isBaseDefender = false;
        Object.keys(json.simData.data.attacker).forEach(index => {
          adjustResearchClassBonuses(json.simData.data.attacker[index]);
          fillData($("fleet-content[data-participant-id=" + index + "][data-attack-type=1]").first(), json.simData.data.attacker[index], isBaseDefender, attackType);
        });
        attackType = 2;
        isBaseDefender = true;
        Object.keys(json.simData.data.defender).forEach(index => {
          adjustResearchClassBonuses(json.simData.data.defender[index]);
          const element = json.simData.data.defender[index];

          if (isBaseDefender === true) {
            index = 0;

            if (element.engineerActive === true) {
              $("#square-checkboxEngineer").attr('checked', true);
            } else {
              $("#square-checkboxEngineer").removeAttr('checked');
            }

            if (element.lootFood === true) {
              $("#square-checkboxFoodLoot").attr('checked', true);
            } else {
              $("#square-checkboxFoodLoot").removeAttr('checked');
            }

            $("fleet-content[base-defender] misc-section input[name='lootModifier']").removeAttr('checked');
            $("#round-radioLootModifier" + Math.floor((element.lootModifier - 0.25) / 0.25)).attr('checked', true);
          }

          fillData($("fleet-content[data-participant-id=" + index + "][data-attack-type=2]").first(), element, isBaseDefender, attackType);
          isBaseDefender = false;
        });
        combatSimChanged = false;
        $("gradient-button button#saveCombatPlanning div.emoji").remove();

        if (parseInt(json.simData.type) === 0) {
          $("#deleteCombatPlanning").removeAttr('disabled');

          if (json.simStateProgress === true) {
            $("#simulateCombatPlanning").prop('disabled', true);
          } else {
            $("#simulateCombatPlanning").removeAttr('disabled');
          }
        } else {
          $("#deleteCombatPlanning").prop('disabled', true);
          $("#simulateCombatPlanning").prop('disabled', true);
        }

        $("#saveCombatPlanning").prop('disabled', true);
        loadSimDetails();
        showNotification(json.message, 'success');
      } else {
        showNotification(json.errors[0].message, 'error');

        if (json.errors[0].error === 280001) {
          newCombatPlanning();
          $("combatsim-list single-simulation[data-simulation-id=" + simId + "]").remove();
        }
      }
    },
    error: function () {
      showNotification(combatSimLoca.LOCA_ERROR_DEFAULT, 'error');
    }
  });
}

function addParticipant(combatsimSection, participantId = null) {
  let attackType = combatsimSection.data('attackType');
  combatsimSection.attr('show-lifeform', '0');
  combatsimSection.find("participants-headline").show();
  combatsimSection.find(".removeParticipantBtn").removeClass('disabled');

  if (participantId === null) {
    participantId = combatsimSection.find("participants-headline participant-header").last().data('participantId') + 1;
  }

  if ($("participant-header").length >= combatSimMaxParticipants) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_PARTICIPANTS.replace("#number#", combatSimMaxParticipants), 'error');
    return;
  } // handle participants


  $(combatsimSection.find("participant-header")).removeClass('active');
  let newParticipant = [{
    attackType: attackType,
    participantId: participantId
  }].map(participantHeaderTemplate).join('');
  let cloneParticipant = combatsimSection.find("participants-headline participant-header").last().clone(true);
  cloneParticipant.attr('data-participant-id', $(newParticipant).data('participantId')).data('participantId', $(newParticipant).data('participantId')).attr('data-attack-type', $(newParticipant).data('attackType')).data('attackType', $(newParticipant).data('attackType')).addClass('active').html($(newParticipant).html()).insertAfter(combatsimSection.find("participants-headline participant-header").last()); // handle new fleet

  let newFleetSection = [{
    attackType: attackType,
    participantId: participantId
  }].map(fleetContentTemplate).join('');

  if (attackType === 2) {
    newFleetSection = newFleetSection.replace(/tabindex=\"(\d.*?)\"/g, function (i, match) {
      return "tabindex=\"" + (parseInt(match) + 200) + "\"";
    });
  }

  let cloneFleet = combatsimSection.find("fleet-content").last().clone(true);
  let newElement = $(newFleetSection);
  $(combatsimSection.find("fleet-content")).hide();
  newElement.find("lifeform-data technology-icon[solarsatellite]").closest('div.technology-fullrow').hide();
  newElement.find("lifeform-data technology-icon[resbuggy]").closest('div.technology-fullrow').hide();
  cloneFleet.attr('data-participant-id', newElement.data('participantId')).data('participantId', newElement.data('participantId')).attr('data-attack-type', newElement.data('attackType')).data('attackType', newElement.data('attackType')).html(newElement.html()).show().insertAfter(combatsimSection.find("fleet-content").last());
  combatsimSection.find("participants-headline participant-header p").each(function (index, element) {
    $(element).html(index + 1);
  }); //adjust buttons

  $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
  $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', participantId).data('participantId', participantId).attr('data-attack-type', attackType).data('attackType', attackType);
  simChanged(combatsimSection);
}

function newCombatPlanning() {
  let participantId = 0,
    attackType;
  let completeCombatsSim = $("div#combatsim");
  completeCombatsSim.find("combatsim-section:not(combatsim-section[base-defender]):not(combatsim-section[overview])").each((index, element) => {
    const combatsimSection = $(element);
    combatsimSection.attr('show-lifeform', '0');
    attackType = $(combatsimSection.find("thick-headline-background")[0]).data('attackType'); // remove header

    combatsimSection.find("participants-headline participant-header").remove();
    let newParticipant = [{
      attackType: attackType,
      participantId: participantId
    }].map(participantHeaderTemplate).join('');
    combatsimSection.find("participants-headline").hide().append(newParticipant);
    combatsimSection.find("participants-headline participant-header p").each(function (index, element) {
      $(element).html(index + 1);
    }); // remove fleet sections

    let newFleetSection = [{
      attackType: attackType,
      participantId: participantId
    }].map(fleetContentTemplate).join('');

    if (attackType === 2) {
      newFleetSection = newFleetSection.replace(/tabindex=\"(\d.*?)\"/g, function (i, match) {
        return "tabindex=\"" + (parseInt(match) + 200) + "\"";
      });
    }

    combatsimSection.find("fleet-content").remove();
    let newElement = $(newFleetSection);

    if (attackType !== 2) {
      newElement.find("lifeform-data technology-icon[solarsatellite]").closest('div.technology-fullrow').hide();
      newElement.find("lifeform-data technology-icon[resbuggy]").closest('div.technology-fullrow').hide();
    }

    newElement.insertBefore(combatsimSection.find("fleet-section-clear")); //adjust buttons

    $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', 0).data('participantId', 0).attr('data-attack-type', attackType).data('attackType', attackType);
    $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', 0).data('participantId', 0).attr('data-attack-type', attackType).data('attackType', attackType);
  });
  completeCombatsSim.find("fleet-content[base-defender] misc-section input").removeAttr('checked');
  completeCombatsSim.find("fleet-content[base-defender] misc-section #round-radioLootModifier2").attr('checked', true);
  completeCombatsSim.find("combatsim-section[base-defender] basic-data .resource-row input").val('');
  completeCombatsSim.find("combatsim-section[base-defender] basic-data defense-section input").val('');
  completeCombatsSim.find("combatsim-section[base-defender] lifeform-data input").val('');
  completeCombatsSim.find("combatsim-section[base-defender] lifeform-data").hide();
  completeCombatsSim.find("combatsim-section[base-defender]").attr('show-lifeform', '0');
  combatSimChanged = false;
  $("gradient-button button#saveCombatPlanning div.emoji").remove();
  combatSimId = 0;
  loadSimDetails();
  $('#deleteCombatPlanning').attr('disabled', true).attr('data-simulation-id', 0).data('simulationId', 0);
  $("combatsim-shortinfo div > span").html('-');
  $('#showCombatResultShortInfo').prop('disabled', true).attr('data-target', '');
  $("#saveCombatPlanning").prop('disabled', true);
  $("#simulateCombatPlanning").prop('disabled', true);
  $(".removeParticipantBtn").addClass('disabled');
}

function resetAnim(obj) {
  let currentTarget = $(obj);
  currentTarget.find('.togglePanel').hide();
  currentTarget.find('class-selection input').prop('checked', false);
}

function invitePlayerToSim(obj) {
  let simId = $(obj).data('simulationId');
  let playerId = $(obj).data('playerId');

  if ($("shared-participant").length >= combatSimMaxParticipants) {
    showNotification(combatSimLoca.LOCA_COMBATSIM_TOO_MUCH_PARTICIPANTS.replace("#number#", combatSimMaxParticipants), 'error');
    return;
  }

  if (combatSimId !== 0 && simId === combatSimId) {
    let body = {
      _token: token,
      simId: simId,
      playerId: playerId
    };
    $.ajax({
      url: simBackendUrl + '&action=invitePlayer',
      data: body,
      type: "POST",
      dataType: "json",
      success: function (json) {
        token = json.newAjaxToken;

        if (json.status === 'failure') {
          showNotification(json.errors[0].message, 'error');
          return;
        }

        if (json.status === 'success') {
          showNotification(json.message, 'success');
          loadSimDetails();
        }
      }
    });
  }
}

function removeParticipant(obj) {
  let simId = $(obj).data('simulationId');
  let playerId = $(obj).data('playerId');

  if (combatSimId !== 0 && simId === combatSimId) {
    let body = {
      _token: token,
      simId: simId,
      playerId: playerId
    };
    $.ajax({
      url: simBackendUrl + '&action=removePlayer',
      data: body,
      type: "POST",
      dataType: "json",
      success: function (json) {
        token = json.newAjaxToken;

        if (json.status === 'failure') {
          showNotification(json.errors[0].message, 'error');
          return;
        }

        if (json.status === 'success') {
          showNotification(json.message, 'success');
          loadSimDetails();
        }
      }
    });
  }
}

function loadSimDetails() {
  if (combatSimId === 0) {
    $("fleet-content[siminfo]").html('<div class="noentries">' + combatSimLoca.LOCA_COMBATSIM_NO_SIMS_FOUND + '</div>');
  } else {
    let body = {
      _token: token,
      simId: combatSimId
    };
    $.ajax({
      url: simInfoUrl,
      data: body,
      type: "POST",
      dataType: "json",
      success: function (json) {
        token = json.newAjaxToken;
        $("fleet-content[siminfo]").html(json.content[json.target]);
        updateSimShortInfo($('combatsim-intro combatsim-shortinfo'));

        if (combatSimProgress) {
          let action = $(`combatsim-section[overview] single-simulation[data-simulation-id='${combatSimId}'] sim-actions button.overlay`);
          let shortAction = $('#showCombatResultShortInfo');
          shortAction.removeAttr('disabled').attr('data-target', action.data('target'));
        }
      }
    });
  }
}

function updateSimShortInfo(element) {
  if (!element || !element.length) {
    return;
  }

  $('combatsim-shortinfo .shortSimId span').text(element.find('.shortSimId span').first().text());
  $('combatsim-shortinfo .shortTarget span').text(element.find('.shortTarget span').first().text());
  $('combatsim-shortinfo .shortAttackerCount span').text(element.find('.shortAttackerCount span').first().text());
  $('combatsim-shortinfo .shortDefenderCount span').text(element.find('.shortDefenderCount span').first().text());
  $('combatsim-shortinfo .shortShipCount span').text(element.find('.shortShipCount span').first().text());
}

function joinCombatSim(simId, playerId) {
  let body = {
    _token: token,
    simId: simId,
    playerId: playerId
  };
  $.ajax({
    url: simBackendUrl + '&action=joinSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        showNotification(json.message, 'success');
        window.open(combatSimUrl);
      }
    },
    error: function () { }
  });
}

function startSimulation(obj) {
  let body = {
    _token: token,
    simId: combatSimId
  };
  $.ajax({
    url: simBackendUrl + '&action=startSim',
    data: body,
    type: "POST",
    dataType: "json",
    success: function (json) {
      token = json.newAjaxToken;

      if (json.status === 'failure') {
        showNotification(json.errors[0].message, 'error');
        return;
      }

      if (json.status === 'success') {
        loadSimDetails();
        $("#simulateCombatPlanning").prop('disabled', true);
        showNotification(json.message, 'success');
      }
    },
    error: function () { }
  });
}

$(function () {
  $('thick-headline-background .minimizeBtn').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();

    if ($(event.currentTarget).hasClass('minimized')) {
      $(event.currentTarget).removeClass('minimized').html('&#128469;&#xFE0E;');
      $("combatsim-section[overview] combatsim-list").show();
      $("combatsim-section[overview] combatsim-shortinfo").show();
      $("combatsim-section[overview] combatsim-actions").removeAttr('style');
      $("combatsim-section[overview]").removeAttr('minimized');
    } else {
      $(event.currentTarget).addClass('minimized').html('&#128470;&#xFE0E;');
      $("combatsim-section[overview] combatsim-list").hide();
      $("combatsim-section[overview] combatsim-shortinfo").hide();
      $("combatsim-section[overview] combatsim-actions").css('flex-direction', 'row').css('width', '100%');
      $("combatsim-section[overview]").attr('minimized', true);
    }
  });
  $('thick-headline-background .addParticipantBtn').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
    let combatsimSection = $($(event.currentTarget).closest("combatsim-section")[0]);
    addParticipant(combatsimSection);
  });
  $('thick-headline-background .removeParticipantBtn').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
    let attackType = $(event.currentTarget).closest('thick-headline-background').data('attackType');
    let combatsimSection = $(event.currentTarget).closest("combatsim-section");

    if (combatsimSection.find("participant-header").length === 1) {
      return;
    }

    let currentActive = combatsimSection.find("participant-header.active").first();
    let participantId = currentActive.data('participantId');
    const sectionToRemove = combatsimSection.find("fleet-content[data-participant-id=" + participantId + "][data-attack-type=" + attackType + "]");
    const previousCoords = {
      galaxy: sectionToRemove.find("coordinates-section input[name='galaxy']").first().val(),
      system: sectionToRemove.find("coordinates-section input[name='system']").first().val(),
      position: sectionToRemove.find("coordinates-section input[name='position']").first().val()
    };
    sectionToRemove.remove();
    currentActive.remove();
    combatsimSection.find("participants-headline participant-header p").each(function (index, element) {
      $(element).html(index + 1);
    });
    let newActive = combatsimSection.find("fleet-content").first().data('participantId');
    combatsimSection.find("fleet-content[data-participant-id=" + newActive + "][data-attack-type=" + attackType + "]").show();
    combatsimSection.find("participants-headline participant-header[data-participant-id=" + newActive + "][data-attack-type=" + attackType + "]").addClass('active').show();

    if (combatsimSection.find("participant-header").length === 1) {
      combatsimSection.find("participants-headline").hide();
      combatsimSection.find(".removeParticipantBtn").addClass('disabled');
    } //adjust buttons


    $(combatsimSection.find("fleet-section-clear .clearPlayer")).attr('data-participant-id', newActive).data('participantId', newActive).attr('data-attack-type', attackType).data('attackType', attackType);
    $(combatsimSection.find("fleet-section-clear .clearTechnologies")).attr('data-participant-id', newActive).data('participantId', newActive).attr('data-attack-type', attackType).data('attackType', attackType); //adjust base defender

    let firstDefender = $("fleet-content[data-attack-type=2]:not(fleet-content[base-defender])").first();
    firstDefender.find("lifeform-data technology-icon[solarsatellite]").closest('div.technology-fullrow').show();
    firstDefender.find("lifeform-data technology-icon[resbuggy]").closest('div.technology-fullrow').show();
    let coordsGalaxy = firstDefender.find("coordinates-section input[name='galaxy']").first();
    let coordsSystem = firstDefender.find("coordinates-section input[name='system']").first();
    let coordsPosition = firstDefender.find("coordinates-section input[name='position']").first();

    if (coordsGalaxy.val() === '' || coordsSystem.val() === '' || coordsPosition.val() === '') {
      coordsGalaxy.val(previousCoords.galaxy);
      coordsSystem.val(previousCoords.system);
      coordsPosition.val(previousCoords.position);
    }

    $("fleet-content[base-defender]").attr('data-participant-id', firstDefender.data('participantId')).data('participantId', firstDefender.data('participantId'));
    simChanged(combatsimSection);
  });
  $('gradient-button #newCombatPlanning').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
    newCombatPlanning();
  });
  $('gradient-button #saveCombatPlanning').on("click", function (event) {
    event.preventDefault();
    event.stopPropagation();
  });
});
$(document).ready(function () {
  let params = new URL(document.location).searchParams;
  let reportHash = params.get('reportHash');

  if (reportHash) {
    loadSpyReport(reportHash, $("fleet-content[data-participant-id=0][data-attack-type=2] .loadInfoParticipant"), true, 2);
  }
});

