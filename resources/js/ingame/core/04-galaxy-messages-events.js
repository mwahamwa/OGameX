function sendShips(order, galaxy, system, planet, planettype, shipCount, additionalParams) {
  if (shipsendingDone == 1) {
    shipsendingDone = 0;
    params = {
      mission: order,
      galaxy: galaxy,
      system: system,
      position: planet,
      type: planettype,
      shipCount: shipCount,
      _token: token
    };

    if (additionalParams && typeof additionalParams === 'object') {
      Object.keys(additionalParams).map(key => {
        if (!params[key]) {
          params[key] = additionalParams[key];
        }
      });
    }

    $.ajax(miniFleetLink, {
      data: params,
      dataType: "json",
      type: "POST",
      success: function (data) {
        token = data.newAjaxToken;
        updateOverlayToken('phalanxSystemDialog', data.newAjaxToken);
        updateOverlayToken('phalanxDialog', data.newAjaxToken);
        getAjaxEventbox();
        displayMiniFleetMessage(data.response);
        refreshFleetEvents(true);
      }
    });
  }
}

function sendShipsWithPopup(order, galaxy, system, planet, planettype, shipCount) {
  params = {
    mission: order,
    galaxy: galaxy,
    system: system,
    position: planet,
    type: planettype,
    shipCount: shipCount,
    _token: token
  };
  $.ajax(miniFleetLink, {
    data: params,
    dataType: "json",
    type: "POST",
    success: function (data) {
      token = data.newAjaxToken;
      updateOverlayToken('phalanxSystemDialog', data.newAjaxToken);
      updateOverlayToken('phalanxDialog', data.newAjaxToken);

      if (data.response.success) {
        fadeBox(data.response.message + ' ' + data.response.coordinates.galaxy + ":" + data.response.coordinates.system + ":" + data.response.coordinates.position, !data.response.success);
      } else {
        fadeBox(data.response.message, true);
      }
    }
  });
}

function outlawWarning(order, galaxy, system, planet, planettype, shipCount, callbackFunction) {
  if (typeof callbackFunction != 'function') {
    if (order == constants.espionage) {
      callbackFunction = sendEspionageProbes;
    } else if (order == constants.missleattack) {
      callbackFunction = openMissleLaunchBox;
    }
  }

  if (showOutlawWarning) {
    errorBoxDecision(LocalizationStrings.attention, LocalizationStrings.outlawWarning, LocalizationStrings.yes, LocalizationStrings.no, callbackFunction);
  } else {
    callbackFunction();
  }

  function sendEspionageProbes() {
    sendShips(order, galaxy, system, planet, planettype, shipCount);
  }

  function openMissleLaunchBox() {
    openOverlay(missleAttackLink + '&galaxy=' + galaxy + '&system=' + system + '&position=' + planet + '&type=' + planettype, {
      modal: true,
      title: loca.LOCA_FLEET_MISSILEATTACK || 'Missile Attack'
    });
  }
}

function initThousandSeparator() {
  $('.checkThousandSeparator').each(function (e) {
    formatNumber(this, this.value);
  }).on('keydown', function (event) {
    var range = $(this).getSelection();

    if (range.length === 0) {
      var text = $(this).val();

      if (event.which === 8 && text.substr(range.start - 1, 1) === LocalizationStrings['thousandSeperator']) {
        range.start -= 1;
        range.end -= 1;
        $(this).setSelection(range);
      }

      if (event.which === 46 && text.substr(range.start, 1) === LocalizationStrings['thousandSeperator']) {
        range.start += 1;
        range.end += 1;
        $(this).setSelection(range);
      }
    }
  }).on('keyup', function (event) {
    formatNumber(this, this.value);
  });
}

var speedingUpBuildListEntry = false; // overall index page

function initIndex() {
  initConnectionErrorFunction();
  timerHandler.appendCallback(function () {
    localTime = new Date();
    serverTime = new Date(localTime.valueOf() + timeDiff);
    $('.OGameClock').html(getFormatedDate(serverTime.getTime(), '[d].[m].[Y] <span>[H]:[i]:[s]</span>'));
  });
  $('select').ogameDropDown();
  $('#planet .slot').hover(function () {
    $(this).addClass('slot-hover');
  }, function () {
    $(this).removeClass('slot-hover');
  });
  $('#eventboxFilled').hover(function () {
    $(this).addClass('eventboxHover');
  }, function () {
    $(this).removeClass('qeventboxHover');
  });
  $(document).undelegate('a.build-faster', 'click').delegate('a.build-faster', 'click', function () {
    var $thisObj = $(this);
    var currentDm = typeof darkMatter !== 'undefined' ? darkMatter : (window.darkMatter || 0);
    var buildPrice = getFastBuildPrice($thisObj) || 0;

    if (currentDm < buildPrice) {
      errorBoxDecision(LocalizationStrings.error || 'Error', LocalizationStrings.errorNotEnoughDM || 'Not enough Dark Matter', LocalizationStrings.yes || 'Yes', LocalizationStrings.no || 'No', redirectPremium);
      return;
    }

    if (speedingUpBuildListEntry) {
      return;
    }

    speedingUpBuildListEntry = true;
    var referrerPage = (typeof $ !== 'undefined' && $.deparam && $.deparam.querystring) ? $.deparam.querystring().page : '';
    var noticeText = getOverlayText($thisObj) || (typeof questionbuilding !== 'undefined' ? questionbuilding : '');
    var csrf = typeof token !== 'undefined' ? token : (window.token || $('meta[name="csrf-token"]').attr('content'));

    errorBoxDecision(LocalizationStrings.notice || LocalizationStrings.attention || 'Caution', noticeText, LocalizationStrings.yes || 'Yes', LocalizationStrings.no || 'No', function () {
      $.ajax({
        url: $thisObj.attr('rel'),
        data: {
          ajax: 1,
          _token: csrf,
          referrerPage: referrerPage
        },
        type: "POST",
        dataType: "json",
        error: function () {
          fadeBox(LocalizationStrings['error'] || 'Error', true);
          $thisObj.addClass('disabled');
          speedingUpBuildListEntry = false;
        },
        success: function (data) {
          if (data.newAjaxToken) {
            token = data.newAjaxToken;
            window.token = data.newAjaxToken;
          }

          if (data.error) {
            fadeBox(data.message, true);
            $thisObj.addClass('disabled');
            speedingUpBuildListEntry = false;
          } else {
            location.href = getRedirectLink();
          }
        }
      });
      return false;
    }, function () {
      speedingUpBuildListEntry = false;
    });
  }) // detail slides
    .undelegate('.slideIn', 'click').delegate('.slideIn', 'click', function () {
      $(".slideIn").removeClass("active");
      var id = $(this).attr("ref");
      $("a[ref='" + id + "']").addClass("active");
      Tipped.hideAll();
      $('html, body').animate({
        scrollTop: 0
      }, 500);
      gfSlider.slideIn(getElementByIdWithCache("detail"), id);
    }).undelegate('a.close_details', 'click').delegate('a.close_details', 'click', function () {
      if (window.gfSlider !== undefined) {
        gfSlider.hide(getElementByIdWithCache('detail'));
      }
    });
  $("#banner_skyscraper a.close_details").click(function () {
    changeSetting("hideBanner", $(this).attr("ref"), function () {
      $("#banner_skyscraper").remove();
    });
  });
  var wreckfield = $("#wreckFieldCountDown");

  if (wreckfield) {
    new simpleCountdown(wreckfield, wreckfield.data('duration'), null);
  }

  initHideElements();
  initOverlays();
  initThousandSeparator();
  initTooltips();
  initPlanetSorting(); // for Tablets only

  initRetinaImages(); //just during the birthday events

  initBDayEventHints();
}

function initPlanetSorting() {
  $("#planetList.sortable").sortable({
    start: function () {
      Tipped.hideAll();
    },
    stop: function () {
      Tipped.hideAll();
      changeSetting('customPlanetOrder', $(this).sortable('toArray'));
    }
  });

  if ($('.lockPlanets').hasClass('closed')) {
    $("#planetList.sortable").sortable('disable');
  }

  $('.lockPlanets').unbind('click').bind('click', function () {
    var $thisObj = $(this);
    changeSetting('planetOrderLocked', $thisObj.hasClass('open') ? 1 : 0, function () {
      var text;

      if ($thisObj.hasClass('open')) {
        $thisObj.removeClass('open').addClass('closed');
        $("#planetList.sortable").sortable('disable');
        text = LocalizationStrings.planetOrder.unlock;
      } else {
        $thisObj.removeClass('closed').addClass('open');
        $("#planetList.sortable").sortable('enable');
        text = LocalizationStrings.planetOrder.lock;
      }

      changeTooltip($thisObj, text);
    });
  });
}

function initHideElements() {
  $(document).undelegate('html', 'touchstart.hideElem click.hideElem').delegate('html', 'touchstart.hideElem click.hideElem', function (e) {
    e.stopPropagation();

    if ($(this).data('noclick')) {
      return;
    }

    if (isMobile) {
      var targetTagName = e.target.tagName.toUpperCase();

      if (!(targetTagName === 'TEXTAREA' || targetTagName === 'INPUT' || targetTagName === 'SELECT')) {
        document.activeElement.blur();
      }

      if (!$(e.target).parents('.markItUpHeader ul').length) {
        $('.markItUpHeader ul ul').hide();
      }
    } else {
      if ($(e.target).parents('.ui-dialog').length || $(e.target).parents('.tpd-tooltip').length) {
        // don't hide overlays when click was inside overlay itself or a tooltip
        // (tooltips might be part of the overlay even though they're technically located outside)
        return;
      }

      var $overlayDivs = $('.overlayDiv');

      if (typeof $overlayDivs.data('uiDialog') != "undefined") {
        // schliesse auch die Dropdowns sofern vorhanden
        var dropDowns = $overlayDivs.find('.markItUpDropMenu[id]');

        for (var i = 0; i < dropDowns.length; ++i) {
          var $innerUl = $('body>ul[rel=' + dropDowns[i].id + ']');
          $innerUl.hide();
        }

        $overlayDivs.dialog('close');

        if ($("#FederationLayer").length > 0) {
          $("#FederationLayer").remove();
        }
      }
    }
  });
}

function initJumpgate() {
  $('select').ogameDropDown();
  $(".list tr:even").addClass("alt");
  $(document).undelegate('#jumpgateForm .ship_input_row .textinput', 'keyup change input').delegate('#jumpgateForm .ship_input_row .textinput', 'keyup change input', function () {
    checkIntInput(this, 0, $(this).attr('rel'));
  }).undelegate('#jumpgateForm .ship_input_row .textinput', 'focus').delegate('#jumpgateForm .ship_input_row .textinput', 'focus', function () {
    if ($.isNumeric($(this).val()) === false) {
      $(this).val("");
    } else {
      $(this).select();
    }
  });
  $('#jumpgate .answerHeadline, .js_openStandardMoonMenu').click(function () {
    if (!player.hasCommander) {
      errorBoxNotify(LocalizationStrings.error, translation.changeSettingOnlyWithCommander, LocalizationStrings.ok, null, false);
    } else {
      $('#jumpgate').find('.answerHeadline').toggleClass('open');
      $('.thirdCol').toggleClass('hidden');
    }
  });
  $('.js_executeJumpButton').click(function () {
    var selectedMoon = $('#jumpgateForm').find('select[name="targetSpaceObjectId"]').val();
    window.jumpGateTargetId = selectedMoon;

    if (selectedMoon != 0) {
      var noShipsSelected = true;
      $('.ship_selection_table input').each(function () {
        if ($(this).val() > 0) {
          noShipsSelected = false;
        }
      });

      if (!noShipsSelected) {
        ajaxFormSubmit('jumpgateForm', $(this).attr('data-url'), jumpgateDone);
      } else {
        fadeBox(translation.noShipsWereSelected, true);
      }
    } else {
      fadeBox(translation.validTargetNeeded, true);
    }
  });
}

function jumpgateDone(data) {
  var data = $.parseJSON(data);

  if (data["status"]) {
    planet = data["targetMoon"];
    $('.overlayDiv').dialog('destroy');
  }

  errorBoxAsArray(data["errorbox"]);

  if (typeof data.newAjaxToken != 'undefined') {
    setNewTokenData(data.newAjaxToken);
  }
}

function jumpgateDefaultTargetSelectionCallback(data) {
  var data = $.parseJSON(data);

  if (data["status"]) {
    token = data.token;
    $('#jumpgateForm').find('input[name="token"]').val(data.token);
    var targetSelect = $('#jumpgateForm').find('select[name="targetSpaceObjectId"]');
    targetSelect.find('option').removeAttr('selected');
    var optionNode = targetSelect.find('option[value="' + data["targetMoon"] + '"]');

    if (optionNode.length) {
      optionNode.attr('selected', 'selected');
    } else {
      if (targetSelect.find('option[value="0"]').length == 0) {
        targetSelect.append($(document.createElement('option')).attr('value', 0).attr('selected', 'selected').text('--'));
      } else {
        targetSelect.find('option[value="0"]').attr('selected', 'selected');
      }
    }

    targetSelect.trigger('change'); // not sure if the following is enough to refresh that dropdown

    targetSelect.ogameDropDown('refresh');
  }

  errorBoxAsArray(data["errorbox"]);

  if (typeof data.newAjaxToken != 'undefined') {
    setNewTokenData(data.newAjaxToken);
  }
}

function setNewTokenData(newToken) {
  $('#jumpgateForm input[name="token"]').val(newToken);
  $('#jumpgateDefaultTargetSelectionForm input[name="token"]').val(newToken);
  token = newToken;
}

function openJumpgate() {
  //if($(".ui-dialog #content #jumpgate").length == 0) {
  openOverlay(jumpGateLink, {
    title: jumpGateLoca.LOCA_STATION_JUMPGATE_HEADLINE
  }); //}
}

function redirectLogout() {
  location.href = redirectLogoutLink;
}

function redirectBuyPremium() {
  location.href = redirectPremiumLink;
}

function redirectOverview() {
  location.href = redirectOverviewLink;
}

function redirectSpaceDock() {
  location.href = redirectSpaceDockLink;
}
if (typeof KeyEvent == "undefined") {
  var KeyEvent = {
    DOM_VK_CANCEL: 3,
    DOM_VK_HELP: 6,
    DOM_VK_BACK_SPACE: 8,
    DOM_VK_TAB: 9,
    DOM_VK_CLEAR: 12,
    DOM_VK_RETURN: 13,
    DOM_VK_ENTER: 14,
    DOM_VK_SHIFT: 16,
    DOM_VK_CONTROL: 17,
    DOM_VK_ALT: 18,
    DOM_VK_PAUSE: 19,
    DOM_VK_CAPS_LOCK: 20,
    DOM_VK_ESCAPE: 27,
    DOM_VK_SPACE: 32,
    DOM_VK_PAGE_UP: 33,
    DOM_VK_PAGE_DOWN: 34,
    DOM_VK_END: 35,
    DOM_VK_HOME: 36,
    DOM_VK_LEFT: 37,
    DOM_VK_UP: 38,
    DOM_VK_RIGHT: 39,
    DOM_VK_DOWN: 40,
    DOM_VK_PRINTSCREEN: 44,
    DOM_VK_INSERT: 45,
    DOM_VK_DELETE: 46,
    DOM_VK_0: 48,
    DOM_VK_1: 49,
    DOM_VK_2: 50,
    DOM_VK_3: 51,
    DOM_VK_4: 52,
    DOM_VK_5: 53,
    DOM_VK_6: 54,
    DOM_VK_7: 55,
    DOM_VK_8: 56,
    DOM_VK_9: 57,
    DOM_VK_SEMICOLON: 59,
    DOM_VK_EQUALS: 61,
    DOM_VK_A: 65,
    DOM_VK_B: 66,
    DOM_VK_C: 67,
    DOM_VK_D: 68,
    DOM_VK_E: 69,
    DOM_VK_F: 70,
    DOM_VK_G: 71,
    DOM_VK_H: 72,
    DOM_VK_I: 73,
    DOM_VK_J: 74,
    DOM_VK_K: 75,
    DOM_VK_L: 76,
    DOM_VK_M: 77,
    DOM_VK_N: 78,
    DOM_VK_O: 79,
    DOM_VK_P: 80,
    DOM_VK_Q: 81,
    DOM_VK_R: 82,
    DOM_VK_S: 83,
    DOM_VK_T: 84,
    DOM_VK_U: 85,
    DOM_VK_V: 86,
    DOM_VK_W: 87,
    DOM_VK_X: 88,
    DOM_VK_Y: 89,
    DOM_VK_Z: 90,
    DOM_VK_CONTEXT_MENU: 93,
    DOM_VK_NUMPAD0: 96,
    DOM_VK_NUMPAD1: 97,
    DOM_VK_NUMPAD2: 98,
    DOM_VK_NUMPAD3: 99,
    DOM_VK_NUMPAD4: 100,
    DOM_VK_NUMPAD5: 101,
    DOM_VK_NUMPAD6: 102,
    DOM_VK_NUMPAD7: 103,
    DOM_VK_NUMPAD8: 104,
    DOM_VK_NUMPAD9: 105,
    DOM_VK_MULTIPLY: 106,
    DOM_VK_ADD: 107,
    DOM_VK_SEPARATOR: 108,
    DOM_VK_SUBTRACT: 109,
    DOM_VK_DECIMAL: 110,
    DOM_VK_DIVIDE: 111,
    DOM_VK_F1: 112,
    DOM_VK_F2: 113,
    DOM_VK_F3: 114,
    DOM_VK_F4: 115,
    DOM_VK_F5: 116,
    DOM_VK_F6: 117,
    DOM_VK_F7: 118,
    DOM_VK_F8: 119,
    DOM_VK_F9: 120,
    DOM_VK_F10: 121,
    DOM_VK_F11: 122,
    DOM_VK_F12: 123,
    DOM_VK_F13: 124,
    DOM_VK_F14: 125,
    DOM_VK_F15: 126,
    DOM_VK_F16: 127,
    DOM_VK_F17: 128,
    DOM_VK_F18: 129,
    DOM_VK_F19: 130,
    DOM_VK_F20: 131,
    DOM_VK_F21: 132,
    DOM_VK_F22: 133,
    DOM_VK_F23: 134,
    DOM_VK_F24: 135,
    DOM_VK_NUM_LOCK: 144,
    DOM_VK_SCROLL_LOCK: 145,
    DOM_VK_COMMA: 188,
    DOM_VK_PERIOD: 190,
    DOM_VK_SLASH: 191,
    DOM_VK_BACK_QUOTE: 192,
    DOM_VK_OPEN_BRACKET: 219,
    DOM_VK_BACK_SLASH: 220,
    DOM_VK_CLOSE_BRACKET: 221,
    DOM_VK_QUOTE: 222,
    DOM_VK_META: 224
  };
}

