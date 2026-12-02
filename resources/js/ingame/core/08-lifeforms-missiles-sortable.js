function LifeformResearch(cfg) {
  this.token = cfg.token || null;
  this.loca = cfg.loca;
}

LifeformResearch.prototype.init = function () {
  if ($('.lfresearchlayer').length > 1) {
    for (let i = 0; i < $('.lfresearchlayer').length - 1; i++) {
      $($('.lfresearchlayer')[i]).remove();
    }
  }

  let that = this;
  this.lifeformWrapper = $('#technologies');
  this.loadingIndicator = this.lifeformWrapper.ogameLoadingIndicator();
  $('#selectTechnology').bind('click', that.onClickSelect100.bind(that));
  $('#selectChance').bind('click', that.onClickSelectRandom.bind(that));

  if ($('.selectArtifacts').data('enabled') === true) {
    $('.selectArtifacts').bind('click', that.onClickSelectArtifacts.bind(that));
  }

  if ($('#resetTechTree').data('enabled') === true) {
    $('#resetTechTree').bind('click', that.onClickResetTree.bind(that));
  }

  if ($('#buyResetTechTree').data('enabled') === true) {
    $('#buyResetTechTree').bind('click', that.onClickResetTree.bind(that));
  }

  if ($('#restoreTechTree').data('enabled') === true) {
    $('#restoreTechTree').bind('click', that.onClickRestoreTree.bind(that));
  }
};

LifeformResearch.prototype.handleResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  this.updateToken(data.newAjaxToken);

  if (status === 'success') {
    fadeBox(data.message, false);

    if (data.redirectUrl !== undefined) {
      window.location = data.redirectUrl;
    }
  } else {
    if (data.redirectUrl !== undefined) {
      window.location = data.redirectUrl;
    }

    this.displayErrors(data.errors);
  }
};

LifeformResearch.prototype.updateToken = function (newtoken) {
  this.token = newtoken;
  token = newtoken;
};

LifeformResearch.prototype.displayErrors = function (errors) {
  // only display the first error
  let error = errors[0] || undefined;

  if (error) {
    fadeBox(error.message, true);
  }
};

LifeformResearch.prototype.onAjaxDone = function () {
  this.loadingIndicator.hide();
  $("#lfresearchlayer").parents('.overlayDiv').dialog('close');
  $('.lfresearchlayer').remove();
};

