function FleetHelper(cfg) {
  // player specific ship data
  this.shipsData = cfg.shipsData; // game constants

  this.COLONIZATION_ENABLED = cfg.COLONIZATION_ENABLED;
  this.MAX_NUMBER_OF_PLANETS = cfg.MAX_NUMBER_OF_PLANETS;
  this.PLAYER_ID_LEGOR = cfg.PLAYER_ID_LEGOR;
  this.PLAYER_ID_SPACE = cfg.PLAYER_ID_SPACE; // mission constants

  this.MISSION_NONE = cfg.missions.MISSION_NONE;
  this.MISSION_ATTACK = cfg.missions.MISSION_ATTACK;
  this.MISSION_UNIONATTACK = cfg.missions.MISSION_UNIONATTACK;
  this.MISSION_TRANSPORT = cfg.missions.MISSION_TRANSPORT;
  this.MISSION_DEPLOY = cfg.missions.MISSION_DEPLOY;
  this.MISSION_HOLD = cfg.missions.MISSION_HOLD;
  this.MISSION_ESPIONAGE = cfg.missions.MISSION_ESPIONAGE;
  this.MISSION_COLONIZE = cfg.missions.MISSION_COLONIZE;
  this.MISSION_RECYCLE = cfg.missions.MISSION_RECYCLE;
  this.MISSION_DESTROY = cfg.missions.MISSION_DESTROY;
  this.MISSION_MISSILEATTACK = cfg.missions.MISSION_MISSILEATTACK;
  this.MISSION_EXPEDITION = cfg.missions.MISSION_EXPEDITION; // galaxy related constants

  this.DONUT_GALAXY = cfg.DONUT_GALAXY;
  this.DONUT_SYSTEM = cfg.DONUT_SYSTEM;
  this.MAX_GALAXY = cfg.MAX_GALAXY;
  this.MAX_SYSTEM = cfg.MAX_SYSTEM;
  this.MAX_POSITION = cfg.MAX_POSITION;
  this.EXPEDITION_POSITION = cfg.EXPEDITION_POSITION; // fleet related constants

  this.SPEEDFAKTOR_FLEET_PEACEFUL = cfg.SPEEDFAKTOR_FLEET_PEACEFUL;
  this.SPEEDFAKTOR_FLEET_WAR = cfg.SPEEDFAKTOR_FLEET_WAR;
  this.SPEEDFAKTOR_FLEET_HOLDING = cfg.SPEEDFAKTOR_FLEET_HOLDING;
  this.FLEET_DEUTERIUM_SAVE_FACTOR = cfg.FLEET_DEUTERIUM_SAVE_FACTOR; // target types

  this.PLANETTYPE_PLANET = cfg.PLANETTYPE_PLANET;
  this.PLANETTYPE_DEBRIS = cfg.PLANETTYPE_DEBRIS;
  this.PLANETTYPE_MOON = cfg.PLANETTYPE_MOON;
}

FleetHelper.prototype.isPlayerSpace = function (playerId) {
  return playerId === this.PLAYER_ID_SPACE;
};

FleetHelper.prototype.isPlayerLegor = function (playerId) {
  return playerId === this.PLAYER_ID_LEGOR;
};

FleetHelper.prototype.calcDistance = function (from, to, emptySystems, inactiveSystems) {
  let diffGalaxy = Math.abs(from.galaxy - to.galaxy);
  let diffSystem = Math.abs(from.system - to.system);
  let diffPlanet = Math.abs(from.position - to.position);

  if (diffGalaxy != 0) {
    let diff2 = Math.abs(diffGalaxy - this.MAX_GALAXY);

    if (this.DONUT_GALAXY == 1 && diff2 < diffGalaxy) {
      return diff2 * 20000;
    } else {
      return diffGalaxy * 20000;
    }
  } else if (diffSystem != 0) {
    let diff2 = Math.abs(diffSystem - this.MAX_SYSTEM);
    let deltaSystem = 0;

    if (this.DONUT_SYSTEM == 1 && diff2 < diffSystem) {
      deltaSystem = diff2;
    } else {
      deltaSystem = diffSystem;
    }

    deltaSystem = Math.max(deltaSystem - emptySystems - inactiveSystems, 1);
    return deltaSystem * 5 * 19 + 2700;
  } else if (diffPlanet != 0) {
    return diffPlanet * 5 + 1000;
  } else {
    return 5;
  }
};

FleetHelper.prototype.getFleetSpeedFaktor = function (mission) {
  let peaceful = [this.MISSION_TRANSPORT, this.MISSION_DEPLOY, this.MISSION_COLONIZE, this.MISSION_EXPEDITION];
  let war = [this.MISSION_ATTACK, this.MISSION_UNIONATTACK, this.MISSION_ESPIONAGE, this.MISSION_RECYCLE, this.MISSION_DESTROY, this.MISSION_MISSILEATTACK];
  let holding = [this.MISSION_HOLD];
  if (peaceful.includes(mission)) return this.SPEEDFAKTOR_FLEET_PEACEFUL; else if (war.includes(mission)) return this.SPEEDFAKTOR_FLEET_WAR; else if (holding.includes(mission)) return this.SPEEDFAKTOR_FLEET_HOLDING; else return 0;
};

FleetHelper.prototype.calcDuration = function (distance, maxSpeed, speedPercent, mission) {
  mission = mission || this.MISSION_NONE;
  return Math.max(Math.round((35000 / speedPercent * Math.sqrt(distance * 10 / maxSpeed) + 10) / this.getFleetSpeedFaktor(mission)), 1);
};

FleetHelper.prototype.calcConsumption = function (ships, distance, speedPercent, holdingTime, mission) {
  mission = mission || this.MISSION_NONE;
  let that = this;
  let consumption = 0;
  let holdingCosts = 0;
  let shipIds = ships.map(function (ship) {
    return ship.id;
  });
  let maxSpeed = this.getMaxSpeed(shipIds);
  let duration = this.calcDuration(distance, maxSpeed, speedPercent, mission);
  let speedValue = Math.max(0.5, duration * this.getFleetSpeedFaktor(mission) - 10);
  ships.forEach(function (ship) {
    if (ship.number) {
      let shipData = that.getShipData(ship.id);
      let shipSpeedValue = 35000 / speedValue * Math.sqrt(distance * 10 / shipData.speed);
      holdingCosts += shipData.fuelConsumption * ship.number * holdingTime;
      consumption += Math.max(shipData.fuelConsumption * ship.number * distance / 35000 * (shipSpeedValue / 10 + 1) * (shipSpeedValue / 10 + 1), 1);
    }
  });
  consumption = Math.round(consumption);
  consumption += holdingTime > 0 ? Math.max(Math.floor(holdingCosts / 10), 1) : 0;
  return consumption;
};

FleetHelper.prototype.calcCargoCapacity = function (shipId, number) {
  let shipData = this.getShipData(shipId);
  return Math.floor(shipData.baseCargoCapacity * number);
};

FleetHelper.prototype.calcFuelCapacity = function (shipId, number) {
  let shipData = this.getShipData(shipId);
  return shipData.baseFuelCapacity * number;
};

FleetHelper.prototype.getMaxSpeed = function (shipIds) {
  let that = this;
  let speeds = [];
  shipIds.forEach(function (shipId) {
    let shipData = that.getShipData(shipId);
    if (shipData && shipData.speed) speeds.push(shipData.speed);
  });
  let maxSpeed = speeds.reduce(function (a, b) {
    return Math.min(a, b);
  }, 1000000000);
  return maxSpeed;
};

FleetHelper.prototype.getShipData = function (shipId) {
  // shipsData is undefined when you switch to fast
  // the Planets (Target Planet)
  if (typeof this.shipsData === 'undefined') return null;
  return this.shipsData[shipId];
};

FleetHelper.prototype.isAggressiveMission = function (mission) {
  switch (mission) {
    case this.MISSION_ATTACK:
    case this.MISSION_UNIONATTACK:
    case this.MISSION_ESPIONAGE:
    case this.MISSION_DESTROY:
      return true;
  }

  return false;
};

FleetHelper.prototype.isMissionValid = function (mission) {
  switch (mission) {
    case this.MISSION_ATTACK:
    case this.MISSION_UNIONATTACK:
    case this.MISSION_TRANSPORT:
    case this.MISSION_DEPLOY:
    case this.MISSION_HOLD:
    case this.MISSION_ESPIONAGE:
    case this.MISSION_COLONIZE:
    case this.MISSION_RECYCLE:
    case this.MISSION_DESTROY:
    case this.MISSION_MISSILEATTACK:
    case this.MISSION_EXPEDITION:
      return true;
  }

  return false;
};
var cancelProduction_id;
var production_listid;

function cancelProduction(id, listid, question) {
  cancelProduction_id = id;
  production_listid = listid;
  errorBoxDecision(loca.LOCA_ALL_NETWORK_ATTENTION, "" + question + "", loca.LOCA_ALL_YES, loca.LOCA_ALL_NO, cancelProductionStart);
}

function cancelProductionStart() {
  window.location.replace(urlCancleBuilding + '&techid=' + cancelProduction_id + '&listid=' + production_listid);
}
function submitOnKey(keyCode) {
  selectShipsPerFleet("0");

  if (keyCode === 'ArrowLeft') {
    system = system > 1 ? parseInt(system) - 1 : maxSystems;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  } else if (keyCode === 'ArrowRight') {
    system = system < maxSystems ? parseInt(system) + 1 : 1;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  } else if (keyCode === 'ArrowDown') {
    galaxy = galaxy > 1 ? parseInt(galaxy) - 1 : maxGalaxies;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  } else if (keyCode === 'ArrowUp') {
    galaxy = galaxy < maxGalaxies ? parseInt(galaxy) + 1 : 1;

    if (isMobile) {
      loadContent(galaxy, system);
    } else {
      loadContentNew(galaxy, system);
    }
  }
}

function keyevent(ev) {
  let keyCode;
  let focusElement = $(":focus");

  if (focusElement.closest('.ui-dialog').length) {
    return true;
  }

  if (focusElement.closest('.chat_box_textarea').length) {
    return true;
  }

  if (ev) {
    keyCode = ev.key;
  } else {
    return true;
  }

  submitOnKey(keyCode);
}

function launchMissiles(response) {
  var data = $.parseJSON(response);
  token = data.newAjaxToken;
  updateOverlayToken('phalanxSystemDialog', data.newAjaxToken);
  updateOverlayToken('phalanxDialog', data.newAjaxToken);

  if (data["status"]) {
    $("#missileValue").html(formatGalaxyCounter(data["rockets"])).attr('title', tsdpkt(data["rockets"]));
    getAjaxEventbox();
  }

  errorBoxAsArray(data["errorbox"]);
  $("#rocketattack").closest('.ui-dialog-content').remove();
}

function movePlanet(url, data, reloadPage) {
  function movePlanetExecute() {
    $.post(url, data, function (res) {
      if (res.error == '') {
        fadeBox(galaxyLoca.reservationSuccess, false);
        setTimeout('reload_page("' + reloadPage + '")', 3000);
      } else {
        fadeBox(res.error, true);
      }
    }, "json");
  }

  errorBoxDecision(galaxyLoca.questionTitle, galaxyLoca.question, LocalizationStrings.yes, LocalizationStrings.no, movePlanetExecute);
}

function discoverPlanet(url, data, success = () => { }) {
  const discover = () => {
    $.post(url, data, function (res) {
      token = res.newAjaxToken;

      if (typeof res.response.success !== 'undefined' && res.response.success === true) {
        getAjaxEventbox();
        success();
        getAjaxResourcebox();
      }

      displayMiniFleetMessage(res.response);
      const discoveryIcons = Array.from(document.getElementsByClassName('planetDiscover'));
      discoveryIcons.forEach(icon => {
        if (icon.classList.contains('position' + res.response.coordinates.position)) {
          return;
        }

        if (res.response.discovery.canSendDiscovery !== true) {
          $(icon).replaceWith(`
                        <div class="planetDiscoverIcons planetDiscoverUnavailable tooltip icon js_hideTipOnMobile"
                            title="${res.response.discovery.canSendDiscovery}">
                        </div>
                    `);
          return;
        }

        const titleText = galaxyLoca.discoverySend + " " + res.response.discovery.discoveryCount;
        icon.title = titleText;
        changeTooltip(icon, titleText);
      });
      const targetIcon = $('.planetDiscover.position' + res.response.coordinates.position);
      targetIcon.replaceWith(`<div class="planetDiscoverIcons planetDiscoverUnavailable tooltip icon js_hideTipOnMobile"
                    title="${galaxyLoca.discoveryUnderway}">
                </div>`);
      document.getElementById('galaxyHeaderDiscoveryCount').innerHTML = res.response.discovery.galaxyHeader.LOCA_GALAXY_LIFEFORM_DISCOVERY_COUNT;
    }, "json");
  };

  if (showDiscoveryWarning) {
    errorBoxDecision(galaxyLoca.discoverQuestionTitle, galaxyLoca.discoverQuestionText, LocalizationStrings.yes, LocalizationStrings.no, discover);
  } else {
    discover();
  }
}

