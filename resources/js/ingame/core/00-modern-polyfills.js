/**
 * Modern ES2022 jQuery compatibility shims for legacy OGameX plugins:
 * - Cookie read/write/delete (replaces jquery-cookie v1.3.1)
 * - Input selection range (replaces IE6 fieldSelection)
 * - Passive touch swipe (replaces wipetouch)
 * - HTML5 <input type="color"> picker (replaces jquery.colorpicker.js)
 * - URL/fragment deparam, param.querystring/fragment, bbq pushState/getState & native hashchange (replaces jquery.ba-bbq-1.4pre.js)
 * - backgroundPosition jQuery Tween propHook (for trader panel background animations)
 */
(function ($) {
    'use strict';

    // 1. $.cookie / $.removeCookie
    var decodeCookieVal = function (s) {
        try {
            return decodeURIComponent(s.replace(/\+/g, ' '));
        } catch (e) {
            return s;
        }
    };

    $.cookie = function (key, value, options) {
        if (value !== undefined && typeof value !== 'function') {
            var opts = $.extend({}, $.cookie.defaults, options);
            if (typeof opts.expires === 'number') {
                var days = opts.expires;
                var t = opts.expires = new Date();
                t.setDate(t.getDate() + days);
            }
            var encodedVal = value === null ? '' : ($.cookie.raw ? String(value) : encodeURIComponent(String(value)));
            var parts = [
                ($.cookie.raw ? key : encodeURIComponent(key)) + '=' + encodedVal,
                opts.expires ? '; expires=' + opts.expires.toUTCString() : '',
                opts.path ? '; path=' + opts.path : '',
                opts.domain ? '; domain=' + opts.domain : '',
                opts.secure ? '; secure' : ''
            ];
            return (document.cookie = parts.join(''));
        }

        var raw = $.cookie.raw ? function (s) { return s; } : decodeCookieVal;
        var cookies = document.cookie ? document.cookie.split('; ') : [];
        var result = key ? undefined : {};

        for (var i = 0; i < cookies.length; i++) {
            var idx = cookies[i].indexOf('=');
            var name = idx > -1 ? raw(cookies[i].slice(0, idx)) : raw(cookies[i]);
            var cookieVal = idx > -1 ? cookies[i].slice(idx + 1) : '';
            if (cookieVal.indexOf('"') === 0) {
                cookieVal = cookieVal.slice(1, -1).replace(/\\"/g, '"').replace(/\\\\/g, '\\');
            }
            cookieVal = raw(cookieVal);
            if ($.cookie.json && cookieVal) {
                try { cookieVal = JSON.parse(cookieVal); } catch (e) {}
            }
            if (key === name) {
                return cookieVal;
            }
            if (!key && name) {
                result[name] = cookieVal;
            }
        }
        return result;
    };

    $.cookie.defaults = {};
    $.removeCookie = function (key, options) {
        if ($.cookie(key) !== undefined) {
            $.cookie(key, '', $.extend({}, options, { expires: new Date(0) }));
            return true;
        }
        return false;
    };

    // 2. $.fn.getSelection / $.fn.setSelection (native selectionStart/selectionEnd)
    $.fn.getSelection = function () {
        var el = this[0];
        if (!el) {
            return { start: 0, end: 0, length: 0, text: '' };
        }
        var start = typeof el.selectionStart === 'number' ? el.selectionStart : 0;
        var end = typeof el.selectionEnd === 'number' ? el.selectionEnd : start;
        var val = typeof el.value === 'string' ? el.value : '';
        return {
            start: start,
            end: end,
            length: end - start,
            text: val.slice(start, end)
        };
    };

    $.fn.setSelection = function (startOrRange, endArg) {
        var start = typeof startOrRange === 'object' && startOrRange !== null ? (startOrRange.start || 0) : (startOrRange || 0);
        var end = typeof startOrRange === 'object' && startOrRange !== null
            ? (typeof startOrRange.end === 'number' ? startOrRange.end : start + (startOrRange.length || 0))
            : (typeof endArg === 'number' ? endArg : start);

        return this.each(function () {
            if (typeof this.setSelectionRange === 'function') {
                this.focus();
                this.setSelectionRange(start, end);
            }
        });
    };

    // 3. $.fn.wipetouch (native Touch Events)
    $.fn.wipetouch = function (settings) {
        var cfg = $.extend({
            moveX: 40,
            moveY: 40,
            preventDefault: true,
            preventDefaultWhenTriggering: true,
            wipeLeft: null,
            wipeRight: null,
            wipeUp: null,
            wipeDown: null
        }, settings || {});

        return this.each(function () {
            var el = this;
            var startX = 0;
            var startY = 0;
            var tracking = false;

            el.addEventListener('touchstart', function (e) {
                if (!e.touches || e.touches.length !== 1) {
                    tracking = false;
                    return;
                }
                startX = e.touches[0].clientX;
                startY = e.touches[0].clientY;
                tracking = true;
                if (cfg.preventDefault && e.cancelable) {
                    e.preventDefault();
                }
            }, { passive: !cfg.preventDefault });

            el.addEventListener('touchend', function (e) {
                if (!tracking || !e.changedTouches || e.changedTouches.length === 0) {
                    return;
                }
                tracking = false;
                var dx = e.changedTouches[0].clientX - startX;
                var dy = e.changedTouches[0].clientY - startY;
                var absX = Math.abs(dx);
                var absY = Math.abs(dy);

                if (absX >= cfg.moveX && absX > absY) {
                    if (dx < 0 && typeof cfg.wipeLeft === 'function') {
                        cfg.wipeLeft.call(el, e);
                    } else if (dx > 0 && typeof cfg.wipeRight === 'function') {
                        cfg.wipeRight.call(el, e);
                    }
                } else if (absY >= cfg.moveY && absY > absX) {
                    if (dy < 0 && typeof cfg.wipeUp === 'function') {
                        cfg.wipeUp.call(el, e);
                    } else if (dy > 0 && typeof cfg.wipeDown === 'function') {
                        cfg.wipeDown.call(el, e);
                    }
                }
            }, { passive: true });
        });
    };

    // 4. HTML5 <input type="color"> shim for $.colorpicker / $.fn.colorpicker
    $.colorpicker = { regional: {} };

    function getColorpickerState(el) {
        var state = $.data(el, 'ogxColorpicker');
        if (!state) {
            state = { options: { color: '#000000', colorFormat: '#HEX', close: null }, input: null };
            $.data(el, 'ogxColorpicker', state);
        }
        return state;
    }

    function ensureNativeColorInput(el, state) {
        if (state.input) {
            return state.input;
        }
        var picker = document.createElement('input');
        picker.type = 'color';
        picker.value = /^#[0-9a-fA-F]{6}$/.test(state.options.color || '') ? state.options.color : '#000000';
        picker.style.cssText = 'position:fixed;left:-9999px;top:-9999px;width:1px;height:1px;opacity:0;pointer-events:none;';
        document.body.appendChild(picker);

        picker.addEventListener('change', function (evt) {
            var hex = (picker.value || '#000000').toUpperCase();
            var formatted = state.options.colorFormat === 'HEX' ? hex.slice(1) : hex;
            el.value = formatted;
            if (typeof state.options.close === 'function') {
                state.options.close.call(el, evt, { formatted: formatted, hex: hex.slice(1) });
            }
        });

        state.input = picker;
        return picker;
    }

    $.fn.colorpicker = function (arg1, arg2, arg3) {
        if (arg1 === 'option' && arg3 === undefined && typeof arg2 === 'string') {
            var first = this[0];
            return first ? getColorpickerState(first).options[arg2] : undefined;
        }

        return this.each(function () {
            var el = this;
            var state = getColorpickerState(el);

            if (typeof arg1 === 'object' && arg1 !== null) {
                $.extend(state.options, arg1);
                ensureNativeColorInput(el, state);
            } else if (arg1 === 'option') {
                if (typeof arg2 === 'object' && arg2 !== null) {
                    $.extend(state.options, arg2);
                } else if (typeof arg2 === 'string' && arg3 !== undefined) {
                    state.options[arg2] = arg3;
                }
            } else if (arg1 === 'open') {
                var picker = ensureNativeColorInput(el, state);
                if (typeof picker.showPicker === 'function') {
                    try {
                        picker.showPicker();
                        return;
                    } catch (e) {}
                }
                picker.click();
            }
        });
    };

    // 5. Modern URLSearchParams + Hash State (replaces jquery.ba-bbq-1.4pre.js)
    var safeDecode = function (str) {
        try {
            return decodeURIComponent(String(str).replace(/\+/g, ' '));
        } catch (e) {
            return String(str);
        }
    };

    var getFragmentStr = function (url) {
        var u = url !== undefined ? String(url) : window.location.href;
        var hashIdx = u.indexOf('#');
        if (hashIdx === -1) {
            return '';
        }
        var frag = u.slice(hashIdx + 1);
        return frag.charAt(0) === '!' ? frag.slice(1) : frag;
    };

    var getQuerystringStr = function (url) {
        var u = url !== undefined ? String(url) : window.location.href;
        var qIdx = u.indexOf('?');
        if (qIdx === -1) {
            return '';
        }
        var rest = u.slice(qIdx + 1);
        var hIdx = rest.indexOf('#');
        return hIdx === -1 ? rest : rest.slice(0, hIdx);
    };

    var coerceTypes = { 'true': true, 'false': false, 'null': null };

    var deparam = function (params, coerce) {
        var obj = {};
        if (!params || typeof params !== 'string') {
            return obj;
        }
        var pairs = params.replace(/\+/g, ' ').split('&');
        for (var j = 0; j < pairs.length; j++) {
            var param = pairs[j].split('=');
            var key = safeDecode(param[0]);
            if (!key) {
                continue;
            }
            var cur = obj;
            var i = 0;
            var keys = key.split('][');
            var keysLast = keys.length - 1;
            if (/\[/.test(keys[0]) && /\]$/.test(keys[keysLast])) {
                keys[keysLast] = keys[keysLast].replace(/\]$/, '');
                keys = keys.shift().split('[').concat(keys);
                keysLast = keys.length - 1;
            } else {
                keysLast = 0;
            }

            if (param.length >= 2) {
                var val = safeDecode(param.slice(1).join('='));
                if (coerce) {
                    if (val !== '' && !isNaN(val)) {
                        val = +val;
                    } else if (val === 'undefined') {
                        val = undefined;
                    } else if (Object.prototype.hasOwnProperty.call(coerceTypes, val)) {
                        val = coerceTypes[val];
                    }
                }
                if (keysLast) {
                    for (; i <= keysLast; i++) {
                        key = keys[i] === '' ? cur.length : keys[i];
                        cur = cur[key] = i < keysLast
                            ? (cur[key] || (keys[i + 1] && isNaN(keys[i + 1]) ? {} : []))
                            : val;
                    }
                } else if ($.isArray(obj[key])) {
                    obj[key].push(val);
                } else if (obj[key] !== undefined) {
                    obj[key] = [obj[key], val];
                } else {
                    obj[key] = val;
                }
            } else if (key) {
                obj[key] = coerce ? undefined : '';
            }
        }
        return obj;
    };

    $.deparam = deparam;
    $.deparam.querystring = function (url, coerce) {
        if (url === undefined || typeof url === 'boolean') {
            coerce = url;
            url = window.location.href;
        }
        return deparam(getQuerystringStr(url), coerce);
    };
    $.deparam.fragment = function (url, coerce) {
        if (url === undefined || typeof url === 'boolean') {
            coerce = url;
            url = window.location.href;
        } else if (typeof url === 'string' && url.indexOf('#') === -1 && url.indexOf('?') === -1 && url.indexOf('://') === -1) {
            return deparam(url, coerce);
        }
        return deparam(getFragmentStr(url), coerce);
    };

    $.param.sorted = function (a, traditional) {
        if (!a || (typeof a === 'object' && $.isEmptyObject(a))) {
            return '';
        }
        var serialized = $.param(a, traditional);
        if (!serialized) {
            return '';
        }
        var parts = serialized.split('&');
        var keyed = [];
        for (var i = 0; i < parts.length; i++) {
            var k = parts[i].split('=')[0];
            keyed.push([k, i, parts[i]]);
        }
        keyed.sort(function (x, y) {
            return x[0] < y[0] ? -1 : (x[0] > y[0] ? 1 : x[1] - y[1]);
        });
        return $.map(keyed, function (item) { return item[2]; }).join('&');
    };

    var noEscapeRegex = null;
    var fragmentPrefix = '#';

    var buildMergedUrl = function (isFragment, url, params, mergeMode) {
        if (params === undefined) {
            return isFragment ? getFragmentStr(url) : getQuerystringStr(url);
        }
        var strUrl = String(url || '');
        var matches = isFragment
            ? strUrl.match(/^([^#]*)(?:#!|#)?(.*)$/)
            : strUrl.match(/^([^#?]*)\??([^#]*)(#?.*)$/);
        var base = matches[1] || '';
        var existingRaw = matches[2] || '';
        var trailingHash = !isFragment ? (matches[3] || '') : '';
        var qs;

        if (mergeMode === 2 && typeof params === 'string') {
            qs = isFragment ? params.replace(/^.*(?:#!|#)/, '') : params.replace(/^.*\?|#.*$/g, '');
        } else {
            var urlObj = deparam(existingRaw);
            var paramsObj = typeof params === 'string'
                ? (isFragment ? $.deparam.fragment(params) : $.deparam.querystring(params))
                : params;
            var merged = mergeMode === 2
                ? $.extend({}, paramsObj)
                : (mergeMode === 1 ? $.extend({}, paramsObj, urlObj) : $.extend({}, urlObj, paramsObj));
            qs = $.param.sorted(merged);
            if (isFragment && noEscapeRegex) {
                qs = qs.replace(noEscapeRegex, safeDecode);
            }
        }
        return base + (isFragment ? fragmentPrefix : (qs || !base ? '?' : '')) + qs + trailingHash;
    };

    $.param.querystring = function (url, params, mergeMode) {
        return buildMergedUrl(false, url, params, mergeMode);
    };
    $.param.fragment = function (url, params, mergeMode) {
        return buildMergedUrl(true, url, params, mergeMode);
    };
    $.param.fragment.noEscape = function (chars) {
        var list = $.map(String(chars || '').split(''), encodeURIComponent);
        noEscapeRegex = list.length ? new RegExp(list.join('|'), 'g') : null;
    };
    $.param.fragment.ajaxCrawlable = function (state) {
        if (state !== undefined) {
            fragmentPrefix = state ? '#!' : '#';
        }
        return fragmentPrefix === '#!';
    };

    var urlAttrMap = { a: 'href', base: 'href', link: 'href', script: 'src', iframe: 'src', img: 'src', form: 'action' };
    $.elemUrlAttr = function (obj) {
        return $.extend(urlAttrMap, obj || {});
    };

    $.fn.querystring = function (attr, params, mergeMode) {
        return fnUrlMutate('querystring', this, attr, params, mergeMode);
    };
    $.fn.fragment = function (attr, params, mergeMode) {
        return fnUrlMutate('fragment', this, attr, params, mergeMode);
    };

    function fnUrlMutate(mode, $els, attr, params, mergeMode) {
        if (typeof attr === 'object' || params === undefined) {
            mergeMode = params;
            params = attr;
            attr = undefined;
        }
        return $els.each(function () {
            var $this = $(this);
            var targetAttr = attr || urlAttrMap[(this.nodeName || '').toLowerCase()] || '';
            var curUrl = targetAttr ? ($this.attr(targetAttr) || '') : '';
            if (targetAttr) {
                $this.attr(targetAttr, $.param[mode](curUrl, params, mergeMode));
            }
        });
    }

    $.bbq = {
        pushState: function (params, mergeMode) {
            if (typeof params === 'string' && params.charAt(0) === '#' && mergeMode === undefined) {
                mergeMode = 2;
            }
            var hasArgs = params !== undefined;
            window.location.href = $.param.fragment(
                window.location.href,
                hasArgs ? params : {},
                hasArgs ? mergeMode : 2
            );
        },
        getState: function (key, coerce) {
            if (key === undefined || typeof key === 'boolean') {
                return $.deparam.fragment(key);
            }
            return $.deparam.fragment(coerce)[key];
        },
        removeState: function (arr) {
            var state = {};
            if (arr !== undefined) {
                state = $.bbq.getState();
                $.each($.isArray(arr) ? arr : arguments, function (_, key) {
                    delete state[key];
                });
            }
            $.bbq.pushState(state, 2);
        }
    };

    var nativeHashListener = null;
    $.event.special.hashchange = {
        setup: function () {
            if (this !== window) {
                return false;
            }
            if (!nativeHashListener) {
                nativeHashListener = function () {
                    var frag = getFragmentStr();
                    var ev = $.Event('hashchange', {
                        fragment: frag,
                        getState: function (key, coerce) {
                            return key === undefined || typeof key === 'boolean'
                                ? deparam(frag, key)
                                : deparam(frag, coerce)[key];
                        }
                    });
                    $(window).trigger(ev);
                };
                window.addEventListener('hashchange', nativeHashListener);
            }
        },
        teardown: function () {
            if (this === window && nativeHashListener) {
                window.removeEventListener('hashchange', nativeHashListener);
                nativeHashListener = null;
            }
        }
    };

    $.fn.hashchange = function (fn) {
        return fn ? this.bind('hashchange', fn) : this.trigger('hashchange');
    };

    // 6. jQuery Tween hook for animating backgroundPosition (used by Trader panel)
    function parseBgPos(raw) {
        var tokens = String(raw || '').trim().split(/\s+/);
        var named = { center: '50%', left: '0%', right: '100%', top: '0%', bottom: '100%' };
        if (tokens.length === 1 && (tokens[0] === 'top' || tokens[0] === 'bottom')) {
            tokens = ['50%', tokens[0]];
        }
        return [0, 1].map(function (i) {
            var m = (named[tokens[i]] || tokens[i] || '50%').match(/^([+-]=)?([+-]?\d*(?:\.\d+)?)(.*)$/);
            return [m ? m[1] : undefined, m ? (parseFloat(m[2]) || 0) : 0, (m && m[3]) || 'px'];
        });
    }

    function applyBgPos(tween) {
        if (!tween.set) {
            tween.start = parseBgPos($(tween.elem).css('backgroundPosition'));
            tween.end = parseBgPos(tween.end);
            for (var i = 0; i < 2; i++) {
                if (tween.end[i][0]) {
                    tween.end[i][1] = tween.start[i][1] + (tween.end[i][0] === '-=' ? -1 : 1) * tween.end[i][1];
                }
            }
            tween.set = true;
        }
        var x = tween.pos * (tween.end[0][1] - tween.start[0][1]) + tween.start[0][1] + tween.end[0][2];
        var y = tween.pos * (tween.end[1][1] - tween.start[1][1]) + tween.start[1][1] + tween.end[1][2];
        $(tween.elem).css('background-position', x + ' ' + y);
    }

    if ($.Tween && $.Tween.propHooks) {
        $.Tween.propHooks.backgroundPosition = {
            get: function (tween) {
                return parseBgPos($(tween.elem).css(tween.prop));
            },
            set: applyBgPos
        };
    }
    if ($.fx && $.fx.step) {
        $.fx.step.backgroundPosition = applyBgPos;
    }
})(jQuery);
