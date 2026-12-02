function closeCombatSimResultOverlay() {
  if (!$(".overlayDiv.combatSimResultOverlay").length) {
    return;
  }

  $(".overlayDiv.combatSimResultOverlay").remove();
}
/* Rounds start */


function getRoundData(round, participant, side = "attacker") {
  let remainingTechs = {};
  let lostTechs = {};
  let roundData = {};

  if (typeof combatData === 'undefined') {
    return roundData;
  }

  let {
    combatRounds
  } = combatData;

  if (!combatRounds[round]) {
    return roundData;
  }

  let currentRound = combatRounds[round];

  if (participant !== 'all') {
    if (currentRound[`${side}Ships`] && currentRound[`${side}Ships`][participant]) {
      remainingTechs = currentRound[`${side}Ships`][participant];
    }

    if (currentRound[`${side}Losses`] && currentRound[`${side}Losses`][participant]) {
      lostTechs = currentRound[`${side}Losses`][participant];
    }
  } else {
    if (currentRound[`${side}ShipsTotal`]) {
      remainingTechs = currentRound[`${side}ShipsTotal`];
    }

    if (currentRound[`${side}LossesInThisRoundTotal`]) {
      lostTechs = currentRound[`${side}LossesInThisRoundTotal`];
    }
  }

  Object.keys(remainingTechs).map(techId => {
    if (!roundData[techId]) {
      roundData[techId] = {
        "remaining": 0,
        "lost": 0
      };
    }

    roundData[techId].remaining = remainingTechs[techId];
  });
  Object.keys(lostTechs).map(techId => {
    if (!roundData[techId]) {
      roundData[techId] = {
        "remaining": 0,
        "lost": 0
      };
    }

    roundData[techId].lost = lostTechs[techId];
  });
  return roundData;
}

function selectRound(round) {
  let attacker = 'all';

  if ($('#combatSimReport .attacker .participant_select').length) {
    attacker = $('#combatSimReport .attacker .participant_select').val();
  }

  displayRoundData(round, attacker, 'attacker');
  let defender = 'all';

  if ($('#combatSimReport .defender .participant_select').length) {
    defender = $('#combatSimReport .defender .participant_select').val();
  }

  displayRoundData(round, defender, 'defender');
  displayRoundStatistics(round);
  $('.selectRoundBtn').removeAttr('disabled');
  $(`.selectRoundBtn[data-round-number=${round}]`).prop('disabled', true);
}

function displayRoundData(round, participant, side = "attacker") {
  let roundData = getRoundData(round, participant, side); // let shownTechIds = Object.keys(roundData)

  $(`#combatSimRounds .combat_participant.${side} .military_ships > li`).hide().removeClass('even odd');
  $(`#combatSimRounds .combat_participant.${side} .civil_ships > li`).hide().removeClass('even odd');
  $(`#combatSimRounds .combat_participant.${side} .defence_techs > li`).hide().removeClass('even odd');
  Object.keys(roundData).map(techId => {
    let {
      remaining,
      lost
    } = roundData[techId];

    if (remaining || lost) {
      $(`#${side}CombatSimTechRow_${techId}`).show();
      $(`#${side}CombatSimTechRow_${techId} .detail_shipsleft`).text(remaining);
      $(`#${side}CombatSimTechRow_${techId} .detail_shipslost`).text(-lost);
    }
  });
  let participantNumber = 0;

  if (participant !== 'all') {
    participantNumber = participant;
  }

  $(`.${side}CharacterClass characterclass-icon`).removeAttr(characterClassArr.join(' ')).attr(findClassName(characterClassArr, combatData[side][participantNumber].characterClassId), true);
  $(`.${side}AllianceClass allianceclass-icon`).removeAttr(allianceClassArr.join(' ')).attr(findClassName(allianceClassArr, combatData[side][participantNumber].allianceClassId), true);
  let visibleIterator = 0;
  $(`#combatSimRounds .combat_participant.${side} .military_ships li`).each(function (index, obj) {
    if ($(obj).is(':visible')) {
      if (visibleIterator % 2 === 0) {
        $(obj).addClass('odd');
      } else {
        $(obj).addClass('even');
      }

      visibleIterator++;
    }
  });
  $(`#combatSimRounds .combat_participant.${side} .combatShipsTitle`).show();

  if (!visibleIterator) {
    $(`#combatSimRounds .combat_participant.${side} .combatShipsTitle`).hide();
  }

  visibleIterator = 0;
  $(`#combatSimRounds .combat_participant.${side} .civil_ships li`).each(function (index, obj) {
    if ($(obj).is(':visible')) {
      if (visibleIterator % 2 === 0) {
        $(obj).addClass('odd');
      } else {
        $(obj).addClass('even');
      }

      visibleIterator++;
    }
  });
  $(`#combatSimRounds .combat_participant.${side} .civilShipsTitle`).show();

  if (!visibleIterator) {
    $(`#combatSimRounds .combat_participant.${side} .civilShipsTitle`).hide();
  }

  visibleIterator = 0;
  $(`#combatSimRounds .combat_participant.${side} .defence_techs li`).each(function (index, obj) {
    if ($(obj).is(':visible')) {
      if (visibleIterator % 2 === 0) {
        $(obj).addClass('odd');
      } else {
        $(obj).addClass('even');
      }

      visibleIterator++;
    }
  });
  $(`#combatSimRounds .combat_participant.${side} .defenceTechsTitle`).show();

  if (!visibleIterator) {
    $(`#combatSimRounds .combat_participant.${side} .defenceTechsTitle`).hide();
  }
}

function getRoundStatistic(round) {
  let statistic = {
    absorbedDamageAttacker: 0,
    absorbedDamageDefender: 0,
    fullStrengthAttacker: 0,
    fullStrengthDefender: 0,
    hitsAttacker: 0,
    hitsDefender: 0
  };

  if (typeof combatData === 'undefined') {
    return statistic;
  }

  let {
    combatRounds
  } = combatData;

  if (!combatRounds[round]) {
    return statistic;
  }

  let currentRound = combatRounds[round];

  if (currentRound.statistic) {
    statistic = currentRound.statistic;
  }

  return statistic;
}

function displayRoundStatistics(round) {
  let statistic = getRoundStatistic(round);
  Object.keys(statistic).map(statisticKey => {
    $(`#${statisticKey}`).text(statistic[statisticKey]);
  });
}

function getCombatResearchPercentages(side, participant = 'all') {
  let combatResearchPercentages = {
    weaponPercentage: 0,
    shieldPercentage: 0,
    armorPercentage: 0
  };

  if (typeof combatData === 'undefined') {
    return combatResearchPercentages;
  }

  if (!combatData[side]) {
    return combatResearchPercentages;
  }

  if (participant === 'all') {
    combatData[side].map(participantData => {
      if (participantData.weaponPercentage) {
        combatResearchPercentages.weaponPercentage += participantData.weaponPercentage;
      }

      if (participantData.shieldPercentage) {
        combatResearchPercentages.shieldPercentage += participantData.shieldPercentage;
      }

      if (participantData.armorPercentage) {
        combatResearchPercentages.armorPercentage += participantData.armorPercentage;
      }
    });
    combatResearchPercentages.weaponPercentage /= combatData[side].length;
    combatResearchPercentages.shieldPercentage /= combatData[side].length;
    combatResearchPercentages.armorPercentage /= combatData[side].length;
  } else {
    if (combatData[side] && combatData[side][participant]) {
      let participantData = combatData[side][participant];

      if (participantData.weaponPercentage) {
        combatResearchPercentages.weaponPercentage = participantData.weaponPercentage;
      }

      if (participantData.shieldPercentage) {
        combatResearchPercentages.shieldPercentage = participantData.shieldPercentage;
      }

      if (participantData.armorPercentage) {
        combatResearchPercentages.armorPercentage = participantData.armorPercentage;
      }
    }
  }

  return combatResearchPercentages;
}

function displayCombatResearchPercentages(side, participant) {
  let combatResarchPercentages = getCombatResearchPercentages(side, participant);
  $(`#combatSimRounds .combat_participant.${side} .${side}Weapon span`).text(`${combatResarchPercentages.weaponPercentage}%`);
  $(`#combatSimRounds .combat_participant.${side} .${side}Shield span`).text(`${combatResarchPercentages.shieldPercentage}%`);
  $(`#combatSimRounds .combat_participant.${side} .${side}Cover span`).text(`${combatResarchPercentages.armorPercentage}%`);
}

function findClassName(classArr, id) {
  return classArr[id] ?? classArr[0];
}

function findClassId(classArr, name) {
  return Math.max(0, classArr.indexOf(name));
}
/* rounds end */
/**
 * convert seconds to time interval for display. Usage in formatTime
 * @param timestamp Time interval in seconds
 * @param maxDigits count of shown digits
 * @param showUnits flag to use localized units
 * @param delimiter used delimiter
 * @param zerofill flag to use two digit zerofill
 * @param approx prefix for time string
 * @returns {string}
 */
function formatTimeWrapper(timestamp, maxDigits, showUnits, delimiter, zerofill, approx) {
  let timeUnits = {
    week: 604800,
    day: 86400,
    hour: 3600,
    minute: 60,
    second: 1
  };
  let timeString = "";

  for (let k in timeUnits) {
    let nv = Math.floor(timestamp / timeUnits[k]);

    if (maxDigits > 0 && (nv > 0 || zerofill && timeString !== "")) {
      timestamp = timestamp - nv * timeUnits[k];

      if (timeString !== "") {
        timeString += delimiter;

        if (nv < 10 && nv > 0 && zerofill) {
          nv = "0" + nv;
        }

        if (nv === 0) {
          nv = "00";
        }
      }

      timeString += nv + (showUnits ? LocalizationStrings.timeunits['short'][k] : '');
      maxDigits--;
    }
  }

  if (timestamp > 0) {
    timeString = approx + timeString;
  }

  return timeString;
}
/**
 * counter finished reload page
 * @param url
 */


function reload_page(url) {
  if (timerHandler && !timerHandler.pageReloadAlreadyTriggered) {
    timerHandler.pageReloadAlreadyTriggered = true;
    openParentLocation(url);
  }
}

class SimpleCountdownTimer {
  constructor(targetName, leftoverTime, reloadPage, countdownDoneFunction) {
    // default config
    this.timestamp = 0;
    this.maxDigits = 2;
    this.delimiter = " ";
    this.approx = "";
    this.showunits = true;
    this.zerofill = false;
    this.startTime = new Date().getTime();
    this.startLeftoverTime = parseInt(leftoverTime);
    this.targetName = targetName;
    this.reloadPage = reloadPage;
    this.countdownDoneFunction = countdownDoneFunction;
    this.timer = timerHandler.appendCallback(this.updateCountdown.bind(this));
    this.updateCountdown();
  }

  get getTimer() {
    return this.timer;
  }

  get getCurrentTimestring() {
    return formatTimeWrapper(this.getLeftoverTime(), this.maxDigits, this.showunits, this.delimiter, this.zerofill, this.approx);
  }

  getLeftoverTime() {
    let currTime = new Date();
    return Math.round(this.startLeftoverTime + (currTime.getTime() - this.startTime) * -1 / 1000);
  }

  updateCountdown() {
    let timeLeftInSeconds = this.getLeftoverTime();

    if (timeLeftInSeconds > 0) {
      $(this.targetName).text(this.getCurrentTimestring);
    } else {
      $(this.targetName).text(LocalizationStrings.status.ready);

      if (typeof this.countdownDoneFunction == 'function') {
        this.countdownDoneFunction();
      }

      if (this.reloadPage != null) {
        reload_page(this.reloadPage);
      }

      timerHandler.removeCallback(this.timer);
    }
  }

}

class CountdownTimer {
  constructor(targetName, leftoverTime, reloadPage, countdownDoneFunction, primaryReloadViaWS, maxDigits = 2, countValue = -1) {
    // default config
    this.countValue = parseInt(countValue);
    this.timestamp = 0;
    this.maxDigits = parseInt(maxDigits); // with 2 seconds won't be show when time is > 1h

    this.delimiter = " ";
    this.approx = "";
    this.showunits = true;
    this.zerofill = false;
    this.startTime = new Date().getTime();
    this.startLeftoverTime = parseInt(leftoverTime);
    this.targetName = targetName;
    this.reloadPage = reloadPage;
    this.countdownDoneFunction = countdownDoneFunction;
    this.primaryReloadViaWS = primaryReloadViaWS;
    this.timer = timerHandler.appendCallback(this.updateCountdown.bind(this));
    this.updateCountdown();
  } // Getter


  get getCurrentTimestring() {
    return formatTimeWrapper(this.getLeftoverTime(), this.maxDigits, this.showunits, this.delimiter, this.zerofill, this.approx);
  } // Method


  getLeftoverTime() {
    let currTime = new Date();
    return Math.round(this.startLeftoverTime + (currTime.getTime() - this.startTime) * this.countValue / 1000);
  }

  updateCountdown() {
    let timeLeftInSeconds = this.getLeftoverTime();

    if (timeLeftInSeconds > 0) {
      $(`time.${this.targetName}`).text(this.getCurrentTimestring);
    } else {
      $(`time.${this.targetName}`).text(LocalizationStrings.status.ready);

      if (typeof this.countdownDoneFunction == 'function') {
        this.countdownDoneFunction();
      }

      if (this.reloadPage != null && !isOverlayOpen() && (!this.primaryReloadViaWS || this.primaryReloadViaWS === true && ogame.frontendActions.connected !== true)) {
        reload_page(this.reloadPage);
      }

      timerHandler.removeCallback(this.timer);
    }
  }

}

class CountdownTimerUnit {
  constructor(targetName, leftoverTime, shipCount, targetTechnologyId, timePerUnit, reloadPage, maxDigits = 2) {
    // default config
    this.timestamp = 0;
    this.maxDigits = parseInt(maxDigits); // with 2 seconds won't be show when time is > 1h

    this.delimiter = " ";
    this.approx = "";
    this.showunits = true;
    this.zerofill = false;
    this.startTime = new Date().getTime();
    this.startLeftoverTime = parseInt(leftoverTime);
    this.shipCount = shipCount;
    this.timePerUnit = timePerUnit;
    this.targetTechnologyId = targetTechnologyId;
    this.targetName = targetName;
    this.reloadPage = reloadPage;
    this.timer = timerHandler.appendCallback(this.updateCountdown.bind(this));
    this.updateCountdown();
  } // Getter


  get getCurrentTimestring() {
    return formatTimeWrapper(this.getLeftoverTime(), this.maxDigits, this.showunits, this.delimiter, this.zerofill, this.approx);
  } // Method


  getLeftoverTime() {
    let currTime = new Date();
    return Math.round(this.startLeftoverTime + (currTime.getTime() - this.startTime) * -1 / 1000);
  }