let sendingSystemDiscoveryMission = false;

function sendSystemDiscoveryMission() {
  if (typeof sendDiscoverSystemUrl === 'undefined' || !sendDiscoverSystemUrl) {
    return;
  }

  if (typeof galaxy === 'undefined' || !galaxy) {
    return;
  }

  if (typeof system === 'undefined' || !system) {
    return;
  }

  if (sendingSystemDiscoveryMission) {
    return;
  }

  sendingSystemDiscoveryMission = true;
  var csrfToken = (typeof token !== 'undefined' && token) ? token : $('meta[name="csrf-token"]').attr('content');
  $.ajax({
    url: sendDiscoverSystemUrl,
    data: {
      galaxy: galaxy,
      system: system,
      _token: csrfToken
    },
    type: "POST",
    dataType: "json",
    success: function (res) {
      if (res.newAjaxToken) {
        token = res.newAjaxToken;
        window.token = res.newAjaxToken;
        $('meta[name="csrf-token"]').attr('content', res.newAjaxToken);
      }

      if (res.response && res.response.success) {
        getAjaxEventbox();
        getAjaxResourcebox();
        res.response.sentToCoordinates.map(coords => {
          const symbolSelector = '#ownFleetStatus_' + coords.position + '_1';
          $(symbolSelector).attr('title', galaxyLoca.fleetUnderway).addClass('fleetNeutral').addClass('tooltip');
          const targetIcon = $('.planetDiscover.position' + coords.position);
          targetIcon.replaceWith(`
                        <div class="planetDiscoverIcons planetDiscoverUnavailable tooltip icon js_hideTipOnMobile"
                            title="${galaxyLoca.discoveryUnderway}">
                        </div>
                    `);
        });
        if (res.response.discoveryCount !== undefined) {
          $('#galaxyHeaderDiscoveryCount').text((galaxyLoca.discoveriesLabel || 'Découvertes') + ': ' + res.response.discoveryCount + '/50');
          if (window.galaxySystemState) {
            window.galaxySystemState.discoveryCount = res.response.discoveryCount;
            window.galaxySystemState.canSendSystemDiscovery = !!res.response.canSendSystemDiscovery;
            updateGalaxySystemButtons(window.galaxySystemState);
          }
        }
        if (res.response.slots !== undefined) {
          $("#slotUsed").html(formatGalaxyCounter(res.response.slots)).attr('title', tsdpkt(res.response.slots));
        }
        addToTable(res.response.message, 'success');
        fadeBox(res.response.message, false);
      } else if (res.response && res.response.message) {
        fadeBox(res.response.message, true);
      }

      sendingSystemDiscoveryMission = false;
    },
    error: function () {
      sendingSystemDiscoveryMission = false;
    }
  });
}

function addToTable(strDataResult, strClass, shipCount) {
  let text = strDataResult.message || strDataResult;

  if (shipCount != null) {
    text += " (" + tsdpkt(shipCount) + ") " + LocalizationStrings.ok;
  }

  if (isMobile) {
    fadeBox(text, strClass != "success");
    return;
  }

  let currentTime = new Date();
  let id = 'fleetstatus' + currentTime.getTime();
  let idHtml = 'id="' + id + '"';
  let myClass = 'class="' + strClass + '"';
  let div = '<div ' + idHtml + ' ' + myClass + '>' + text + '</div>';

  if ($('#fleetstatusrow').has('div').length) {
    $('#fleetstatusrow').empty();
  }

  $(div).prependTo('#fleetstatusrow').fadeOut(3000, function () {
    $(this).remove();
  });
}

function formatGalaxyCounter(value) {
  var numericValue = Number(value);
  if (!Number.isFinite(numericValue)) {
    return value;
  }

  numericValue = Math.floor(numericValue);
  if (numericValue >= 1000000) {
    return gfNumberGetHumanReadable(numericValue, true, 2);
  }
  if (numericValue >= 10000) {
    return Math.floor(numericValue / 1000) + 'K';
  }

  return tsdpkt(numericValue);
}

window.formatGalaxyCounter = formatGalaxyCounter;

function setShips(ship, count) {
  var e = document.getElementById(ship);

  if (e !== null) {
    e.innerHTML = count;
  }
}

function renderContentGalaxy(json) {
  token = json.token || json.newAjaxToken || (typeof token !== 'undefined' ? token : $('meta[name="csrf-token"]').attr('content'));
  window.token = token;
  window.galaxySystemState = json.system || null;
  updateOverlayToken('phalanxSystemDialog', token);
  updateOverlayToken('phalanxDialog', token);
  updateGalaxySystemButtons(json.system);
  toGalaxyLink = json.system.toGalaxyLink;
  $('#amountColonized').html(json.system.slotsColonized);
  $('#probeValue').html(formatGalaxyCounter(json.system.availableProbes)).attr('title', tsdpkt(json.system.availableProbes));
  $('#recyclerValue').html(formatGalaxyCounter(json.system.availableRecyclers)).attr('title', tsdpkt(json.system.availableRecyclers));
  $('#missileValue').html(formatGalaxyCounter(json.system.availableMissiles)).attr('title', tsdpkt(json.system.availableMissiles));
  $('#slotUsed').html(formatGalaxyCounter(json.system.usedFleetSlots)).attr('title', tsdpkt(json.system.usedFleetSlots));
  $('#slotValue').html(formatGalaxyCounter(json.system.maximumFleetSlots)).attr('title', tsdpkt(json.system.maximumFleetSlots));
  $("input#galaxy_input").val(json.system.galaxy);
  $("input#system_input").val(json.system.system);
  canSwitchGalaxy = json.system.canSwitchGalaxy;
  $.each(json.filterSettings, function (key, value) {
    if (value) {
      $(`#filterCell #${key}`).addClass('filter_active');
    }
  });

  if (!canSwitchGalaxy) {
    fadeBox(notEnoughDeuteriumMessage, true);
  }

  if (preserveSystemOnPlanetChange) {
    $(".planetlink, .moonlink").querystring({
      galaxy: json.system.galaxy,
      system: json.system.system
    });
  }

  $('#expeditionDebris').remove();
  $('#galaxyRow17planet').remove();
  $('#galaxyRow17debris').remove();
  if (Array.isArray(buildListCountdowns)) {
    buildListCountdowns.forEach(function (countdownObject) {
      if (countdownObject && typeof countdownObject.getTimer !== 'undefined' && typeof timerHandler !== 'undefined' && typeof timerHandler.removeCallback === 'function') {
        timerHandler.removeCallback(countdownObject.getTimer);
      }
    });
  }
  buildListCountdowns = [];

  for (const galaxyContentObject of json.system.galaxyContent) {
    clearPosition(galaxyContentObject.position);

    if (galaxyContentObject.position === 16) {
      $("#expeditionDebrisSlotDebrisContainer").append(`
                <div id="expeditionDebris" class="name float_left tooltipRel tooltipClose tooltipRight js_hideTipOnMobile js_bday_debris tpd-hideOnClickOutside" rel="debris16">
                    <div style="position: relative;width: 30px;height: 30px;display: inline-block;">
                        <img class="float_left" src="/img/icons/fa3e396b8af2ae31e28ef3b44eca91.gif" width="30" height="30"/>
                        ${addFleetContainer(galaxyContentObject.position, galaxyContentObject.planets.planetType)}
                    </div>
                </div>
            `);
      $("#expeditionDebris").append(getDebrisTooltip(galaxyContentObject.planets, galaxyContentObject, json.system));
      getFleetIcon(galaxyContentObject.planets.fleet, galaxyContentObject.position, galaxyContentObject.planets.planetType);
      continue;
    }

    if (galaxyContentObject.position === 17) {
      renderEventSpaceObjects(galaxyContentObject, json.system);
      continue;
    }

    $("#galaxyRow" + galaxyContentObject.position).addClass(galaxyContentObject.positionFilters);

    if (galaxyContentObject.planets.length > 0) {
      let shouldLoadPlayerToo = false;

      for (const planet of galaxyContentObject.planets) {
        switch (planet.planetType) {
          case 1:
            renderPlanet(galaxyContentObject, planet, json.system);
            shouldLoadPlayerToo = true;
            break;

          case 2:
            renderDebris(galaxyContentObject, planet, json.system);
            break;

          case 3:
            renderMoon(galaxyContentObject, planet, json.system);
            shouldLoadPlayerToo = true;
            break;
        }
      }

      if (shouldLoadPlayerToo) {
        renderPlayer(galaxyContentObject, json.system);
        colorNumberInFrontOfFriendsPlanet(galaxyContentObject);
        renderPhalanx(galaxyContentObject);
        renderAlliance(galaxyContentObject, json.system);
        renderActions(galaxyContentObject, json.system);
      } else {
        renderEmptySlot(galaxyContentObject, json.system, json.reservedPositions);
      }
    } else {
      renderEmptySlot(galaxyContentObject, json.system, json.reservedPositions);
    }
  }

  $("#galaxyLoading").hide();
  inProgress = false;

  if (typeof IPI !== 'undefined') {
    IPI.refreshHighlights();
  }
}

function renderPlanet(galaxyContentObject, planet, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName").html(`<span class="${galaxyContentObject.player.isBuddy ? "status_abbr_buddy" : ''}">${planet.planetName}</span>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellPlanet").html(`<a href="javascript: void(0);" onclick="${getEspionageMission(galaxyContentObject, planet, systemData)}"><div class="microplanet"></div></a>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellPlanet .microplanet").addClass(planet.imageInformation).append(getActivityStar(planet.activity)).append(addFleetContainer(galaxyContentObject.position, planet.planetType)).append(getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType)).attr('data-planet-id', planet.planetId).addClass('planetTooltip tooltipRel tooltipPersistent tooltipClose tooltipRight js_hideTipOnMobile').attr('rel', 'planet' + galaxyContentObject.position).append(getPlanetTooltip(planet, galaxyContentObject, systemData));
}

function renderDebris(galaxyContentObject, planet, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellDebris").html(`<a href="javascript: void(0);"><div class="microdebris ${planet.imageInformation}"></div></a>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellDebris .microdebris").append(addFleetContainer(galaxyContentObject.position, planet.planetType)).append(getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType)).attr('rel', 'debris' + galaxyContentObject.position).addClass("tooltipRel tooltipClose tooltipRight js_hideTipOnMobile").append(getDebrisTooltip(planet, galaxyContentObject, systemData));
}

function renderMoon(galaxyContentObject, planet, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellMoon").html(`<a href="javascript: void(0);" onclick="${getEspionageMission(galaxyContentObject, planet, systemData)}"><div class="micromoon ${planet.imageInformation}"></div></a>`);
  $("#galaxyRow" + galaxyContentObject.position + " .cellMoon .micromoon").append(getActivityStar(planet.activity)).append(addFleetContainer(galaxyContentObject.position, planet.planetType)).append(getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType)).attr('data-moon-id', planet.planetId).attr('rel', 'moon' + galaxyContentObject.position).addClass("tooltipRel tooltipClose tooltipRight js_hideTipOnMobile").append(getMoonTooltip(planet, galaxyContentObject, systemData));
}

function renderPlayer(galaxyContentObject, systemData) {
  let {
    player
  } = galaxyContentObject;

  if (player && player.playerId !== 99999) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellPlayerName").html(getPlayerName(galaxyContentObject, systemData));
  }
}

function colorNumberInFrontOfFriendsPlanet(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;

  if (player.isBuddy) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellPosition").addClass('status_abbr_buddy');
  }
}

function renderEmptySlot(galaxyContentObject, systemData, reservedPlanets) {
  if (galaxyContentObject.availableMissions) {
    let planetNameCell = $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName");
    planetNameCell.html('');
    let reservedPlanet = reservedPlanets[galaxyContentObject.position];

    if (reservedPlanet && reservedPlanet.isReserved && parseInt(reservedPlanet.user_id) === systemData.playerId) {
      planetNameCell.append(`
                <span class="planetMoveGalaxyCooldown" id="cooldown-${galaxyContentObject.position}">
                    ${loca.LOCA_ALL_AJAXLOAD}
                </span>
            `);
      buildListCountdowns.push(new SimpleCountdownTimer(`#cooldown-${galaxyContentObject.position}`, reservedPlanet.cooldown, toGalaxyLink));
    }

    renderEmptySlotActions(galaxyContentObject, systemData);
  }
}

