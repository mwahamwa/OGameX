@extends('ingame.layouts.main')

@section('content')

    <div id="characterclassselectioncomponent" class="maincontent">
        <div id="characterclassselection">
            <div id="inhalt">
                <div class="header small" id="planet">
                    <h2>{{ __('t_ingame.characterclass.title') }}</h2>
                </div>
                <div class="c-left shortCorner"></div>
                <div class="c-right shortCorner"></div>
                <div class="boxWrapper">
                    <div class="header">
                    </div>
                    <div class="content">
                        <h2>{{ __('t_ingame.characterclass.choose_title') }}</h2>
                        <p>{{ __('t_ingame.characterclass.choose_desc') }}</p>
                        <div class="characterclass boxes">
                            @foreach($classes as $class)
                                <div class="characterclass box {{ $currentClass && $currentClass->value === $class->value ? 'selected' : '' }}"
                                     data-character-class-id="{{ $class->value }}"
                                     data-character-class-name="{{ $class->getName() }}"
                                     data-character-class-price="{{ $changeCost }}">
                                    <div class="buttons">
                                        @if($currentClass && $currentClass->value === $class->value)
                                            <a class="deactivate-it deactivate" href="javascript:void(0);" onclick="deselectCharacterClass()">
                                                <span>{{ __('t_ingame.characterclass.btn_deactivate') }}</span>
                                            </a>
                                        @else
                                            @if($isFreeSelection)
                                                <a class="build-it" href="javascript:void(0);" onclick="selectCharacterClass({{ $class->value }}, '{{ $class->getName() }}', {{ $changeCost }})">
                                                    <span>{{ __('t_ingame.characterclass.btn_select_free') }}</span>
                                                </a>
                                            @elseif($darkMatter >= $changeCost)
                                                <a class="build-it" href="javascript:void(0);" onclick="selectCharacterClass({{ $class->value }}, '{{ $class->getName() }}', {{ $changeCost }})">
                                                    <span>{{ __('t_ingame.characterclass.btn_buy_for') }}<br>{{ number_format($changeCost, 0, ',', '.') }} DM</span>
                                                </a>
                                            @else
                                                <a class="build-it_disabled nodarkmatter" href="/premium">
                                                    <span>{{ __('t_ingame.characterclass.btn_buy_for') }}<br>{{ number_format($changeCost, 0, ',', '.') }} DM</span>
                                                </a>
                                            @endif
                                        @endif
                                    </div>
                                    <div class="sprite characterclass large {{ $class->getMachineName() }}"></div>
                                    <div class="boxClassBoni">
                                        <h2>{{ $class->getName() }}</h2>
                                        <ul>
                                            @foreach($class->getBonuses() as $bonus)
                                                <li class="characterclass bonus">{{ $bonus }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    <div class="shipinfo">
                                        <span>{{ $class->getClassShipName() }}</span>
                                        <div class="shipdescription">{{ $class->getShipDescription() }}</div>
                                        <div class="sprite ship small ship{{ $class->getClassShipId() }}"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <br>
                    </div>
                    <div class="footer"></div>
                </div>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        function selectCharacterClass(classId, className, price) {
            let message = '';
            @if($isFreeSelection)
                message = {!! json_encode(__('t_ingame.characterclass.confirm_select_free')) !!}.replace(':name', className);
            @else
                message = {!! json_encode(__('t_ingame.characterclass.confirm_select_paid')) !!}.replace(':name', className).replace(':price', price.toLocaleString());
            @endif

            errorBoxDecision(
                {!! json_encode(__('t_ingame.characterclass.modal_select_title')) !!},
                message,
                {!! json_encode(__('t_ingame.characterclass.modal_confirm')) !!},
                {!! json_encode(__('t_ingame.characterclass.modal_cancel')) !!},
                function() {
                    fetch('{{ route('characterclass.select') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            characterClassId: classId
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            fadeBox({!! json_encode(__('t_ingame.characterclass.success_selected')) !!}, false);
                            setTimeout(function() {
                                location.reload();
                            }, 1000);
                        } else if (data.lackingDM) {
                            errorBoxDecision(
                                {!! json_encode(__('t_ingame.characterclass.modal_dm_title')) !!},
                                {!! json_encode(__('t_ingame.characterclass.modal_dm_desc')) !!},
                                {!! json_encode(__('t_ingame.characterclass.modal_dm_buy')) !!},
                                {!! json_encode(__('t_ingame.characterclass.modal_cancel')) !!},
                                function() {
                                    window.location.href = '/premium';
                                }
                            );
                        } else {
                            fadeBox(data.message, true);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        fadeBox({!! json_encode(__('t_ingame.characterclass.error_occurred')) !!}, true);
                    });
                }
            );
        }

        function deselectCharacterClass() {
            errorBoxDecision(
                {!! json_encode(__('t_ingame.characterclass.modal_deactivate_title')) !!},
                {!! json_encode(__('t_ingame.characterclass.confirm_deactivate', ['price' => number_format($changeCost, 0, ',', '.')])) !!},
                {!! json_encode(__('t_ingame.characterclass.btn_deactivate')) !!},
                {!! json_encode(__('t_ingame.characterclass.modal_cancel')) !!},
                function() {
                    fetch('{{ route('characterclass.deselect') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        }
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            fadeBox({!! json_encode(__('t_ingame.characterclass.success_deactivated')) !!}, false);
                            setTimeout(function() {
                                location.reload();
                            }, 1000);
                        } else {
                            fadeBox(data.message, true);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        fadeBox({!! json_encode(__('t_ingame.characterclass.error_occurred')) !!}, true);
                    });
                }
            );
        }
    </script>

@endsection