(function ($) {
  $.fn.extend({
    ogameDropDown: function (functionName, preventScrollSelection) {
      if ($("body.showOldDropdowns").length) {
        return this;
      }

      function positionList($ul) {
        var ulHeight = $ul.outerHeight();
        var $dropdown = $('.dropdown.currentlySelected[rel="' + $ul.attr('id') + '"]');

        if ($dropdown.length) {
          var left = Math.min($(window).innerWidth() + $(window).scrollLeft() - $ul.width() - 3, $dropdown.offset().left);
          var top;
          var dropdownTop = Math.ceil($dropdown.offset().top);

          if (dropdownTop + $dropdown.height() + ulHeight + $('#siteFooter').outerHeight() >= $(window).innerHeight() + $(window).scrollTop()) {
            top = dropdownTop - ulHeight + 1;
          } else {
            top = dropdownTop + $dropdown.height() + 1;
          }

          $ul.css('left', left).css('top', top).css('min-width', $dropdown.width());
        }
      }

      var functions = {
        destroy: function () {
          $(this).filter('select.dropdownInitialized').each(function () {
            var $this = $(this);
            $('.dropdown[rel="' + $this.data('dropdownId') + '"]').remove();
            $('ul#' + $this.data('dropdownId')).remove();
            $this.removeClass('dropdownInitialized').data('dropdownId', '').show();
          });
        },
        hide: function () {
          $(this).filter('select.dropdownInitialized').each(function () {
            var $currentlySelected = $('.currentlySelected[rel="' + $(this).data('dropdownId') + '"]');
            $currentlySelected.find('a').removeClass('hover');
            $('.dropdownList#' + $currentlySelected.attr('rel')).hide();
          });
        },
        reposition: function () {
          $(this).filter('select.dropdownInitialized').each(function () {
            positionList($('#' + $(this).data('dropdownId')));
          });
        },
        refresh: function () {
          var selected = $(this).find("option[selected]"); // get selected <option>

          var href = getIEVersion() < 999 ? '#' : 'javascript:void(0);';
          var $currentItem = $('a[class="' + selected.attr('class') + '"][rel="' + $(this).data('dropdownId') + '"]').text(selected.text());
        },
        select: function (value) {
          $(this).find("option").prop("selected", false).removeAttr("selected");

          if (typeof value == 'string' && value.length > 0) {
            // select value and refresh
            let selected = $(this).find("option[value='" + value + "']");

            if (selected.length > 0) {
              selected.prop("selected", true).attr('selected', 'selected');
              functions.refresh.call(this);
              return;
            }
          } // select default value and refesh


          let defaultOption = $(this.find("option[value='-']"));

          if (defaultOption.length > 0) {
            defaultOption.prop("selected", true).attr('selected', 'selected');
            functions.refresh.call(this);
          }
        }
      };

      if (typeof functionName == 'string') {
        if (typeof functions[functionName] == 'function') {
          let args = Array.prototype.slice.call(arguments);
          args.shift();
          functions[functionName].apply(this, args);
        }

        return this;
      }

      $(this).filter('select:not(.dropdownInitialized)').each(function () {
        var $this = $(this);
        var randomId = 'dropdown' + Math.floor(Math.random() * 1000);
        var selected = $this.find("option[selected]"); // get selected <option>

        if (selected.length == 0) {
          selected = $this.find('option:first-child');
        }

        var href = getIEVersion() < 999 ? '#' : 'javascript:void(0);';
        var $currentItem = $('<a class="' + selected.attr('class') + '" data-value="' + selected.val() + '" rel="' + randomId + '" href="' + href + '">' + selected.text() + '</a>');
        var $dropdown = $('<span class="dropdown currentlySelected ' + $this.attr('class') + '" rel="' + randomId + '"></span>').append($currentItem).width($this.css('width').length ? $this.css('width') : $this.width()).data('selectElement', $this);

        if ($this.is('[readonly]') || $this.is(':disabled')) {
          $dropdown.addClass('disabled');
        }

        $this.after($dropdown).hide().addClass('dropdownInitialized').data('dropdownId', randomId); // iterate through all the <option> elements and create UL

        var $ul = $('<ul class="dropdown dropdownList" id="' + randomId + '"></ul>').delegate('a', 'click', function (e) {
          e.stopPropagation();

          if ($(this).attr('disabled') === 'disabled') {
            return;
          }

          $currentItem.html($(this).html()).attr('class', $(this).attr('class')).attr('data-value', $(this).attr('data-value'));
          $ul.hide().find('a').removeClass('focus');
          $(this).addClass('focus');
          var value = $(this).attr('data-value');
          $this.val($(this).attr('data-value')).trigger('change').find('option[value="' + value + '"], option:contains("' + value + '")').trigger('click');
        });

        function initialize() {
          if ($this.is($this.is('[readonly]') || ':disabled')) {
            return;
          }

          if (!$ul.hasClass('initialized')) {
            $ul.addClass('initialized');
            $this.find("option").each(function () {
              var html = $(this).html();
              var disabled = '';
              var title = '';

              if (typeof $(this).attr('data-html') != 'undefined') {
                html = $(this).attr('data-html');
              }

              if (typeof $(this).attr('data-html-prepend') != 'undefined') {
                html = $(this).attr('data-html-prepend') + html;
              }

              if (typeof $(this).attr('data-html-append') != 'undefined') {
                html += $(this).attr('data-html-append');
              }

              if (typeof $(this).attr('title') != 'undefined') {
                title = 'title="' + $(this).attr('title') + '" ';
              }

              if (typeof $(this).attr('disabled') != 'undefined') {
                disabled = 'disabled="' + $(this).attr('disabled') + '" ';
              }

              $li = $('<li><a ' + 'class="' + $(this).attr('class') + '" ' + disabled + title + 'data-value="' + $(this).val() + '">' + html + '</a></li>');
              $ul.append($li);

              if ($(this).is(':selected')) {
                $li.find('a').addClass('focus');
              }
            });
          }
        }

        $currentItem.bind('focus', function (e) {
          $(".dropdownList").not($ul).hide();
          $(".dropdown.currentlySelected").removeClass('focus');
          $(this).addClass('hover');
          $dropdown.addClass('focus');
          initialize();
        }).bind('mousewheel', function (e) {
          initialize();
          $(this).unbind('mousewheel');
        }).bind('click', function (e) {
          e.preventDefault();

          if ($this.is($this.is('[readonly]') || ':disabled')) {
            return;
          }

          $(".dropdownList").not($ul).hide();
          $(".dropdown.currentlySelected").removeClass('focus');
          $dropdown.addClass('focus');

          if ($ul.is(':hidden')) {
            $(this).addClass('hover');
            initialize();
            positionList($ul);
            $(window).unbind('resize.dropdown' + randomId).bind('resize.dropdown' + randomId, function () {
              positionList($ul);
            });
            $ul.show();

            if ($ul.hasScrollbar()) {
              $ul.find('a').css('padding-right', 22);
            }
          } else {
            $(this).removeClass('hover');
            $(window).unbind('resize.dropdown' + randomId);
            $ul.hide();
          }
        });
        $('body').append($ul);
      });
      var currentlyTyped = "";
      var currentlyTypedInterval;

      function updateCurrentlyTyped(text, e) {
        currentlyTyped = text;
        clearTimeout(currentlyTypedInterval);
        currentlyTypedInterval = setTimeout(function () {
          currentlyTyped = "";
        }, 1500);
        var $list = $('.dropdownList:visible');
        var instantSelect = false;

        if ($list.length == 0) {
          var $focusedElement = $('.dropdown.currentlySelected.focus');

          if ($focusedElement.length) {
            $list = $("#" + $focusedElement.attr('rel'));
            instantSelect = true;
          } else {
            return;
          }
        }

        var lowerText = currentlyTyped.toLowerCase();
        var $focusElement = $list.find('a').filter(function () {
          if ($(this).attr('data-value').toLowerCase().indexOf(lowerText) == 0) {
            return true;
          }

          return $(this).text().trim().toLowerCase().indexOf(lowerText) == 0;
        });

        if ($focusElement.length) {
          e.preventDefault();
          $list.find('a').removeClass('focus');
          $($focusElement.get(0)).addClass('focus').focus();

          if (instantSelect) {
            $focusElement.click();
          }
        } else {
          clearTimeout(currentlyTypedInterval);
          currentlyTyped = "";
        }
      }

      $(document) // hide the dropdown
        .undelegate('html', 'touchstart.dropdown click.dropdown').delegate('html', 'touchstart.dropdown click.dropdown', function (e) {
          if ($(e.target).closest(".dropdown").length == 0) {
            $(".dropdownList").hide(); //$(".currentlySelected a").removeClass('hover');
            //$(".currentlySelected").removeClass('focus');
          }
        }).undelegate('.dropdown', 'mousewheel.dropdown').delegate('.dropdown', 'mousewheel.dropdown', function (e, delta) {
          if (preventScrollSelection) {
            return;
          }

          e.preventDefault();
          var $target = $(e.target).closest('.dropdown');
          var $list;

          if ($target.hasClass('currentlySelected')) {
            $list = $("#" + $target.attr('rel'));
          } else {
            $list = $target;
          }

          var $currentItem = $('[rel="' + $list.attr('id') + '"] a');
          var $focussed = $list.find('a:focus');

          if ($focussed.length == 0) {
            $focussed = $list.find('a.focus');
          }

          if ($focussed.length == 0) {
            $focussed = $list.find('a[data-value="' + $currentItem.attr('data-value') + '"]');
          }

          var $focussedListElement = $focussed.parent();
          var $focusElement = null;
          var amount = Math.abs(delta);

          if (delta > 0) {
            for (var amountCounter = 0; amountCounter < amount; amountCounter++) {
              if ($focussedListElement.is(':first-child')) {
                $focusElement = $focussedListElement.find('a');
                break;
              } else {
                $focusElement = $focussedListElement.prev().find('a');
              }

              $focussedListElement = $focusElement.parent();
            }
          } else {
            for (var amountCounter = 0; amountCounter < amount; amountCounter++) {
              if ($focussedListElement.is(':last-child')) {
                $focusElement = $focussedListElement.find('a');
                break;
              } else {
                $focusElement = $focussedListElement.next().find('a');
              }

              $focussedListElement = $focusElement.parent();
            }
          }

          if ($focusElement != null) {
            $focussedListElement = $focusElement.parent();
            $list.find('a').removeClass('focus');
            $focusElement.addClass('focus').focus();

            if ($list.is(':hidden')) {
              $focusElement.click();
            } else {
              var currentPosition = $focussedListElement.position().top;

              if (currentPosition < 0) {
                $list.scrollTop($list.scrollTop() + currentPosition);
              } else if (currentPosition + $focussedListElement.outerHeight() > $list.innerHeight()) {
                $list.scrollTop($list.scrollTop() + currentPosition + $focussedListElement.outerHeight() - $list.innerHeight());
              }
            }
          }
        }).undelegate('*', 'focus.dropdown').delegate('*', 'focus.dropdown', function (e) {
          if ($(e.target).closest(".dropdown").length == 0) {
            $(".currentlySelected a").removeClass('hover');
            $(".currentlySelected").removeClass('focus');
          }
        }) // get keyboard arrow keys and backspace typing
        .unbind('keydown.dropdown').bind('keydown.dropdown ', function (e) {
          if ($(':focus').length > 0 && $(':focus').parents('.dropdown').length == 0) {
            return;
          }

          var instantSelect = false;
          var $list = $('.dropdownList:visible');

          if ($list.length == 0) {
            var $focusedElement = $('.dropdown.currentlySelected.focus');

            if ($focusedElement.length) {
              $list = $("#" + $focusedElement.attr('rel'));
              instantSelect = true;
            } else {
              return;
            }
          }

          var $currentItem = $('[rel="' + $list.attr('id') + '"] a');
          var $focussed = $list.find('a:focus');

          if ($focussed.length == 0) {
            $focussed = $list.find('a.focus');
          }

          if ($focussed.length == 0) {
            $focussed = $list.find('a[data-value="' + $currentItem.attr('data-value') + '"]');
          }

          var $focussedListElement = $focussed.parent();
          var $focusElement = null; // arrow keys

          if (e.keyCode == KeyEvent.DOM_VK_UP || e.keyCode == KeyEvent.DOM_VK_DOWN) {
            if (e.keyCode == KeyEvent.DOM_VK_UP) {
              if ($focussedListElement.is(':first-child')) {
                $focusElement = $focussedListElement.find('a');
              } else {
                $focusElement = $focussedListElement.prev().find('a');
              }

              $focussedListElement = $focusElement.parent();
            } else {
              if ($focussedListElement.is(':last-child')) {
                $focusElement = $focussedListElement.find('a');
              } else {
                $focusElement = $focussedListElement.next().find('a');
              }

              $focussedListElement = $focusElement.parent();
            }

            e.preventDefault();
          } else if (e.keyCode == KeyEvent.DOM_VK_BACK_SPACE) {
            // simulate keyboard typing
            updateCurrentlyTyped(currentlyTyped.substring(0, currentlyTyped.length - 1), e);
          } else if (e.keyCode == KeyEvent.DOM_VK_RETURN) {
            e.preventDefault();

            if (instantSelect) {
              $currentItem.parents('form').submit();
              return;
            } else {
              instantSelect = true;
              $focusElement = $focussed;
            }
          } else if (e.keyCode == KeyEvent.DOM_VK_ESCAPE) {
            $focusElement = $list.find('[data-value="' + $currentItem.attr('data-value') + '"]');
            instantSelect = true;
          }

          if ($focusElement != null) {
            $focussedListElement = $focusElement.parent();
            $list.find('a').removeClass('focus');
            $focusElement.addClass('focus').focus();

            if (instantSelect) {
              $focusElement.click();
            } else {
              var currentPosition = $focussedListElement.position().top;

              if (currentPosition < 0) {
                $list.scrollTop($list.scrollTop() + currentPosition);
              } else if (currentPosition + $focussedListElement.outerHeight() > $list.innerHeight()) {
                $list.scrollTop($list.scrollTop() + currentPosition + $focussedListElement.outerHeight() - $list.innerHeight());
              }
            }
          }
        }) // simulate keyboard typing
        .unbind('keypress.dropdown').bind('keypress.dropdown', function (e) {
          if ($(':focus').length > 0 && $(':focus').parents('.dropdown').length == 0 || e.charCode == 0) {
            return;
          }

          updateCurrentlyTyped(currentlyTyped + String.fromCharCode(e.charCode), e);
        });
      return $(this);
    },

    /**
    * @url http://stackoverflow.com/a/9217301/1386610
    */
    selectText: function () {
      var range,
        selection,
        obj = this[0],
        type = {
          func: 'function',
          obj: 'object'
        },
        // Convenience
        is = function (type, o) {
          return typeof o === type;
        };

      if (is(type.obj, obj.ownerDocument) && is(type.obj, obj.ownerDocument.defaultView) && is(type.func, obj.ownerDocument.defaultView.getSelection)) {
        selection = obj.ownerDocument.defaultView.getSelection();

        if (is(type.func, selection.setBaseAndExtent)) {
          // Chrome, Safari - nice and easy
          selection.setBaseAndExtent(obj, 0, obj, $(obj).contents().size());
        } else if (is(type.func, obj.ownerDocument.createRange)) {
          range = obj.ownerDocument.createRange();

          if (is(type.func, range.selectNodeContents) && is(type.func, selection.removeAllRanges) && is(type.func, selection.addRange)) {
            // Mozilla
            range.selectNodeContents(obj);
            selection.removeAllRanges();
            selection.addRange(range);
          }
        }
      } else if (is(type.obj, document.body) && is(type.obj, document.body.createTextRange)) {
        range = document.body.createTextRange();

        if (is(type.obj, range.moveToElementText) && is(type.obj, range.select)) {
          // IE most likely
          range.moveToElementText(obj);
          range.select();
        }
      } // Chainable


      return this;
    },
    hasScrollbar: function () {
      return this.get(0).scrollHeight > this.innerHeight();
    }
  });
})(jQuery);
$(document).on('click', '[data-toggable]', function () {
  let curr = $(this);
  let targetElement = curr.attr('data-toggable');
  let targetElementParent = curr.parent();
  $(targetElementParent).find('[data-toggable-target="' + targetElement + '"]').slideToggle({
    'start': function () {
      if (curr.hasClass('active')) {
        curr.removeClass('active');
      } else {
        curr.addClass('active');
      }
    }
  });
});
function OGameLoadingIndicator(container) {
  this.container = container;
}

OGameLoadingIndicator.prototype.init = function () {
  let html = '<div class="og-loading"><div class="og-loading-overlay"><div class="og-loading-indicator"></div></div></div>';
  this.element = $(html);
  this.container.append(this.element);
};

OGameLoadingIndicator.prototype.show = function () {
  this.element.show();
};

OGameLoadingIndicator.prototype.hide = function () {
  this.element.hide();
};