function renderPhalanx(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;

  if (player && galaxyContentObject.actions.canPhalanx) {
    if (galaxyContentObject.actions.phalanxInactive) {
      // Show inactive phalanx with tooltip
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName").append(`<div class="tooltip js_hideTipOnMobile phalanxInctive" title="${galaxyContentObject.actions.phalanxInactiveReason}"></div>`);
    } else {
      // Show active phalanx with click handler
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName").append('<a class="phalanxlink" href="javascript:void(0);"></a>');
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName .phalanxlink").append(`<div class="tooltip js_hideTipOnMobile phalanxActive"></div>`).attr('title', 'Use phalanx');

      // Add onclick handler for phalanx scan
      $("#galaxyRow" + galaxyContentObject.position + " .cellPlanetName .phalanxlink").on('click', function (e) {
        e.preventDefault();
        scanWithPhalanx(galaxyContentObject.galaxy, galaxyContentObject.system, galaxyContentObject.position);
      });
    }
  }
}

function renderAlliance(galaxyContentObject, systemData) {
  let {
    player
  } = galaxyContentObject;

  if (player.allianceId) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellAlliance").html(`
                <span
                class="${player.isAllianceMember ? "status_abbr_ally_own" : ""} tooltipRel tooltipClose tooltipRight js_hideTipOnMobile"
                rel="alliance${player.allianceId}">
                    ${player.allianceTag} ${getAllianceTooltip(galaxyContentObject, systemData)}
                </span>
            `);
  }
}

function renderActions(galaxyContentObject, systemData) {
  if (systemData.playerId !== galaxyContentObject.player.playerId) {
    $("#galaxyRow" + galaxyContentObject.position + " .cellAction").html(`${getActions(galaxyContentObject, systemData)}`);
  } else {
    let result = `
        ${getDiscoveryLinkIcon(galaxyContentObject)}
        ${`<div class="emptyAction"></div>`}
        ${`<div class="emptyAction"></div>`}
        ${`<div class="emptyAction"></div>`}
        ${`<div class="emptyAction"></div>`}
       `;
    $("#galaxyRow" + galaxyContentObject.position + " .cellAction").html(getDiscoveryLinkIcon(galaxyContentObject)).html(`${result}`);
  }
}

function renderEmptySlotActions(galaxyContentObject, systemData) {
  $("#galaxyRow" + galaxyContentObject.position + " .cellAction").html(`${getEmptySlotActions(galaxyContentObject, systemData)}`);
}

function getPlayerName(galaxyContentObject, systemData) {
  let {
    player
  } = galaxyContentObject;
  let playerName = "";

  if (player.rank && player.rank.hasRank) {
    playerName = `<span class="honorRank ${player.rank.rankClass} tooltip js_hideTipOnMobile" title="${player.rank.rankTitle}"></span>`;
  }

  if (player.playerId !== systemData.playerId) {
    playerName += `<span class="playerName tooltipRel tooltipClose tooltipRight js_hideTipOnMobile ${getPlayerColorClass(player)}"
           rel="player${player.playerId}">${player.playerName}${getPlayerTooltip(galaxyContentObject)}</span>`;
  } else {
    playerName += `<span class="${getPlayerColorClass(player)} ownPlayerRow">${player.playerName}</span>`;
  }

  playerName += getPlayerAbbreviations(player, galaxyContentObject);
  return playerName;
}

function getPlayerColorClass(player) {
  switch (true) {
    case player.isAdmin:
      return "status_abbr_admin";

    case player.isBanned:
      return "status_abbr_banned";

    case player.isOnVacation:
      return "status_abbr_vacation";

    case player.isLongInactive:
      return "status_abbr_longinactive";

    case player.isInactive:
      return "status_abbr_inactive";

    case player.isOutlaw:
      return "status_abbr_outlaw";

    case player.isNewbie:
      return "status_abbr_noob";

    case player.isStrong:
      return "status_abbr_strong";

    case player.isHonorableTarget:
      return "status_abbr_honorableTarget";
  }

  return "status_abbr_active";
}

function getPlayerAbbreviations(player) {
  let returnStatus = [];

  if (player.isAdmin) {
    returnStatus.push(`<span class="status_abbr_admin tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_ADMIN}">${loca.LOCA_GALAXY_PLAYER_STATUS_A}</span>`);
  } else {
    if (player.isBanned) {
      returnStatus.push(`<span class="status_abbr_banned tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_BANNED}">${loca.LOCA_GALAXY_PLAYER_STATUS_G}</span>`);
    }

    if (player.isOnVacation) {
      returnStatus.push(`<span class="status_abbr_vacation tooltip js_hideTipOnMobile" title="${loca.LOCA_STATION_JUMP_VACATION}">${loca.LOCA_GALAXY_PLAYER_STATUS_U}</span>`);
    }

    if (player.isLongInactive) {
      returnStatus.push(`<span class="status_abbr_longinactive tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_TWENTYEIGHT_DAYS_INACTIVE}">${loca.LOCA_GALAXY_PLAYER_STATUS_I_LONG}</span>`);
    } else if (player.isInactive) {
      returnStatus.push(`<span class="status_abbr_inactive tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_SEVEN_DAYS_INACTIVE}">${loca.LOCA_GALAXY_PLAYER_STATUS_I}</span>`);
    }

    if (player.isOutlaw) {
      returnStatus.push(`<span class="status_abbr_outlaw tooltipHTML" title="${loca.LOCA_GALAXY_LEGEND_OUTLAW}|${loca.LOCA_OUTLAW_EXPLANATION}">${loca.LOCA_GALAXY_PLAYER_STATUS_OUTLAW}</span>`);
    }

    if (player.isNewbie) {
      returnStatus.push(`<span class="status_abbr_noob tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_NOOB}">${loca.LOCA_GALAXY_PLAYER_STATUS_N}</span>`);
    }

    if (player.isStrong) {
      returnStatus.push(`<span class="status_abbr_strong tooltip js_hideTipOnMobile" title="${loca.LOCA_GALAXY_LEGEND_STRONG_PLAYER}">${loca.LOCA_GALAXY_PLAYER_STATUS_S}</span>`);
    }

    if (player.isHonorableTarget) {
      returnStatus.push(`<span class="status_abbr_honorableTarget tooltipHTML" title="${loca.LOCA_GALAXY_LEGEND_HONORABLE_TARGET}|${loca.LOCA_GALAXY_LEGEND_HONORABLE_TARGET_EXPLANATION}">${loca.LOCA_GALAXY_PLAYER_STATUS_EP}</span>`);
    }
  }

  return returnStatus.length ? `<pre> (${returnStatus.join()})</pre>` : "";
}

function getPlayerSelectedLanguage(player) {
  if (!player.selectedLanguageIcon) {
    return "";
  }

  return ` <selected-language-icon style="background-image: url('${player.selectedLanguageIcon}');" ></selected-language-icon> `;
}

function getActivityStar(data) {
  if (!data || data.showActivity === false) {
    return "";
  }

  if (data.showMinutes && data.showActivity === 60) {
    return `<div class="activity showMinutes tooltip js_hideTipOnMobile hideTooltipOnMouseenter"
                title="${loca.LOCA_ALL_ACTIVITY}">
                ${data.idleTime}
            </div>`;
  }

  return `<div class="activity minute${data.showActivity} tooltip js_hideTipOnMobile hideTooltipOnMouseenter"
            title="${loca.LOCA_ALL_ACTIVITY}">
        </div>`;
}

function addFleetContainer(planetPosition, planetType) {
  return `<div id="ownFleetStatus_${planetPosition}_${planetType}"
            class="fleetAction js_hideTipOnMobile hideTooltipOnMouseenter"
            title="">
        </div>`;
}

function getFleetIcon(fleetArray, planetPosition, planetType) {
  if (!fleetArray || !fleetArray.length) {
    return "";
  }

  $(`#ownFleetStatus_${planetPosition}_${planetType}`).removeClass('fleetNeutral').addClass('tooltip').addClass(fleetArray[0]['class']).attr('title', fleetArray[0]['text']);
}

function getPlanetTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  return `
        <div id="planet${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${loca.LOCA_ALL_PLANET}: <span class="textNormal">${planet.planetName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span>[${galaxy}:${system}:${position}]</span></li>
                <li><div class="planetTooltip microplanet ${planet['imageInformation']}"></div></li>
            </ul>
            <ul class="ListLinks">
                ${getPlanetOrMoonTooltipLinks(planet, galaxyContentObject, systemData)}
            </ul>
        </div>
        `;
}

function getMoonTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  return `
        <div id="moon${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1><span class="textNormal">${planet.planetName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span id="pos-moon">[${galaxy}:${system}:${position}]</span></li>
                <li><div class="moonTooltip micromoon ${planet['imageInformation']}"></div></li>
                <li><span id="moonsize" title="${loca.LOCA_GALAXY_MOON_DIAMETER_KM}">${planet.size} ${loca.LOCA_OVERVIEW_JS_KM}</span></li>
            </ul>
            <ul class="ListLinks">
                ${getPlanetOrMoonTooltipLinks(planet, galaxyContentObject, systemData)}
            </ul>
        </div>
        `;
}

function getPlanetOrMoonTooltipLinks(planet, galaxyContentObject, systemData) {
  let linkHTML = getActivityElement(planet.activity);
  let {
    currentPlanetId
  } = systemData;

  if (planet.planetId === currentPlanetId) {
    linkHTML += loca.LOCA_FLEET_NO_ACTION_AVAILABLE;
    return linkHTML;
  }

  let {
    galaxy,
    system,
    position,
    player
  } = galaxyContentObject;

  if (player.isOnVacation) {
    linkHTML += loca.LOCA_FLEET_PLAYER_UMODE;
    return linkHTML;
  }

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }

    return linkHTML;
  }

  if (planet.availableMissions) {
    planet.availableMissions.map(mission => {
      if (mission.missionType === constants.espionage) {
        if (mission.canSpy) {
          let espionageMissionFunction = getEspionageMission(galaxyContentObject, planet, systemData);

          if (espionageMissionFunction) {
            linkHTML += `<li><a href="#"
                                onClick="${espionageMissionFunction}">
                                ${mission.name}
                            </a></li>`;
          }
        }

        if (mission.reportId && mission.reportLink) {
          linkHTML += `<li><a href="${mission.reportLink}" class="overlay">${loca.LOCA_MESSAGES_ESPIONAGEREPORT}</a></li>`;
        }
      } else {
        linkHTML += `<li><a href="${mission.link}">${mission.name}</a></li>`;
      }
    });

    if (galaxyContentObject.actions.canMissileAttack && !player.isAdmin && systemData.availableMissiles > 0) {
      let holdMissionAvailable = planet.availableMissions.find(availMission => availMission.missionType === 5);

      if (systemData.showOutlawWarning && !systemData.isOutlaw && player.isStrong && !holdMissionAvailable) {
        linkHTML += `<li><a href="#"
                            onClick="outlawWarning(${constants.missleattack}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${systemData.availableMissiles});return false;">
                            ${loca.LOCA_FLEET_MISSILEATTACK}
                        </a></li>`;
      } else {
        linkHTML += `<li><a class="overlay" href="${galaxyContentObject.actions.missileAttackLink}&planetType=${planet.planetType}" data-overlay-modal='true' data-overlay-title="${loca.LOCA_FLEET_MISSILEATTACK}">${loca.LOCA_FLEET_MISSILEATTACK}</a></li>`;
      }
    }

    return linkHTML;
  }

  return loca.LOCA_FLEET_NO_ACTION_AVAILABLE;
}

function getEspionageMission(galaxyContentObject, planet, systemData) {
  let {
    galaxy,
    system,
    position,
    player
  } = galaxyContentObject;
  let {
    settingsProbeCount
  } = systemData;
  let espionageMission = planet.availableMissions.find(availMission => availMission.missionType === constants.espionage);
  let holdMissionAvailable = planet.availableMissions.find(availMission => availMission.missionType === 5);

  if (espionageMission && espionageMission.canSpy && !player.isAdmin && galaxy && system && position && settingsProbeCount) {
    if (systemData.showOutlawWarning && !systemData.isOutlaw && player.isStrong && !holdMissionAvailable) {
      return `outlawWarning(${espionageMission.missionType}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${settingsProbeCount});return false;`;
    } else {
      return `sendShips(${espionageMission.missionType}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${settingsProbeCount});return false;`;
    }
  }

  return "";
}

function getDebrisTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  let {
    metal,
    crystal,
    deuterium
  } = planet.resources;
  let recyclersToSend = Math.min(planet.requiredShips, position === 16 ? systemData.availablePathfinders : systemData.availableRecyclers);
  let linkHTML = "";

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }
  } else if (recyclersToSend && (position === 16 ? systemData.availablePathfinders : systemData.availableRecyclers) && planet.recyclePossible) {
    linkHTML = `<li><a href="#"
            onClick="sendShips(${8}, ${galaxyContentObject.galaxy}, ${galaxyContentObject.system}, ${galaxyContentObject.position}, ${planet.planetType}, ${recyclersToSend});return false;">
                ${loca.LOCA_GALAXY_DEBRIS_REDUCE}
            </a></li>`;
  } else {
    linkHTML = `<li><span class="inactiveLink">${loca.LOCA_GALAXY_DEBRIS_REDUCE}</span></li>`;
  }

  return `
        <div id="debris${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${loca.LOCA_FLEET_DEBRIS}</h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span id="pos-debris">[${galaxy}:${system}:${position}]</span></li>
                <li><div class="debrisTooltip microdebris ${planet['imageInformation']}"></div></li>
            </ul>
            <ul class="ListLinks">
                <li class="debris-content">${loca.LOCA_ALL_METAL}: ${number_format(metal.amount, 0)}</li>
                <li class="debris-content">${loca.LOCA_ALL_CRYSTAL}: ${number_format(crystal.amount, 0)}</li>
                <li class="debris-content">${loca.LOCA_ALL_DEUTERIUM}: ${number_format(deuterium.amount, 0)}</li>
                <li class="debris-recyclers">${position === 16 ? loca.LOCA_GALAXY_PATHFINDER_NEEDED : loca.LOCA_GALAXY_RECYCLER_NEEDED}: ${number_format(planet.requiredShips, 0)}</li>
                ${linkHTML}
            </ul>
        </div>
        `;
}

function getPlayerTooltip(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;
  let {
    actions
  } = player;
  let rankLink = "";

  if (actions.highscore.available) {
    rankLink = `<li class="rank">${actions.highscore.title}: <a href="${actions.highscore.link}">${actions.highscore.rank}</a></li>`;
  }

  let messageLink = "";

  if (actions.message.available) {
    if (!actions.message.disabledChatBar) {
      messageLink = `<li><a href="javascript:void(0)" class="sendMail js_openChat" data-playerId="${player.playerId}">${actions.message.title}</a></li>`;
    } else {
      messageLink = `<li><a href="${actions.message.link}" data-playerId="${player.playerId}">${actions.message.title}</a></li>`;
    }
  }

  let buddyLink = "";

  if (actions.buddies.available) {
    buddyLink = `
                <li><a href="javascript:void(0);" class="sendBuddyRequestLink" data-playerid="${actions.buddies.playerId}" data-playername="${actions.buddies.playerName}">${actions.buddies.title}</a></li>
            `;
  }

  // Support link for admins
  let supportLink = "";
  if (actions.support && actions.support.available) {
    supportLink = `
                <li>
                    <a style="margin-top: 4px;"
                    href="${actions.support.link}"
                    data-overlay-title="${actions.support.title}"
                    title="${actions.support.title}"
                    class="overlay js_hideTipOnMobile no_decoration">
                        <span class="support_icon icon icon_mail" style="margin-top: 5px;"></span> &nbsp;
                        <div style="position:absolute; top: 32px;left:30px">${actions.support.title}</div>
                    </a>
                </li>
            `;
  }

  let ignoreLink = "";

  if (actions.ignore.available) {
    ignoreLink = `<li><a href="javascript:void(0);" class="ignorePlayerLink" data-playerid="${actions.ignore.playerId}" data-playername="${actions.ignore.playerName}">${actions.ignore.title}</a></li>`;
  }

  return `
        <div id="player${player.playerId}" style="display: none;"  class="htmlTooltip galaxyTooltip">
            <h1>${getPlayerSelectedLanguage(player)}<span>${player.playerName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListLinks">
                ${rankLink}
                ${messageLink}
                ${buddyLink}
                ${supportLink}
                ${ignoreLink}
            </ul>
        </div>
        `;
}

function renderEventSpaceObjects(galaxyContentObject, systemData) {
  galaxyContentObject.planets.map(planet => {
    switch (planet.planetType) {
      case 1:
        renderEventPlanet(planet, galaxyContentObject, systemData);
        break;

      case 2:
        renderEventDebris(planet, galaxyContentObject, systemData);
        break;
    }
  });
}

function renderEventPlanet(planet, galaxyContentObject, systemData) {
  if (!planet) {
    return;
  }

  let lastPosition = $("div.expeditionDebrisSlotBoxRow");
  let positionNumber = parseInt(lastPosition.find('.cellPosition').text()) + 1;
  lastPosition.after(`
        <div class="eventSlotRow">
            <div class="eventSlotBoxCell cellPosition">${positionNumber}</div>
            <div class="bdaySlotBox"  id="galaxyRow17planet">
                <div>
                    <h3 class="title float_left">${loca.LOCA_EVENTH_ENEMY_INFINITELY_SPACE}:</h3>
                </div>
                <div class="birthdayNameWrapper">
                    <div id="birthdayName" class="name float_left tooltipRel tooltipClose tooltipRight js_hideTipOnMobile js_bday_planet"
                       rel="planet17"
                    >
                        <div style="position: relative;width: 30px;height: 30px;display: inline-block;">
                            <img class="float_left"
                                src="${planet.imageInformation}"
                                width="30"
                                height="30"
                            />
                            ${addFleetContainer(galaxyContentObject.position, planet.planetType)}
                        </div>${planet.planetName}
                        ${getEventPlanetTooltip(planet, galaxyContentObject, systemData)}
                    </div>
                </div>
            </div>
        </div>
    `);
  getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType);
}

function renderEventDebris(planet, galaxyContentObject, systemData) {
  if (!planet) {
    return;
  }

  let darkMatterObject = planet.resources.darkMatter;

  if (!darkMatterObject || !darkMatterObject.amount) {
    return;
  }

  let lastPosition = $("#galaxyRow17planet");

  if (!lastPosition.length) {
    lastPosition = $("div.expeditionDebrisSlotBoxRow");
  }

  let positionNumber = parseInt(lastPosition.find('.cellPosition').text()) + 1;
  lastPosition.after(`
        <div class="eventSlotRow">
            <div class="eventSlotBoxCell cellPosition">${positionNumber}</div>
            <div class="bdaySlotBox"  id="galaxyRow17debris">
                <div>
                    <h3 class="title float_left">${loca.LOCA_EVENTH_ENEMY_INFINITELY_SPACE}:</h3>
                </div>
                <div class="birthdayNameWrapper">
                    <div id="birthdayName" class="name float_left tooltipRel tooltipClose tooltipRight js_hideTipOnMobile js_bday_planet"
                       rel="debris17"
                    >
                        <div style="position: relative;width: 30px;height: 30px;display: inline-block;">
                            <img class="float_left" src="/img/icons/e1b6654d1b29bc65aea0b8fc79be80.png" width="30" height="30"/>
                            ${addFleetContainer(galaxyContentObject.position, planet.planetType)}
                        </div>${planet.planetName}
                        ${getEventDebrisTooltip(planet, galaxyContentObject, systemData)}
                    </div>
                </div>
            </div>
        </div>
    `);
  getFleetIcon(planet.fleet, galaxyContentObject.position, planet.planetType);
}

function getEventPlanetTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  let linkHTML = '';

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }
  } else {
    planet.availableMissions.map(mission => {
      if (mission.missionType === constants.espionage) {
        if (mission.canSpy) {
          let espionageMissionFunction = getEspionageMission(galaxyContentObject, planet, systemData);

          if (espionageMissionFunction) {
            linkHTML += `<li><a href="#"
                                onClick="${espionageMissionFunction}">
                                ${mission.name}
                            </a></li>`;
          }
        }

        if (mission.reportId && mission.reportLink) {
          linkHTML += `<li><a href="${mission.reportLink}" class="overlay">${loca.LOCA_MESSAGES_ESPIONAGEREPORT}</a></li>`;
        }
      } else {
        linkHTML += `<li><a href="${mission.link}">${mission.name}</a></li>`;
      }
    });
  }

  return `
        <div id="planet${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${loca.LOCA_ALL_PLANET}: <span class="textNormal">${planet.planetName}</span></h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span>[${galaxy}:${system}:${position}]</span></li>
                <li><img src="${planet['imageInformation']}" alt="" height="30" width="30"></li>
            </ul>
            <ul class="ListLinks">
                ${linkHTML}
            </ul>
        </div>
        `;
}

function getEventDebrisTooltip(planet, galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position
  } = galaxyContentObject;
  let darkMatterObject = planet.resources.darkMatter;
  let darkmatter = number_format(darkMatterObject.amount);
  let recyclersToSend = planet.requiredShips;
  let linkHTML = "";

  if (!systemData.canFly) {
    linkHTML += `<li>${loca.LOCA_FLEET_NO_FREE_SLOTS}</li>`;

    if (!systemData.hasAdmiral) {
      linkHTML += `<li><a href="${premiumLink}">${loca.LOCA_HEADER_GETADMIRAL}</a></li>`;
    }
  } else if (systemData.availableRecyclers > 0) {
    let recyclerJS = `sendShips(${8}, ${galaxy}, ${system}, ${position}, ${planet.planetType}, ${recyclersToSend})`;
    linkHTML = `<li><a href="#" onClick="${recyclerJS};return false">${loca.LOCA_GALAXY_DEBRIS_REDUCE}</a></li>`;
  } else {
    linkHTML = `<li><span class="inactiveLink">${loca.LOCA_GALAXY_DEBRIS_REDUCE}</span></li>`;
  }

  let headline = loca.LOCA_FLEET_DEBRIS;
  return `
        <div id="debris${position}" style="display: none;" class="htmlTooltip galaxyTooltip">
            <h1>${headline}</h1>
            <div class="splitLine"></div>
            <ul class="ListImage">
                <li><span id="pos-debris">[${galaxy}:${system}:${position}]</span></li>
                <li><img class="float_left" src="/img/icons/e1b6654d1b29bc65aea0b8fc79be80.png" width="30" height="30" alt="${headline}"/></li>
            </ul>
            <ul class="ListLinks">
                <li class="debris-content">${loca.LOCA_ALL_DARKMATTER}: ${darkmatter}</li>
                ${linkHTML}
            </ul>
        </div>
    `;
}

function getActions(galaxyContentObject, systemData) {
  let {
    galaxy,
    system,
    position,
    player
  } = galaxyContentObject;
  let {
    actions
  } = player;
  let mainPlanet = galaxyContentObject.planets.find(planet => planet.planetType === 1);
  let holdMissionAvailable = mainPlanet.availableMissions.find(availMission => availMission.missionType === 5);
  let espionageReportAvailable = mainPlanet.availableMissions.find(availMission => availMission.missionType === 6 && availMission.reportId);
  let espionageClass = '';

  if (espionageReportAvailable) {
    espionageClass = 'hueRotate';
  }

  let espionageLink = "";

  if (player.isAdmin) {
    espionageLink = `<div class="emptyAction"></div>`;
  } else {
    if (galaxyContentObject.actions.canEspionage === false) {
      espionageLink = `<a class="tooltip js_hideTipOnMobile espionage"
                   title="${loca.LOCA_FLEET_NO_ESPIONAGE}"
                   href="javascript: void(0);"
                >
                    <span class="icon icon_eye grayscale"></span>
                </a>`;
    } else {
      let ipiHint = 'ipiGalaxyActionSpy';

      if (galaxyContentObject.player.isOnVacation) {
        ipiHint = 'ipiGalaxyActionSpyVacation';
      }

      espionageLink = `
                <a class="tooltip js_hideTipOnMobile espionage ipiHintable"
                       title="${loca.LOCA_FLEET_ESPIONAGE}"
                       href="javascript: void(0);"
                       onclick="${getEspionageMission(galaxyContentObject, mainPlanet, systemData)}"
                       data-ipi-hint="${ipiHint}"
                    >
                    <span class="icon icon_eye ${espionageClass}"></span>
                </a>`;
    }
  }

  let messageLink = "";

  if (actions.message.available) {
    if (!actions.message.disabledChatBar) {
      messageLink = `<a href="javascript:void(0)" class="sendMail js_openChat tooltip" data-playerId="${player.playerId}" title="${actions.message.title}"><span class="icon icon_chat"></span></a>`;
    } else {
      messageLink = `<a href="${actions.message.link}" class="tooltip" data-playerId="${player.playerId}" title="${actions.message.title}"><span class="icon icon_chat"></span></a>`;
    }
  } else if (actions.support && actions.support.available) {
    // Support button for admins
    messageLink = `
                <a href="${actions.support.link}"
                    data-overlay-title="${actions.support.title}"
                    title="${actions.support.title}"
                    class="overlay tooltip js_hideTipOnMobile icon">
                        <span class="support_icon icon icon_mail"></span>
                </a>
            `;
  } else {
    messageLink = `<div class="emptyAction"></div>`;
  }

  let buddyLink = "";

  if (actions.buddies.available) {
    buddyLink = `
            <a class="tooltip buddyrequest ipiHintable"
               title="${actions.buddies.title}"
               href="javascript:void(0);"
               data-playerid="${actions.buddies.playerId}"
               data-playername="${actions.buddies.playerName}"
               data-ipi-hint="ipiGalaxySendBuddyRequest"
            >
                <span class="icon icon_user"></span>
            </a>`;
  } else {
    buddyLink = `<div class="emptyAction"></div>`;
  }

  let missileLink = "";

  if (galaxyContentObject.actions.canMissileAttack && !player.isAdmin && galaxy && system && position && systemData.availableMissiles > 0) {
    if (systemData.showOutlawWarning && !systemData.isOutlaw && player.isStrong && !holdMissionAvailable) {
      missileLink = `
                <a class="tooltip js_hideTipOnMobile missleattack"
                       title="${loca.LOCA_FLEET_MISSILEATTACK}"
                       href="javascript: void(0);"
                       onclick="outlawWarning(
                       10,
                       ${galaxy},
                       ${system},
                       ${position},
                       1,
                       ${systemData.availableMissiles}
                               ); return false;"
                    >
                    <span class="icon icon_missile"></span>
                </a>`;
    } else {
      missileLink = `<a class="tooltip js_hideTipOnMobile overlay missleattack"
               title="${loca.LOCA_FLEET_MISSILEATTACK}"
               href="${galaxyContentObject.actions.missileAttackLink}&planetType=${mainPlanet.planetType}"
               data-overlay-modal='true'
               data-overlay-title="${loca.LOCA_FLEET_MISSILEATTACK}"
            >
                <span class="icon icon_missile"></span>
            </a>`;
    }
  } else if (player.isAdmin) {
    missileLink = `<div class="emptyAction"></div>`;
  } else {
    missileLink = `<a class="tooltip js_hideTipOnMobile missleattack"
               title="${loca.LOCA_FLEET_MISSILEATTACK}"
               href="javascript: void(0);"
            >
                <span class="icon icon_missile grayscale"></span>
            </a>`;
  }

  const discoverLink = getDiscoveryLinkIcon(galaxyContentObject);
  return `
        ${discoverLink}
        ${espionageLink}
        ${messageLink}
        ${buddyLink}
        ${missileLink}
        `;
}