LifeformResearch.prototype.onClickSelect100 = function (e) {
  e.preventDefault();
  let params = {
    _token: this.token,
    slotNumber: $(e.currentTarget).data('slotNumber'),
    planetId: $(e.currentTarget).data('planetId')
  };
  let that = this;
  this.loadingIndicator.show();
  let question = this.loca.LOCA_LIFEFORM_RESEARCH_SELECT_TECHNOLOGY + $(e.currentTarget).data('name');
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, question, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post(this.urlSelect100, params, that.handleResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

LifeformResearch.prototype.onClickSelectRandom = function (e) {
  e.preventDefault();
  let params = {
    _token: this.token,
    slotNumber: $(e.currentTarget).data('slotNumber'),
    planetId: $(e.currentTarget).data('planetId')
  };
  let that = this;
  this.loadingIndicator.show();
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, this.loca.LOCA_LIFEFORM_RESEARCH_SELECT_TECHNOLOGY_RANDOM, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post(this.urlSelectRandom, params, that.handleResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

LifeformResearch.prototype.onClickSelectArtifacts = function (e) {
  e.preventDefault();
  let params = {
    _token: this.token,
    slotNumber: $(e.currentTarget).data('slotNumber'),
    planetId: $(e.currentTarget).data('planetId'),
    technologyId: $(e.currentTarget).data('technology-id')
  };
  let that = this;
  this.loadingIndicator.show();
  let question = this.loca.LOCA_LIFEFORM_RESEARCH_SELECT_TECHNOLOGY + $(e.currentTarget).data('name') + '<br/>' + this.loca.LOCA_LIFEFORM_ARTIFACTS_SELECT_RESEARCH.replace('#artifactcost#', $(e.currentTarget).data('artifacts-cost'));
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, question, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post(this.urlSelectArtifacts, params, that.handleResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

LifeformResearch.prototype.onClickResetTree = function (e) {
  e.preventDefault();
  let params = {
    _token: this.token,
    tier: $(e.currentTarget).data('tier'),
    planetId: $(e.currentTarget).data('planetId')
  };
  let that = this;
  this.loadingIndicator.show();
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, this.loca.LOCA_LIFEFORM_RESET_TECHNOLOGY_RESEARCH_TREE + " " + $(e.currentTarget).data('tier'), this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post($(e.currentTarget).attr('href'), params, that.handleResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

LifeformResearch.prototype.onClickRestoreTree = function (e) {
  e.preventDefault();
  let params = {
    _token: this.token,
    tier: $(e.currentTarget).data('tier'),
    planetId: $(e.currentTarget).data('planetId')
  };
  let that = this;
  this.loadingIndicator.show();
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, this.loca.LOCA_LIFEFORM_RESTORE_TECHNOLOGY_RESEARCH_TREE + " " + $(e.currentTarget).data('tier'), this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post($(e.currentTarget).attr('href'), params, that.handleResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};
function LifeformSettings(cfg) {
  this.token = cfg.token || null;
  this.loca = cfg.loca;
  this.lifeformIds = cfg.lifeformIds;
}

LifeformSettings.prototype.init = function () {
  let that = this;
  this.lifeformWrapper = $('#lfsettings .lfsettingsContent');
  this.loadingIndicator = this.lifeformWrapper.ogameLoadingIndicator();
  initToggleHeader('lfsettings');

  if ($('#removeLifeform').hasClass('disabled') === false) {
    $('#removeLifeform').bind('click', that.onClickSubmitRemove.bind(that));
  }

  $('.selectLifeform').each(function () {
    if ($(this).hasClass('disabled') === false) {
      $(this).bind('click', that.onClickSubmitSelect.bind(that));
    }
  });
};

LifeformSettings.prototype.handleResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  this.updateToken(data.newAjaxToken);

  if (status === 'success') {
    fadeBox(data.message, false);

    if (data.redirectUrl !== undefined) {
      window.location = data.redirectUrl;
    }
  } else {
    if (data.tabs !== undefined) {
      this.refreshTabs(data.tabs);
    }

    if (data.redirectUrl !== undefined) {
      window.location = data.redirectUrl;
    }

    this.displayErrors(data.errors);
  }
};

LifeformSettings.prototype.updateToken = function (newtoken) {
  this.token = newtoken;
  token = newtoken;
};

LifeformSettings.prototype.displayErrors = function (errors) {
  // only display the first error
  let error = errors[0] || undefined;

  if (error) {
    fadeBox(error.message, true);
  }
};

LifeformSettings.prototype.onAjaxDone = function () {
  this.loadingIndicator.hide();
  let that = this;
  $('#removeLifeform').bind('click', that.onClickSubmitRemove.bind(that));
  $('.selectLifeform').each(function () {
    $(this).bind('click', that.onClickSubmitSelect.bind(that));
  });
};

LifeformSettings.prototype.onClickSubmitRemove = function (e) {
  e.preventDefault();
  let params = {
    _token: this.token,
    planetId: $(e.currentTarget).data('planetid')
  };
  let that = this;
  this.loadingIndicator.show();
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, this.loca.LOCA_LIFEFORM_REMOVE_FROM_PLANET + '<br/><br/>' + this.loca.LOCA_DEBUFF_ACTIVATION + '<br/>' + this.loca.LOCA_DEBUFF_REMOVED_LIFEFORM_DESCRIPTION, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post(this.urlRemoveLifeform, params, that.handleResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

LifeformSettings.prototype.onClickSubmitSelect = function (e) {
  e.preventDefault();

  if (!$(e.currentTarget).hasClass('disabled') && !e.currentTarget.hasAttribute("lifeformid")) {
    this.submitLifeform($(e.currentTarget).data('lifeformid'), $(e.currentTarget).data('planetid'), $(e.currentTarget).data('name'));
  }
};

LifeformSettings.prototype.submitLifeform = function (lifeformid, planetid, name) {
  this.loadingIndicator.show();
  let params = {
    lifeformId: lifeformid,
    planetId: planetid,
    _token: this.token
  };
  let question = this.loca.LOCA_LIFEFORM_SELECT_QUESTION.replace('#lifeformname#', name);
  let that = this;
  this.loadingIndicator.show();
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, question, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post(this.urlSelectLifeform, params, that.handleResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};
function OGameLineChart(container, data) {
  this.container = container;
  this.dataPoints = data.dataPoints || [];
  this.deltaY = data.deltaY || 1;
  this.digitsY = data.digitsY || 0;
  this.title = data.title || '';
  this.titleFont = data.titleFont || 'Bold 13px Verdana, Arial, SunSans-Regular, Sans-Serif';
  this.titleColor = data.titleColor || '#6f9fc8';
  this.titleBaseline = data.titleBaseline || 'middle';
  this.labelFontY = data.labelFont || '11px Verdana, Arial, SunSans-Regular, Sans-Serif';
  this.labelColorY = data.labelColor || '#6f9fc8';
  this.labelBaselineY = data.labelBaseline || 'middle';
  this.labelLineHeightY = data.labelLineHeightY || 11;
  this.labelSpacingY = data.labelSpacingY || 20;
  this.labelHeightY = data.labelHeightY || 20;
  this.labelFontX = data.labelFont || '11px Verdana, Arial, SunSans-Regular, Sans-Serif';
  this.labelColorX = data.labelColor || '#6f9fc8';
  this.labelBaselineX = data.labelBaseline || 'middle';
  this.labelLineHeightX = data.labelLineHeightX || 11;
  this.guidesStyle = data.guidesStyle || '#6f9fc8';
  this.lineStyles = data.lineStyles || {};
  this.lineWidths = data.lineWidths || {};
  this.lineStyleHighlight = data.lineStyleHighlight || '#aaffaa';
  this.lineWidthHighlight = data.lineWidthHighlight || 5;
  this.lineThresholdHighlight = data.lineThresholdHighlight || 10;
  this.tooltips = data.tooltips || {};
  this.dataKeyHighlight = null;
  this.marginLeft = data.marginLeft || 60;
  this.marginRight = data.marginRight || 30;
  this.marginTop = data.marginTop || 20;
  this.marginBottom = data.marginBottom || 110;
  this.visibility = data.visibility || {};
}

OGameLineChart.epsilon = 0.0001;

OGameLineChart.prototype.init = function () {
  let html = '<div class="og-linechart"><canvas></canvas><div class="tooltip"></div></div>';
  this.container.html(html);
  this.canvas = this.container.find('canvas')[0];
  this.tooltip = this.container.find('.tooltip');
  this.fixDPI();
  this.context = this.canvas.getContext('2d');
  this.context.imageSmoothingEnabled = true;
  this.container.on('mousemove', this.handleMouseMove.bind(this));
  this.container.on('mouseleave', this.handleMouseLeave.bind(this));
};

OGameLineChart.prototype.handleMouseMove = function (e) {
  let mousePosition = this.transformEventToCanvas(e);
  this.updateHighlight(mousePosition);
  this.updateTooltip(mousePosition);

  if (this.onMouseMove) {
    this.onMouseMove(e, this);
  }

  this.render();
};

OGameLineChart.prototype.handleMouseLeave = function (e) {
  this.setHighlight(null);
  this.render();
};

OGameLineChart.prototype.updateHighlight = function (p) {
  let line = this.getClosestLine(p, this.lineThresholdHighlight);
  let key = line ? line.key : null;
  this.setHighlight(key);
};

OGameLineChart.prototype.updateTooltip = function (p) {
  let pnt = this.getClosestDataPoint(p, this.lineThresholdHighlight);

  if (pnt === null) {
    this.hideTooltip();
  } else {
    let a = this.transformDataPointToCanvas(pnt.index, pnt.dataPoint.y);
    let tooltipText = (this.tooltips[pnt.key] || '') + ':' + pnt.dataPoint.y.toFixed(2);
    this.tooltip.html(tooltipText);
    this.tooltip.css({
      left: a.x - 20,
      top: a.y
    });
    this.showTooltip();
  } //let dataPoints = this.getClosestDataPoint(p,key)

};

OGameLineChart.prototype.showTooltip = function () {
  this.tooltip.show();
};

OGameLineChart.prototype.hideTooltip = function () {
  this.tooltip.hide();
};

OGameLineChart.prototype.getClosestLine = function (p, threshold) {
  let currentKey = null;
  let currentDistance = null;
  let currentIndex = null;

  for (let key in this.dataPoints) {
    let dataPoints = this.dataPoints[key];

    for (let i = 0; i < dataPoints.length - 1; ++i) {
      let a = this.transformDataPointToCanvas(i, dataPoints[i].y);
      let b = this.transformDataPointToCanvas(i + 1, dataPoints[i + 1].y);
      let d = this.orthogonalDistanceFromLineSegment(p, a, b);

      if (d === null || d > threshold) {
        continue;
      }

      if (currentDistance === null || currentDistance > d) {
        currentKey = key;
        currentDistance = d;
        currentIndex = i;
      }
    }
  }

  if (currentKey !== null) {
    return {
      key: currentKey,
      distance: currentDistance,
      index: currentIndex
    };
  }

  return null;
};

OGameLineChart.prototype.getClosestDataPoint = function (p, threshold) {
  let line = this.getClosestLine(p, threshold);

  if (line === null) {
    return null;
  }

  let currentDistance = null;
  let currentDataPoint = null;
  let currentIndex = null;
  let dataPoints = this.getDataPoints(line.key);

  if (dataPoints) {
    for (let i = 0; i < dataPoints.length; ++i) {
      let a = this.transformDataPointToCanvas(i, dataPoints[i].y);
      let d = this.distance(a, p);

      if (d > threshold) {
        continue;
      }

      if (currentDistance === null || currentDistance > d) {
        currentDataPoint = dataPoints[i];
        currentDistance = d;
        currentIndex = i;
      }
    }
  }

  if (currentDataPoint !== null) {
    return {
      key: line.key,
      index: currentIndex,
      dataPoint: currentDataPoint
    };
  }

  return null;
};

OGameLineChart.prototype.render = function () {
  this.height = $(this.canvas).outerHeight();
  this.width = $(this.canvas).outerWidth();
  this.context.clearRect(0, 0, this.canvas.width, this.canvas.height);
  this.renderTitle();
  this.renderLabels();
  this.renderData();
};

OGameLineChart.prototype.renderTitle = function () {
  this.context.save();
  this.context.font = this.titleFont;
  this.context.fillStyle = this.titleColor;
  this.context.textBaseline = this.titleBaseline;
  let px = this.marginLeft;
  let py = Math.floor(this.marginTop / 2);
  this.context.fillText(this.title, px, py);
  this.context.restore();
};

OGameLineChart.prototype.renderLabels = function () {
  this.renderAxis();
  this.renderVerticalLabels();
  this.renderHorizontalLabels();
};

OGameLineChart.prototype.renderAxis = function () {
  let sx = this.marginLeft;
  let sy = this.marginTop;
  let ex = this.marginLeft;
  let ey = this.height - this.marginBottom;
  this.context.save();
  this.context.strokeStyle = this.guidesStyle;
  this.context.beginPath();
  this.context.moveTo(sx, sy);
  this.context.lineTo(ex, ey);
  this.context.stroke();
  this.context.closePath();
  sx = ex;
  sy = ey;
  ex = this.width - this.marginRight;
  ey = this.height - this.marginBottom;
  this.context.beginPath();
  this.context.moveTo(sx, sy);
  this.context.lineTo(ex, ey);
  this.context.stroke();
  this.context.closePath();
  this.context.restore();
};

OGameLineChart.prototype.renderVerticalLabels = function () {
  let drawMinY = this.marginTop;
  let drawMaxY = this.height - this.marginBottom;
  let numLabels = Math.floor((drawMaxY - drawMinY) / (this.labelLineHeightY + this.labelSpacingY)) + 1;
  let drawDeltaY = Math.floor((drawMaxY - drawMinY) / (numLabels - 1));
  let minY = Math.floor(this.getMinY() / this.deltaY);
  let maxY = Math.ceil(this.getMaxY() / this.deltaY);
  let deltaY = Math.floor((maxY - minY) / (numLabels - 1));
  let px = 0;
  let py = drawMaxY;
  this.context.save();
  this.context.font = this.labelFontY;
  this.context.fillStyle = this.labelColorY;
  this.context.textBaseline = this.labelBaselineY;

  for (let i = 0; i < numLabels; ++i) {
    let y = minY + deltaY * i;
    let label = tsdpkt(y.toFixed(this.digitsY));
    let labelWidth = this.context.measureText(label).width;
    let dx = Math.floor(this.marginLeft / 2 - labelWidth / 2);
    let py = drawMaxY - drawDeltaY * i;
    this.context.fillText(label, px + dx, py);
  }

  this.context.restore();
};

OGameLineChart.prototype.renderHorizontalLabels = function () {
  let keys = this.getDataKeys();

  if (keys.length === 0) {
    return;
  }

  let key = keys[0];
  let dataPoints = this.getDataPoints(key);

  if (dataPoints.length < 2) {
    return;
  }

  let drawMinX = this.marginLeft;
  let drawMaxX = this.width - this.marginRight;
  let drawDeltaX = Math.floor((drawMaxX - drawMinX) / (dataPoints.length - 1));
  let px = this.marginLeft;
  let py = this.height - this.marginBottom + this.labelHeightY;
  this.context.save();
  this.context.font = this.labelFontX;
  this.context.fillStyle = this.labelColorX;
  this.context.textBaseline = this.labelBaselineX;

  for (let i = 0; i < dataPoints.length; ++i) {
    let label = dataPoints[i].x.toString();
    let labelWidth = this.context.measureText(label).width;
    let dx = Math.floor(labelWidth / 2); // draw rotated text

    this.context.save();
    this.context.translate(px, py);
    this.context.rotate(Math.PI * 0.375);
    this.context.fillText(label, 0, 0);
    this.context.restore();
    px += drawDeltaX;
  }

  this.context.restore();
};

OGameLineChart.prototype.renderData = function () {
  for (let key in this.dataPoints) {
    if (this.dataKeyHighlight === key) {
      continue;
    }

    this.renderDataPoints(key, this.dataPoints[key]);
  } // render highlighted data set on top


  if (this.dataKeyHighlight !== null) {
    this.renderDataPoints(this.dataKeyHighlight, this.dataPoints[this.dataKeyHighlight]);
  }
};

OGameLineChart.prototype.renderDataPoints = function (key, dataPoints) {
  if (!this.isDataSetVisible(key)) {
    return;
  }

  this.context.save();
  this.context.strokeStyle = this.getLineStyle(key);
  this.context.lineWidth = this.getLineWidth(key);
  this.context.beginPath();

  for (let i = 0; i < dataPoints.length - 1; ++i) {
    let s = this.transformDataPointToCanvas(i, dataPoints[i].y);
    let e = this.transformDataPointToCanvas(i + 1, dataPoints[i + 1].y);
    this.context.moveTo(s.x, s.y);
    this.context.lineTo(e.x, e.y);
  }

  this.context.stroke();
  this.context.closePath();
  this.context.restore();
};

OGameLineChart.prototype.transformDataPointToCanvas = function (x, y) {
  let minY = Math.ceil(this.getMinY() / this.deltaY);
  let maxY = Math.floor(this.getMaxY() / this.deltaY);
  let numDataPoints = this.getNumDataPoints();
  if (y === undefined) throw 'Y is undefined';
  let drawMinY = this.marginTop;
  let drawMaxY = this.height - this.marginBottom;
  let drawMinX = this.marginLeft;
  let drawMaxX = this.width - this.marginRight;
  let drawDeltaX = Math.floor((drawMaxX - drawMinX) / (numDataPoints - 1));
  let scaleY = (drawMaxY - drawMinY) / (maxY - minY);
  let cx = Math.floor(drawDeltaX * x + drawMinX);
  let cy = Math.floor(-(y - minY) * scaleY + drawMaxY);
  return {
    x: cx,
    y: cy
  };
};

OGameLineChart.prototype.transformEventToCanvas = function (e) {
  let canvasOffset = $(this.canvas).offset();
  let x = e.pageX - canvasOffset.left;
  let y = e.pageY - canvasOffset.top;
  return {
    x: x,
    y: y
  };
};

OGameLineChart.prototype.getMinY = function () {
  let value = null;

  for (let k in this.dataPoints) {
    let points = this.dataPoints[k];

    for (let i = 0; i < points.length; ++i) {
      if (value === null || value > points[i].y) {
        value = points[i].y;
      }
    }
  }

  if (value === null) {
    return 0;
  }

  return value - 1;
};

OGameLineChart.prototype.getMaxY = function () {
  let value = null;

  for (let k in this.dataPoints) {
    let points = this.dataPoints[k];

    for (let i = 0; i < points.length; ++i) {
      if (value === null || value < points[i].y) {
        value = points[i].y;
      }
    }
  }

  if (value === null) {
    return 4;
  }

  return value + 1;
};

OGameLineChart.prototype.getDataKeys = function () {
  let keys = [];

  for (let k in this.dataPoints) {
    keys.push(k);
  }

  return keys;
};

OGameLineChart.prototype.getDataPoints = function (key) {
  if (this.dataPoints[key] !== undefined) {
    return this.dataPoints[key];
  }

  return [];
};

OGameLineChart.prototype.getNumDataPoints = function () {
  let numDataPoints = 0;

  for (let k in this.dataPoints) {
    if (numDataPoints < this.dataPoints[k].length) {
      numDataPoints = this.dataPoints[k].length;
    }
  }

  return numDataPoints;
};

OGameLineChart.prototype.setHighlight = function (key) {
  this.dataKeyHighlight = key;
};

OGameLineChart.prototype.setDataSetVisible = function (key, visible) {
  this.visibility[key] = visible === true;
};

OGameLineChart.prototype.isDataSetVisible = function (key) {
  if (this.visibility[key] !== undefined) {
    return this.visibility[key];
  }

  return true;
};

OGameLineChart.prototype.getLineStyle = function (key) {
  if (key === this.dataKeyHighlight) {
    return this.lineStyleHighlight;
  }

  return this.lineStyles[key] || '#ffffff';
};

OGameLineChart.prototype.getLineWidth = function (key) {
  if (key === this.dataKeyHighlight) {
    return this.lineWidthHighlight;
  }

  return this.lineWidths[key] || 1;
};

OGameLineChart.prototype.fixDPI = function () {
  let dpi = window.devicePixelRatio;
  let that = this; //create a style object that returns width and height

  let style = {
    height: function () {
      return +getComputedStyle(that.canvas).getPropertyValue('height').slice(0, -2);
    },
    width: function () {
      return +getComputedStyle(that.canvas).getPropertyValue('width').slice(0, -2);
    }
  }; //set the correct attributes for a crystal clear image!

  this.canvas.setAttribute('width', style.width() * dpi);
  this.canvas.setAttribute('height', style.height() * dpi);
};

OGameLineChart.prototype.crossProduct = function (a, b, c) {
  return (c.y - a.y) * (b.x - a.x) - (c.x - a.x) * (b.y - a.y);
};

OGameLineChart.prototype.dotProduct = function (a, b) {
  return a.x * b.x + a.y * b.y;
};

OGameLineChart.prototype.addVector2 = function (a, b) {
  return {
    x: a.x + b.x,
    y: a.y + b.y
  };
};

OGameLineChart.prototype.subVector2 = function (a, b) {
  return {
    x: a.x - b.x,
    y: a.y - b.y
  };
};

OGameLineChart.prototype.scaleVector2 = function (v, s) {
  return {
    x: v.x * s,
    y: v.y * s
  };
};

OGameLineChart.prototype.distance = function (a, b) {
  let delta = this.subVector2(a, b);
  return Math.sqrt(this.dotProduct(delta, delta));
};

OGameLineChart.prototype.projectOntoLineSegment = function (p, a, b) {
  let ap = this.subVector2(p, a);
  let ab = this.subVector2(b, a);
  let c = this.dotProduct(ap, ab) / this.dotProduct(ab, ab);

  if (c < 0 || c > 1) {
    return null;
  }

  return this.addVector2(a, this.scaleVector2(ab, c));
};

OGameLineChart.prototype.orthogonalDistanceFromLineSegment = function (p, a, b) {
  let c = this.projectOntoLineSegment(p, a, b);

  if (c === null) {
    return null;
  }

  let cp = this.subVector2(p, c);
  let sq = this.dotProduct(cp, cp);
  return Math.sqrt(sq);
};

(function ($) {
  $.fn.ogameLineChart = function (data) {
    if (this.length > 0) {
      let that = $(this[0]);
      let lineChart = that.data('ogameLineChart');

      if (lineChart == null) {
        lineChart = new OGameLineChart(that, data);
        $(this).data('ogameLineChart', lineChart);
        lineChart.init();
        lineChart.render();
      }

      return lineChart;
    }

    return null;
  };
})(jQuery);
var LazyLoader;

(function ($) {
  LazyLoader = {
    "pendingCssFiles": [],
    "loadedCssFiles": [],
    "pendingJsFiles": [],
    "loadedJsFiles": [],
    "_downloadCompleteHandler": function (type, path) {
      switch (type) {
        case "css":
          LazyLoader.pendingCssFiles = $.grep(LazyLoader.pendingCssFiles, function (value) {
            return value != path;
          });
          LazyLoader.loadedCssFiles.push(path);

          if (LazyLoader.pendingCssFiles.length === 0) {
            $(document).trigger("cssComplete");
          }

          break;

        case "js":
          LazyLoader.pendingJsFiles = $.grep(LazyLoader.pendingJsFiles, function (value) {
            return value != path;
          });
          LazyLoader.loadedJsFiles.push(path);

          if (LazyLoader.pendingJsFiles.length === 0) {
            $(document).trigger("jsComplete");
          }

          break;
      }

      if (LazyLoader.pendingCssFiles.length === 0 && LazyLoader.pendingJsFiles.length === 0) {
        $(document).trigger("allComplete");
      }
    },
    "_loadCssFiles": function (cssFiles) {
      var linkTags = [];
      $.each(cssFiles, function (key, value) {
        if ($.inArray(value, LazyLoader.pendingCssFiles) > -1 || $.inArray(value, LazyLoader.loadedCssFiles) > -1) {
          return true;
        }

        LazyLoader.pendingCssFiles.push(value);
        linkTags.push($("<link />").attr("href", value).attr("rel", "stylesheet").on("load", {
          "path": value
        }, function (event) {
          LazyLoader._downloadCompleteHandler("css", event.data.path);
        }));
      });

      if (linkTags.length === 0) {
        return {
          "status": "done"
        };
      }

      $(linkTags).map($.fn.toArray).appendTo("head");
      return {
        "status": "queued"
      };
    },
    "_loadJsFiles": function (jsFiles) {
      var newScripts = false;
      $.each(jsFiles, function (key, value) {
        if ($.inArray(value, LazyLoader.pendingJsFiles) > -1 || $.inArray(value, LazyLoader.loadedJsFiles) > -1) {
          return true;
        }

        newScripts = true;
        LazyLoader.pendingJsFiles.push(value);
        $.ajax({
          "cache": true,
          "url": value,
          "dataType": "script"
        }).success(function () {
          LazyLoader._downloadCompleteHandler("js", value);
        });
      });

      if (!newScripts) {
        return {
          "status": "done"
        };
      }

      return {
        "status": "queued"
      };
    },
    "loadFiles": function (cssFiles, jsFiles) {
      var loadCssFiles = LazyLoader._loadCssFiles(cssFiles);

      var loadJsFiles = LazyLoader._loadJsFiles(jsFiles);

      if (loadCssFiles.status === "done" && loadJsFiles.status === "done") {
        $(document).trigger("allComplete");
      }
    }
  };
  $(document).ready(function () {
    $('#mainmenucomponent li.has-sub > a').on('click', function () {
      $(this).removeAttr('href');
      var element = $(this).parent('li');

      if (element.hasClass('open')) {
        element.removeClass('open');
        element.find('li').removeClass('open');
        element.find('ul').slideUp(50);
      } else {
        element.addClass('open');
        element.children('ul').slideDown(50);
        element.siblings('li').children('ul').slideUp(50);
        element.siblings('li').removeClass('open');
        element.siblings('li').find('li').removeClass('open');
        element.siblings('li').find('ul').slideUp(50);
      }
    });
  });
})(jQuery);
function Marketplace(cfg) {
  this.tab = cfg.tab || '';
  this.loca = cfg.loca;
  this.constants = cfg.marketConstants;
  this.token = cfg.token;
  this.initMap = {
    'buying': this.initTabBuying.bind(this),
    'selling': this.initTabSelling.bind(this),
    'overview': this.initTabOverview.bind(this),
    'statistics': this.initTabStatistics.bind(this),
    'history_buying': this.initTabHistoryBuying.bind(this),
    'history_selling': this.initTabHistorySelling.bind(this),
    'create_offer': this.initTabCreateOffer.bind(this)
  };

  if (this.initMap[this.tab]) {
    this.initMap[this.tab](cfg);
  }
}

Marketplace.prototype.onAjaxDone = function () {
  this.loadingIndicator.hide();
};

Marketplace.prototype.onAjaxError = function () { };

Marketplace.prototype.updateToken = function (token) {
  this.token = token;
}; //
// Item tabs general
//


Marketplace.prototype.initItemsCommon = function (cfg) {
  this.itemsWrapper = $('.marketplace .items_wrapper'); //this.itemsWrapper.mCustomScrollbar({theme: 'ogame'})

  this.loadingIndicator = this.itemsWrapper.ogameLoadingIndicator();
  this.items = $('.marketplace .items');
  this.table = this.items.closest('.og-table');
};

Marketplace.prototype.refreshItems = function (htmlItems) {
  this.items.html(htmlItems);
  this.table.toggleClass('isScrollbarVisible', this.items.children().length > 5);
};

Marketplace.prototype.getSorting = function () {
  let sorting = {
    playerName: this.sortPlayerName.getOrder(),
    price: this.sortPrice.getOrder(),
    deliveryTime: this.sortDelivery.getOrder()
  };
  return sorting;
};

Marketplace.prototype.getFilters = function () {
  let filters = {};
  filters.resourceId = $('#filterResources').val();
  filters.shipId = $('#filterShips').val();
  filters.tradableItemId = $('#filterItems').val();
  filters.priceType = $('#filterPriceType').val();
  return filters;
};

Marketplace.prototype.getPagination = function () {
  let pagination = {};
  pagination.page = this.pagination.getPage();
  return pagination;
}; //
// Tab: buying
//


Marketplace.prototype.initTabBuying = function (cfg) {
  this.initItemsCommon(cfg);
  this.urlFetchBuyingItems = cfg.urlFetchBuyingItems || null;
  this.urlAccept = cfg.urlAccept;
  this.sortPlayerName = $('#sortPlayerName').ogameSortable({
    allowUnsorted: true,
    order: '',
    _token: this.token,
    onChange: this.onSortChangeBuying.bind(this)
  });
  this.sortDelivery = $('#sortDelivery').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeBuying.bind(this)
  });
  this.sortPrice = $('#sortPrice').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeBuying.bind(this)
  });
  this.pagination = $('.marketplace .pagination_wrapper').ogamePaginatable({
    page: 1,
    numPages: 1,
    _token: this.token,
    onChange: this.onPaginationChangeBuying.bind(this)
  });
  $('#showFilterResources, #showFilterShips, #showFilterItems, #filterResources, #filterShips, #filterItems, #filterPriceType').on('change', this.onFilterChangeBuying.bind(this));
  this.items.on('click', '.item a.og-button.submit', this.onClickBuyingItem.bind(this));
  this.fetchBuyingItems();
};

Marketplace.prototype.onClickPriceMin = function (e) {
  e.preventDefault();
  let price = $(e.currentTarget).data('priceMin');
  this.inputPrice.val(price);

  if (this.quantity > 0) {
    this.setPrice(parseFloat(price));
  } else {
    this.setPrice(0);
  }
};

Marketplace.prototype.onClickPriceMax = function (e) {
  e.preventDefault();
  let price = $(e.currentTarget).data('priceMax');
  this.inputPrice.val(price);

  if (this.quantity > 0) {
    this.setPrice(parseFloat(price));
  } else {
    this.setPrice(0);
  }
};

Marketplace.prototype.onClickBuyingItem = function (e) {
  e.preventDefault();
  let marketItemId = $(e.currentTarget).data('itemid');
  let itemToken = $(e.currentTarget).data('_token');
  this.submitAcceptBuying(marketItemId, itemToken);
};

Marketplace.prototype.onSortChangeBuying = function (e) {
  this.token = e.token;
  this.fetchBuyingItems();
};

Marketplace.prototype.onFilterChangeBuying = function (e) {
  this.token = e.token;
  this.fetchBuyingItems();
};

Marketplace.prototype.onPaginationChangeBuying = function (e) {
  this.token = e.token;
  this.fetchBuyingItems();
};

Marketplace.prototype.onPaginationChangeHistoryBuying = function (e) {
  this.token = e.token;
  this.fetchHistoryBuyingItems();
};

Marketplace.prototype.onPaginationChangeHistorySelling = function (e) {
  this.token = e.token;
  this.fetchHistorySellingItems();
};

Marketplace.prototype.fetchBuyingItems = function () {
  this.loadingIndicator.show();
  let data = {
    sorting: this.getSorting(),
    filters: this.getFilters(),
    pagination: this.getPagination(),
    _token: this.token
  };
  $.getJSON(this.urlFetchBuyingItems, data, this.onFetchBuyingItems.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.onFetchBuyingItems = function (data) {
  let htmlItems = data.content[data.target];
  this.updateToken(data.newToken);
  this.refreshItems(htmlItems);
};

Marketplace.prototype.submitAcceptBuying = function (marketItemId, itemToken) {
  let params = {
    marketItemId: marketItemId,
    _token: itemToken
  };
  this.loadingIndicator.show();
  $.post(this.urlAccept, params, this.handleSubmitAcceptBuyingResponse.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.handleSubmitAcceptBuyingResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  this.updateToken(data.newToken);

  if (status === 'success') {
    this.fetchBuyingItems();
    fadeBox(data.message, false);
    getAjaxEventbox();
    getAjaxResourcebox();
  } else {
    this.displayErrors(data.errors);
  }
}; //
// Tab: selling
//


Marketplace.prototype.initTabSelling = function (cfg) {
  this.initItemsCommon(cfg);
  this.urlFetchSellingItems = cfg.urlFetchSellingItems || null;
  this.urlAccept = cfg.urlAccept;
  this.sortPlayerName = $('#sortPlayerName').ogameSortable({
    allowUnsorted: true,
    order: '',
    _token: this.token,
    onChange: this.onSortChangeSelling.bind(this)
  });
  this.sortDelivery = $('#sortDelivery').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeSelling.bind(this)
  });
  this.sortPrice = $('#sortPrice').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeSelling.bind(this)
  });
  this.pagination = $('.marketplace .pagination_wrapper').ogamePaginatable({
    page: 1,
    numPages: 1,
    _token: this.token,
    onChange: this.onPaginationChangeSelling.bind(this)
  });
  $('#showFilterResources, #showFilterShips, #showFilterItems, #filterResources, #filterShips, #filterItems, #filterPriceType').on('change', this.onFilterChangeSelling.bind(this));
  this.items.on('click', '.item .og-button.submit', this.onClickSellingItem.bind(this));
  this.fetchSellingItems();
};

Marketplace.prototype.onClickSellingItem = function (e) {
  e.preventDefault();
  let marketItemId = $(e.currentTarget).data('itemid');
  let itemToken = $(e.currentTarget).data('_token');
  this.submitAcceptSelling(marketItemId, itemToken);
};

Marketplace.prototype.onSortChangeSelling = function (e) {
  this.token = e.token;
  this.fetchSellingItems();
};

Marketplace.prototype.onFilterChangeSelling = function (e) {
  this.token = e.token;
  this.fetchSellingItems();
};

Marketplace.prototype.onPaginationChangeSelling = function (e) {
  this.token = e.token;
  this.fetchSellingItems();
};

Marketplace.prototype.fetchSellingItems = function () {
  this.loadingIndicator.show();
  let data = {
    sorting: this.getSorting(),
    filters: this.getFilters(),
    pagination: this.getPagination(),
    _token: this.token
  };
  $.getJSON(this.urlFetchSellingItems, data, this.onFetchSellingItems.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.onFetchSellingItems = function (data) {
  let htmlItems = data.content[data.target];
  this.updateToken(data.newToken);
  this.refreshItems(htmlItems);
};

Marketplace.prototype.submitAcceptSelling = function (marketItemId, itemToken) {
  let params = {
    marketItemId: marketItemId,
    _token: itemToken
  };
  this.loadingIndicator.show();
  $.post(this.urlAccept, params, this.handleSubmitAcceptSellingResponse.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.handleSubmitAcceptSellingResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  this.updateToken(data.newToken);

  if (status === 'success') {
    this.fetchSellingItems();
    fadeBox(data.message, false);
    getAjaxEventbox();
    getAjaxResourcebox();
  } else {
    this.displayErrors(data.errors);
  }
}; //
// Tab: overview
//


Marketplace.prototype.initTabOverview = function (cfg) {
  this.initItemsCommon();
  this.urlFetchOverviewItems = cfg.urlFetchOverviewItems || null;
  this.items.on('click', '.og-button.delete', this.onClickDeleteItem.bind(this));
  this.sortType = $('#sortType').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeOverview.bind(this)
  });
  this.sortPrice = $('#sortPrice').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeOverview.bind(this)
  });
  this.pagination = $('.marketplace .pagination_wrapper').ogamePaginatable({
    page: 1,
    numPages: 1,
    _token: this.token,
    onChange: this.onPaginationChangeOverview.bind(this)
  });
  this.fetchOverviewItems();
};

Marketplace.prototype.getOverviewSorting = function () {
  let sorting = {
    type: this.sortType.getOrder(),
    price: this.sortPrice.getOrder()
  };
  return sorting;
};

Marketplace.prototype.onSortChangeOverview = function (e) {
  this.token = e.token;
  this.fetchOverviewItems();
};

Marketplace.prototype.onPaginationChangeOverview = function (e) {
  this.token = e.token;
  this.fetchOverviewItems();
};

Marketplace.prototype.onClickDeleteItem = function (e) {
  e.stopPropagation();
  e.preventDefault();
  this.loadingIndicator.show();
  let urlDelete = e.currentTarget.href;
  let params = {
    _token: this.token
  };
  let that = this;
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, this.loca.LOCA_MARKET_CANCELLATION_NOTE, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    $.post(urlDelete, params, that.handleSubmitDeleteResponse.bind(that)).done(that.onAjaxDone.bind(that));
  }, function () {
    that.loadingIndicator.hide();
  });
};

Marketplace.prototype.handleSubmitDeleteResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  this.updateToken(data.newToken);

  if (status === 'success') {
    this.fetchOverviewItems();
    getAjaxEventbox();
    getAjaxResourcebox();
  } else {
    this.displayErrors(data.errors);
  }
};

Marketplace.prototype.onItemDeleted = function () {
  this.onAjaxDone();
};

Marketplace.prototype.fetchOverviewItems = function () {
  this.loadingIndicator.show();
  let data = {
    sorting: this.getOverviewSorting(),
    pagination: this.getPagination(),
    _token: this.token
  };
  $.getJSON(this.urlFetchOverviewItems, data, this.onFetchOverviewItems.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.onFetchOverviewItems = function (data) {
  let htmlItems = data.content[data.target];
  this.updateToken(data.newToken);
  this.refreshItems(htmlItems);
}; //
// Tab: statistics
//


Marketplace.prototype.initTabStatistics = function (cfg) {
  let statisticsChartData = cfg.statisticsChartData || null;
  this.lineChart = $('#chart_container').ogameLineChart(statisticsChartData);
  $('#showRatioMetal').on('change', this.refreshLineChart.bind(this));
  $('#showRatioCrystal').on('change', this.refreshLineChart.bind(this));
  $('#showRatioDeuterium').on('change', this.refreshLineChart.bind(this));
  this.refreshLineChart();
};

Marketplace.prototype.refreshLineChart = function () {
  this.lineChart.setDataSetVisible('metal', $('#showRatioMetal').is(':checked'));
  this.lineChart.setDataSetVisible('crystal', $('#showRatioCrystal').is(':checked'));
  this.lineChart.setDataSetVisible('deuterium', $('#showRatioDeuterium').is(':checked'));
  this.lineChart.render();
}; //
// Tab: history_buying
//


Marketplace.prototype.initTabHistoryBuying = function (cfg) {
  this.initItemsCommon();
  this.urlCollectItem = cfg.urlCollectItem;
  this.urlCollectPrice = cfg.urlCollectPrice;
  this.urlFetchHistoryBuyingItems = cfg.urlFetchHistoryBuyingItems || null;
  this.sortPayment = $('#sortPayment').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeHistoryBuying.bind(this)
  });
  this.sortDate = $('#sortDate').ogameSortable({
    allowUnsorted: true,
    order: 'desc',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeHistoryBuying.bind(this)
  });
  this.pagination = $('.marketplace .pagination_wrapper').ogamePaginatable({
    page: 1,
    numPages: 1,
    _token: this.token,
    onChange: this.onPaginationChangeHistoryBuying.bind(this)
  });
  this.items.on('click', '.item a.og-button.submit.collect-item', this.onClickCollectItem.bind(this));
  this.items.on('click', '.item a.og-button.submit.collect-price', this.onClickCollectPrice.bind(this));
  this.fetchHistoryBuyingItems();
};

Marketplace.prototype.onClickCollectItem = function (e) {
  e.preventDefault();
  let marketTransactionId = $(e.currentTarget).data('transactionid');
  let itemToken = $(e.currentTarget).data('_token');
  this.submitCollectItem(marketTransactionId, itemToken);
};

Marketplace.prototype.submitCollectItem = function (marketTransactionId, itemToken) {
  let params = {
    marketTransactionId: marketTransactionId,
    _token: itemToken
  };
  this.loadingIndicator.show();
  $.post(this.urlCollectItem, params, this.handleSubmitCollectItemResponse.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.handleSubmitCollectItemResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  let statusMessage = data.statusMessage || '';
  let marketTransactionId = data.marketTransactionId || 0;
  this.updateToken(data.newToken);

  if (status === 'success') {
    $('.row.item[data-transactionid="' + marketTransactionId + '"] .col.date').show();
    $("a[data-token]").each(function () {
      $(this).data('_token', data.newToken);
      $(this).attr("data-token", data.newToken);
    });
    $('.collect-item[data-transactionid="' + marketTransactionId + '"]').parent().hide();
    fadeBox(data.message, false);
    getAjaxResourcebox();
  } else {
    this.displayErrors(data.errors);
  }
};

Marketplace.prototype.onClickCollectPrice = function (e) {
  e.preventDefault();
  let marketTransactionId = $(e.currentTarget).data('transactionid');
  let itemToken = $(e.currentTarget).data('_token');
  this.submitCollectPrice(marketTransactionId, itemToken);
};

Marketplace.prototype.submitCollectPrice = function (marketTransactionId, itemToken) {
  let params = {
    marketTransactionId: marketTransactionId,
    _token: itemToken
  };
  this.loadingIndicator.show();
  $.post(this.urlCollectPrice, params, this.handleSubmitCollectPriceResponse.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.handleSubmitCollectPriceResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  let statusMessage = data.statusMessage || '';
  let marketTransactionId = data.marketTransactionId || 0;
  this.updateToken(data.newToken);

  if (status === 'success') {
    $('.row.item[data-transactionid="' + marketTransactionId + '"] .col.date').show();
    $("a[data-token]").each(function () {
      $(this).data('_token', data.newToken);
      $(this).attr("data-token", data.newToken);
    });
    $('.collect-price[data-transactionid="' + marketTransactionId + '"]').parent().hide();
    fadeBox(data.message, false);
    getAjaxResourcebox();
  } else {
    this.displayErrors(data.errors);
  }
};

Marketplace.prototype.getHistorySorting = function () {
  return {
    price: this.sortPayment.getOrder(),
    date: this.sortDate.getOrder()
  };
};

Marketplace.prototype.fetchHistoryBuyingItems = function () {
  this.loadingIndicator.show();
  let data = {
    sorting: this.getHistorySorting(),
    pagination: this.getPagination(),
    _token: this.token
  };
  $.getJSON(this.urlFetchHistoryBuyingItems, data, this.onFetchHistoryBuyingItems.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.onFetchHistoryBuyingItems = function (data) {
  let htmlItems = data.content[data.target];
  this.updateToken(data.newToken);
  this.refreshItems(htmlItems);
};

Marketplace.prototype.onSortChangeHistoryBuying = function (e) {
  this.token = e.token;
  this.fetchHistoryBuyingItems();
}; //
// Tab: history_selling
//


Marketplace.prototype.initTabHistorySelling = function (cfg) {
  this.initItemsCommon();
  this.urlCollectItem = cfg.urlCollectItem;
  this.urlCollectPrice = cfg.urlCollectPrice;
  this.sortPayment = $('#sortPayment').ogameSortable({
    allowUnsorted: true,
    order: '',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeHistorySelling.bind(this)
  });
  this.sortDate = $('#sortDate').ogameSortable({
    allowUnsorted: true,
    order: 'desc',
    align: 'center',
    _token: this.token,
    onChange: this.onSortChangeHistorySelling.bind(this)
  });
  this.pagination = $('.marketplace .pagination_wrapper').ogamePaginatable({
    page: 1,
    numPages: 1,
    _token: this.token,
    onChange: this.onPaginationChangeHistorySelling.bind(this)
  });
  this.urlFetchHistorySellingItems = cfg.urlFetchHistorySellingItems || null;
  this.items.on('click', '.item a.og-button.submit.collect-item', this.onClickCollectItem.bind(this));
  this.items.on('click', '.item a.og-button.submit.collect-price', this.onClickCollectPrice.bind(this));
  this.fetchHistorySellingItems();
};

Marketplace.prototype.fetchHistorySellingItems = function () {
  this.loadingIndicator.show();
  let data = {
    sorting: this.getHistorySorting(),
    pagination: this.getPagination(),
    _token: this.token
  };
  $.getJSON(this.urlFetchHistorySellingItems, data, this.onFetchHistorySellingItems.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.onFetchHistorySellingItems = function (data) {
  let htmlItems = data.content[data.target];
  this.updateToken(data.newToken);
  this.refreshItems(htmlItems);
};

Marketplace.prototype.onSortChangeHistorySelling = function (e) {
  this.token = e.token;
  this.fetchHistorySellingItems();
}; //
// Tab: create_offer
//


Marketplace.prototype.initTabCreateOffer = function (cfg) {
  this.content = $('.marketplace .content');
  this.loadingIndicator = this.content.ogameLoadingIndicator();
  this.ITEM_TYPE_SHIP = cfg.itemTypes.ITEM_TYPE_SHIP;
  this.ITEM_TYPE_RESOURCE = cfg.itemTypes.ITEM_TYPE_RESOURCE;
  this.ITEM_TYPE_TRADABLE_ITEM = cfg.itemTypes.ITEM_TYPE_TRADABLE_ITEM;
  this.MARKET_ITEM_TYPE_SELL_ORDER = cfg.marketItemTypes.SELL_ORDER;
  this.MARKET_ITEM_TYPE_BUY_ORDER = cfg.marketItemTypes.BUY_ORDER;
  this.RESOURCE_TYPE_METAL = cfg.resourceTypes.RESOURCE_TYPE_METAL;
  this.RESOURCE_TYPE_CRYSTAL = cfg.resourceTypes.RESOURCE_TYPE_CRYSTAL;
  this.RESOURCE_TYPE_DEUTERIUM = cfg.resourceTypes.RESOURCE_TYPE_DEUTERIUM;
  this.urlSubmitOffer = cfg.urlSubmitOffer;
  this.marketItemTypes = cfg.marketItemTypes;
  this.formSteps = cfg.formSteps;
  this.itemTypes = cfg.itemTypes;
  this.itemOptions = cfg.itemOptions;
  this.priceTypeOptions = cfg.priceTypeOptions;
  this.currentRatio = cfg.priceValidation.currentRatio;
  this.priceRangeLower = cfg.priceValidation.priceRangeLower;
  this.priceRangeUpper = cfg.priceValidation.priceRangeUpper;
  this.defaultPriceRange = cfg.defaultPriceRange;
  this.marketFee = cfg.marketFee;
  this.itemBox = $('.marketplace #itemBox');
  this.inputMarketItemType = $('.marketplace input[name="type"]');
  this.inputItemType = $('.marketplace input[name="itemType"]');
  this.inputQuantity = $('.marketplace input[name="quantity"]');
  this.inputPrice = $('.marketplace input[name="price"]');
  this.priceLimit = $('.marketplace #priceLimit');
  this.priceLimitMin = $('.marketplace #priceLimit #priceMin');
  this.priceLimitMax = $('.marketplace #priceLimit #priceMax');
  this.priceInformation = $('#orderPriceInformation');
  this.priceToPay = $('#priceToPay');
  this.priceInTotal = $('#priceInTotal');
  this.priceRangeValue = $('#priceRangeValue');
  this.marketFeeElem = $('.marketplace #marketFee');
  this.marketFeeColElem = $('.marketplace #colMarketFee');
  this.dropDownItemId = $('.marketplace #itemId');
  this.dropDownPriceType = $('.marketplace #priceType');
  this.dropDownPriceRange = $('.marketplace #priceRange');
  this.btnSubmitOffer = $('#submitOffer');
  this.dropDownPriceType.ogameDropDown();
  this.dropDownPriceRange.ogameDropDown();
  this.btnOptSellRequest = $('#btnOptSellRequest');
  this.btnOptBuyRequest = $('#btnOptBuyRequest');
  this.btnOptSellOrder = $('#btnOptSellOrder');
  this.btnOptBuyOrder = $('#btnOptBuyOrder');
  this.btnOptShips = $('#btnOptShips');
  this.btnOptResources = $('#btnOptResources');
  this.btnOptItems = $('#btnOptItems');
  this.btnSubmitOffer.on('click', this.onClickSubmitOffer.bind(this));
  this.inputMarketItemType.on('change', this.onChangeMarketItemType.bind(this));
  this.inputItemType.on('change', this.onChangeItemType.bind(this));
  this.inputQuantity.on('blur', this.onChangeQuantity.bind(this));
  this.inputQuantity.on('focus', this.onFocusQuantity.bind(this));
  this.inputQuantity.on('keyup', this.onKeyInputQuantity.bind(this));
  this.inputPrice.on('blur', this.onChangePrice.bind(this));
  this.inputPrice.on('focus', this.onFocusPrice.bind(this));
  this.inputPrice.on('keyup', this.onKeyInputPrice.bind(this));
  this.dropDownItemId.on('change', this.onChangeItemId.bind(this));
  this.dropDownPriceType.on('change', this.onChangePriceType.bind(this));
  this.dropDownPriceRange.on('change', this.onChangePriceRange.bind(this));
  this.priceLimitMin.on('click', this.onClickPriceMin.bind(this));
  this.priceLimitMax.on('click', this.onClickPriceMax.bind(this));
  this.resetPriceType();
  this.resetMarketItemType();
  this.resetItemType();
  this.refreshAvailableItemTypes();
  this.resetPrice();
  this.resetPriceRange();
  this.refreshMarketItemTypes();
  this.refreshFormSteps();
  this.refreshItemTypes();
  this.refreshItemIdOptions();
  this.refreshItemId();
  this.refreshItemBox();
  this.refreshPriceRangeVisiblity();
  this.refreshPrice();
};

Marketplace.prototype.onClickSubmitOffer = function (e) {
  e.preventDefault();
  this.submitOffer();
};

Marketplace.prototype.refreshAvailableItemTypes = function () {
  let minQuantity = this.getMinQuantityByItemType(this.ITEM_TYPE_SHIP);
  let itemOptions = this.getItemOptionsByItemType(this.ITEM_TYPE_SHIP, minQuantity);

  if (this.MARKET_ITEM_TYPE_SELL_ORDER === this.marketItemType) {
    this.marketFeeColElem.show();

    if (itemOptions.length == 0) {
      this.btnOptShips.attr('disabled', 'disabled');
      $("label[for='btnOptShips']").addClass('disabled');
    }
  } else if (this.MARKET_ITEM_TYPE_BUY_ORDER === this.marketItemType) {
    this.marketFeeColElem.hide();
    this.btnOptShips.removeAttr('disabled');
    $("label[for='btnOptShips']").removeClass('disabled');
  }

  minQuantity = this.getMinQuantityByItemType(this.ITEM_TYPE_TRADABLE_ITEM);
  itemOptions = this.getItemOptionsByItemType(this.ITEM_TYPE_TRADABLE_ITEM, minQuantity);

  if (this.MARKET_ITEM_TYPE_SELL_ORDER === this.marketItemType) {
    this.marketFeeColElem.show();

    if (itemOptions.length == 0) {
      this.btnOptItems.attr('disabled', 'disabled');
      $("label[for='btnOptItems']").addClass('disabled');
    }
  } else if (this.MARKET_ITEM_TYPE_BUY_ORDER === this.marketItemType) {
    this.marketFeeColElem.hide();
    this.btnOptItems.removeAttr('disabled');
    $("label[for='btnOptItems']").removeClass('disabled');
  }
};

Marketplace.prototype.submitOffer = function () {
  let params = {
    marketItemType: this.marketItemType,
    itemType: this.itemType,
    itemId: this.itemId,
    quantity: this.quantity,
    priceType: this.priceType,
    price: this.price,
    _token: this.token
  };

  if (this.isOrder()) {
    params.priceRange = this.priceRange;
  }

  this.loadingIndicator.show();
  $.post(this.urlSubmitOffer, params, this.handleSubmitOfferResponse.bind(this)).done(this.onAjaxDone.bind(this));
};

Marketplace.prototype.handleSubmitOfferResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  this.updateToken(data.newToken);

  if (status === 'success') {
    window.location = data.redirectUrl;
  } else {
    this.displayErrors(data.errors);
  }
};

Marketplace.prototype.resetMarketItemType = function () {
  this.setMarketItemType(this.getFirstMarketItemType());
};

Marketplace.prototype.setMarketItemType = function (marketItemType) {
  let marketItemTypeOld = this.marketItemType;
  this.marketItemType = parseInt(marketItemType);

  if (this.marketItemType !== marketItemTypeOld) {
    if (this.marketItemType === this.MARKET_ITEM_TYPE_BUY_ORDER) {
      this.priceInformation.show();
    }

    if (this.marketItemType === this.MARKET_ITEM_TYPE_SELL_ORDER) {
      this.priceInformation.hide();
    }

    this.resetItemType();
    this.resetItemId();
    this.refreshAvailableItemTypes();
    this.refreshItemTypes();
    this.refreshItemIdOptions();
    this.refreshItemId();
    this.refreshItemBox();
    this.refreshFormSteps();
    this.refreshPriceRangeVisiblity();
  }
};

Marketplace.prototype.resetItemType = function () {
  this.setItemType(this.getFirstItemType());
};

Marketplace.prototype.setItemType = function (itemType) {
  let itemTypeOld = this.itemType;
  this.itemType = parseInt(itemType);

  if (itemTypeOld !== this.itemType) {
    this.resetItemId();
    this.resetPriceTypeOnEqualResource();
    this.refreshItemTypes();
    this.refreshItemIdOptions();
    this.refreshItemId();
    this.refreshItemBox();
  }
};

Marketplace.prototype.resetItemId = function () {
  this.setItemId(this.getFirstItemId(this.itemType));
};

Marketplace.prototype.setItemId = function (itemId) {
  // tradable items use string ids
  if (this.itemType !== this.ITEM_TYPE_TRADABLE_ITEM) {
    itemId = parseInt(itemId);
  }

  let itemIdOld = this.itemId;
  this.itemId = itemId;

  if (itemIdOld !== this.itemId) {
    this.refreshItemBox();
    this.resetQuantity();
    this.resetPriceTypeOnEqualResource();
  }
};

Marketplace.prototype.resetPriceTypeOnEqualResource = function () {
  // can not trade e.g. metal for metal
  if (this.itemType === this.ITEM_TYPE_RESOURCE && this.itemId === this.priceType) {
    switch (this.itemId) {
      case this.RESOURCE_TYPE_METAL:
        this.setPriceType(this.RESOURCE_TYPE_CRYSTAL);
        break;

      case this.RESOURCE_TYPE_CRYSTAL:
        this.setPriceType(this.RESOURCE_TYPE_DEUTERIUM);
        break;

      case this.RESOURCE_TYPE_DEUTERIUM:
        this.setPriceType(this.RESOURCE_TYPE_METAL);
        break;
    }
  }
};

Marketplace.prototype.getDefaultQuantity = function () {
  let itemOption = this.getItemOption(this.itemType, this.itemId);
  return itemOption.minQuantity;
};

Marketplace.prototype.resetQuantity = function () {
  this.setQuantity(this.getDefaultQuantity(), true);
};

Marketplace.prototype.setQuantity = function (quantity, refresh) {
  refresh = refresh || false;
  let quantityOld = this.quantity;
  let itemOption = this.getItemOption(this.itemType, this.itemId);
  let quantityMax = itemOption !== undefined ? Math.min(itemOption.quantity, itemOption.maxQuantity) : 0;
  quantityMax = Math.min(quantityMax, this.constants.MARKET_MAX_QUANTITY);

  if (this.isSelling()) {
    this.quantity = clampInt(quantity, itemOption.minQuantity, quantityMax);
  }

  if (this.isBuying()) {
    this.quantity = clampInt(quantity, itemOption.minQuantity, this.constants.MARKET_MAX_QUANTITY);
  }

  if (this.quantity !== quantityOld || this.quantity !== parseInt(quantity) || refresh === true) {
    this.resetPrice();
    this.refreshQuantity();
    this.refreshPrice();
    this.refreshPriceLimit();
  }
};

Marketplace.prototype.resetPrice = function () {
  let price = this.getPriceCalculated(this.quantity);
  this.setPrice(price);
};

Marketplace.prototype.setPrice = function (price) {
  let priceOld = this.price;
  let priceCalculated = this.getPriceCalculated(this.quantity);
  let priceMin = this.getPriceMin(this.quantity);
  let priceMax = this.getPriceMax(this.quantity);

  if (priceCalculated === undefined || priceMin === undefined || priceMax === undefined || this.quantity === 0) {
    this.price = 0;
  } else {
    this.price = clampFloat(price, priceMin, priceMax);
  }

  if (this.price !== priceOld || this.price !== price) {
    this.refreshPrice();
    this.refreshPriceValidation();
    this.refreshPriceLimit();
  }
};

Marketplace.prototype.resetPriceType = function () {
  this.setPriceType(this.getFirstResourceType());
  this.refreshPriceType();
};

Marketplace.prototype.setPriceType = function (priceType) {
  let priceTypeOld = this.priceType;
  this.priceType = parseInt(priceType);

  if (this.priceType !== priceTypeOld) {
    this.resetPrice();
    this.refreshPriceType();
  }
};

Marketplace.prototype.resetPriceRange = function () {
  this.setPriceRange(this.defaultPriceRange);
};

Marketplace.prototype.setPriceRange = function (priceRange) {
  let priceRangeOld = this.priceRange;
  this.priceRange = parseInt(priceRange);

  if (this.priceRange !== priceRangeOld) {
    this.refreshPrice();
  }
};

Marketplace.prototype.onChangeMarketItemType = function (e) {
  this.setMarketItemType($('.marketplace input[name="type"]:checked').val());
};

Marketplace.prototype.onChangeItemType = function (e) {
  this.setItemType($('.marketplace input[name="itemType"]:checked').val());
};

Marketplace.prototype.onChangeItemId = function (e) {
  this.setItemId(this.dropDownItemId.val());
};

Marketplace.prototype.onChangeQuantity = function (e) {
  this.setQuantity(this.inputQuantity.val());
};

Marketplace.prototype.onFocusQuantity = function (e) {
  this.inputQuantity.val('');
};

Marketplace.prototype.onKeyInputQuantity = function (e) {
  if (e.which == 75) {
    let val = parseInt($(e.target).val()) || 0;

    if (val == 0) {
      val = 1;
    }

    val = val + '000';
    $(e.target).val(val);
  }
};

Marketplace.prototype.onChangePrice = function (e) {
  if (this.quantity > 0) {
    this.setPrice(parseFloat(this.inputPrice.val()));
  } else {
    this.setPrice(0);
  }
};

Marketplace.prototype.onFocusPrice = function (e) {
  this.inputPrice.val('');
};

Marketplace.prototype.onKeyInputPrice = function (e) {
  if (e.which == 75) {
    let val = parseInt($(e.target).val()) || 0;

    if (val == 0) {
      val = 1;
    }

    val = val + '000';
    $(e.target).val(val);
  }
};

Marketplace.prototype.onChangePriceType = function (e) {
  this.setPriceType(this.dropDownPriceType.val());
};

Marketplace.prototype.onChangePriceRange = function (e) {
  this.setPriceRange(this.dropDownPriceRange.val());
  this.refreshPriceInformation();
};

Marketplace.prototype.refreshMarketItemTypes = function () {
  this.btnOptSellOrder.prop('checked', this.marketItemType === this.MARKET_ITEM_TYPE_SELL_ORDER);
  this.btnOptBuyOrder.prop('checked', this.marketItemType === this.MARKET_ITEM_TYPE_BUY_ORDER);
};

Marketplace.prototype.refreshFormSteps = function () {
  let formSteps = this.formSteps[this.marketItemType] || [];
  $('.marketplace .og-sub-step.sub-step-1').html(formSteps[0] || '');
  $('.marketplace .og-sub-step.sub-step-2').html(formSteps[1] || '');
  $('.marketplace .og-sub-step.sub-step-3').html(formSteps[2] || '');
};

Marketplace.prototype.refreshItemTypes = function () {
  this.btnOptShips.prop('checked', this.itemType === this.ITEM_TYPE_SHIP);
  this.btnOptResources.prop('checked', this.itemType === this.ITEM_TYPE_RESOURCE);
  this.btnOptItems.prop('checked', this.itemType === this.ITEM_TYPE_TRADABLE_ITEM);
};

Marketplace.prototype.refreshItemBox = function () {
  let itemOption = this.getItemOption(this.itemType, this.itemId);

  if (itemOption) {
    let html = '';

    if (itemOption.type === this.ITEM_TYPE_TRADABLE_ITEM) {
      html = '<img src="' + itemOption.itemImage + '"/>';
    } else {
      html = '<div class="sprite ' + itemOption.cssClass + '"></div>';
    }

    this.itemBox.find('.thumbnail').html(html);
    this.itemBox.find('.quantity').html(tsdpkt(itemOption.quantity));
  } else {
    this.itemBox.find('.thumbnail').html('');
    this.itemBox.find('.quantity').html('-');
  }
};

Marketplace.prototype.refreshItemIdOptions = function () {
  this.dropDownItemId.ogameDropDown('destroy');
  this.dropDownItemId.html('');
  let htmlOptions = '';

  if (this.ITEM_TYPE_SHIP === this.itemType && this.MARKET_ITEM_TYPE_SELL_ORDER === this.marketItemType) {
    this.itemOptions.ships.forEach(function (option) {
      if (option.quantity > 0) {
        htmlOptions += '<option value="' + option.value + '">' + option.name + '</option>';
      }
    });
  }

  if (this.ITEM_TYPE_SHIP === this.itemType && this.MARKET_ITEM_TYPE_BUY_ORDER === this.marketItemType) {
    this.itemOptions.ships.forEach(function (option) {
      htmlOptions += '<option value="' + option.value + '">' + option.name + '</option>';
    });
  }

  if (this.ITEM_TYPE_RESOURCE === this.itemType) {
    this.itemOptions.resources.forEach(function (option) {
      htmlOptions += '<option value="' + option.value + '">' + option.name + '</option>';
    });
  }

  if (this.ITEM_TYPE_TRADABLE_ITEM === this.itemType && this.MARKET_ITEM_TYPE_SELL_ORDER === this.marketItemType) {
    this.itemOptions.items.forEach(function (option) {
      if (option.quantity > 0) {
        htmlOptions += '<option value="' + option.value + '">' + option.name + '</option>';
      }
    });
  }

  if (this.ITEM_TYPE_TRADABLE_ITEM === this.itemType && this.MARKET_ITEM_TYPE_BUY_ORDER === this.marketItemType) {
    this.itemOptions.items.forEach(function (option) {
      htmlOptions += '<option value="' + option.value + '">' + option.name + '</option>';
    });
  }

  this.dropDownItemId.html(htmlOptions).ogameDropDown();
};

Marketplace.prototype.refreshItemId = function () {
  this.dropDownItemId.find('option').removeAttr('selected');

  if (this.itemId) {
    this.dropDownItemId.find('option[value="' + this.itemId + '"]').attr('selected', 'selected');
  }
};

Marketplace.prototype.refreshQuantity = function () {
  this.inputQuantity.val(this.quantity);
};

Marketplace.prototype.refreshPriceRangeVisiblity = function () {
  if (this.isOrder()) {
    $('#colPriceRange').show();
  } else {
    $('#colPriceRange').hide();
  }
};

Marketplace.prototype.refreshPrice = function () {
  this.refreshPriceRange();
  let priceTotal = parseInt(this.price);
  this.inputPrice.val(priceTotal);
  this.refreshPriceLimit();
  this.refreshMarketFee();
  this.refreshPriceInformation();
};

Marketplace.prototype.refreshPriceType = function () {
  this.dropDownPriceType.find('option').removeAttr('selected');

  if (this.priceType) {
    this.dropDownPriceType.val(this.priceType);
    this.dropDownPriceType.find('option[value="' + this.priceType + '"]').attr('selected', 'selected');
    this.dropDownPriceType.ogameDropDown('refresh');
  }
};

Marketplace.prototype.refreshPriceRange = function () {
  this.dropDownPriceRange.find('option').removeAttr('selected');

  if (this.priceRange) {
    this.dropDownPriceRange.find('option[value="' + this.priceRange + '"]').attr('selected', 'selected');
    this.dropDownPriceRange.val(this.priceRange);
    this.dropDownPriceRange.ogameDropDown('refresh');
  }
};

Marketplace.prototype.refreshPriceLimit = function () {
  let priceMin = this.getPriceMin(this.quantity);
  let priceMax = this.getPriceMax(this.quantity);

  if (priceMin === undefined || priceMax === undefined) {
    this.priceLimitMin.html('');
    this.priceLimitMax.html('');
    this.priceLimitMin.data('priceMin', 0);
    this.priceLimitMax.data('priceMax', 0);
  } else {
    this.priceLimitMin.html(tsdpkt(priceMin));
    this.priceLimitMin.data('priceMin', priceMin);
    this.priceLimitMax.html(tsdpkt(priceMax));
    this.priceLimitMax.data('priceMax', priceMax);
  }
};

Marketplace.prototype.refreshPriceValidation = function () { };

Marketplace.prototype.refreshMarketFee = function () {
  let priceTypeOption = this.getPriceTypeOption(this.priceType);

  if (this.isOrder()) {
    let priceMin = this.getPriceMin(this.quantity);
    let priceMax = this.getPriceMax(this.quantity);
    let feeMin = Math.floor(this.price * (1.0 - this.priceRange / 100) * this.marketFee);
    let feeMax = Math.floor(this.price * (1.0 + this.priceRange / 100) * this.marketFee);
    this.marketFeeElem.html(tsdpkt(feeMin) + ' - ' + tsdpkt(feeMax) + ' ' + priceTypeOption.name);
  } else {
    let fee = Math.floor(this.price * this.marketFee);
    this.marketFeeElem.html(tsdpkt(fee) + ' ' + priceTypeOption.name);
  }
};

Marketplace.prototype.refreshPriceInformation = function () {
  let priceToPayCalc = Math.floor(this.price * (1 + $("#priceRange option:selected").val() / 100));
  this.priceToPay.html(tsdpkt(priceToPayCalc));
  this.priceInTotal.html(tsdpkt(this.price));
  this.priceRangeValue.html($("#priceRange option:selected").text());
};

Marketplace.prototype.getFirstMarketItemType = function () {
  return parseInt(this.marketItemTypes[Object.keys(this.marketItemTypes)[0]]);
};

Marketplace.prototype.getFirstItemType = function () {
  let itemType = parseInt(this.itemTypes[Object.keys(this.itemTypes)[0]]);
  let minQuantity = this.getMinQuantityByItemType(itemType);
  let itemOptions = this.getItemOptionsByItemType(itemType, minQuantity);

  if (itemOptions.length == 0) {
    return this.ITEM_TYPE_RESOURCE;
  }

  return parseInt(this.itemTypes[Object.keys(this.itemTypes)[0]]);
};

Marketplace.prototype.getMinQuantityByItemType = function (itemType) {
  if ((this.ITEM_TYPE_TRADABLE_ITEM === itemType || this.ITEM_TYPE_SHIP === itemType) && this.MARKET_ITEM_TYPE_SELL_ORDER === this.marketItemType) {
    return 1;
  }

  return 0;
};

Marketplace.prototype.getItemOptionsByItemType = function (itemType, minQuantity) {
  let itemOptionsSelected = [];

  if (itemType === undefined) {
    return itemOptionsSelected;
  }

  let items;

  switch (itemType) {
    case this.ITEM_TYPE_SHIP:
      items = this.itemOptions.ships;
      break;

    case this.ITEM_TYPE_RESOURCE:
      items = this.itemOptions.resources;
      break;

    case this.ITEM_TYPE_TRADABLE_ITEM:
      items = this.itemOptions.items;
      break;
  }

  for (let i = 0; i < items.length; i++) {
    if (items[i].quantity >= minQuantity) {
      itemOptionsSelected.push(items[i]);
    }
  }

  return itemOptionsSelected;
};

Marketplace.prototype.getFirstItemId = function (itemType) {
  let minQuantity = this.getMinQuantityByItemType(itemType);
  let itemOptions = this.getItemOptionsByItemType(itemType, minQuantity);
  return itemOptions.length > 0 ? itemOptions[0].value : undefined;
};

Marketplace.prototype.getItemOption = function (itemType, itemId) {
  if (itemType === undefined) {
    return undefined;
  }

  let minQuantity = this.getMinQuantityByItemType(itemType);
  let itemOptions = this.getItemOptionsByItemType(itemType, minQuantity);
  return itemOptions.find(function (itemOption) {
    return itemOption.value === itemId;
  });
};

Marketplace.prototype.getPriceTypeOption = function (priceType) {
  return this.priceTypeOptions.find(function (priceTypeOption) {
    return priceTypeOption.value === priceType;
  });
};

Marketplace.prototype.getFirstResourceType = function () {
  return this.itemOptions.resources[0].value;
};

Marketplace.prototype.isOrder = function () {
  return this.marketItemType === this.MARKET_ITEM_TYPE_BUY_ORDER || this.marketItemType === this.MARKET_ITEM_TYPE_SELL_ORDER;
};

Marketplace.prototype.isBuying = function () {
  return this.marketItemType === this.MARKET_ITEM_TYPE_BUY_ORDER;
};

Marketplace.prototype.isSelling = function () {
  return this.marketItemType === this.MARKET_ITEM_TYPE_SELL_ORDER;
};

Marketplace.prototype.displayErrors = function (errors) {
  // only display the first error
  let error = errors[0] || undefined;

  if (error) {
    fadeBox(error.message, true);
  }
};

Marketplace.prototype.isPriceValid = function () {
  let priceCalculated = this.getPriceCalculated(this.quantity);
  let priceMin = this.getPriceMin(this.quantity);
  let priceMax = this.getPriceMax(this.quantity);

  if (priceCalculated === undefined || priceMin === undefined || priceMax === undefined) {
    return false;
  }

  return priceMin < priceCalculated && priceCalculated < priceMax;
};

Marketplace.prototype.getPriceCalculated = function (quantity) {
  let itemOption = this.getItemOption(this.itemType, this.itemId);

  if (itemOption === undefined) {
    return undefined;
  }

  return Math.floor(this.convertMCDTo(itemOption.priceCalculatedInMCD * quantity, this.priceType));
};

Marketplace.prototype.getPriceMin = function (quantity) {
  let priceCalculated = this.getPriceCalculated(quantity);

  if (priceCalculated !== undefined) {
    return this.calcMinPrice(priceCalculated);
  }

  return undefined;
};

Marketplace.prototype.getPriceMax = function (quantity) {
  let priceCalculated = this.getPriceCalculated(quantity);

  if (priceCalculated !== undefined) {
    return this.calcMaxPrice(priceCalculated);
  }

  return undefined;
};

Marketplace.prototype.convertMCDTo = function (mcd, priceType) {
  switch (priceType) {
    case this.RESOURCE_TYPE_METAL:
      return this.convertMCDToMetal(mcd);

    case this.RESOURCE_TYPE_CRYSTAL:
      return this.convertMCDToCrystal(mcd);

    case this.RESOURCE_TYPE_DEUTERIUM:
      return this.convertMCDToDeuterium(mcd);
  }

  return 0;
};

Marketplace.prototype.convertMCDToMetal = function (mcd) {
  return mcd;
};

Marketplace.prototype.convertMCDToCrystal = function (mcd) {
  return mcd * (this.currentRatio.crystal / this.currentRatio.metal);
};

Marketplace.prototype.convertMCDToDeuterium = function (mcd) {
  return mcd * (this.currentRatio.deuterium / this.currentRatio.metal);
};

Marketplace.prototype.calcMinPrice = function (priceCalculated) {
  return Math.max(Math.floor(priceCalculated * (1.0 - this.priceRangeLower)), 1);
};

Marketplace.prototype.calcMaxPrice = function (priceCalculated) {
  return Math.floor(priceCalculated * (1.0 + this.priceRangeUpper));
};

Marketplace.prototype.getMetalAvailable = function () {
  return this.getResourceAvailable(this.RESOURCE_TYPE_CRYSTAL);
};

Marketplace.prototype.getCrystalAvailable = function () {
  return this.getResourceAvailable(this.RESOURCE_TYPE_CRYSTAL);
};

Marketplace.prototype.getDeuteriumAvailable = function () {
  return this.getResourceAvailable(this.RESOURCE_TYPE_CRYSTAL);
};

Marketplace.prototype.getResourceAvailable = function (resourceType) {
  let itemOption = this.getItemOption(this.ITEM_TYPE_RESOURCE, resourceType);
  return itemOption !== undefined ? itemOption.quantity : 0;
};
function Missile(cfg) {
  this.token = cfg.token;
  this.interceptor = cfg.interceptor;
  this.maxInterceptor = cfg.maxInterceptor;
  this.interplanetary = cfg.interplanetary;
  this.maxInterplanetary = cfg.maxInterplanetary;
  this.urlMissileDestroy = cfg.urlMissileDestroy || null;
  this.initCommon(cfg);
}

Missile.prototype.onAjaxDone = function (response) {
  let data = JSON.parse(response);

  if (data.status === 'success') {
    $("#rocketsilo").parents('.overlayDiv').dialog('close');
    let technologyId = $("#technologydetails").data('technology-id');
    technologyDetails.show(technologyId);
    this.deattachCommon();
    $('.rocketlayer').remove();
  }
};

Missile.prototype.initCommon = function (cfg) {
  if ($('.rocketlayer').length > 1) {
    for (let i = 0; i < $('.rocketlayer').length - 1; i++) {
      $($('.rocketlayer')[i]).remove();
    }
  }

  this.missileInterceptor = $('#rocketsilo #destroy_' + this.interceptor);
  this.missileInterplanetary = $('#rocketsilo #destroy_' + this.interplanetary);
  this.destroyButton = $('#rocketsilo #destroyMissiles');
  this.deattachCommon();
  this.missileInterceptor.on('focus', this.onFocusInterceptor.bind(this));
  this.missileInterceptor.on('keyup', this.onKeyInputInterceptor.bind(this));
  this.missileInterplanetary.on('focus', this.onFocusInterplanetary.bind(this));
  this.missileInterplanetary.on('keyup', this.onKeyInputInterplanetary.bind(this));
  this.destroyButton.on('click', this.onClickButtonDestroy.bind(this));
};

Missile.prototype.deattachCommon = function () {
  this.missileInterceptor.off('focus');
  this.missileInterceptor.off('keyup');
  this.missileInterplanetary.off('focus');
  this.missileInterplanetary.off('keyup');
  this.destroyButton.off('click');
};

Missile.prototype.onFocusInterceptor = function (e) {
  this.missileInterceptor.val('');
};

Missile.prototype.onKeyInputInterceptor = function (e) {
  var value = $(e.target).val();

  if (typeof value !== undefined && value !== "") {
    intVal = Math.abs(getValue(value));
    intVal = Math.min(intVal, this.maxInterceptor);
    $(e.target).val(intVal);
  }
};

Missile.prototype.onFocusInterplanetary = function (e) {
  this.missileInterplanetary.val('');
};

Missile.prototype.onKeyInputInterplanetary = function (e) {
  var value = $(e.target).val();

  if (typeof value !== undefined && value !== "") {
    intVal = Math.abs(getValue(value));
    intVal = Math.min(intVal, this.maxInterplanetary);
    $(e.target).val(intVal);
  }
};

Missile.prototype.onClickButtonDestroy = function (e) {
  e.preventDefault();
  let data = {
    interceptorMissile: this.missileInterceptor.val() || 0,
    interplanetaryMissile: this.missileInterplanetary.val() || 0,
    _token: this.token
  };
  $.post(this.urlMissileDestroy, data, this.onDestroyMissiles.bind(this)).done(this.onAjaxDone.bind(this));
};

Missile.prototype.onDestroyMissiles = function (response) {
  let data = JSON.parse(response);
  this.token = data.newAjaxToken;
  token = data.newAjaxToken;

  if (data.status === 'success') {
    fadeBox(data.message, false);
  } else {
    fadeBox(data.message, true);
  }
};
$(function () {
  $('.slideIn').on('click', function () {
    loadDetails($(this).data('type'));
  });
  $('#detail').on('click', '.close_details', function () {
    $('#detail').hide();
  });
});
var textDestination = [];
textDestination[0] = "diameterField";
textDestination[1] = "diameterContentField";
textDestination[2] = "temperatureField";
textDestination[3] = "temperatureContentField";
textDestination[4] = "positionField";
textDestination[5] = "positionContentField";
textDestination[6] = "scoreField";
textDestination[7] = "scoreContentField";
textDestination[8] = "honorField";
textDestination[9] = "honorContentField";

function type() {
  if (typeof animatedOverview === 'undefined' || animatedOverview) {
    var destination = document.getElementById(textDestination[currentIndex]);

    if (destination) {
      if (textContent[currentIndex].substr(currentChar, 1) == "<" && linetwo != 1) {
        while (textContent[currentIndex].substr(currentChar, 1) != ">") {
          currentChar++;
        }
      }

      if (linetwo == 1) {
        destination.innerHTML = textContent[currentIndex];
        currentChar = destination.innerHTML = textContent[currentIndex].length + 1;
      } else {
        destination.innerHTML = textContent[currentIndex].substr(0, currentChar) + "_";
        currentChar++;
      }

      if (currentChar > textContent[currentIndex].length) {
        destination.innerHTML = textContent[currentIndex];
        currentIndex++;
        currentChar = 0;

        if (currentIndex < textContent.length) {
          type();
        }
      } else {
        setTimeout("type()", 15);
      }
    }
  } else {
    for (var i = 0; i < textDestination.length; i++) {
      var destEl = document.getElementById(textDestination[i]);
      if (destEl) {
        destEl.innerHTML = textContent[i];
      }
    }
  }
}

function initType() {
  type();
}
function OGamePaginatable(container, data) {
  this.container = container;
  this.page = data.page || 0;
  this.numPages = data.numPages || 0;
  this.size = data.size || 10;
  this.token = data.token || null;
  this.onChange = data.onChange || null;
}

OGamePaginatable.prototype.init = function () {
  let label = this.container.text();
  let html = '<ul class="og-paginatable"></ul>';
  this.element = $(html);
  this.container.html(this.element);
  $(this.element).on('click', 'li', this.handleClick.bind(this));
  this.refresh();
};

OGamePaginatable.prototype.handleClick = function (e) {
  let page = $(e.currentTarget).data('page');

  switch (page) {
    case 'page-first':
      this.page = 1;
      break;

    case 'page-left':
      this.page = clampInt(parseInt(this.page - 1), 1, this.numPages);
      break;

    case 'page-last':
      this.page = this.numPages;
      break;

    case 'page-right':
      this.page = clampInt(parseInt(this.page + 1), 1, this.numPages);
      break;

    default:
      this.page = clampInt(parseInt(page), 1, this.numPages);
      break;
  }

  this.refresh();
  this.notifyChange();
};

OGamePaginatable.prototype.update = function (data) {
  this.page = data.page || this.page;
  this.numPages = data.numPages || this.numPages;
  this.token = data.token || this.token;
  this.refresh();
};

OGamePaginatable.prototype.getPage = function () {
  return this.page;
};

OGamePaginatable.prototype.getNumPages = function () {
  return this.numPages;
};

OGamePaginatable.prototype.notifyChange = function () {
  if (this.onChange) {
    this.onChange({
      page: this.page,
      numPages: this.numPages,
      _token: this.token
    });
  }
};

OGamePaginatable.prototype.refresh = function () {
  if (this.numPages === 0) {
    this.element.html('-');
    return;
  }

  let pageStart = this.page - Math.floor(this.size / 2);
  let pageEnd = pageStart + this.size;

  if (pageStart < 1) {
    let delta = 1 - pageStart;
    pageStart += delta;
    pageEnd += delta;
  } else if (pageEnd > this.numPages) {
    let delta = this.numPages - pageEnd;
    pageStart += delta;
    pageEnd += delta;
  }

  pageStart = clampInt(pageStart, 1, this.numPages);
  pageEnd = clampInt(pageEnd, 1, this.numPages);
  let pages = [];
  pages.push('<li data-page="page-first">&lt;&lt;</li>');
  pages.push('<li data-page="page-left">&lt;</li>');

  for (let page = pageStart; page <= pageEnd; ++page) {
    let stateClass = page === this.page ? 'active' : '';
    pages.push('<li data-page="' + page + '" class="' + stateClass + '">' + page + '</li>');
  }

  pages.push('<li data-page="page-right">&gt;</li>');
  pages.push('<li data-page="page-last">&gt;&gt;</li>');
  this.element.html(pages.join(''));
};

(function ($) {
  $.fn.ogamePaginatable = function (data) {
    if (this.length > 0) {
      let that = $(this[0]);
      let localData = data || {};
      let paginatable = that.data('ogamePaginatable');

      if (paginatable == null) {
        paginatable = new OGamePaginatable(that, localData);
        $(this).data('ogamePaginatable', paginatable);
        paginatable.init();
      }

      return paginatable;
    }

    return null;
  };
})(jQuery);
function PercentageBar(elem) {
  this.elem = $(elem);
  this.elem.data('percentageBarInstance', this);
  this.elem.disableSelection();
  this.value = parseFloat(this.elem.attr('value') || 10 * 2);
  this.minValue = parseInt(this.elem.attr('minValue') || 1 / 2);
  this.steps = parseInt(this.elem.attr('steps') || 10 * 2);
  this.stepSize = parseInt(this.elem.attr('stepSize') || 10 * 2);
  this.useHalfStep = this.elem.attr('useHalfStep') === 'true' || false;
  this.barFactor = 1;
  this.valueOnEnter = null;
  this.isDragging = false;
  this.init();
  this.updateBar();
}

PercentageBar.prototype.init = function () {
  if (this.useHalfStep) {
    this.barFactor = 2;
  }

  this.initBar();
  this.initSteps();

  if (document.createTouch === undefined) {
    this.elem.on('mouseup', this.onMouseUp.bind(this));
    this.elem.on('mousemove', this.onMouseMove.bind(this));
    this.elem.on('mouseenter', this.onMouseEnter.bind(this));
    this.elem.on('mouseleave', this.onMouseLeave.bind(this));
  } else {
    this.elem.on('touchstart', this.onTouchStart.bind(this));
    this.elem.on('touchmove', this.onTouchMove.bind(this));
    this.elem.on('touchend', this.onTouchEnd.bind(this));
  }
};

PercentageBar.prototype.initSteps = function () {
  let html = '<div class="steps">';

  for (let i = 0; i < this.steps; ++i) {
    let label = (i + 1) * this.stepSize;
    html += '<div class="step' + (this.stepSize === 10 ? ' step2' : '') + '"  style="cursor: pointer" onclick="" data-step="' + (i + 1) / this.barFactor + '">' + label + '</div>';
  }

  this.elem.append(html);
};

PercentageBar.prototype.initBar = function () {
  let html = '<div class="bar"></bar>';
  this.elem.append(html);
};

PercentageBar.prototype.updateDrag = function (e) {
  let xMin = this.elem.offset().left;
  let xMax = xMin + this.elem.outerWidth();
  let xCurrent = e.pageX;
  let value = this.calcValue(xCurrent, xMin, xMax);
  this.setValue(value);
};

PercentageBar.prototype.onMouseUp = function (e) {
  if (this.valueOnEnter) {
    this.valueOnEnter = this.getValue();
    this.setValue(this.valueOnEnter);
  }

  this.updateDrag(e);
};

PercentageBar.prototype.onMouseMove = function (e) {
  this.updateDrag(e);
};

PercentageBar.prototype.onMouseEnter = function (e) {
  this.valueOnEnter = this.getValue();
};

PercentageBar.prototype.onMouseLeave = function (e) {
  if (this.valueOnEnter > 0) {
    this.setValue(this.valueOnEnter);
  }
};
/**
 * TOUCH EVENTS
 */


PercentageBar.prototype.onTouchStart = function (e) {
  this.startDrag();
};

PercentageBar.prototype.onTouchMove = function (e) { };

PercentageBar.prototype.onTouchEnd = function (e) {
  if (this.valueOnEnter) {
    this.valueOnEnter = this.getValue();
    this.setValue(this.valueOnEnter);
  }

  this.updateDragTouch(e);
  this.stopDrag();
};

PercentageBar.prototype.startDrag = function () {
  this.isDragging = true;
  this.valueOnEnter = this.getValue();
};

PercentageBar.prototype.stopDrag = function () {
  this.isDragging = false;
};

PercentageBar.prototype.updateDragTouch = function (e) {
  if (this.isDragging === true) {
    let xMin = this.elem.offset().left;
    let xMax = xMin + this.elem.outerWidth();
    let xCurrent = e.originalEvent.pageX;

    if (xCurrent === 0) {
      xCurrent = e.originalEvent.changedTouches[0].pageX;
    }

    let value = this.calcValue(xCurrent, xMin, xMax);
    this.setValue(value);
  }
};

PercentageBar.prototype.calcValue = function (xCurrent, xMin, xMax) {
  let x = clampInt(xCurrent, xMin, xMax);
  let percent = (x - xMin) / (xMax - xMin);
  let valueMin = Math.floor(percent * this.steps);
  let valueMax = Math.ceil(percent * this.steps);
  let value = Math.round((valueMax + valueMin) / 2) / this.barFactor;
  return value;
};

PercentageBar.prototype.setValue = function (valueNew) {
  let valueOld = this.value;
  this.value = clampFloat(valueNew, this.minValue, this.steps);

  if (valueOld !== valueNew) {
    this.elem.trigger($.Event('change', {
      value: this.value
    }));
  }

  this.updateBar();
};

PercentageBar.prototype.getValue = function () {
  return this.value;
};

PercentageBar.prototype.updateBar = function () {
  let xMin = this.elem.offset().left;
  let xMax = xMin + this.elem.outerWidth();
  let width = parseInt(this.value / this.steps * (xMax - xMin) * this.barFactor);
  this.elem.find('.bar').width(width);
  this.elem.find('.step').toggleClass('selected', false);
  this.elem.find('.step[data-step="' + this.value + '"]').toggleClass('selected', true);
};

function addPercentageBarPlugin() {
  (function (jQ) {
    jQ.fn.percentageBar = function (options) {
      let percentageBarInstance = new PercentageBar(this, options);
      return this;
    };
  })(jQuery);
}
$(function () {
  $(".percentSelector").each(function () {
    PercentSelector.initBar(this);
  });
});
var PercentSelector = {};
PercentSelector.fallbackMode = false; //($.browser.msie && $.browser.version < 9);
//This will init a bar (calling this directly is useful for re-doing a bar's sizes in the event it's been resized).

PercentSelector.initBar = function (bar) {
  if (!bar) return;
  var $bar = $(bar);
  var height = $bar.innerHeight();
  $bar.children(".PBcolorGrad").remove();
  $bar.children(".PBoverlay").remove();
  var opcAttr = $bar.attr("onpercentchange");

  if (opcAttr) {
    if (typeof opcAttr == "function") {
      $bar.get(0).onpercentchange = opcAttr;
    } else if (typeof opcAttr == "string") {
      if (/^function/.test(opcAttr)) {
        eval("$bar.get(0).onpercentchange = " + opcAttr);
      } else {
        eval("$bar.get(0).onpercentchange = function() {" + opcAttr + "}");
      }
    }
  }

  if (!PercentSelector.fallbackMode) {
    $bar.append($("<canvas class='PBoverlay'></canvas>").css("height", height).css("width", $bar.innerWidth()));
    $bar.append($("<div class='PBcolorGrad'></div>").css("height", height * 20).css("top", -(2 * height)));
    PercentSelector.createOverlay($bar);
  } else {
    $bar.addClass("fallback");
    $bar.append($("<div class='PBfallbackColor'></div>").css("height", height).css("width", $bar.innerWidth())); //$bar.append($("<div class='PBfallbackOverlay'></div>").css("height", height).css("width", $bar.innerWidth()).css("margin-top", -$bar.innerHeight()));
  }

  if ($bar.attr("percent") != null) {
    //ok, I know this is odd. It's because setPercent ignores the change if it's changing to the percent
    // the bar is already at. It remembers what percent it's at using the percent attribute. So trying to
    // initialize it to the percent attribute causes problems. So I just "reset" the attribute to 100% and then
    // re-initialize to the percent given.
    var percent = parseInt($bar.attr("percent"));
    $bar.attr("percent", 100);
    PercentSelector.setPercent($bar, percent, true);
  }

  if (!bar.isBound) {
    if (!($bar.attr("enabled") && $bar.attr("enabled").toLowerCase() == "false")) {
      var $bindBar = $bar;

      if (document.createTouch == undefined) {
        $bindBar.bind("mousedown", PercentSelector.handlers.mouseDown);
        $bindBar.bind("mousemove", PercentSelector.handlers.mouseMove);
        $bindBar.bind("mouseup", PercentSelector.handlers.mouseUp);
        $bindBar.bind("mouseout", PercentSelector.handlers.mouseOut);
      } else {
        $bindBar.bind("touchstart", PercentSelector.handlers.touchStart);
        $bindBar.bind("touchmove", PercentSelector.handlers.touchMove);
        $bindBar.bind("touchend", PercentSelector.handlers.touchEnd);
      }
    }

    bar.isBound = true; //to prevent multi-binding!
  }
};

PercentSelector.setPercent = function (bar, newPercent, animate) {
  var $bar = $(bar);
  var step = $bar.attr("step");
  if (!step) step = 1; else step = parseInt(step);
  newPercent = Math.round(newPercent / step) * step; //short circuit if the percent is not changing!

  if (newPercent == parseInt($bar.attr("percent"))) return;
  $bar.attr("percent", newPercent);

  if (PercentSelector.fallbackMode) {
    $bar.children(".PBfallbackColor").css("width", $bar.innerWidth() * newPercent / 100.0); //console.log("setting percent to: " + newPercent);
  } else {
    if (animate) {
      $bar.children(".PBcolorGrad").css("-webkit-transition", "-webkit-transform 0.6s ease-in");
      $bar.children(".PBcolorGrad").css("-moz-transition", "-moz-transform 0.6s ease-in");
    } else {
      $bar.children(".PBcolorGrad").css("-webkit-transition", "-webkit-transform 0.1s ease-in"); //turn off the animation in case it's on!

      $bar.children(".PBcolorGrad").css("-moz-transition", "-moz-transform 0.1s ease-in"); //turn off the animation in case it's on!
    }

    var yTrans = Math.round($bar.children(".PBcolorGrad").outerHeight() * .90 * (100 - newPercent) / 100.0);
    var xTrans = Math.round($bar.children(".PBcolorGrad").innerWidth() * ((100 - newPercent) / 100.0));

    if (animate) {
      setTimeout(function () {
        $bar.children(".PBcolorGrad").css("-webkit-transform", "translate(-" + xTrans + "px, -" + yTrans + "px)");
        $bar.children(".PBcolorGrad").css("-moz-transform", "translate(-" + xTrans + "px, -" + yTrans + "px)");
        $bar.children(".PBcolorGrad").css("-ms-transform", "translate(-" + xTrans + "px, -" + yTrans + "px)");
      }, 1);
    } else {
      $bar.children(".PBcolorGrad").css("-webkit-transform", "translate(-" + xTrans + "px, -" + yTrans + "px)");
      $bar.children(".PBcolorGrad").css("-moz-transform", "translate(-" + xTrans + "px, -" + yTrans + "px)");
      $bar.children(".PBcolorGrad").css("-ms-transform", "translate(-" + xTrans + "px, -" + yTrans + "px)");
    }
  }
};

PercentSelector.setPercentFromPageX = function (bar, page_x, animate) {
  var $bar = $(bar);
  var x = page_x - $bar.offset().left;
  var width = $bar.outerWidth();
  var percent = 100 * x / width;
  if (percent > 100) percent = 100;
  if (percent < 10) percent = 10;
  percent = Math.round(percent);
  PercentSelector.setPercent(bar, percent, animate);
};

PercentSelector.createOverlay = function (bar) {
  var $bar = $(bar);
  $overlay = $bar.children(".PBoverlay");
  var width = $overlay.innerWidth();
  var height = $overlay.innerHeight();
  var canvas = $overlay.get(0);
  canvas.width = width;
  canvas.height = height;
  var ctx = canvas.getContext("2d"); //Create the plastic overlay

  var lingrad = ctx.createLinearGradient(0, 0, 0, height);
  lingrad.addColorStop(0, 'rgba(0,0,0,0.05)');
  lingrad.addColorStop(1, 'rgba(0,0,0,0.3)');
  ctx.fillStyle = lingrad;
  ctx.fillRect(0, 0, width, height);
  ctx.clearRect(3, 3, width - 6, height - 6);
  lingrad = ctx.createLinearGradient(0, 0, 0, height);
  lingrad.addColorStop(0, 'rgba(0,0,0,0.2)');
  lingrad.addColorStop(1, 'rgba(0,0,0,0.05)');
  ctx.fillStyle = lingrad;
  ctx.fillRect(3, 3, width - 6, height - 6); //create the steps

  var step = $bar.attr("step");
  if (!step) step = 100;
  ctx.lineWidth = 1;
  var maxWidth = width / step;
  var stepWith = width / step;

  for (var curStep = 0; curStep * step < 100; curStep += 1) {
    var x = Math.floor(curStep * step * width / 100) - .5;
    ctx.beginPath();
    ctx.font = "12px serif";
    ctx.fillStyle = 'white';
    ctx.strokeStyle = 'black';
    ctx.textAlign = "center";
    ctx.textBaseline = "middle";
    ctx.fillText(((curStep + 1) * 10).toString(), x + stepWith / 2, height / 2, maxWidth); // ctx.strokeText(((curStep + 1) * 10).toString(), x + stepWith/2, height * 1, maxWidth);

    ctx.moveTo(x, height);
    ctx.lineTo(x, height * .75);
    ctx.closePath();
    ctx.stroke();
  }
};

PercentSelector.handlers = {};
/**** touch handling ****/

PercentSelector.handlers.touchDragging = false;

PercentSelector.handlers.touchStart = function (event) {
  var touches = event.originalEvent.touches;
  if (touches.length > 1) return;
  event.preventDefault();
  PercentSelector.handlers.touchDragging = false;
};

PercentSelector.handlers.touchEnd = function (event) {
  touches = event.originalEvent.touches;
  if (touches.length == 0) touches = event.originalEvent.changedTouches;
  if (touches.length > 1) return;
  var bar = touches[0].target.parentNode;
  PercentSelector.setPercentFromPageX(bar, touches[0].pageX, true);

  if (bar.onpercentchange != undefined) {
    bar.onpercentchange($(bar).attr("percent"));
  }

  event.preventDefault();
};

PercentSelector.handlers.touchMove = function (event) {
  PercentSelector.handlers.touchDragging = true;
  var touches = event.originalEvent.touches;
  if (touches.length > 1) return;
  event.preventDefault();
  PercentSelector.setPercentFromPageX(touches[0].target.parentNode, touches[0].pageX);
};
/*** mouse handling ***/


PercentSelector.handlers.mouseDragging = false;

PercentSelector.handlers.mouseDown = function (event) {
  PercentSelector.handlers.mouseDragging = true;
};

PercentSelector.handlers.mouseOut = function (event) {
  if (PercentSelector.handlers.mouseDragging) {
    var bar = PercentSelector.fallbackMode ? event.currentTarget : event.originalEvent.target.parentNode; //         if (bar.onpercentchange != undefined) {
    //             var x = eval(bar.onpercentchange);
    // console.debug(x);
    //             if (typeof x == 'function') {
    //                 x($(bar).attr("percent"));
    //             }
    //             // bar.onpercentchange($(bar).attr("percent"));
    //         }
  }

  PercentSelector.handlers.mouseDragging = false;
};

PercentSelector.handlers.mouseUp = function (event) {
  PercentSelector.handlers.mouseDragging = false;
  var bar = PercentSelector.fallbackMode ? event.currentTarget : event.originalEvent.target.parentNode;
  PercentSelector.setPercentFromPageX(bar, event.pageX, true); // if (bar.onpercentchange != undefined) {
  //     var x = eval(bar.onpercentchange);
  //
  //     if (typeof x == 'function') {
  //         x($(bar).attr("percent"));
  //     }
  //     // bar.onpercentchange($(bar).attr("percent"));
  // }
  // if(bar.onpercentchange != undefined) {
  //     bar.onpercentchange($(bar).attr("percent"));
  // }
};

PercentSelector.handlers.mouseMove = function (event) {
  if (PercentSelector.handlers.mouseDragging) {
    event.preventDefault();
    var bar = PercentSelector.fallbackMode ? event.currentTarget : event.originalEvent.target.parentNode;
    PercentSelector.setPercentFromPageX(bar, event.pageX);
  }
};
$(function () {
  jQuery('.planetlink').hover(function () {
    jQuery(this).parent().addClass('hoverPlanet');
  }, function () {
    jQuery(this).parent().removeClass('hoverPlanet');
  });
  jQuery('.moonlink').hover(function () {
    jQuery(this).parent().addClass('hoverMoon');
  }, function () {
    jQuery(this).parent().removeClass('hoverMoon');
  });
});
var buildUrl;

function sendBuildRequest(url, ev, showSlotWarning) {
  if (ev != undefined) {
    var keyCode;

    if (window.event) {
      keyCode = window.event.keyCode;
    } else if (ev) {
      keyCode = ev.which;
    } else {
      return true;
    }

    if (keyCode != 13) {
      return true;
    }
  }

  function build() {
    if (url == null) {//sendForm();
    } else {
      fastBuild();
    }
  }

  if (url == null) {//fallBackFunc = sendForm;
  } else {
    fallBackFunc = build;
    buildUrl = url;
  }

  if (planetMoveInProgress) {
    errorBoxDecision(LOCA_ALL_NETWORK_ATTENTION, LOCA_PLANETMOVE_BREAKUP_WARNING, LOCA_ALL_YES, LOCA_ALL_NO, fallBackFunc);
  } else {
    if (showSlotWarning) {
      if (lastBuildingSlot['showWarning'] && lastBuildingSlot['shouldWarnForTechnologyId'](typeof techID !== 'undefined' ? techID : null)) {
        errorBoxDecision(LOCA_ALL_NETWORK_ATTENTION, lastBuildingSlot['slotWarning'], LOCA_ALL_YES, LOCA_ALL_NO, build);
      } else {
        build();
      }
    } else {
      build();
    }
  }

  return false;
}

function fastBuild() {
  location.href = buildUrl;
  return false;
}

function cancelResearch(id, listId, question) {
  errorBoxDecision(LOCA_ALL_NETWORK_ATTENTION, "" + question + "", LOCA_ALL_YES, LOCA_ALL_NO, function () {
    window.location.replace(urlResearchCancel + "&techid=" + id + "&listid=" + listId);
  });
}
var metalTicker = undefined;
var crystalTicker = undefined;
var deuteriumTicker = undefined;
var populationTicker = undefined;
var foodTicker = undefined;

function ResourceTicker() {
  this.timerObj = undefined;
  this.onClickActive = false;
}

ResourceTicker.Metal = 'metal';
ResourceTicker.Crystal = 'crystal';
ResourceTicker.Deuterium = 'deuterium';
ResourceTicker.Energy = 'energy';
ResourceTicker.Population = 'population';
ResourceTicker.Food = 'food';

ResourceTicker.prototype.reload = function (data) {
  this.techs = data.techs || {};
  this.resources = data.resources || {};
  changeTooltip($("#metal_box"), data.resources.metal.tooltip);
  changeTooltip($("#crystal_box"), data.resources.crystal.tooltip);
  changeTooltip($("#deuterium_box"), data.resources.deuterium.tooltip);
  changeTooltip($("#darkmatter_box"), data.resources.darkmatter.tooltip);
  changeTooltip($("#energy_box"), data.resources.energy.tooltip);

  if ($("#population_box").length) {
    changeTooltip($("#population_box"), data.resources.population.tooltip);
  }

  if ($("#food_box").length) {
    changeTooltip($("#food_box"), data.resources.food.tooltip);
  }

  this.refresh();
};

ResourceTicker.prototype.start = function () {
  if (this.timerObj === undefined) {
    this.timerObj = timerHandler.appendCallback(this.update.bind(this));
  }
};

ResourceTicker.prototype.stop = function () {
  if (this.timerObj !== undefined) {
    timerHandler.removeCallback(this.timerObj);
    delete this.timerObj;
  }
};

ResourceTicker.prototype.restart = function () {
  this.stop();
  this.start();
};

ResourceTicker.prototype.update = function () {
  let resourceProduction = {
    metal: 0,
    crystal: 0,
    deuterium: 0
  };

  if ($("#population_box").length) {
    resourceProduction.population = 0;
  }

  for (let resource in resourceProduction) {
    if (resource === 'population') {
      let extraProduction = 0;
      let foodToRemoveExtraPopulation = 0;
      let populationIncreaseBelowCap = 0;
      let populationIncreaseAboveCap = 0;
      let foodConsumptionAboveCap = 0;
      let maxPopulationToStarve = 0;
      let timeTillFoodRunsOut = 0;
      let populationChange = 0;
      let foodChange = 0;

      if (this.resources['population'].amount < Math.min(this.resources['population'].capableToFeed, this.resources['population'].storage)) {
        populationIncreaseBelowCap = Math.min(this.resources['population'].capableToFeed - this.resources['population'].amount, Math.min(this.resources['population'].storage - this.resources['population'].amount, this.resources['population'].growthRate));
        let currentFoodConsumption = this.resources['population'].amount * this.resources['population'].singleFoodConsumption;
        let extraFoodConsumption = populationIncreaseBelowCap * this.resources['population'].singleFoodConsumption;
        extraProduction = Math.max(0, Math.min(this.resources['food'].storage - this.resources['food'].amount, this.resources['food'].production - extraFoodConsumption - currentFoodConsumption));
      }

      if (this.resources['population'].amount >= Math.min(this.resources['population'].capableToFeed, this.resources['population'].storage)) {
        let populationNeedsFoodResource = Math.floor(Math.max(this.resources['population'].amount - this.resources['population'].capableToFeed, 0));
        foodToRemoveExtraPopulation = Math.min(this.resources['food'].amount, populationNeedsFoodResource * this.resources['population'].singleFoodConsumption);
        let foodLeft = Math.max(this.resources['food'].amount - foodToRemoveExtraPopulation, 0);

        if (populationNeedsFoodResource === 0) {
          let currentFoodConsumption = this.resources['population'].amount * this.resources['population'].singleFoodConsumption;
          extraProduction += Math.max(0, Math.min(this.resources['food'].storage - this.resources['population'].amount, this.resources['food'].production - currentFoodConsumption));
        } else {
          timeTillFoodRunsOut = Math.floor(foodLeft / (populationNeedsFoodResource * this.resources['population'].singleFoodConsumption));

          if (this.resources['food'].vacationMode.length > 1) {
            $('.resourceTooltip .timeTillFoodRunsOut').html(this.resources['food'].vacationMode);
          } else {
            $('.resourceTooltip .timeTillFoodRunsOut').html('~' + formatTimeWrapper(timeTillFoodRunsOut, 2, true, " ", false, ""));
          }
        }

        let starvingFactor = 0;

        if (foodLeft + extraProduction > 0) {
          populationIncreaseAboveCap = Math.min(Math.max(this.resources['population'].storage - this.resources['population'].amount - populationIncreaseBelowCap, 0), this.resources['population'].growthRate);
          populationIncreaseAboveCap = Math.min((foodLeft + extraProduction) / this.resources['population'].singleFoodConsumption, populationIncreaseAboveCap);
          foodConsumptionAboveCap = populationIncreaseAboveCap * this.resources['population'].singleFoodConsumption;
        } else {
          starvingFactor = 1;
        }

        let tooMuchPopulation = Math.max(this.resources['population'].amount + populationIncreaseBelowCap + populationIncreaseAboveCap - Math.min(this.resources['population'].storage, this.resources['population'].capableToFeed), 0);
        maxPopulationToStarve = Math.min(this.resources['population'].growthRate * starvingFactor, tooMuchPopulation);
      }

      populationChange += populationIncreaseBelowCap;
      populationChange += populationIncreaseAboveCap;
      populationChange -= maxPopulationToStarve;
      foodChange += extraProduction;
      foodChange -= foodToRemoveExtraPopulation;
      foodChange -= foodConsumptionAboveCap;
      let newAmountPopulation = this.resources['population'].amount + populationChange;

      if (this.resources['population'].amount < this.resources['population'].storage && populationChange > 0) {
        this.resources['population'].amount = Math.min(newAmountPopulation, this.resources['population'].storage);
      } else if (populationChange < 0) {
        this.resources['population'].amount = Math.max(newAmountPopulation, 0);
      } else if (this.resources['population'].amount >= this.resources['population'].storage && populationChange > 0) {
        this.resources['population'].amount = this.resources['population'].storage;
        this.resources['population'].growthRate = 0;
      }

      let newAmountFood = this.resources['food'].amount + foodChange;

      if (this.resources['food'].amount < this.resources['food'].storage && foodChange > 0) {
        this.resources['food'].amount = Math.min(newAmountFood, this.resources['food'].storage);
      } else if (foodChange <= 0) {
        this.resources['food'].amount = Math.max(newAmountFood, 0);
      } else if (newAmountFood === 0) {
        this.resources['food'].amount = 0;
      }
    } else {
      resourceProduction[resource] = this.resources[resource].production;
      let newAmount = this.resources[resource].amount + resourceProduction[resource];

      if (this.resources[resource].amount < this.resources[resource].storage && resourceProduction[resource] > 0) {
        this.resources[resource].amount = Math.min(newAmount, this.resources[resource].storage);
      } else if (resourceProduction[resource] < 0) {
        this.resources[resource].amount = Math.max(newAmount, 0);
      }
    }
  }

  this.refresh();
};

ResourceTicker.prototype.refresh = function () {
  let elements = {
    metal: $('#resources_metal'),
    crystal: $('#resources_crystal'),
    deuterium: $('#resources_deuterium'),
    darkmatter: $('#resources_darkmatter'),
    energy: $('#resources_energy'),
    population: $('#resources_population'),
    food: $('#resources_food')
  }; // metal

  elements.metal.html(gfNumberGetHumanReadable(Math.floor(this.resources.metal.amount), true));
  elements.metal.removeClass('overmark middlemark');
  storageClass = this.getStorageClass(this.resources.metal.amount, this.resources.metal.storage);

  if (storageClass) {
    elements.metal.toggleClass(storageClass, true);
  } // crystal


  elements.crystal.html(gfNumberGetHumanReadable(Math.floor(this.resources.crystal.amount), true));
  elements.crystal.removeClass('overmark middlemark');
  storageClass = this.getStorageClass(this.resources.crystal.amount, this.resources.crystal.storage);

  if (storageClass) {
    elements.crystal.toggleClass(storageClass, true);
  } // deuterium


  elements.deuterium.html(gfNumberGetHumanReadable(Math.floor(this.resources.deuterium.amount), true));
  elements.deuterium.removeClass('overmark middlemark');
  storageClass = this.getStorageClass(this.resources.deuterium.amount, this.resources.deuterium.storage);

  if (storageClass) {
    elements.deuterium.toggleClass(storageClass, true);
  } // darkmatter


  elements.darkmatter.html(gfNumberGetHumanReadable(this.resources.darkmatter.amount, true)); // energy

  elements.energy.html(gfNumberGetHumanReadable(Math.floor(this.resources.energy.amount), true));
  elements.energy.toggleClass('overmark', this.resources.energy.amount < 0); // population

  if (elements.population.length) {
    elements.population.html(gfNumberGetHumanReadable(Math.floor(this.resources.population.amount), true));
    elements.population.removeClass('overmark middlemark');
    storageClass = this.getStorageClass(this.resources.population.amount, this.resources.population.storage);

    if (storageClass) {
      elements.population.toggleClass(storageClass, true);
    }
  } // food


  if (elements.food.length) {
    elements.food.html(gfNumberGetHumanReadable(Math.floor(this.resources.food.amount), true));
    elements.food.removeClass('overmark middlemark');
    storageClass = this.getStorageClass(this.resources.food.amount, this.resources.food.storage);

    if (storageClass) {
      elements.food.toggleClass(storageClass, true);
    }
  }
};

ResourceTicker.prototype.getStorageClass = function (amount, storage) {
  if (amount >= storage) {
    return 'overmark';
  } else if (amount >= storage * 0.9) {
    return 'middlemark';
  }

  return undefined;
};

ResourceTicker.prototype.activateOnClick = function () {
  if (this.onClickActive === true) {
    return;
  }

  $("#metal_box, #crystal_box, #deuterium_box").off('click').on('click', function (event) {
    location.href = $(this).data('shopUrl');
  });
  this.onClickActive = true;
};

var resourcesBar = new ResourceTicker();

function reloadResources(data, callback) {
  if (typeof data == 'string') {
    data = $.parseJSON(data);
  }

  resourcesBar.reload(data);
  resourcesBar.activateOnClick();

  if (data.vacation === true) {
    resourcesBar.stop();
  } else {
    resourcesBar.restart();
  }

  honorScore = data.honorScore;
  darkMatter = data.resources.darkmatter.amount;

  if (typeof callback == 'function') {
    callback(data.resources);
  }
}

function getAjaxResourcebox(callback) {
  if (typeof callback === 'function' && typeof resourcesBar !== 'undefined' && resourcesBar.resources) {
    callback(resourcesBar.resources);
  }
}
window.addEventListener('load', () => {
  const formElement = document.getElementById('resourcesettingsForm');

  if (formElement === null) {
    return;
  }

  formElement.addEventListener('submit', event => {
    event.preventDefault();
    const formData = new FormData(formElement, formElement.querySelector('input[type=submit]'));
    let postData = {};

    for (const entry of formData.entries()) {
      postData[entry[0]] = entry[1];
    }

    postData['_token'] = token;
    $.post(saveResourcesettingsUrl, postData, data => {
      const result = JSON.parse(data);
      token = result.newAjaxToken ?? token;

      if (typeof result.status === "undefined" || result.status !== 'success') {
        if (typeof result.errors === "object" && result.errors.length > 0) {
          console.log(result.errors);
          fadeBox(result.errors[0].message, true);
        }

        return;
      }

      fadeBox(result.message ?? '', false);
      getAjaxResourcebox();

      if (typeof result.changes === 'undefined' || result.changes.length <= 0) {
        return;
      }

      document.querySelector('#resourcesettingscomponent .productionFactorValue').textContent = Math.floor((result.prodfactor ?? 0) * 100);

      const updateRow = (row, data) => {
        Object.entries(data).forEach(([resourceIdx, value]) => {
          const productionSpan = row.querySelector('td[data-resourceIdx="' + resourceIdx + '"] span');
          productionSpan.textContent = value.number ?? value.value ?? 0;
          changeTooltip(productionSpan, value.tooltipNumber ?? value.title ?? 0);

          if (productionSpan.classList.contains(value.class) === false) {
            productionSpan.classList.remove('undermark');
            productionSpan.classList.remove('overmark');
            productionSpan.classList.remove('normalmark');
            productionSpan.classList.add(value.class);
          }
        });
      };

      result.changes.forEach(techId => {
        if (typeof result.techlist[techId] === 'undefined') {
          return;
        }

        const techRow = document.querySelector('#resourcesettingscomponent tr[data-techid="' + techId + '"]');

        if (techRow === null) {
          return;
        }

        updateRow(techRow, result.techlist[techId].techProduction);
      });
      updateRow(document.querySelector('#resourcesettingscomponent .summaryHourly'), result.hourly);
      updateRow(document.querySelector('#resourcesettingscomponent .summaryDaily'), result.daily);
      updateRow(document.querySelector('#resourcesettingscomponent .summaryWeekly'), result.weekly); // handle ipi menu content update

      if (typeof result.ipiMenuData === 'object') {
        IPI.updateMenuContent(result.ipiMenuData);
      }
    });
    return false;
  });
});
ogame.retrieveEmail = {
  send: function () {
    $.ajax({
      type: "POST",
      url: window.location.href + '&' + $.param({
        action: 'get'
      }),
      data: {
        username: $('#username').val(),
        password: $('#password').val()
      },
      dataType: "json",
      success: function (data) {
        $('#response').html(data.response).removeClass().addClass(data.type);
      }
    });
  }
};
$(document).ready(function () {
  $('#retrieveEmailComponent #username').off().keypress(function (event) {
    if (event.which == 13) {
      event.preventDefault();
      $('#retrieveEmailComponent #password').focus();
    }
  });
  $('#retrieveEmailComponent #password').off().keypress(function (event) {
    if (event.which == 13) {
      event.preventDefault();
      ogame.retrieveEmail.send();
    }
  });
  $('#retrieve').off().on('click', function () {
    ogame.retrieveEmail.send();
  });
});
function Rewarding(cfg) {
  this.tab = cfg.tab || '';
  this.token = cfg.token;
  this.tiers = cfg.tiers;
  this.currentTier = cfg.currentTier;
  this.urlFetchTasks = cfg.urlFetchTasks || null;
  this.urlFetchRewards = cfg.urlFetchRewards || null;
  this.selectedTier = cfg.selectedTier || 1;
  this.initMap = {
    'tasks': this.initTabTasks.bind(this),
    'rewards': this.initTabRewards.bind(this)
  };

  if (this.initMap[this.tab]) {
    this.initMap[this.tab](cfg);
  }
}

Rewarding.prototype.onAjaxTasksDone = function () {
  this.loadingIndicator.hide();
};

Rewarding.prototype.onAjaxSelectDone = function () {
  this.loadingIndicator.hide();
};

Rewarding.prototype.onAjaxRewardsDone = function () {
  this.loadingIndicator.hide();
  let that = this;
  that.urlSubmitReward = urlSubmitReward;
  $('#rewardings .normalRewards .singleReward').each(function () {
    this.urlSubmitReward = that.urlSubmitReward;
    this.token = that.token;
    $(this).bind('click', that.onClickButtonSelectReward.bind(that));
    $(this).hover(function () {
      $(this).find(".select-button").css('background-position', '0 -214px');
    }, function () {
      $(this).find(".select-button").css('background-position', '0 -188px');
    });
  });
};

Rewarding.prototype.displayErrors = function (errors) {
  // only display the first error
  let error = errors[0] || undefined;

  if (error) {
    fadeBox(error.message, true);
  }
};

Rewarding.prototype.onAjaxError = function () { }; // general


Rewarding.prototype.initCommon = function (cfg) {
  this.taskWrapper = $('#rewardings .rewardlist_wrapper');
  this.loadingIndicator = this.taskWrapper.ogameLoadingIndicator();
  this.taskContent = $('#rewardings .rewardContent');
  this.titlebar = $('#rewardings .titlebar');
  this.tierButton = $('#rewardings #tothetier');
};

Rewarding.prototype.refreshContent = function (htmlItems) {
  this.taskContent.html(htmlItems);
}; //tab tasks


Rewarding.prototype.initTabTasks = function (cfg) {
  this.initCommon(cfg);
  this.titlebar.on('click', '#buttonTasks', this.onClickButtonTasks.bind(this));

  for (var key in this.tiers) {
    if (this.tiers.hasOwnProperty(key)) {
      this.titlebar.on('click', 'div[data-tier="' + key + '"]', this.onClickButtonRewards.bind(this));
    }
  }

  this.tierButton.on('click', '.tier-button', this.onClickButtonCurrentTier.bind(this));
  this.fetchTasks();
};

Rewarding.prototype.onClickButtonTasks = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    this.fetchTasks();
    $('#rewardings .titlebar #buttonTasks').attr('disabled', 'disabled');

    for (var key in this.tiers) {
      if (this.tiers.hasOwnProperty(key)) {
        $('#rewardings .titlebar div[data-tier="' + key + '"]').removeAttr('disabled');
      }
    }
  }
};

Rewarding.prototype.onClickButtonRewards = function (e) {
  e.preventDefault();
  let targetTier = $(e.currentTarget).data('tier');

  if (!e.currentTarget.hasAttribute("disabled")) {
    this.fetchRewards(targetTier);
  }
};

Rewarding.prototype.onClickButtonCurrentTier = function (e) {
  e.preventDefault();
  let targetTier = this.currentTier;
  this.fetchRewards(targetTier);
};

Rewarding.prototype.onClickButtonSelectReward = function (e) {
  e.preventDefault();

  if (!e.currentTarget.hasAttribute("disabled")) {
    this.submitReward($(e.currentTarget).data('id'));
  }
};

Rewarding.prototype.fetchTasks = function (targetTab) {
  this.loadingIndicator.show();
  let data = {
    _token: this.token
  };
  $.getJSON(this.urlFetchTasks, data, this.onFetchTasks.bind(this)).done(this.onAjaxTasksDone.bind(this));
};

Rewarding.prototype.onFetchTasks = function (data) {
  let htmlItems = data.content[data.target];
  this.token = data.newAjaxToken;
  this.refreshContent(htmlItems);
}; //tabs rewards


Rewarding.prototype.initTabRewards = function (cfg) {
  this.initCommon(cfg);
  this.titlebar.on('click', '#buttonTasks', this.onClickButtonTasks.bind(this));

  for (let key in this.tiers) {
    if (this.tiers.hasOwnProperty(key)) {
      this.titlebar.on('click', 'div[data-tier="' + key + '"]', this.onClickButtonRewards.bind(this));
    }
  }

  this.tierButton.on('click', '.tier-button', this.onClickButtonCurrentTier.bind(this));
  this.fetchRewards(this.selectedTier);
};

Rewarding.prototype.fetchRewards = function (targetTier) {
  this.loadingIndicator.show();
  let data = {
    tier: targetTier,
    _token: this.token
  };
  this.selectedTier = targetTier;
  $.getJSON(this.urlFetchRewards, data, this.onFetchRewards.bind(this)).done(this.onAjaxRewardsDone.bind(this));

  for (var key in this.tiers) {
    if (this.tiers.hasOwnProperty(key)) {
      $('#rewardings .titlebar div[data-tier="' + key + '"]').removeAttr('disabled');
    }
  }

  $('#rewardings .titlebar #buttonTasks').removeAttr('disabled');
  $('#rewardings .titlebar div[data-tier="' + targetTier + '"]').attr('disabled', 'disabled');
};

Rewarding.prototype.onFetchRewards = function (data) {
  let htmlItems = data.content[data.target];
  this.token = data.newAjaxToken;
  this.refreshContent(htmlItems);
};

Rewarding.prototype.submitReward = function (selectedReward) {
  this.loadingIndicator.show();
  let params = {
    selectedReward: selectedReward,
    selectedTier: this.selectedTier,
    _token: this.token
  };
  $.post(this.urlSubmitReward, params, this.handleSubmitRewardResponse.bind(this)).done(this.onAjaxSelectDone.bind(this));
};

Rewarding.prototype.handleSubmitRewardResponse = function (response) {
  let data = JSON.parse(response);
  let status = data.status || 'failure';
  this.token = data.newAjaxToken;

  if (status === 'success') {
    let selectOne = $('#rewardings #select_one');
    selectOne.removeClass('overmark');
    selectOne.addClass('undermark');
    selectOne.html(data.rewardSelected);
    let titleBarButton = $('#rewardings .titlebar .btn_blue[data-tier="' + data.selectedTier + '"]');
    titleBarButton.addClass('undermark');
    $('#rewardings .normalRewards .singleReward').each(function () {
      $(this).attr('disabled', 'disabled');

      if ($(this).data('id') !== data.selectedReward) {
        $('#rewardings .normalRewards #itemBox' + $(this).data('id') + ' .thumbnail').data('status', 'off').attr('data-status', 'off');
      }
    });
    $('#rewardings .normalRewards .select-button').each(function () {
      $(this).remove();
    });

    if (data.allOfficers === false) {
      $('#rewardings .additionalRewards .singleReward').each(function () {
        $('#rewardings .additionalRewards #itemBox' + $(this).data('id') + ' .thumbnail').data('status', 'off').attr('data-status', 'off');
      });
    }

    fadeBox(data.message, false);
  } else {
    this.displayErrors(data.errors);
  }
};
function OGameSortable(container, data) {
  this.container = container;
  this.state = (data.state || 'active') === 'active' ? 'active' : 'inactive';
  this.order = data.order || '';
  this.align = data.align || '';
  this.allowUnsorted = data.allowUnsorted || false;
  this.token = data.token || null;
  this.onChange = data.onChange || null;
}

OGameSortable.prototype.init = function () {
  let label = this.container.text();
  let html = '<div class="og-sortable"><h3>' + label + '</h3><div class="icon"></div></div>';
  this.element = $(html);
  this.container.html(this.element);
  this.icon = this.element.find('.icon');
  $(this.element).on('click', this.handleClick.bind(this));
  this.refresh();
};

OGameSortable.prototype.handleClick = function () {
  if (this.state === 'active') {
    if (this.order === 'asc') {
      this.order = 'desc';
    } else if (this.order === 'desc' && this.allowUnsorted === false) {
      this.order = 'asc';
    } else if (this.order === 'desc' && this.allowUnsorted === true) {
      this.order = '';
    } else if (this.order === '') {
      this.order = 'asc';
    }

    this.refresh();
    this.notifyChange();
  }
};

OGameSortable.prototype.notifyChange = function () {
  if (this.onChange) {
    this.onChange({
      order: this.order,
      state: this.state,
      _token: this.token
    });
  }
};

OGameSortable.prototype.activate = function () {
  this.state = 'active';
  this.refresh();
  this.notifyChange();
};

OGameSortable.prototype.deactivate = function () {
  this.state = 'inactive';
  this.refresh();
  this.notifyChange();
};

OGameSortable.prototype.isValidOrder = function (order) {
  if (this.allowUnsorted === true) {
    return ['', 'asc', 'desc'].indexOf(order) !== -1;
  } else {
    return ['asc', 'desc'].indexOf(order) !== -1;
  }
};

OGameSortable.prototype.setOrder = function (order) {
  if (this.isValidOrder(order)) {
    this.order = order;
    this.refresh();
    this.notifyChange();
  }
};

OGameSortable.prototype.getOrder = function () {
  return this.order;
};

OGameSortable.prototype.refresh = function () {
  this.refreshAlign();
  this.refreshState();
  this.refreshOrder();
};

OGameSortable.prototype.refreshAlign = function () {
  this.element.toggleClass('left', this.align === 'left');
  this.element.toggleClass('center', this.align === 'center');
  this.element.toggleClass('right', this.align === 'right');
};

OGameSortable.prototype.refreshState = function () {
  this.element.toggleClass('active', this.state === 'active');
  this.element.toggleClass('inactive', this.state === 'inactive');
};

OGameSortable.prototype.refreshOrder = function () {
  this.element.toggleClass('asc', this.order === 'asc');
  this.element.toggleClass('desc', this.order === 'desc');
};

OGameSortable.prototype.update = function (data) {
  this.token = data.token || this.token;
};

(function ($) {
  $.fn.ogameSortable = function (data) {
    if (this.length > 0) {
      let that = $(this[0]);
      let localData = data || {};
      let sortable = that.data('ogameSortable');

      if (sortable == null) {
        sortable = new OGameSortable(that, localData);
        $(this).data('ogameSortable', sortable);
        sortable.init();
      }

      return sortable;
    }

    return null;
  };
})(jQuery);

function loadFleetTemplates() {
  // First, ensure we're looking for the table in the right place
  // The overlay system might have cloned the content, so we need to find it
  var $tbody = null;

  // Try multiple selectors to find the table
  var $table = $('.ui-dialog:visible #fleetTemplates, #zeuch666:visible #fleetTemplates, #fleetTemplates').first();

  if ($table.length === 0) {
    console.warn('Template table not found, will retry...');
    // Retry after a short delay
    setTimeout(function () {
      loadFleetTemplates();
    }, 300);
    return;
  }

  $tbody = $table.find('tbody');

  $.get('/ajax/fleet/templates', function (response) {
    var templates = response.templates || [];
    cachedTemplates = templates;
    populateTemplatesTable(templates);
  });
}

function deleteTemplate(id) {
  var tplLoca = (typeof loca !== 'undefined' && loca) ? loca : {};
  $.ajax({
    url: '/ajax/fleet/templates/' + id,
    type: 'DELETE',
    headers: {
      'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    },
    success: function (response) {
      if (response.success) {
        loadFleetTemplates();
        loadStandardFleetDropdown();
      } else {
        fadeBox(response.message || tplLoca.LOCA_FLEET_TPL_DELETE_FAILED || 'Failed to delete template.', true);
      }
    },
    error: function () {
      fadeBox(tplLoca.LOCA_FLEET_TPL_DELETE_FAILED || 'Failed to delete template.', true);
    }
  });
}

function initStandardFleet() {
  var tplLoca = (typeof loca !== 'undefined' && loca) ? loca : {};
  // Use event delegation on document to catch when the dialog opens
  $(document).on('dialogopen', '.ui-dialog', function (e) {
    var $dialog = $(e.target);
    if ($dialog.find('#fleetTemplates').length > 0 || $dialog.attr('aria-describedby') === 'zeuch666') {
      // Use cached templates if available for instant display
      if (cachedTemplates && cachedTemplates.length > 0) {
        populateTemplatesTable(cachedTemplates);
      } else {
        // Fallback to loading via AJAX if cache is empty
        setTimeout(loadFleetTemplates, 50);
      }
    }
  });

  // Handle save button click directly via AJAX
  $(document).off('click', '.standardFleetSubmit').on('click', '.standardFleetSubmit', function (e) {
    e.preventDefault();
    e.stopPropagation();

    var $form = $("#submit_std");
    var templateId = $("#template_id").val();
    var templateName = $("#template_name").val();

    // Validate name
    if (!templateName || templateName.trim() === '') {
      errorBoxDecision(LocalizationStrings.attention, tplLoca.LOCA_FLEET_ENTER_NAME || 'Please enter a template name.', LocalizationStrings.yes, LocalizationStrings.no, function () { });
      return;
    }

    // Build ships object from form inputs
    var ships = {};
    var totalShips = 0;
    $('input[name^="ship["]').each(function () {
      var match = $(this).attr('name').match(/\[(\d+)\]/);
      if (match) {
        var shipId = match[1];
        var value = parseInt($(this).val()) || 0;
        ships[shipId] = value;
        totalShips += value;
      }
    });

    if (totalShips === 0) {
      errorBoxDecision(LocalizationStrings.attention, tplLoca.LOCA_FLEET_ADD_SHIP || 'Please add at least one ship to the template.', LocalizationStrings.yes, LocalizationStrings.no, function () { });
      return;
    }

    // Prepare data for AJAX
    var data = {
      template_id: templateId,
      template_name: templateName.trim(),
      ship: ships
    };

    $.ajax({
      url: '/ajax/fleet/templates',
      type: 'POST',
      data: data,
      headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
      },
      success: function (response) {
        if (response.success) {
          // Close the edit overlay
          $('.ui-dialog:has(#fleetTemplatesEdit)').find('.ui-dialog-titlebar-close').click();
          // Reset form immediately
          $form[0].reset();
          $("#template_id").val(0);
          $("#template_name").val('');
          // Reset all ship inputs
          $('input[name^="ship["]').val(0);
          // Reload templates list and dropdown after a short delay
          setTimeout(function () {
            loadFleetTemplates();
            loadStandardFleetDropdown();
          }, 200);
        } else {
          errorBoxDecision(LocalizationStrings.attention, response.message || tplLoca.LOCA_FLEET_TPL_SAVE_FAILED || 'Failed to save template.', LocalizationStrings.yes, LocalizationStrings.no, function () { });
        }
      },
      error: function (xhr) {
        var message = tplLoca.LOCA_FLEET_TPL_SAVE_FAILED || 'Failed to save template.';
        if (xhr.responseJSON && xhr.responseJSON.message) {
          message = xhr.responseJSON.message;
        }
        errorBoxDecision(LocalizationStrings.attention, message, LocalizationStrings.yes, LocalizationStrings.no, function () { });
      }
    });
  });

  $(".standardFleetReset").unbind('click').bind('click', function () {
    $(this).parents('form')[0].reset();
  });
  $('.changeFleet').unbind('click').bind('click', function () {
    $('.combatunits').val($(this).attr('rel')).trigger('change');
    $(this).parents('.ui-dialog').find('.ui-dialog-titlebar-close').click();
  });
}

// Cache for templates to avoid reloading
var cachedTemplates = null;

// Populate the templates table with given templates array
function populateTemplatesTable(templates) {
  var tplLoca = (typeof loca !== 'undefined' && loca) ? loca : {};
  var $table = $('.ui-dialog:visible #fleetTemplates, #zeuch666:visible #fleetTemplates, #fleetTemplates').first();
  var $tbody = $table.length ? $table.find('tbody') : $('#fleetTemplates tbody');

  if ($tbody.length === 0) {
    console.warn('Template table not found');
    return;
  }

  // Keep only the header row
  $tbody.find('tr:not(.separator)').remove();

  if (templates.length === 0) {
    var $row = $('<tr><td colspan="6" style="text-align: center;">' + (tplLoca.LOCA_FLEET_NO_TEMPLATES || 'No templates saved yet.') + '</td></tr>');
    $tbody.append($row);
    return;
  }

  // Split templates into two columns
  var $row = $('<tr></tr>');
  var cellCount = 0;
  var displayIndex = 1;

  templates.forEach(function (template) {
    if (cellCount >= 2) {
      $tbody.append($row);
      $row = $('<tr></tr>');
      cellCount = 0;
    }

    var $cell = $('<td colspan="3" style="padding: 5px;"></td>');
    var $tableInner = $('<table class="list" style="width: 100%;"><tr>' +
      '<th class="textCenter fleet_id" style="width: 30px;">' + displayIndex + '</th>' +
      '<th class="fleet_name">' + template.name + '</th>' +
      '<th class="fleet_actions" style="width: 80px;">' +
      '<a href="javascript:void(0);" class="tooltip icon_link editTpl" data-id="' + template.id + '" data-name="' + template.name + '" data-ships=\'' + JSON.stringify(template.ships) + '\' title="' + (tplLoca.LOCA_FLEET_EDIT_TPL || 'Edit') + '">' +
      '<span class="icon icon_edit"></span>' +
      '</a>' +
      '<a href="javascript:void(0);" class="tooltip icon_link deleteTpl" data-id="' + template.id + '" title="' + (tplLoca.LOCA_FLEET_DELETE_TPL || 'Delete') + '">' +
      '<span class="icon icon_trash"></span>' +
      '</a>' +
      '</th>' +
      '</tr></table>');

    $cell.append($tableInner);
    $row.append($cell);
    cellCount++;
    displayIndex++;
  });

  // Fill remaining cells if any
  while (cellCount < 2) {
    $row.append('<td colspan="3"></td>');
    cellCount++;
  }

  $tbody.append($row);

  // Bind click events for edit and delete
  $('.editTpl').off('click').on('click', function () {
    var id = $(this).data('id');
    var name = $(this).data('name');
    var ships = $(this).data('ships');
    setShipsFleet(ships, name, id);
    // Open edit overlay using the overlay system
    var $editOverlay = $('#fleetTemplatesEdit');
    if ($editOverlay.length > 0) {
      $('#addNewTpl').click();
      setTimeout(function () {
        setShipsFleet(ships, name, id);
      }, 50);
    } else {
      $editOverlay.show();
    }
  });

  $('.deleteTpl').off('click').on('click', function () {
    var id = $(this).data('id');
    errorBoxDecision(LocalizationStrings.attention, tplLoca.LOCA_FLEET_CONFIRM_DELETE || 'Are you sure you want to delete this template?', LocalizationStrings.yes, LocalizationStrings.no, function () {
      deleteTemplate(id);
    });
  });

  $(".list tr:even").addClass("alt");
}

// Load templates and populate the standard fleets dropdown
function loadStandardFleetDropdown() {
  $.get('/ajax/fleet/templates', function (response) {
    var templates = response.templates || [];
    cachedTemplates = templates;

    // Update the FleetDispatcher's standardFleets array if it exists
    if (typeof fleetDispatcher !== 'undefined' && fleetDispatcher) {
      // Convert templates to the format expected by FleetDispatcher
      fleetDispatcher.standardFleets = templates.map(function (template) {
        return {
          id: template.id,
          name: template.name,
          ships: template.ships
        };
      });
    }

    // Update the select dropdown
    var $select = $('#standardfleet');
    if ($select.length > 0) {
      // Destroy the existing dropdown widget
      $select.ogameDropDown('destroy');

      // Clear existing options except the first one (default "-")
      $select.find('option:not(:first)').remove();

      // Add template options
      templates.forEach(function (template) {
        var $option = $('<option></option>')
          .attr('value', template.id)
          .text(template.name);
        $select.append($option);
      });

      // Reinitialize the dropdown
      $select.ogameDropDown();
    }
  });
}

function setShipsFleet(ships, tempName, techId) {
  $("#template_id").val(techId);
  $("#template_name").val(tempName);

  for (var techID in ships) {
    $("#ship" + techID).val(ships[techID]);
  }
}
$(function () {
  $('.techdetail').on('click', function () {
    loadDetails($(this).data('techid'));
  });
  $('#detail').on('click', '.close_details', function () {
    $('#detail').hide();
  });
});
$(function () {
  var sheet = function () {
    var style = document.createElement("style"); // WebKit hack

    style.appendChild(document.createTextNode(""));
    document.head.appendChild(style);
    return style.sheet;
  }();

  $(document).on("click", ".technology .icon button.upgrade", function (event) {
    event.preventDefault();
    event.stopPropagation();
    let isSpaceProvider = $(this).data("is-spaceprovider") == 1;
    let technologyId = $(this).data("technology");
    let showLifeformBonusCapReached = $(this).data("lifeform-bonus-cap-reached") > 0;

    if (planetMoveInProgress) {
      return errorBoxDecision(LocalizationStrings.attention, LocalizationStrings.planetMoveBreakUpWarning, LocalizationStrings.yes, LocalizationStrings.no, function () {
        buildListActionBuild(technologyId);
      });
    }

    if (lastBuildingSlot.shouldWarnForTechnologyId(technologyId) && !isSpaceProvider) {
      return errorBoxDecision(LocalizationStrings.notice, lastBuildingSlot.slotWarning, LocalizationStrings.yes, LocalizationStrings.no, function () {
        buildListActionBuild(technologyId);
      });
    }

    if (showLifeformBonusCapReached) {
      return errorBoxDecision(LocalizationStrings.attention, loca.LOCA_LIFEFORM_BONUS_CAP_REACHED_WARNING, LocalizationStrings.yes, LocalizationStrings.no, function () {
        buildListActionBuild(technologyId);
      });
    }

    buildListActionBuild(technologyId);
  });
  $(document).on("click", ".technology .icon button.buildmulti", function (event) {
    event.preventDefault();
    event.stopPropagation();
    let isSpaceProvider = $(this).data("is-spaceprovider") == 1;
    let technologyId = $(this).data("technology");
    let showLifeformBonusCapReached = $(this).data("lifeform-bonus-cap-reached") > 0;

    if (planetMoveInProgress) {
      return errorBoxDecision(LocalizationStrings.attention, LocalizationStrings.planetMoveBreakUpWarning, LocalizationStrings.yes, LocalizationStrings.no, function () {
        buildListActionBuild(technologyId, 5, 4);
      });
    }

    if (lastBuildingSlot.shouldWarnForTechnologyId(technologyId) && !isSpaceProvider) {
      return errorBoxDecision(LocalizationStrings.notice, lastBuildingSlot.slotWarning, LocalizationStrings.yes, LocalizationStrings.no, function () {
        buildListActionBuild(technologyId, 5, 4);
      });
    }

    if (showLifeformBonusCapReached) {
      return errorBoxDecision(LocalizationStrings.attention, loca.LOCA_LIFEFORM_BONUS_CAP_REACHED_WARNING, LocalizationStrings.yes, LocalizationStrings.no, function () {
        buildListActionBuild(technologyId, 5, 4);
      });
    }

    buildListActionBuild(technologyId, 5, 4);
  }); // var active = $('.technology[data-status="active"]');
  // if (active.length > 0) {
  //     setInterval(function() {
  //         active.each(function() {
  //             var $this = $(this);
  //             $this.attr("data-progress",
  //                 Math.round(
  //                     (1 - (
  //                         ($this.data("end") - Math.floor((Date.now() + window.timeDiff + window.timeZoneDiffSeconds * 1000) / 1000))
  //                         / ($this.data("end") - $this.data("start"))
  //                     )) * 100
  //                 )
  //             );
  //
  //             let targetAmount = $('.targetamount').attr('data-value');
  //             let amountHolder = $this.find('.amount');
  //             amountHolder.text(parseInt(targetAmount) - parseInt($('#shipSumCount7').text()));
  //         });
  //     }, 1000);
  // }
});
function TechnologyDetails(params) {
  this.setParams(params);
}

TechnologyDetails.prototype.init = function () {
  $(document).on('click', '.technology.hasDetails:not(.showsDetails):not(#fleet1 .technology) .icon', this.onClickShow.bind(this));
  $(document).on('click', '#technologydetails .close, .showsDetails', this.onClickHide.bind(this));
  $(document).on('change', '#technologydetails .build_amount', this.onChangeAmount.bind(this));
  $(document).on('keypress', '#technologydetails .build_amount', this.onKeyPressAmount.bind(this));
  $(document).on('click', '#technologydetails button.upgrade', this.onClickUpgrade.bind(this));
  $(document).on('click', '#technologydetails a.upgrade', this.onClickUpgradeStorage.bind(this));
  $(document).on('click', '#technologydetails a.build-it_premium', this.onClickBuyCommander.bind(this));
  $(document).on('click', '#technologydetails button.downgrade', this.onClickDowngrade.bind(this));
  $(document).on('click', '#technologydetails button.maximum', this.onClickMaximum.bind(this));
  $(document).on('click', '#technologydetails .button.select_class', this.onClickSelectClass.bind(this));
  $(document).on('click', '#technologydetails .button.deselect_class', this.onClickDeselectClass.bind(this));
  $(document).on('click', '#technologydetails button[data-target]:not(#technologydetails button[data-target*="overlay=1"], #technologydetails button.overlay)', function () { });
};

TechnologyDetails.prototype.setParams = function (params) {
  this.loca = params.loca;
  this.technologyDetailsEndpoint = params.technologyDetailsEndpoint;
  this.selectCharacterClassEndpoint = params.selectCharacterClassEndpoint;
  this.deselectCharacterClassEndpoint = params.deselectCharacterClassEndpoint;
};

TechnologyDetails.prototype.onChangeAmount = function (e) {
  let $input = $(e.currentTarget);
  let minVal = parseInt($input.attr('min'));
  let maxVal = parseInt($input.attr('max'));
  let val = parseInt(getValue($input.val())) || 0;

  if (typeof minVal !== 'undefined') {
    val = Math.max(val, minVal);
  }

  if (typeof maxVal !== 'undefined') {
    val = Math.min(val, maxVal);
  }

  $input.val(val);
};

TechnologyDetails.prototype.onKeyPressAmount = function (e) {
  if (getKeyCode(e) == 13) {
    $('#technologydetails button.upgrade').click();
  }
};

TechnologyDetails.prototype.onClickUpgrade = function (e) {
  let technologyId = $(e.currentTarget).data('technology');
  let amount = $('#build_amount').val() || 1;

  if (planetMoveInProgress) {
    return errorBoxDecision(LocalizationStrings.attention, LocalizationStrings.planetMoveBreakUpWarning, LocalizationStrings.yes, LocalizationStrings.no, function () {
      buildListActionBuild(technologyId, amount);
    });
  }

  if (lastBuildingSlot.shouldWarnForTechnologyId(technologyId)) {
    return errorBoxDecision(LocalizationStrings.notice, lastBuildingSlot.slotWarning, LocalizationStrings.yes, LocalizationStrings.no, function () {
      buildListActionBuild(technologyId, amount);
    });
  }

  if (showLifeformBonusCapReached) {
    return errorBoxDecision(LocalizationStrings.attention, this.loca.LOCA_LIFEFORM_BONUS_CAP_REACHED_WARNING, LocalizationStrings.yes, LocalizationStrings.no, function () {
      buildListActionBuild(technologyId, amount);
    });
  }

  buildListActionBuild(technologyId, amount);
};

TechnologyDetails.prototype.onClickUpgradeStorage = function (e) {
  let technologyUrl = $(e.currentTarget).data('url');
  let technologyQuestion1 = $(e.currentTarget).data('title');
  let technologyQuestion2 = $(e.currentTarget).data('question');
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, technologyQuestion1 + ' - ' + technologyQuestion2, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    document.location.replace(technologyUrl);
  });
};

TechnologyDetails.prototype.onClickBuyCommander = function (e) {
  let technologyId = $(e.currentTarget).data('technology');
  let technologyUrl = $(e.currentTarget).data('url');
  let technologyQuestion = $(e.currentTarget).data('question');
  let buyResourceOverlayHref = $(e.currentTarget).attr("href");
  let amount = $('#build_amount').val();

  if (technologyUrl && technologyQuestion) {
    errorBoxDecision(this.loca.LOCA_ALL_NOTICE, technologyQuestion, this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
      document.location.replace(technologyUrl);
    });
  } else if (buyResourceOverlayHref) {
    $(e.currentTarget).attr("href", buyResourceOverlayHref + "&amount=" + amount + "&techID=" + technologyId);
  }
};

TechnologyDetails.prototype.handleDowngrade = function (technologyId, technologyName) {
  errorBoxDecision(this.loca.LOCA_ALL_NETWORK_ATTENTION, this.loca.locaDemolishStructureQuestion.replace('TECHNOLOGY_NAME', technologyName) + '<br><br>' + $('#demolition_costs_tooltip').html(), this.loca.LOCA_ALL_YES, this.loca.LOCA_ALL_NO, function () {
    buildListActionDemolish(technologyId);
  });
};

TechnologyDetails.prototype.onClickDowngrade = function (e) {
  let technologyId = $(e.currentTarget).data('technology');
  let technologyName = $(e.currentTarget).data('name');

  if (planetMoveInProgress) {
    errorBoxDecision(LocalizationStrings.attention, LocalizationStrings.planetMoveBreakUpWarning, LocalizationStrings.yes, LocalizationStrings.no, this.handleDowngrade.bind(this, technologyId, technologyName));
  } else {
    this.handleDowngrade(technologyId, technologyName);
  }
};

TechnologyDetails.prototype.onClickMaximum = function (e) {
  this.setMaximumBuildableAmount();
};

TechnologyDetails.prototype.onClickSelectClass = function (e) {
  e.preventDefault();
  let characterClassId = $(e.currentTarget).data('characterclassid');
  this.selectClass(characterClassId);
};

TechnologyDetails.prototype.onClickDeselectClass = function (e) {
  e.preventDefault();
  let characterClassId = $(e.currentTarget).data('characterclassid');
  this.deselectClass(characterClassId);
};

TechnologyDetails.prototype.onClickShow = function (e) {
  if ($(e.currentTarget).closest('#fleet1, #fleetdispatchcomponent').length > 0) {
    return;
  }
  this.show($(e.currentTarget).closest('.hasDetails').data('technology'));
};

TechnologyDetails.prototype.onClickHide = function (e) {
  this.hide($(e.currentTarget));
};

TechnologyDetails.prototype.selectClass = function (characterClassId) {
  let that = this;
  let selectCharacterClassEndpoint = this.selectCharacterClassEndpoint.replace('CHARACTERCLASSID', characterClassId);
  $.post(selectCharacterClassEndpoint).done(function (data) {
    var json = $.parseJSON(data);

    if (json.status === 'success') {
      that.show(37); //        document.location.replace(json.redirectUrl)
    } else {
      that.displayErrors(json);
    }
  });
};

TechnologyDetails.prototype.deselectClass = function (characterClassId) {
  let that = this;
  let deselectCharacterClassEndpoint = this.deselectCharacterClassEndpoint.replace('CHARACTERCLASSID', characterClassId);
  $.post(deselectCharacterClassEndpoint).done(function (data) {
    var json = $.parseJSON(data);

    if (json.status === 'success') {
      that.show(37); //document.location.replace(json.redirectUrl)
    } else {
      that.displayErrors(json);
    }
  });
};

TechnologyDetails.prototype.displayErrors = function (data) {
  let errorCode = data.errorCode || 0;
  let errorMessage = data.errorMessage || '';
  fadeBox(errorMessage, true);
};

TechnologyDetails.prototype.show = function (technologyId) {
  let that = this;
  let element = $('.technology.hasDetails[data-technology=' + technologyId + ']');
  let elemTechnologyDetailsWrapper = $('#technologydetails_wrapper');
  let elemTechnologyDetailsContent = $('#technologydetails_content');
  let elemTechnologyDetails = $('#technologydetails');
  let locationIndicator = elemTechnologyDetailsContent.ogameLoadingIndicator();
  locationIndicator.show();
  $.ajax({
    url: this.technologyDetailsEndpoint,
    data: {
      technology: technologyId
    }
  }).done(function (json) {
    if (json.status === 'failure') {
      that.displayErrors(json.errors);
      locationIndicator.hide();
    } else {
      elemTechnologyDetailsWrapper.toggleClass('slide-up', true);
      elemTechnologyDetailsWrapper.toggleClass('slide-down', false);
      $('.showsDetails').removeClass('showsDetails');
      element.closest('.hasDetails').addClass('showsDetails');
      locationIndicator.hide();
      let anchor = $('header[data-anchor=technologyDetails]');

      if (elemTechnologyDetails.length > 0) {
        removeTooltip(elemTechnologyDetails.find(getTooltipSelector()));
        elemTechnologyDetails.replaceWith(json.content[json.target]);
        elemTechnologyDetails.addClass(anchor.data('technologydetails-size')).offset(anchor.offset());
      } else {
        elemTechnologyDetailsContent.append(json.content[json.target]);
        elemTechnologyDetails.addClass(anchor.data('technologydetails-size')).offset(anchor.offset());
      } //techID is magically defined by setting data in the .html; not always so we check it
      // and set it to harmless 0 as default. This is used for the repair dock.


      $(document).trigger("ajaxShowElement", typeof technologyId === 'undefined' ? 0 : technologyId);
    }
  });
};

TechnologyDetails.prototype.hide = function () {
  let elemTechnologyDetails = $('#technologydetails');
  removeTooltip(elemTechnologyDetails.find(getTooltipSelector()));
  $('#technologydetails_wrapper').removeClass('slide-up');
  this.startSlideDown();
  $('.showsDetails').removeClass('showsDetails');
};

TechnologyDetails.prototype.startSlideDown = function () {
  $('#technologydetails_wrapper').toggleClass('slide-down', true);
  this.timerSlideDownEnd = setTimeout(function () {
    this.stopSlideDown();
  }.bind(this), 500);
};

TechnologyDetails.prototype.stopSlideDown = function () {
  $('#technologydetails_wrapper').removeClass('slide-down');
  clearTimeout(this.timerSlideDownEnd);
  this.timerSlideDownEnd = null;
};

TechnologyDetails.prototype.setMaximumBuildableAmount = function () {
  var $buildAmount = $('#technologydetails #build_amount');
  $buildAmount.val($buildAmount.attr('max'));
};

// Buddy system and ignore player handlers
// NOTE: The sendBuddyRequestLink handler is now defined in the blade templates
// (galaxy/index.blade.php and highscore/players_points.blade.php) to open a BBCode dialog.
// The old direct-send implementation has been removed to avoid conflicts.

$(document).on('click', '.ignorePlayerLink', function (e) {
  e.preventDefault();
  var playerId = $(this).data('playerid');

  // Create a form and submit it to redirect
  var form = $('<form>', {
    'method': 'POST',
    'action': '/buddies/ignore'
  });

  form.append($('<input>', {
    'type': 'hidden',
    'name': '_token',
    'value': $('meta[name="csrf-token"]').attr('content')
  }));

  form.append($('<input>', {
    'type': 'hidden',
    'name': 'ignored_user_id',
    'value': playerId
  }));

  $('body').append(form);
  form.submit();
});