  updateCountdown() {
    let timeLeftInSeconds = this.getLeftoverTime();
    let currentShipCount = parseInt($(`li.technology[data-technology=${this.targetTechnologyId}] span.amount`).attr('data-value'));
    let factor = Math.max(0, timeLeftInSeconds) / this.timePerUnit;
    $(`time.${this.targetName}`).text(this.getCurrentTimestring);

    if (factor > 0) {
      $(`li.technology[data-technology=${this.targetTechnologyId}][data-status="active"] .cooldownBackground`).css('height', factor * 100 + "%");
    } else {
      // let targetAmount = $(`li.technology[data-technology=${this.targetTechnologyId}] span.targetamount`).data('value')
      if (this.shipCount > 0) {
        this.shipCount--; // targetAmount--

        currentShipCount++;
      }

      if (this.shipCount >= 0) {
        // $(`li.technology[data-technology=${this.targetTechnologyId}] span.targetamount`).attr('data-value', targetAmount).text(targetAmount)
        $(`.shipSumCount.${this.targetName}`).text(this.shipCount);
      }

      $(`li.technology[data-technology=${this.targetTechnologyId}] span.amount`).attr('data-value', currentShipCount);
      $(`li.technology[data-technology=${this.targetTechnologyId}] span.amount .stockAmount`).text(gfNumberGetHumanReadable(currentShipCount));

      if (this.shipCount > 0) {
        this.startTime = new Date().getTime();
        this.startLeftoverTime = this.timePerUnit; // new CountdownTimerUnit(this.targetName, this.leftoverTime, this.shipCount, this.targetTechnologyId, this.timePerUnit, this.reloadPage)

        $(`time.${this.targetName}`).text(LocalizationStrings.status.ready);
      } else {
        if (timeLeftInSeconds <= -1 && timeLeftInSeconds > -6) {
          if (this.reloadPage != null && !isOverlayOpen()) {
            reload_page(this.reloadPage);
          }

          timerHandler.removeCallback(this.timer);
        }

        $(`time.${this.targetName}`).text(LocalizationStrings.status.ready);
      }
    }
  }

}
/*
 *	allgemeiner Countdown
 */


function oldcountdown(leftoverTime, maxDigits, countValue) {
  if (maxDigits == null || maxDigits == "") {
    maxDigits = 2;
  }

  var thisObj = this;
  thisObj.countValue = parseInt(countValue) || -1; // config

  thisObj.timestamp = 0;
  thisObj.maxDigits = parseInt(maxDigits); // bei 2 werden keine Sekunden gezeigt, wenn der Zeitraum > 1 h ist

  thisObj.delimiter = " "; // Trennzeichen

  thisObj.approx = ""; // wird vor Zeitstring angefuegt

  thisObj.showunits = true; // Einheiten zeigen

  thisObj.zerofill = false; // nullen auffuellen

  var localTime = new Date();
  thisObj.startTime = localTime.getTime(); // Script-Startzeit

  thisObj.startLeftoverTime = parseInt(leftoverTime); // Sekunden Restzeit

  this.getCurrentTimestring = function () {
    return formatTimeWrapper(thisObj.getLeftoverTime(), thisObj.maxDigits, thisObj.showunits, thisObj.delimiter, thisObj.zerofill, thisObj.approx);
  };

  this.getLeftoverTime = function () {
    var currTime = new Date();
    return Math.round(thisObj.startLeftoverTime + (currTime.getTime() - thisObj.startTime) * thisObj.countValue / 1000);
  };
}
/*
* Countdown fuer die Eventliste
*/


function eventboxCountdown(htmlObj, leftoverTime, parentElement, checkEventsUrl, checkEventIds) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = htmlObj;

  this.updateCountdown = function () {
    thisObj.countdown.getCurrentTimestring();
    var timestamp = thisObj.countdown.getLeftoverTime();
    var timestring = thisObj.countdown.getCurrentTimestring();

    if (timestamp > 0) {
      $(thisObj.timeHtmlObj).html(timestring);
    } else {
      timerHandler.removeCallback(thisObj.timer);
      $(thisObj.timeHtmlObj).html(LocalizationStrings.status.ready); // checkEvents NICHT spammen:

      if (!timerHandler.checkEventsAlreadyQueued) {
        timerHandler.checkEventsAlreadyQueued = true;
        setTimeout(function () {
          $.post(checkEventsUrl, {
            ids: checkEventIds
          }, function (data) {
            var rowIDs = $.parseJSON(data);

            for (var index in rowIDs["rows"]) {
              $(parentElement).find("#eventRow-" + rowIDs["rows"][index]).remove();
              $(".union" + rowIDs["rows"][index]).remove();
            }

            $('.eventFleet').removeClass('odd');
            $('.partnerInfo').removeClass('part-even');
            $('.eventFleet:odd').addClass('odd');
            $('.partnerInfo:even').addClass('part-even');
            timerHandler.checkEventsAlreadyQueued = false;
          });
        }, 2500);
      } // else: wir sind noch innerhalb der 2,5 Sekunden vom letzten Aufruf (durch anderes Event)

    }
  };

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdown = new oldcountdown(leftoverTime, 3);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}
/*
* Einfacher Countdown mit Funktionsaufruf nach Ende des Countdowns
*/


function simpleCountdown(htmlObj, leftoverTime, countdownDoneFunction, countdownTickFunction) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = $(htmlObj)[0];

  this.updateCountdown = function () {
    var timestamp = thisObj.countdownObject.getLeftoverTime();
    var timestring = thisObj.countdownObject.getCurrentTimestring();

    if (timestamp > 0) {
      $('#' + thisObj.timeHtmlObj.id).text(timestring);

      if (typeof countdownTickFunction == "string" && $.isFunction(window[countdownTickFunction])) {
        window[countdownTickFunction]();
      } else if ($.isFunction(countdownTickFunction)) {
        countdownTickFunction();
      }
    } else {
      timerHandler.removeCallback(thisObj.timer);
      $('#' + thisObj.timeHtmlObj.id).text(LocalizationStrings.status.ready);

      if (typeof countdownDoneFunction == "string" && $.isFunction(window[countdownDoneFunction])) {
        window[countdownDoneFunction]();
      } else if ($.isFunction(countdownDoneFunction)) {
        countdownDoneFunction();
      }
    }
  };

  if (typeof thisObj.timer != 'undefined') {
    timerHandler.removeCallback(thisObj.timer);
  }

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdownObject = new oldcountdown(leftoverTime, 3);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}

function countdownWithTickFunction(htmlObj, leftoverTime, totalTime, countdownDoneFunction, countdownTickFunction, maxDigits) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = htmlObj;

  if (typeof $(htmlObj).attr("data-oldcountdown") != 'undefined') {
    timerHandler.removeCallback($(htmlObj).attr("data-oldcountdown"));
  }

  this.updateCountdown = function () {
    timestamp = thisObj.countdown.getLeftoverTime();
    timestring = thisObj.countdown.getCurrentTimestring();

    if (timestamp > 0) {
      thisObj.timeHtmlObj.innerHTML = timestring;

      if (typeof countdownTickFunction == "string" && $.isFunction(window[countdownTickFunction])) {
        window[countdownTickFunction](timestamp, totalTime);
      } else if ($.isFunction(countdownTickFunction)) {
        countdownTickFunction(timestamp, totalTime);
      }
    } else {
      timerHandler.removeCallback(thisObj.timer);
      thisObj.timeHtmlObj.innerHTML = LocalizationStrings.status.ready;

      if (typeof countdownDoneFunction == "string" && $.isFunction(window[countdownDoneFunction])) {
        window[countdownDoneFunction]();
      } else if ($.isFunction(countdownDoneFunction)) {
        countdownDoneFunction();
      }
    }
  };

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdown = new oldcountdown(leftoverTime, maxDigits);
    thisObj.timer = timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
    $(htmlObj).attr("data-oldcountdown", thisObj.timer);
  }

  return thisObj;
}

function movementImageCountdown(htmlObj, leftoverTime, duration, isReturn, isRTL, routeLength) {
  if (typeof htmlObj !== 'object') {
    return;
  }

  var thisObj = this; // diese elemente werden veraendert

  thisObj.timeHtmlObj = htmlObj;

  this.updateCountdown = function () {
    thisObj.countdown.getCurrentTimestring();
    var timestamp = thisObj.countdown.getLeftoverTime();
    var timestring = thisObj.countdown.getCurrentTimestring();

    if (timestamp > 0) {
      percent = clampFloat(timestamp / duration, 0.0, 1.0);

      if (!isReturn) {
        pixel = Math.abs(routeLength - routeLength * percent);
      } else {
        pixel = Math.abs(routeLength * percent);
      }

      pixel = clampInt(Math.round(pixel), 0, routeLength);

      if (isRTL) {
        thisObj.timeHtmlObj.style['marginRight'] = pixel + 'px';
      } else {
        thisObj.timeHtmlObj.style['marginLeft'] = pixel + 'px';
      }
    }
  };

  if (thisObj.timeHtmlObj) {
    // oldcountdown objekt
    thisObj.countdown = new oldcountdown(leftoverTime, 3);
    timerHandler.appendCallback(thisObj.updateCountdown);
    thisObj.updateCountdown();
  }
}
function initItemActivation(currItemUuid) {
  inventoryObj.initalizeSlider(inventoryObj.items_inventory, "js_activeItemSlider", 395, 172, ' ', true, ' ', true, true);

  if (typeof currItemUuid == 'undefined' || currItemUuid.length == 0 || currItemUuid == 1) {
    // we can use this selector, because all Items in the set can be activated
    var $firstItem = $('.item_img_box .detail_button').filter(':first'); // there can only be no items if we're on a moon:

    if ($firstItem.length === 0) {
      $('#noItems').show();
      $('#itemDetailBox').hide();
      return;
    } else {
      $.bbq.pushState({
        'item': $firstItem.attr('ref')
      });
    }
  } else {
    $.bbq.pushState({
      'item': currItemUuid
    });
    $(window).trigger('hashchange');
  } // show cooldown for all active items:


  $('#activeBuffDetails .js_is_active').each(function () {
    $durationEl = $(this).parent().siblings('.js_duration');
    $pusherEl = $(this).parent().siblings('.pusher');
    startCooldown($durationEl, $pusherEl, 75);
  });
  $(document).undelegate('#activeBuffDetails .detail_button', 'click.updateItemDetails').delegate('#activeBuffDetails .detail_button', 'click.updateItemDetails', function () {
    if ($(this).hasClass('active')) {
      return;
    }

    $('#activeBuffDetails .detail_button').removeClass('active');
    $(this).addClass('active');
    $.bbq.pushState({
      'item': $(this).attr('ref')
    });
  }).undelegate('#activeBuffDetails .build-it', 'click.activateItem').delegate('#activeBuffDetails .build-it', 'click.activateItem', function () {
    activateItem($(this).attr('ref'));
  }).undelegate('#activeBuffDetails .buyAndActivate.dm.build-it_disabled', 'click.activateItem').delegate('#activeBuffDetails .buyAndActivate.dm.build-it_disabled', 'click.activateItem', function () {
    if (vacation) {
      return;
    }

    var uuid = $(this).attr('ref');

    if ($("#js_activeItemSlider>li a[ref='" + uuid + "']").length == 0) {
      return;
    }

    errorBoxDecision(LocalizationStrings.error, translation.buyDMDecision, LocalizationStrings.yes, LocalizationStrings.no, function () {
      window.location.href = $("#darkmatter_box a").attr("href");
    });
  }).undelegate('#activeBuffDetails .close_detail', 'click.changeHash').delegate('#activeBuffDetails .close_detail', 'click.changeHash', function () {
    $.bbq.pushState({
      'item': ''
    });
  });
}

function initBuffBar() {
  let slider = $('.sliderWrapper .active_items');
  slider.anythingSlider({
    buildNavigation: false,

    /* keine navigation zu einzelnen seiten */
    buildStartStop: false,

    /* keine start oder stop buttons */
    infiniteSlides: false,

    /* round robin abschalten */
    stopAtEnd: true
    /* zurueckspulen verhindern */

  });
  slider.removeClass('hidden');
  $(window).unbind("hashchange.openBuffBar").bind("hashchange.openBuffBar", function (hash) {
    var url = $.deparam.fragment(hash.fragment);

    if (typeof url['item'] != 'undefined') {
      var $activateItem = $('#buffBar .activate_item');
      $("#buffBar a").removeClass('active');
      var itemUuid = url['item'];

      if (itemUuid != '') {
        if ($("#activeBuffDetails:visible").length) {
          if (typeof inventoryObj.items_inventory[itemUuid] == 'undefined') {
            var $firstItem = $('#activeBuffDetails .detail_button').filter(':first');
            $.bbq.pushState({
              'item': $firstItem.attr('ref')
            });
            return;
          }

          $("#buffBar a[ref='" + url['item'] + "']").addClass('active');
          $activateItem.addClass('active');
          $('#noItems').hide();
          $('#itemDetailBox').show();
          updateItemDetails(itemUuid);
        } else {
          $("#buffBar a[ref='" + url['item'] + "']").addClass('active');
          $activateItem.addClass('active');
          gfSlider.slideIn(getElementByIdWithCache("detail"), itemUuid);
        }
      } else {
        if ($('#activeBuffDetails .detail_button').filter(':first').length === 0) {
          $('#noItems').show();
          $('#itemDetailBox').hide();
        }

        $("#activeBuffDetails .close_details").click();
        $activateItem.removeClass('active');
      }
    }
  });
  $(document).undelegate('#buffBar a', 'click.openDetails').delegate('#buffBar a', 'click.openDetails', function () {
    if ($(this).hasClass('active')) {
      $.bbq.pushState({
        'item': ''
      });
    } else {
      $.bbq.pushState({
        'item': $(this).attr('ref')
      });
    }
  });
  $('#buffBar').unbind('click.openDetails').bind('click.openDetails', function (event) {
    if (!$(event.target).is('#buffBar .activate_item') && !$(event.target).is('.arrow a')) {
      $('#buffBar .activate_item').click();
    }
  });
  $('#buffBar .active_items div:not(.activate_item)').each(function () {
    $durationEl = $(this).find('.js_duration');
    $pusherEl = $(this).find('.pusher');
    startCooldown($durationEl, $pusherEl, 32);
  });
  $(window).trigger('hashchange');
}

function getItem(uuid) {
  if (typeof inventoryObj.items_inventory[uuid] != 'undefined') {
    return inventoryObj.items_inventory[uuid];
  }

  return null;
}

function updateItemDetails(uuid) {
  var item = getItem(uuid);
  $('#activeBuffDetails .detail_button').removeClass('active');
  $('#activeBuffDetails .detail_button[ref="' + uuid + '"]').addClass('active');
  $('#activeBuffDetails .js_itemName').html(item.name);
  $('#activeBuffDetails .js_itemEffect').html(item.effect);
  $('#activeBuffDetails .js_itemAmount').html(item.amount);

  if (item.firstStatus) {
    $('#activeBuffDetails .js_itemDurationStatus').html(translation.durationType[item.firstStatus]);
  } else {
    $('#activeBuffDetails .js_itemDurationStatus').html(translation.durationType.effecting);
  }

  if (item.duration) {
    if (item.durationExtension) {
      $('#activeBuffDetails .js_itemDuration').html(formatTimeWrapper(item.duration, 2, true, " ", false, "") + item.durationExtension);
    } else {
      $('#activeBuffDetails .js_itemDuration').html(formatTimeWrapper(item.duration, 2, true, " ", false, ""));
    }
  } else if (item.duration === null) {
    if (item.moonOnlyItem) {
      $('#activeBuffDetails .js_itemDuration').html(translation.permanentMoon);
    } else {
      $('#activeBuffDetails .js_itemDuration').html(translation.permanent);
    }
  } else {
    $('#activeBuffDetails .js_itemDuration').html(translation.now);
  }

  if (item.timeLeft) {
    $('#activeBuffDetails .js_itemTimeLeftTxt').show();
    $('#activeBuffDetails .js_itemTimeLeft').html(formatTimeWrapper(item.timeLeft, 2, true, " ", false, ""));
  } else {
    $('#activeBuffDetails .js_itemTimeLeftTxt').hide();
  }

  var $activateBtn = $('#activationButton');
  $activateBtn.attr('ref', uuid);
  $activateBtn.removeClass('buyAndActivate activateItem build-it_disabled build-it dm bp').addClass(item.currency);

  if (item.amount > 0) {
    $activateBtn.addClass('activateItem').html('<span>' + (item.timeLeft > 0 && item.extendable ? translation.extend : translation.activate) + '</span>').addClass(item.canBeActivated ? 'build-it' : 'build-it_disabled');
  } else {
    var buyString = item.timeLeft > 0 && item.extendable ? translation.buyAndExtend : translation.buyAndActivate;
    buyString = buyString.replace(/%price%/, tsdpkt(item.costs));
    buyString = buyString.replace(/%currency%/, translation.currencies[item.currency]);
    $activateBtn.addClass('buyAndActivate').html('<span>' + buyString + '</span>').addClass(item.canBeBoughtAndActivated && item.hasEnoughCurrency ? 'build-it' : 'build-it_disabled');
  }
}