function getEmptySlotActions(galaxyContentObject, systemData) {
  let emptyLink = `<div class="emptyAction"></div>`;
  let coloniseMission = galaxyContentObject.availableMissions.find(availMission => availMission.missionType === 7);
  let colonisationLink = "";

  if (!systemData.canColonize || !coloniseMission || coloniseMission.link === "#") {
    colonisationLink = `<div class="tooltip planetMoveIcons colonize-inactive icon tpd-hideOnClickOutside"
                      title="${coloniseMission ? coloniseMission.description : loca.LOCA_GALAXY_ERROR_COLONIZATION}"></div>`;
  } else {
    colonisationLink = `<a href="${coloniseMission.link}" class="tooltip planetMoveIcons colonize-active icon tpd-hideOnClickOutside ipiHintable" data-ipi-hint="ipiGalaxyColonize">
                    <div class="tooltip planetMoveIcons colonize-active icon tpd-hideOnClickOutside"
                      title="${coloniseMission.description}"></div></a>`;
  }

  let planetMove = galaxyContentObject.availableMissions.find(availMission => availMission.missionType === 0);
  let planetMoveLink = "";

  if (planetMove === undefined) {
    planetMoveLink = `<div class="emptyAction"></div>`;
  } else if (planetMove.planetMovePossible === true) {
    planetMoveLink = `<a class="planetMoveIcons planetMoveDefault tooltip icon js_hideTipOnMobile"
               href="javascript: void(0);"
               onClick="movePlanet(
                       '${planetMove.moveLink}',
                       {'position':${galaxyContentObject.position},
                       'galaxy': ${galaxyContentObject.galaxy},
                       'system': ${galaxyContentObject.system}},
                       '${planetMove.galaxyLink}'
                       ); return false;"
               title="${planetMove.title}"
            ><div class="planetMoveIcons planetMoveDefault tooltip icon js_hideTipOnMobile"
                      title="${planetMove.title}"></div></a>`;
  } else {
    planetMoveLink = `<div class="planetMoveIcons planetMoveInactive tooltip icon"
                      title="${planetMove.title}"></div>`;
  }

  const discoverLink = getDiscoveryLinkIcon(galaxyContentObject);
  return `
        ${discoverLink}
        ${colonisationLink}
        ${planetMoveLink}
        ${emptyLink}
        ${emptyLink}
        `;
}

function getDiscoveryLinkIcon(galaxyContentObject) {
  let discoverLink = "";
  const currentConstants = (typeof constants !== 'undefined') ? constants : (typeof window !== 'undefined' && window.constants ? window.constants : { lifeformEnabled: true, discover: 18 });

  if (currentConstants.lifeformEnabled === true) {
    const discoverMission = galaxyContentObject.availableMissions.find(mission => mission.missionType === currentConstants.discover);

    if (typeof discoverMission !== 'undefined') {
      if (discoverMission.canSend === true) {
        const titleText = galaxyLoca.discoverySend + " " + discoverMission.discoveryCount;
        discoverLink = `<div class="planetDiscoverIcons planetDiscoverDefault icon"><a href="#"
                    class="tooltip js_hideTipOnMobile ipiHintable planetDiscover position${galaxyContentObject.position}"
                    data-ipi-hint="ipiDiscoverLifeform"
                    onClick="discoverPlanet(
                        '${discoverMission.link}',
                        {
                            'galaxy': ${galaxyContentObject.galaxy},
                            'system': ${galaxyContentObject.system},
                            'position':${galaxyContentObject.position},
                            '_token': token
                        }
                    ); return false;"
                    title="${titleText}">
                </a></div>`;
      } else {
        discoverLink = `<div class="planetDiscoverIcons planetDiscoverUnavailable tooltip ipiHintable icon js_hideTipOnMobile"
                    data-ipi-hint="ipiDiscoverLifeform"
                    title="${discoverMission.canSend}">
                </div>`;
      }
    }
  }

  return discoverLink;
}

function getAllianceTooltip(galaxyContentObject) {
  let {
    player
  } = galaxyContentObject;
  let {
    alliance
  } = player.actions;

  if (!alliance) {
    return "";
  }

  let allianceClass = "";

  if (alliance.allianceClassName && alliance.allianceClassCss) {
    allianceClass = `<li>${loca.LOCA_ALLIANCE_CLASS}: <span class="${alliance.allianceClassCss}">${alliance.allianceClassName}</span></li>`;
  }

  let infoPageLink;

  if (player.isAllianceMember) {
    infoPageLink = `<li><a href="${alliance.infoPageLink}">${alliance.infoPageTitle}</a></li>`;
  } else {
    infoPageLink = `<li><a href="/alliance/info/${player.allianceId}" target="_blank">${alliance.infoPageTitle}</a></li>`;
  }

  let applicationLink = "";

  if (alliance.applicationLink && alliance.applicationTitle) {
    applicationLink = `<li><a href="${alliance.applicationLink}">${alliance.applicationTitle}</a></li>`;
  }

  return `
        <div id="alliance${player.allianceId}" style="display: none;"  class="htmlTooltip galaxyTooltip">
            <h1>
                ${getAllianceSelectedLanguage(player)}
                ${player.allianceName}
            </h1>
            <div class="splitLine"></div>
            <ul class="ListLinks">
                <li class="rank">${loca.LOCA_GALAXY_RANK}: <a href="${alliance.highscoreLink}">${alliance.highscoreTitle}</a></li>
                <li class="members">${loca.LOCA_NETWORK_USERS}: ${alliance.memberCount}</li>
                ${allianceClass}
                ${infoPageLink}
                ${applicationLink}
            </ul>
        </div>
        `;
}

function getAllianceSelectedLanguage(player) {
  if (!player.allianceSelectedLanguage) {
    return "";
  }

  return ` <selected-language-icon style="background-image: url('${player.allianceSelectedLanguage}');" ></selected-language-icon> `;
}

function getActivityElement(activityObject) {
  let {
    idleTime,
    showActivity
  } = activityObject;

  if (showActivity) {
    let idle;

    if (showActivity === 60) {
      idle = loca.LOCA_ALL_ACTIVITY + ": " + idleTime + loca.LOCA_ALL_TIME_MINUTE;
    } else {
      idle = loca.LOCA_ALL_ACTIVITY + ":<div class=\"alert_triangle\"><img src='/img/icons/b4c8503dd1f37dc9924909d28f3b26.gif'/></div>";
    }

    return `<li>${idle}</li>`;
  }

  return "";
}

function clearPosition(position) {
  $("#galaxyRow" + position + " .cellPosition").removeClass('status_abbr_buddy');
  $("#galaxyRow" + position + " .cellPlanet").html("");
  $("#galaxyRow" + position + " .cellPlayerName").html("");
  $("#galaxyRow" + position + " .cellPlanetName").html("");
  $("#galaxyRow" + position + " .cellMoon").html("");
  $("#galaxyRow" + position + " .cellDebris").html("");
  $("#galaxyRow" + position + " .cellAlliance").html("");
  $("#galaxyRow" + position + " .cellAction").html("");
  let rowElement = $("#galaxyRow" + position);
  rowElement.removeClass('inactive_filter');
  rowElement.removeClass('filtered_filter_inactive');
  rowElement.removeClass('vacation_filter');
  rowElement.removeClass('filtered_filter_vacation');
  rowElement.removeClass('strong_filter');
  rowElement.removeClass('filtered_filter_strong');
  rowElement.removeClass('newbie_filter');
  rowElement.removeClass('filtered_filter_newbie');
  rowElement.removeClass('empty_filter');
  rowElement.removeClass('filtered_filter_empty');
}

function displayContentGalaxy(data) {
  // var selector = getTooltipSelector("#inhalt");
  //removeTooltip(selector);
  var json = $.parseJSON(data);
  $("#galaxyContent").html(json.galaxy);
  $('galaxyContent').find('script').each(function () {
    // http://perfectionkills.com/global-eval-what-are-the-options/
    $.globalEval($(this).text());
  });
  tabletInitGalaxyDetails(); //just for the event

  eventBDayInitGalaxy();
  $("#galaxyLoading").hide();

  if (preserveSystemOnPlanetChange) {
    $(".planetlink, .moonlink").querystring({
      galaxy: galaxy,
      system: system
    });
  }

  getAjaxResourcebox();
}

function submitForm() {
  galaxy = $("#galaxy_input").val();
  system = $("#system_input").val();

  if (0 === galaxy.length || !$.isNumeric(+galaxy)) {
    galaxy = 1;
  }

  if (0 === system.length || !$.isNumeric(+system)) {
    system = 1;
  }

  if (mobile) {
    loadContent(galaxy, system);
  } else {
    loadContentNew(galaxy, system);
  }
}

function loadContent(galaxy, system) {
  $("#galaxyLoading").show();

  if (0 === galaxy.length || !$.isNumeric(+galaxy)) {
    galaxy = 1;
  }

  if (0 === system.length || !$.isNumeric(+system)) {
    system = 1;
  }

  $("#galaxy_input").val(galaxy);
  $("#system_input").val(system);
  let phalanxSystemLink = $('#galaxyHeader .phalanxlink.btn_system_action');

  if (phalanxSystemLink.length) {
    phalanxSystemLink.attr('href', phalanxSystemLink.attr('href').replace(/(galaxy=)\d+/, "$1" + galaxy).replace(/(system=)\d+/, "$1" + system));
  }

  $.post(contentLink, {
    galaxy: galaxy,
    system: system,
    _token: token
  }, displayContentGalaxy);
}

function loadContentNew(galaxy, system) {
  if (!canSwitchGalaxy && notEnoughDeuteriumMessage) {
    fadeBox(notEnoughDeuteriumMessage, true);
    return;
  }

  $("#galaxyLoading").show();

  if (0 === galaxy.length || $.isNumeric(+galaxy) === false) {
    galaxy = 1;
  }

  if (0 === system.length || $.isNumeric(+system) === false) {
    system = 1;
  }

  $("input#galaxy_input").val(galaxy);
  $("input#system_input").val(system);
  let phalanxSystemLink = $('#galaxyHeader .phalanxlink.btn_system_action');

  if (phalanxSystemLink.length) {
    phalanxSystemLink.attr('href', phalanxSystemLink.attr('href').replace(/(galaxy=)\d+/, "$1" + galaxy).replace(/(system=)\d+/, "$1" + system));
  }

  if (inProgress === false) {
    inProgress = true;
    var csrfToken = (typeof token !== 'undefined' && token) ? token : $('meta[name="csrf-token"]').attr('content');
    $.post(galaxyContentLink, {
      galaxy: galaxy,
      system: system,
      _token: csrfToken
    }, renderContentGalaxy).fail(function () {
      inProgress = false;
      $("#galaxyLoading").hide();
    });
  }
}

