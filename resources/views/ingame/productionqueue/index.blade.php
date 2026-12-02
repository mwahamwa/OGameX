@extends('ingame.layouts.main')

@section('content')
    @php
        $planetRows = array_values(array_filter($planetsData, static fn (array $row): bool => $row['planet']->getPlanetType()->value !== 3));
        $moonRows = array_values(array_filter($planetsData, static fn (array $row): bool => $row['planet']->getPlanetType()->value === 3));
    @endphp

    <div id="inhalt">
        <div id="productionqueuecomponent" class="maincontent">
            @if (session('status'))
                <div class="ogx-notice success">{{ session('status') }}</div>
            @endif

            <div class="spaceObjectSelection">
                <div class="spaceObjectTab planet" onclick="switchProductionTab('planet')">
                    {{ __('t_ingame.production_queue.planets') }}
                </div>
                <div class="spaceObjectTab moon inactive" onclick="switchProductionTab('moon')">
                    {{ __('t_ingame.production_queue.moons') }}
                </div>
                <div class="none"></div>
            </div>

            <div class="planetQueues research" data-target-url="{{ route('research.index') }}" onclick="pqChangeTarget(this)">
                <div class="researchTitle">{{ __('t_ingame.layout.menu_research') }}</div>
                @if ($researchActive)
                    <div class="researchQueueInfos">
                        <div class="researchIcon">
                            <span class="productionName">{{ $researchActive->object->title }}</span>
                            <span class="productionLevel">({{ __('t_ingame.production_queue.level') }} {{ $researchActive->level_target }})</span>
                        </div>
                    </div>
                    <div class="productionTimer">
                        <time class="countdown" data-arrival="{{ $researchActive->time_end }}">
                            {{ gmdate('H:i:s', max(0, $researchActive->time_end - time())) }}
                        </time>
                        @if (!empty($researchQueued))
                            <span class="productionLevel">(+{{ count($researchQueued) }})</span>
                        @endif
                    </div>
                @else
                    <div class="noEntry">{{ __('t_ingame.buildqueue.no_research_idle') }}</div>
                @endif

                <div class="linkDetails">
                    <div class="link" aria-label="{{ __('t_ingame.layout.menu_research') }}">{{ __('t_ingame.layout.menu_research') }}</div>
                </div>
            </div>

            <div class="planetProduction">
                @foreach ($planetRows as $data)
                    @php
                        $p = $data['planet'];
                        $pId = $p->getPlanetId();
                        $bActive = $data['building_active'];
                        $bQueued = $data['building_queued'] ?? [];
                        $sActive = $data['shipyard_active'];
                        $sQueued = $data['shipyard_queued'] ?? [];
                    @endphp
                    <div class="planetQueues">
                        <div class="planetTitle">
                            <div class="planetIcon">
                                <img src="{{ asset('img/planets/medium/' . $p->getPlanetBiomeType() . '_' . $p->getPlanetImageType() . '.png') }}" alt="{{ $p->getPlanetName() }}">
                            </div>
                            <div class="planetName">{{ $p->getPlanetName() }}</div>
                            <div class="planetCoods">[{{ $p->getPlanetCoordinates()->asString() }}]</div>
                        </div>

                        <div class="queueInfos">
                            <div class="queues">
                                {{-- 1. Buildings --}}
                                <div class="singleQueueWithTitle {{ $bActive ? '' : 'noOrder' }}">
                                    <div class="boxTitle"><span>{{ __('t_ingame.production_queue.buildings') }}</span></div>
                                    <div class="singleQueue" data-target-url="{{ route('resources.index', ['cp' => $pId]) }}" onclick="pqChangeTarget(this)">
                                        @if ($bActive)
                                            <div class="production">
                                                <div class="singleQueueTexts">
                                                    <div class="productionDetails">
                                                        <div>{{ $bActive->object->title }} <span class="productionLevel">({{ __('t_ingame.production_queue.level') }} {{ $bActive->level_target }})</span></div>
                                                        <time class="countdown" data-arrival="{{ $bActive->time_end }}">{{ gmdate('H:i:s', max(0, $bActive->time_end - time())) }}</time>
                                                        @if (!empty($bQueued))
                                                            <div class="productionLevel">+{{ count($bQueued) }} {{ __('t_ingame.production_queue.queued') }}</div>
                                                        @endif
                                                    </div>
                                                    <div class="linkDetails">
                                                        <div class="link" aria-label="{{ __('t_ingame.layout.menu_resources') }} {{ $p->getPlanetName() }}">{{ __('t_ingame.layout.menu_resources') }}</div>
                                                    </div>
                                                </div>
                                            </div>
                                        @else
                                            <div class="noEntry">{{ __('t_ingame.production_queue.no_orders') }}</div>
                                            <div class="linkDetails">
                                                <div class="link" aria-label="{{ __('t_ingame.layout.menu_resources') }} {{ $p->getPlanetName() }}">{{ __('t_ingame.layout.menu_resources') }}</div>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                {{-- 2. Lifeform Buildings --}}
                                <div class="singleQueueWithTitle noOrder">
                                    <div class="boxTitle"><span>{{ __('t_lifeforms.buildings_title') }}</span></div>
                                    <div class="singleQueue" data-target-url="{{ route('lifeforms.buildings', ['cp' => $pId]) }}" onclick="pqChangeTarget(this)">
                                        <div class="noEntry">{{ __('t_ingame.production_queue.no_orders') }}</div>
                                        <div class="linkDetails">
                                            <div class="link" aria-label="{{ __('t_lifeforms.buildings_title') }} {{ $p->getPlanetName() }}">{{ __('t_lifeforms.buildings_title') }}</div>
                                        </div>
                                    </div>
                                </div>

                                {{-- 3. Lifeform Development --}}
                                <div class="singleQueueWithTitle noOrder">
                                    <div class="boxTitle"><span>{{ __('t_ingame.layout.lifeform_evolution') }}</span></div>
                                    <div class="singleQueue" data-target-url="{{ route('lifeforms.research', ['cp' => $pId]) }}" onclick="pqChangeTarget(this)">
                                        <div class="noEntry">{{ __('t_ingame.production_queue.no_orders') }}</div>
                                        <div class="linkDetails">
                                            <div class="link" aria-label="{{ __('t_ingame.layout.lifeform_evolution') }} {{ $p->getPlanetName() }}">{{ __('t_ingame.layout.lifeform_evolution') }}</div>
                                        </div>
                                    </div>
                                </div>

                                {{-- 4. Shipyard --}}
                                <div class="singleQueueWithTitle {{ $sActive ? '' : 'noOrder' }}">
                                    <div class="boxTitle"><span>{{ __('t_ingame.production_queue.shipyard_defense') }}</span></div>
                                    <div class="singleQueue" data-target-url="{{ route('shipyard.index', ['cp' => $pId]) }}" onclick="pqChangeTarget(this)">
                                        @if ($sActive)
                                            <div class="production">
                                                <div class="singleQueueTexts">
                                                    <div class="productionDetails">
                                                        <div>{{ $sActive->object->title }} <span class="productionLevel">x{{ $sActive->object_amount - $sActive->object_amount_progress }}</span></div>
                                                        <time class="countdown" data-arrival="{{ $sActive->time_end }}">{{ gmdate('H:i:s', max(0, $sActive->time_end - time())) }}</time>
                                                        @if (!empty($sQueued))
                                                            <div class="productionLevel">+{{ count($sQueued) }} {{ __('t_ingame.production_queue.queued') }}</div>
                                                        @endif
                                                    </div>
                                                    <div class="linkDetails">
                                                        <div class="link" aria-label="{{ __('t_ingame.layout.menu_shipyard') }} {{ $p->getPlanetName() }}">{{ __('t_ingame.layout.menu_shipyard') }}</div>
                                                    </div>
                                                </div>
                                            </div>
                                        @else
                                            <div class="noEntry">{{ __('t_ingame.production_queue.no_orders') }}</div>
                                            <div class="linkDetails">
                                                <div class="link" aria-label="{{ __('t_ingame.layout.menu_shipyard') }} {{ $p->getPlanetName() }}">{{ __('t_ingame.layout.menu_shipyard') }}</div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="moonProduction">
                @if (empty($moonRows))
                    <div class="planetQueues">
                        <div class="noEntry" style="padding: 16px; text-align: center; color: #848484;">{{ __('t_ingame.production_queue.no_orders') }}</div>
                    </div>
                @else
                    @foreach ($moonRows as $data)
                        @php
                            $p = $data['planet'];
                            $pId = $p->getPlanetId();
                            $bActive = $data['building_active'];
                            $bQueued = $data['building_queued'] ?? [];
                            $sActive = $data['shipyard_active'];
                            $sQueued = $data['shipyard_queued'] ?? [];
                        @endphp
                        <div class="planetQueues">
                            <div class="planetTitle">
                                <div class="planetIcon">
                                    <img src="/img/moons/small/{{ $p->getPlanetImageType() }}.gif" alt="{{ $p->getPlanetName() }}">
                                </div>
                                <div class="planetName">{{ $p->getPlanetName() }}</div>
                                <div class="planetCoods">[{{ $p->getPlanetCoordinates()->asString() }}]</div>
                            </div>

                            <div class="queueInfos moon">
                                <div class="queues">
                                    <div class="singleQueueWithTitle {{ $bActive ? '' : 'noOrder' }}">
                                        <div class="boxTitle"><span>{{ __('t_ingame.production_queue.buildings') }}</span></div>
                                        <div class="singleQueue" data-target-url="{{ route('facilities.index', ['cp' => $pId]) }}" onclick="pqChangeTarget(this)">
                                            @if ($bActive)
                                                <div class="production">
                                                    <div class="singleQueueTexts">
                                                        <div class="productionDetails">
                                                            <div>{{ $bActive->object->title }} <span class="productionLevel">({{ __('t_ingame.production_queue.level') }} {{ $bActive->level_target }})</span></div>
                                                            <time class="countdown" data-arrival="{{ $bActive->time_end }}">{{ gmdate('H:i:s', max(0, $bActive->time_end - time())) }}</time>
                                                            @if (!empty($bQueued))
                                                                <div class="productionLevel">+{{ count($bQueued) }} {{ __('t_ingame.production_queue.queued') }}</div>
                                                            @endif
                                                        </div>
                                                        <div class="linkDetails">
                                                            <div class="link">{{ __('t_ingame.layout.menu_facilities') }}</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            @else
                                                <div class="noEntry">{{ __('t_ingame.production_queue.no_orders') }}</div>
                                                <div class="linkDetails">
                                                    <div class="link">{{ __('t_ingame.layout.menu_facilities') }}</div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="singleQueueWithTitle {{ $sActive ? '' : 'noOrder' }}">
                                        <div class="boxTitle"><span>{{ __('t_ingame.production_queue.shipyard_defense') }}</span></div>
                                        <div class="singleQueue" data-target-url="{{ route('shipyard.index', ['cp' => $pId]) }}" onclick="pqChangeTarget(this)">
                                            @if ($sActive)
                                                <div class="production">
                                                    <div class="singleQueueTexts">
                                                        <div class="productionDetails">
                                                            <div>{{ $sActive->object->title }} <span class="productionLevel">x{{ $sActive->object_amount - $sActive->object_amount_progress }}</span></div>
                                                            <time class="countdown" data-arrival="{{ $sActive->time_end }}">{{ gmdate('H:i:s', max(0, $sActive->time_end - time())) }}</time>
                                                            @if (!empty($sQueued))
                                                                <div class="productionLevel">+{{ count($sQueued) }} {{ __('t_ingame.production_queue.queued') }}</div>
                                                            @endif
                                                        </div>
                                                        <div class="linkDetails">
                                                            <div class="link">{{ __('t_ingame.layout.menu_shipyard') }}</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            @else
                                                <div class="noEntry">{{ __('t_ingame.production_queue.no_orders') }}</div>
                                                <div class="linkDetails">
                                                    <div class="link">{{ __('t_ingame.layout.menu_shipyard') }}</div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>

    <script type="text/javascript">
        function switchProductionTab(type) {
            var isMoon = (type === 'moon');
            document.querySelector('.spaceObjectTab.planet').classList.toggle('inactive', isMoon);
            document.querySelector('.spaceObjectTab.moon').classList.toggle('inactive', !isMoon);
            document.querySelector('.planetProduction').style.display = isMoon ? 'none' : 'block';
            document.querySelector('.moonProduction').style.display = isMoon ? 'block' : 'none';
        }

        function pqChangeTarget(el) {
            var targetUrl = el && el.getAttribute ? el.getAttribute('data-target-url') : '';
            if (targetUrl) {
                window.location.href = targetUrl;
            }
        }

        (function () {
            function updateTimers() {
                var now = Math.floor(Date.now() / 1000);
                document.querySelectorAll('#productionqueuecomponent .countdown').forEach(function (el) {
                    var arrival = parseInt(el.getAttribute('data-arrival'), 10);
                    if (isNaN(arrival)) {
                        return;
                    }
                    var diff = Math.max(0, arrival - now);
                    var h = Math.floor(diff / 3600);
                    var m = Math.floor((diff % 3600) / 60);
                    var s = diff % 60;
                    el.textContent = (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
                });
            }
            setInterval(updateTimers, 1000);
        })();
    </script>
@endsection
