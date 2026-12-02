@include('ingame.shared.buddy.bbcode-parser')

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>[{{ $alliance->alliance_tag }}] {{ $alliance->alliance_name }} - {{ __('t_ingame.alliance.info_title') }}</title>
    <link rel="stylesheet" href="{{ asset('css/ingame.css') }}">
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            color: #b0b8c4;
            font-family: 'Open Sans', Verdana, Arial, SunSans-Regular, Sans-Serif;
            font-size: 12px;
            background: #080b0f radial-gradient(circle at 50% 10%, #151e2b 0%, #080b0f 100%) no-repeat fixed;
            margin: 0;
            padding: 16px;
        }

        .ally-info-container {
            max-width: 620px;
            margin: 0 auto;
            background: rgba(13, 18, 26, 0.95);
            border: 1px solid #1f2e42;
            border-radius: 8px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.6), 0 0 1px rgba(90, 140, 210, 0.2);
            overflow: hidden;
        }

        /* Top Header Card */
        .ally-hero {
            position: relative;
            background: linear-gradient(180deg, #182332 0%, #101620 100%);
            border-bottom: 1px solid #23354b;
            padding: 20px;
            text-align: center;
        }

        .ally-logo-wrap {
            margin-bottom: 12px;
        }

        .ally-logo-img {
            max-width: 100%;
            max-height: 140px;
            border-radius: 6px;
            border: 1px solid #283e58;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.5);
            image-orientation: from-image;
        }

        .ally-title-wrap {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .ally-tag-badge {
            background: linear-gradient(135deg, #1b4d7e, #0e2945);
            color: #7bc4ff;
            font-size: 15px;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: 4px;
            border: 1px solid #2e669e;
            letter-spacing: 0.5px;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.8);
        }

        .ally-name-heading {
            color: #e4edf8;
            font-size: 19px;
            font-weight: 700;
            margin: 0;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.8);
        }

        .ally-class-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(25, 38, 55, 0.8);
            border: 1px solid #2d4666;
            border-radius: 20px;
            padding: 3px 12px;
            font-size: 11px;
            color: #8da4be;
            margin-top: 8px;
        }

        /* KPI Stats Cards */
        .ally-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            padding: 16px 20px;
            background: #0b0f16;
            border-bottom: 1px solid #1a2535;
        }

        .stat-card {
            background: #111822;
            border: 1px solid #1d2b3c;
            border-radius: 6px;
            padding: 10px 12px;
            text-align: center;
            transition: transform 0.15s ease, border-color 0.15s ease;
        }

        .stat-card:hover {
            border-color: #345070;
            transform: translateY(-1px);
        }

        .stat-label {
            color: #6f8298;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .stat-value {
            color: #f0f4f8;
            font-size: 15px;
            font-weight: 700;
        }

        .stat-value.highlight {
            color: #f7a626;
            text-shadow: 0 0 8px rgba(247, 166, 38, 0.3);
        }

        .stat-sub {
            color: #55677b;
            font-size: 10px;
            margin-top: 3px;
        }

        /* Points Breakdown Bar */
        .ally-points-detail {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            padding: 10px 20px;
            background: #0e141d;
            border-bottom: 1px solid #1a2535;
            font-size: 11px;
        }

        .point-item {
            display: flex;
            justify-content: space-between;
            color: #7b8ea3;
            background: rgba(18, 26, 37, 0.6);
            padding: 4px 8px;
            border-radius: 4px;
            border-left: 2px solid #2d4666;
        }

        .point-item span.val {
            color: #cdd9e6;
            font-weight: 600;
        }

        /* Presentation Text Section */
        .ally-section {
            padding: 18px 20px;
            border-bottom: 1px solid #1a2535;
        }

        .ally-section-title {
            color: #8da4be;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            margin: 0 0 12px 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .ally-section-title::after {
            content: '';
            flex: 1;
            height: 1px;
            background: linear-gradient(90deg, #22344a 0%, transparent 100%);
        }

        .ally-text-box {
            background: #0d121a;
            border: 1px solid #1a2636;
            border-radius: 6px;
            padding: 14px 16px;
            color: #c2cdd8;
            font-size: 12px;
            line-height: 1.6;
            max-height: 280px;
            overflow-y: auto;
            word-break: break-word;
        }

        .ally-text-box::-webkit-scrollbar {
            width: 6px;
        }
        .ally-text-box::-webkit-scrollbar-track {
            background: #0a0e14;
        }
        .ally-text-box::-webkit-scrollbar-thumb {
            background: #23354b;
            border-radius: 3px;
        }

        .ally-homepage-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #152232;
            color: #7bc4ff;
            border: 1px solid #263d59;
            padding: 6px 14px;
            border-radius: 4px;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            margin-top: 10px;
            transition: all 0.15s ease;
        }

        .ally-homepage-btn:hover {
            background: #1c2e44;
            border-color: #3b5f8a;
            color: #a4d7ff;
        }

        /* Member Roster Preview */
        .ally-members-list {
            display: flex;
            flex-direction: column;
            gap: 4px;
            max-height: 180px;
            overflow-y: auto;
        }

        .member-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #0f151f;
            border: 1px solid #182230;
            border-radius: 4px;
            padding: 6px 10px;
            font-size: 11px;
        }

        .member-row:hover {
            background: #141c29;
            border-color: #243448;
        }

        .member-name {
            color: #d1dce7;
            font-weight: 600;
        }

        .member-rank {
            color: #6e849c;
            font-size: 10px;
            background: #16202c;
            padding: 2px 8px;
            border-radius: 3px;
            border: 1px solid #202e40;
        }

        /* Action Buttons Footer */
        .ally-footer {
            padding: 16px 20px;
            background: #0b0e14;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }

        .btn-apply-hero {
            background: linear-gradient(180deg, #2b7bc7 0%, #164d85 100%);
            color: #ffffff;
            border: 1px solid #3d92e5;
            border-radius: 5px;
            padding: 10px 24px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(35, 120, 200, 0.35);
            transition: all 0.2s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-apply-hero:hover {
            background: linear-gradient(180deg, #388de0 0%, #1c5ba1 100%);
            border-color: #5bb0ff;
            box-shadow: 0 6px 20px rgba(35, 120, 200, 0.5);
            transform: translateY(-1px);
        }

        .btn-apply-hero:active {
            transform: translateY(1px);
        }

        .btn-close-win {
            background: #161e2a;
            color: #8da4be;
            border: 1px solid #253346;
            border-radius: 5px;
            padding: 10px 18px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .btn-close-win:hover {
            background: #1f2a3a;
            color: #c4d4e6;
            border-color: #354a65;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11px;
            font-weight: 600;
        }
        .status-pill.open {
            color: #4bd97d;
        }
        .status-pill.closed {
            color: #e55c5c;
        }
        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
        }
        .status-dot.open {
            background: #4bd97d;
            box-shadow: 0 0 6px rgba(75, 217, 125, 0.6);
        }
        .status-dot.closed {
            background: #e55c5c;
            box-shadow: 0 0 6px rgba(229, 92, 92, 0.6);
        }
    </style>
</head>
<body class="no-touch">
    <div id="allianceInfo" class="ally-info-container">
        <!-- Hero Header -->
        <div class="ally-hero">
            @if($alliance->logo_url)
                <div class="ally-logo-wrap">
                    <img src="{{ $alliance->logo_url }}" class="ally-logo-img" alt="{{ __('t_ingame.alliance.logo') }}">
                </div>
            @endif

            <div class="ally-title-wrap">
                <span class="ally-tag-badge">[{{ $alliance->alliance_tag }}]</span>
                <h1 class="ally-name-heading">{{ $alliance->alliance_name }}</h1>
            </div>

            <div class="ally-class-pill">
                @php
                    $infoClass = $alliance->alliance_class instanceof \OGame\Enums\AllianceClass
                        ? $alliance->alliance_class
                        : (\OGame\Enums\AllianceClass::tryFrom((int)$alliance->alliance_class) ?? \OGame\Enums\AllianceClass::NONE);
                @endphp
                @if($infoClass === \OGame\Enums\AllianceClass::WARRIOR)
                    <span class="sprite allianceclass small warrior" style="vertical-align: middle; margin-right: 4px;"></span> {{ __('t_ingame.alliance.class_warriors') }}
                @elseif($infoClass === \OGame\Enums\AllianceClass::RESEARCHER)
                    <span class="sprite allianceclass small explorer" style="vertical-align: middle; margin-right: 4px;"></span> {{ __('t_ingame.alliance.class_researchers') }}
                @elseif($infoClass === \OGame\Enums\AllianceClass::TRADER)
                    <span class="sprite allianceclass small trader" style="vertical-align: middle; margin-right: 4px;"></span> {{ __('t_ingame.alliance.class_traders') }}
                @else
                    {{ __('t_ingame.alliance.no_class') }}
                @endif
            </div>
        </div>

        <!-- 3-Column Stats Grid -->
        <div class="ally-stats-grid">
            <!-- Rank & Total Points -->
            <div class="stat-card">
                <div class="stat-label">{{ __('t_ingame.alliance.highscore') }}</div>
                <div class="stat-value highlight">#{{ $allianceRank ?? '-' }}</div>
                <div class="stat-sub">{{ number_format($totalPoints) }} pts</div>
            </div>

            <!-- Members & Recruitment Status -->
            <div class="stat-card">
                <div class="stat-label">{{ __('t_ingame.alliance.member') }}</div>
                <div class="stat-value">{{ $memberCount }}</div>
                <div class="stat-sub">
                    <span class="status-pill {{ $alliance->is_open ? 'open' : 'closed' }}">
                        <span class="status-dot {{ $alliance->is_open ? 'open' : 'closed' }}"></span>
                        {{ $alliance->is_open ? __('t_ingame.alliance.status_open_short') : __('t_ingame.alliance.status_closed_short') }}
                    </span>
                </div>
            </div>

            <!-- Points Average & Founder -->
            <div class="stat-card">
                <div class="stat-label">{{ __('t_ingame.alliance.average_points_member') }}</div>
                <div class="stat-value">{{ number_format($averagePoints) }}</div>
                <div class="stat-sub">{{ __('t_ingame.alliance.founder') }}: {{ $founder ? $founder->username : '-' }}</div>
            </div>
        </div>

        <!-- Detailed Points Breakdown -->
        <div class="ally-points-detail">
            <div class="point-item">
                <span>{{ __('t_ingame.alliance.economy') }}</span>
                <span class="val">{{ number_format($economyPoints) }}</span>
            </div>
            <div class="point-item">
                <span>{{ __('t_ingame.alliance.research') }}</span>
                <span class="val">{{ number_format($researchPoints) }}</span>
            </div>
            <div class="point-item">
                <span>{{ __('t_ingame.alliance.military') }}</span>
                <span class="val">{{ number_format($militaryPoints) }}</span>
            </div>
        </div>

        <!-- External Presentation Area -->
        <div class="ally-section">
            <h3 class="ally-section-title">{{ __('t_ingame.alliance.presentation') }}</h3>
            @if($alliance->external_text)
                <div class="ally-text-box" id="allianceTextContent">
                    {{ $alliance->external_text }}
                </div>
            @else
                <div class="ally-text-box" style="color: #627282; font-style: italic; text-align: center; padding: 24px;">
                    {{ __('t_ingame.alliance.no_presentation_text') }}
                </div>
            @endif

            @if($alliance->homepage_url)
                <a href="{{ $alliance->homepage_url }}" target="_blank" rel="noopener noreferrer" class="ally-homepage-btn">
                    {{ __('t_ingame.alliance.visit_website') }} ({{ $alliance->homepage_url }})
                </a>
            @endif
        </div>

        <!-- Members Preview Section (if members exist) -->
        @if(!empty($members) && $members->count() > 0)
            <div class="ally-section">
                <h3 class="ally-section-title">{{ __('t_ingame.alliance.members_roster') }} ({{ $members->count() }})</h3>
                <div class="ally-members-list">
                    @foreach($members as $m)
                        <div class="member-row">
                            <span class="member-name">{{ $m->user?->username ?? 'Unknown' }}</span>
                            <span class="member-rank">{{ $m->rank?->rank_name ?? ($m->user_id === $alliance->founder_user_id ? $alliance->founder_rank_name : $alliance->newcomer_rank_name) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Action Footer -->
        <div class="ally-footer">
            @if($canApply)
                <button class="btn-apply-hero" id="applyToAllianceBtn">
                    {{ __('t_ingame.alliance.apply_title') }}
                </button>
            @endif
            <button class="btn-close-win" onclick="window.close();">
                &times; {{ __('t_ingame.alliance.close_btn') }}
            </button>
        </div>

        <!-- Decision Modal for Applications -->
        <div id="decisionTB" style="display:none;">
            <div id="errorBoxDecision" class="errorBox TBfixedPosition">
                <div class="head"><h4 id="errorBoxDecisionHead">-</h4></div>
                <div class="middle">
                    <span id="errorBoxDecisionContent">-</span>
                    <div class="response">
                        <div style="float:left; width:180px;">
                            <a href="javascript:void(0);" class="yes"><span id="errorBoxDecisionYes">.</span></a>
                        </div>
                        <div style="float:left; width:180px;">
                            <a href="javascript:void(0);" class="no"><span id="errorBoxDecisionNo">.</span></a>
                        </div>
                        <br class="clearfloat">
                    </div>
                </div>
                <div class="foot"></div>
            </div>
        </div>

        <!-- Notification Fadebox -->
        <div id="fadeBox" class="fadeBox fixedPostion" style="display:none;" role="alert">
            <span id="fadeBoxStyle" class="success"></span>
            <p id="fadeBoxContent"></p>
        </div>

        <div id="notifyTB" style="display:none;">
            <div id="errorBoxNotify" class="errorBox TBfixedPosition">
                <div class="head"><h4 id="errorBoxNotifyHead">-</h4></div>
                <div class="middle">
                    <span id="errorBoxNotifyContent">-</span>
                    <div class="response">
                        <div>
                            <a href="javascript:void(0);" class="ok">
                                <span id="errorBoxNotifyOk">.</span>
                            </a>
                        </div>
                        <br class="clearfloat">
                    </div>
                </div>
                <div class="foot"></div>
            </div>
        </div>
    </div>

    <script type="text/javascript" src="{{ asset('js/ingame.js') }}"></script>
    <script type="text/javascript">
        isMobile = false;
        isMobileApp = false;
        LocalizationStrings = {!! json_encode([
            'attention'       => __('t_ingame.shared.caution'),
            'yes'             => __('t_ingame.shared.yes'),
            'no'              => __('t_ingame.shared.no'),
            'ok'              => 'Ok',
            'ok'              => __('t_ingame.layout.js_ok'),
            'redirectMessage' => __('t_ingame.alliance.redirect_confirm'),
        ]) !!};

        initAllianceInfo();
        initBBCodes();

        // Parse BBCode in alliance text on page load
        $(document).ready(function() {
            var allianceTextElement = document.getElementById('allianceTextContent');
            if (allianceTextElement && typeof window.buddyBBCodeParser === 'function') {
                var rawText = allianceTextElement.textContent.trim();
                if (rawText) {
                    allianceTextElement.innerHTML = window.buddyBBCodeParser(rawText);
                }
            }

            // Handle apply to alliance button
            $('#applyToAllianceBtn').on('click', function() {
                errorBoxDecision(
                    LocalizationStrings.attention,
                    @json(__('t_ingame.alliance.apply_confirm')),
                    LocalizationStrings.yes,
                    LocalizationStrings.no,
                    function() {
                        $.ajax({
                            url: '{{ route('alliance.apply') }}',
                            type: 'POST',
                            data: {
                                alliance_id: {{ $alliance->id }},
                                message: '',
                                _token: '{{ csrf_token() }}'
                            },
                            success: function(response) {
                                if (response.success) {
                                    fadeBox(response.message || @json(__('t_ingame.alliance.msg_apply_success')), false);
                                    setTimeout(function() {
                                        window.close();
                                    }, 2000);
                                } else {
                                    fadeBox(response.message || @json(__('t_ingame.alliance.msg_apply_error')), true);
                                }
                            },
                            error: function(xhr) {
                                var errorMessage = @json(__('t_ingame.alliance.msg_apply_error'));
                                if (xhr.responseJSON && xhr.responseJSON.message) {
                                    errorMessage = xhr.responseJSON.message;
                                }
                                fadeBox(errorMessage, true);
                            }
                        });
                    }
                );
            });
        });
    </script>
</body>
</html>