function errorBoxDeuterium() {
  fadeBox(galaxyLoca.deuteriumNeeded, true); // getAjaxResourcebox();
}

function doScan(position, planettype) {
  sendShips(constants.espionage, galaxy, system, position, planettype, spionageAmount);
}

function initPhalanx() {
  getAjaxResourcebox();
  $('.eventFleet:odd').addClass('odd');
  $('.partnerInfo:even').addClass('part-even');
  $(".toggleInfos").click(function () {
    id = $(this).attr("rel");

    if ($(this).attr("class") == "toggleInfos infosOpen") {
      $(this).removeClass("infosOpen");
      $(this).addClass("infosClosed");
      $(this).children().attr("src", '/img/icons/de1e5f629d9e47d283488eee0c0ede.gif');
      $("." + id).attr("style", "display: none;");
    } else {
      $(this).addClass("infosOpen");
      $(this).removeClass("infosClosed");
      $(this).children().attr("src", '/img/icons/577565fadab7780b0997a76d0dca9b.gif');
      $("." + id).attr("style", "display: block;");
    }
  });
  var $titleBar = $(".overlayDiv.phalanx").siblings('.ui-dialog-titlebar');

  if ($titleBar.find('.refreshPhalanxLink').length) {
    $("#phalanxWrap .refreshPhalanxLink").remove();
  } else {
    $titleBar.find('.ui-dialog-title').append($("#phalanxWrap .refreshPhalanxLink"));
  }
}

function updateGalaxySystemButtons(systemData) {
  if (!systemData) {
    return;
  }

  let $phalanxBtn = $('#galaxyHeader .phalanxlink.btn_system_action');
  if ($phalanxBtn.length) {
    if (systemData.canSystemPhalanx) {
      $phalanxBtn.removeAttr('disabled').find('img').css('filter', '');
      $phalanxBtn.attr('title', loca.LOCA_PHALANX_SYSTEM_BUTTON);
      if (typeof changeTooltip === 'function') { changeTooltip($phalanxBtn[0], loca.LOCA_PHALANX_SYSTEM_BUTTON); }
    } else {
      $phalanxBtn.attr('disabled', 'disabled').find('img').css('filter', 'grayscale(1)');
      let reason = galaxyLoca.systemPhalanxPrereq || loca.LOCA_UNAVAILABLE_PHALANXSYSTEM;
      if (systemData.hasResearcherAlliance && systemData.hasPhalanxInRange && !systemData.hasPhalanxDeuterium) {
        reason = loca.LOCA_PHALANX_ERROR_NOT_ENOUTH_DEUT;
      }
      $phalanxBtn.attr('title', reason);
      if (typeof changeTooltip === 'function') { changeTooltip($phalanxBtn[0], reason); }
    }
  }

  let $spyBtn = $('#galaxyHeader .spysystemlink.btn_system_action');
  if ($spyBtn.length) {
    if (typeof spySystemUrl !== 'undefined' && spySystemUrl) {
      $spyBtn.data('targetUrl', spySystemUrl);
    }
    if (systemData.canSystemEspionage) {
      $spyBtn.removeAttr('disabled').find('img').css('filter', '');
      $spyBtn.attr('title', loca.LOCA_SPY_SYSTEM_BUTTON);
      if (typeof changeTooltip === 'function') { changeTooltip($spyBtn[0], loca.LOCA_SPY_SYSTEM_BUTTON); }
    } else {
      $spyBtn.attr('disabled', 'disabled').find('img').css('filter', 'grayscale(1)');
      let reason = !systemData.hasSpySystemUnlock
        ? (galaxyLoca.systemSpyPrereq || loca.LOCA_SPY_SYSTEM_BUTTON)
        : (!systemData.canFly ? loca.LOCA_FLEET_NO_FREE_SLOTS : (galaxyLoca.systemSpyNoProbes || loca.LOCA_SPY_SYSTEM_BUTTON));
      $spyBtn.attr('title', reason);
      if (typeof changeTooltip === 'function') { changeTooltip($spyBtn[0], reason); }
    }
  }

  let $discoverBtn = $('#galaxyHeader #discoverSystemBtn');
  if ($discoverBtn.length) {
    if (systemData.canSendSystemDiscovery) {
      $discoverBtn.removeAttr('disabled').children('div').removeClass('disabled');
      $discoverBtn.attr('title', loca.LOCA_GALAXY_SYSTEM_DISCOVERY_TOOLTIP);
      if (typeof changeTooltip === 'function') { changeTooltip($discoverBtn[0], loca.LOCA_GALAXY_SYSTEM_DISCOVERY_TOOLTIP); }
    } else {
      $discoverBtn.attr('disabled', 'disabled').children('div').addClass('disabled');
      let reason = !systemData.hasAmbassadorTech
        ? (galaxyLoca.systemDiscoveryPrereq || galaxyLoca.discoveryLocked)
        : (systemData.discoveryCount >= 50 ? galaxyLoca.discoveryLimitReached : (galaxyLoca.discoveryNoResources || loca.LOCA_GALAXY_SYSTEM_DISCOVERY_TOOLTIP));
      $discoverBtn.attr('title', reason);
      if (typeof changeTooltip === 'function') { changeTooltip($discoverBtn[0], reason); }
    }
  }
}

function initSpySystem() {
  let $header = $('#galaxyHeader');
  $header.off('click.sysbtns');

  $header.on('click.sysbtns', '.phalanxlink.btn_system_action', function (event) {
    event.preventDefault();
    event.stopPropagation();
    let sysState = window.galaxySystemState || {};

    if (!sysState.canSystemPhalanx) {
      if (sysState.hasResearcherAlliance && sysState.hasPhalanxInRange && !sysState.hasPhalanxDeuterium) {
        fadeBox(loca.LOCA_PHALANX_ERROR_NOT_ENOUTH_DEUT, true);
      } else if (!sysState.hasResearcherAlliance && typeof allianceLink !== 'undefined' && allianceLink) {
        errorBoxDecision(
          LocalizationStrings.attention,
          galaxyLoca.systemPhalanxPrereq || loca.LOCA_UNAVAILABLE_PHALANXSYSTEM,
          LocalizationStrings.yes,
          LocalizationStrings.no,
          function () { window.location.href = allianceLink; }
        );
      } else {
        errorBoxNotify(
          LocalizationStrings.attention,
          galaxyLoca.systemPhalanxPrereq || loca.LOCA_UNAVAILABLE_PHALANXSYSTEM,
          LocalizationStrings.ok
        );
      }
      return;
    }

    if (typeof scanSystemWithPhalanx === 'function') {
      scanSystemWithPhalanx($("#galaxy_input").val() || galaxy, $("#system_input").val() || system);
    }
  });

  $header.on('click.sysbtns', '.spysystemlink.btn_system_action', function (event) {
    event.preventDefault();
    event.stopPropagation();
    let sysState = window.galaxySystemState || {};

    if (sysState && sysState.hasSpySystemUnlock === false) {
      errorBoxDecision(
        LocalizationStrings.attention,
        galaxyLoca.systemSpyPrereq || loca.LOCA_SPY_SYSTEM_BUTTON,
        LocalizationStrings.yes,
        LocalizationStrings.no,
        function () {
          if (typeof premiumLink !== 'undefined' && premiumLink.indexOf('#') !== 0) {
            window.location.href = premiumLink;
          }
        }
      );
      return;
    }

    if (sysState && sysState.canFly === false) {
      fadeBox(loca.LOCA_FLEET_NO_FREE_SLOTS, true);
      return;
    }

    if (sysState && sysState.availableProbes <= 0) {
      fadeBox(galaxyLoca.systemSpyNoProbes || loca.LOCA_FLEET_NO_ESPIONAGE, true);
      return;
    }

    let $target = $(this);
    let targetUrl = $target.data('targetUrl') || (typeof spySystemUrl !== 'undefined' ? spySystemUrl : '');
    if (!targetUrl) {
      return;
    }

    let csrfToken = (typeof token !== 'undefined' && token) ? token : $('meta[name="csrf-token"]').attr('content');
    $.ajax({
      url: targetUrl,
      type: 'POST',
      dataType: 'json',
      data: {
        galaxy: $("#galaxy_input").val(),
        system: $("#system_input").val(),
        _token: csrfToken
      }
    }).done(function (res) {
      let data = (typeof res === 'string') ? JSON.parse(res) : res;
      if (data.newAjaxToken) {
        token = data.newAjaxToken;
        window.token = data.newAjaxToken;
        $('meta[name="csrf-token"]').attr('content', data.newAjaxToken);
        updateOverlayToken('phalanxDialog', data.newAjaxToken);
        updateOverlayToken('phalanxSystemDialog', data.newAjaxToken);
      }

      if (Array.isArray(data.planets)) {
        for (let i = 0; i < data.planets.length; ++i) {
          $('#ownFleetStatus_' + data.planets[i].position + '_' + data.planets[i].type)
            .removeClass("fleetNeutral")
            .attr('title', galaxyLoca.fleetAttacking)
            .addClass('fleetHostile')
            .addClass('tooltip');
        }
      }

      if (data.probes !== undefined) {
        setShips("probeValue", formatGalaxyCounter(data.probes));
        $("#probeValue").attr('title', tsdpkt(data.probes));
        if (window.galaxySystemState) {
          window.galaxySystemState.availableProbes = data.probes;
        }
      }
      if (data.slots !== undefined) {
        $("#slotUsed").html(formatGalaxyCounter(data.slots)).attr('title', tsdpkt(data.slots));
        if (window.galaxySystemState) {
          window.galaxySystemState.usedFleetSlots = data.slots;
          window.galaxySystemState.canFly = data.slots < window.galaxySystemState.maximumFleetSlots;
          window.galaxySystemState.canSystemEspionage = !!(window.galaxySystemState.hasSpySystemUnlock && data.probes > 0 && window.galaxySystemState.canFly);
          updateGalaxySystemButtons(window.galaxySystemState);
        }
      }

      addToTable(data.text, data.count <= 0 ? 'error' : 'success');
      fadeBox(data.text, data.count <= 0);

      if (data.count > 0) {
        getAjaxEventbox();
      }
    });
  });

  $header.on('click.sysbtns', '#discoverSystemBtn', function (event) {
    event.preventDefault();
    event.stopPropagation();
    let sysState = window.galaxySystemState || {};

    if (sysState && sysState.hasAmbassadorTech === false) {
      errorBoxNotify(
        LocalizationStrings.attention,
        galaxyLoca.systemDiscoveryPrereq || galaxyLoca.discoveryLocked,
        LocalizationStrings.ok
      );
      return;
    }

    if (sysState && sysState.discoveryCount >= 50) {
      fadeBox(galaxyLoca.discoveryLimitReached || galaxyLoca.discoveryUnavailable, true);
      return;
    }

    if (sysState && sysState.hasDiscoveryResources === false) {
      fadeBox(galaxyLoca.discoveryNoResources || galaxyLoca.discoveryUnavailable, true);
      return;
    }

    if (typeof showDiscoveryWarning !== 'undefined' && showDiscoveryWarning) {
      errorBoxDecision(
        galaxyLoca.discoverQuestionTitle,
        galaxyLoca.systemDiscoveryConfirm || galaxyLoca.discoverQuestionText,
        LocalizationStrings.yes,
        LocalizationStrings.no,
        sendSystemDiscoveryMission
      );
    } else {
      sendSystemDiscoveryMission();
    }
  });
}

function initExpeditionFleetTemplates() {
  $('#expeditionFleetTemplateSelect').on('change', function (e) {
    let expeditionFleetTemplateId = getValue($('#expeditionFleetTemplateSelect').val());

    if (expeditionFleetTemplateId === 0) {
      $('#expeditionbutton').show();
      $('#sendExpeditionFleetTemplateFleet').hide().attr('disabled', true);
    } else {
      let expeditionFleetTemplate = expeditionFleetTemplates.find(template => template.id === expeditionFleetTemplateId);

      if (!expeditionFleetTemplate) {
        $('#expeditionbutton').show();
        $('#sendExpeditionFleetTemplateFleet').hide().attr('disabled', true);
      } else {
        $('#expeditionbutton').hide();
        $('#sendExpeditionFleetTemplateFleet').show();
        galaxyCheckTarget(expeditionFleetTemplateId, galaxy, system);
      }
    }
  });
}

let checkingTarget = false;