let startedActivation = false;

function noHandlerItemActivation() {
  startedActivation = false;
}

function activateItem(uuid) {
  if (startedActivation) {
    return;
  }

  startedActivation = true;
  var dataObject = {
    _token: token,
    itemUuid: uuid,
    referrerPage: $.deparam.querystring().page
  };
  var item = getItem(uuid);
  let action = 'buyAndActivate';

  if (item.amount > 0) {
    action = 'activate';
  }

  function updateItemAjax() {
    $.ajax({
      cache: false,
      url: inventoryObj.inventoryUrl + `&itemUuid=${uuid}&action=${action}`,
      data: dataObject,
      type: "GET",
      dataType: "json",
      success: function (data, textStatus, jqXHR) {
        token = data.newAjaxToken;

        if (data.status != 'success') {
          fadeBox(data.message, true);
          return;
        }

        if (data.reload) {
          location.href = getRedirectLink();
          return;
        }

        fadeBox(data.message, false);

        if (data.buff !== false) {
          // animate buff activation
          var item = getItem(data.buff);
          var isNew = true;
          var $activeItems = $('.active_items');
          var activeItemsSlider = $activeItems.data('AnythingSlider');
          var $buffElement;
          $activeItems.find('li a').removeClass('active');
          $activeItems.find('li a.activate_item').addClass('active'); // Prolong existing buff

          $activeItems.find('div[data-id=' + data.buffId + ']').each(function () {
            $(this).hide().show('pulsate').find('a').addClass('active');
            isNew = false;
            $buffElement = $(this);
          }); // Add a new buff

          if (isNew == true) {
            var $newItem = $('<div data-uuid="' + data.buff + '" data-id="' + data.buffId + '">' + '<div class="js_duration" style="display: none;"></div>' + '<a href="javascript:void(0);" ref="' + data.buff + '" class="detail_button slideIn active_item active r_' + data.item.rarity + ' border3px tooltipHTML" title=\'' + data.tooltip + '\'>' + '<div class="pusher" style="height: 0%; "></div>' + '<img src="/cdn/img/item-images/' + data.item.image + '-small.png" alt=""/>' + '</a>' + '</div>');
            var numberOfVisibleItemsInARow = 14; // gleicher Name in PHP
            // Store the number of the currently viewed page
            // In case the new item is appended to the page we already see, do not animate the slider
            // when switching to the new last page after repagination

            var currentSliderPage = activeItemsSlider.currentPage;
            var sliderAnimationTime = activeItemsSlider.options.animationTime; // If the new item leads to removal of existing buffs, handle that first

            if (data.upgraded) {
              $activeItems.find('div[data-id=' + data.upgraded + ']').remove();
            } // Add new item


            var numberOfBuffsInLastPage = $activeItems.children().last().children().length;

            if (numberOfBuffsInLastPage < numberOfVisibleItemsInARow) {
              // Item can be appended to existing last page
              $newItem.hide().appendTo($activeItems.children().last()).show('pulsate');

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = 0;
              }

              activeItemsSlider.gotoPage(activeItemsSlider.pages);

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = sliderAnimationTime;
              }
            } else {
              // Item does not fit into last page, so create new page
              $newItem = $newItem.hide().wrap('<li/>');
              $newItem.parent().appendTo($activeItems).children().last();
              activeItemsSlider.updateSlider();

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = 0;
              }

              activeItemsSlider.gotoPage(activeItemsSlider.pages);

              if (currentSliderPage == activeItemsSlider.pages) {
                activeItemsSlider.options.animationTime = sliderAnimationTime;
              }

              $newItem.show('pulsate');
            }

            $buffElement = $newItem;
          } else {
            var $oldItem = $('<div data-uuid="' + item.ref + '" data-id="' + data.buffId + '">' + '<div class="js_duration" style="display: none;"></div>' + '<a href="javascript:void(0);" ref="' + item.ref + '" class="detail_button slideIn active_item active r_' + data.item.rarity + ' border3px tooltipHTML" title="' + data.item.toolTip + '">' + '<div class="pusher" style="height: 0%; "></div>' + '<img src="/cdn/img/item-images/' + item.image + '-small.png" alt=""/>' + '</a>' + '</div>');
            var upgradedUuid = item.ref;
            $activeItems.find('div[data-uuid=' + upgradedUuid + ']').remove();
            $oldItem.hide().appendTo($activeItems.children().last()).show('pulsate');
            $buffElement = $oldItem;
          }

          var $pusherElement = $buffElement.find('.pusher');
          var $durationElement = $buffElement.find('.js_duration');
          $durationElement.attr('data-total-duration', data.duration).text(data.item.timeLeft);
          startCooldown($durationElement, $pusherElement, 32); // renew item buff box

          getAjaxResourcebox();
          $.ajax({
            type: "POST",
            url: detailUrl,
            data: {
              type: uuid
            },
            beforeSend: function () {
              $('#detailWrapper .detail_screen').html('<div id="techDetailLoading"></div>');
            },
            success: function (data) {
              $('#detailWrapper .detail_screen').html(data);
            }
          });
        }

        startedActivation = false;
      },
      error: function (data) {
        fadeBox("Error!", true);
        startedActivation = false;
      }
    });
  }

  if (item.isAnUpgrade) {
    errorBoxDecision(LocalizationStrings.activateItem.upgradeItemQuestionHeader, LocalizationStrings.activateItem.upgradeItemQuestion, LocalizationStrings.yes, LocalizationStrings.no, updateItemAjax, noHandlerItemActivation);
  } // character class items need extra confirmation box
  else if (item.isCharacterClassItem) {
    if (item.amount > 0) {
      errorBoxDecision(LocalizationStrings.notice, LocalizationStrings.characterClassItem.activateItemQuestion.replace('#characterClassName#', item.name), LocalizationStrings.yes, LocalizationStrings.no, updateItemAjax, noHandlerItemActivation);
    } else {
      errorBoxDecision(LocalizationStrings.notice, LocalizationStrings.characterClassItem.buyAndActivateItemQuestion.replace('#characterClassName#', item.name).replace('#darkmatter#', tsdpkt(item.costs)), LocalizationStrings.yes, LocalizationStrings.no, updateItemAjax, noHandlerItemActivation);
    }
  } // same as character class items
  else if (item.isAllianceClassItem) {
    if (item.amount > 0) {
      fetchDataAboutCurrentAllianceClass(item.name, updateItemAjax, 'activateItemQuestion', null);
    } else {
      fetchDataAboutCurrentAllianceClass(item.name, updateItemAjax, 'buyAndActivateItemQuestion', item.costs);
    }
  } else {
    updateItemAjax();
  }
}

function initEmpireEquipment() {
  $(".overview_equipment .item_img_box .hidden").each(function () {
    startCooldown($(this), $(this).parent().parent().find('.pusher'), 32);
  });
}

function startCooldown($durationEl, $pusherEl, maxHeight) {
  if ($.trim($durationEl.text()).match(/^\d+$/)) {
    var countdown = new countdownWithTickFunction($durationEl[0], parseInt($.trim($durationEl.text())), parseInt($durationEl.attr("data-total-duration")), function () {
      location.href = getRedirectLink(); // reload, damit das item verschwindet
    }, function (duration, totalDuration) {
      var faktor = 1 - duration / totalDuration;
      var realHeight = Math.floor(maxHeight * faktor);
      $pusherEl.css("height", realHeight + "px");
    });
  }
}

let activatingItem = false;

function fetchDataAboutCurrentAllianceClass(newClassName, upgradeItemAjax, questionType, price) {
  if (!activatingItem) {
    activatingItem = true;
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
        promptUserForAllianceClassChange(newClassName, upgradeItemAjax, questionType, price);
      },
      success: function (data) {
        promptUserForAllianceClassChange(newClassName, upgradeItemAjax, questionType, price, data);
      }
    });
  }
}

