/**
 * OGameX Responsive Interaction Handler
 * Manages mobile drawer toggles and responsive viewport interactions
 */

(function ($) {
    'use strict';

    function initResponsive() {
        var isBusy = false;

        function closeAllDrawers() {
            var menuText = (window.LocalizationStrings && window.LocalizationStrings.menu) ? window.LocalizationStrings.menu : 'Menu';
            $('#left').removeClass('mobile-open');
            $('#right').removeClass('mobile-open');
            $('#mobileDrawerBackdrop').removeClass('active');
            $('#mobileNavToggle').removeClass('active').find('span').text('☰ ' + menuText);
            $('#mobilePlanetsToggle').removeClass('active');
            $('body').removeClass('drawer-open');
            $('#right .smallplanet a').removeClass('mobile-tooltip-active');
            if (typeof Tipped !== 'undefined' && Tipped.hideAll) {
                Tipped.hideAll();
            }
        }

        function toggleLeftDrawer() {
            if (isBusy) return;
            isBusy = true;
            setTimeout(function () {
                isBusy = false;
            }, 250);

            var $left = $('#left');
            var isOpen = $left.hasClass('mobile-open');

            if (isOpen) {
                closeAllDrawers();
            } else {
                closeAllDrawers();
                var closeText = (window.LocalizationStrings && window.LocalizationStrings.close) ? window.LocalizationStrings.close : 'Close';
                $left.addClass('mobile-open');
                $('#mobileDrawerBackdrop').addClass('active');
                $('#mobileNavToggle').addClass('active').find('span').text('✕ ' + closeText);
                $('body').addClass('drawer-open');
            }
        }

        function toggleRightDrawer() {
            if (isBusy) return;
            isBusy = true;
            setTimeout(function () {
                isBusy = false;
            }, 250);

            var $right = $('#right');
            var isOpen = $right.hasClass('mobile-open');

            if (isOpen) {
                closeAllDrawers();
            } else {
                closeAllDrawers();
                $right.addClass('mobile-open');
                $('#mobileDrawerBackdrop').addClass('active');
                $('#mobilePlanetsToggle').addClass('active');
                $('body').addClass('drawer-open');
            }
        }

        // Toggle buttons
        $(document).on('click', '#mobileNavToggle', function (e) {
            e.preventDefault();
            e.stopPropagation();
            toggleLeftDrawer();
        });

        $(document).on('click', '#mobilePlanetsToggle', function (e) {
            e.preventDefault();
            e.stopPropagation();
            toggleRightDrawer();
        });

        // Close on backdrop click or close button
        $(document).on('click', '#mobileDrawerBackdrop, .drawer-close-btn, .js-close-drawer', function (e) {
            e.preventDefault();
            e.stopPropagation();
            closeAllDrawers();
        });

        // Close mobile popups / tooltips on close button
        $(document).on('click', '.tpd-tooltip .close-tooltip', function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (typeof Tipped !== 'undefined' && Tipped.hideAll) {
                Tipped.hideAll();
            }
        });

        // Mobile tap on planets/moons: display tooltip first without immediately navigating away
        $(document).on('click', '#right .smallplanet a.planetlink, #right .smallplanet a.moonlink', function (e) {
            if ($(window).width() <= 768) {
                var $this = $(this);
                // If this element was already tapped and has its tooltip active, allow the normal navigation to proceed
                if ($this.hasClass('mobile-tooltip-active')) {
                    $this.removeClass('mobile-tooltip-active');
                    return true;
                }

                e.preventDefault();
                e.stopPropagation();

                $('#right .smallplanet a').removeClass('mobile-tooltip-active');
                $this.addClass('mobile-tooltip-active');

                if (typeof Tipped !== 'undefined') {
                    Tipped.show(this);
                }
            }
        });

        // Quick build +5 levels on building tiles
        $(document).on('click', '.technology .icon button.buildmulti', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            var techId = $(this).data('technology');
            if (typeof buildListActionBuild === 'function') {
                buildListActionBuild(techId, 5, 1);
            }
        });

        // Demolish 1 level on building tiles
        $(document).on('click', '.technology .icon button.demolish', function (e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            var techId = $(this).data('technology');
            var confirmMsg = $(this).data('confirm') || ((window.LocalizationStrings && window.LocalizationStrings.confirm_demolish) ? window.LocalizationStrings.confirm_demolish : 'Are you sure you want to demolish 1 level of this building?');
            var title = (window.LocalizationStrings && window.LocalizationStrings.attention) || 'Attention';
            var yesText = (window.LocalizationStrings && window.LocalizationStrings.yes) || 'Yes';
            var noText = (window.LocalizationStrings && window.LocalizationStrings.no) || 'No';

            if (typeof errorBoxDecision === 'function') {
                errorBoxDecision(title, confirmMsg, yesText, noText, function () {
                    if (typeof buildListActionDemolish === 'function') {
                        buildListActionDemolish(techId);
                    }
                });
            } else if (confirm(confirmMsg)) {
                if (typeof buildListActionDemolish === 'function') {
                    buildListActionDemolish(techId);
                }
            }
        });

        // Mobile tap selection on fleet dispatch ship tiles
        $(document).on('click', '#fleet1 #technologies li.technology', function (e) {
            if ($(e.target).is('input')) {
                return;
            }
            e.preventDefault();
            e.stopPropagation();

            var $input = $(this).find('input');
            if ($input.prop('disabled')) {
                return;
            }

            var $amountSpan = $(this).find('.amount');
            var maxAmount = parseInt($amountSpan.data('value')) || 0;
            if (maxAmount <= 0) {
                return;
            }

            var currentVal = parseInt($input.val()) || 0;
            var newVal = (currentVal < maxAmount) ? maxAmount : 0;
            $input.val(newVal > 0 ? newVal : '');
            $input.trigger('change').trigger('keyup');

            if (typeof fleetDispatcher !== 'undefined' && typeof fleetDispatcher.refresh === 'function') {
                fleetDispatcher.refresh();
                if (typeof fleetDispatcher.focusSubmitFleet1 === 'function') {
                    fleetDispatcher.focusSubmitFleet1();
                }
            }
        });

        // Close mobile popups when tapping outside
        $(document).on('click', function (e) {
            if ($(window).width() <= 768 && $('.tpd-tooltip:visible').length > 0) {
                if (!$(e.target).closest('.tpd-tooltip, .tooltip, .tooltipRel, .tooltipClose, .planetlink, .moonlink, .cellPlanet, .cellMoon, .cellDebris, .cellPlayerName, .cellAlliance').length) {
                    $('#right .smallplanet a').removeClass('mobile-tooltip-active');
                    if (typeof Tipped !== 'undefined' && Tipped.hideAll) {
                        Tipped.hideAll();
                    }
                }
            }
        });

        // Close on Escape key and single-key navigation shortcuts
        var navigationShortcuts = ['o', 'r', 'f', 't', 's', 'd', 'm', 'g', 'e'];
        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' || e.keyCode === 27) {
                closeAllDrawers();
                if (typeof Tipped !== 'undefined' && Tipped.hideAll) {
                    Tipped.hideAll();
                }
                return;
            }

            if (e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) {
                return;
            }

            var $target = $(e.target);
            if ($target.is('input, textarea, select, [contenteditable]') || $target.closest('[contenteditable="true"]').length > 0) {
                return;
            }

            if ($('.ui-dialog:visible input:focus, .ui-dialog:visible textarea:focus').length > 0) {
                return;
            }

            var key = typeof e.key === 'string' ? e.key.toLowerCase() : '';
            if (navigationShortcuts.indexOf(key) === -1) {
                return;
            }

            var $menuLink = $('#menuTable a.menubutton[accesskey="' + key + '"]').first();
            var targetHref = $menuLink.attr('href');
            if ($menuLink.length > 0 && targetHref && targetHref !== '#') {
                e.preventDefault();
                window.location.href = targetHref;
            }
        });

        // Resize
        $(window).on('resize', function () {
            if ($(window).width() > 768) {
                closeAllDrawers();
            }
        });

        // Performance optimization: Page Visibility API
        // Save battery and CPU when tab is hidden, refresh status on resume
        if (typeof document.addEventListener !== 'undefined' && typeof document.hidden !== 'undefined') {
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) {
                    if (typeof getAjaxEventbox === 'function') {
                        getAjaxEventbox();
                    }
                }
            });
        }
    }

    $(document).ready(function () {
        initResponsive();
    });
})(jQuery);
