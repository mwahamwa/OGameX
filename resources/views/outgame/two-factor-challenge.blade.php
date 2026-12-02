@extends('outgame.layouts.main')

@section('content')

<div class="lobby-auth-card lobby-twofactor-wrap">
    <div class="lobby-side-card-header">{{ __('t_external.two_factor.title') }}</div>
    <div class="lobby-auth-body">
        @if ($errors->any())
            <div class="lobby-alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('two-factor.login') }}" id="twoFactorForm">
            @csrf

            <!-- TOTP Code Section -->
            <div id="authCodeSection">
                <p style="color: #b4c8db; font-size: 12px; line-height: 1.5; margin: 0 0 15px 0;">
                    {{ __('t_external.two_factor.auth_code_help') }}
                </p>

                <div class="lobby-field">
                    <label for="code">{{ __('t_external.two_factor.auth_code_label') }}</label>
                    <input type="text"
                           name="code"
                           id="code"
                           class="lobby-input"
                           inputmode="numeric"
                           autofocus
                           autocomplete="one-time-code"
                           maxlength="7"
                           placeholder="{{ __('t_external.two_factor.auth_code_placeholder') }}"
                           style="text-align: center; font-size: 16px; letter-spacing: 2px;"
                    />
                </div>

                <div class="lobby-helper-row" style="text-align: right;">
                    <a href="javascript:void(0);" onclick="toggleRecoveryCode(true)">
                        {{ __('t_external.two_factor.use_recovery_code') }}
                    </a>
                </div>
            </div>

            <!-- Recovery Code Section (Hidden by default) -->
            <div id="recoveryCodeSection" style="display: none;">
                <p style="color: #b4c8db; font-size: 12px; line-height: 1.5; margin: 0 0 15px 0;">
                    {{ __('t_external.two_factor.recovery_code_help') }}
                </p>

                <div class="lobby-field">
                    <label for="recovery_code">{{ __('t_external.two_factor.recovery_code_label') }}</label>
                    <input type="text"
                           name="recovery_code"
                           id="recovery_code"
                           class="lobby-input"
                           autocomplete="one-time-code"
                           placeholder="{{ __('t_external.two_factor.recovery_code_placeholder') }}"
                           style="text-align: center; font-size: 14px;"
                    />
                </div>

                <div class="lobby-helper-row" style="text-align: right;">
                    <a href="javascript:void(0);" onclick="toggleRecoveryCode(false)">
                        {{ __('t_external.two_factor.use_auth_code') }}
                    </a>
                </div>
            </div>

            <div style="margin-top: 20px;">
                <input type="submit"
                       id="twoFactorSubmit"
                       value="{{ __('t_external.two_factor.submit') }}"
                       class="lobby-submit-btn"
                />
            </div>
        </form>
    </div>
</div>

<script type="text/javascript">
    function toggleRecoveryCode(showRecovery) {
        var authSec = document.getElementById('authCodeSection');
        var recSec = document.getElementById('recoveryCodeSection');
        var codeInput = document.getElementById('code');
        var recInput = document.getElementById('recovery_code');

        if (showRecovery) {
            authSec.style.display = 'none';
            recSec.style.display = 'block';
            codeInput.value = '';
            recInput.focus();
        } else {
            authSec.style.display = 'block';
            recSec.style.display = 'none';
            recInput.value = '';
            codeInput.focus();
        }
    }
</script>

@endsection