function promptUserForAllianceClassChange(newClassName, upgradeItemAjax, questionType, price, response) {
  activatingItem = false;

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
function errorBoxAsArray(data) {
  if (data["type"] == "notify") {
    notifyBoxAsArray(data);
  } else if (data["type"] == "decision") {
    decisionBoxAsArray(data);
  } else if (data["type"] == "fadeBox") {
    fadeBox(data["text"], data["failed"]);
  }
}

function notifyBoxAsArray(data) {
  errorBoxNotify(data["title"], data["text"], data["buttonOk"], String(data["okFunction"]), data["removeOpen"], data["modal"]);
}

function fadeBox(message, failed, callback, duration) {
  if (failed) {
    $("#fadeBoxStyle").attr("class", "failed");
  } else {
    $("#fadeBoxStyle").attr("class", "success");
  }

  $("#fadeBoxContent").html(message);
  $("#fadeBox").stop(false, true).show().fadeOut(duration || 10000, callback);
}

let NotificationTimers = {};

function showNotification(message, type = 'info', headline = null) {
  let boxType = {
    error: {
      sign: '&#x2716;',
      cssClass: 'notification-error',
      headline: headline ?? jsloca.LOCA_NOTIFY_ERROR
    },
    info: {
      sign: '&#x2139;',
      cssClass: 'notification-info',
      headline: headline ?? jsloca.LOCA_NOTIFY_INFO
    },
    success: {
      sign: '&#x2714;',
      cssClass: 'notification-success',
      headline: headline ?? jsloca.LOCA_NOTIFY_SUCCESS
    },
    warning: {
      sign: '&#x2755;',
      cssClass: 'notification-warning',
      headline: headline ?? jsloca.LOCA_NOTIFY_WARNING
    }
  };
  let boxData = boxType[type] ?? boxType['info'];
  let notifyBoxId = Date.now();
  let notifyBox = `<notification id="${notifyBoxId}" class="${boxData.cssClass}">
            <notification-content>
                <notification-sign>${boxData.sign}</notification-sign>
                <notification-message>
                    <span class="headline">${boxData.headline}</span>
                    <span>${message}</span>
                </notification-message>
            </notification-content>
            <notification-close onclick="removeNotification(${notifyBoxId})">&#x2717;</notification-close>
            <notification-progress class=""></notification-progress>
        </notification>`;
  $("notification-container").append(notifyBox);
  let timer1 = setTimeout(() => {
    $("notification-container notification#" + notifyBoxId).addClass('active');
    $("notification-container notification#" + notifyBoxId + " notification-progress").addClass('active');
  }, 10);
  let timer2 = setTimeout(() => {
    $("notification-container notification#" + notifyBoxId).removeClass('active');
  }, 5010);
  let timer3 = setTimeout(() => {
    removeNotification(notifyBoxId);
  }, 5300);
  NotificationTimers[notifyBoxId] = {
    timer1: timer1,
    timer2: timer2,
    timer3: timer3
  };
}

function removeNotification(notifyBoxId) {
  $("notification-container notification#" + notifyBoxId).remove();
  clearTimeout(NotificationTimers[notifyBoxId].timer1);
  clearTimeout(NotificationTimers[notifyBoxId].timer2);
  clearTimeout(NotificationTimers[notifyBoxId].timer3);
  delete NotificationTimers[notifyBoxId];
}

function decisionBoxAsArray(data) {
  errorBoxDecision(data["title"], data["text"], data["buttonOk"], data["buttonNOk"], String(data["okFunction"]), String(data["nokFunction"]), data["removeOpen"]);
}

function errorBoxDecision(head, content, yes, no, yesHandler, noHandler, useHashCharacter) {
  var useHash = getIEVersion() <= 9 && (useHashCharacter || false);
  var errorBox = $("#errorBoxDecision");
  errorBox.find("#errorBoxDecisionHead").html(head);
  errorBox.find("#errorBoxDecisionContent").html(content);

  var yesFunction = function (e) {
    e.stopPropagation();

    if (typeof errorBox.data('uiDialog') != 'undefined') {
      errorBox.dialog('destroy');
    }

    if (typeof yesHandler == 'function') {
      yesHandler();
    }

    if (yesHandler == 'submit_planet_delete_form') {
      $('#planetMaintenanceDelete').submit();
    }
  };

  var noFunction = function (e) {
    e.stopPropagation();

    if (typeof errorBox.data('uiDialog') != 'undefined') {
      errorBox.dialog('destroy');
    }

    if (noHandler == 'reload') {
      location.reload();
    }

    if (typeof noHandler == 'function') {
      noHandler();
    }
  }; // workaround for firefox instantly firing yes on click event when the error box was opened via keyboard enter event:
  // setting a timeout with the event bindings


  errorBox.find(".yes, .no").unbind('click');
  errorBox.unbind('keydown.yesHandler');
  setTimeout(function () {
    var $yesButton = errorBox.find('.yes');
    var $noButton = errorBox.find('.no');
    $yesButton.unbind('click').bind('click', yesFunction).focus().find("#errorBoxDecisionYes").html(yes);
    $noButton.unbind('click').bind('click', noFunction).find("#errorBoxDecisionNo").html(no);

    if (useHash) {
      $yesButton.attr('href', '#');
      $noButton.attr('href', '#');
    } else {
      $yesButton.attr('href', 'javascript:void(0);');
      $noButton.attr('href', 'javascript:void(0);');
    }

    errorBox.bind('keydown.yesHandler', function (e) {
      if (e.which == KeyEvent.DOM_VK_RETURN) {
        errorBox.find('.yes').trigger('click');
      }
    });
  }, 100);
  Tipped.hideAll();
  errorBox.dialog({
    resizable: false,
    modal: true,
    title: head,
    close: noFunction,
    width: 400,
    dialogClass: 'errorBox'
  });
}

function errorBoxNotify(head, content, ok, okHandler, useHashCharacter) {
  var useHash = getIEVersion() <= 9 && (useHashCharacter || false);
  var errorBox = $("#errorBoxNotify");
  errorBox.find("#errorBoxNotifyHead").html(head);
  errorBox.find("#errorBoxNotifyContent").html(content);

  var okFunction = function (e) {
    e.stopPropagation();
    errorBox.dialog('destroy');

    if (typeof okHandler == 'function') {
      okHandler();
    } else if (typeof window[okHandler] == "function") {
      window[okHandler]();
    }
  };

  var $okButton = errorBox.find('.ok');
  $okButton.unbind('click').bind('click', okFunction).find("#errorBoxNotifyOk").html(ok);

  if (useHash) {
    $okButton.attr('href', '#');
  } else {
    $okButton.attr('href', 'javascript:void(0);');
  }

  Tipped.hideAll();
  errorBox.dialog({
    resizable: false,
    modal: true,
    title: head,
    close: okFunction,
    width: 400,
    dialogClass: 'errorBox'
  });
}
/*
    Document   : eventBirthday
    Created on : 31.08.2012, 12:16:13
    Author     : stefanie.knoth
    Description:
        This file contains the javascript that is neccessary for the Birthday
        Event
*/
function eventBDayInitGalaxy() {
  if (isMobile) {
    $('.js_bday_details').hide();
    $('.bdaySlotBox .name').click(function (e) {
      $('.row').children().each(function () {
        if ($(this).html().trim()) $(this).removeClass('active');
      });
      $('.bdaySlotBox .name').removeClass('active');
      $('.js_detailRow').hide();
      $(this).toggleClass('active');

      if ($(e.target).attr('class').indexOf('planet') !== -1) {
        $('.js_detailRowPlanet17').toggle();
      } else if ($(e.target).attr('class').indexOf('debris') !== -1) {
        $('.js_detailRowDebris17').toggle();
      }
    });
  }
}

function eventBDayInit() {
  var $event_box = $('.event_box');
  $('#eventBDayWrapper').click(function (e) {
    if ($(e.target).attr('id') === 'BDayContent' || $(e.target).attr('id') === 'BDayEventClose' || $(e.target).closest('#BDayHeader').length > 0) {
      $event_box.hide();
      $('.bday_box').removeClass('active');
    }

    e.stopPropagation();
  });
  $('.bday_box').click(function (e) {
    $('.bday_box').removeClass('active');
    var boxId = $(e.target).closest('.bday_box').attr('id').replace('box', '');
    $event_box.removeClass().addClass('event_box ' + eventBoxData[boxId].eventTypeClass);

    if (eventBoxData[boxId] !== undefined) {
      $event_box.attr('id', 'eventBox' + boxId).show();
      $('#box' + boxId).addClass('active');

      if (eventBoxData[boxId].eventTypeClass !== 'future') {
        $('#eventBox' + boxId + ' #BDayEventDate').html(eventBoxData[boxId].date + ': ');
      } else {
        $('#eventBox' + boxId + ' #BDayEventDate').html('');
      }

      $('#eventBox' + boxId + ' #BDayEventTitle').html(eventBoxData[boxId].title);
      $('#eventBox' + boxId + ' #BDayofficerImg').attr('src', eventBoxData[boxId].eventOfficerImgSrc);

      if (eventBoxData[boxId].eventTypeClass !== 'future' || eventBoxData[boxId].txtChronic !== undefined) {
        $('#eventBox' + boxId + ' #BDayEventTxtChronic').html(eventBoxData[boxId].txtChronic);
        $('#eventBox' + boxId + ' #BDayChronic').show();
      } else {
        $('#eventBox' + boxId + ' #BDayChronic').hide();
      }

      if (eventBoxData[boxId].eventImgSrc === undefined && eventBoxData[boxId].eventTypeClass === 'future') {
        $('#eventBox' + boxId + ' #BDayEventImg').attr('src', '/img/icons/d995359d038c9a0c21aed16b3cc162.png');
      } else {
        $('#eventBox' + boxId + ' #BDayEventImg').attr('src', eventBoxData[boxId].eventImgSrc);
      }

      if (eventBoxData[boxId].eventTxtDesc === undefined) {
        $('#eventBox' + boxId + ' #BDayEventTxtDesc').html('');
      } else {
        $('#eventBox' + boxId + ' #BDayEventTxtDesc').html(eventBoxData[boxId].eventTxtDesc);
      }

      $('#eventBox' + boxId + ' #BDayEventPastTxt').hide();

      if (eventBoxData[boxId].eventTypeClass === 'past') {
        $('#eventBox' + boxId + ' #BDayEventPastTxt').html(eventPastTxt).show();
      }

      $('#eventBox' + boxId + ' #BDayEventBtnCTA').hide();

      if (eventBoxData[boxId].eventTypeClass !== ('past' || 'future') && eventBoxData[boxId].btnCTA !== undefined) {
        $('#eventBox' + boxId + ' #BDayEventBtnCTA').html(eventBoxData[boxId].btnCTA).attr('href', eventBoxData[boxId].btnCTALink).show();
      }
    }
  });
}

function initBDayEventHints() {
  $(document).undelegate('.event_build_faster, .event_active_hint', 'click').delegate('.event_build_faster, .event_active_hint', 'click', function (e) {
    e.stopPropagation();

    if ($(this).parent().attr('id') === 'expeditionbutton') {
      doExpedition();
    } else {
      $(this).siblings('.detail_button').click();
    }
  });
}
function toggleEvents(doNotClose) {
  if ($("#eventboxContent").is(":hidden")) {
    $("#eventboxContent").slideDown('fast');
    $('#js_eventDetailsClosed').hide();
    $('#js_eventDetailsOpen').show();

    if (typeof toggleEvents.loaded == 'undefined' || !toggleEvents.loaded) {
      refreshFleetEvents();
    }
  } else {
    if (doNotClose) {
      return;
    }

    $("#eventboxContent").slideUp('fast');
    $('#js_eventDetailsClosed').show();
    $('#js_eventDetailsOpen').hide();
  }

  $("#contentWrapper select").ogameDropDown('hide');
}

function refreshFleetEvents(force) {
  if (typeof eventlistLink === 'undefined') {
    return;
  }

  if (!$("#eventboxContent").is(":hidden") || force === true) {
    $("#eventboxContent").html('<img height="16" width="16" src="/img/icons/3f9884806436537bdec305aa26fc60.gif" />');
    $.ajax({
      url: eventlistLink,
      success: function (response) {
        $("#eventboxContent").html(response);
        toggleEvents.loaded = true;
      }
    });
  }
}

function toggleDetails() {
  var relTr = $(".partnerInfo." + $(this).attr("rel"));

  if ($(relTr).is(":hidden")) {
    $(relTr).show();
    $(this).parents("tr").addClass("detailsOpened").removeClass("detailsClosed");
  } else {
    $(relTr).hide();
    $(this).parents("tr").addClass("detailsClosed").removeClass("detailsOpened");
  }
}
function Exodus(cfg) {
  this.loca = cfg.loca;
  this.initServerSelect(cfg);
}

Exodus.prototype.onAjaxDone = function () {
  this.loadingIndicator.hide();
};

Exodus.prototype.onAjaxError = function () { };

Exodus.prototype.updateToken = function (updatetoken) {
  this.token = updatetoken;
  token = updatetoken;
};

Exodus.prototype.initCommon = function (cfg) {
  this.serverWrapper = $('.exodus #serverNumbers');
  this.loadingIndicator = this.serverWrapper.ogameLoadingIndicator();
  this.serverLanguage = $('.exodus #serverLanguage');
  this.serverNumber = $('.exodus #serverNumber');
  this.serverNumbers = null;
  this.token = cfg.token;
  this.selectedLanguage = cfg.sourceLanguage;
  this.serverSelection = $('#serverSelection');
  this.table = this.serverLanguage.closest('.og-table');
  this.availableLanguages = cfg.availableLanguages;
  this.urlServerIds = cfg.urlServerIds || null;
  this.urlIsReady = cfg.urlIsReady || null;
  this.urlSubmitExodus = cfg.urlSubmitExodus || null;
  this.isReadyForExodus = cfg.isReadyForExodus || false;
  this.serverAmount = 0;
};

Exodus.prototype.initServerSelect = function (cfg) {
  this.initCommon(cfg);
  this.dropDownLanguageSelect = $('.exodus #serverLanguage');
  this.dropDownServerSelect = $('.exodus #serverNumber');
  this.exodusSubmitButton = $('.exodus #submitExodus');
  this.exodusSubmitButton.on('click', this.onClickExecute.bind(this));
  this.dropDownLanguageSelect.on('change', this.onChangeServerLanguage.bind(this));
  this.dropDownServerSelect.on('change', this.onChangeServerNumber.bind(this));
  this.refreshLanguage();
  this.fetchServerNumbers();
};

Exodus.prototype.onChangeServerLanguage = function (e) {
  this.selectedLanguage = this.dropDownLanguageSelect.val();
  this.refreshLanguage();
  this.fetchServerNumbers();
};

Exodus.prototype.onChangeServerNumber = function (e) {
  this.selectedServer = this.dropDownServerSelect.val();
  this.refreshServer();
};

Exodus.prototype.onClickExecute = function (e) {
  e.stopPropagation();
  e.preventDefault();
  let serverName = this.dropDownServerSelect.find('option[value="' + this.selectedServer + '"]').html();
  this.loadingIndicator.show();
  let that = this;
  errorBoxDecision(this.loca.LOCA_EXODUS_TRANSFER_QUESTION_TITLE, this.loca.LOCA_EXODUS_TRANSFER_QUESTION.replace('#uniname#', serverName), this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    let data = {
      serverNumber: parseInt(that.selectedServer),
      serverLanguage: that.selectedLanguage,
      _token: that.token
    };
    $.post(that.urlSubmitExodus, data, that.handleSubmitExodusResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

Exodus.prototype.fetchServerNumbers = function () {
  this.loadingIndicator.show();
  let data = {
    language: this.selectedLanguage
  };
  $.getJSON(this.urlServerIds, data, this.onFetchServerNumbers.bind(this)).done(this.onAjaxDone.bind(this));
};

Exodus.prototype.checkIsReady = function () {
  let data = {};

  if (this.serverAmount > 0) {
    $.getJSON(this.urlIsReady, data, this.onCheckIsReady.bind(this)).done(this.onAjaxDone.bind(this));
  }
};

Exodus.prototype.setLanguage = function (language) {
  let languageOld = this.selectedLanguage;
  this.selectedLanguage = language;

  if (this.selectedLanguage !== languageOld) {
    this.resetLanguage();
    this.refreshLanguage();
    this.fetchServerNumbers();
    this.resetServer();
    this.checkIsReady();
  }
};

Exodus.prototype.setServer = function (number) {
  let serverOld = this.selectedServer;
  this.selectedServer = number;

  if (this.selectedServer !== serverOld) {
    this.resetServer();
    this.refreshServer();
    this.checkIsReady();
  }
};

Exodus.prototype.refreshLanguage = function () {
  this.dropDownLanguageSelect.find('option').removeAttr('selected');

  if (this.selectedLanguage) {
    this.dropDownLanguageSelect.find('option[value="' + this.selectedLanguage + '"]').attr('selected', 'selected');
    this.dropDownLanguageSelect.val(this.selectedLanguage);
  }
};

Exodus.prototype.refreshServer = function () {
  this.dropDownServerSelect.find('option').removeAttr('selected');

  if (this.selectedServer) {
    this.dropDownServerSelect.val(this.selectedServer);
    this.dropDownServerSelect.find('option[value="' + this.selectedServer + '"]').attr('selected', 'selected');
  }
};

Exodus.prototype.resetLanguage = function () {
  this.setLanguage(this.getFirstLanguage());
};

Exodus.prototype.resetServer = function () {
  this.setServer(this.selectedServer);
};

Exodus.prototype.getFirstLanguage = function () {
  return this.availableLanguages[0];
};

Exodus.prototype.onCheckIsReady = function (data) {
  this.isReadyForExodus = data.isReady;

  if (this.isReadyForExodus && this.selectedServer !== 0) {
    this.exodusSubmitButton.removeClass('disabled');
  } else {
    this.exodusSubmitButton.addClass('disabled');
  }
};

Exodus.prototype.handleSubmitExodusResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';

  if (status === 'success') {
    fadeBox(data.message, false);
    window.location = data.redirectUrl;
  } else {
    this.updateToken(data.newAjaxToken);
    this.displayErrors(data);
  }
};

Exodus.prototype.displayErrors = function (data) {
  // only display the first error
  let error = data.errors[0] || undefined;

  if (error) {
    fadeBox(error.message, true);
    this.updateToken(data.newAjaxToken);
  }
};

Exodus.prototype.onFetchServerNumbers = function (data) {
  if (data.serverNumbers.length === 0 || this.isReadyForExodus === false) {
    if (this.isReadyForExodus === false) {
      this.serverSelection.html('<span id="noServer">' + this.loca.LOCA_EXODUS_RESTRICTION_NOT_FULFILLED + '</span>');
    }

    if (data.serverNumbers.length === 0) {
      this.serverSelection.html('<span id="noServer">' + this.loca.LOCA_EXODUS_NO_SERVER_AVAILABLE + '</span>');
    }

    this.exodusSubmitButton.addClass('disabled');
    this.serverAmount = 0;
    this.selectedServer = 0;
    return;
  } else {
    this.serverSelection.html('<select id="serverNumber" type="text" class="og-input" name="serverNumber"></select>');
    this.exodusSubmitButton.removeClass('disabled');
    this.dropDownServerSelect = $('.exodus #serverNumber');
    this.dropDownServerSelect.on('change', this.onChangeServerNumber.bind(this));
    this.serverAmount = data.serverNumbers.length;
  }

  this.selectedServer = data.serverNumbers[0].number;
  this.serverNumbers = data.serverNumbers;
  var select = this.dropDownServerSelect;

  if (select.prop) {
    var options = select.prop('options');
  } else {
    var options = select.attr('options');
  }

  $('option', select).remove();
  let htmlOptions = '';
  $.each(data.serverNumbers, function (key, server) {
    options[options.length] = new Option(server.name, server.number);
    htmlOptions += '<option value="' + server.number + '">' + server.name + '</option>';
  });
  this.dropDownServerSelect.ogameDropDown('destroy');
  this.dropDownServerSelect.html('');
  this.dropDownServerSelect.html(htmlOptions).ogameDropDown();
};
/**
 * Object.assign polyfill
 * @see https://developer.mozilla.org/de/docs/Web/JavaScript/Reference/Global_Objects/Object/assign#Polyfill
 */
if (typeof Object.assign !== "function") {
  Object.assign = function (target) {
    if (target == null) {
      throw new TypeError("Cannot convert undefined or null to object");
    }

    target = Object(target);

    for (var i = 1; i < arguments.length; i++) {
      var source = arguments[i];

      if (source != null) {
        for (var key in source) {
          if (Object.prototype.hasOwnProperty.call(source, key)) {
            target[key] = source[key];
          }
        }
      }
    }

    return target;
  };
}
/**
 * Number.isInteger polyfill
 * @see https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Global_Objects/Number/isInteger#Polyfill
 */


if (typeof Number.isInteger !== "function") {
  //noinspection JSPrimitiveTypeWrapperUsage
  Number.isInteger = function (number) {
    return typeof number === "number" && isFinite(number) && number > -9007199254740992 && number < 9007199254740992 && Math.floor(number) === number;
  };
}

var Formatter = {
  // #################################################################################################################
  // ##  DATE, TIME & PERIOD  ########################################################################################
  // #################################################################################################################

  /**
   * Human-readable time units
   */
  "timeUnits": {
    "second": 1,
    "minute": 60,
    "hour": 60 * 60,
    "day": 24 * 60 * 60,
    "week": 7 * 24 * 60 * 60
  },

  /**
   * Format seconds to human readable time (weeks, days, hours, minutes, seconds)
   *
   * @param {int} seconds
   * @param {Array} options
   * @returns {string}
   */
  "secondsToTime": function (seconds, options) {
    var defaults = {
      "segments": -1,
      "delimiter": " ",
      "units": {
        "weeks": "w",
        "days": "d",
        "hours": "h",
        "minutes": "m",
        "seconds": "s"
      },
      "now": "now"
    };
    options = Object.assign(defaults, options);

    if (!Number.isInteger(seconds)) {
      throw "Integer expected for parameter seconds";
    }

    if (seconds <= 0) {
      return options.now;
    }

    var time = {
      "weeks": Math.floor(seconds / Formatter.timeUnits.week),
      "days": Math.floor(seconds % Formatter.timeUnits.week / Formatter.timeUnits.day),
      "hours": Math.floor(seconds % Formatter.timeUnits.day / Formatter.timeUnits.hour),
      "minutes": Math.floor(seconds % Formatter.timeUnits.hour / Formatter.timeUnits.minute),
      "seconds": seconds % Formatter.timeUnits.minute
    };
    var formattedTime = [];

    for (var segment in time) {
      if (time[segment] > 0 && (options.segments == -1 || formattedTime.length < options.segments)) {
        formattedTime.push(time[segment] + options.units[segment]);
      }
    }

    return formattedTime.join(options.delimiter);
  },

  /**
   * Format seconds to period string (PDTHMS)
   *
   * @param {int} seconds
   * @returns {string}
   */
  "secondsToPeriod": function (seconds) {
    if (!Number.isInteger(seconds)) {
      throw "Integer expected for parameter seconds";
    }

    if (seconds <= 0) {
      return "PT0H0M0S";
    }

    var period = {
      "days": {
        "value": Math.floor(seconds / Formatter.timeUnits.day),
        "unit": "D"
      },
      "hours": {
        "value": Math.floor(seconds % Formatter.timeUnits.day / Formatter.timeUnits.hour),
        "unit": "H"
      },
      "minutes": {
        "value": Math.floor(seconds % Formatter.timeUnits.hour / Formatter.timeUnits.minute),
        "unit": "M"
      },
      "seconds": {
        "value": seconds % Formatter.timeUnits.minute,
        "unit": "S"
      }
    };
    var formattedPeriodDays = [],
      formattedPeriodTime = [];

    for (var segment in period) {
      if (period[segment].value > 0) {
        if (segment == "days") {
          formattedPeriodDays.push(period[segment].value + period[segment].unit);
        } else {
          formattedPeriodTime.push(period[segment].value + period[segment].unit);
        }
      }
    }

    return "P" + formattedPeriodDays.join("") + (formattedPeriodTime.length > 0 ? "T" + formattedPeriodTime.join("") : "");
  },
  // #################################################################################################################
  // ##  NUMBER ######################################################################################################
  // #################################################################################################################

  /**
   * Format number to string
   *
   * @param {number} number
   * @param {Array} options
   * @returns {string}
   */
  "numberToString": function (number, options) {
    var NUMBER_PRECISION_MINIMUM = 0;
    var NUMBER_PRECISION_MAXIMUM = 3;
    var NUMBER_TRANSFORM_ROUND = 1;
    var NUMBER_TRANSFORM_CEIL = 2;
    var NUMBER_TRANSFORM_FLOOR = 3;
    /**
     * Round fractions up or down with precision
     *
     * @param {number} number
     * @param {int} precision
     * @returns {number}
     */

    var round = function (number, precision) {
      if (typeof number !== "number") {
        throw "Numeric expected for parameter number";
      }

      if (!Number.isInteger(precision)) {
        throw "Integer expected for parameter precision";
      }

      if (precision <= 0) {
        return Math.round(number);
      }

      return Math.round(number * Math.pow(10, precision)) / Math.pow(10, precision);
    };
    /**
     * Round fractions up with precision
     *
     * @param {number} number
     * @param {int} precision
     * @returns {number}
     */


    var ceil = function (number, precision) {
      if (typeof number !== "number") {
        throw "Numeric expected for parameter number";
      }

      if (!Number.isInteger(precision)) {
        throw "Integer expected for parameter precision";
      }

      if (precision <= 0) {
        return Math.ceil(number);
      }

      return Math.ceil(number * Math.pow(10, precision)) / Math.pow(10, precision);
    };
    /**
     * Round fractions down with precision
     *
     * @param {number} number
     * @param {int} precision
     * @returns {number}
     */


    var floor = function (number, precision) {
      if (typeof number !== "number") {
        throw "Numeric expected for parameter number";
      }

      if (!Number.isInteger(precision)) {
        throw "Integer expected for parameter precision";
      }

      if (precision <= 0) {
        return Math.floor(number);
      }

      return Math.floor(number * Math.pow(10, precision)) / Math.pow(10, precision);
    };
    /**
     * Transform number using round, ceil or floor
     *
     * @param {number} number
     * @param {int} mode
     * @param {int} precision
     * @returns {number}
     */


    var transformNumber = function (number, mode, precision) {
      switch (mode) {
        case NUMBER_TRANSFORM_ROUND:
          number = round(number, precision);
          break;

        case NUMBER_TRANSFORM_CEIL:
          number = ceil(number, precision);
          break;

        case NUMBER_TRANSFORM_FLOOR:
          number = floor(number, precision);
          break;
      }

      return number;
    };

    var defaults = {
      "transform": NUMBER_TRANSFORM_ROUND,
      "precision": {
        "minimum": NUMBER_PRECISION_MINIMUM,
        "maximum": NUMBER_PRECISION_MAXIMUM
      },
      "separators": {
        "thousands": ",",
        "decimals": "."
      },
      "boundaries": {
        /*1000:           "K",*/
        1000000: (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitMega']) ? LocalizationStrings['unitMega'] : "Mn",
        1000000000: (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitMilliard']) ? LocalizationStrings['unitMilliard'] : "Mrd",
        1000000000000: (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitBillion']) ? LocalizationStrings['unitBillion'] : "B",
        1000000000000000: (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitBilliard']) ? LocalizationStrings['unitBilliard'] : "Brd"
      }
    };
    options = Object.assign(defaults, options);

    if (typeof number !== "number") {
      throw "Numeric expected for parameter number";
    }

    if (typeof options.precision === "undefined" || typeof options.precision.minimum === "undefined") {
      throw "Minimum precision not specified";
    }

    if (typeof options.precision === "undefined" || typeof options.precision.maximum === "undefined") {
      throw "Maximum precision not specified";
    }

    if (options.precision.minimum > options.precision.maximum) {
      throw "Minimum precision larger than maximum precision";
    }

    var boundaries = Object.keys(options.boundaries).sort(function (a, b) {
      return parseFloat(b) - parseFloat(a);
    });
    var unit = "";

    for (var i = 0; i < boundaries.length; i++) {
      var boundary = parseInt(boundaries[i]);

      if (boundary === 0) {
        continue;
      }

      if (Math.abs(number) >= boundary) {
        number /= boundary;
        unit = options.boundaries[boundaries[i]];
        break;
      }
    }

    var precision = options.precision.maximum;

    while ((number = transformNumber(number, options.transform, precision)) == transformNumber(number, options.transform, precision - 1) && precision > options.precision.minimum) {
      precision--;
    }

    number = number.toFixed(precision);
    var numberParts = number.toString().split(".");
    numberParts[0] = numberParts[0].replace(/\B(?=(\d{3})+(?!\d))/g, options.separators.thousands);
    return numberParts.join(options.separators.decimals) + unit;
  }
};
ogame.frontendActions = {
  socket: null,
  connected: false,
  connecting: false,
  timeout: null,
  retryInterval: 5000,
  initConnection: function () {
    var that = ogame.frontendActions;

    if (that.connecting || that.connected || that.isMobile) {
      if (this.socket) {
        that.socket.disconnect();
      }
    }

    that.connecting = true;

    try {
      that.socket = io.connect(":" + nodePort + "/frontendactions", nodeParams);
      that.socket.on('connect', function () {
        clearTimeout(this.timeout); // send session for authorize... on success set it to connected else disconnect socket

        that.socket.emit("authorize", session, function (success) {
          that.connecting = false;

          if (success) {
            that.connected = true;
          } else {
            that.socket.disconnect();
          }
        });
      });
      that.socket.on("refreshFrontendData", function (data) {
        that.refreshFrontendData(data);
      });
      that.socket.on("refreshSimulationData", function (data) {
        that.refreshSimulationData(data);
      });
      that.socket.on('disconnect', function () {
        that.connected = false;
        that.connecting = false;
      });
    } catch (e) {
      that.connecting = false;
    }
  },
  initialize: function () {
    if (typeof nodeUrl === 'undefined') {
      return;
    }
  },
  retryConnection: function () {
    var that = ogame.frontendActions;
    setTimeout(function () {
      that.initConnection();
    }, 5000);
  },
  refreshFrontendData: function (wsData) {
    if (buildListActionCalled || speedingUpBuildListEntry) {
      return;
    }

    try {
      let currentUrl = window.location.href;
      let currentPageParams = new URLSearchParams(currentUrl.split('?')[1] ?? "");
      let currentComponent = currentPageParams.get("component");
      let currentIngamePage = currentPageParams.get("page");

      if (wsData.type && wsData.type === 'buildList') {
        if (currentComponent === 'empire') {
          window.location.reload();
          return;
        }

        if (wsData.spaceObjectId && wsData.spaceObjectId !== "any" && typeof currentSpaceObjectId !== "undefined" && wsData.spaceObjectId === currentSpaceObjectId || wsData.spaceObjectId === "any") {
          if (currentComponent === 'resourcesettings' && wsData.actionType && wsData.actionType === "built") {
            window.location.reload();
            return;
          }

          if (wsData.component) {
            if (wsData.component.indexOf(currentComponent) > -1 || wsData.component.indexOf(currentIngamePage) > -1) {
              window.location.reload();
              return;
            }
          }

          if (wsData.productionBox) {
            if ($(`#productionbox${wsData.productionBox}component`).length > 0) {
              reloadComponent(`productionbox${wsData.productionBox}`);
            }
          }

          if (typeof currentSpaceObjectId !== "undefined" && wsData.spaceObjectId === currentSpaceObjectId) {
            getAjaxResourcebox();
          }
        }

        reloadComponent('planetbar', currentIngamePage !== 'ingame');
      }
    } catch (e) { }
  },
  refreshSimulationData: function (wsData) {
    try {
      if (wsData.type && wsData.type === 'refreshSimInfo' && wsData.remove) {
        removeCombatSim(wsData.simId);
        loadSimDetails();
      }

      if (wsData.type && wsData.type === 'refreshSimInfo') {
        changeCombatSimState(wsData.simId, wsData.simState);
        loadSimDetails();
      }
    } catch (e) { }
  },
  initFrontendActions: function () {
    ogame.frontendActions.initialize();
  }
};

function reloadComponent(component, addFleft, callback) {
  if (!ajaxReloadComponentURI) {
    return;
  }

  $.ajax({
    type: "GET",
    url: `${ajaxReloadComponentURI}&component=${component}&currentComponent=${currentPage}`,
    success: function (response) {
      try {
        let parsedData = JSON.parse(response);
        $("#" + parsedData.id).replaceWith(parsedData.html);

        if (addFleft) {
          $("#" + parsedData.id).addClass('fleft');
        }

        token = parsedData.newAjaxToken;

        if (callback && typeof callback === "function") {
          callback();
        }

        $('select').ogameDropDown();
      } catch (e) {
        window.location.reload();
      }
    },
    error: function (err) {
      window.location.reload();
    }
  });
}

$(document).ready(() => {
  ogame.frontendActions.initFrontendActions();
});
function Graveyard(cfg) {
  this.loca = cfg.loca;
  this.initServerSelect(cfg);
}

Graveyard.prototype.onAjaxDone = function () {
  this.loadingIndicator.hide();
};

Graveyard.prototype.onAjaxError = function () { };

Graveyard.prototype.updateToken = function (token) {
  this.token = token;
};

Graveyard.prototype.initCommon = function (cfg) {
  this.serverWrapper = $('.graveyard #serverNumbers');
  this.loadingIndicator = this.serverWrapper.ogameLoadingIndicator();
  this.serverLanguage = $('.graveyard #serverLanguage');
  this.serverNumber = $('.graveyard #serverNumber');
  this.serverNumbers = null;
  this.selectedLanguage = null;
  this.serverSelection = $('#serverSelection');
  this.token = cfg.token;
  this.table = this.serverLanguage.closest('.og-table');
  this.availableLanguages = cfg.availableLanguages;
  this.urlServerIds = cfg.urlServerIds || null;
  this.urlIsReady = cfg.urlIsReady || null;
  this.urlSubmitExodus = cfg.urlSubmitExodus || null;
  this.isReadyForExodus = cfg.isReadyForExodus || false;
  this.serverAmount = 0;
};

Graveyard.prototype.initServerSelect = function (cfg) {
  this.initCommon(cfg);
  this.dropDownLanguageSelect = $('.graveyard #serverLanguage');
  this.dropDownServerSelect = $('.graveyard #serverNumber');
  this.exodusSubmitButton = $('.graveyard #submitExodus');
  this.exodusSubmitButton.on('click', this.onClickExecute.bind(this));
  this.dropDownLanguageSelect.on('change', this.onChangeServerLanguage.bind(this));
  this.dropDownServerSelect.on('change', this.onChangeServerNumber.bind(this));
  this.resetLanguage();
  this.refreshLanguage();
};

Graveyard.prototype.onChangeServerLanguage = function (e) {
  this.selectedLanguage = this.dropDownLanguageSelect.val();
  this.refreshLanguage();
  this.fetchServerNumbers();
};

Graveyard.prototype.onChangeServerNumber = function (e) {
  this.selectedServer = this.dropDownServerSelect.val();
  this.refreshServer();
};

Graveyard.prototype.onClickExecute = function (e) {
  e.stopPropagation();
  e.preventDefault();
  let serverName = this.dropDownServerSelect.find('option[value="' + this.selectedServer + '"]').html();
  this.loadingIndicator.show();
  let that = this;
  errorBoxDecision(this.loca.LOCA_EXODUS_TRANSFER_QUESTION_TITLE, this.loca.LOCA_EXODUS_TRANSFER_QUESTION.replace('#uniname#', serverName), this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    let data = {
      serverNumber: parseInt(that.selectedServer),
      serverLanguage: that.selectedLanguage,
      _token: that.token
    };
    $.post(that.urlSubmitExodus, data, that.handleSubmitExodusResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

Graveyard.prototype.fetchServerNumbers = function () {
  this.loadingIndicator.show();
  let data = {
    language: this.selectedLanguage
  };
  $.getJSON(this.urlServerIds, data, this.onFetchServerNumbers.bind(this)).done(this.onAjaxDone.bind(this));
};

Graveyard.prototype.checkIsReady = function () {
  let data = {};

  if (this.serverAmount > 0) {
    $.getJSON(this.urlIsReady, data, this.onCheckIsReady.bind(this)).done(this.onAjaxDone.bind(this));
  }
};

Graveyard.prototype.setLanguage = function (language) {
  let languageOld = this.selectedLanguage;
  this.selectedLanguage = language;

  if (this.selectedLanguage !== languageOld) {
    this.resetLanguage();
    this.refreshLanguage();
    this.fetchServerNumbers();
    this.resetServer();
    this.checkIsReady();
  }
};

Graveyard.prototype.setServer = function (number) {
  let serverOld = this.selectedServer;
  this.selectedServer = number;

  if (this.selectedServer !== serverOld) {
    this.resetServer();
    this.refreshServer();
    this.checkIsReady();
  }
};

Graveyard.prototype.refreshLanguage = function () {
  this.dropDownLanguageSelect.find('option').removeAttr('selected');

  if (this.selectedLanguage) {
    this.dropDownLanguageSelect.find('option[value="' + this.selectedLanguage + '"]').attr('selected', 'selected');
    this.dropDownLanguageSelect.val(this.selectedLanguage);
  }
};

Graveyard.prototype.refreshServer = function () {
  this.dropDownServerSelect.find('option').removeAttr('selected');

  if (this.selectedServer) {
    this.dropDownServerSelect.find('option[value="' + this.selectedServer + '"]').attr('selected', 'selected');
  }
};

Graveyard.prototype.resetLanguage = function () {
  this.setLanguage(this.getFirstLanguage());
};

Graveyard.prototype.resetServer = function () {
  this.setServer(this.selectedServer);
};

Graveyard.prototype.getFirstLanguage = function () {
  return this.availableLanguages[0];
};

Graveyard.prototype.onCheckIsReady = function (data) {
  this.isReadyForExodus = data.isReady;

  if (this.isReadyForExodus && this.selectedServer !== 0) {
    this.exodusSubmitButton.removeClass('disabled');
  } else {
    this.exodusSubmitButton.addClass('disabled');
  }
};

Graveyard.prototype.handleSubmitExodusResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';

  if (status === 'success') {
    fadeBox(data.message, false);
    window.location = data.redirectUrl;
  } else {
    this.displayErrors(data);
  }
};

Graveyard.prototype.displayErrors = function (data) {
  // only display the first error
  let error = data.errors[0] || undefined;

  if (error) {
    this.updateToken(data.newAjaxToken);
    fadeBox(error.message, true);
  }
};

Graveyard.prototype.onFetchServerNumbers = function (data) {
  if (data.serverNumbers.length === 0) {
    if (data.serverNumbers.length === 0) {
      this.serverSelection.html('<span id="noServer">' + this.loca.LOCA_EXODUS_NO_SERVER_AVAILABLE + '</span>');
    }

    if (this.isReadyForExodus === false) {
      this.serverSelection.html('<span id="noServer">' + this.loca.LOCA_EXODUS_RESTRICTION_NOT_FULFILLED + '</span>');
    }

    this.exodusSubmitButton.addClass('disabled');
    this.serverAmount = 0;
    this.selectedServer = 0;
    return;
  } else {
    this.serverSelection.html('<select id="serverNumber" type="text" class="og-input" name="serverNumber"></select>');
    this.exodusSubmitButton.removeClass('disabled');
    this.dropDownServerSelect = $('.graveyard #serverNumber');
    this.dropDownServerSelect.on('change', this.onChangeServerNumber.bind(this));
    this.serverAmount = data.serverNumbers.length;
  }

  this.selectedServer = data.serverNumbers[0].number;
  this.serverNumbers = data.serverNumbers;
  var select = this.dropDownServerSelect;

  if (select.prop) {
    var options = select.prop('options');
  } else {
    var options = select.attr('options');
  }

  $('option', select).remove();
  let htmlOptions = '';
  $.each(data.serverNumbers, function (key, server) {
    options[options.length] = new Option(server.name, server.number);
    htmlOptions += '<option value="' + server.number + '">' + server.name + '</option>';
  });
  this.dropDownServerSelect.ogameDropDown('destroy');
  this.dropDownServerSelect.html('');
  this.dropDownServerSelect.html(htmlOptions).ogameDropDown();
};
/**
 * getElementById-Funktion mit Cache
 */
var DOM_GET_ELEMENT_BY_ID_CACHE = [];

function getElementByIdWithCache(uid) {
  if (!DOM_GET_ELEMENT_BY_ID_CACHE[uid]) {
    DOM_GET_ELEMENT_BY_ID_CACHE[uid] = document.getElementById(uid);
  }

  return DOM_GET_ELEMENT_BY_ID_CACHE[uid];
}
/**
 *  returns a formated number like php number_format()
 *
 * @see http://de3.php.net/number_format
 */


function number_format(number, decimals, dec_point, thousands_sep) {
  dec_point = dec_point || LocalizationStrings['decimalPoint'];
  thousands_sep = thousands_sep || LocalizationStrings['thousandSeperator'];
  var exponent = "";
  var numberstr = number.toString();
  var eindex = numberstr.indexOf("e");

  if (eindex > -1) {
    exponent = numberstr.substring(eindex);
    number = parseFloat(numberstr.substring(0, eindex));
  }

  if (decimals != null) {
    var temp = Math.pow(10, decimals);
    number = Math.round(number * temp) / temp;
  }

  var sign = number < 0 ? "-" : "";
  var integer = (number > 0 ? Math.floor(number) : Math.abs(Math.ceil(number))).toString();
  var fractional = number.toString().substring(integer.length + sign.length);
  dec_point = dec_point != null ? dec_point : ".";
  fractional = decimals != null && decimals > 0 || fractional.length > 1 ? dec_point + fractional.substring(1) : "";

  if (decimals != null && decimals > 0) {
    for (i = fractional.length - 1, z = decimals; i < z; ++i) fractional += "0";
  }

  thousands_sep = thousands_sep != dec_point || fractional.length == 0 ? thousands_sep : null;

  if (thousands_sep != null && thousands_sep != "") {
    for (i = integer.length - 3; i > 0; i -= 3) integer = integer.substring(0, i) + thousands_sep + integer.substring(i);
  }

  return sign + integer + fractional + exponent;
}

function gfNumberGetHumanReadable(value, shortForm, precision) {
  value = Math.floor(value);
  shortForm = shortForm || false;
  var unit = '';
  var precision = precision || 3;

  if (shortForm) {
    if (value >= 1000000000000000) {
      unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitBilliard']) ? LocalizationStrings['unitBilliard'] : 'Brd';
      value = value / 1000000000000000;
    } else if (value >= 1000000000000) {
      unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitBillion']) ? LocalizationStrings['unitBillion'] : 'B';
      value = value / 1000000000000;
    } else if (value >= 1000000000) {
      unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitMilliard']) ? LocalizationStrings['unitMilliard'] : 'Mrd';
      value = value / 1000000000;
    } else if (value >= 1000000) {
      unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitMega']) ? LocalizationStrings['unitMega'] : 'Mn';
      value = value / 1000000;
    }
  }

  floorWithPrecision = function (value, precision) {
    return Math.floor(value * Math.pow(10, precision)) / Math.pow(10, precision);
  };

  value = floorWithPrecision(value, precision);

  while (precision >= 0) {
    if (floorWithPrecision(value, precision - 1) != value) {
      break;
    }

    precision = precision - 1;
  }

  return number_format(value, precision, LocalizationStrings['decimalPoint'], LocalizationStrings['thousandSeperator']) + unit;
}

function getNumberFormatShort(value, precision) {
  if (typeof precision == 'undefined') {
    precision = 0;
  }

  value = Math.floor(value);
  var unit = '';

  if (value >= 1000000000000000) {
    unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitBilliard']) ? LocalizationStrings['unitBilliard'] : 'Brd';
    value = value / 1000000000000000;
  } else if (value >= 1000000000000) {
    unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitBillion']) ? LocalizationStrings['unitBillion'] : 'B';
    value = value / 1000000000000;
  } else if (value >= 1000000000) {
    unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitMilliard']) ? LocalizationStrings['unitMilliard'] : 'Mrd';
    value = value / 1000000000;
  } else if (value >= 1000000) {
    unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitMega']) ? LocalizationStrings['unitMega'] : 'Mn';
    value = value / 1000000;
  } else if (value >= 1000) {
    unit = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings['unitKilo']) ? LocalizationStrings['unitKilo'] : 'K';
    value = value / 1000;
  }

  return number_format(value, precision, LocalizationStrings['decimalPoint'], LocalizationStrings['thousandSeperator']) + unit;
}

function createExpireTime(timestamp) {
  var date = new Date();
  timestamp = timestamp * 1000;
  date.setTime(timestamp);
  return date;
}
function initHighscore() {
  function showSubnav($target, immediate) {
    var $all = $('#subnav_fleet, #subnav_lifeform, #subnav_trophies');
    if ($target && $target.length) {
      $all.not($target).stop(true, true).hide();
      if (!$target.is(':visible')) {
        if (immediate) {
          $target.stop(true, true).css('opacity', '').show();
        } else {
          $target.stop(true, true).css('opacity', '').fadeIn(250);
        }
      }
    } else {
      $all.stop(true, true).hide();
    }
  }

  function syncHighscoreUI() {
    var isPlayer = $('#player').hasClass('active');

    // Sync active category button with currentType if set
    var effType = (typeof currentType !== 'undefined' && currentType !== null) ? parseInt(currentType) : null;
    if (effType !== null) {
      $('#typeButtons > a.navButton').removeClass('active');
      if (effType === 8) {
        $('#typeButtons a#lifeform').addClass('active');
      } else if (effType >= 3 && effType <= 7) {
        $('#typeButtons a#fleet').addClass('active');
        $('#subnav_fleet a.subnavButton').removeClass('active');
        var $activeFleetSub = $('#subnav_fleet a.subnavButton[rel="' + effType + '"]');
        if ($activeFleetSub.length > 0) {
          $activeFleetSub.addClass('active');
        } else {
          $('#subnav_fleet a.subnavButton_built').addClass('active');
        }
      } else if (effType === 20 || effType === 21) {
        $('#typeButtons a#honor').addClass('active');
        $('#subnav_trophies a.subnavButton').removeClass('active');
        $('#subnav_trophies a.subnavButton_trophies').addClass('active');
      } else if (effType === 1) {
        $('#typeButtons a#economy').addClass('active');
      } else if (effType === 2) {
        $('#typeButtons a#research').addClass('active');
      } else {
        $('#typeButtons a#points').addClass('active');
      }
    }

    var activeTypeBtn = $('#typeButtons > a.navButton.active');
    var activeTypeId = activeTypeBtn.attr('id');

    if (isPlayer) {
      $('#highscoreContent #typeButtons a#honor').show();
      $('#highscoreContent #typeButtons a#lifeform').show();
      if (activeTypeId === 'fleet') {
        showSubnav($('#subnav_fleet'), true);
        if ($('#subnav_fleet a.subnavButton.active').length === 0) {
          $('#subnav_fleet a.subnavButton_built').addClass('active');
        }
      } else if (activeTypeId === 'lifeform') {
        showSubnav($('#subnav_lifeform'), true);
        if ($('#subnav_lifeform a.subnavButton.active').length === 0) {
          $('#subnav_lifeform a.subnavButton_lf_xp').addClass('active');
        }
      } else if (activeTypeId === 'honor') {
        showSubnav($('#subnav_trophies'), true);
        if ($('#subnav_trophies a.subnavButton.active').length === 0) {
          $('#subnav_trophies a.subnavButton_trophies').addClass('active');
        }
      } else {
        showSubnav(null, true);
      }
    } else {
      showSubnav(null, true);
      $('#highscoreContent #typeButtons a#honor').hide();
      if (activeTypeId === 'honor') {
        $('#typeButtons > a.navButton').removeClass('active');
        $('#typeButtons a#points').addClass('active');
      }
    }
  }

  // Initial UI state
  syncHighscoreUI();

  $("#highscoreContent a.navButton, #highscoreContent a.subnavButton").off('click').on('click', function () {
    var type = $(this).attr('rel');
    var $parent = $(this).parent();
    var searchRelString = "";

    if ($(this).hasClass('stat_filter')) {
      $("#typeButtons > a.navButton").removeClass('active');
      $(this).addClass('active');

      var isPlayer = $('#categoryButtons a#player').hasClass('active');
      if (isPlayer) {
        if ($(this).attr('id') === 'fleet') {
          showSubnav($('#subnav_fleet'), false);
          var $curActive = $("#subnav_fleet a.subnavButton.active");
          if ($curActive.length > 0) {
            type = $curActive.attr('rel');
          } else {
            $('#subnav_fleet a.subnavButton_built').addClass('active');
            type = '5';
          }
        } else if ($(this).attr('id') === 'lifeform') {
          showSubnav($('#subnav_lifeform'), false);
          var $curActiveLf = $("#subnav_lifeform a.subnavButton.active");
          if ($curActiveLf.length === 0) {
            $('#subnav_lifeform a.subnavButton_lf_xp').addClass('active');
          }
          type = '8';
        } else if ($(this).attr('id') === 'honor') {
          showSubnav($('#subnav_trophies'), false);
          $('#subnav_trophies a.subnavButton_trophies').addClass('active');
          type = '20';
        } else {
          showSubnav(null, false);
        }
      } else {
        showSubnav(null, true);
      }
    } else if ($(this).hasClass('subnavButton')) {
      var $subnavContainer = $(this).closest('.subnav');
      $subnavContainer.find('a.subnavButton').removeClass('active');
      $(this).addClass('active');

      if ($subnavContainer.attr('id') === 'subnav_fleet') {
        $("#typeButtons > a.navButton").removeClass('active');
        $("#typeButtons a#fleet").addClass('active');
        showSubnav($('#subnav_fleet'), false);
      } else if ($subnavContainer.attr('id') === 'subnav_lifeform') {
        $("#typeButtons > a.navButton").removeClass('active');
        $("#typeButtons a#lifeform").addClass('active');
        showSubnav($('#subnav_lifeform'), false);
        type = '8';
      } else if ($subnavContainer.attr('id') === 'subnav_trophies') {
        $("#typeButtons > a.navButton").removeClass('active');
        $("#typeButtons a#honor").addClass('active');
        showSubnav($('#subnav_trophies'), false);
        type = $(this).attr('rel') || '21';
      }
    } else if ($parent.attr('id') === 'categoryButtons' || $(this).hasClass('highscoreTabBtn')) {
      $('#categoryButtons > a.active').removeClass('active');
      $(this).addClass('active');

      if ($(this).attr('id') === 'alliance') {
        $('#highscoreContent #typeButtons a#honor').hide();
        showSubnav(null, true);
        if ($('#typeButtons > a.active').attr('id') === 'honor') {
          $("#typeButtons > a.active").removeClass('active');
          $('#typeButtons a#points').addClass('active');
          type = '0';
        } else {
          type = $("#typeButtons > a.active").attr('rel') || '0';
        }
      } else {
        $('#highscoreContent #typeButtons a#honor').show();
        var activeTypeId = $('#typeButtons > a.active').attr('id');
        if (activeTypeId === 'fleet') {
          showSubnav($('#subnav_fleet'), false);
          var $curActive = $("#subnav_fleet a.subnavButton.active");
          type = $curActive.length > 0 ? $curActive.attr('rel') : '5';
        } else if (activeTypeId === 'lifeform') {
          showSubnav($('#subnav_lifeform'), false);
          type = '8';
        } else if (activeTypeId === 'honor') {
          showSubnav($('#subnav_trophies'), false);
          type = '20';
        } else {
          showSubnav(null, false);
          type = $("#typeButtons > a.active").attr('rel') || '0';
        }
      }
    }

    window.currentType = parseInt(type);

    if (searchRelId != null && ($parent.attr('id') == 'typeButtons' || $parent.attr('id') == 'subnav_fleet' || $(this).hasClass('subnavButton'))) {
      searchRelString = "&searchRelId=" + searchRelId;
    }

    var loadingText = (typeof LocalizationStrings !== 'undefined' && LocalizationStrings.loading) ? LocalizationStrings.loading : 'Loading...';
    $('#stat_list_content').html(loadingText);
    var category = $("#categoryButtons > a.active").attr('rel') || '1';
    var url = highscoreContentUrl + '?category=' + category + '&type=' + type + searchRelString;

    if (($parent.attr('id') == 'typeButtons' || $(this).hasClass('subnavButton')) && typeof searchSite !== 'undefined' && typeof site !== 'undefined' && searchSite != site) {
      url = url + "&site=" + site;
    }

    removeTooltip(getTooltipSelector('#highscoreContent #ranks'));
    ajaxSubmit(url, '#send', '#stat_list_content', initHighscoreContent);

    if ($('#categoryButtons > a.active').attr('rel') == 1) {
      $('#highscoreContent .header h2').text(highscoreLoca.playerHighscore);
    } else {
      $('#highscoreContent .header h2').text(highscoreLoca.allianceHighscore);
    }
  }); // scroll to top buttons

  var threshold = $("#ranks").offset().top;
  var scrollToTopButton = $("#scrollToTop");
  $(window).unbind('scroll.highscoreTop').bind('scroll.highscoreTop', function (e) {
    var scrollTop = $(this).scrollTop();

    if (scrollTop > threshold) {
      scrollToTopButton.css('visibility', 'visible');
    } else {
      scrollToTopButton.css('visibility', 'hidden');
    }
  });
  $(document).undelegate('.scrollToTop', 'click').delegate('.scrollToTop', 'click', function () {
    $('html, body').animate({
      scrollTop: 0
    }, 50);
  });
}

function initHighscoreContent() {
  if (userWantsFocus) {
    var $targetRow = (typeof searchPosition !== 'undefined' && $("#position" + searchPosition).length > 0)
      ? $("#position" + searchPosition)
      : $("#ranks tr.myrank");
    if ($targetRow.length > 0) {
      $('html, body').stop(true).animate({
        scrollTop: Math.max(0, $targetRow.offset().top - 200)
      }, 500);
    }
  }

  $(".changeSite").change(function () {
    var value = $(this).val();
    $("#stat_list_content").html('<div class="ajaxLoad">' + LocalizationStrings.loading + '</div>');
    ajaxCall(highscoreContentUrl + '?category=' + currentCategory + '&type=' + currentType + '&page=' + value, '#stat_list_content', initHighscoreContent);
  }); // scroll to top buttons

  var scrollToTopButton = $("#scrollToTop");
  var positionCell = $("#ranks thead .score");

  function positionScrollButton() {
    if (positionCell.length) {
      scrollToTopButton.css('left', positionCell.offset().left);
    }
  }

  positionScrollButton();
  $(window).unbind('resize.highscoreTop').bind('resize.highscoreTop', positionScrollButton);
}
const IPI = {
  config: null,
  loadingIndicator: null,
  highlights: [],
  highlightSteps: [],
  highlightStepIndex: 0,
  ipiCall: (url, callback) => {
    IPI.loadingIndicator.show();
    $.get(url, {}, data => {
      IPI.loadingIndicator.hide();
      const result = JSON.parse(data);
      token = result.newAjaxToken ?? token;

      if (typeof result.success === "undefined" || result.success !== true) {
        if (typeof result.error !== "undefined") {
          fadeBox(result.error, true);
        }

        return;
      }

      callback(result);
    });
  },
  trackTask: taskId => {
    IPI.ipiCall(IPI.config.trackTaskUrl + "&token=" + (token ?? "0") + "&taskId=" + taskId, result => {
      const taskElements = document.querySelectorAll('.ipiTaskItem');
      taskElements.forEach(taskElement => {
        const taskTrackElement = taskElement.querySelector('.ipiTaskItemTrack');
        const currentState = taskElement.getAttribute('data-state') ?? 'none';

        if (parseInt(taskElement.getAttribute('data-taskid')) === taskId) {
          taskElement.setAttribute('data-state', currentState === 'none' ? 'tracked' : 'none');
          taskTrackElement.textContent = currentState === 'none' ? IPI.config.loca.LOCA_IPI_UNTRACK_TASK : IPI.config.loca.LOCA_IPI_TRACK_TASK;
          IPI.showTaskDescription(taskElement);
          return;
        }

        if (currentState === 'tracked') {
          taskElement.setAttribute('data-state', 'none');
          taskTrackElement.textContent = IPI.config.loca.LOCA_IPI_TRACK_TASK;
        }
      });

      if (typeof result.trackedAction !== 'undefined') {
        const actionTitle = result.trackedAction?.title ?? '';
        const actionHighlights = result.trackedAction?.highlights ?? [];
        IPI.updateCurrentAction(actionTitle, actionHighlights);
      }
    });
  },
  collectTask: taskId => {
    IPI.ipiCall(IPI.config.collectTaskUrl + "&token=" + (token ?? "0") + "&taskId=" + taskId, result => {
      IPI.markTaskAsCollected(document.querySelector('.ipiTaskItem[data-taskid="' + taskId + '"]'));

      if (typeof result.unclaimedRewards !== 'undefined') {
        const collectHint = document.querySelector('#ipiOverviewChapters .ipiChapterItem.active .ipiHintCollect');

        if (parseInt(result.unclaimedRewards) > 0) {
          collectHint.textContent = result.unclaimedRewards;
        } else {
          collectHint.remove();
        }
      }

      getAjaxResourcebox();
      fadeBox(result.claimedRewardsRendered ?? '', false);
    });
  },
  collectChapter: chapterId => {
    if (chapterId <= 0) {
      console.error("Invalid ChapterId: " + chapterId);
      return;
    }

    IPI.ipiCall(IPI.config.collectChapterUrl + "&token=" + (token ?? "0") + "&chapterId=" + chapterId, result => {
      const collectChapterElement = document.querySelector('#ipiOverviewChapterRewards .ipiOverviewCollectRewards');
      collectChapterElement.classList.add('disabled');
      collectChapterElement.textContent = IPI.config.loca.LOCA_IPI_CHAPTER_COLLECTED;
      document.querySelectorAll('.ipiTaskItem:not([data-state="collected"])').forEach(IPI.markTaskAsCollected);
      getAjaxResourcebox();
      fadeBox(result.claimedRewardsRendered ?? '', false);
    });
  },
  initIpiLayer: config => {
    IPI.config = config;
    IPI.loadingIndicator = $("#ipiOverviewContent").ogameLoadingIndicator();
    document.querySelectorAll('.ipiOverviewSelectChapter').forEach(linkElement => {
      linkElement.addEventListener('click', event => IPI.loadingIndicator.show());
    });
    const taskItems = document.querySelectorAll('.ipiTaskItem');
    taskItems.forEach(taskItem => {
      const taskId = parseInt(taskItem.getAttribute('data-taskid') ?? 0);
      taskItem.querySelector('.ipiTaskItemTitle')?.addEventListener('click', event => {
        if (taskItem.classList.contains('active')) {
          IPI.hideTaskDescription(taskItem);
          return;
        }

        IPI.showTaskDescription(taskItem);
      });

      if (taskItem.getAttribute('data-state') === 'tracked') {
        IPI.showTaskDescription(taskItem);
      }

      if (taskId === 5001 && taskItem.getAttribute('data-state') !== 'collected') {
        IPI.showTaskDescription(taskItem);
      }

      const trackElement = taskItem.querySelector('.ipiTaskItemTrack');
      trackElement?.addEventListener('click', event => {
        if (IPI.config === null) {
          console.error("IPI Config missing");
          return;
        }

        const state = taskItem.getAttribute('data-state') ?? 'none';

        if (taskId <= 0) {
          console.error("Invalid TaskId: " + taskId);
          return;
        }

        switch (state) {
          case 'none':
          case 'tracked':
            IPI.trackTask(taskId);
            break;

          case 'completed':
            IPI.collectTask(taskId);
        }
      });
      const collectElement = taskItem.querySelector('.ipiOverviewCollectRewards');
      collectElement?.addEventListener('click', event => {
        if (taskItem.getAttribute('data-state') !== 'completed') {
          return;
        }

        IPI.collectTask(taskId);
      });
      const progressElement = taskItem.querySelector('.ipiTaskItemProgress');
      const progress = parseInt(progressElement.getAttribute('data-progress') ?? 0);
      const total = parseInt(progressElement.getAttribute('data-total') ?? 0);

      if (progress > 0 && total > 0 && total >= progress) {
        const progressPercent = progress / total * 100;
        let progressColor = '#5a5716';
        let backgroundColor = 'transparent';

        if (progressPercent >= 100) {
          progressColor = '#4f4f4f';
        }

        progressElement.style.background = `linear-gradient(90deg, ${progressColor} ${progressPercent}%, ${backgroundColor} ${progressPercent}%)`;
      }

      const ipiMenuWrapper = document.querySelector('#ipiMenuWrapper');

      if (ipiMenuWrapper !== null) {
        changeTooltip(ipiMenuWrapper, '');
      }
    });
    const collectChapterElement = document.querySelector('#ipiOverviewChapterRewards .ipiOverviewCollectRewards');
    collectChapterElement.addEventListener('click', event => {
      if (IPI.config === null) {
        console.error("IPI Config missing");
        return;
      }

      if (collectChapterElement.classList.contains('disabled')) {
        return;
      }

      const target = parseInt(collectChapterElement.getAttribute('data-target') ?? 0);

      if (target <= 0) {
        console.error("Invalid ChapterId: " + target);
        return;
      }

      IPI.collectChapter(target);
    });
  },
  showTaskDescription: taskItem => {
    taskItem.classList.add('active');
    const contentElement = taskItem.querySelector('.ipiTaskItemContent');
    $(contentElement).slideDown();
  },
  hideTaskDescription: taskItem => {
    taskItem.classList.remove('active');
    const contentElement = taskItem.querySelector('.ipiTaskItemContent');
    $(contentElement).slideUp();
  },
  markTaskAsCollected: taskElement => {
    const taskTrackElement = taskElement.querySelector('.ipiTaskItemTrack');
    taskElement.setAttribute('data-state', 'collected');
    taskTrackElement.textContent = IPI.config.loca.LOCA_IPI_TASK_COLLECTED;
    const claimTaskRewardsButton = taskElement.querySelector('.ipiTaskItemContentCollect .claimTaskRewards');
    claimTaskRewardsButton.textContent = IPI.config.loca.LOCA_IPI_TASK_COLLECTED;
    claimTaskRewardsButton.classList.add('disabled');
  },
  addHighlight: highlightName => {
    if (typeof highlightName === 'object' && highlightName.length > 0) {
      IPI.highlightSteps = highlightName;
      IPI.highlightStepIndex = 0;
      return IPI.addHighlight(highlightName[IPI.highlightStepIndex]);
    }

    const targets = document.querySelectorAll('.ipiHintable[data-ipi-hint="' + highlightName + '"]');

    if (targets.length <= 0) {
      return false;
    }

    targets.forEach(target => {
      target.classList.add('ipiHintActive');
    });
    return true;
  },
  nextHighlightStep: event => {
    if (IPI.highlightSteps.length <= 0 || IPI.highlightStepIndex >= IPI.highlightSteps.length) {
      return;
    }

    const step = event.target.getAttribute('data-ipi-highlight-step');
    const previousHighlights = document.querySelectorAll('.ipiHintActive[data-ipi-hint="' + step + '"]');

    if (previousHighlights.length <= 0) {
      return;
    }

    previousHighlights.forEach(target => {
      target.classList.remove('ipiHintActive');
    });
    IPI.highlightStepIndex += 1;
    IPI.addHighlight(IPI.highlightSteps[IPI.highlightStepIndex]);
  },
  initIpiHighlights: highlights => {
    IPI.highlights = highlights;
    IPI.refreshHighlights();
    document.querySelectorAll('[data-ipi-highlight-step]').forEach(target => {
      if (target.nodeName.toLowerCase() === 'input') {
        target.addEventListener('change', IPI.nextHighlightStep);
        return;
      }

      target.addEventListener('click', IPI.nextHighlightStep);
    });
  },
  refreshHighlights: () => {
    document.querySelectorAll('.ipiHintable.ipiHintActive').forEach(target => {
      target.classList.remove('ipiHintActive');
    }); //this approach is more friendly to old browsers, since they do not support Array.toReversed yet

    const tmpHighlights = Array.from(IPI.highlights).reverse();

    for (highlight of tmpHighlights) {
      if (typeof highlight === 'object') {
        let highlightAdded = false;
        highlight.forEach(sub => highlightAdded = IPI.addHighlight(sub) || highlightAdded);

        if (highlightAdded === true) {
          break;
        }

        continue;
      }

      if (IPI.addHighlight(highlight) === true) {
        break;
      }
    }
  },
  updateCurrentAction: (title, highlights) => {
    const currentTaskComponent = document.querySelector('#ipimenucomponent .ipiMenuBody');
    const currentTaskFooter = document.querySelector('#ipimenucomponent .ipiMenuFooter');
    currentTaskComponent.textContent = title;

    if (title === '') {
      currentTaskComponent.classList.add('hidden');
      currentTaskFooter.classList.add('hidden');
    } else {
      currentTaskComponent.classList.remove('hidden');
      currentTaskFooter.classList.remove('hidden');
    }

    IPI.highlights = highlights;
    IPI.refreshHighlights();
  },
  initializeMenuContent: ipiMenuConfig => {
    $.ajax({
      url: ipiMenuConfig.ipiMenuContentUrl
    }).done(response => {
      IPI.populateMenuContent(response);
    }).fail(() => {
      fadeBox(result.error, true);
      return false;
    });
    $('.ipiMenuBody').mouseover();
    IPI.initIpiHighlights(ipiMenuConfig.highlights);
  },
  populateMenuContent: content => {
    $('#ipiMenuWrapper').html(content);
  },
  updateMenuContent: content => {
    if (typeof content.unclaimedRewards !== 'undefined') {
      const collectHint = $('#ipimenucomponent .ipiHintCollect');

      if (parseInt(content.unclaimedRewards) > 0) {
        collectHint.textContent = content.unclaimedRewards;
      } else {
        collectHint.remove();
      }
    }

    if (typeof content.trackedAction !== 'undefined') {
      const actionTitle = content.trackedAction?.title ?? '';
      const actionHighlights = content.trackedAction?.highlights ?? [];
      IPI.updateCurrentAction(actionTitle, actionHighlights);
    }
  }
};
window.IPI = IPI;
/**
 * Save the current sort order to the cookie
 *
 * @param string destination
 */
function saveImperiumOrder(destination, isMoon) {
  var typeName = "impSortOrder";

  if (isMoon) {
    typeName = "impSortOrderMoon";
  }

  $.ajax({
    url: saveUrl,
    method: "post",
    dataType: "json",
    data: {
      ajax: 1,
      type: typeName,
      planets: $(destination).sortable('toArray')
    }
  });
}
/**
 * Reset the current sort order
 *
 */


function clearImperiumOrder() {
  $.ajax({
    url: saveUrl,
    method: "post",
    dataType: "json",
    data: {
      ajax: 1,
      type: 'reset'
    },
    success: function (data) {
      if (!data.error) {
        location.reload();
      }
    }
  });
}
/**
 * Generates the summary column for the imperium overview table
 *
 * @see createImperiumHtml()
 * @param array data
 * @return string
 */


function createSummaryHtml(data) {
  // Some variables we use
  var content = '';
  var planet = null;
  var value = 0;
  var i = 0;
  var key = '';
  content = content + '<div class="planetHead">' + '<div class="planetname">' + data.translations.summary + '</div>' + '<div class="planetImg"><img src="/img/icons/7efb2e73ca11d2344bbed43668da10.jpg"/></div>' + '<div class="planetData">' + '<ul>' + '<li class="coords textLeft"></li>' + '<li class="fields textRight"></li>' + '</ul>' + '</div>' + '<div class="clearfloat"></div>' + '</div>'; // Generate the content

  for (group in data.groups) {
    content = content + '<div class="row"></div>' + '<div class="values ' + group + ' group' + group + '">';

    for (i = 0; key = data.groups[group][i]; i++) {
      if (data.translations.planets[key] == null) {
        continue;
      }

      var production = {
        hourly: 0,
        daily: 0,
        weekly: 0
      };

      if (key == 'name') {
        value = data.translations.summary;
      } else {
        value = 0;

        if (group == "research") {
          if (!isNaN(data.planets[0][key])) {
            value = data.planets[0][key];
          }
        } else {
          $.each(data.planets, function () {
            planet = this;

            if (!isNaN(planet[key])) {
              value = value + parseInt(planet[key]);

              if (group == "supply" && !isNaN(planet['production']['hourly'][key - 1])) {
                production.hourly += planet['production']['hourly'][key - 1];
                production.daily += planet['production']['daily'][key - 1];
                production.weekly += planet['production']['weekly'][key - 1];
              }
            }
          });
        }
      }

      if (group == "supply" || group == "station") {
        value = "&#x00F8; " + tsdpkt(round(value / data.planets.length, 1));
      } else if (group == "items") {
        value = "&nbsp;";
      } else {
        value = tsdpkt(value);
      }

      if (group == "supply" && key != "name" && production.hourly > 0) {
        var tooltip = '<table>' + "<tr><td>" + data.translations.production.hourly + ':</td><td style=&quot;text-align: right;&quot;>' + tsdpkt(production.hourly) + "</td></tr>" + "<tr><td>" + data.translations.production.daily + ':</td><td style=&quot;text-align: right;&quot;>' + tsdpkt(production.daily) + "</td></tr>" + "<tr><td>" + data.translations.production.weekly + ':</td><td style=&quot;text-align: right;&quot;>' + tsdpkt(production.weekly) + "</td></tr></table>";
        tooltip = tooltip.replace(/</, "&lt;").replace(/>/, "&gt;");
        content = content + '<div class="tooltipRight ' + key + '" title="' + tooltip + '">' + value + '</div>';
      } else {
        content = content + '<div class="' + key + '">' + value + '</div>';
      }
    }

    content = content + '</div>';
  } // Add the outer div to the output


  content = '<div id="planet0" class="planet summary">' + content + '</div>';
  return content;
}
/**
 * Generates the first header column for the imperium table
 *
 * @see createImerpiumHtml()
 * @param array data
 * @return string
 */


function createHeaderHtml(data) {
  // Some variables we use
  var content = '';
  var i = 0;
  var key = '';
  content = content + '<div id="wrapTL">' + '<div id="tab-left">' + '<a id="planetsTab" href="javascript:void(0);" class="active" title="">' + '<span>' + data.translations['planetsTab'] + '</span>' + '</a>' + '<a id="moonsTab" href="javascript:void(0);" title="" class="">' + '<span>' + data.translations['moonsTab'] + '</span>' + '</a>' + '</div>' + '</div>'; // Generate the content

  for (group in data.groups) {
    content = content + '<div id="' + group + '" class="firstCat headers ' + group + ' headers' + group + '" group="' + group + '">' + '<h3 class="open">' + '<span>' + data.translations.groups[group] + '</span>' + '</h3>' + '<ul class="secondCat ' + group + ' group' + group + '">';

    for (i = 0; key = data.groups[group][i]; i++) {
      if (data.translations.planets[key] == null) {
        continue;
      }

      content += '<li class="' + key + '">';

      if (data.translations.planets[key + '_full'] != data.translations.planets[key]) {
        content += '<span class="tooltipLeft" title="' + data.translations.planets[key + '_full'] + '">' + data.translations.planets[key] + '</span>';
      } else {
        content += '<span>' + data.translations.planets[key] + '</span>';
      }

      content += '</li>';
    }

    content = content + '</ul>' + '</div>';
  } // Add the outer div to the output


  content = '<div id="empireTab">' + '<div class="wrapTab">' + '<div class="tab-part01"></div>' + '<h2>' + data.translations.header + '</h2>' + '<span class="reset"><img src="/img/icons/f805c477d15ae3131b7c39c7d70e48.gif" width="16" height="16"><a href="javascript:void(0);" onClick="clearImperiumOrder(); return false;">' + data.translations.reset + '</a></span>' + '<div class="wrapCorner"></div>' + '<br class="clearfloat"/>' + '</div>' + '</div>' + '<div class="header">' + content + '</div>'; // Return the content

  return content;
}
/**
 * Generates all the planet columns for the imperium overview table
 *
 * @see createImperiumHtml()
 * @param array data
 * @return string
 */


function createPlanetsHtml(data) {
  // Some basic variables we use
  var planet = '';
  var shortname = '';
  var content = '';
  var headerKey = '';
  var newContent = '';
  var i = 0;
  var key = ''; // Iterate over the planets

  $.each(data.planets, function () {
    planet = this;
    content = '';
    headerKey = '';
    shortname = planet.name.length > 13 ? planet.name.substr(0, 11) + '...' : planet.name;
    content += '<div class="planetHead">';

    if (planet.name != shortname) {
      content += '<div class="planetname tooltip" title="' + planet.name + '">' + shortname + '</div>';
    } else {
      content += '<div class="planetname">' + shortname + '</div>';
    }

    if (isMobile) {
      content += '<div class="planetImg"><img class="' + planet.border + '" src="' + planet.image + '"/></div>' + '<div class="planetData">' + '<div class="planetDataTop odd">' + '<ul>' + '<li class="coords textLeft"><a class="dark_highlight_tablet" href="' + planet.coordinatesLink + '" >' + planet.coordinates + '</a></li>' + '<li class="coords">' + '<span class="dark_highlight_tablet energy tooltipRight" title="' + (planet.type == 3 ? planet.diameterTooltip : planet.energyTooltip) + '">' + (planet.type == 3 ? "\u2300: " + planet.diameter : planet.energyDescr + planet.energy) + '</span>' + '</li>' + '</ul>' + '</div>' + '<div class="planetDataTop">' + '<ul class="planet_data_2">' + '<li class="fields textLeft">' + planet.fieldUsed + '/' + planet.fieldMax + '</li>' + '<li class="fields textLeft">' + planet.temperature + '</li>' + '</ul>' + '</div>' + '</div>' + '<div class="clearfloat"></div>' + '</div>';
    } else {
      content += '<div class="planetImg"><img class="' + planet.border + '" src="' + planet.image + '"/></div>' + '<div class="planetData">' + '<div class="planetDataTop odd">' + '<ul>' + '<li class="coords textLeft"><a href="' + planet.coordinatesLink + '" >' + planet.coordinates + '</a></li>' + '<li class="fields textRight">' + planet.fieldUsed + '/' + planet.fieldMax + '</li>' + '</ul>' + '</div>' + '<div class="planetDataTop">' + '<ul>' + '<li class="coords textLeft">' + (planet.type == 3 ? planet.diameterDescr : planet.energyDescr) + '</li>' + '<li class="coords textRight">' + (planet.type == 3 ? planet.diameter : planet.energy) + '</li>' + '</ul>' + '</div>' + '<div class="planetDataBottom odd">' + '<ul>' + '<li class="fields textCenter">' + planet.temperature + '</li>' + '</ul>' + '</div>' + '</div>' + '<div class="clearfloat"></div>' + '</div>';
    } // Generate the content


    for (var group in data.groups) {
      content = content + '<div class="row"></div>' + '<div class="values ' + group + ' group' + group + '">';

      for (i = 0; key = data.groups[group][i]; i++) {
        key = String(key); // We have some special html for this!

        if (planet[key + '_html'] != null) {
          key = key + '_html';
        } // Define the header key


        headerKey = key;

        if (key.substring(key.length - 5) == '_html') {
          headerKey = key.substring(0, key.length - 5);
        }

        content = content + '<div class="' + headerKey + '">' + planet[key] + '</div>';
      }

      content = content + '</div>';
    } // And add the planet to the planetlist


    newContent = newContent + '<div id="planet' + this.id + '" class="planet">' + content + '</div>';
  });
  return newContent;
}
/**
 * Generates the imperium overview table
 *
 * @param string destination
 * @param string loading
 * @param array data
 */


function createImperiumHtml(destination, loading, data, isMoon) {
  // Set width to wrapper
  var planetCount = 0;

  if (typeof data.planets != "undefined") {
    planetCount = data["planets"].length;
  }

  var wrapperWidth = 345 + planetCount * 165;
  $("#mainWrapper").attr("style", "width: " + wrapperWidth + "px"); // Show the loading "screen"

  $(loading).show(); // Lets build up the new content

  var newContent = createHeaderHtml(data) + '<div class="planetWrapper">' + createPlanetsHtml(data) + createSummaryHtml(data) + '</div>' + '<br class="clearfloat"/>'; // Update the destination with the new content

  $(destination).append(newContent); // Finally we need the whole planetlist to be sortable

  $(destination + ' .planetWrapper').sortable({
    start: function () {
      removeTooltip(getTooltipSelector());
    },
    update: function () {
      saveImperiumOrder(destination + ' .planetWrapper', isMoon);
    }
  }).disableSelection(); // Make the groups clickable and load the toggle state

  for (group in data.groups) {
    $(destination + ' .headers' + group).click(function () {
      var selector = destination + ' .group' + $(this).attr('group');
      var selectorHeader = "#" + $(this).attr('group') + " h3";
      $(selector).toggle();
      $(selectorHeader).removeClass('openhover').removeClass('closehover').removeClass('close').removeClass('open');

      if ($(selector).attr('style').toLowerCase().substr(9, 4) == 'none') {
        $(selectorHeader).addClass("close");
        $.cookie('impToggleState' + $(this).attr('group'), '1', {
          expires: 365
        });
      } else {
        $(selectorHeader).addClass("open");
        $.cookie('impToggleState' + $(this).attr('group'), '0', {
          expires: 365
        });
      }
    });
    var cookie = $.cookie('impToggleState' + group);

    if (cookie != null && cookie == '1') {
      $("#" + group + " > h3").removeClass('open');
      $("#" + group + " > h3").addClass('close');
      $(destination + ' .group' + group).toggle();
    }
  } // Hide the loading "screen"


  $(loading).hide();
  var summaryIndex = $.inArray(0, empireOrder);

  if (summaryIndex > -1) {
    $('.planetWrapper .planet:eq(' + summaryIndex + '):not(:last-child)').before($("#planet0"));
  } // Load Tooltips


  initTooltips();
}

function displayMessage(response) {
  // bei Upgrades steht in der response nur 1 oder nichts... nichts was man anzeigen sollte. also nur reload
  location.reload(true); // true == NICHT aus dem Cache ^^
}

function doUpgrade(technologyId, planetId, mode, listId, showSlotWarning) {
  let warning;

  if (planetType === 1) {
    warning = LocalizationStrings.lastSlotWarningMoon;
  } else {
    warning = LocalizationStrings.lastSlotWarningPlanet;
  }

  if (showSlotWarning && lastBuildingSlot.shouldWarnForTechnologyId(technologyId)) {
    errorBoxDecision(LocalizationStrings.attention, warning, LocalizationStrings.yes, LocalizationStrings.no, function () {
      executeBuildAction(technologyId, planetId, mode, listId);
    });
  } else {
    executeBuildAction(technologyId, planetId, mode, listId);
  }
}

function executeBuildAction(technologyId, planetId, mode, listId) {
  if (mode === 1) {
    buildListActionBuild(technologyId, null, null, null, planetId);
  } else if (mode === 3) {
    buildListActionDemolish(technologyId, planetId);
  } else if (mode === 2 && listId) {
    buildListActionCancel(technologyId, listId, planetId);
  }
}

function initEmpire() {
  initConnectionErrorFunction();
  $(".secondCat").each(function () {
    $(this).find('li:last').addClass("catbox-end");
  });
  $('.values').each(function () {
    if (!$(this).hasClass('groupitems')) {
      $(this).find('div:even').addClass('even');
      $(this).find('div:odd').addClass('odd');
      $(this).find('div:last').addClass('box-end');
    }

    if ($(this).children().hasClass('equipment')) {
      $(this).children('.equipment').addClass('box-end');
    }
  });
  $("#settings li:last").addClass("set-end");
  $('.header h3').hover(function () {
    $(this).addClass($(this).attr('class') + 'hover');
  }, function () {
    $(this).removeClass('openhover').removeClass('closehover');
  });
  $('.header h3').click(function () {
    $(this).removeClass('openhover').removeClass('closehover');
    var actualClass = $(this).attr('class');

    if (actualClass == "open") {
      $(this).addClass("close");
    } else {
      $(this).addClass("open");
    }

    $(this).removeClass(actualClass);
  });
  $(".planet").hover(function () {
    $(this).addClass("move");
  }, function () {
    $(this).removeClass("move");
  });
  $('.values div img').hover(function () {
    $(this).addClass('imghover');
  }, function () {
    $(this).removeClass('imghover');
  });
  $("#planetsTab").click(function () {
    window.location.href = empireUrl + "&planetType=0";
  });

  if (moonCount > 0) {
    $("#moonsTab").click(function () {
      window.location.href = empireUrl + "&planetType=1";
    });
  } else {
    $("#moonsTab").addClass('nomoons');
  }

  if (planetType == 1) {
    $("#planetsTab").removeClass('active');
    $("#moonsTab").addClass('active');
  }

  initBuffBarEmpire();
}

function initBuffBarEmpire() {
  $('.empireItems').removeClass('hidden');
}

function changeSetting(key, value, success, error, showError) {
  $.ajax({
    type: 'POST',
    url: changeSettingsLink,
    dataType: 'json',
    data: {
      _token: changeSettingsToken,
      key: key,
      value: value
    },
    success: function (data) {
      changeSettingsToken = data.newToken;

      if (data.message.length > 0) {
        fadeBox(data.message, data.error);
      }

      if (!data.error && typeof success == 'function') {
        success();
      } else if (data.error && typeof error == 'function') {
        error();
      }
    },
    error: function (data) {
      if (typeof showError == 'undefined' || showError) {
        fadeBox(LocalizationStrings['error'], true);
      }

      if (data.error && typeof error == 'function') {
        error();
      }
    }
  });
}

function getOverlayText($thisObj) {
  var question = '';
  if ($thisObj.hasClass('building')) {
    question = typeof questionbuilding !== 'undefined' ? questionbuilding : (window.questionbuilding || '');
  } else if ($thisObj.hasClass('lfbuilding')) {
    question = typeof questionlfbuilding !== 'undefined' ? questionlfbuilding : (window.questionlfbuilding || '');
  } else if ($thisObj.hasClass('ship')) {
    question = typeof questionship !== 'undefined' ? questionship : (window.questionship || '');
  } else if ($thisObj.hasClass('shipextended')) {
    question = typeof questionshipextended !== 'undefined' ? questionshipextended : (window.questionshipextended || '');
  } else if ($thisObj.hasClass('research')) {
    question = typeof questionresearch !== 'undefined' ? questionresearch : (window.questionresearch || '');
  } else if ($thisObj.hasClass('lfresearch')) {
    question = typeof questionlfresearch !== 'undefined' ? questionlfresearch : (window.questionlfresearch || '');
  }
  return question;
}

function getFastBuildPrice($thisObj) {
  if ($thisObj && $thisObj.attr('data-dm-cost')) {
    var attrCost = parseInt($thisObj.attr('data-dm-cost'), 10);
    if (!isNaN(attrCost)) {
      return attrCost;
    }
  }

  if ($thisObj.hasClass('building')) {
    return typeof pricebuilding !== 'undefined' ? pricebuilding : (window.pricebuilding || window.priceBuilding || 0);
  } else if ($thisObj.hasClass('lfbuilding')) {
    return typeof pricelfbuilding !== 'undefined' ? pricelfbuilding : (window.pricelfbuilding || 0);
  } else if ($thisObj.hasClass('research')) {
    return typeof priceresearch !== 'undefined' ? priceresearch : (window.priceresearch || window.priceResearch || 0);
  } else if ($thisObj.hasClass('lfresearch')) {
    return typeof pricelfresearch !== 'undefined' ? pricelfresearch : (window.pricelfresearch || 0);
  } else if ($thisObj.hasClass('ship')) {
    return typeof priceship !== 'undefined' ? priceship : (window.priceship || window.priceShips || 0);
  } else if ($thisObj.hasClass('shipextended')) {
    return typeof priceshipextended !== 'undefined' ? priceshipextended : (window.priceshipextended || 0);
  }
  return 0;
}

function getRedirectLink(params) {
  var finalParams = {};

  if (params != undefined) {
    for (var key in params) {
      finalParams[key] = params[key];
    }

    return $.param.fragment($.param.querystring(window.location.href, finalParams), {}); //Return witch anchor and added params
  } else {
    return window.location.href.split('#')[0]; //return url without anchor
  }
}

