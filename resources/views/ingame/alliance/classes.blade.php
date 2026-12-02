{{-- Alliance Classes Tab --}}
@php
    use OGame\Enums\AllianceClass;
    $currentClass = $alliance->alliance_class ?? null;
    $canManage = $canManageClasses ?? false;
    $userDm = $darkMatter ?? 0;
    $isFree = $isFreeSelection ?? ($currentClass === null || $currentClass === AllianceClass::NONE);
@endphp

<div id="allianceclassselection">
    <div class="content">
        <h2>{{ __('t_ingame.alliance.select_class_title') }}</h2>
        <p>{{ __('t_ingame.alliance.select_class_note') }}</p>

        <div class="allianceclass boxes">
            {{-- Warriors Class --}}
            @php $isWarrior = ($currentClass === AllianceClass::WARRIOR); @endphp
            <div class="allianceclass box {{ $isWarrior ? 'selectedClass' : '' }}" data-alliance-class-id="1" data-alliance-class-name="{{ __('t_ingame.alliance.class_warriors') }}" data-alliance-class-price="400000">
                <div class="buttons">
                    @if ($isWarrior)
                        <a class="build-it_disabled selected">
                            <span>{{ __('t_ingame.alliance.active_class') }}</span>
                        </a>
                    @elseif ($canManage && ($isFree || $userDm >= 400000))
                        <a class="build-it js_hideTipOnMobile select-alliance-class" href="javascript:void(0);" data-class-id="1" data-class-name="{{ __('t_ingame.alliance.class_warriors') }}">
                            <span>{{ $isFree ? __('t_ingame.alliance.select_free') : __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @elseif ($canManage)
                        <a class="build-it_disabled tooltip js_hideTipOnMobile nodarkmatter" href="javascript:void(0);" data-tooltip-title="{{ __('t_ingame.alliance.no_dark_matter') }}">
                            <span>{{ __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @else
                        <a class="build-it_disabled tooltip js_hideTipOnMobile" href="javascript:void(0);" data-tooltip-title="{{ __('t_ingame.alliance.permissions_required_class') }}">
                            <span>{{ $isFree ? __('t_ingame.alliance.select_free') : __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @endif
                </div>
                <div class="sprite allianceclass large warrior"></div>
                <div class="boxClassBoni">
                    <h2>{{ __('t_ingame.alliance.class_warriors') }}</h2>
                    <ul>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.warrior_bonus_1') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.warrior_bonus_2') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.warrior_bonus_3') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.warrior_bonus_4') }}</li>
                    </ul>
                </div>
            </div>

            {{-- Traders Class --}}
            @php $isTrader = ($currentClass === AllianceClass::TRADER); @endphp
            <div class="allianceclass box {{ $isTrader ? 'selectedClass' : '' }}" data-alliance-class-id="2" data-alliance-class-name="{{ __('t_ingame.alliance.class_traders') }}" data-alliance-class-price="400000">
                <div class="buttons">
                    @if ($isTrader)
                        <a class="build-it_disabled selected">
                            <span>{{ __('t_ingame.alliance.active_class') }}</span>
                        </a>
                    @elseif ($canManage && ($isFree || $userDm >= 400000))
                        <a class="build-it js_hideTipOnMobile select-alliance-class" href="javascript:void(0);" data-class-id="2" data-class-name="{{ __('t_ingame.alliance.class_traders') }}">
                            <span>{{ $isFree ? __('t_ingame.alliance.select_free') : __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @elseif ($canManage)
                        <a class="build-it_disabled tooltip js_hideTipOnMobile nodarkmatter" href="javascript:void(0);" data-tooltip-title="{{ __('t_ingame.alliance.no_dark_matter') }}">
                            <span>{{ __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @else
                        <a class="build-it_disabled tooltip js_hideTipOnMobile" href="javascript:void(0);" data-tooltip-title="{{ __('t_ingame.alliance.permissions_required_class') }}">
                            <span>{{ $isFree ? __('t_ingame.alliance.select_free') : __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @endif
                </div>
                <div class="sprite allianceclass large trader"></div>
                <div class="boxClassBoni">
                    <h2>{{ __('t_ingame.alliance.class_traders') }}</h2>
                    <ul>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.trader_bonus_1') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.trader_bonus_2') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.trader_bonus_3') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.trader_bonus_4') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.trader_bonus_5') }}</li>
                    </ul>
                </div>
            </div>

            {{-- Researchers Class --}}
            @php $isResearcher = ($currentClass === AllianceClass::RESEARCHER); @endphp
            <div class="allianceclass box {{ $isResearcher ? 'selectedClass' : '' }}" data-alliance-class-id="3" data-alliance-class-name="{{ __('t_ingame.alliance.class_researchers') }}" data-alliance-class-price="400000">
                <div class="buttons">
                    @if ($isResearcher)
                        <a class="build-it_disabled selected">
                            <span>{{ __('t_ingame.alliance.active_class') }}</span>
                        </a>
                    @elseif ($canManage && ($isFree || $userDm >= 400000))
                        <a class="build-it js_hideTipOnMobile select-alliance-class" href="javascript:void(0);" data-class-id="3" data-class-name="{{ __('t_ingame.alliance.class_researchers') }}">
                            <span>{{ $isFree ? __('t_ingame.alliance.select_free') : __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @elseif ($canManage)
                        <a class="build-it_disabled tooltip js_hideTipOnMobile nodarkmatter" href="javascript:void(0);" data-tooltip-title="{{ __('t_ingame.alliance.no_dark_matter') }}">
                            <span>{{ __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @else
                        <a class="build-it_disabled tooltip js_hideTipOnMobile" href="javascript:void(0);" data-tooltip-title="{{ __('t_ingame.alliance.permissions_required_class') }}">
                            <span>{{ $isFree ? __('t_ingame.alliance.select_free') : __('t_ingame.alliance.buy_for_dm', ['amount' => '400,000']) }}</span>
                        </a>
                    @endif
                </div>
                <div class="sprite allianceclass large explorer"></div>
                <div class="boxClassBoni">
                    <h2>{{ __('t_ingame.alliance.class_researchers') }}</h2>
                    <ul>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.researcher_bonus_1') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.researcher_bonus_2') }}</li>
                        <li class="allianceclass bonus">{{ __('t_ingame.alliance.researcher_bonus_3') }}</li>
                    </ul>
                </div>
            </div>
        </div>

        <br>
    </div>
</div>

<script type="text/javascript">
    $(document).ready(function() {
        var confirmSelectTemplate = @json(__('t_ingame.alliance.confirm_select_class', ['name' => '__CLASS_NAME__']));
        var classUpdatedMsg = @json(__('t_ingame.alliance.class_updated_msg'));
        var classUpdateErrorMsg = @json(__('t_ingame.alliance.class_update_error'));

        $('.select-alliance-class').off('click').on('click', function(e) {
            e.preventDefault();
            var classId = $(this).data('class-id');
            var className = $(this).data('class-name');
            if (!confirm(confirmSelectTemplate.replace('__CLASS_NAME__', className))) {
                return;
            }

            var csrfToken = (typeof token !== 'undefined' ? token : $('meta[name="csrf-token"]').attr('content'));

            $.ajax({
                url: @json(route('alliance.classes.select')),
                type: 'POST',
                data: {
                    _token: csrfToken,
                    allianceClassId: classId
                },
                success: function(response) {
                    if (response.newAjaxToken) {
                        token = response.newAjaxToken;
                        window.token = response.newAjaxToken;
                        $('meta[name="csrf-token"]').attr('content', response.newAjaxToken);
                    }
                    if (typeof fadeBox === 'function') {
                        fadeBox(response.message || classUpdatedMsg, false);
                    }
                    // Refresh the classes tab
                    if (typeof loadTab === 'function') {
                        loadTab('classselection');
                    } else {
                        location.reload();
                    }
                },
                error: function(xhr) {
                    var errorMsg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : classUpdateErrorMsg;
                    if (typeof fadeBox === 'function') {
                        fadeBox(errorMsg, true);
                    } else {
                        alert(errorMsg);
                    }
                }
            });
        });
    });
</script>