(function ($) {
  $.fn.ogameLoadingIndicator = function (data) {
    if (this.length > 0) {
      let that = $(this[0]);
      let loadingIndicator = that.data('ogameLoadingIndicator');

      if (loadingIndicator == null) {
        loadingIndicator = new OGameLoadingIndicator(that, data);
        $(this).data('ogameLoadingIndicator', loadingIndicator);
        loadingIndicator.init();
      }

      return loadingIndicator;
    }

    return null;
  };
})(jQuery);
function MessageSlider(obj) {
  var thisObj = this;
  thisObj.htmlobject = obj;
  var maxHeight = document.documentElement.clientHeight - 160;
  this.open = function () {
    if (!this.inAction) {
      thisObj.startTime = new Date().getTime();
      thisObj.inAction = true;
      thisObj.slideInStep();
    }
  }, this.slideInStep = function () {
    time = new Date().getTime();
    height = parseInt(thisObj.currHeight * ((time - thisObj.startTime) / 500));

    if (height < thisObj.currHeight) {
      thisObj.htmlobject.style.height = height + 'px';
      window.setTimeout(thisObj.slideInStep, 10);
    } else {
      thisObj.htmlobject.style.height = thisObj.currHeight + 'px';
      thisObj.inAction = false;
    }
  }, this.close = function () {
    if (!thisObj.inAction) {
      thisObj.startTime = new Date().getTime();
      thisObj.inAction = true;
      thisObj.htmlobject.style.height = "0px";
      thisObj.inAction = false;
    }
  }, thisObj.inAction = false;

  if (document.getElementById('messages')) {
    thisObj.currHeight = Math.min(document.getElementById('messages').offsetHeight, maxHeight);
  } else {
    thisObj.currHeight = maxHeight;
  }
}
ogame.messagecounter = {
  countData: {
    'chat': 0,
    'messages': 0,
    'buddy': 0
  },
  newChats: Array(),
  type_chat: 10,
  type_message: 11,
  type_buddy: 12,
  currentLinkSelector: null,
  currentType: 0,
  currentPlayer: null,
  sumNewChatMessages: 0,
  initialize: function (type, player) {
    var $this = ogame.messagecounter;

    if (typeof player == 'undefined' && type !== $this.type_chat) {
      $this.currentPlayer = 0;
    }

    if (typeof player == 'undefined' && type == $this.type_chat) {
      return false;
    }

    if (typeof player !== 'undefined') {
      $this.currentPlayer = player;
    }

    $this.currentType = type;

    switch (type) {
      case $this.type_chat:
        $this.currentLinkSelector = $('a.comm_menu.chat');
        break;

      case $this.type_message:
        $this.currentLinkSelector = $('a.comm_menu.messages');
        break;

      case $this.type_buddy:
        $this.currentLinkSelector = $('a.comm_menu.buddies');
        break;

      default:
        return false;
    }

    $this.update();
  },
  initChatCounter: function (counter) {
    var $this = ogame.messagecounter;
    $this.currentLinkSelector = $('a.comm_menu.chat');
    $this.currentType = $this.type_chat;
    $this.setCount(counter); //        if(counter > 0) {

    $this.update(); //        }
  },

  /**
   * Update Count of new Chatmessages
   */
  update: function (locakey) {
    var $this = ogame.messagecounter; //        $this.updateCountData();

    /*
    if ($this.shouldAddCounter() && $this.getCount() > 0) {
        $this.setNewCounter($this.currentLinkSelector, $this.getCounterHtml($this.getCount()));
    } else {
        if ($this.getCount() == 0) {
            $this.resetCounterByType($this.currentType)
        } else {
            $this.setNewCounter($this.getCountSelectorByType($this.currentType), $this.getCount());
        }
    } */

    var loca;

    if (locakey === undefined) {
      loca = chatLoca.X_NEW_CHATS;
    } else {
      loca = locakey;
    }

    changeTooltip($this.currentLinkSelector, loca.replace('#+#', $this.getCount()));
  },
  resetCounterByType: function (type, locakey) {
    var $this = ogame.messagecounter;
    var selector = $this.getIconSelectorByType(type); //        $this.setNewCounter(selector, '');

    var loca;

    if (locakey === undefined) {
      loca = ''; //chatLoca.X_NEW_CHATS;
    } else {
      loca = locakey;
    }

    changeTooltip(selector, loca.replace('#+#', 0));
  },

  /**
   * Get the Selector of the right counterbox
   *
   * @param int type -> right codes see@top
   *
   * @return jquery-object unreadSelector
   */
  getCountSelectorByType: function (type) {
    var $this = ogame.messagecounter;
    var unreadSelector = '';

    switch (type) {
      case $this.type_chat:
        unreadSelector = $('a.comm_menu.chat .new_msg_count');
        break;

      case $this.type_message:
        unreadSelector = $('a.comm_menu.messages .new_msg_count');
        break;

      case $this.type_buddy:
        unreadSelector = $('a.comm_menu.buddies .new_msg_count');
    }

    return unreadSelector;
  },

  /**
   * Get the Selector of the right icon
   *
   * @param int type -> right codes see@top
   *
   * @return jquery-object unreadSelector
   */
  getIconSelectorByType: function (type) {
    var $this = ogame.messagecounter;
    var selector = '';

    switch (type) {
      case $this.type_chat:
        selector = $('a.comm_menu.chat');
        break;

      case $this.type_message:
        selector = $('a.comm_menu.messages');
        break;

      case $this.type_buddy:
        selector = $('a.comm_menu.buddies');
    }

    return selector;
  },

  /**
   * Get the Html-String to create a counter
   *
   * @param string count
   *
   * @return string counter
   */
  getCounterHtml: function (count) {
    var counter = '<span class="new_msg_count">' + count + '</span>';
    return counter;
  },

  /**
   * Get count from type
   *
   * @return int $this.countData.[type]
   */
  getCount: function () {
    var $this = ogame.messagecounter;

    switch ($this.currentType) {
      case $this.type_chat:
        return $this.countData.chat;

      case $this.type_message:
        return $this.countData.messages;

      case $this.type_buddy:
        return $this.countData.buddy;
    }
  },

  /**
   * Set count for type
   *
   * @param mixed value
   */
  setCount: function (value) {
    var $this = ogame.messagecounter;

    switch ($this.currentType) {
      case $this.type_chat:
        $this.countData.chat = value;
        break;

      case $this.type_message:
        $this.countData.messages = value;
        break;

      case $this.type_buddy:
        $this.countData.buddy = value;
        break;
    }
  },

  /**
   * Update Count for type
   */
  updateCountData: function () {
    var $this = ogame.messagecounter;

    if ($this.isOpen()) {
      $this.setCount(0);
    } else {
      if ($this.shouldAddCounter()) {
        var unreadMessages = 1;
      } else {
        var unreadMessagesSelector = $this.getCountSelectorByType($this.currentType);
        var unreadMessages = unreadMessagesSelector.html();
        unreadMessages = parseInt(unreadMessages) + 1;
      }

      $this.setCount(unreadMessages);
    }
  },

  /**
   * Returns if u should add the counter first
   *
   * @return boolean addCounter
   */
  shouldAddCounter: function () {
    var $this = ogame.messagecounter;
    var unreadMessagesSelector = $this.getCountSelectorByType($this.currentType);
    var unreadMessages = unreadMessagesSelector.html();
    var addCounter = false;

    if (typeof unreadMessages == 'undefined') {
      addCounter = true;
    }

    return addCounter;
  },

  /**
   * Set counter for new chatmessages
   *
   * @param jquery-object selector
   * @param string html    >> html for the counter on the chatsymbole
   */
  setNewCounter: function (selector, html) {
    selector.html(html);
  },

  /**
   * proof if the chat of the player is open
   */
  isOpen: function () {
    var $this = ogame.messagecounter;
    var returnValue = false;

    switch ($this.currentType) {
      case $this.type_chat:
        returnValue = ogame.chat.isOpen($this.currentPlayer); //                $('.chat_box').each(function () {
        //                    if ($(this).attr('data-playerid') == $this.currentPlayer) {
        //                        if ($(this).css('display') == 'block') {
        //                            returnValue = true;
        //                        }
        //                    }
        //                });

        break;

      case $this.type_message:
        returnValue = location.href.indexOf('page=messages') > -1;
        break;

      case $this.type_buddy:
        returnValue = location.href.indexOf('page=ingame&component=buddies') > -1;
        break;
    }

    return returnValue;
  }
};
ogame.messagemarker = {
  type_chatbar: 10,
  type_chattab: 11,
  action_remove: 20,
  action_add: 21,
  currentCount: '',
  currentSelector: '',
  currentPlayernameObject: '',
  currentListPlayernameObject: '',
  currentPartnerId: '',
  currentListItemSelector: '',
  totalNewMessages: 0,
  playerlist: new Array(),
  newsInitialized: false,
  effect: 'highlight',
  initialize: function () {
    $('.new_msg_count[data-playerid]').each(function () {
      var $this = ogame.messagemarker;
      var playerId = $(this).data('playerid');

      if (playerId && $.inArray(playerId, $this.playerlist) === -1) {
        $this.playerlist.push(playerId);
        $this.setPartnerId(playerId);
        $this.updateNewMarker();
      }
    }); //define effect to indicate new messages

    ogame.messagemarker.effect = 'highlight'; //        $('.new_msg_count.news').each(function() {
    //            var $this = ogame.messagemarker;
    //
    //            if (!$this.newsInitialized) {
    //                var $this = ogame.messagemarker;
    //                $this.newsInitialized = true;
    //                $this.setPartnerId('News');
    ////                $this.updateNewMarker();
    //            }
    //        });
  },
  initMarker: function (playerids) {
    var $this = ogame.messagemarker;
    var chatCount = 0;
    $.each(playerids, function (index, value) {
      $this.setPartnerId(value);
      var messageCount = $('.new_msg_count[data-playerid="' + value + '"]').data('new-messages');

      if (messageCount != null && messageCount > 0) {
        $this.setSelectorByType($this.type_chatbar);
        $this.mark($this.currentSelector, $this.currentPlayernameObject, messageCount);
        $this.mark($this.currentListItemSelector, $this.currentListPlayernameObject, messageCount);
        $this.setSelectorByType($this.type_chattab);
        $this.mark($this.currentSelector, $this.currentPlayernameObject, messageCount);
      }

      chatCount = chatCount + 1;
    });
    return chatCount;
  },
  setCounter: function (partnerId, counter) {
    this.setPartnerId(partnerId);
    $('.new_msg_count[data-playerid="' + this.currentPartnerId + '"]').data('new-messages', counter);
    this.updateNewMarker();
  },
  toggle: function (action, type, partnerId, currentState) {
    this.setPartnerId(partnerId);
    this.currentCount = parseInt($('.new_msg_count[data-playerid="' + this.currentPartnerId + '"]').data('new-messages')); //        this.setSelectorByType(type);

    if (action === this.action_add) {
      //            var newState = parseInt(currentState) + 1;
      //            this.currentCount = this.currentCount + 1;
      //            $.cookie('messageCount' + this.currentPartnerId, this.currentCount);
      this.updateNewMarker(); //            this.addNewMarker();
    }

    if (action === this.action_remove) {
      this.removeNewMarker();
    }
  },
  mark: function (selector, playerObject, count) {
    //        var htmlmarker = '<span class="newMsgMarker"><b><span>( <span class="newMsgCount">'+count+'</span> )</span></b></span>';
    //        $(selector).append(htmlmarker);
    //        playerObject.css('font-weight', 'bold');
    $('.playerlist_item[data-playerid="' + this.currentPartnerId + '"] .playername').css('font-weight', 'bold');
    $('.cb_playername[data-playerid="' + this.currentPartnerId + '"]').css('font-weight', 'bold');
  },
  addNewMarker: function () {
    var added = false;

    if (!$(this.currentSelector).find('.newMsgMarker').length) {
      this.mark(this.currentSelector, this.currentPlayernameObject, this.currentCount);
      added = true;
    }

    if (!$(this.currentListItemSelector).find('.newMsgMarker').length) {
      this.mark(this.currentListItemSelector, this.currentListPlayernameObject, this.currentCount);
      added = true;
    }

    if (!added) {
      this.updateNewMarker();
    }
  },
  removeNewMarker: function () {
    $('.playerlist_item[data-playerid="' + this.currentPartnerId + '"] .playername').css('font-weight', 'normal');
    $('.cb_playername[data-playerid="' + this.currentPartnerId + '"]').css('font-weight', 'normal'); //        $(this.currentSelector).find('.newMsgMarker').remove();
    //        $(this.currentListItemSelector).find('.newMsgMarker').remove();
  },
  updateNewMarker: function () {
    //        var newMarker = $(this.currentSelector).find('.newMsgCount');
    //        var newlistMarker = $(this.currentListItemSelector).find('.newMsgCount');
    //        var currentValue = parseInt(newMarker.html());
    //        newMarker.html(currentValue+1);
    //        newlistMarker.html(currentValue+1);
    //        $(this.currentSelector + ' .new_msg_count').text(currentValue+1).effect('highlight', {}, 500);
    //        $(this.currentListItemSelector + ' .new_msg_count').text(currentValue+1).effect('highlight', {}, 500);
    var newAmount = parseInt($('.new_msg_count[data-playerid="' + this.currentPartnerId + '"]').data('new-messages'));
    var sumNewMessagesChatBefore = $('.new_msg_count.totalChatMessages').text();
    var sumNewMessagesChat = ogame.chat.updateTotalNewChatCounter();

    if (newAmount === 0) {
      if (isNaN(this.currentPartnerId)) {
        $('.new_msg_count.totalMessages.news').text(newAmount).addClass('noMessage');
      } else {
        $('.new_msg_count[data-playerid="' + this.currentPartnerId + '"]').text(newAmount).addClass('noMessage');

        if (sumNewMessagesChat === 0) {
          $('.new_msg_count.totalChatMessages').text(sumNewMessagesChat).addClass('noMessage');
        } else {
          if (sumNewMessagesChatBefore != sumNewMessagesChat) {
            $('.new_msg_count.totalChatMessages').text(sumNewMessagesChat).removeClass('noMessage').effect(ogame.messagemarker.effect, {}, 500);
          }
        }
      }
    } else {
      if (isNaN(this.currentPartnerId)) {
        if (isNaN(newAmount)) {
          $('.new_msg_count.totalMessages.news').text(0).addClass('noMessage');
        } else {
          $('.new_msg_count.totalMessages.news').text(newAmount).removeClass('noMessage').effect(ogame.messagemarker.effect, {}, 500);
        }
      } else {
        $('.msg[data-playerid="' + this.currentPartnerId + '"]').addClass('msg_new');
        $('.new_msg_count[data-playerid="' + this.currentPartnerId + '"]').text(newAmount).removeClass('noMessage').effect(ogame.messagemarker.effect, {}, 500);

        if (sumNewMessagesChatBefore != sumNewMessagesChat) {
          $('.new_msg_count.totalChatMessages').text(sumNewMessagesChat).removeClass('noMessage').effect(ogame.messagemarker.effect, {}, 500);
        }
      }
    } //        $('.new_msg_count.totalChatMessages').text(this.totalNewMessages).effect('highlight', {}, 500);

  },
  setSelectorByType: function (type) {
    selector = '';

    if (type == this.type_chatbar) {
      selector = 'ul.chat_bar_list li.chat_bar_list_item[data-playerid="' + this.currentPartnerId + '"]'; //evtl muss hier noch um die id gänsefüsschen
    }

    if (type == this.type_chattab) {
      selector = 'ul#chatMsgList li.msg[data-playerid="' + this.currentPartnerId + '"]'; //evtl muss hier noch um die id gänsefüsschen
    }

    this.currentListItemSelector = '.js_playerlist ul.playerlist li.playerlist_item[data-playerid="' + this.currentPartnerId + '"]';
    this.currentSelector = selector;
    this.currentPlayernameObject = $(selector).find('.cb_playername');
    this.currentListPlayernameObject = $(this.currentListItemSelector).find('.playername');
  },
  setPartnerId: function (partnerId) {
    this.currentPartnerId = partnerId;
  }
};
ogame.messages = {
  data: {
    initActions: {
      'tabs-nfFleets': 'initTabFleets',
      'tabs-nfCommunication': 'initTabCommunication',
      'tabs-nfMarket': 'initTabMarket',
      'subtabs-nfCommunicationMessages': 'initSubTabMessages'
    }
  },

  /**
   * Adds a message to the given tab or subtab (whithout check of timestamp,
   * because this will in almost all cases be the newest message)
   *
   **/
  addMessage: function ($tabOrSubtab, msgData, insertAtBeginning) {
    if (insertAtBeginning !== false) {
      insertAtBeginning = true;
    }

    if ($tabOrSubtab.attr('aria-selected') !== 'true') {
      console.warn('addMessage: not correct Tab, aria-selected = ', $tabOrSubtab.attr('aria-selected'), $tabOrSubtab);
      return;
    }

    if (!msgData) {
      console.warn('addMessage: msgData is ', msgData);
      return;
    }

    var tabContentObject = $('#' + $tabOrSubtab.attr('aria-controls')).find('.tab_inner');
    var addBefore = false; //get id of active Tab, create the message and add it

    if (insertAtBeginning) {
      addBefore = true;
    }

    ogame.messages.createMessageItem(msgData, tabContentObject, addBefore);
  },

  /**
   *  Creates a message for tab messages
   *  That can then be inserted upon sending the message
   * @param before
   * @param messageData
   * @param tabObject
   */
  createMessageItem: function (messageData, tabObject, before) {
    var idArray = {};

    for (var msgData in messageData) {
      var data = messageData[msgData];
      idArray[msgData] = data.msgID;
    }

    var ids = JSON.stringify(idArray); // fetch message.tpl.php

    $.ajax({
      url: '?page=messages',
      type: 'POST',
      dataType: 'html',
      data: {
        messageId: ids,
        //details: messageData.detailURL, WTF?
        tabid: this.getCurrentMessageTab(),
        _token: token,
        action: 121,
        // \OGame\Messages\Message::ACTION_ADD
        ajax: 1
      },
      success: function (data) {
        token = data.newAjaxToken;

        if (before) {
          tabObject.prepend(data);
        } else {
          var favCount = tabObject.find('.favoriteCount');

          if (favCount.length > 0) {
            $(data).insertBefore(favCount);
          } else {
            tabObject.append(data);
          }
        }
      },
      error: function (jqXHR, textStatus, errorThrown) { }
    });
  },

  /**
   *  Creates a message (=Rundmail) for the subtab messages
   *  That can then be inserted upon sending the message
   *  @param {String} msgData - Data to fill the message with
  */
  createBroadcastMsgItem: function (msgData) {
    if (!msgData) {
      console.warn('createMessageItem: msgData is missing!');
      return undefined;
    }

    var $msgItemHeader = $('<div class="msg_head"></div>');
    $msgItemHeader.append('<span class="msg_title blue_txt">' + msgData.title + '</span>');
    $msgItemHeader.append('<span class="msg_date fright">' + msgData.date + '</span><br>');
    $msgItemHeader.append('<span class="msg_sender_label">' + loca.LOCA_WRITE_MSG_FROM + ': </span>');
    $msgItemHeader.append('<span class="msg_sender">' + msgData.senderName + '</span>');
    var $msgItemFooter = $('<div class="msg_actions clearfix"></div>');
    $msgItemFooter.append('<a class="fright txt_link overlay" href="' + msgData.detailURL + '" ' + 'data-overlay-title="' + loca.broadcasts + '">' + loca.details + '</a>');
    $msgItemFooter.append('<a class="fright txt_link comments_link overlay" href="' + msgData.commentsURL + '" ' + 'data-overlay-title="' + loca.broadcasts + '">' + msgData.commentsCount + ' <span class="comments"></span></a></a>');
    var $msgItem = $('<li class="msg ' + msgData.newClass + '" data-msg-id="' + msgData.msgID + '"></li>');
    $msgItem.append('<div class="msg_status"></div>');
    $msgItem.append($msgItemHeader);
    $msgItem.append('<span class="msg_content">' + msgData.msgContent + '</span>');
    $msgItem.append($msgItemFooter);
    return $msgItem;
  },

  /**
   * Creates the html elements for the recipients
   * @param {String} recipientId
   * @param {String} recipientCat
   * @param {String} name
   */
  createRecipient: function (recipientId, recipientCat, name) {
    var $inputReplacement, pattern;
    $('.input_replacement').each(function () {
      pattern = new RegExp($(this).data('recipient-cat'));

      if (pattern.test(recipientCat)) {
        $inputReplacement = $(this);
      }
    }); // stop if the corresponding inputbox cannot be found

    if ($inputReplacement === undefined) return;
    var found = $inputReplacement.children('.recipient_txt').filter(function () {
      return $(this).data('recipient-id') === recipientId;
    }); // the element only gets created if it was not there before

    if (found.length === 0) {
      if (!$inputReplacement.hasClass('focus')) {
        $inputReplacement.addClass('focus');
      }

      $inputReplacement.append('<div class="recipient_txt" data-recipient-id="' + recipientId + '" data-recipient-cat="' + recipientCat + '">' + name + '<a role="button" class="remove_recipient"></a></div>');
    }
  },

  /**
   * checks if the given action is valid and calls it
   * @param {String} action - determines which action shall be performed
   * @returns {unresolved}
   */
  doInitAction: function (action) {
    if (typeof ogame.messages[ogame.messages.data.initActions[action]] === 'function') {
      return ogame.messages[ogame.messages.data.initActions[action]]();
    }
  },
  initCombatReportDetails: function () {
    if ($('select').length > 0) {
      $('select').ogameDropDown();
    }
  },

  /**
   * Initializes detail messages
   * @param {Boolean} commentsAllowed - if true, initialize comments as well
   * @returns {undefined}
   */
  initDetailMessages: function (commentsAllowed) {
    $('.detail_list_el:nth-of-type(4n + 3), .detail_list_el:nth-of-type(4n + 4)').addClass("odd"); //max Height of the overlay is browsersize - (header of overlay + a little puffer)

    var newHeight = $(window).height() - 200;
    var $detailCtn = $('.detail_msg_ctn');
    $detailCtn.css('height', newHeight);
    if ($detailCtn.length && !$detailCtn.hasClass('mCustomScrollbar')) {
      $detailCtn.mCustomScrollbar({
        theme: "ogame"
      });
    }

    if (commentsAllowed) {
      // we need a scroll to event, because anchor won't work with customScrollbar
      $("#scrollToComments").off('click.scrollComments').on('click.scrollComments', function () {
        $('.detail_msg_ctn').mCustomScrollbar('scrollTo', 'bottom');
      });
      if ($('.detail_msg_ctn .markItUp').length === 0) {
        initBBCodeEditor(locaKeys, itemNames, false, '.comment_textarea', 2000);
      }
    }
  },
  initMessages: function (messageToken = null) {
    if (messageToken !== null) {
      ogame.messages.token = messageToken;
    }

    $('.js_tabs .tabs_btn_img').each(function () {
      if ($(this).attr('rel')) {
        $(this).attr('href', $(this).attr('rel'));
      }
    });
    ogame.messages.initTabs($('.js_tabs'));
    let currentTab = ogame.messages.getCurrentMessageTab();
    $('#contentWrapper #buttonz div.js_tabs.tabs_wrap.ui-tabs').on('click', 'ul li.list_item', function () {
      currentTab = ogame.messages.getCurrentMessageTab();
    });

    const messageActionAjax = (data, success = null, error = null) => {
      if (!data['_token']) data['_token'] = $("[name='_token']").val();
      if (!data['ajax']) data['ajax'] = 1;
      if (window.location.href.indexOf("page=standalone") > -1) data['standalonePage'] = 1;
      $.ajax({
        type: 'POST',
        url: '?page=messages',
        dataType: 'json',
        data: data,
        success: function (returnData) {
          if (returnData['newAjaxToken']) {
            token = returnData.newAjaxToken;
            $("[name='_token']").val(returnData.newAjaxToken);
          }

          if (success) {
            success(returnData);
          }
        },
        error: function () {
          if (error !== null) {
            error();
          }
        }
      });
    };

    $('body').on('click', '.msg_actions .icon_not_favorited', function (event) {
      var messageId = $(this).parents('li.msg').data('msg-id') || $(this).parents('div.detail_msg').data('msg-id'); // \OGame\Messages\Message::ACTION_ARCHIVE == 101

      messageActionAjax({
        tabid: currentTab,
        messageId: messageId,
        _token: token,
        action: 101
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data[messageId]['result'] == true) {
          let realTarget;

          if ($(event.target).is('img')) {
            $(event.target).attr('src', $(event.target).attr('src').replace('not_favorited', 'favorited'));
            $(event.target).parent().removeClass('icon_not_favorited').addClass('icon_favorited');
            realTarget = $(event.target).parent();
          } else {
            $(event.target).removeClass('icon_not_favorited').addClass('icon_favorited');
            $(event.target).find('img').attr('src', $(event.target).find('img').attr('src').replace('not_favorited', 'favorited'));
            realTarget = $(event.target);
          }

          changeTooltip($(realTarget), loca.LOCA_MSG_DELETE_FAV);
          var $counter = $('.favoriteTabFreeSlotCount');
          $counter.html(parseInt($counter.html()) - 1);
        } else if (data[messageId]['reason'] !== 'undefined') {
          fadeBox(data[messageId]['reason'], 1);
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.msg_actions .icon_favorited', function (event) {
      var messageId = $(this).parents('li.msg').data('msg-id') || $(this).parents('div.detail_msg').data('msg-id');
      ; // \OGame\Messages\Message::ACTION_ARCHIVE_REMOVE == 102

      messageActionAjax({
        tabid: currentTab,
        messageId: messageId,
        _token: token,
        action: 102
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data[messageId]['result'] == true) {
          let realTarget;

          if ($(event.target).is('img')) {
            $(event.target).attr('src', $(event.target).attr('src').replace('favorited', 'not_favorited'));
            $(event.target).parent().removeClass('icon_favorited').addClass('icon_not_favorited');
            realTarget = $(event.target).parent();
          } else {
            $(event.target).removeClass('icon_favorited').addClass('icon_not_favorited');
            $(event.target).find('img').attr('src', $(event.target).find('img').attr('src').replace('favorited', 'not_favorited'));
            realTarget = $(event.target);
          }

          changeTooltip($(realTarget), loca.LOCA_MSG_ADD_FAV);
          var $counter = $('.favoriteTabFreeSlotCount');
          $counter.html(parseInt($counter.html()) + 1);
        } else if (data[messageId]['reason'] !== 'undefined') {
          fadeBox(data[messageId]['reason'], 1);
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.js_actionKill', function (event) {
      var messageId = $(this).parents('li.msg').data('msg-id'); // \OGame\Messages\Message::ACTION_KILL == 103

      messageActionAjax({
        messageId: messageId,
        _token: token,
        action: 103
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data[messageId] == true) {
          $(event.target).parents('li.msg').remove();
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.js_actionKillAll', function (event) {
      // \OGame\Messages\Message::ACTION_KILL == 103
      messageActionAjax({
        tabid: $(this).data('tabid') || ogame.messages.getCurrentMessageTab(),
        messageId: -1,
        _token: token,
        action: 103
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data["result"] == true) {
          location.reload();
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.js_actionKillDetail', function (event) {
      var messageId = $('.detail_msg').data('msg-id'); // \OGame\Messages\Message::ACTION_KILL == 103

      messageActionAjax({
        messageId: messageId,
        _token: token,
        action: 103
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data[messageId] == true) {
          location.reload();
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.js_actionRevive', function (event) {
      var messageId = $(this).parents('li.msg').data('msg-id');

      if (messageId === undefined) {
        messageId = $(this).parents('div.detail_msg').data('msg-id');
      } // \OGame\Messages\Message::ACTION_REVIVE == 104


      messageActionAjax({
        tabid: currentTab,
        messageId: messageId,
        _token: token,
        action: 104
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data[messageId] == true) {
          //in message list view
          $(event.target).parents('li.msg').remove(); //in message detail view

          $(event.target).parents('div.ui-dialog').remove();
          $('li.msg[data-msg-id=' + messageId + ']').remove();

          if (window.location.href.indexOf("page=standalone") > -1) {
            location.reload();
          }
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.js_actionReviveAll', function (event) {
      // \OGame\Messages\Message::ACTION_REVIVE == 104
      messageActionAjax({
        tabid: ogame.messages.getCurrentMessageTab(),
        messageId: -1,
        _token: token,
        action: 104
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data["result"] == true) {
          location.reload();
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.js_actionDelete', function (event) {
      var messageId = $(this).parents('li.msg').data('msg-id');

      if (!messageId) {
        messageId = $(this).parents('div.detail_msg').data('msg-id');
      } // \OGame\Messages\Message::ACTION_DELETE == 105


      messageActionAjax({
        tabid: currentTab,
        messageId: messageId,
        _token: token,
        action: 105
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data[messageId] == true) {
          $(event.target).parents('li.msg').remove();

          if (window.location.href.indexOf("page=standalone") > -1) {
            location.replace('index.php?page=ingame&component=overview');
          }
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.js_actionDeleteAll', function (event) {
      var messageId = $(this).parents('li.msg').data('msg-id'); // \OGame\Messages\Message::ACTION_DELETE == 105

      messageActionAjax({
        tabid: ogame.messages.getCurrentMessageTab(),
        messageId: -1,
        _token: token,
        action: 105
      }, data => {
        token = data.newAjaxToken;
        $("[name='_token']").val(data.newAjaxToken);

        if (data["result"] == true) {
          location.reload();
        } else {
          fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
        }
      });
    }).on('click', '.paginator', function (event) {
      // Skip if pagination button is disabled
      if ($(this).hasClass('disabled')) {
        return false;
      }

      var page = $(this).data('page');
      var bla = $(this).closest('div[class^="ui-tabs-panel"]');

      // Find the active subtab to get the tab/subtab parameters
      var activeSubtab = $(".subtabs .ui-state-active:visible");
      var activeTabUrl;

      if (activeSubtab.length > 0) {
        // We're in a subtab view (e.g., fleets or communication)
        activeTabUrl = activeSubtab.find('a').attr('href');
      } else {
        // We're in a main tab view (e.g., economy, system, universe)
        var activeTab = $(".js_tabs .ui-state-active:visible");
        activeTabUrl = activeTab.find('a').attr('href');
      }

      if (activeTabUrl) {
        // Append pagination parameter to the URL
        var separator = activeTabUrl.indexOf('?') > -1 ? '&' : '?';
        var url = activeTabUrl + separator + 'pagination=' + page;

        $.ajax({
          type: 'GET',
          url: url,
          dataType: 'html',
          success: function (data) {
            bla.html(data);
          },
          error: function () {
          }
        });
      }
    }).on('click', '.jumpToAllianceApplications', function (event) {
      location.href = 'index.php?page=ingame&component=alliance&tab=applications';
    }).on('click', 'a.js_actionCollect', function (event) {
      event.preventDefault();
      let url = $(event.currentTarget).attr('href');
      $.ajax({
        type: 'POST',
        url: url,
        dataType: 'json',
        data: {
          new_token: ogame.messages.marketToken || ''
        },
        success: function (data) {
          let status = data.status || 'failure';
          let statusMessage = data.statusMessage || '';

          if (status === 'success') {
            ogame.messages.marketToken = data.newToken;
            $(event.currentTarget).hide();
            $(event.currentTarget).replaceWith(statusMessage);
            fadeBox(data.message || '', false);
            getAjaxResourcebox();
          }

          if (status === 'failure') {
            let error = data.errors[0] || undefined;

            if (error) {
              fadeBox(error.message, true);
            }
          }
        },
        error: function (data) { }
      });
    });
  },
  selectCurrentMessageTab: function () {
    var currentTab = $('.subtabs .ui-state-active:visible');

    if (!currentTab.length) {
      // none of the subTabs is visible
      currentTab = $('.js_tabs .ui-state-active:visible');
    }

    return currentTab;
  },
  getCurrentMessageTab: function () {
    var currentTab = $('.subtabs .ui-state-active:visible').attr('data-tabid');

    if (!currentTab) {
      // none of the subTabs is visible
      currentTab = $('.js_tabs .ui-state-active:visible').attr('data-tabid');
    }

    return currentTab;
  },
  getCurrentEarliestMessage: function () {
    //console.log($('.ui-tabs-panel .tab_inner .msg:visible'));
    return $('.ui-tabs-panel .tab_inner .msg:visible').last().attr('data-msg-id');
  },
  initCommentForm: function () {
    ogame.messages.initWriteNewMsgBox($('#newCommentForm'));
    $('#newCommentForm').off('.commentForm').on('click.commentForm', '.js_send_comment', function (e) {
      e.preventDefault();
      var $button = $(this);
      if ($button.prop('disabled')) {
        return;
      }
      var $myForm = $button.closest('form');
      var $messageId = $myForm.find('input[name=messageId]').val();
      var csrfToken = $myForm.find('input[name=_token]').val()
        || (typeof token !== 'undefined' ? token : $('meta[name="csrf-token"]').attr('content'));
      $button.prop('disabled', true);
      $.ajax({
        type: 'POST',
        url: $myForm.attr('action'),
        dataType: 'json',
        data: {
          messageId: $messageId,
          ajax: 1,
          action: 108,
          // \OGame\Messages\Message::ACTION_COMMENT
          text: $myForm.find('textarea[name=text]').val(),
          _token: csrfToken,
          standalonePage: window.location.href.indexOf("page=standalone") > -1 ? 1 : 0
        },
        success: function (data) {
          if (data && data.newAjaxToken) {
            if (typeof token !== 'undefined') {
              token = data.newAjaxToken;
            }
            window.token = data.newAjaxToken;
            $('meta[name="csrf-token"]').attr('content', data.newAjaxToken);
            $('input[name="_token"]').val(data.newAjaxToken);
          }

          if (typeof fadeBox === 'function' && data && data.message) {
            fadeBox(data.message, data.error);
          }
          if (data && !data.error) {
            $myForm.find('textarea[name=text]').val('');
            $myForm.parent().after('<li class="msg"><div class="msg_status"></div><div class="msg_head">' + data.commentheader + '</div><div class="msg_content">' + data.commentcontent + '</div></li>');
            if (typeof data.commentcount !== 'undefined') {
              $('#scrollToComments').text(data.commentcount);
            }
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
            $('input[name="_token"]').val(resp.newAjaxToken);
          }
          if (typeof fadeBox === 'function') {
            fadeBox((resp && resp.message) ? resp.message : 'Error saving comment.', true);
          }
        },
        complete: function () {
          $button.prop('disabled', false);
        }
      });
    }).on('submit.commentForm', function (e) {
      e.preventDefault();
      $(this).find('.js_send_comment').trigger('click');
    });
  },

  /**
   * initializes the overlay for sharing reports
   * @returns {undefined}
   */
  initShareReportOverlay: function () {
    ogame.messages.initWriteNewMsgBox($('#newSharedReportForm'));
    $('#newSharedReportForm').off('.shareReport').on('click.shareReport', '.js_send_msg_share', function (e) {
      e.preventDefault();
      var $button = $(this);
      if ($button.prop('disabled')) {
        return;
      }
      var $myForm = $button.closest('form');
      var $messageId = $myForm.find('input[name=messageId]').val();
      var newToken = $myForm.find("[name='_token']").val()
        || (typeof token !== 'undefined' ? token : $('meta[name="csrf-token"]').attr('content'));
      var $empfaenger = $myForm.find('li.select2-selection__choice');
      var $myData = [];
      $empfaenger.each(function () {
        var title = $(this).attr('title');
        if (title) {
          $myData.push(title);
        }
      });
      if ($myData.length === 0) {
        var selectVal = $('#shareRecipients').val();
        if (Array.isArray(selectVal)) {
          $myData = selectVal;
        } else if (selectVal) {
          $myData = [selectVal];
        }
      }
      $button.prop('disabled', true);
      $.ajax({
        type: 'POST',
        url: $myForm.attr('action'),
        dataType: 'json',
        data: {
          messageId: $messageId,
          empfaenger: $myData,
          ajax: 1,
          action: 106,
          // \OGame\Messages\Message::ACTION_SHARE
          text: $myForm.find('textarea[name=text]').val(),
          _token: newToken,
          standalonePage: window.location.href.indexOf("page=standalone") > -1 ? 1 : 0
        },
        success: function (data) {
          if (data && data.newAjaxToken) {
            if (typeof token !== 'undefined') {
              token = data.newAjaxToken;
            }
            window.token = data.newAjaxToken;
            $('meta[name="csrf-token"]').attr('content', data.newAjaxToken);
            $("[name='_token']").val(data.newAjaxToken);
          }

          if (typeof fadeBox === 'function' && data && data.message) {
            fadeBox(data.message, data.error);
          }
          if (data && !data.error) {
            $myForm.closest('.ui-dialog-content').dialog('close');
            $myForm.closest('div[class^="overlayDiv"]').remove();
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
            $("[name='_token']").val(resp.newAjaxToken);
          }
          if (typeof fadeBox === 'function') {
            fadeBox((resp && resp.message) ? resp.message : 'Error sharing report.', true);
          }
        },
        complete: function () {
          $button.prop('disabled', false);
        }
      });
    });
  },

  /**
   * initializes the subtab messages where user can write messages (=Rundmails)
   * to members of their allies and federates
   * @returns {undefined}
   */
  initSubTabMessages: function () {
    // accordion initialized here, because this is the only tab where it is needed
    $('.js_accordion').accordion({
      collapsible: true,
      heightStyle: 'content',
      active: false
    });
    ogame.messages.initWriteNewMsgBox($('#newMsgForm'));
    $('html').off('.subtabmessages');
    $('#newMsgForm').on('click.subtabmessages', '.js_send_msg', function (e) {
      e.preventDefault();
      var $myForm = $(this).parents('form');
      let newToken = $("[name='_token']").val();
      var recipientIDs = {};
      $('.input_replacement').children().each(function () {
        if (typeof recipientIDs[$(this).data('recipient-cat')] == 'undefined') {
          recipientIDs[$(this).data('recipient-cat')] = [];
        }

        recipientIDs[$(this).data('recipient-cat')].push($(this).data('recipient-id'));
      });
      $.ajax({
        type: 'POST',
        url: $myForm.attr('action'),
        dataType: 'json',
        data: {
          empfaenger: recipientIDs,
          _token: newToken,
          text: $myForm.find('.new_msg_textarea').val()
        },
        success: function (data) {
          if (data['newAjaxToken']) {
            token = data.newAjaxToken;
            $("[name='_token']").val(data.newAjaxToken);
          }

          fadeBox(data.message, data.error);

          if (!data.error) {
            ogame.messages.sendSubtabMsg($('.new_msg_textarea').val(), recipientIDs);
            $myForm.find('.new_msg_textarea').val('');
          }
        },
        error: function () { }
      });
    });
  },
  initTabCommunication: function () {
    ogame.messages.initTabs($('.js_subtabs_communication'), ogame.messages.initTrash);
  },
  initTabFleets: function () {
    // using a callback function here, because it is the same function for every subtab of fleets
    ogame.messages.initTabs($('.js_subtabs_fleets'), ogame.messages.initTrash);
  },
  initTabMarket: function () {
    ogame.messages.initTabs($('.js_subtabs_market'), ogame.messages.initTrash);
  },

  /**
   * Wrapper for the initialization of tabs
   * @param {JQuery Object} $el - Element to attach tabs to
   * @param {Function} callbackFunc - a Function to be called after the tabs are loaded
   * @returns {undefined}
   */
  initTabs: function ($el, callbackFunc) {
    $el.tabs({
      beforeLoad: function () {
        $('.ajax_load_shadow').show();
      },
      load: function (e, el) {
        //console.info("load",el.tab.attr('id'));
        // select functions to initzialize based on id of active tab
        ogame.messages.doInitAction(el.tab.attr('id'));
        $('.ajax_load_shadow').hide(); // call the additional callback if one was given

        if (typeof callbackFunc === 'function') {
          callbackFunc(el.tab);
        }
      },
      activate: function (e, ui) {
        if (typeof callbackFunc === 'function') {
          callbackFunc(ui.newTab);
        }
      },
      // create is only called once when the tabs are created
      create: function (e, el) {
        ogame.messages.doInitAction(el.tab.attr('id'));
        if (typeof callbackFunc === 'function') {
          callbackFunc(el.tab);
        }
      }
    });
  },

  /**
   *
   */
  initTrash: function ($activeTab) {
    if (!$activeTab) return;
    $('.js_active_tab').text($activeTab.data('subtabname') || '');

    const activeId = $activeTab.attr('id');
    if (activeId === 'subtabs-nfFleetTrash' || activeId === 'subtabs-nfMarketTrash' || activeId === 'subtabs-nfCommunicationTrash') {
      $('.trash_box').addClass('trash_open');
      $('.in_trash').show();
      $('.not_in_trash').hide();
    } else {
      $('.trash_box').removeClass('trash_open');
      $('.in_trash').hide();
      $('.not_in_trash').show();
    }
  },

  /**
   * Initializes the functions and events that are necessary for writing a new message
   * (Used on newsfeed for broadcast messages and new shared reports)
   * @param {Jquery Object} $newMsgForm - Element to attach the new message events to
   * @returns {undefined}
  */
  initWriteNewMsgBox: function ($newMsgForm) {
    if (typeof initBBCodeEditor === 'function' && typeof locaKeys !== 'undefined') {
      initBBCodeEditor(locaKeys, typeof itemNames !== 'undefined' ? itemNames : {}, false, '.new_msg_textarea', 2000);
    }
    $('html').off('.writeNewMsgBox'); // SubTabMessages - close any open recipient select boxes when clicking outside the box:

    $('html').on('click.writeNewMsgBox', function (e) {
      if ($('.new_msg_label').hasClass('open') && $(e.target).parents('.recipient_select_box').length < 1) {
        $('.input_replacement').removeClass('focus');
        $('.new_msg_label').removeClass('open');
        $('.new_msg_label').siblings('.recipient_select_box').hide();
      }
    });
    $newMsgForm.on('click.writeNewMsgBox', '.input_replacement', function (e) {
      e.stopPropagation();
      ogame.messages.toggleRecipientSelectBox($(e.target).data('recipient-cat'));
    }).on('click.writeNewMsgBox', '.new_msg_label', function (e) {
      e.stopPropagation();
      ogame.messages.toggleRecipientSelectBox($(e.currentTarget).data('recipient-cat'));
    }).on('click.writeNewMsgBox', '.recipient_select_box .ally_rank', function () {
      ogame.messages.toggleRecipientSelection($(this));
    })
      /*           .on('click.writeNewMsgBox', '.js_all_recipients', function() {
                     ogame.messages.toggleSelectAllRecipients($(this));
                 })*/
      .on('click.writeNewMsgBox', '.remove_recipient', function () {
        ogame.messages.removeRecipient($(this).closest('.recipient_txt').data('recipient-id'));
      });
  },

  /**
   * Remove Recipient from input field and remove corresponding selection
   * @param {type} recipientId
   * @returns {undefined}
   */
  removeRecipient: function (recipientId) {
    $('.ally_rank').filter(function () {
      if ($(this).data('recipient-id') === recipientId) {
        $(this).removeClass('selected');
      }
    });
    $('.recipient_txt').filter(function () {
      if ($(this).data('recipient-id') === recipientId) {
        $(this).remove();
      }
    });
  },
  sendSubtabMsg: function (msg, recipientIDs) {
    if (!msg) {
      console.warn('sendSubtabMsg: msg was empty');
      return;
    }

    if (!recipientIDs) {
      console.warn('sendSubtabMsg: msg had no recipients');
      return;
    }

    var msgData = {};
    msgData.date = getFormatedDate(serverTime.getTime(), '[d].[m].[Y] <span>[H]:[i]:[s]</span>');
    msgData.newClass = 'msg_new';
    msgData.title = recipientIDs;
    msgData.senderName = (typeof playerId !== 'undefined') ? String(playerId) : '';

    msgData.msgID = String(Date.now());

    msgData.msgContent = msg;
    msgData.commentsURL = '';
    msgData.detailURL = '';
    msgData.commentsCount = 0;
    var data = [msgData];

    ogame.messages.addMessage($('#subtabs-nfCommunicationMessages'), data);
  },

  /**
   * toggle the box for recipient selection with the correct category
   * @param {String} recipientCat - category of recipients
   * @returns {undefined}
   */
  toggleRecipientSelectBox: function (recipientCat) {
    $('.input_replacement').filter(function () {
      if ($(this).data('recipient-cat') === recipientCat && !$(this).hasClass('focus')) {
        $(this).addClass('focus');
      }
    });
    $('.new_msg_label').filter(function () {
      var $currNewMsgLabel = $(this);

      if ($currNewMsgLabel.data('recipient-cat') === recipientCat) {
        if ($currNewMsgLabel.hasClass('open')) {
          //hide current
          $currNewMsgLabel.removeClass('open').siblings('.recipient_select_box').hide();
        } else {
          var $recipientSelectBox = $currNewMsgLabel.siblings('.recipient_select_box'),
            $scrollBox = $recipientSelectBox.find('.scroll_box'); // hide all

          $('.new_msg_label').removeClass('open').siblings('.recipient_select_box').hide(); // show current

          $currNewMsgLabel.addClass('open');
          $recipientSelectBox.show();
          $scrollBox.hasClass('mCustomScrollbar') ? $scrollBox.mCustomScrollbar('update') : $scrollBox.mCustomScrollbar();
        }
      }
    });
  },

  /**
   * add the clicked element to the corresponding list of recipients if it is
   * not yet in the list, remove it from the list otherwise.
   * @param $recipientLiEl
   */
  toggleRecipientSelection: function ($recipientLiEl) {
    var recipientCat = $recipientLiEl.data('recipient-cat'),
      recipientId = $recipientLiEl.data('recipient-id'); // some ranks (i.e. "founder of the ally") cannot be deselected

    if ($recipientLiEl.hasClass('always_selected')) return;

    if ($recipientLiEl.hasClass('complete_ally')) {
      ogame.messages.toggleSelectAllRecipients(recipientCat);
      return;
    }

    if (!$recipientLiEl.hasClass('selected')) {
      ogame.messages.createRecipient(recipientId, recipientCat, $recipientLiEl.html());
      $recipientLiEl.addClass('selected');
    } else {
      ogame.messages.removeRecipient(recipientId);
    }
  },

  /**
   * toggle the selection of all recipients from a given list
   */
  toggleSelectAllRecipients: function (currCat) {
    var cASelected = $('.complete_ally').hasClass('selected'),
      recipientId = cASelected ? '255' : '1',
      name = cASelected ? 'loca.founder' : 'loca.completeAlliance';
    $('.input_replacement').children().remove();
    ogame.messages.createRecipient(recipientId, currCat, name);
    $('.recipient_list').filter(function () {
      if ($(this).data('recipient-cat') === currCat) {
        $(this).find('.ally_rank').each(function () {
          if (!$(this).hasClass('always_selected')) {
            cASelected ? $(this).removeClass('selected') : $(this).addClass('selected');
          }
        });
      }
    });
  }
}; // Legacy overlay message dialog handler (used by galaxy and jumpgate views):

function initShowMessage() {
  var $dialog = $('.overlayDiv[data-page="showmessage"]');
  $(".answerHeadline", $dialog).click(function () {
    $(this).toggleClass("open");

    if ($(this).hasClass("open")) {
      $(".answerForm", $dialog).show();
      $(".textWrapper", $dialog).addClass("textWrapperSmall");
      $(".textWrapper", $dialog).removeClass("textWrapper");
    } else {
      $(".answerForm", $dialog).hide();
      $(".textWrapperSmall", $dialog).addClass("textWrapper");
      $(".textWrapperSmall", $dialog).removeClass("textWrapperSmall");
    }
  });
  $(".note > div:first-child", $dialog).addClass("newMessage");
  $(".info:odd", $dialog).css("margin-left", "40px");
  $("div.note p:first").after("<span class=\"seperator\">");
  $('.answerHeadline', $dialog).hover(function () {
    $(this).addClass("pushable");
  }, function () {
    $(this).removeClass("pushable");
  });
  $(".melden", $dialog).click(function () {
    manageErrorbox($(this).attr("rel"), 1);
  });
}

function initNetworkAjax() {
  var $myRiders = $(".reiter");

  if (!$.isFunction(clickFunction)) {
    var clickFunction = function () {
      $myRiders.removeClass("active");
      $(this).addClass("active");
      ajaxLoad($(this).attr("id"), 1);
    };
  }

  $myRiders.off('click');
  $myRiders.click(clickFunction);
  $("#checkAll").off('click').click(function () {
    $(".checker").prop("checked", $(this).is(':checked'));
  });

  function hide(id) {
    $("#TR" + id).hide();
  }

  $(".overlay").click(function () {
    var msg_id = $(this).attr("id");
    markAsRead(msg_id);
  });
  $("#messageContent select").change(function () {
    if (typeof $("select option:selected").attr("id") == "undefined") {
      $(".buttonOK").hide();
      mod = "";
    } else {
      $(".buttonOK").show();
      mod = $("select option:selected").attr("id");
    }
  });
  $(".del").click(function () {
    mod = $(this).attr("id");
  });
  $(".underlined").click(function () {
    $(".buttonOK").hide();
  });
  reduceMsgCount(aktCat);
}
ogame.messages.combatreport = {
  data: [{
    'combatReportId': $('.detailReport').attr('data-combatreportid')
  }],
  loca: [{
    'weapon': '',
    'shield': '',
    'cover': ''
  }],
  // __________________________________________________________ATTRIBUTES__________________________________________________________

  /**
   * get the attributes by the active member(s)
   *
   * @see ogame.messages.combatreport.setCombatArray >> $this.data.combatArray, $this.data.activeMember must be set
   * @return object result 	>> 'armorPercentage': armorpower in percentage
   * 							>> 'weaponPercentage': weaponpower in percentage
   * 							>> 'shieldPercentage': shieldpower in percentage
   */
  getCombatValueByCombatMember: function () {
    var $this = ogame.messages.combatreport;
    var member = $this.data.activeMember;
    var result = {
      'armorPercentage': 0,
      'weaponPercentage': 0,
      'shieldPercentage': 0,
      'characterClassName': '-'
    };
    var countit = 0;
    $.each($this.data.combatArray, function (key, combatMember) {
      //if activeMember not selected and on default add all attributes of all combatMembers
      if ($this.check(true, member, {
        'values': {
          'is': {
            0: 'all'
          }
        }
      })) {
        result.armorPercentage += combatMember.armorPercentage;
        result.weaponPercentage += combatMember.weaponPercentage;
        result.shieldPercentage += combatMember.shieldPercentage;
        countit++;
      } else {
        if (combatMember.ownerName == member) {
          result.armorPercentage = combatMember.armorPercentage;
          result.weaponPercentage = combatMember.weaponPercentage;
          result.shieldPercentage = combatMember.shieldPercentage;
          result.characterClassName = combatMember.ownerCharacterClassName;
          countit = 1;
        }
      }
    });
    result.armorPercentage = Math.round(result.armorPercentage / countit);
    result.weaponPercentage = Math.round(result.weaponPercentage / countit);
    result.shieldPercentage = Math.round(result.shieldPercentage / countit);
    return result;
  },

  /**
   * Set the combatMember attributes
   *
   * @see ogame.messages.combatreport.getCombatValueByCombatMember >> resultArray with armor, weapon and shield must be set
   * @see ogame.messages.combatreport.setCombatArray >> combatside must be set
   */
  setCombatValue: function () {
    var $this = ogame.messages.combatreport; //set attributes by new combatmember

    var result = $this.getCombatValueByCombatMember();
    $('.' + $this.data.combatside + 'CharacterClass').text($this.loca.characterClass + ' ' + result.characterClassName);
    $('.' + $this.data.combatside + 'Weapon').text($this.loca.weapon + ' ' + result.weaponPercentage + '%');
    $('.' + $this.data.combatside + 'Shield').text($this.loca.shield + ' ' + result.shieldPercentage + '%');
    $('.' + $this.data.combatside + 'Cover').text($this.loca.cover + ' ' + result.armorPercentage + '%');
  },
  setCombatLoca: function (loca_weapon, loca_shield, loca_cover, loca_characterClass) {
    var $this = ogame.messages.combatreport;
    $this.loca.weapon = loca_weapon;
    $this.loca.shield = loca_shield;
    $this.loca.cover = loca_cover;
    $this.loca.characterClass = loca_characterClass;
  },
  // __________________________________________________________ACTIVESTATE__________________________________________________________

  /**
   * returns if a ship is active in the combat
   *
   * @param int id				>> shipid to proof
   * @param object membersArray	>> memberid: object	>> id
   *
   * @return string returningValue	>> 'on'||'off' -> for image-css-class
   */
  isActive: function (id, membersArray) {
    var $this = ogame.messages.combatreport; // if shipid is not in the membersArray the shipimage is not active (off)

    for (var key in membersArray) {
      if (key == 'length') {
        continue;
      }

      if ($this.check(true, membersArray[key][id])) {
        return 'on';
      }
    }

    ;

    if ($this.check(true, membersArray[id])) {
      return 'on';
    }

    return 'off';
  },

  /**
   * set the active class for all ships
   *
   * @param object allShipObjects	>> classes of all shipfields
   * @param object activeShips	>> all active ships
   */
  setActiveFlag4Fleet: function (allShipObjects, activeShips) {
    var $this = ogame.messages.combatreport;
    var allShipClasses = $this.getAllShipClasses(allShipObjects);
    $.each(allShipClasses, function (key, classname) {
      var currentShipId = $this.getShipIdByClass(classname);
      var isActiveClass = $this.isActive(currentShipId, activeShips);
      var selector = $this.getShipSelectors(currentShipId);
      $this.changeShipState(isActiveClass, selector['ship']); //clear count

      if (isActiveClass == 'off') {
        var shipSelector = selector['shipCount'];
        var lossSelector = selector['loss'];
        var counts = {
          'ships': {},
          'losses': {}
        };
        counts['ships'][shipSelector] = 0;
        counts['losses'][lossSelector] = "";
        $this.setShipCount(counts);
      }

      $this.toggleShipShowState(selector['ship']);
    });
  },

  /**
   * Search for the right class of the given shipID
   *
   * @param object possibleCategories >> shipcategories to get the right classname for id
   * @param int id >> shipid for searching
   *
   * @return string|bool classname|false	>> returns the classname if it exists else false
   */
  search4Class: function (possibleCategories, id) {
    for (var index in possibleCategories) {
      if ($('.' + possibleCategories[index] + id)[0]) {
        var classname = possibleCategories[index] + id;
        return classname;
      }
    }

    return false;
  },

  /**
   * Get an Object with ship- and lossselector
   *
   * @param mixed shipID	>> can be a string or a number, id of the ship
   *
   * @return object result	>> 'ship': selector
   * 								'shipCount': selector
   * 								'loss': selector
   */
  getShipSelectors: function (shipID) {
    var $this = ogame.messages.combatreport;
    var possibleShipClasses = ['military', 'civil', 'defense'];
    var classname = $this.search4Class(possibleShipClasses, shipID);
    var shipSelector = '.' + $this.data.combatside + ' .' + classname;
    var shipCountSelector = '.' + $this.data.combatside + ' .' + classname + ' .ecke';
    var lossCountSelector = '.' + $this.data.combatside + ' .' + classname + ' .lost_ships';
    var result = {
      'ship': shipSelector,
      'shipCount': shipCountSelector,
      'loss': lossCountSelector
    };
    return result;
  },

  /**
   * Get the shipid in the given class
   *
   * @param string classname	>> class of one shipobject
   *
   * @return string shipID
   */
  getShipIdByClass: function (classname) {
    var classlength = classname.length;
    var shipID = classname.substr(classlength - 3);
    return shipID;
  },

  /**
   * change the active state of shipfield
   *
   * @see ogame.messages.combatreport.setActiveFlag4Fleet
   * @param string newState >> the state to set
   * @param string selector >> the selector of the image
   */
  changeShipState: function (newState, selector) {
    if ($(selector).hasClass('off') && newState != 'off') {
      $(selector).removeClass('off');
    }

    if ($(selector).hasClass('on') && newState != 'on') {
      $(selector).removeClass('on');
    }

    if (!$(selector).hasClass(newState)) {
      $(selector).addClass(newState);
    }
  },

  /**
   * remove the ship if its marked as disabled and show all non disabled ships
   *
   * @param string selector >> the selector of the image
   */
  toggleShipShowState: function (selector) {
    if ($(selector).hasClass('off')) {
      $(selector).parent().hide();
    }

    if ($(selector).hasClass('on')) {
      $(selector).parent().show();
    }
  },
  // __________________________________________________________SHIPS__________________________________________________________

  /**
   * get only the ships of the active member(s)
   *
   * @param string member	>> selected combatMember
   *
   * @return object ships
   */
  getShipsByMembers: function (member) {
    var $this = ogame.messages.combatreport;
    var ships = [];

    if (!$this.check(true, $this.data.combatArray.shipDetails)) {
      $.each($this.data.combatArray, function (key, combatMember) {
        if (typeof combatMember == "object" && typeof combatMember.shipDetails != "undefined") {
          if (typeof ships[combatMember.ownerName] != "undefined") {
            $.extend(ships[combatMember.ownerName], combatMember.shipDetails);
          } else {
            ships[combatMember.ownerName] = combatMember.shipDetails;
          }
        } else {
          if (typeof ships[combatMember.ownerName] == "undefined") {
            ships[combatMember.ownerName] = {};
          }
        }
      });
    } else {
      if (typeof ships[$this.data.combatArray.ownerName] != "undefined") {
        $.extend(ships[$this.data.combatArray.ownerName], $this.data.combatArray.shipDetails);
      } else {
        ships[$this.data.combatArray.ownerName] = $this.data.combatArray.shipDetails;
      }
    }

    if (member == 'all') {
      return ships;
    } else {
      return ships[member];
    }
  },

  /**
   * get only the ships of the active member(s) and selected planet/moon
   *
   * @param member string	>> selected combatMember
   * @param coords string >> coordinates of Planet/Moon
   * @param type int >> 1 = planet, 3 = moon
   * @param combatSim boolean
   * @return object ships
   */
  getShipsByMembersAndCoords: function (member, coords, type) {
    var $this = ogame.messages.combatreport;
    var ships = [];

    if (!$this.check(true, $this.data.combatArray.shipDetails)) {
      $.each($this.data.combatArray, function (key, combatMember) {
        if (coords !== 0) {
          // a location was selected , so we need to filter based on owner name, coordinates and type
          if (typeof combatMember == "object" && typeof combatMember.shipDetails != "undefined") {
            if (combatMember.ownerCoordinates === coords && combatMember.ownerName == member && combatMember.ownerPlanetType == type) {
              if (typeof ships[combatMember.ownerName] != "undefined") {
                $.extend(ships[combatMember.ownerName], combatMember.shipDetails);
              } else {
                ships[combatMember.ownerName] = combatMember.shipDetails;
              }
            }
          }
        } else {
          // an owner name was selected incl. all, so we will group ships based on Owner names)
          if (typeof combatMember == "object" && typeof combatMember.shipDetails != "undefined") {
            if (typeof ships[combatMember.ownerName] != "undefined") {
              $.extend(ships[combatMember.ownerName], combatMember.shipDetails);
            } else {
              ships[combatMember.ownerName] = combatMember.shipDetails;
            }
          }
        }
      });
    } else {
      // This part of code was there, I have no clue why :D
      if (typeof ships[$this.data.combatArray.ownerName] != "undefined") {
        $.extend(ships[$this.data.combatArray.ownerName], $this.data.combatArray.shipDetails);
      } else {
        ships[$this.data.combatArray.ownerName] = $this.data.combatArray.shipDetails;
      }
    }

    if (member == 'all') {
      return ships;
    } else {
      return ships[member];
    }
  },

  /**
   * Get the Array with counts und selectors to set the count of the ships
   *
   * @param object ships	>> shipID: count
   * @param object losses	>> shipID: count
   *
   * @return object combatCountArray 	>> 'ships': object >> selector: count
   * 									>> 'losses': object >> selector: -count
   */
  getShipCountArray: function (ships, losses) {
    var $this = ogame.messages.combatreport;
    var noLosses = $this.check(true, losses, {
      'types': {
        0: 'isEmpty'
      }
    }) ? false : true; //var noLosses = losses == null || typeof losses == "undefined" || jQuery.isEmptyObject(losses) ? true : false;

    var combatShipsArray = {};
    var combatLossArray = {};

    for (var shipID in ships) {
      var selector = $this.getShipSelectors(shipID);
      var shipSelector = selector['shipCount'];
      combatShipsArray[shipSelector] = parseInt(ships[shipID]);

      if (!noLosses) {
        var lossSelector = selector['loss'];

        if ($this.check(true, losses[shipID])) {
          combatLossArray[lossSelector] = parseInt(losses[shipID]);
        }
      }
    }

    var combatCountArray = {
      'ships': combatShipsArray,
      'losses': combatLossArray
    };
    return combatCountArray;
  },

  /**
   * set the count of active ships by shipcountarray
   *
   * @param object shipArray	>> 'ships': object	>> memberID: object	>> shipID: count
   */
  setShipCount4All: function (shipArray) {
    var $this = ogame.messages.combatreport;
    var ships = shipArray['ships'];
    var losses = $this.check(true, shipArray['losses']) ? shipArray['losses'] : {};
    var combatResultArray = {};

    for (var index in ships) {
      var ship = ships[index];
      var loss = $this.check(true, losses, {
        'types': {
          0: 'isEmpty'
        }
      }) && $this.check(true, losses[index]) ? losses[index] : {};
      combatResultArray[index] = $this.getShipCountArray(ship, loss);
    }

    var shipResult = {};
    var lossResult = {};

    for (var memberIndex in combatResultArray) {
      var memberShipArray = combatResultArray[memberIndex]['ships'];
      var memberLossArray = combatResultArray[memberIndex]['losses'];

      for (var shipid in memberShipArray) {
        if ($this.check(true, shipResult[shipid])) {
          shipResult[shipid] = shipResult[shipid] + memberShipArray[shipid];
        } else {
          shipResult[shipid] = memberShipArray[shipid];
        }
      }

      for (var shipid in memberLossArray) {
        if ($this.check(true, lossResult[shipid])) {
          lossResult[shipid] = lossResult[shipid] + memberLossArray[shipid];
        } else {
          lossResult[shipid] = memberLossArray[shipid];
        }
      }
    }

    var resultCountArray = {
      'ships': shipResult,
      'losses': lossResult
    };
    $this.setShipCount(resultCountArray);
  },

  /**
   * set the Shipcount if a specific combatMember is selected
   *
   * @param resultCombatArray object 	>> 'ships': object	>> memberID: object	>> shipID: count
   * 								   	>> 'losses': object	.. (could be null or empty)
   * @param memberArray object		>> memberID: object >> 'ownerName': name
   * @param activeMember string		>> selected member in Dropdown
      * @param coords string             >> coordinates of planet/moon
      * @param planetType int                  >> 1= planet, 3= moon
   */
  setShipCountByActiveMember: function (resultCombatArray, memberArray, activeMember, coords, planetType) {
    coords = coords || 0;
    planetType = planetType || 1;
    var $this = ogame.messages.combatreport;
    var shipCounts = {};
    var lossCounts = {};

    for (var memberID in memberArray) {
      var ownerName = memberArray[memberID]['ownerName'];
      var ownerCoordinates = memberArray[memberID]['ownerCoordinates'];
      var ownerPlanetType = memberArray[memberID]['ownerPlanetType'];

      if (ownerName == activeMember) {
        for (var attr in resultCombatArray['ships'][memberID]) {
          if (coords !== 0) {
            if (coords == ownerCoordinates && planetType == ownerPlanetType) {
              if (!shipCounts.hasOwnProperty(attr)) {
                shipCounts[attr] = resultCombatArray['ships'][memberID][attr];
              } else {
                shipCounts[attr] = shipCounts[attr] + resultCombatArray['ships'][memberID][attr];
              }
            }
          } else {
            if (!shipCounts.hasOwnProperty(attr)) {
              shipCounts[attr] = resultCombatArray['ships'][memberID][attr];
            } else {
              shipCounts[attr] = shipCounts[attr] + resultCombatArray['ships'][memberID][attr];
            }
          }
        }

        if ($this.check(true, resultCombatArray['losses'])) {
          for (var attr in resultCombatArray['losses'][memberID]) {
            if (coords !== 0) {
              if (coords == ownerCoordinates && planetType == ownerPlanetType) {
                if (!lossCounts.hasOwnProperty(attr)) {
                  lossCounts[attr] = parseInt(resultCombatArray['losses'][memberID][attr]);
                } else {
                  lossCounts[attr] = lossCounts[attr] + parseInt(resultCombatArray['losses'][memberID][attr]);
                }
              }
            } else {
              if (!lossCounts.hasOwnProperty(attr)) {
                lossCounts[attr] = parseInt(resultCombatArray['losses'][memberID][attr]);
              } else {
                lossCounts[attr] = lossCounts[attr] + parseInt(resultCombatArray['losses'][memberID][attr]);
              }
            }
          }
        }
      }
    }

    if ($this.check(true, shipCounts, {
      'types': {
        0: 'isEmpty'
      }
    })) {
      var countsByMemberArray = $this.getShipCountArray(shipCounts, lossCounts);
      $this.setShipCount(countsByMemberArray);
    }
  },

  /**
   * Set Count by given result array
   *
   * @param object resultArray	>> 'ships': { selectorstring: count}
   * 								>> 'losses': ...
   */
  setShipCount: function (resultArray) {
    var combatside = ogame.messages.combatreport.data.combatside;
    var shipResult = resultArray['ships'];
    var lossResult = resultArray['losses'];

    if (!$.isEmptyObject(shipResult)) {
      for (var selector in shipResult) {
        $(selector).text(shipResult[selector].toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
      }
    } else {
      // when there are no Ships, then reset all ecke column to 0 in the current combatside (attacker or defender)
      $("." + combatside + " .ecke").text('0');
    }

    if (!$.isEmptyObject(lossResult)) {
      for (var selector in lossResult) {
        $(selector).text('-' + lossResult[selector].toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
      }
    } else {
      // when there are no losses, then reset all lost_ships column to - in the current combatside (attacker or defender)
      $("." + combatside + " .lost_ships").text('-');
    }
  },

  /**
   * Get classes of all ships by jqueryobjects of them
   *
   * @param object allShips	>> objects
   *
   * @return object allShipClasses	>> all classes in array
   */
  getAllShipClasses: function (allShips) {
    var id = allShips.map(function () {
      var id = $(this).attr('class');
      return id;
    }).get().join();
    var allShipClasses = [];
    $.each(id.split(','), function (key, value) {
      var classArray = value.split(' ');
      allShipClasses.push(classArray[1]);
    });
    return allShipClasses;
  },

  /**
   * Set the attributes to display ships
   *
   * @param activeMember object		>> selected member
   * @param combatside object			>> attacker||defender
   * @param resultCombatArray object	>> array of the last round
   * @param memberArray object		>> array of the specific member
      * @param coords string             >> coordinates of planet/moon
      * @param type int                  >> 1= planet, 3 = moon
   */
  displayShipData: function (activeMember, combatside, resultCombatArray, memberArray, coords, type) {
    coords = typeof coords !== 'undefined' ? coords : 0;
    var $this = ogame.messages.combatreport;

    if ($this.check(true, activeMember, {
      'values': {
        'isNot': {
          0: 'all'
        }
      }
    })) {
      //if(activeMember != 'all' && typeof activeMember != 'undefined') {
      $this.setShipCountByActiveMember(resultCombatArray, memberArray, activeMember, coords, type);
    } else {
      $this.setShipCount4All($this.data.combatRounds[combatside][$this.data.combatRounds[combatside].length - 1]);
    }
  },
  // __________________________________________________________ROUNDTEXT__________________________________________________________

  /**
   * show the last combatRound first
   */
  initCombatText: function (combatData) {
    var $this = ogame.messages.combatreport;
    var round = combatData['combatRounds'].length - 1;
    $('.combat_round_list .round_id').find('a').removeClass("active");
    $('.combat_round_list .round_id[data-round=' + round + ']').find('a').addClass("active");
    $this.loadDataBySelectedRound(combatData['attackerJSON'], combatData['defenderJSON'], round);
  },

  /**
   * set the text that descripe the combat by selected round
   *
   * @param object attackerArray	>> round: object >> 'statistic': object >> 'hits': int hitpoints
   * 																		>> 'absorbedDamage': int absorbedDamagePoints
   * 																		>> 'fullStrength': int strength without any absorbance
   * @param object defenderArray	>> defenderArray @see attackerArray
   * @param int round				>> selected round
   */
  setCombatText: function (attackerArray, defenderArray, round) {
    var $this = ogame.messages.combatreport;
    var attackerClass = '.statistic_attacker';
    var defenderClass = '.statistic_defender';
    var hitsClass = '.hits';
    var strengthClass = '.strength';
    var absorbedClass = '.absorbed';
    var sumHitsAttacker = 0;
    var sumAbsorbedDamageAttacker = 0;
    var sumFullStrengthAttacker = 0;
    var sumHitsDefender = 0;
    var sumAbsorbedDamageDefender = 0;
    var sumFullStrengthDefender = 0;

    if ($this.check(true, attackerArray, {
      'length': round
    })) {
      for (var roundindex in attackerArray) {
        sumHitsAttacker = sumHitsAttacker + parseInt(attackerArray[roundindex]['statistic']['hits']);
        sumAbsorbedDamageAttacker = sumAbsorbedDamageAttacker + parseInt(attackerArray[roundindex]['statistic']['absorbedDamage']);
        sumFullStrengthAttacker = sumFullStrengthAttacker + parseInt(attackerArray[roundindex]['statistic']['fullStrength']);
        sumHitsDefender = sumHitsDefender + parseInt(defenderArray[roundindex]['statistic']['hits']);
        sumAbsorbedDamageDefender = sumAbsorbedDamageDefender + parseInt(defenderArray[roundindex]['statistic']['absorbedDamage']);
        sumFullStrengthDefender = sumFullStrengthDefender + parseInt(defenderArray[roundindex]['statistic']['fullStrength']);
      }
    } else {
      sumHitsAttacker = parseInt(attackerArray[round]['statistic']['hits']);
      sumAbsorbedDamageAttacker = parseInt(attackerArray[round]['statistic']['absorbedDamage']);
      sumFullStrengthAttacker = parseInt(attackerArray[round]['statistic']['fullStrength']);
      sumHitsDefender = parseInt(defenderArray[round]['statistic']['hits']);
      sumAbsorbedDamageDefender = parseInt(defenderArray[round]['statistic']['absorbedDamage']);
      sumFullStrengthDefender = parseInt(defenderArray[round]['statistic']['fullStrength']);
    }

    $(attackerClass + hitsClass).text(sumHitsAttacker.toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
    $(attackerClass + absorbedClass).text(sumAbsorbedDamageAttacker.toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
    $(attackerClass + strengthClass).text(sumFullStrengthAttacker.toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
    $(defenderClass + hitsClass).text(sumHitsDefender.toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
    $(defenderClass + absorbedClass).text(sumAbsorbedDamageDefender.toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
    $(defenderClass + strengthClass).text(sumFullStrengthDefender.toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."));
  },
  // __________________________________________________________MAIN__________________________________________________________

  /**
   * Setup all important information for the combat
   *
   * @param object combatArray	>> all important information init
   * @param object combatside		>> for what side to set the information
   */
  setCombatArray: function (originalCombatArray, combatside) {
    // var combatArray = jQuery.extend({}, originalCombatArray); //shallow copy
    var combatArray = jQuery.extend(true, {}, originalCombatArray); //deep copy

    var $this = ogame.messages.combatreport;
    $this.data.combatside = combatside;
    $this.data.memberSelection = false;

    if ($('#' + $this.data.combatside + '_select_combatreport').find(':selected').length > 0) {
      $this.data.memberSelection = true;
    } // make sure that activeMember becomes a STRING, else all hell will break loose!


    if ($this.data.memberSelection) {
      $this.data.activeMember = '' + $('#' + $this.data.combatside + '_select_combatreport').find(':selected').val();
    } else {
      $this.data.activeMember = '' + $('#' + $this.data.combatside + '_select_combatreport').data('memberName');
    }

    $this.data.activeMember = $this.data.activeMember.split("|", 1)[0];
    $this.data.combatArray = combatArray.member;
    $this.data.combatRounds = [];
    $this.data.combatRounds[combatside] = combatArray.combatRounds;
  },

  /**
   * Setter for combatside
   *
   * @param object combatside		>> for what side to set the information
   */
  setCombatside: function (combatside) {
    var $this = ogame.messages.combatreport;
    $this.data.combatside = combatside;
  },

  /**
   * checks if the given object is correct
   *
   * @param bool easyCheck		>> the result should be only success or more information
   * @param object checks			>>
   *  mixed checkingObject	>> variable, array etc u wanna check - without any parameter check for undefined and null
   *  object values2check	>> values you wanna compare with the given object ({'values':{'is':{},'isNot'{}}})
   *  object types2check	>> types you wanna check with typeof (isEmpty, number, object, string)
   *
   * @return object result		>> success: bool			|| success
   * 								>> allErrors: int
   * 								>> valueErrors: int
   * 								>> typeErrors: int
   * 								>> type: string
   * 								>> length: int
   * 								>> lengthIsChecked: bool
   * 								>> lengthError: int (1||0)
   */
  check: function (easyCheck, checkingObject, checks) {
    var checks = checks != null && typeof checks != 'undefined' && typeof checks == 'object' ? checks : false;
    var success = false;
    var checkingValueErrorCount = 0;
    var checkingTypeErrorCount = 0;
    var checkingLengthErrorCount = 0;
    var length = 0;
    var lengthIsProofed = false; // only if any other checks are given

    if (checks != false) {
      var values2check = checks['values'] != null && typeof checks['values'] != 'undefined' && typeof checks['values'] == 'object' ? checks['values'] : {};
      var types2check = checks['types'] != null && typeof checks['types'] != 'undefined' && typeof checks['types'] == 'object' ? checks['types'] : {};
      var length2check = checks['length'] != null && typeof checks['length'] != 'undefined' ? checks['length'] : false;

      if (!jQuery.isEmptyObject(values2check)) {
        for (index in values2check) {
          var isValueChecklist = values2check[index]; //checking for isValue or isNotValue

          if (index == 'is' && !jQuery.isEmptyObject(isValueChecklist)) {
            for (var isValue in isValueChecklist) {
              if (checkingObject != isValueChecklist[isValue]) {
                checkingValueErrorCount = checkingValueErrorCount + 1;
              }
            }
          }

          if (index == 'isNot' && !jQuery.isEmptyObject(isValueChecklist)) {
            for (var isNotValue in isValueChecklist) {
              if (checkingObject == isValueChecklist[isNotValue]) {
                checkingValueErrorCount = checkingValueErrorCount + 1;
              }
            }
          }
        }
      }

      if (!jQuery.isEmptyObject(types2check)) {
        if (types2check['isEmpty']) {
          if (jQuery.isEmptyObject(checkingObject)) {
            checkingTypeErrorCount = checkingTypeErrorCount + 1;
          }
        }

        for (var index in types2check) {
          if (typeof checkingObject == types2check[index]) {
            checkingTypeErrorCount = checkingTypeErrorCount + 1;
          }
        }
      }

      if (typeof checkingObject == 'object') {
        for (var index in checkingObject) {
          if (typeof checkingObject[index] != 'undefined') {
            length = length + 1;
          }
        }
      } else {
        var checkingString = checkingObject + "";
        length = checkingString.length;
      }

      if (length2check !== false && typeof length2check == 'number' && typeof length == 'number') {
        if (length != length2check) {
          checkingLengthErrorCount = checkingLengthErrorCount + 1;
        }

        lengthIsProofed = true;
      }
    }

    if (typeof checkingObject == 'undefined' || checkingObject == null) {
      checkingTypeErrorCount = checkingTypeErrorCount + 1;
    }

    var errorCount = checkingValueErrorCount + checkingTypeErrorCount;

    if (lengthIsProofed != false) {
      errorCount = errorCount + checkingLengthErrorCount;
    }

    if (errorCount == 0) {
      success = true;
    }

    var result = {
      'success': success,
      'allErrors': errorCount,
      'valueErrors': checkingValueErrorCount,
      'typeErrors': checkingTypeErrorCount,
      'type': typeof checkingObject,
      'length': length,
      'lengthChecked': lengthIsProofed,
      'lengthError': checkingLengthErrorCount
    };

    if (easyCheck) {
      return success;
    } else {
      return result;
    }
  },

  /**
   * set the combatinformation for the report (main-function)
   *
   * @param object combatArray	>> all important information init
   * @param object combatside		>> for what side to set the information
   */
  loadData: function (combatArray, combatside) {
    var $this = ogame.messages.combatreport;
    $this.setCombatArray(combatArray, combatside);
    $this.loadDataBySelectedCombatMember(combatArray, combatside);
    $this.setCombatValue();
  },

  /**
   * set roundspecific information
   *
   * @see ogame.messages.combatreport.setCombatText for params
   */
  loadDataBySelectedRound: function (attackerCombatArray, defenderCombatArray, selectedRound) {
    var $this = ogame.messages.combatreport;
    attackerCombatArray = jQuery.extend(true, {}, attackerCombatArray || {});
    defenderCombatArray = jQuery.extend(true, {}, defenderCombatArray || {});
    var round2show = parseInt(selectedRound, 10);
    if (isNaN(round2show) || round2show < 0) {
      round2show = 0;
    }
    var attacker = $('.attacker .participant_select option:selected').val(); // get the selected attacker

    var defender = $('.defender .participant_select option:selected').val(); // get the selected defender

    var attacker_coords = $('.attacker .participant_select option:selected').data('coords'); // get the coordinates of selected attacker planet (if planet selected)

    var defender_coords = $('.defender .participant_select option:selected').data('coords'); // get the coordinates of selected defender planet (if planet selected)

    var attacker_fleetID = [];
    var defender_fleetID = []; // check if planet was selected, if so we need to push its fleet Id in fleetIDs and sanitize the member name

    if (typeof attacker_coords != "undefined") {
      ids = attacker.split("|")[1].split(":");
      attacker_fleetID.push(ids);
      attacker = attacker.split("|")[0];
    } else if (attacker != 'all' && typeof attacker != "undefined") {
      // else if a member selected then we need to push the Ids of all its fleets in fleetIDs
      attacker_coords = 0;
      $('.attacker .participant_select option').each(function () {
        if (attacker == $(this).val().split("|")[0] && typeof $(this).val().split("|")[1] != "undefined") {
          attacker_fleetID.push($(this).val().split("|")[1].split(":"));
        }
      });
    } else {
      // no specifications if all was selected, attacker_fleetID must remain empty
      attacker_fleetID = [];
    }

    if (typeof defender_coords != "undefined") {
      ids = defender.split("|")[1].split(":");
      defender_fleetID.push(ids);
      defender = defender.split("|")[0];
    } else if (defender != 'all' && typeof defender != "undefined") {
      // else if a member selected then we need to push the Ids of all its fleets in fleetIDs
      defender_coords = 0;
      $('.defender .participant_select option').each(function () {
        if (defender == $(this).val().split("|")[0] && typeof $(this).val().split("|")[1] != "undefined") {
          defender_fleetID.push($(this).val().split("|")[1].split(":"));
        }
      });
    } else {
      // no specifications if all was selected, defender_fleetID must remain empty
      defender_fleetID = [];
    } // check if fleetID was not empty , then we need to get results of just this Fleets


    if (attacker_fleetID.length > 0) {
      for (var level1 in attackerCombatArray) {
        if (level1 == 'combatRounds') {
          for (var level2 in attackerCombatArray[level1][round2show]) {
            if (level2 == 'ships') {
              for (var shipIds in attackerCombatArray[level1][round2show][level2]) {
                var exist = $.inArray(shipIds, attacker_fleetID[0]); // check if we need the result of this fleet Id

                if (exist == -1) {
                  // if not , then remove its informations from the global result
                  delete attackerCombatArray[level1][round2show][level2][shipIds];
                }
              }
            }
          }
        }
      }
    }

    if (defender_fleetID.length > 0) {
      for (var level1 in defenderCombatArray) {
        if (level1 == 'combatRounds') {
          for (var level2 in defenderCombatArray[level1][round2show]) {
            if (level2 == 'ships') {
              for (var shipIds in defenderCombatArray[level1][round2show][level2]) {
                var exist = $.inArray(shipIds, defender_fleetID[0]); // check if we need the result of this fleet Id

                if (exist == -1) {
                  // if not , then remove its informations from the global result
                  delete defenderCombatArray[level1][round2show][level2][shipIds];
                }
              }
            }
          }
        }
      }
    }

    var attackerCombatRounds = attackerCombatArray['combatRounds'];
    var defenderCombatRounds = defenderCombatArray['combatRounds'];

    if ($this.check(true, attackerCombatRounds, {
      'length': selectedRound
    })) {
      round2show = round2show - 1;
    }

    round2show = round2show + "";
    if (!attackerCombatRounds || !attackerCombatRounds[round2show] || !defenderCombatRounds || !defenderCombatRounds[round2show]) {
      return;
    }
    $this.setCombatside('attacker');
    $this.setShipCount4All(attackerCombatRounds[round2show]);
    $this.setCombatside('defender');
    $this.setShipCount4All(defenderCombatRounds[round2show]);

    if ($this.data.memberSelection) {//$this.resetDropDowns();
    }

    $this.setCombatText(attackerCombatRounds, defenderCombatRounds, selectedRound);
  },

  /**
   * set the 2 dropdowns to no selected member
   */
  resetDropDowns: function () {
    $('#attacker_select_combatreport').val('all').ogameDropDown('refresh');
    $('#defender_select_combatreport').val('all').ogameDropDown('refresh');
  },

  /**
   * set all memberspecific information
   *
   * @param combatArray object	>> all important information init
   * @param combatside object		>> for what side to set the information
      * @param coords string         >> coordinates of planet
      * @param planetType int              >> 1 = planet, 3 = moon
   */
  loadDataBySelectedCombatMember: function (originalCombatArray, combatside, coords, planetType) {
    // var combatArray = jQuery.extend({}, originalCombatArray); //shallow copy
    var combatArray = jQuery.extend(true, {}, originalCombatArray); //deep copy
    // make sure that these params have a "proper" value

    coords = coords || 0;
    planetType = planetType || 1;
    var $this = ogame.messages.combatreport;
    $this.setCombatArray(combatArray, combatside); // set all ships of a combatside and get all active ships

    var ships = $('.' + $this.data.combatside + ' .buildingimg'); // Add defenses as well

    var defense = $('.' + $this.data.combatside + ' .defenseimg');
    ships = $.merge(ships, defense);
    var activeShips = $this.getShipsByMembersAndCoords($this.data.activeMember, coords, planetType); //set isActive-Flag to shippictures
    $this.setActiveFlag4Fleet(ships, activeShips);
    $this.displayShipData($this.data.activeMember, $this.data.combatside, combatArray['combatRounds'][combatArray['combatRounds'].length - 1], combatArray['member'], coords, planetType);
    $this.setCombatValue();
  }
};
function closeDetails(id, expireTime) {
  var elem = $("#fleet" + id);
  elem.children(".openDetails").children().children().attr("src", "/img/icons/de1e5f629d9e47d283488eee0c0ede.gif");
  elem.children(".quantity").show();
  elem.removeClass("detailsOpened");
  elem.addClass("detailsClosed");
  currentMovementTabExtensionStates[id] = [0, expireTime]; // set to 0 == closed

  updateCookieStatus(currentMovementTabExtensionStates);
}

function openDetails(id, expireTime) {
  var elem = $("#fleet" + id);
  elem.children(".openDetails").children().children().attr("src", "/img/icons/577565fadab7780b0997a76d0dca9b.gif");
  elem.children(".quantity").hide();
  elem.removeClass("detailsClosed");
  elem.addClass("detailsOpened");
  currentMovementTabExtensionStates[id] = [1, expireTime]; // set to 0 == closed

  updateCookieStatus(currentMovementTabExtensionStates);
}

function updateCookieStatus(tabStates) {
  var stringifiedState = JSON.stringify(tabStates);
  var stringifiedOptions = JSON.stringify({
    expires: Math.round(new Date().getTime() / 1000) + 7 * 86400
  });
  $.cookie("tabBoxFleets", stringifiedState, stringifiedOptions);
}

function openCloseDetails(id, expireTime) {
  if ($("#fleet" + id).attr("class") == "fleetDetails detailsOpened") {
    closeDetails(id, expireTime);
  } else {
    openDetails(id, expireTime);
  }
}

function preCloseMovements() {
  $.each(currentMovementTabExtensionStates, function (id, data) {
    if (data[0] == 0) {
      var elem = $("#fleet" + id + " span.openDetails a");
      var expireTime = elem.attr('data-end-time');
      closeDetails(id, expireTime);
    }
  });
}

function initMovement() {
  initToggleHeader('movement');
  preCloseMovements();

  if (showInfos == undefined) {
    var showInfos = 0;
  }

  $("a.openCloseDetails").click(function () {
    openCloseDetails($(this).attr('data-mission-id'), $(this).attr('data-end-time'));
  });
  $(".closeAll").click(function () {
    if (showInfos == 0) {
      showInfos = 1;
      $(".closeAll").children().removeClass('all_open').addClass('all_closed');
    } else {
      showInfos = 0;
      $(".closeAll").children().removeClass('all_closed').addClass('all_open');
    }

    $("a.openCloseDetails").each(function () {
      if (showInfos === 1) {
        closeDetails($(this).attr('data-mission-id'), $(this).attr('data-end-time'));
      } else if (showInfos === 0) {
        openDetails($(this).attr('data-mission-id'), $(this).attr('data-end-time'));
      }
    });
  });
  timerHandler.appendCallback(function () { });
}

function addUserToUnion() {
  $("#participantselect").append($("#buddyselect").find("li.ui-selected"));
}

function removeUserFromUnion() {
  $("#buddyselect").append($("#participantselect").find("li.ui-selected"));
}

function addUserToUnionByForm() {
  var user = $('#unionUserSearch').find('[name="addtogroup"]');
  var userName = user.val();
  var participant = $('#participantselect');

  if (participant.find('li[ref="' + userName + '"]').length == 0) {
    participant.append($(document.createElement('li')).attr('ref', userName).text(userName));
  }

  user.val('');
}

function setUnionUsers() {
  var unionUsers = '';
  $("#participantselect").find("li").each(function () {
    unionUsers += $(this).attr('ref') + ';';
  });
  unionUsers = unionUsers.substring(0, unionUsers.length - 1);
  $('#unionUsers').val(unionUsers);
}

function unionUser(response) {
  var data = $.parseJSON(response);

  if (data["status"]) {
    addUserToUnionByForm();
  } else {
    errorBoxAsArray(data["errorbox"]);
  }
}

function initFederationLayer() {
  $("#switch").click(function () {
    var searchFed = $("#searchFed");
    searchFed.find("> .wrap").toggle();
    searchFed.find("> #honorWarning").toggle();
  });
  $("#buddyselect, #participantselect").selectable({
    filter: "li:not(.undermark)"
  });
  $(document).undelegate('ul#buddyselect li', 'dblclick').delegate('ul#buddyselect li', 'dblclick', function () {
    addUserToUnion();
  }).undelegate('ul#participantselect li', 'dblclick').delegate('ul#participantselect li', 'dblclick', function () {
    removeUserFromUnion();
  });
}

function submit_unionform() {
  setUnionUsers();
  ajaxFormSubmit('unionform', $('form#unionform').attr('action'), unionEdit);
}

function recallShipCountdown(fleetId, currentRecallTime) {
  var thisObj = this;
  var $element = $(".reversal_time[ref='" + fleetId + "']");

  if (isMobile && $element.length) {
    this.updateCountdown = function () {
      var timestamp = thisObj.countdown.getLeftoverTime();
      var formattedDate = getFormatedDate(new Date(timestamp * 1000 + timeDiff), '[d].[m].[Y] [H]:[i]:[s]');
      $element.html(formattedDate);
    }; // countdown objekt


    thisObj.countdown = new oldcountdown(currentRecallTime, 3, 2);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}
function initNotesForm() {
  $('select').ogameDropDown();
  $("#createNote .text").trigger("keyup");

  if ($('#popupContent').length) {
    initNotes();
  }
}

function initNotes() {
  $('select').ogameDropDown();

  function formHasChanges(form) {
    var hasChanges = false;
    $(form).find(':input').each(function () {
      if (typeof $(this).data('value') != 'undefined') {
        if ($(this).data('value') != $(this).val()) {
          hasChanges = true;
        }
      }
    });
    return hasChanges;
  }

  var $overlayDiv = $('.overlayDiv.notices');
  $overlayDiv.find('.openOverlay').unbind('click').bind('click', function () {
    var overlayClass = $(this).attr('data-overlay-class');
    var options = {
      title: $(this).attr('data-title'),
      close: function () {
        var $thisObj = $('.' + overlayClass);

        if (formHasChanges($thisObj.find('form'))) {
          errorBoxDecision(LocalizationStrings.question, locaNotes.changesNotSaved + "<br/><br/>" + locaNotes.questionSaveChanges, LocalizationStrings.yes, LocalizationStrings.no, function () {
            $thisObj.find('form').trigger('submit');
            $thisObj.remove();
          }, function () {
            $thisObj.remove();
          }, true);
        } else {
          $thisObj.remove();
        }
      },
      'class': overlayClass
    };
    openOverlay($(this).attr('href'), options);

    if (overlayClass.indexOf('newNote-') === 0) {
      var number = parseInt(overlayClass.replace(/^newNote-/, '')) + 1;
      $(this).attr('data-overlay-class', 'newNote-' + number);
    }

    return false;
  });
  $(document).undelegate('#noteList form', 'submit').delegate('#noteList form', 'submit', function () {
    $.post($('#noteList').attr('rel'), $(this).serialize(), function (data) {
      $overlayDiv.html(data);
    });
  }).undelegate('#createNote form [type=submit]', 'click').delegate('#createNote form [type=submit]', 'click', function (e) {
    e.preventDefault();
    $(this).parents('form').submit();
  }).undelegate('#createNote form', 'submit').delegate('#createNote form', 'submit', function (e) {
    e.preventDefault();
    var $thisObj = $(this);
    $.ajax({
      url: $(this).attr('rel'),
      type: "post",
      data: $thisObj.serialize(),
      dataType: "json",
      error: function () {
        fadeBox(LocalizationStrings.error, true);
      },
      success: function (data) {
        if (data.error != null) {
          fadeBox(data.error, true);
        } else {
          if ($('#popupContent').length) {
            $(window).unbind("beforeunload.checkChanges");
            location.href = $thisObj.attr('rel') + "&popup=1";
          } else {
            if ($thisObj.parents('.overlayDiv').is(':visible')) {
              $thisObj.parents('.overlayDiv').dialog('option', 'close', function () {
                $(this).remove();
              }).dialog('close');
            }

            if (data.success != null) {
              fadeBox(data.success, false);
            }

            $overlayDiv.load($overlayDiv.find('#noteList').attr('rel'));
          }
        }
      }
    });
    return false;
  }).undelegate('#createNote .textBox', 'keyup touchstart change').delegate('#createNote .textBox', 'keyup touchstart change', function () {
    var sum = $(this).val().length;
    var max = $(this).attr('data-max-length');

    if (sum > max) {
      var range = $(this).getSelection();
      $(this).val($(this).val().substr(0, max));
      sum = max;
      $(this).setSelection(range);
    }

    $(this).parents("form").find(".cntChars").text(sum);
  });
  $(window).unbind("beforeunload.checkChanges").bind("beforeunload.checkChanges", function () {
    var hasChanges = false;
    $('#createNote form').each(function () {
      if (formHasChanges(this)) {
        hasChanges = true;
      }
    });

    if (hasChanges) {
      return locaNotes.changesNotSaved;
    }
  });
}
function getAjaxEventbox() {
  if (typeof ajaxEventboxURI === 'undefined') {
    return;
  }

  $.get(ajaxEventboxURI, reloadEventbox, "text");
}

var reloadEventBoxTimer = null;

function reloadEventbox(data) {
  var evalData;

  if (typeof data === 'string') {
    evalData = $.parseJSON(data);
  } else {
    evalData = data;
  }

  var type = typeof evalData["eventText"];
  var actionSum = parseInt(evalData["friendly"]) + parseInt(evalData["neutral"]) + parseInt(evalData["hostile"]);

  if (actionSum > 0) {
    var $eventList;
    var $eventDetails = $('<p class="event_list">');

    if ($('body').attr('id') === 'galaxy') {
      $eventDetails.append('<span class="next_event">' + eventboxLoca.nextEvent + ': <span class="countdown" id="tempcounter" name="countdown"></span></span>').append('<span class="next_event">' + eventboxLoca.nextEventText + ': <span class="' + evalData["eventType"] + '">' + evalData["eventText"] + '</span></span>');
      $eventList = $eventDetails;
    } else {
      var missions = actionSum === 1 ? eventboxLoca.mission : eventboxLoca.missions;
      $eventList = $('<p class="event_list">' + actionSum + ' ' + missions + ': </p>');

      if (evalData["friendly"]) {
        $eventList.append('<span class="undermark">' + evalData["friendly"] + ' ' + eventboxLoca.friendly + '</span>');
      }

      if (evalData["neutral"]) {
        if (evalData["friendly"]) {
          $eventList.append(', ');
        }

        $eventList.append('<span class="middlemark">' + evalData["neutral"] + ' ' + eventboxLoca.neutral + '</span>');
      }

      if (evalData["hostile"]) {
        if (evalData["friendly"] || evalData["neutral"]) {
          $eventList.append(', ');
        }

        $eventList.append('<span class="overmark">' + evalData["hostile"] + ' ' + eventboxLoca.hostile + '</span>');
      }

      $eventDetails.append('<span class="next_event">' + eventboxLoca.nextEvent + ': <span class="countdown" id="tempcounter" name="countdown"></span></span>').append('<span class="next_event">' + eventboxLoca.nextEventText + ': <span class="' + evalData["eventType"] + '">' + evalData["eventText"] + '</span></span>');
      $eventList.append($eventDetails);
    }

    $('#eventboxFilled p.event_list').remove();
    $('#eventboxFilled').prepend($eventList);
  }

  if (type === "string" || type === "undefined") {
    $("#eventboxLoading").hide();

    if (actionSum > 0) {
      $("#eventboxBlank").hide();
      $("#eventboxFilled").show(); // Dieser Countdown sorgt dafuer, dass nach dem Ablauf des aktuell angezeigten Events jeweils das naechste
      // geladen wird. Das 3 Sek. Delay sorgt dafuer, dass es nicht beliebig haeufig deswegen neu laedt...
      // Da es immer nur eine Eventbox gibt, muss der Kram im Gegensatz zu der Eventliste nicht weiter
      // abgesichert werden.

      if (reloadEventBoxTimer !== null) {
        timerHandler.removeCallback(reloadEventBoxTimer.timer);
      }

      reloadEventBoxTimer = new simpleCountdown(getElementByIdWithCache("tempcounter"), evalData["eventTime"], function () {
        setTimeout(getAjaxEventbox, 3000);
      });
    } else {
      $("#eventboxBlank").show();
      $("#eventboxFilled").hide();
    }
  }
}

(function ($) {
  $(document).undelegate('.eventToggle', 'click').delegate('.eventToggle', 'click', function () {
    toggleEvents();
    return false;
  });
  $(document).undelegate('#eventboxContent .toggleDetails', 'click').delegate('#eventboxContent .toggleDetails', 'click', function () {
    toggleDetails.call(this);
    return false;
  });
  $(function () {
    if ($("#eventboxContent").is(":visible")) {
      toggleEvents.loaded = true;
      $('#js_eventDetailsClosed').hide();
      $('#js_eventDetailsOpen').show();
    }

    if (window.isStandalonePage === undefined || window.isStandalonePage === false) {
      //This loads notification bar
      getAjaxEventbox(); // this loads even list (notification bar !== event list)

      refreshFleetEvents(true);
    }
  });
})(jQuery);
/**
 * Created by florianer on 04.07.16.
 */
if (ogame === undefined) {
  var ogame = {};
}

ogame.Notify = function (title, text, options) {
  this.canNotify = false;
  this.title = title || 'OGame';
  this.options = options || {};
  this.options.body = text || ''; // Let's check if the browser supports notifications

  if (!("Notification" in window)) {
    // alert("This browser does not support system notifications");
    return false;
  } // Let's check whether notification permissions have already been granted
  else if (Notification.permission === "granted") {
    // If it's okay let's create a notification
    this.canNotify = true;
  } // Otherwise, we need to ask the user for permission
  else if (Notification.permission !== 'denied') {
    Notification.requestPermission(function (permission) {
      // If the user accepts, let's create a notification
      if (permission === "granted") {
        this.canNotify = true;
      }
    });
  }
};

ogame.Notify.prototype.setImage = function (image) {
  this.options.icon = image;
};

ogame.Notify.prototype.setTag = function (tag) {
  this.options.tag = tag;
};

ogame.Notify.prototype.show = function () {
  if (this.canNotify) {
    this.notification = new Notification(this.title, this.options);
    setTimeout(this.notification.close.bind(this.notification), 5000);
  }
};
function scrollToTopOfDialog(dialog) {
  $('html, body').stop().animate({
    scrollTop: Math.max(0, dialog.offset().top - 300)
  }, 200);
}

function openOverlay(url, dialogParams) {
  dialogParams = dialogParams || {};

  if (dialogParams.title && $(".ui-dialog:visible span.ui-dialog-title:contains('" + String(dialogParams.title).replace(/'/g, "\\'") + "')").length) {
    return;
  }

  if (typeof openOverlay.index == "undefined") {
    openOverlay.index = 0;
  } else {
    openOverlay.index++;
  }

  var currentIndex = openOverlay.index;

  var isInternalUrl = false;
  try {
    if (!url || url.indexOf('javascript:') === 0 || url.indexOf('#') === 0 || url.charAt(0) === '/' || url.indexOf('./') === 0) {
      isInternalUrl = true;
    } else {
      var urlHost = new URL(url, window.location.href).host;
      if (urlHost === window.location.host) {
        isInternalUrl = true;
      }
    }
  } catch (e) {
    isInternalUrl = true;
  }

  if ((typeof dialogParams.type == 'undefined' || dialogParams.type != 'inline') && !isInternalUrl && !url.match(new RegExp("^(" + (typeof ogameUrl !== 'undefined' ? ogameUrl : '') + "|" + (typeof startpageUrl !== 'undefined' ? startpageUrl : '') + ")"))) {
    window.open('redir.php?url=' + encodeURIComponent(url), '_newtab');
    return;
  }

  if (typeof dialogParams.height == 'undefined') {
    dialogParams.height = "auto";
  }

  if (typeof dialogParams.width == 'undefined') {
    dialogParams.width = "auto";
  }

  if (typeof dialogParams.position == 'undefined') {
    if (isMobile && !isMobileApp) {
      dialogParams.position = {
        my: "top",
        at: "top",
        of: window
      };
    } else {
      dialogParams.position = {
        my: "center",
        at: "center",
        of: window
      };
    }
  }

  dialogParams.closeText = "";

  if ($(".overlayDiv").length && !isMobile) {
    var lastOverlay = $(".overlayDiv:last");
    var offset = lastOverlay.offset();
    if (offset) {
      dialogParams.position = {
        my: "left top",
        at: "left+" + (offset.left + 10) + " top+" + (offset.top + 10),
        of: window
      };
    }
  }

  function positionDialog(dialog) {
    var $dialogParent = dialog.parent(".ui-dialog");

    if ($dialogParent.length) {
      if (typeof $dialogParent.position === 'function') {
        $dialogParent.position({ my: 'center', at: 'center', of: window });
      }
      var topVal = parseInt($dialogParent.css('top'), 10);
      var leftVal = parseInt($dialogParent.css('left'), 10);
      if (!isNaN(topVal) && topVal < 0) {
        $dialogParent.css('top', '0px');
      }
      if (!isNaN(leftVal) && leftVal < 0) {
        $dialogParent.css('left', '0px');
      }
      $dialogParent.css('z-index', 4000);
    }
  }

  var type = dialogParams.type;
  delete dialogParams.type;

  if (type !== 'inline') {
    var loadImage = $(document.createElement('img')).attr('src', '/img/icons/4161a64a933a5345d00cb9fdaa25c7.gif').attr('alt', typeof LocalizationStrings !== 'undefined' ? (LocalizationStrings.loading || 'Loading...') : 'Loading...');
    var centerDiv = $(document.createElement('div')).css('text-align', 'center').css('margin-top', '20px').append(loadImage);
    var dialog = $(document.createElement("div")).addClass('overlayDiv').css('display', 'none').append(centerDiv).appendTo("body");

    var defaultClose = function () {
      dialog.find('select').ogameDropDown('destroy');
      var $uiDialog = dialog.closest('.ui-dialog');
      try {
        dialog.dialog('destroy');
      } catch (err) { }
      if ($uiDialog.length) {
        $uiDialog.remove();
      }
      dialog.remove();
      Tipped.hideAll();
    };

    switch (typeof dialogParams.close) {
      case 'function':
        // Nothing to do
        break;

      case 'string':
        var closeCallbacks = dialogParams.close.split(' ');

        dialogParams.close = function () {
          $.each(closeCallbacks, function (i, e) {
            if (e == '__default') {
              defaultClose();
            } else {
              window[e]();
            }
          });
        };

        break;

      default:
        dialogParams.close = defaultClose;
        break;
    }
  } else if (!dialogParams.close && type === 'inline') {
    dialogParams.close = function () {
      if (closeTradeResourcesOverlay && typeof closeTradeResourcesOverlay === 'function' && typeof traderObj !== 'undefined') {
        closeTradeResourcesOverlay(true);
      }

      if ($($(".ui-dialog span.ui-dialog-title:contains('" + dialogParams.title + "')").parents('.ui-dialog')[0]).length > 0) {
        $($(".ui-dialog span.ui-dialog-title:contains('" + dialogParams.title + "')").parents('.ui-dialog')[0]).remove();
      }

      $(".overlayDiv").removeClass("overlayDiv");
    };
  }

  if (typeof url == 'string') {
    var queryObject = $.deparam($.param.querystring(url));

    if (typeof queryObject.page != 'undefined') {
      dialog.attr('data-page', queryObject.page);
    }

    if (!isMobile && $.inArray(queryObject.page, popupWindows) != -1) {
      var top = Math.max(0, Math.floor($(window).height() / 2 - dialogParams.popupHeight / 2));
      var left = Math.max(0, Math.floor($(window).width() / 2 - dialogParams.popupWidth / 2));
      var popup = window.open(url + '&popup=1', queryObject.page, "width=" + dialogParams.popupWidth + "," + "height=" + dialogParams.popupHeight + "," + "scrollbars=yes," + "resizable=yes," + "top=" + top + "," + "left=" + left);
      dialog.remove();
      popup.focus();
      return;
    }
  }

  if (typeof dialogParams['class'] != 'undefined') {
    var overlayClass = dialogParams['class'].split(' ').join('.');

    if ($(".overlayDiv." + overlayClass).length) {
      $.get(url, {}, function (data) {
        $(".overlayDiv." + dialogParams['class']).empty().append(data).dialog("moveToTop");
      });
      dialog.remove();
      dialog = $(".overlayDiv." + overlayClass);

      if (typeof queryObject.page != 'undefined') {
        dialog.attr('data-page', queryObject.page);
      }

      if (typeof dialogParams['title'] != 'undefined') {
        dialog.dialog('option', 'title', dialogParams['title']);
      }

      scrollToTopOfDialog(dialog);
      return true;
    } else {
      dialog.addClass(dialogParams['class']);
    }
  }

  if (type == 'inline') {
    dialog = $(url);
  }

  if (isNaN(dialogParams.dragStart) && isNaN(dialogParams.dragStop)) {
    var background;

    dialogParams.dragStart = function () {
      $('html').data('noclick', true);
      dialog.dialog('option', 'width', dialog.width()).dialog('option', 'height', dialog.height());
      background = {
        'bg': dialog.css('background'),
        'image': dialog.css('background-image'),
        'x': dialog.css('background-position-x'),
        'y': dialog.css('background-position-y'),
        'position': dialog.css('background-position')
      };
      dialog.find('select').ogameDropDown('hide');
      dialog.children().hide(); // da die dropdowns nun ausserhalb sind, muessen sie auch separat versteckt und wieder angezeigt werden

      var dropDowns = dialog.find('.markItUpDropMenu[id]');

      for (var i = 0; i < dropDowns.length; ++i) {
        var $myDropDown = $('body>ul[rel=' + dropDowns[i].id + ']'); // Anpassung beim 1. Mal:

        var adjustTop = typeof $myDropDown.attr('old_left') == 'undefined' ? -18 : 0;
        var adjustLeft = typeof $myDropDown.attr('old_left') == 'undefined' ? -6 : 0;
        $myDropDown.attr('old_top', dialog.offset()['top'] + adjustTop).attr('old_left', dialog.offset()['left'] + adjustLeft).hide(); // Werte merken fuer dragStop
      }

      dialog.css('background', '#000000');
    };

    dialogParams.dragStop = function () {
      setTimeout(function () {
        $('html').data('noclick', false);
      }, 100); // try to use the different css properties of different browsers

      if (typeof dialog.bg == 'undefined' || dialog.bg.length == 0) {
        dialog.css('background-image', background.image);

        if (typeof background.position == 'undefined' || background.position.length == 0) {
          dialog.css('background-position-x', background.x).css('background-position-y', background.y);
        } else {
          dialog.css('background-position', background.position);
        }
      } else {
        dialog.css('background', background.bg);
      }

      dialog.children().show(); // verschiebe die Dropdowns in der gleichen Weise wie den Dialog selbst

      var dropDowns = dialog.find('.markItUpDropMenu[id]');

      for (var i = 0; i < dropDowns.length; ++i) {
        var $innerUl = $('body>ul[rel=' + dropDowns[i].id + ']');
        $innerUl.css({
          'top': parseInt($innerUl.css('top')) - $innerUl.attr('old_top') + dialog.offset()['top'] + 'px',
          'left': parseInt($innerUl.css('left')) - $innerUl.attr('old_left') + dialog.offset()['left'] + 'px'
        });

        if ($(dropDowns[i]).attr('data-opened') == 1) {
          $innerUl.show();
        }
      }

      dialog.dialog('option', 'width', dialogParams.width).dialog('option', 'height', dialogParams.height);
      positionDialog(dialog);
    };
  }

  if (isNaN(dialogParams.resizable)) {
    dialogParams.resizable = false;
  }

  if (isMobile) {
    dialogParams.draggable = false; //        dialogParams.modal = true;
  }

  if (dialogParams.modal) {
    dialogParams.open = function () {
      $('.ui-widget-overlay').css('height', '').css('width', '');
    };
  }

  switch (type) {
    case 'iframe':
      var width = overlayWidth;
      var height = overlayHeight;

      if (typeof dialogParams.iframeWidth != 'undefined') {
        width = dialogParams.iframeWidth;
        delete dialogParams.iframeWidth;
      }

      if (typeof dialogParams.iframeHeight != 'undefined') {
        height = dialogParams.iframeHeight;
        delete dialogParams.iframeHeight;
      }

      dialog.html("<iframe allowTransparency='true'" + "frameborder='0' hspace='0' src='" + url + "' " + "id='TB_iframeContent' name='TB_iframeContent" + Math.round(Math.random() * 1000) + "' " + "style='width:" + (width + 25) + "px;height:" + (height + 1) + "px;' >" + "</iframe>").dialog(dialogParams).dialog("moveToTop");
      positionDialog(dialog);
      break;

    case 'inline':
      var inlineObject = $(url);
      var $dialogParent = inlineObject.parent();
      inlineObject.addClass('overlayDiv').dialog(dialogParams).dialog("moveToTop");
      positionDialog(inlineObject);
      break;

    default:
      dialog.dialog(dialogParams).dialog("moveToTop");
      var $dialogParent = dialog.closest('.ui-dialog');
      if ($dialogParent.length) {
        $dialogParent.css('z-index', 4000);
      }
      $.get(url, {}).done(function (data) {
        dialog.empty().append(data);
        dialog.dialog('option', 'position', dialogParams.position || { my: 'center', at: 'center', of: window });
        setTimeout(function () {
          dialog.dialog('option', 'position', dialogParams.position || { my: 'center', at: 'center', of: window });
          positionDialog(dialog);
        }, 100);
        $(document).trigger('ajaxShowOverlay');
      }).fail(function () { });
  }

  Tipped.hideAll();
  $("select").ogameDropDown('hide');

  if (!isMobile) {
    $(window).bind('resize.overlay' + currentIndex, function () {
      if (dialog.is(':data(dialog)')) {
        dialog.dialog('option', 'position', dialog.dialog('option', 'position'));
        positionDialog(dialog);
      } else {
        $(window).unbind('resize.overlay' + currentIndex);
      }
    });
  }
} // checks if any overlay is there at all


function isOverlayOpen() {
  return $(".overlayDiv").length > 0;
}

function initOverlays() {
  $(document).undelegate('a[href*="overlay=1"], button[data-target*="overlay=1"], a.overlay, button.overlay', 'click').delegate('a[href*="overlay=1"], button[data-target*="overlay=1"], a.overlay, button.overlay', 'click', function (e) {
    e.preventDefault();
    var url = $(this).attr('href') || $(this).attr('data-target');

    if (typeof $(this).data('overlay-token') !== 'undefined') {
      url += "&token=" + $(this).data('overlay-token');
    }

    if ($(this).data('overlay-same')) {
      var $uiDialog = $(this).parents('.ui-dialog');
      var $overlayDiv = $uiDialog.find('.overlayDiv');

      if ($(this).data('overlay-same') && $overlayDiv.length > 0) {
        $.get(url, {}, function (data) {
          removeTooltip($overlayDiv.find(getTooltipSelector()));
          $overlayDiv.empty() // force repaint (ie 8 bug q.q)
            .append(data) // force repaint (ie 8 bug -.-)
            .dialog('moveToTop');
          $overlayDiv.dialog("option", "position", $overlayDiv.dialog("option", "position"));
          $uiDialog.css('z-index', 4000);
          $uiDialog.hide(); // force repaint (ie 9/10 bug ~=[,,_,,]:3)

          $uiDialog.show(); // force repaint...  ie 9/10 bug (/¯◡ ‿ ◡)/¯ ~ ┻━┻
        });
        return false;
      }
    }

    var dialogParams = {
      zIndex: 4000
    };

    if ($(this).data('overlay-title')) {
      dialogParams.title = $(this).data('overlay-title');
    } else if (typeof $(this).attr('title') != 'undefined' && $(this).attr('title').length) {
      dialogParams.title = $(this).attr('title');
    } else if ($(this).data('tipped_restore_title')) {
      dialogParams.title = $(this).data('tipped_restore_title').replace(/^.+\|/, '');
    }

    if ($(this).data('overlay-class')) {
      dialogParams['class'] = $(this).data('overlay-class');
    }

    if ($(this).data('overlay-width')) {
      dialogParams.width = $(this).data('overlay-width');
    }

    if ($(this).data('overlay-height')) {
      dialogParams.height = $(this).data('overlay-height');
    }

    if ($(this).data('overlay-popup-width')) {
      dialogParams.popupWidth = $(this).data('overlay-popup-width');
    }

    if ($(this).data('overlay-popup-height')) {
      dialogParams.popupHeight = $(this).data('overlay-popup-height');
    }

    if ($(this).data('overlay-modal')) {
      dialogParams.modal = $(this).data('overlay-modal');
      dialogParams.resizable = false;
      dialogParams.draggable = false;
    }

    if ($(this).data('overlay-iframe')) {
      dialogParams.type = 'iframe';

      if ($(this).data('iframe-width')) {
        dialogParams.iframeWidth = $(this).data('iframe-width');
      }

      if ($(this).data('iframe-height')) {
        dialogParams.iframeHeight = $(this).data('iframe-height');
      }
    } else if ($(this).data('overlay-inline')) {
      dialogParams.type = 'inline';
      url = $(this).data('overlay-inline');
    }

    if ($(this).data('overlay-close')) {
      dialogParams.close = $(this).data('overlay-close');
    }

    openOverlay(url, dialogParams);
    return false;
  });
}

function updateOverlayToken(tokenId, updateToken) {
  $('[data-overlay-token-id=' + tokenId + ']').data('overlay-token', updateToken);
  token = updateToken;
}
function initOverview() {
  $(".cancelMove").click(function () {
    var thisObj = $(this);
    var locationObj = window.location;
    errorBoxDecision(planetMoveLoca["askTitle"], planetMoveLoca["askCancel"], planetMoveLoca["yes"], planetMoveLoca["no"], function () {
      $.ajax({
        method: "post",
        url: thisObj.attr("rel"),
        data: {
          _token: (typeof token !== "undefined" ? token : $('meta[name="csrf-token"]').attr("content"))
        },
        dataType: "json",
        cache: false,
        success: function (data) {
          if (data.error.length > 0) {
            fadeBox(data.error, true);
          } else {
            location.href = getRedirectLink();
          }
        },
        error: function () {
          fadeBox(planetMoveLoca["error"], true);
        }
      });
    });
  });
  $(document).undelegate('#planetMaintenanceDelete', 'submit').delegate('#planetMaintenanceDelete', 'submit', function (e) {
    e.preventDefault();
    ajaxFormSubmit('planetMaintenanceDelete', $(this).attr('action'), planetGivenup);
  }).undelegate('#abandonplanet #block', 'click').delegate('#abandonplanet #block', 'click', function (e) {
    e.preventDefault();

    if (!hasAPassword) {
      var question = $("#giveupHeadline").attr('rel') == 3 ? loca.moonGiveupQuestion : loca.planetGiveupQuestion;
      question = question.replace("%planetName%", $("#giveupName").text()).replace("%planetCoordinates%", $("#giveupCoordinates").text());
      errorBoxDecision($("#giveupHeadline").text(), question, LocalizationStrings.yes, LocalizationStrings.no, function () {
        $('#planetMaintenanceDelete').submit();
      });
    } else {
      show_hide_menus('#validate');
      show_hide_menus('#giveUpNotification');
    }
  }).undelegate('.openPlanetRenameGiveupBox', 'click').delegate('.openPlanetRenameGiveupBox', 'click', function (e) {
    e.stopPropagation();
    openPlanetRenameGiveupBox();
  });
}

function clearField() {
  currentValue = $("#planetName").val();

  if (defaultName == currentValue) {
    clearInput("#planetName");
  }
}

function fillField() {
  currentValue = $("#planetName").val();

  if (currentValue == "") {
    $("#planetName").val(defaultName);
  }
}

function openBuddyOverlay(url, title) {
  openOverlay(url, {
    'class': 'buddies',
    'title': title
  });
}

function planetGivenup(data) {
  errorBoxAsArray(data["errorbox"]);

  if (typeof data["newAjaxToken"] == 'string') {
    $("#planetMaintenanceDelete input[name='_token']").val(data["newAjaxToken"]);
  }

  if (typeof data["password_checked"] != "undefined" && data["password_checked"]) {
    $("#planetMaintenanceDelete").attr('action', data["intent"]);
  }
}
// https://tc39.github.io/ecma262/#sec-array.prototype.find
if (!Array.prototype.find) {
  Object.defineProperty(Array.prototype, 'find', {
    value: function (predicate) {
      // 1. Let O be ? ToObject(this value).
      if (this == null) {
        throw new TypeError('"this" is null or not defined');
      }

      var o = Object(this); // 2. Let len be ? ToLength(? Get(O, "length")).

      var len = o.length >>> 0; // 3. If IsCallable(predicate) is false, throw a TypeError exception.

      if (typeof predicate !== 'function') {
        throw new TypeError('predicate must be a function');
      } // 4. If thisArg was supplied, let T be thisArg; else let T be undefined.


      var thisArg = arguments[1]; // 5. Let k be 0.

      var k = 0; // 6. Repeat, while k < len

      while (k < len) {
        // a. Let Pk be ! ToString(k).
        // b. Let kValue be ? Get(O, Pk).
        // c. Let testResult be ToBoolean(? Call(predicate, T, « kValue, k, O »)).
        // d. If testResult is true, return kValue.
        var kValue = o[k];

        if (predicate.call(thisArg, kValue, k, o)) {
          return kValue;
        } // e. Increase k by 1.


        k++;
      } // 7. Return undefined.


      return undefined;
    },
    configurable: true,
    writable: true
  });
} // https://tc39.github.io/ecma262/#sec-array.prototype.findindex


if (!Array.prototype.findIndex) {
  Object.defineProperty(Array.prototype, 'findIndex', {
    value: function (predicate) {
      // 1. Let O be ? ToObject(this value).
      if (this == null) {
        throw new TypeError('"this" is null or not defined');
      }

      var o = Object(this); // 2. Let len be ? ToLength(? Get(O, "length")).

      var len = o.length >>> 0; // 3. If IsCallable(predicate) is false, throw a TypeError exception.

      if (typeof predicate !== 'function') {
        throw new TypeError('predicate must be a function');
      } // 4. If thisArg was supplied, let T be thisArg; else let T be undefined.


      var thisArg = arguments[1]; // 5. Let k be 0.

      var k = 0; // 6. Repeat, while k < len

      while (k < len) {
        // a. Let Pk be ! ToString(k).
        // b. Let kValue be ? Get(O, Pk).
        // c. Let testResult be ToBoolean(? Call(predicate, T, « kValue, k, O »)).
        // d. If testResult is true, return k.
        var kValue = o[k];

        if (predicate.call(thisArg, kValue, k, o)) {
          return k;
        } // e. Increase k by 1.


        k++;
      } // 7. Return -1.


      return -1;
    },
    configurable: true,
    writable: true
  });
}
function initPreferences() {
  $('.category').click(function () {
    if (document.prefs && typeof document.prefs.reset === 'function') {
      document.prefs.reset();
    }
  });
  let copySubmitButton = $('.copy2PtrConainer a');
  copySubmitButton.on('click', this.onClickExecutePtrCopy.bind(this)); // solution to chrome auto-filling username and password, dynamically add password field
  // once user types in new password

  $('#db_character').on('input', function () {
    if ($('#db_character').val()) {
      if (!$('#db_character_password').length) {
        $('#confirmPasswordWrapper').show();
        $('#confirmPasswordContainer').append(`
                        <input class="textInput w200"
                               id="db_character_password"
                               type="password"
                               value=""
                               size="30"
                               name="db_character_password"
                               autocomplete="new-password"
                        />
                    `);
      }
    } else {
      $('#confirmPasswordWrapper').hide();
      $('#db_character_password').remove();
    }
  }); // Generell immer die erste Gruppe öffnen
  // WICHTIG ZUM DURCHKLICKEN DER TABS

  $('div.wrap > div.group').hide();
  $('div.wrap > div.group:first,' + 'div.wrap:eq(1) > div.group:eq(0),' + 'div.wrap:eq(2) > div.group:eq(0),' + 'div.wrap:eq(3) > div.group:eq(0)').show();
  $('div.wrap > div.bar').click(function () {
    $(this).next('div.group:hidden').slideDown('fast', function () {
      Tipped.show($(':input:visible'));
    }).siblings('div.group:visible').slideUp('fast', function () {
      Tipped.hide($(':input:not(:visible)'));
    });
    $('.formError').validationEngine('closePrompt');
  });
  $('.content .bar').hover(function () {
    $(this).addClass('bar-hover');
  }, function () {
    $(this).removeClass('bar-hover');
  });
  $('#newpass1').bind('keyup', function () {
    var value = $(this).val();
    var length = value.length;
    var hasSpecialChars = value.match(/[^A-Za-z\d]/);
    var hasNumbers = value.match(/\d/);
    var hasMixedCase = value.match(/[a-z]/) && value.match(/[A-Z]/);
    var score = 0;
    var maxScore = 4;
    var fulfilled = {
      'length': false,
      'mixed-case': false,
      'special-chars': false,
      'numbers': false
    };

    if (length >= passwordMinLength && length <= passwordMaxLength) {
      fulfilled['length'] = true;
      score++;
    }

    if (hasMixedCase) {
      fulfilled['mixed-case'] = true;
      score++;
    }

    if (hasNumbers) {
      fulfilled['numbers'] = true;
      score++;
    }

    if (hasSpecialChars) {
      fulfilled['special-chars'] = true;
      score++;
    }

    for (var name in fulfilled) {
      var isFulfilled = fulfilled[name];
      var element = $('#password-meter-status-' + name);
      element.find('img.status-checked').css('visibility', isFulfilled ? 'visible' : 'hidden');
    }

    var rating = Math.floor(score / maxScore * 2);
    var levels = new Array('low', 'medium', 'high');

    for (var i in levels) {
      if (i != rating) {
        $('#password-meter-rating-' + levels[i]).removeClass('arrow');
      } else {
        $('#password-meter-rating-' + levels[i]).addClass('arrow');
      }
    }
  });
  $(".contentzs").tabs({
    beforeActivate: function (event, ui) {
      $("input#selectedTab").val($(ui.tab).parent().prevAll().length);
    },
    activate: function () {
      Tipped.hide($('input:not(:visible)'));
      Tipped.show($('input:visible'));
    },
    active: selectedTab
  });
  $("#sortSetting").unbind('change').bind('change', function () {
    var name = "settings_order";

    if ($(this).val() == customSorting) {
      var $sortOrder = $("#sortOrder");
      $sortOrder.attr("disabled", "disabled").attr("name", "");
      $("#sortOrderHidden").attr("name", name).val($sortOrder.val());
      $("#sortOrder").next(".dropdown").addClass('disabled');
    } else {
      $("#sortOrder").next(".dropdown").removeClass('disabled');
      var $sortOrderHidden = $("#sortOrderHidden");
      $sortOrderHidden.attr("name", "");
      $("#sortOrder").removeClass('disabled').attr("name", name).removeAttr("disabled").val($sortOrderHidden.val());
    }
  }).trigger('change'); //initFormValidation();

  if (moveInProgress) {
    $("form#prefs").on('submit', function (e) {
      var $thisObj = $(this);

      if ($thisObj.find('input#urlaubs_modus.notOnVacation:checked').length) {
        errorBoxDecision(LocalizationStrings.attention, preferenceLoca.planetMoveQuestion, LocalizationStrings.yes, LocalizationStrings.no, function () {
          $thisObj.off('submit').submit();
        });
        e.preventDefault();
        return false;
      }
    });
  }

  if (hasAPassword) {
    $("#prefs").bind('submit', function () {
      var $thisObj = $(this);
      var nameChange = $("#db_character", $thisObj);

      if (!$thisObj.data('asking') && nameChange.val() != undefined && nameChange.val().length) {
        $thisObj.data('asking', true);
        errorBoxDecision(preferenceLoca.changeNameTitle, preferenceLoca.changeNameQuestion.replace("%newName%", $("#db_character", $thisObj).val()), LocalizationStrings.yes, LocalizationStrings.no, function () {
          $thisObj.submit();
          $thisObj.data('asking', false);
        }, function () {
          $thisObj.data('asking', false);
        });
        return false;
      }
    });
  }

  // Vacation mode activation confirmation
  $("#prefs").on('submit', function (e) {
    var $thisObj = $(this);

    // Check if trying to activate vacation mode (checkbox is checked and has class 'notOnVacation')
    if ($thisObj.find('input#urlaubs_modus.notOnVacation:checked').length && !moveInProgress) {
      if (!$thisObj.data('vacation_confirming')) {
        $thisObj.data('vacation_confirming', true);
        errorBoxDecision(
          LocalizationStrings.attention,
          preferenceLoca.vacationModeQuestion,
          LocalizationStrings.yes,
          LocalizationStrings.no,
          function () {
            // User clicked yes - submit the form
            $thisObj.data('vacation_confirming', false);
            $thisObj.off('submit').submit();
          },
          function () {
            // User clicked no - reset the checkbox and clear the flag
            $thisObj.find('input#urlaubs_modus').prop('checked', false);
            $thisObj.data('vacation_confirming', false);
          }
        );
        e.preventDefault();
        return false;
      }
    }
  });

  // Vacation mode button handler
  $("#vacation-mode-button").on('click', function (e) {
    e.preventDefault();
    var vacationCheckbox = $("#urlaubs_modus");

    // Toggle the checkbox state
    if (vacationCheckbox.is(':checked')) {
      vacationCheckbox.prop('checked', false);
    } else {
      vacationCheckbox.prop('checked', true);
    }

    // Trigger form submission which will handle the confirmation popup
    $("#prefs").submit();
  });

  // Im aktiven Tab aber die richtige Auswahl öffnen


  if (tabsDisabled) {
    $(".contentzs").tabs("option", "disabled", [1, 2]);
    $("#tabGeneral, #tabRepresentation").attr("title", preferenceLoca.tabDisabled).attr("class", "tooltip");
  }

  $('div.wrap:visible > div.bar:eq(' + openGroup + ')').click();
}

function onClickExecutePtrCopy(e) {
  e.stopPropagation();
  e.preventDefault();
  errorBoxDecision(LocalizationStrings.question, preferenceLoca.copyToPtrQuestion, LocalizationStrings.yes, LocalizationStrings.no, function () {
    $.post($('.copy2PtrConainer a').attr('href'), {
      _token: token
    }, response => {
      let data = JSON.parse(response);
      token = data.newAjaxToken;

      if (data.status === 'success') {
        console.log(data.content);
        $('.copy2PtrConainer .fieldwrapper').replaceWith(data.content);
      }
    });
  });
}
function pqChangeTarget(obj) {
  window.location = $(obj).data('targetUrl');
}

function switchProductionTab(tab) {
  $("#productionqueuecomponent .spaceObjectTab").addClass('inactive');
  $(`#productionqueuecomponent .spaceObjectTab.${tab}`).removeClass('inactive');
  let targetQueues = tab === 'planet' ? 'moonProduction' : 'planetProduction';
  $(`#productionqueuecomponent .${targetQueues}`).hide();
  $(`#productionqueuecomponent .${tab}Production`).show();
}
function display_info(type) {
  if (document.getElementById("infoInput").innerHTML == "" || document.getElementById("infoInput").innerHTML != get_displayText(type)) {
    document.getElementById("infoInput").innerHTML = get_displayText(type);
  }
}

function display_error(type) {
  if (document.getElementById("errorInput").innerHTML == "" || document.getElementById("errorInput").innerHTML != get_errorText(type)) {
    document.getElementById("errorInput").innerHTML = get_errorText(type);
    document.getElementById("error").style.display = "block";
  }
}

function hide_error(type) {
  document.getElementById("errorInput").innerHTML = "";
  document.getElementById("error").style.display = "none";
}

function checkUsername() {
  var username = document.forms['new'].elements['username'].value;

  if (username.length < 3 || username.length >= 20) {
    display_error("username");
  } else {
    hide_error();
  }
}

function checkEmail() {
  var email = document.forms['new'].elements['email'].value;
  validate = email.match(/[a-zA-Z0-9]+@+[a-zA-Z0-9]+[.]+[a-zA-Z0-9]{2,4}/);

  if (email.length < 3 || email.length >= 64 || !validate) {
    display_error("email");
  } else {
    hide_error();
  }
}
/**
 * Created by christian.wiedemann on 15.03.2016.
 */
var TECHID_REPAIR_DOCK = 36;
var burnUpCountDownForStationScreen = {};
var repairTimeDownForStationScreen = {};

function displayBurnUpEnquiry() {
  var button = $("input.burnUpButton");
  errorBoxDecision(button.data("loca_box_text"), button.data("loca_decision_text"), button.data("loca_yes"), button.data("loca_no"), function () {
    $.ajax({
      url: button.data("url"),
      success: function (result) {
        var decoded = jQuery.parseJSON(result);

        if (decoded.success) {
          fadeBox(decoded.reason, false, function () { });
          redirectSpaceDock();
        } else {
          fadeBox(decoded.reason, true, function () { });
        }
      }
    });
  }, function () { });
}

function startWreckFieldRepairs() {
  var button = $("input.startRepairsButton");
  $.ajax({
    url: button.data("url"),
    success: function (result) {
      var decoded = jQuery.parseJSON(result);

      if (decoded.success) {
        fadeBox(decoded.reason, false, function () { });
        redirectSpaceDock();
      } else {
        fadeBox(decoded.reason, true, function () { });
      }
    }
  });
}

function reCommissionShips() {
  var button = $("input.reCommissionButton");
  $.ajax({
    url: button.data("url"),
    success: function (result) {
      var decoded = jQuery.parseJSON(result);

      if (decoded.success) {
        fadeBox(decoded.reason, false, function () { });
        redirectSpaceDock();
      } else {
        fadeBox(decoded.reason, true, function () { });
      }
    }
  });
}

function registerBurnUpCountDown(elementId) {
  var burnUpCountDownElement = $(elementId);
  var duration = $(elementId).data('duration');

  if (duration > 0) {
    if (!burnUpCountDownForStationScreen[elementId]) {
      burnUpCountDownForStationScreen[elementId] = new simpleCountdown(burnUpCountDownElement, duration, function () {
        location.reload();
      });
    }
  }
}

function registerRepairTimeCountDown(elementId) {
  var repairTimeCountDownElement = $(elementId);
  var duration = $(elementId).data('duration');

  if (duration > 0) {
    if (!repairTimeDownForStationScreen[elementId]) {
      repairTimeDownForStationScreen[elementId] = new simpleCountdown(repairTimeCountDownElement, duration, function () {
        location.reload();
      });
    }
  }
}

$(document).on("click", "div.burnUpButton", displayBurnUpEnquiry);
$(document).on("click", "div.startRepairsButton", startWreckFieldRepairs);
$(document).on("click", "div.reCommissionButton", reCommissionShips);
$(document).on("ajaxShowElement", function (event, tid) {
  if (tid == TECHID_REPAIR_DOCK) {
    registerBurnUpCountDown("#burnUpCountDownForStationScreen");
    registerRepairTimeCountDown("#repairTimeCountDownForStationScreen");
  }
});
$(document).on("ajaxShowOverlay", function (event) {
  registerBurnUpCountDown("#burnUpCountDownForRepairOverlay");
  registerRepairTimeCountDown("#repairTimeCountDownForRepairOverlay");
});
function initResourceTrader() {
  $(".big_tabs").tabs({
    activate: hideTipsOnTabChange
  });
  $('.resource_link').on('click', onSelectResource);
  $('.btn_calltrader').on('click', callTrader);
}

function onSelectResource(e) {
  var $resource = $(e.currentTarget); // if trader was not previously selected

  if (!$resource.hasClass('active')) {
    // mark new resource as active
    $('.resource_link').removeClass('active');
    $resource.addClass('active'); // blue
    // make the button sharp

    $('.btn_calltrader').attr('disabled', false).data('offerId', $resource.data('resourceId'));
    var $getNewTrader = $('.getNewTraderDiv'); // if the get-new-trader-button is hidden XOR we click on the resource of our last (still active) trader

    if ($getNewTrader.hasClass('hidden') && !$resource.hasClass('oldTraderActive') || !$getNewTrader.hasClass('hidden') && $resource.hasClass('oldTraderActive')) {
      // switch visibility of get-new-trader-button and open-last-trader-button
      $getNewTrader.parent().children().toggleClass('hidden');
    }
  }
}

function showTradeNowButton() {
  if ($("#callTrader").hasClass("traderActive")) {
    $("#callTrader").show();
  } else {
    $("#callTrader").hide();
  }
}
/* ******** Code from Old Trader = Resource Trader ******* */


function calcCosts(id, amount) {
  return Math.ceil(amount * factor[offer_id] / factor[id]);
}

function calcInputFromCosts(id, amount) {
  return Math.max(Math.floor(amount / factor[offer_id] * factor[id]), 0);
}

function setValue(id, value) {
  if (offer_id == id) {
    $("#" + id + "_value_label").html(number_format(value, 0, loca['decimalPoint'], loca['thousandsSeparator']));
  } else {
    formatNumber("#" + id + '_value', value);
  }
}

function checkValue(id) {
  setValue(id, Math.min(getValue($("#" + id + "_value").val()), Math.round(freeStorage[id])));
  free_id = 6 - id - offer_id;
  offer_costs = calcCosts(free_id, getValue($("#" + free_id + "_value").val()));
  costs = calcCosts(id, getValue($("#" + id + "_value").val()));
  freeOfferCosts = Math.round(offer_amount - offer_costs);

  if (costs > freeOfferCosts) {
    setValue(id, calcInputFromCosts(id, freeOfferCosts));
    costs = calcCosts(id, getValue($("#" + id + "_value").val()));
  }

  offer_costs = offer_costs + costs;
  setValue(offer_id, offer_costs);
  document.getElementById(id + '_storage').innerHTML = number_format(freeStorage[id] - getValue($("#" + id + "_value").val()), 0, loca['decimalPoint'], loca['thousandsSeparator']);
}

function setMaxValue(id) {
  setValue(id, freeStorage[id]);
  checkValue(id);
}

function callTrader(e) {
  if ($(e.currentTarget).attr('disabled') == 'disabled') {
    return;
  }

  var id = $(e.currentTarget).data('offerId'),
    askOverwrite = $(e.currentTarget).data('askOverwrite');

  if (typeof askOverwrite == 'undefined') {
    askOverwrite = true;
  }

  if (darkMatter < traderCosts) {
    errorBoxDecision(LocalizationStrings.error, loca.errorNotEnoughDM, LocalizationStrings.yes, LocalizationStrings.no, redirectBuyPremium);
    return;
  }

  function newTrader() {
    if (!$('.call_trader_box .getNewTraderDiv').hasClass('hidden')) {
      $('.call_trader_box').children().toggleClass('hidden');
    }

    $('.resource_list .resource_link').removeClass('oldTraderActive').filter(function (index) {
      return $(this).data('resourceId') == id;
    }).addClass('oldTraderActive'); // remove class from all resources, add to active trader

    $.post(traderCallLink, {
      offer_id: id,
      _token: token
    }, function (data) {
      data = $.parseJSON(data);
      token = data.newAjaxToken;

      if (data["status"] == "1") {
        $('#callTrader').show().addClass('traderActive');
        traderObj.reloadResources();
        $("#callTrader").addClass("traderActive").show();
        openOverlay(traderOverlayLink, {
          'class': "traderlayer"
        });
        var $activeTrader = $("#activeTrader");
        var resourceName = "metal";
        var headline = loca.traderResourceTitleMetal;

        switch (id) {
          case 2:
            resourceName = "crystal";
            headline = loca.traderResourceTitleCrystal;
            break;

          case 3:
            resourceName = "deut";
            headline = loca.traderResourceTitleDeuterium;
            break;
        }

        $activeTrader.find('.left_content #material').attr('class', resourceName);
        $activeTrader.find('p.stimulus').html(headline);
        $activeTrader.show();
        $("#boxHeader, #boxFooter").show();
      } else {
        errorBoxAsArray(data["errorbox"]);
      }
    });
  }

  if (askOverwrite && $("#callTrader").is(':visible')) {
    errorBoxDecision(loca.traderResourceNewQuestionHeadline, loca.traderResourceNewQuestion, LocalizationStrings.yes, LocalizationStrings.no, newTrader);
  } else {
    newTrader();
  }
}

function tradeDone(data) {
  data = $.parseJSON(data);
  token = data.token;

  if (data.status === true) {
    closeTradeResourcesOverlay();
  }

  errorBoxAsArray(data["errorbox"]);
}

function closeTradeResourcesOverlay(doNotDisableCallTrader) {
  $(".overlayDiv.traderlayer").remove();
  traderObj.reloadResources();

  if (!doNotDisableCallTrader) {
    $('.call_trader_box').children().toggleClass('hidden');
    $("#callTrader").removeClass('traderActive').hide();
    $('.btn_calltrader').attr('disabled', true);
    $('.resource_link').removeClass('oldTraderActive active');
    $("#activeTrader").hide();
  }
}
function closeSearch() {
  if (currentPage !== undefined) {
    if (currentPage == 'fleet1' || currentPage == 'fleet2') {
      $('a#continue').focus();
    } else if (currentPage == 'fleet3') {
      $('a#start').focus();
    }
  }
}
// moved to global scope due to CDN issues
inventoryObj = {
  currentPage: null,
  currentItems: null,
  currentItem: null,
  currentCategory: null,
  activatingItem: false,
  initalizeSlider: function (items, slider, width, height, doSlideIn, force, titleClass, small, buildNavigation) {
    if (inventoryObj.currentItems == items && typeof force == 'undefined' || force == false) {
      return;
    }

    inventoryObj.currentItems = items; // don't use slideIn on Overview

    doSlideIn = doSlideIn || 'slideIn';
    titleClass = titleClass || 'tooltipHTML js_hideTipOnMobile';

    if (typeof small == 'undefined') {
      small = true;
    }

    if (typeof buildNavigation == 'undefined') {
      buildNavigation = true;
    }

    $('#' + slider + 'Box').remove('.anythingSlider');
    var newItems = [];
    var counter = 0;

    for (var key in items) {
      var item = items[key];

      if (typeof item.hide != 'undefined' && item.hide) {
        continue;
      }

      if (inventoryObj.currentPage == 'shop' || inventoryObj.currentPage == 'inventory') {
        // switch sorting horizontal <=> vertical
        var modulo = counter % inventoryObj.itemsPerSlide;
        newItems[counter + 2 * (modulo % 3) - 2 * Math.floor(modulo / 3)] = item;
      } else {
        // buff bar
        newItems[counter] = item;
      }

      counter++;
    }

    var slideCounter = 0,
      i = 0,
      $newSlider = $('<ul id="' + slider + '" />');

    for (var length = newItems.length; i < length; i++) {
      if (typeof newItems[i] == 'undefined') {
        $lastSlide.append('<div class="item_img"><div class="empty border5px"></div></div>');
        continue;
      }

      var item = newItems[i];

      if (i % inventoryObj.itemsPerSlide == 0) {
        var $lastSlide = $('<li class="slide_' + slideCounter + '" />').appendTo($newSlider);
        slideCounter++;
      }

      var amount, amountClass, saleBadge;

      if (inventoryObj.currentPage == 'shop') {
        amount = getNumberFormatShort(item.costs, null) + ' ' + loca.currency[item.currency];
        amountClass = 'price';
      } else {
        amount = getNumberFormatShort(item.amount);
        amountClass = 'amount';
      }

      var imageName;

      if (small) {
        imageName = item.imageLarge + '-75x.png';
      } else {
        imageName = item.imageLarge + '-100x.png';
      }

      var activationClass;

      if (item.canBeActivated || item.canBeBoughtAndActivated) {
        activationClass = "enabled";
      } else {
        activationClass = "disabled";
      }

      if (item.isReduced) {
        saleBadge = '<div class="sale_badge ' + activationClass + '"></div>';
      } else {
        saleBadge = '';
      }

      var isActiveClass = item.timeLeft != null ? ' js_is_active ' : '';
      var remainingTime = '';
      var itemTitle = item.title;

      if (slider.indexOf('js_activeItemSlider') != -1) {
        itemTitle = ''; // only show remaining time on active item slider AND if the item is active:

        remainingTime = item.timeLeft != null ? '<span class="js_duration undermark" data-total-duration="' + item.totalTime + '">' + item.timeLeft + '</span>' : '';
      }

      var pusher = ''; // Only show pusher on overview when item is active:

      if (item.timeLeft != null && slider.indexOf('js_activeItemSlider') != -1) {
        pusher = '<div class="pusher"></div>';
      }

      var birthdayDiv = '';

      if ($.inArray(birthdayCategory, item.category) != -1) {
        birthdayDiv = '<div class="event_active_hint"></div>';
      }

      $lastSlide.append('<div class="item_img r_' + item.rarity + '" style="background-image: url(/cdn/img/item-images/' + imageName + ');">' + '<div class="item_img_box">' + birthdayDiv + '<div class="activation ' + activationClass + isActiveClass + '"></div>' + '<a href="javascript:void(0);" tabindex="1" title="' + itemTitle + '" class="detail_button ' + titleClass + ' ' + doSlideIn + '" ref="' + item.ref + '">' + saleBadge + '<span class="ecke"><span class="level ' + amountClass + '">' + amount + '</span></span></a></div>' + remainingTime + pusher + '</div>');
    }

    $('#' + slider + 'Box').prepend($newSlider); //Fill up empty Item Slots:

    if (i % inventoryObj.itemsPerSlide != 0) {
      for (var j = i % inventoryObj.itemsPerSlide; j < inventoryObj.itemsPerSlide; j++) {
        $('#' + slider + ' li:last').append('<div class="item_img"><div class="empty border5px"></div></div>');
      }
    } //Fill empty Items End


    return mySlider = $('#' + slider).anythingSlider({
      startStopped: true,
      // If autoPlay is on, this can force it to start stopped
      buildStartStop: false,
      expand: true,
      resizeContents: false,
      theme: 'default',
      infiniteSlides: false,
      autoPlay: false,
      easing: 'swing',
      resizeContents: true,
      stopAtEnd: true,
      playRtl: isRTLEnabled,
      hashTags: true,
      buildNavigation: buildNavigation,
      // Callback when the plugin finished initializing (for IPad Swipe Event)
      onInitialized: function (e, slider) {
        if (isMobile) {
          var time = 1000,
            // allow movement if < 1000 ms (1 sec)
            range = 50,
            // swipe movement of 50 pixels triggers the slider
            x = 0,
            t = 0,
            touch = ("ontouchend" in document),
            st = touch ? 'touchstart' : 'mousedown',
            mv = touch ? 'touchmove' : 'mousemove',
            en = touch ? 'touchend' : 'mouseup';
          slider.$window.bind(st, function (e) {
            // prevent image drag (Firefox)
            //e.preventDefault();
            t = new Date().getTime();
            x = e.originalEvent.touches ? e.originalEvent.touches[0].pageX : e.pageX;
          }).bind(en, function (e) {
            t = 0;
            x = 0;
          }).bind(mv, function (e) {
            //                            e.preventDefault();
            var newx = e.originalEvent.touches ? e.originalEvent.touches[0].pageX : e.pageX,
              r = x === 0 ? 0 : Math.abs(newx - x),
              // allow if movement < 1 sec
              ct = new Date().getTime();

            if (t !== 0 && ct - t < time && r > range) {
              if (newx < x) {
                slider.goForward();
              }

              if (newx > x) {
                slider.goBack();
              }

              t = 0;
              x = 0;
            }
          });
        }
      }
    });
  },
  // End initalizeSlider
  initShop: function () {
    var thisObj = this;
    $(window).unbind('.shop');
    $(document).undelegate('.slideIn', 'click.shop').delegate('.slideIn', 'click.shop', function () {
      if (thisObj.currentItem == $(this).attr('ref')) {
        thisObj.currentItem = null;
        $.bbq.pushState({
          'item': ''
        });
      } else {
        thisObj.currentItem = $(this).attr('ref');
        $.bbq.pushState({
          'item': $(this).attr('ref')
        });
      }
    }); //Buttons Start:

    $('button.to_shop').bind('click.shop', function () {
      $.bbq.pushState({
        'page': 'shop'
      });
    });
    $('button.to_inventory').bind('click.shop', function () {
      $.bbq.pushState({
        'page': 'inventory'
      });
    });
    $('button.buyResourcesLink').bind('click', function () {
      reload_page($(this).data('link'));
    });
    $('.to_shop, .to_inventory').hover(function () {
      $(this).addClass('hover');
    }, function () {
      $(this).removeClass('hover');
    }); // End Buttons
    // Rebuild the Slider if another Category is selected:

    $('.categoryFilter li a').bind('click.shop', function () {
      $.bbq.pushState({
        'category': $(this).attr('rel')
      });
    });
    $(window).unbind('hashchange.shop').bind('hashchange.shop', function (e) {
      thisObj.onHashChange($.deparam.fragment(e.fragment));
    });
    thisObj.onHashChange($.deparam.fragment());
    inventoryObj.refreshResources();
  },
  onHashChange: function (url) {
    if (typeof url['page'] == 'undefined') {
      var pushArray = {
        page: "shop",
        category: $(".categoryFilter a:first").attr('rel')
      };

      if (typeof url['item'] != 'undefined' && url['item'] != '') {
        var item = inventoryObj.items_shop[url['item']];

        if (item.category.length > 0) {
          pushArray.category = item.category[item.category.length - 1];
        }
      }

      $.bbq.pushState(pushArray);
      return;
    }

    var changePage = this.currentPage != url['page'];

    if (changePage) {
      if (url['page'] == 'inventory') {
        this.openInventory();
        $(".planetlink, .moonlink").fragment({
          "page": url["inventory"]
        });
      } else {
        this.openShop();
        $(".planetlink, .moonlink").fragment({
          "page": url["shop"]
        });
      }

      this.updateCategoryAmount();
    }

    if (typeof url["category"] == 'undefined') {
      $.bbq.pushState({
        "category": $(".categoryFilter a:first").attr('rel')
      });
      return;
    } else {
      if (url["category"] != this.currentCategory || changePage) {
        this.changeCategory(url["category"]);
      }
    }

    if (typeof url["item"] == 'undefined' || url['item'] == '' && this.currentItem != null) {
      $('#itemDetails a.close_details').click();
      $(".planetlink, .moonlink").fragment({
        "item": ""
      });
    } else if (this.currentItem != url['item']) {
      var $itemAnchor = $(".slideIn[ref='" + url["item"] + "']");

      if ($itemAnchor.length) {
        $itemAnchor.click();
      } else {
        // item could not be found in shop
        gfSlider.slideIn(getElementByIdWithCache("detail"), url["item"]);
      }

      $(".planetlink, .moonlink").fragment({
        "item": url["item"]
      });
    }
  },
  initShopDetails: function () {
    var thisObj = this;
    var referrerPage = $.deparam.querystring().page;
    $(document).undelegate('#itemDetails .close_details', 'click').delegate('#itemDetails .close_details', 'click', function () {
      gfSlider.hide(getElementByIdWithCache("itemDetails"));
    }).undelegate('#itemDetails a.item.build-it', 'click').delegate('#itemDetails a.item.build-it', 'click', function () {
      $.ajax({
        url: $(this).attr('rel'),
        data: {
          _token: token
        },
        type: "POST",
        dataType: "json",
        error: function () {
          fadeBox(translation['buyError'], true);
        },
        success: function (data) {
          token = data.newAjaxToken;

          if (data.error || data.status === "failure") {
            if (data.message) {
              fadeBox(data.message, true);
            } else {
              fadeBox(data.errors[0].message, true);
            }

            $('#itemDetails a.item').removeClass('build-it').addClass('build-it_disabled');
          } else {
            fadeBox(data.message, false);
            inventoryObj.refreshResources();
            inventoryObj.refreshItemData(data.item);
          }
        }
      });
      return false;
    }).undelegate('#itemDetails a.item.build-it_disabled.dm', 'click').delegate('#itemDetails a.item.build-it_disabled.dm', 'click', function () {
      errorBoxDecision(LocalizationStrings.error, loca.buyDMDecision, LocalizationStrings.yes, LocalizationStrings.no, function () {
        if ($("a.dm_button").length > 0) {
          $("a.dm_button").click();
        } else {
          window.location.href = $("#darkmatter_box a").attr("href");
        }
      });
    }).undelegate('#itemDetails a.activateItem.build-it', 'click').delegate('#itemDetails a.activateItem.build-it', 'click', function () {
      var $thisObj = $(this);

      function upgradeItemAjax() {
        $.ajax({
          url: $thisObj.attr('rel'),
          data: {
            _token: token,
            referrerPage: referrerPage
          },
          type: "POST",
          dataType: "json",
          error: function () {
            fadeBox(translation['buyError'], true);
            $('#itemDetails a.activateItem').removeClass('build-it').addClass('build-it_disabled');
          },
          success: function (data) {
            token = data.newAjaxToken;

            if (data.error || data.status === "failure") {
              if (data.message) {
                fadeBox(data.message, true);
              } else {
                fadeBox(data.errors[0].message, true);
              }

              $('#itemDetails a.activateItem').removeClass('build-it').addClass('build-it_disabled');
            } else {
              fadeBox(data.message, false);

              if (data.reload) {
                location.reload();
                return;
              }

              inventoryObj.refreshResources();
              inventoryObj.refreshItemData(data.item);
            }
          }
        });
      }

      if ($thisObj.hasClass('isUpgrade')) {
        errorBoxDecision(LocalizationStrings.activateItem.upgradeItemQuestionHeader, LocalizationStrings.activateItem.upgradeItemQuestion, LocalizationStrings.yes, LocalizationStrings.no, upgradeItemAjax);
      } else if ($thisObj.hasClass('isCharacterClassItem')) {
        var name = $thisObj.data('itemName');
        errorBoxDecision(LocalizationStrings.notice, LocalizationStrings.characterClassItem.activateItemQuestion.replace('#characterClassName#', name), LocalizationStrings.yes, LocalizationStrings.no, upgradeItemAjax);
      } else if ($thisObj.hasClass('isAllianceClassItem')) {
        thisObj.fetchDataAboutCurrentAllianceClass($thisObj.data('itemName'), upgradeItemAjax, 'activateItemQuestion', null);
      } else {
        upgradeItemAjax();
      }

      return false;
    }).undelegate('#itemDetails a.buyAndActivate.build-it', 'click').delegate('#itemDetails a.buyAndActivate.build-it', 'click', function () {
      var $thisObj = $(this);

      function upgradeItemAjax() {
        $.ajax({
          url: $thisObj.attr('rel'),
          data: {
            _token: token,
            referrerPage: referrerPage
          },
          type: "POST",
          dataType: "json",
          error: function () {
            fadeBox(translation['buyError'], true);
            $('#itemDetails a.activateItem').removeClass('build-it').addClass('build-it_disabled');
          },
          success: function (data) {
            token = data.newAjaxToken;

            if (data.error || data.status === "failure") {
              if (data.message) {
                fadeBox(data.message, true);
              } else {
                fadeBox(data.errors[0].message, true);
              }

              $('#itemDetails a.activateItem').removeClass('build-it').addClass('build-it_disabled');
            } else {
              if (data.reload) {
                location.reload();
                return;
              }

              fadeBox(data.message, false);
              inventoryObj.refreshResources();
              inventoryObj.refreshItemData(data.item);
            }
          }
        });
      }

      if ($thisObj.hasClass('isUpgrade')) {
        errorBoxDecision(LocalizationStrings.activateItem.upgradeItemQuestionHeader, LocalizationStrings.activateItem.upgradeItemQuestion, LocalizationStrings.yes, LocalizationStrings.no, upgradeItemAjax);
      } else if ($thisObj.hasClass('isCharacterClassItem')) {
        var name = $thisObj.data('itemName');
        var price = $thisObj.data('itemPrice');
        errorBoxDecision(LocalizationStrings.notice, LocalizationStrings.characterClassItem.buyAndActivateItemQuestion.replace('#characterClassName#', name).replace('#darkmatter#', tsdpkt(price)), LocalizationStrings.yes, LocalizationStrings.no, upgradeItemAjax);
      } else if ($thisObj.hasClass('isAllianceClassItem')) {
        thisObj.fetchDataAboutCurrentAllianceClass($thisObj.data('itemName'), upgradeItemAjax, 'buyAndActivateItemQuestion', $thisObj.data('itemPrice'));
      } else {
        upgradeItemAjax();
      }

      return false;
    }).undelegate('#itemDetails a.buyAndActivate.build-it_disabled.showGetMoreDmPopup', 'click').delegate('#itemDetails a.buyAndActivate.build-it_disabled.showGetMoreDmPopup', 'click', function () {
      errorBoxDecision(LocalizationStrings.error, loca.buyDMDecision, LocalizationStrings.yes, LocalizationStrings.no, function () {
        window.location.href = $("#darkmatter_box a").attr("href");
      });
    });
  },
  refreshResources: function () {
    getAjaxResourcebox(function (resources) {
      $(".to_dark_matter .level").text(gfNumberGetHumanReadable(resources.darkmatter.amount, isMobile));
    });
  },
  refreshItemData: function (itemData) {
    var uuid = itemData.ref;
    changeTooltip($(".detail_button[ref='" + uuid + "']"), itemData.title);
    $(".detail_button[ref='" + uuid + "'] span.amount, " + "#itemDetails[data-uuid='" + uuid + "'] span.amount").html(tsdpkt(itemData.amount));

    if (typeof inventoryObj.items_inventory != "undefined") {
      if (inventoryObj.items_inventory.length == 0) {
        inventoryObj.items_inventory = {};
      } else if (itemData.amount <= 0) {
        delete inventoryObj.items_inventory[uuid];
      } else {
        inventoryObj.items_inventory[uuid] = itemData;
      }
    }

    if (typeof inventoryObj.items_shop != "undefined") {
      if (inventoryObj.items_shop.length == 0) {
        inventoryObj.items_shop = {};
      }

      inventoryObj.items_shop[uuid] = itemData;
    }

    changeTooltip($('#itemDetails[data-uuid="' + uuid + '"] a.activateItem, #itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate'), itemData.activationTitle);

    if (itemData.hasEnoughCurrency) {
      $('#itemDetails[data-uuid="' + uuid + '"] a.item').addClass('build-it').removeClass('build-it_disabled');
    } else {
      $('#itemDetails[data-uuid="' + uuid + '"] a.item').removeClass('build-it').addClass('build-it_disabled');
    }

    if (itemData.amount > 0) {
      $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem').show();
      $('#itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate').hide();

      if (itemData.canBeActivated) {
        $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem').removeClass('build-it_disabled').addClass('build-it');
      } else {
        $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem').addClass('build-it_disabled').removeClass('build-it');
      }
    } else {
      $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem').hide();
      $('#itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate').show();

      if (itemData.canBeBoughtAndActivated && itemData.hasEnoughCurrency) {
        $('#itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate').removeClass('build-it_disabled').addClass('build-it');
      } else {
        $('#itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate').addClass('build-it_disabled').removeClass('build-it');
      }
    }

    if (isMobile) {
      var infoText = "";

      if ($('#itemDetails[data-uuid="' + uuid + '"] a.activateItem:visible,' + '#itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate:visible').hasClass('build-it_disabled')) {
        infoText += itemData.activationTitle;
      }

      if (itemData.buyTitle.length && itemData.buyTitle != itemData.activationTitle) {
        infoText += itemData.buyTitle;
      }

      $('#itemDetails[data-uuid="' + uuid + '"] .info_txt').text(infoText);
    }

    if (itemData.timeLeft > 0 && itemData.extendable) {
      $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem span').html(loca.extend);
      $('#itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate span').html(loca.buyAndExtend);
    } else {
      $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem span').html(loca.activate);
      $('#itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate span').html(loca.buyAndActivate);
    }

    if (itemData.isAnUpgrade) {
      $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem, #itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate').addClass('isUpgrade');
    } else {
      $('#itemDetails[data-uuid="' + uuid + '"] a.activateItem, #itemDetails[data-uuid="' + uuid + '"] a.buyAndActivate').removeClass('isUpgrade');
    }

    if (this.inShop === true) {
      this.changeCategory($(".categoryFilter a.active").attr('rel'));
    }

    this.updateCategoryAmount();
  },
  boughtItemHint: function () {
    $('.to_inventory .bought_item_notice').show().fadeOut(1000);
  },
  openShop: function () {
    this.currentPage = 'shop';
    $('#js_inventorySliderBox').hide();
    $('#js_shopSliderBox').show();
    $('.to_inventory').removeClass('active');
    $('.to_shop').addClass('active');
    $('#buttonz h2').text(loca.LOCA_PREMIUM_SHOP);

    if (isMobile) {
      $('.js_shopCurrentPage').html(loca.shopText);
    }
  },
  openInventory: function () {
    this.currentPage = 'inventory';
    $('#js_shopSliderBox').hide();
    $('#js_inventorySliderBox').show();
    $('.to_shop').removeClass('active');
    $('.to_inventory').addClass('active');
    $('#buttonz h2').text(loca.LOCA_PREMIUM_INVENTORY);

    if (isMobile) {
      $('.js_shopCurrentPage').html(loca.inventoryText);
    }
  },
  changeCategory: function (category) {
    inventoryObj.currentCategory = category;
    $(".planetlink, .moonlink").fragment({
      "category": category
    });
    $('.categoryFilter li, .categoryFilter li a').removeClass('active');
    $('.categoryFilter li a[rel="' + category + '"]').addClass('active').parent().addClass('active'); // remove all items from active slider:

    $('.anythingSlider').remove();

    var changeItems = function (items, slider) {
      // select the items to rebuild the slider with:
      var newItems2 = [];
      var newItems = [];
      var highestIndex = 0;
      $.each(items, function (index) {
        if (this.category != null) {
          var joinedArray = '$' + this.category.join('$') + '$';

          if (joinedArray.toLowerCase().indexOf('$' + category + '$') != -1) {
            newItems2[inventoryObj.item_orders[category][this.ref]] = this;

            if (inventoryObj.item_orders[category][this.ref] > highestIndex) {
              highestIndex = inventoryObj.item_orders[category][this.ref];
            }
          }
        }
      });

      for (var i = 0; i <= highestIndex; ++i) {
        // in anderes Array umschaufeln fuer IE8 noetig.
        // dieser merkt sich zwar die Indizes, mit denen die Items eingefuegt wurden
        // wird aber mit for(x in y) darueber iteriert, sind diese in der Einfuege-Reihenfolge.
        if (newItems2[i]) {
          newItems[i] = newItems2[i];
        }
      }

      inventoryObj.initalizeSlider(newItems, slider, 340, 340, null, null, null, false);
    };

    if (inventoryObj.currentPage == 'shop') {
      changeItems(inventoryObj.items_shop, 'js_shopSlider');
    } else if (inventoryObj.currentPage == 'inventory') {
      changeItems(inventoryObj.items_inventory, 'js_inventorySlider');
    }
  },
  updateCategoryAmount: function () {
    var items;

    if (inventoryObj.currentPage == 'shop') {
      items = inventoryObj.items_shop;
    } else if (inventoryObj.currentPage == 'inventory') {
      items = inventoryObj.items_inventory;
    } else {
      return;
    }

    var filter = $('.categoryFilter');
    filter.find('.amount').text(0);
    $.each(items, function (index) {
      if (this.category != null) {
        for (var categoryIndex in this.category) {
          var uuid = this.category[categoryIndex];
          var amountSpan = filter.find('a[rel="' + uuid + '"] .amount');
          var amount;

          if (inventoryObj.currentPage == 'shop') {
            amount = 1;
          } else if (inventoryObj.currentPage == 'inventory') {
            amount = this.amount;
          }

          amountSpan.text(tsdpkt(getValue(amountSpan.text()) + amount));
        }
      }
    });
    $.each(filter.find('li'), function (index) {
      var pageFirstUpper = inventoryObj.currentPage.slice(0, 1).toUpperCase() + inventoryObj.currentPage.slice(1);

      if ($(this).hasClass('in' + pageFirstUpper)) {
        $(this).show();
      } else {
        $(this).hide();

        if (!filter.find('li:visible .active').length) {
          filter.find('li:visible:first a').click();
        }
      }
    });
  },
  fetchDataAboutCurrentAllianceClass: function (newClassName, upgradeItemAjax, questionType, price) {
    if (!this.activatingItem) {
      this.activatingItem = true;
      let that = this;
      $.ajax({
        url: inventoryObj.ingameUrl,
        type: "GET",
        data: {
          component: 'allianceclassselection',
          action: 'fetchDataAboutCurrentAllianceClass',
          ajax: 1,
          asJson: 1
        },
        dataType: "json",
        error: function (error) {
          that.promptUserForAllianceClassChange(newClassName, upgradeItemAjax, questionType, price);
        },
        success: function (data) {
          that.promptUserForAllianceClassChange(newClassName, upgradeItemAjax, questionType, price, data);
        }
      });
    }
  },
  promptUserForAllianceClassChange: function (newClassName, upgradeItemAjax, questionType, price, response) {
    this.activatingItem = false;

    if (response.userDoesNotHaveAlliance) {
      return 0;
    }

    let localizationString = LocalizationStrings.allianceClassItem[questionType];
    localizationString = localizationString.replace('#allianceClassName#', newClassName);

    if (questionType === 'buyAndActivateItemQuestion') {
      localizationString = localizationString.replace('#darkmatter#', tsdpkt(price));
    }

    if (response && response.currentAllianceClass && response.dateOfLastAllianceClassChange) {
      localizationString += LocalizationStrings.allianceClassItem.appendCurrentClassQuestion;
      localizationString = localizationString.replace('#currentAllianceClassName#', response.currentAllianceClass);
      localizationString = localizationString.replace('#lastAllianceClassChange#', response.dateOfLastAllianceClassChange);
    }

    errorBoxDecision(LocalizationStrings.notice, localizationString, LocalizationStrings.yes, LocalizationStrings.no, upgradeItemAjax);
  }
}; // var shopObj = {} end
function GFSlider(obj) {
  var thisObj = this; // gekapseltes JavaScript-Objekt
  //thisObj.sliderObj = obj; // betroffenes HTML Obj
  //config (allgemein)

  thisObj.duration = 500; // in ms - gesamtdauer des slidevorgangs

  thisObj.zIndex = 10;
  thisObj.intervalTime = 30; // in ms - framerate des slidens
  // initialisierung

  thisObj.lastTid = 0; //thisObj.sliderObj.style.zIndex = thisObj.lastZIndex;

  thisObj.inAction = false;
  thisObj.isOpen = false;
  thisObj.lastObj = false;
  thisObj.currHeight = obj.offsetHeight;
  thisObj.opacity = 1; // extra funktionalitaet

  thisObj.header = document.getElementById('header_text');
  thisObj.ressButton = document.getElementById('resources_button');
  thisObj.areaMap = document.getElementById('transImg');

  this.slideIn = function (obj, thisTid, reload) {
    if (!thisObj.inAction) {
      thisObj.slideInObj = obj;

      if (thisObj.lastTid != thisTid || reload) {
        //thisObj.header.style.position='absolute';
        //thisObj.header.style.display='none';
        obj.opacity = 1;
        thisObj.lastTid = thisTid;
        $("#detail").html('<div id="techDetailLoading"></div>');

        if (!thisObj.isOpen) {
          if (thisObj.ressButton) thisObj.ressButton.style.display = 'none';
          obj.style.height = '1px';
          obj.style.display = 'block';
          obj.style.overflow = 'hidden';
          thisObj.inAction = true;
          thisObj.startTime = new Date().getTime();
          thisObj.slideInStep();
          thisObj.isOpen = true;
        } else {
          loadDetails(thisObj.lastTid);
        }
      } else {
        thisObj.header.style.display = 'block';
        thisObj.opacity = 0;
        thisObj.lastTid = 0;
        thisObj.inAction = true;
        thisObj.isOpen = false;
        thisObj.startTime = new Date().getTime();
        thisObj.slideOutObj = thisObj.slideInObj;
        thisObj.slideOutStep();
      }
    }
  };

  this.slideInStep = function () {
    obj = thisObj.slideInObj;
    var time = new Date().getTime();
    var height = parseInt(thisObj.currHeight * ((time - thisObj.startTime) / thisObj.duration));

    if (height < thisObj.currHeight) {
      obj.style.height = height + 'px';
      obj.style.marginTop = thisObj.currHeight - 1 - height + 'px';
      window.setTimeout(thisObj.slideInStep, thisObj.intervalTime);
      thisObj.opacity = Math.max(thisObj.opacity - 0.1, 0);
      thisObj.header.style.opacity = thisObj.opacity; //header.style.filter='alpha(opacity='+(this.opacity*100)+')';

      thisObj.header.style.filter = 'Alpha(opacity=' + 0.5 * 100 + ')';
    } else {
      // Ajax Call
      obj.style.height = thisObj.currHeight + 'px';
      obj.style.marginTop = '0px';
      thisObj.inAction = false;
      thisObj.header.style.display = 'none';
      loadDetails(thisObj.lastTid);

      if (thisObj.lastObj && obj != thisObj.lastObj) {
        thisObj.hideLast();
      }

      thisObj.lastObj = obj;
    }
  };

  this.slideOutStep = function () {
    obj = thisObj.slideInObj;
    var time = new Date().getTime();
    height = parseInt(thisObj.currHeight * ((time - thisObj.startTime) / thisObj.duration));

    if (height < thisObj.currHeight) {
      obj.style.height = thisObj.currHeight - 1 - height + 'px';
      obj.style.marginTop = height + 'px';
      window.setTimeout(thisObj.slideOutStep, thisObj.intervalTime);
      thisObj.opacity = Math.max(thisObj.opacity + 0.1, 0);
      thisObj.header.style.opacity = thisObj.opacity;
    } else {
      obj.style.height = thisObj.currHeight + 'px';
      obj.style.marginTop = '0px';
      thisObj.opacity = 1;
      thisObj.header.style.opacity = thisObj.opacity;

      if (thisObj.ressButton) {
        thisObj.ressButton.style.display = 'block';
      }

      obj.style.display = 'none';
      thisObj.inAction = false;
      thisObj.hideLast();
    }
  };

  this.hideLast = function () {
    if (thisObj.lastObj) {
      $(".slideIn").removeClass("active");
      thisObj.lastObj.style.display = 'none';
      thisObj.inAction = false;
    }

    $(document).trigger("ajaxHideElement", thisObj.lastTid);
  };

  this.hide = function (obj) {
    $(".slideIn").removeClass("active");
    thisObj.slideOutObj = obj;
    thisObj.opacity = 1;
    thisObj.header.style.opacity = thisObj.opacity;
    thisObj.header.style.display = 'block';

    if (thisObj.ressButton) {
      thisObj.ressButton.style.display = 'block';
    }

    if (thisObj.areaMap) {
      thisObj.areaMap.style.display = 'block';
    }

    thisObj.slideOutObj.style.display = 'none';
    thisObj.inAction = false;
    thisObj.lastTid = 0;
    thisObj.isOpen = false;
  };
}
function supplyFleet(data) {
  var data = $.parseJSON(data);

  if (data.status) {
    getAjaxResourcebox();
    /*$("#holdingTime-" + data.id).remove();
     var $holdingTime = $('<span class="countdown holdingTime" id="holdingTime-' + data.id + '"></span>')
        .show()
        .appendTo($('#holdingTimeCell'));
    */

    supplyTimes[data.id] = data.time;
    new simpleCountdown($("#holdingTime-" + data.id), data.time);
  }

  errorBoxAsArray(data["errorbox"]);
}

function updateSupplyDetails(ships, costs, index) {
  $("#shipCount").html(gfNumberGetHumanReadable(ships));
  $("#deutCosts").html(gfNumberGetHumanReadable(costs));
  $("span.countdown").hide();
  $("#holdingTime-" + index).show();
}

function initAllianceDepot() {
  $(".overlayDiv #allydepotlayer select").ogameDropDown();
  $(".holdingTime:first-child").show();

  for (var id in supplyTimes) {
    new simpleCountdown($("#holdingTime-" + id), supplyTimes[id]);
  }

  $("#supplyTimeInput").focus(function () {
    clearInput(this);
  }).keyup(function () {
    var deuterium = getValue($('#resources_deuterium').text());
    var costs = getValue($("#deutCosts").text());
    checkIntInput(this, 1, Math.floor(deuterium / costs));
  });
}
/*
 *
 *  Push Notifications codelab
 *  Copyright 2015 Google Inc. All rights reserved.
 *
 *  Licensed under the Apache License, Version 2.0 (the "License");
 *  you may not use this file except in compliance with the License.
 *  You may obtain a copy of the License at
 *
 *      https://www.apache.org/licenses/LICENSE-2.0
 *
 *  Unless required by applicable law or agreed to in writing, software
 *  distributed under the License is distributed on an "AS IS" BASIS,
 *  WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 *  See the License for the specific language governing permissions and
 *  limitations under the License
 *
 */

/* eslint-env browser, es6 */
'use strict';

var pushButton = null;
var applicationServerPublicKey = 'BA_ADqzYuy45TlLLbSQcBmOwbjYYaU1snQM8UtO6ZLgUon7HAOELOS_Wnwyv4kAIARi2jrLmXxtDTnx7htApqyc';
var isSubscribed = false;
var swRegistration = null;

function urlB64ToUint8Array(base64String) {
  var padding = '='.repeat((4 - base64String.length % 4) % 4);
  var base64 = (base64String + padding).replace(/\-/g, '+').replace(/_/g, '/');
  var rawData = window.atob(base64);
  var outputArray = new Uint8Array(rawData.length);

  for (var i = 0; i < rawData.length; ++i) {
    outputArray[i] = rawData.charCodeAt(i);
  }

  return outputArray;
}

function initializeUI() {
  pushButton.addEventListener('click', function () {
    pushButton.disabled = true;

    if (isSubscribed) {
      unsubscribeUser();
    } else {
      subscribeUser();
    }
  }); // Set the initial subscription value

  swRegistration.pushManager.getSubscription().then(function (subscription) {
    isSubscribed = !(subscription === null);
    updateSubscriptionOnServer(subscription); // if (isSubscribed) {
    //     console.log('User IS subscribed.');
    // } else {
    //     console.log('User is NOT subscribed.');
    // }

    updateBtn();
  });
}

function updateBtn() {
  if (Notification.permission === 'denied') {
    pushButton.textContent = 'Push Messaging Blocked.';
    pushButton.disabled = true;
    updateSubscriptionOnServer(null);
    return;
  }

  if (isSubscribed) {
    pushButton.textContent = 'Disable Push Messaging';
    pushButton.checked = true;
  } else {
    pushButton.textContent = 'Enable Push Messaging';
    pushButton.checked = false;
  }

  pushButton.disabled = false;
}

function subscribeUser() {
  var applicationServerKey = urlB64ToUint8Array(applicationServerPublicKey);
  swRegistration.pushManager.subscribe({
    userVisibleOnly: true,
    applicationServerKey: applicationServerKey
  }).then(function (subscription) {
    // console.log('User is subscribed.');
    updateSubscriptionOnServer(subscription);
    isSubscribed = true;
    updateBtn();
  })['catch'](function (err) {
    // console.log('Failed to subscribe the user: ', err);
    updateBtn();
  });
}

function unsubscribeUser() {
  swRegistration.pushManager.getSubscription().then(function (subscription) {
    if (subscription) {
      return subscription.unsubscribe();
    }
  })['catch'](function (error) {// console.log('Error unsubscribing', error);
  }).then(function () {
    updateSubscriptionOnServer(null); // console.log('User is unsubscribed.');

    isSubscribed = false;
    updateBtn();
  });
}

function updateSubscriptionOnServer(subscription) {
  if (subscription) {
    $.post("?page=ajax&component=subscription&action=subscribe", {
      subscription: JSON.stringify(subscription)
    });
  }
}

function initSubscriptionSystem() {
  pushButton = document.querySelector('.onoffswitch-checkbox');
  console.log(pushButton);

  if ('serviceWorker' in navigator && 'PushManager' in window) {
    // console.log('Service Worker and Push is supported');
    pushButton.setAttribute('disabled', 'disabled');
    pushButton.classList.add('disabled');
    console.log(pushButton);
    navigator.serviceWorker.register('sw.js').then(function (swReg) {
      // console.log('Service Worker is registered', swReg);
      swRegistration = swReg;
      initializeUI();
    })['catch'](function (error) {// console.error('Service Worker Error', error);
    });
  } else {
    // console.warn('Push messaging is not supported');
    pushButton.textContent = 'Push Not Supported';
  }
}
/*
 * author: Stefanie Knoth
 * description: scripts that are only needed for tablet here
 * date: 04:07:2012
 */
function tabletInitOverviewAdvice() {
  if (!isMobile) {
    return false;
  }

  var $adviceWrapper = $('.adviceWrapper');
  var $exodus = $adviceWrapper.find('#exodus-indicator, #exodus-timer');
  var $exodusProcessed = $adviceWrapper.find('#exodus-indicator-processed');
  $adviceWrapper.prev().before($exodus);
  $adviceWrapper.prev().before($exodusProcessed);
  $('#planetdata').after($adviceWrapper);
}

function tabletInitGalaxyDetails() {
  if (!isMobile) {
    return false;
  }

  var clickEls = ['js_planet', 'js_moon', 'js_debris', 'js_playerName', 'js_allyTag']; //    $('.js_detailRow').hide();

  $('.js_detailRow').css('display', 'none'); // $('.planetname, .planetname1').each(function() {
  //     $newNode = $('<div class="' + $(this).attr('class') + '"/>');
  //     $(this).prev().append($newNode);
  //     $newNode.html($(this).html());
  //     $(this).remove();
  // });

  $('.js_detailRow').each(function (i) {
    i = $(this).attr('rel');

    for (var j = 0; j < clickEls.length; j++) {
      var currEl = $('.' + clickEls[j] + i);

      if (currEl === undefined || currEl.length == 0) {
        if (i == 16) continue;
        if (i == 17) continue;
        return;
      }

      if (currEl.attr('class').indexOf('js_no_action') >= 0) {
        continue;
      }

      currEl.unbind();
      currEl.bind('click.planet', function (e) {
        if ($(this).hasClass('active')) {
          $('.row *.active').removeClass('active'); //                    $('.js_detailRow').hide();

          $('.js_detailRow').css('display', 'none');
        } else {
          $('.row *.active').removeClass('active');
          if ($('.bdaySlotBox')) $('.bdaySlotBox .name').removeClass('active'); //                    $('.js_detailRow').hide();

          $('.js_detailRow').css('display', 'none'); //Show Detailbox for clicked Element

          if ($(this).html().trim()) {
            $(this).addClass('active');

            if ($(this).attr('class').indexOf('js_planet') >= 0) {
              //                            $('.js_detailRowPlanet'+ i).toggle().find('.active_row_details_content');
              elem = '.js_detailRowPlanet' + i;
            } else if ($(this).attr('class').indexOf('js_moon') >= 0) {
              //                            $('.js_detailRowMoon'+ i).toggle();
              elem = '.js_detailRowMoon' + i;
            } else if ($(this).attr('class').indexOf('js_debris') >= 0) {
              //                            $('.js_detailRowDebris'+ i).toggle();
              elem = '.js_detailRowDebris' + i;
            } else if ($(this).attr('class').indexOf('js_playerName') >= 0) {
              //                            $('.js_detailRowPlayer'+ i).toggle();
              elem = '.js_detailRowPlayer' + i;
            } else if ($(this).attr('class').indexOf('js_allyTag') >= 0) {
              //                            $('.js_detailRowAlliance'+ i).toggle();
              elem = '.js_detailRowAlliance' + i;
            }

            $(elem).css('display', 'table-row');
          }
        }
      });
    }
  });
  $("a.planetMoveIcons").bind('click', function (e) {
    e.stopPropagation();
  });
}

