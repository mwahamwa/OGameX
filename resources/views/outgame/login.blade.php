@extends('outgame.layouts.main')

@section('content')
@php
    $registerActive = $errors->register->any();
    $universeName = app(\OGame\Services\SettingsService::class)->universeName();
@endphp

<div class="lobby-stage">
    {{-- Left Card: Game Description --}}
    <aside class="lobby-side-card lobby-info-card">
        <div class="lobby-side-card-header">{{ __('t_external.home.title') }}</div>
        <div class="lobby-side-card-body">
            <p>{!! __('t_external.home.description_html') !!}</p>
            <div class="lobby-side-actions">
                <a class="lobby-pill-link overlay" data-type="ajax" href="/ajax/main/rules">{{ __('t_external.footer.rules') }}</a>
                <a class="lobby-pill-link" href="http://wiki.ogame.org" target="_blank" rel="noopener noreferrer">{{ __('t_external.nav.wiki') }}</a>
            </div>
        </div>
    </aside>

    {{-- Center Card: Tabbed Login / Register --}}
    <section class="lobby-auth-card" id="lobbyAuthCard">
        <div class="lobby-auth-tabs" role="tablist">
            <button type="button"
                    id="lobbyTabLogin"
                    class="lobby-auth-tab {{ $registerActive ? '' : 'active' }}"
                    data-target="login"
                    role="tab"
                    aria-selected="{{ $registerActive ? 'false' : 'true' }}">
                {{ __('t_external.login.submit') }}
            </button>
            <button type="button"
                    id="lobbyTabRegister"
                    class="lobby-auth-tab {{ $registerActive ? 'active' : '' }}"
                    data-target="subscribe"
                    role="tab"
                    aria-selected="{{ $registerActive ? 'true' : 'false' }}">
                {{ __('t_external.register.submit') }}
            </button>
        </div>

        <div class="lobby-auth-body">
            {{-- Login Pane --}}
            <div id="login" class="lobby-auth-pane {{ $registerActive ? '' : 'active' }}">
                @if (session('ban_message') || $errors->has('email') || $errors->has('password'))
                    <div class="lobby-alert">
                        @if (session('ban_message'))
                            <p><strong>{{ session('ban_message') }}</strong></p>
                        @endif
                        @if ($errors->has('email'))
                            <p><strong>{{ $errors->first('email') }}</strong></p>
                        @endif
                        @if ($errors->has('password'))
                            <p><strong>{{ $errors->first('password') }}</strong></p>
                        @endif
                    </div>
                @endif

                <form id="loginForm" name="loginForm" method="post" action="{{ route('login') }}">
                    {{ csrf_field() }}

                    <div class="lobby-field">
                        <label for="usernameLogin">{{ __('t_external.login.email_label') }}</label>
                        <input class="lobby-input js_userName"
                               type="text"
                               onKeyDown="hideLoginErrorBox();"
                               id="usernameLogin"
                               name="email"
                               value="{{ old('email') }}"
                               autocomplete="email"
                        />
                    </div>

                    <div class="lobby-field">
                        <label for="passwordLogin">{{ __('t_external.login.password_label') }}</label>
                        <input class="lobby-input"
                               type="password"
                               onKeyDown="hideLoginErrorBox();"
                               id="passwordLogin"
                               name="password"
                               maxlength="128"
                               autocomplete="current-password"
                        />
                    </div>

                    <div class="lobby-field">
                        <label for="serverLogin">{{ __('t_external.login.universe_label') }}</label>
                        <select class="lobby-select js_uniUrl" id="serverLogin" name="uni">
                            <option value="s1">{{ $universeName }}</option>
                        </select>
                    </div>

                    <p id="TermsAndConditionsAcceptWithLogin" class="lobby-terms-note">
                        {!! __('t_external.login.terms_accept_html') !!}
                    </p>

                    <input type="submit" id="loginSubmit" class="lobby-submit-btn" value="{{ __('t_external.login.submit') }}"/>
                </form>
            </div>

            {{-- Register Pane --}}
            <div id="subscribe" class="lobby-auth-pane {{ $registerActive ? 'active' : '' }}">
                @if ($errors->register->has('username') || $errors->register->has('email') || $errors->register->has('password'))
                    <div class="lobby-alert">
                        @if ($errors->register->has('username'))
                            <p><strong>{{ $errors->register->first('username') }}</strong></p>
                        @endif
                        @if ($errors->register->has('email'))
                            <p><strong>{{ $errors->register->first('email') }}</strong></p>
                        @endif
                        @if ($errors->register->has('password'))
                            <p><strong>{{ $errors->register->first('password') }}</strong></p>
                        @endif
                    </div>
                @endif

                <form id="subscribeForm"
                      name="subscribeForm"
                      method="POST"
                      action="{{ route('register') }}"
                      autocomplete="off">
                    {{ csrf_field() }}
                    <input type="hidden" name="v" value="3"/>
                    <input type="hidden" name="step" value="validate"/>
                    <input type="hidden" name="kid" value=""/>
                    <input type="hidden" name="errorCodeOn" value="1"/>
                    <input type="hidden" name="is_utf8" value="1"/>
                    <input type="hidden" id="agb" name="agb" value="on"/>

                    <div class="lobby-field">
                        <label for="username">{{ __('t_external.register.username_label') }}</label>
                        <input class="lobby-input validate[optional,custom[noSpecialCharacters],custom[noBeginOrEndUnderscore],custom[noBeginOrEndWhitespace],custom[notMoreThanThreeUnderscores],custom[notMoreThanThreeWhitespaces],custom[noCollocateUnderscores],custom[noCollocateWhitespaces],custom[length]]"
                               type="text"
                               id="username"
                               name="username"
                               maxlength="20"
                               placeholder="{{ __('t_external.register.username_placeholder') }}"
                               value="{{ old('username') }}"
                        />
                    </div>

                    <div class="lobby-field">
                        <label for="email">{{ __('t_external.register.email_label') }}</label>
                        <input class="lobby-input validate[required,custom[email]]"
                               type="text"
                               id="email"
                               name="email"
                               value="{{ old('email') }}"
                               autocomplete="email"
                        />
                    </div>

                    <div class="lobby-field">
                        <label for="password">{{ __('t_external.register.password_label') }}</label>
                        <input class="lobby-input validate[required,custom[pwLength]]"
                               type="password"
                               id="password"
                               name="password"
                               autocomplete="new-password"
                               value="{{ old('password') }}"
                               maxlength="128"
                        />
                    </div>

                    <div class="lobby-field">
                        <label for="serverRegister">{{ __('t_external.register.universe_label') }}</label>
                        <select class="lobby-select" id="serverRegister" name="uni">
                            <option value="s1">{{ $universeName }}</option>
                        </select>
                    </div>

                    <p id="agbLabel" class="lobby-terms-note">
                        {!! __('t_external.register.terms_html') !!}
                    </p>

                    <input type="submit" id="regSubmit" class="lobby-submit-btn" value="{{ __('t_external.register.submit') }}"/>
                </form>
            </div>
        </div>
    </section>

    {{-- Right Card: Quick Links --}}
    <aside class="lobby-side-card lobby-links-card">
        <div class="lobby-side-card-header">{{ __('t_external.home.links_title') }}</div>
        <div class="lobby-side-card-body">
            <div class="lobby-links-grid">
                <a class="lobby-link-item overlay" data-type="ajax" href="/ajax/main/rules">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                    <span>{{ __('t_external.footer.rules') }}</span>
                </a>
                <a class="lobby-link-item" href="http://wiki.ogame.org" target="_blank" rel="noopener noreferrer">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                    <span>{{ __('t_external.nav.wiki') }}</span>
                </a>
                <a class="lobby-link-item overlay" data-type="ajax" href="/ajax/main/terms">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <span>{{ __('t_external.footer.terms') }}</span>
                </a>
                <a class="lobby-link-item overlay" data-type="ajax" href="/ajax/main/privacy-policy">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                    <span>{{ __('t_external.footer.privacy_policy') }}</span>
                </a>
                <a class="lobby-link-item overlay" data-type="ajax" href="/ajax/main/legal">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    <span>{{ __('t_external.footer.legal') }}</span>
                </a>
                <a class="lobby-link-item overlay" data-type="ajax" href="/ajax/main/contact">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                    <span>{{ __('t_external.footer.contact') }}</span>
                </a>
            </div>
        </div>
    </aside>
</div>

<script type="text/javascript">
    $(document).ready(function () {
        var $tabs = $('.lobby-auth-tab');
        var $panes = $('.lobby-auth-pane');

        function activateTab(targetId) {
            $('.formError').hide();
            $tabs.removeClass('active').attr('aria-selected', 'false');
            $tabs.filter('[data-target="' + targetId + '"]').addClass('active').attr('aria-selected', 'true');
            $panes.removeClass('active');
            $('#' + targetId).addClass('active');
        }

        $tabs.on('click', function () {
            activateTab($(this).data('target'));
        });

        if (window.location.hash === '#register') {
            activateTab('subscribe');
        }
    });
</script>
@endsection