function galaxyCheckTarget(expeditionFleetTemplateId, selectedGalaxy, selectedSystem) {
  if (!selectedGalaxy) {
    return;
  }

  if (!selectedSystem) {
    return;
  }

  let expeditionFleetTemplate = expeditionFleetTemplates.find(template => template.id === expeditionFleetTemplateId);

  if (!expeditionFleetTemplate) {
    return;
  }

  if (checkingTarget) {
    return;
  }

  checkingTarget = true;
  let params = {
    'galaxy': selectedGalaxy,
    'system': selectedSystem,
    'position': expeditionPosition,
    'type': spaceObjectTypePlanet,
    'mission': missionExpedition,
    'speed': expeditionFleetTemplate.fleetSpeed,
    '_token': token
  };
  let ships = expeditionFleetTemplate.ships;
  Object.keys(ships).forEach(function (shipId) {
    params['am' + shipId] = ships[shipId];
  });
  $.ajax({
    url: checkTargetUrl,
    type: 'POST',
    dataType: "json",
    data: params,
    success: function (response) {
      if (selectedGalaxy === galaxy && selectedSystem === system && expeditionFleetTemplateId === getValue($('#expeditionFleetTemplateSelect').val())) {
        if (response.targetOk) {
          $('#sendExpeditionFleetTemplateFleet').removeAttr('disabled');
        } else {
          let responseError = response.errors[0];
          showNotification(responseError ? responseError.message : undefined, 'error');
        }
      }

      token = response.newAjaxToken;
      checkingTarget = false;
    },
    error: function (e) {
      showNotification(undefined, 'error');
      checkingTarget = false;
    }
  });
}

function sendExpedtionFleetFromTemplate() {
  let selectedExpedtionFleetTemplateId = getValue($('#expeditionFleetTemplateSelect').val());

  if (!selectedExpedtionFleetTemplateId) {
    return;
  }

  let expeditionFleetTemplate = expeditionFleetTemplates.find(template => template.id === selectedExpedtionFleetTemplateId);

  if (!expeditionFleetTemplate) {
    return;
  }

  let ships = expeditionFleetTemplate.ships;
  let additionalParams = {
    'speed': expeditionFleetTemplate.fleetSpeed / 10,
    'holdingtime': expeditionFleetTemplate.expeditionTime
  };
  Object.keys(ships).forEach(function (shipId) {
    additionalParams['am' + shipId] = ships[shipId];
  });
  sendShips(missionExpedition, galaxy, system, expeditionPosition, spaceObjectTypePlanet, 0, additionalParams);
}

function initMissleAttackLayer() {
  $("#rocketattack").closest('.ui-dialog-content').dialog('option', 'title', $('#rocketattack').data('title'));
  $("#rocketattack input#missileCount").keyup(function () {
    checkIntInput($(this), 1, $(this).data("max"));
  }).change(function () {
    checkIntInput($(this), 1, $(this).data("max"));
  }).focus();
  $("#rocketattack #number").bind('click', function () {
    var $input = $("#rocketattack input#missileCount");

    if (parseInt($input.val()) != $input.data('max')) {
      $input.val($input.data('max'));
    } else {
      $input.val('1');
    }
  });
  $("#rocketattack #priority a").bind('click', function () {
    var $this = $(this);
    var $primaryTarget = $('#primaryTarget');
    $("#rocketattack #priority a").not($this).removeClass('active');

    if ($this.hasClass('active')) {
      $this.removeClass('active');
      $primaryTarget.val('');
      $("#noPriorityInfo").show();
    } else {
      $this.addClass('active');
      $primaryTarget.val($this.attr('ref'));
      $("#noPriorityInfo").hide();
    }
  });
  $("form#rocketForm").submit(function () {
    $.post($(this).attr("action"), $(this).serialize(), function (response) {
      if (response) {
        launchMissiles(response);
      }
    });
    return false;
  });

  function updateArrivalTime() {
    var $timer = $("#rocketattack #arrivalTime #timer");
    $timer.html(getFormatedDate(serverTime.getTime() + 1000 * $timer.data('duration'), '[d].[m].[y] [G]:[i]:[s]'));
  }

  timerHandler.appendCallback(updateArrivalTime);
  updateArrivalTime();
}

function displayMiniFleetMessage(response, addCoordinatesToMessage = true) {
  var message = response.message;

  if (addCoordinatesToMessage && typeof response.coordinates != 'undefined' && response.coordinates) {
    message += ' [' + response.coordinates.galaxy + ':' + response.coordinates.system + ':' + response.coordinates.position + ']';
  }

  if (response.success) {
    var symbolSelector = '#ownFleetStatus_' + response.coordinates.position + '_' + response.planetType;

    switch (response.type) {
      case 1:
        $(symbolSelector).removeClass("fleetNeutral");
        $(symbolSelector).attr('title', galaxyLoca.fleetAttacking).addClass('fleetHostile').addClass('tooltip');
        break;

      case 2:
        $(symbolSelector).attr('title', galaxyLoca.fleetUnderway).addClass('fleetNeutral').addClass('tooltip');
        break;

      case 3:
        $(symbolSelector).attr('title', galaxyLoca.fleetUnderway).addClass('fleetNeutral').addClass('tooltip');
        break;

      case 4:
        $(symbolSelector).attr('title', galaxyLoca.fleetUnderway).addClass('fleetNeutral').addClass('tooltip');
        break;
    }

    addToTable(message, "success", response.shipsSent);
    showNotification(message, "success");
    $("#slotUsed").html(formatGalaxyCounter(response.slots)).attr('title', tsdpkt(response.slots));
    setShips("probeValue", formatGalaxyCounter(response.probes));
    $("#probeValue").attr('title', tsdpkt(response.probes));
    setShips("recyclerValue", formatGalaxyCounter(response.recyclers));
    $("#recyclerValue").attr('title', tsdpkt(response.recyclers));
    setShips("missileValue", formatGalaxyCounter(response.missiles));
    $("#missileValue").attr('title', tsdpkt(response.missiles));
  } else {
    addToTable(message, "error");
    showNotification(message, "error");
  }

  shipsendingDone = 1;
}

function getFilterClass(filterId) {
  let filterClass;

  switch (filterId) {
    case 'filter_empty':
      filterClass = '.empty_filter';
      break;

    case 'filter_inactive':
      filterClass = '.inactive_filter';
      break;

    case 'filter_vacation':
      filterClass = '.vacation_filter';
      break;

    case 'filter_strong':
      filterClass = '.strong_filter';
      break;

    case 'filter_newbie':
      filterClass = '.newbie_filter';
      break;
  }

  return filterClass;
}

function filterToggle(event) {
  let filterTarget = event.target;
  let filterClass = getFilterClass(filterTarget.id);
  filterTarget = $(filterTarget);

  if (filterTarget.hasClass('filter_active')) {
    filterTarget.removeClass('filter_active');
    $(filterClass).each(function (i, obj) {
      $(this).removeClass('filtered_' + $(event.target)[0].id);
    });
    sendFilterToggle($(event.target)[0].id, 0);
    event.stopPropagation();
  } else {
    filterTarget.addClass('filter_active');
    $(filterClass).each(function (i, obj) {
      $(this).addClass('filtered_' + $(event.target)[0].id);
    });
    sendFilterToggle($(event.target)[0].id, 1);
    event.stopPropagation();
  }
}

function sendFilterToggle(id, state) {
  $.ajax({
    type: 'POST',
    url: '?page=togglefilter',
    dataType: 'json',
    data: {
      id: id,
      state: state
    },
    success: function (data) { },
    error: function () { }
  });
}
function HappyEdit(cfg) {
  this.tab = cfg.tab || '';
  this.urlSubmitPlayer = cfg.urlSubmitPlayer;
  this.urlSubmitBuildings = cfg.urlSubmitBuildings;
  this.urlSubmitResearch = cfg.urlSubmitResearch;
  this.urlSubmitShips = cfg.urlSubmitShips;
  this.urlSubmitDefense = cfg.urlSubmitDefense;
  this.urlSubmitPlanet = cfg.urlSubmitPlanet;
  this.urlSubmitWreckfield = cfg.urlSubmitWreckfield;
  this.urlSubmitFleet = cfg.urlSubmitFleet;
  this.urlSubmitRewards = cfg.urlSubmitRewards;
  this.urlRestartEventHandler = cfg.urlRestartEventHandler;
  this.urlTriggerNews = cfg.urlTriggerNews;
  this.urlSubmitBuffs = cfg.urlSubmitBuffs;
  this.tabs = {
    player: cfg.urlFetchPlayerData || null,
    buildings: cfg.urlFetchBuildingsData || null,
    research: cfg.urlFetchResearchData || null,
    ships: cfg.urlFetchShipsData || null,
    defenses: cfg.urlFetchDefensesData || null,
    wreckfield: cfg.urlFetchWreckfieldData || null,
    rewards: cfg.urlFetchRewardsData || null,
    trader: cfg.urlFetchTraderData || null,
    planet: cfg.urlFetchPlanetData || null,
    fleet: cfg.urlFetchFleetData || null,
    eventHandler: cfg.urlFetchEventHandlerData || null,
    lifeform: cfg.urlFetchLifeformData || null,
    lfbuilding: cfg.urlFetchLifeformBuildingData || null,
    lfresearch: cfg.urlFetchLifeformResearchData || null,
    buffs: cfg.urlFetchBuffData || null,
    ipi: cfg.urlFetchIpiData || null
  };
  this.initItemsCommon(cfg);
  this.fetchData(this.tab);
}

HappyEdit.prototype.onAjaxDone = function () {
  this.loadingIndicator.hide();
  let that = this;
  let lvlOfAll = $('#lvlOfAllBuilding');

  switch (this.tab) {
    case 'player':
      $('.triggerNews').bind('click', that.triggerNews.bind(that));
      $('.playerSubmit').bind('click', that.onClickSavePlayerData.bind(that));
      break;

    case 'buildings':
      $('.buildingsSubmit').bind('click', that.onClickSaveBuildingsData.bind(that));
      break;

    case 'research':
      $('.researchSubmit').bind('click', that.onClickSaveResearchData.bind(that));
      break;

    case 'ships':
      $('.shipsSubmit').bind('click', that.onClickSaveShipsData.bind(that));
      break;

    case 'defenses':
      $('.defenseSubmit').bind('click', that.onClickSaveDefensesData.bind(that));
      break;

    case 'planet':
      $('.planetSubmit').bind('click', that.onClickSavePlanetData.bind(that));
      $('#resetBashing .ajax').bind('click', that.onClickResetBashing.bind(that));
      break;

    case 'wreckfield':
      $('.wreckfieldSubmit').bind('click', that.onClickSaveWreckfieldData.bind(that));
      break;

    case 'rewards':
      $('.rewardsSubmit').bind('click', that.onClickSaveRewardsData.bind(that));
      break;

    case 'trader':
      $('#traderEdit .ajax').each(function () {
        $(this).bind('click', that.onItemClick.bind(that));
      });
      break;

    case 'fleet':
      $('.finishFleet').bind('click', that.onClickFinishFleet.bind(that));
      break;

    case 'lifeform':
      $('#lifeformSettings .lfdiscover').bind('click', that.submitDiscoverData.bind(that));
      $('.lifeformSettingsSubmit').bind('click', that.onClickSaveLifeformData.bind(that));
      break;

    case 'lfbuilding':
      lvlOfAll.bind('focus', function (e) {
        $(this).val('');
      });
      lvlOfAll.bind('keyup', function (e) {
        let that = this;
        let inputVal = $(that).val();

        if ($.isNumeric(inputVal) === false) {
          $(that).val('level of all');
        } else {
          $("#lfbuilding input.textInput").each(function () {
            $(this).val(inputVal);
          });
        }
      });
      $('.lifeformBuildingSubmit').bind('click', that.onClickSaveLifeformBuildingData.bind(that));
      break;

    case 'lfresearch':
      lvlOfAll.bind('focus', function (e) {
        $(this).val('');
      });
      lvlOfAll.bind('keyup', function (e) {
        let that = this;
        let inputVal = $(that).val();

        if ($.isNumeric(inputVal) === false) {
          $(that).val('level of all');
        } else {
          $("#lfresearch input.textInput").each(function () {
            $(this).val(inputVal);
          });
        }
      });
      $('#lfresearch .radioResearch').bind('focus', that.onClickSelectResearch.bind(that));
      $('#lfresearch .classSelector').bind('click', that.onClickSelectAllResearch.bind(that));
      $('.lifeformResearchSubmit').bind('click', that.onClickSaveLifeformResearchData.bind(that));
      break;

    case 'eventHandler':
      $('#eventHandlerSubmit').bind('click', that.onClickRestartEventHandler.bind(that));
      break;

    case 'buffs':
      $('#buffEditForm button.submit').bind('click', that.onClickSaveBuffs.bind(that));
      $('#buffEditForm input[type="datetime-local"]').bind('change', that.onChangeBuffTime.bind(that));
      break;

    case 'ipi':
      $('#ipiEdit .ajax').bind('click', that.onItemClick.bind(that));
      break;
  }
};

