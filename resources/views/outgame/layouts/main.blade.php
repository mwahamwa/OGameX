<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <!--
     ===========================================
       ____   _____                     __   __
      / __ \ / ____|                    \ \ / /
     | |  | | |  __  __ _ _ __ ___   ___ \ V /
     | |  | | | |_ |/ _` | '_ ` _ \ / _ \ > <
     | |__| | |__| | (_| | | | | | |  __// . \
      \____/ \_____|\__,_|_| |_| |_|\___/_/ \_\
     ===========================================

     Powered by OGameX - Explore the universe! Conquer your enemies!
     GitHub: https://github.com/lanedirt/OGameX
     Version: {{ \OGame\Facades\GitInfoUtil::getAppVersionBranchCommit() }}

    This application is released under the MIT License. For more details, visit the GitHub repository.
-->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0"/>
    <meta name="robots" content="noindex,nofollow,noarchive,nosnippet"/>
    <title>{{ app(\OGame\Services\SettingsService::class)->universeName() }}</title>

    <link rel="apple-touch-icon" href="/img/icons/20da7e6c416e6cd5f8544a73f588e5.png"/>
    @vite(['resources/css/outgame.css', 'resources/js/outgame.js'])

    <script type="text/javascript">
        (function ($) {
            $.fn.validationEngineLanguage = function () {
            };
            $.validationEngineLanguage = {
                newLang: function () {
                    $.validationEngineLanguage.allRules = {
                        "required": {
                            "alertText": {!! json_encode(__('t_external.validation.required')) !!},
                            "alertTextCheckboxMultiple": {!! json_encode(__('t_external.validation.make_decision')) !!},
                            "alertTextCheckboxe": {!! json_encode(__('t_external.validation.accept_terms')) !!}
                        },
                        "length": {
                            "regex": /^.{3,20}$/,
                            "alertText": {!! json_encode(__('t_external.validation.length')) !!}
                        },
                        "pwLength": {
                            "regex": /^.{4,20}$/,
                            "alertText": {!! json_encode(__('t_external.validation.pw_length')) !!}
                        },
                        "email": {
                            "regex": /^[a-zA-Z0-9_.\-]+@([a-zA-Z0-9\-]+\.)+[a-zA-Z0-9]{2,4}$/,
                            "alertText": {!! json_encode(__('t_external.validation.email')) !!}
                        },
                        "noSpecialCharacters": {
                            "regex": /^[a-zA-Z0-9\s_\-]+$/,
                            "alertText": {!! json_encode(__('t_external.validation.invalid_chars')) !!}
                        },
                        "noBeginOrEndUnderscore": {
                            "regex": /^([^_]+(.*[^_])?)?$/,
                            "alertText": {!! json_encode(__('t_external.validation.no_begin_end_underscore')) !!}
                        },
                        "noBeginOrEndHyphen": {
                            "regex": /^([^\-]+(.*[^\-])?)?$/,
                            "alertText": ""
                        },
                        "noBeginOrEndWhitespace": {
                            "regex": /^([^\s]+(.*[^\s])?)?$/,
                            "alertText": {!! json_encode(__('t_external.validation.no_begin_end_whitespace')) !!}
                        },
                        "notMoreThanThreeUnderscores": {
                            "regex": /^[^_]*(_[^_]*){0,3}$/,
                            "alertText": {!! json_encode(__('t_external.validation.max_three_underscores')) !!}
                        },
                        "notMoreThanThreeHyphen": {
                            "regex": /^[^\-]*(\-[^\-]*){0,3}$/,
                            "alertText": ""
                        },
                        "notMoreThanThreeWhitespaces": {
                            "regex": /^[^\s]*(\s[^\s]*){0,3}$/,
                            "alertText": {!! json_encode(__('t_external.validation.max_three_whitespaces')) !!}
                        },
                        "noCollocateUnderscores": {
                            "regex": /^[^_]*(_[^_]+)*_?$/,
                            "alertText": {!! json_encode(__('t_external.validation.no_consecutive_underscores')) !!}
                        },
                        "noCollocateHyphen": {
                            "regex": /^[^\-]*(\-[^\-]+)*-?$/,
                            "alertText": ""
                        },
                        "noCollocateWhitespaces": {
                            "regex": /^[^\s]*(\s[^\s]+)*\s?$/,
                            "alertText": {!! json_encode(__('t_external.validation.no_consecutive_whitespaces')) !!}
                        },
                        "ajaxUser": {
                            "file": "../validateUser.php",
                            "alertTextOk": {!! json_encode(__('t_external.validation.username_available')) !!},
                            "alertTextLoad": {!! json_encode(__('t_external.validation.username_loading')) !!},
                            "alertText": {!! json_encode(__('t_external.validation.username_taken')) !!}
                        },
                        "ajaxName": {
                            "file": "../validateUser.php",
                            "alertTextOk": {!! json_encode(__('t_external.validation.username_available')) !!},
                            "alertTextLoad": {!! json_encode(__('t_external.validation.username_available')) !!}
                        },
                        "alertText": {!! json_encode(__('t_external.validation.username_taken')) !!},
                        "onlyLetter": {
                            "regex": /^[a-zA-Z ']+$/,
                            "alertText": {!! json_encode(__('t_external.validation.only_letters')) !!}
                        }
                    };
                }
            };
        })(jQuery);

        var universeDistinctions = [];
        var emailOnlySignup = 1;
        var emailOnlyLogin = 1;
        var JSLoca = [{!! json_encode(__('t_external.js.login')) !!}, {!! json_encode(__('t_external.js.close')) !!}];
        var global_language = "{{ app()->getLocale() }}";
        var text_age_check_failed = {!! json_encode(__('t_external.js.age_check_failed')) !!};

        $.validationEngineLanguage.newLang();
    </script>
</head>
@php
    $outgameLocale = app()->getLocale();
    $universeName = app(\OGame\Services\SettingsService::class)->universeName();
@endphp
<body class="lobby-page {{ $outgameLocale }}">
<header class="lobby-topbar">
    <div class="lobby-topbar-inner">
        <a href="{{ route('login') }}" class="lobby-brand" title="{{ __('t_external.login.page_title') }}">
            <span class="lobby-brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#e6f2ff" stroke-width="1.8">
                    <circle cx="12" cy="12" r="5"></circle>
                    <ellipse cx="12" cy="12" rx="10" ry="3.5" transform="rotate(-22 12 12)"></ellipse>
                </svg>
            </span>
            <span class="lobby-brand-name">OGame<span>X</span></span>
            <span class="lobby-universe-pill">{{ $universeName }}</span>
        </a>

        <nav class="lobby-topnav" aria-label="Main">
            <a class="overlay" data-type="ajax" href="/ajax/main/rules">{{ __('t_external.footer.rules') }}</a>
            <a href="http://wiki.ogame.org" target="_blank" rel="noopener noreferrer">{{ __('t_external.nav.wiki') }}</a>
            <div class="lobby-lang-quick">
                <a href="{{ route('language.switch', ['lang' => 'en']) }}" class="@if($outgameLocale === 'en') active @endif">EN</a>
                <a href="{{ route('language.switch', ['lang' => 'it']) }}" class="@if($outgameLocale === 'it') active @endif">IT</a>
                <a href="{{ route('language.switch', ['lang' => 'nl']) }}" class="@if($outgameLocale === 'nl') active @endif">NL</a>
                <a href="{{ route('language.switch', ['lang' => 'fr']) }}" class="@if($outgameLocale === 'fr') active @endif">FR</a>
                <a href="{{ route('language.switch', ['lang' => 'zh-TW']) }}" class="@if($outgameLocale === 'zh-TW') active @endif">繁體中文</a>
            </div>
        </nav>
    </div>
</header>

<main class="lobby-main">
    @yield('content')
</main>

<footer class="lobby-footer">
    <div class="lobby-footer-links">
        <a class="overlay" data-type="ajax" href="/ajax/main/legal">{{ __('t_external.footer.legal') }}</a>
        <span>|</span>
        <a class="overlay" data-type="ajax" href="/ajax/main/privacy-policy">{{ __('t_external.footer.privacy_policy') }}</a>
        <span>|</span>
        <a class="overlay" data-type="ajax" href="/ajax/main/terms">{{ __('t_external.footer.terms') }}</a>
        <span>|</span>
        <a class="overlay" data-type="ajax" href="/ajax/main/contact">{{ __('t_external.footer.contact') }}</a>
        <span>|</span>
        <a class="overlay" data-type="ajax" href="/ajax/main/rules">{{ __('t_external.footer.rules') }}</a>
    </div>
    <div class="lobby-footer-langs">
        <a href="{{ route('language.switch', ['lang' => 'en']) }}" class="@if($outgameLocale === 'en') active @endif">EN</a>
        <span>|</span>
        <a href="{{ route('language.switch', ['lang' => 'it']) }}" class="@if($outgameLocale === 'it') active @endif">IT</a>
        <span>|</span>
        <a href="{{ route('language.switch', ['lang' => 'nl']) }}" class="@if($outgameLocale === 'nl') active @endif">NL</a>
        <span>|</span>
        <a href="{{ route('language.switch', ['lang' => 'fr']) }}" class="@if($outgameLocale === 'fr') active @endif">FR</a>
        <span>|</span>
        <a href="{{ route('language.switch', ['lang' => 'zh-TW']) }}" class="@if($outgameLocale === 'zh-TW') active @endif">繁體中文</a>
    </div>
    <p class="lobby-footer-copy">{{ __('t_external.footer.copyright') }} {{ \OGame\Facades\GitInfoUtil::getAppVersion() }}</p>
</footer>
</body>
</html>