HappyEdit.prototype.onItemClick = function (e) {
  e.preventDefault();
  $.post($(e.currentTarget).data('link'), {}, this.handleSubmitResponse.bind(this));
};

HappyEdit.prototype.onClickResetBashing = function (e) {
  e.preventDefault();
  let galaxy,
    system,
    position = 0;
  galaxy = document.getElementById('bashingGalaxy').value ?? -1;
  system = document.getElementById('bashingSystem').value ?? -1;
  position = document.getElementById('bashingPosition').value ?? -1;
  $.post($(e.currentTarget).data('link'), {
    "galaxy": galaxy,
    "system": system,
    "position": position
  }, this.handleSubmitResponse.bind(this));
};

HappyEdit.prototype.fetchData = function (tab) {
  this.loadingIndicator.show();
  $.getJSON(this.tabs[tab], {}, this.onFetch.bind(this)).done(this.onAjaxDone.bind(this));
};

HappyEdit.prototype.displayErrors = function (errors) {
  // only display the first error
  let error = errors[0] || undefined;

  if (error) {
    fadeBox(error.message, true);
  }
}; //
// Item tabs general
//


HappyEdit.prototype.onClickTab = function (e) {
  e.preventDefault();

  if ($(e.currentTarget).parent().attr('disabled') !== 'disabled') {
    this.loadingIndicator.show();
    this.tab = $(e.currentTarget).data('tab');
    this.fetch(this.tab);
  }
};

HappyEdit.prototype.onFetch = function (data) {
  let htmlItems = data.content[data.target];
  this.refreshItems(htmlItems);
};

HappyEdit.prototype.fetch = function (targetTab) {
  const target = $('#happyeditcomponent .tabs .' + targetTab);

  if (target.attr('rel') !== '') {
    $.getJSON(target.attr('rel'), {}, this.onFetch.bind(this)).done(this.onAjaxDone.bind(this));
    Object.keys(this.tabs).forEach(item => {
      const element = $('#happyeditcomponent .tabs .' + item).parent();
      element.removeClass('active');

      if (item === targetTab) {
        element.addClass('active');
      }
    });
  }
};

HappyEdit.prototype.initItemsCommon = function (cfg) {
  this.itemsWrapper = $('#happyeditcomponent .wrapper');
  this.loadingIndicator = this.itemsWrapper.ogameLoadingIndicator();
  this.happyeditContent = $('#happyeditcomponent .content');
  this.titlebar = $('#happyeditcomponent .tabs');
  Object.keys(this.tabs).forEach(initTab => this.titlebar.on('click', '.' + initTab, this.onClickTab.bind(this)));
};

HappyEdit.prototype.refreshItems = function (htmlItems) {
  this.happyeditContent.html(htmlItems);
};

HappyEdit.prototype.handleSubmitResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';

  if (status === 'success') {
    this.fetchData(this.tab);
    fadeBox(data.message, false);
    getAjaxEventbox();
    getAjaxResourcebox();
  } else {
    this.displayErrors(data.errors);
  }
}; //
// Tab: player
//


HappyEdit.prototype.onClickSavePlayerData = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    this.submitPlayerData($('#playerSettings').serializeArray());
  }
};

HappyEdit.prototype.triggerNews = function (e) {
  e.preventDefault();
  $.post(this.urlTriggerNews, {}, this.handleSubmitResponse.bind(this));
};

HappyEdit.prototype.submitPlayerData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitPlayer, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Buildings
//


HappyEdit.prototype.onClickSaveBuildingsData = function (e) {
  e.preventDefault();
  let allBuilding = $('[name="allBuildings"]').val();

  if (allBuilding.length === 0) {
    let formData = $('#buildingsSettings').serializeArray().filter(function (obj) {
      return obj.name !== 'allBuildings';
    });
    this.submitBuildingsData(formData);
  } else {
    this.submitBuildingsData({
      allBuildings: allBuilding
    });
  }
};

HappyEdit.prototype.submitBuildingsData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitBuildings, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Research
//


HappyEdit.prototype.onClickSaveResearchData = function (e) {
  e.preventDefault();
  let allResearches = $('[name="allResearches"]').val();

  if (allResearches.length === 0) {
    let formData = $('#researchSettings').serializeArray().filter(function (obj) {
      return obj.name !== 'allResearches';
    });
    this.submitResearchData(formData);
  } else {
    this.submitResearchData({
      allResearches: allResearches
    });
  }
};

HappyEdit.prototype.submitResearchData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitResearch, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Ships
//


HappyEdit.prototype.onClickSaveShipsData = function (e) {
  e.preventDefault();
  let allShips = $('[name="allShips"]').val();

  if (allShips.length === 0) {
    let formData = $('#shipsSettings').serializeArray().filter(function (obj) {
      return obj.name !== 'allShips';
    });
    this.submitShipsData(formData);
  } else {
    this.submitShipsData({
      allShips: allShips
    });
  }
};

HappyEdit.prototype.submitShipsData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitShips, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Defenses
//


HappyEdit.prototype.onClickSaveDefensesData = function (e) {
  e.preventDefault();
  let allDefense = $('[name="allDefense"]').val();

  if (allDefense.length === 0) {
    let formData = $('#defenseSettings').serializeArray().filter(function (obj) {
      return obj.name !== 'allDefense';
    });
    this.submitDefensesData(formData);
  } else {
    this.submitDefensesData({
      allDefense: allDefense
    });
  }
};

HappyEdit.prototype.submitDefensesData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitDefense, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Wreckfield
//


HappyEdit.prototype.onClickSaveWreckfieldData = function (e) {
  e.preventDefault();
  let allShips = $('[name="allShips"]').val();

  if (allShips.length === 0) {
    let formData = $('#wreckfieldSettings').serializeArray().filter(function (obj) {
      return obj.name !== 'allShips';
    });
    this.submitWreckfieldData(formData);
  } else {
    this.submitWreckfieldData({
      allShips: allShips
    });
  }
};

HappyEdit.prototype.submitWreckfieldData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitWreckfield, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Rewards
//


HappyEdit.prototype.onClickSaveRewardsData = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    this.submitRewardsData($('#rewardsSettings').serializeArray());
  }
};

HappyEdit.prototype.submitRewardsData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitRewards, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Planet
//


HappyEdit.prototype.onClickSavePlanetData = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    this.submitPlanetData($('#planetSettings').serializeArray());
  }
};

HappyEdit.prototype.submitPlanetData = function (formData) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitPlanet, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Fleet
//


HappyEdit.prototype.onClickFinishFleet = function (e) {
  e.preventDefault();
  this.submitFinishFleet($(e.target).attr('data-fleet-id'));
};

HappyEdit.prototype.submitFinishFleet = function (id) {
  this.loadingIndicator.show();
  $.post(this.urlSubmitFleet, {
    fleetId: id
  }, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; //
// Tab: Event handler
//


HappyEdit.prototype.onClickRestartEventHandler = function (e) {
  e.preventDefault();
  $.post(this.urlRestartEventHandler, {}, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
}; // Lifeform


HappyEdit.prototype.submitDiscoverData = function (e) {
  //this.loadingIndicator.show()
  let targetUrl = $(e.currentTarget).data('link');
  let lfId = $(e.currentTarget).data('id');
  let data = {
    lifeformId: lfId
  };
  $.post(targetUrl, data, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
};

HappyEdit.prototype.onClickSaveLifeformData = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    let formData = $('#lifeformSettings').serializeArray();
    this.loadingIndicator.show();
    let targetUrl = $(e.currentTarget).data('link');
    $.post(targetUrl, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
  }
};

HappyEdit.prototype.onClickSaveLifeformBuildingData = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    let formData = $('#lifeformBuilding').serializeArray();
    this.loadingIndicator.show();
    let targetUrl = $(e.currentTarget).data('link');
    $.post(targetUrl, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
  }
};

HappyEdit.prototype.onClickSelectResearch = function (e) {
  e.preventDefault();
  let elemName = $(e.currentTarget).attr('name');
  let selectedElem = $("#lfresearch input[name='" + elemName + "']:checked");
  let previousTechId = selectedElem.data('techid');
  let currentTechId = $(e.currentTarget).data('techid');
  let previousLifeformId = selectedElem.data('lifeformid');
  let currentLifeformId = $(e.currentTarget).data('lifeformid');
  let slot = $(e.currentTarget).data('slot');
  let pic = $("#slotPic" + slot);

  if (currentLifeformId === 0) {
    $(".slotName" + slot).text('None');
    pic.removeClass("lifeformsprite").removeClass('queuePic').removeClass('lifeformTech' + previousTechId).addClass('lifeformTech0');
  } else if (previousLifeformId === 0 && currentLifeformId !== 0) {
    $(".slotName" + slot).text(lfResearch[slot][currentLifeformId].name);
    pic.removeClass("lifeformTech0").addClass('lifeformsprite').addClass('queuePic').addClass('lifeformTech' + currentTechId);
  } else {
    $(".slotName" + slot).text(lfResearch[slot][currentLifeformId].name);
    pic.removeClass("lifeformTech" + previousTechId).addClass('lifeformTech' + currentTechId);
  }
};

HappyEdit.prototype.onClickSelectAllResearch = function (e) {
  e.preventDefault();
  let lifeformId = $(e.currentTarget).data('lifeformid');
  let selectedElements = $("#lfresearch input[data-lifeformid='" + lifeformId + "']");
  selectedElements.each(function () {
    let elemName = $(this).attr('name');
    let selectedElem = $("#lfresearch input[name='" + elemName + "']:checked");
    let previousTechId = selectedElem.data('techid');
    let currentTechId = $(this).data('techid');
    let previousLifeformId = selectedElem.data('lifeformid');
    let currentLifeformId = $(this).data('lifeformid');
    let slot = $(this).data('slot');
    let pic = $("#slotPic" + slot);

    if (currentLifeformId === 0) {
      $(".slotName" + slot).text('None');
      pic.removeClass("lifeformsprite").removeClass('queuePic').removeClass('lifeformTech' + previousTechId).addClass('lifeformTech0');
    } else if (previousLifeformId === 0 && currentLifeformId !== 0) {
      $(".slotName" + slot).text(lfResearch[slot][currentLifeformId].name);
      pic.removeClass("lifeformTech0").addClass('lifeformsprite').addClass('queuePic').addClass('lifeformTech' + currentTechId);
    } else {
      $(".slotName" + slot).text(lfResearch[slot][currentLifeformId].name);
      pic.removeClass("lifeformTech" + previousTechId).addClass('lifeformTech' + currentTechId);
    }

    $(this).prop('checked', true);
  });
};

HappyEdit.prototype.onClickSaveLifeformResearchData = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    let formData = $('#lifeformResearch').serializeArray();
    this.loadingIndicator.show();
    let targetUrl = $(e.currentTarget).data('link');
    $.post(targetUrl, formData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
  }
};

HappyEdit.prototype.onClickSaveBuffs = function (e) {
  e.preventDefault();
  this.loadingIndicator.show();

  if (e.target.value === 'all') {
    const updateData = {
      targets: [],
      buffAction: e.target.name === 'buffDeleteAll' ? 'delete' : 'update'
    };
    document.querySelectorAll('#buffEditForm .happyedit-buffs-buff').forEach(buff => {
      updateData.targets.push({
        id: buff.dataset.target,
        effectTime: buff.querySelector('input[data-type="buffEffectTime"]').value,
        cooldownTime: buff.querySelector('input[data-type="buffCooldownTime"]').value
      });
    });
    $.post(this.urlSubmitBuffs, updateData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
    return;
  }

  const updateData = {
    targets: [{
      id: e.target.value,
      effectTime: document.querySelector('#buffEditForm input[data-type="buffEffectTime"][data-target="' + e.target.value + '"]').value,
      cooldownTime: document.querySelector('#buffEditForm input[data-type="buffCooldownTime"][data-target="' + e.target.value + '"]').value
    }],
    buffAction: e.target.name === 'buffDelete' ? 'delete' : 'update'
  };
  $.post(this.urlSubmitBuffs, updateData, this.handleSubmitResponse.bind(this)).done(this.onAjaxDone.bind(this));
};

HappyEdit.prototype.onChangeBuffTime = function (e) {
  if (e.target.dataset.type === 'buffEffectTime') {
    const cooldownTarget = document.querySelector('#buffEditForm input[data-type="buffCooldownTime"][data-target="' + e.target.dataset.target + '"]');

    if (cooldownTarget.value < e.target.value) {
      cooldownTarget.value = e.target.value;
    }
  }
};
