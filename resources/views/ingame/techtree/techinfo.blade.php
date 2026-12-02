@php
    $isLifeform = in_array($object->type, [
        \OGame\GameObjects\Models\Enums\GameObjectType::LifeformBuilding,
        \OGame\GameObjects\Models\Enums\GameObjectType::LifeformTech,
    ]);
    $spritePrefix = $isLifeform ? 'lifeformsprite_before' : 'sprite_before';
@endphp

<div id="technologytree" data-title="{{ __('t_ingame.techtree.page_title') }} - {{ $object->title }}">
    @include('ingame.techtree.partials.nav', ['currentAction' => 'technologyinformation', 'objectId' => $object->id])

    <div class="content technologyinformation {{ $spritePrefix }} sprite_large {{ $object->class_name }}">
        <div class="information">
            <p>{!! nl2br($object->description_long ?: $object->description) !!}</p>
            @if (!empty($has_level_table))
                <div class="techinfo-pagination" style="display: flex; justify-content: space-between; align-items: center; margin: 12px 0 8px 0; padding: 6px 14px; background: rgba(0, 0, 0, 0.45); border: 1px solid #233445; border-radius: 4px;">
                    @if ($start_level > 1)
                        <a class="overlay" data-overlay-same="true" href="{{ route('techtree.ajax', ['tab' => 2, 'object_id' => $object->id, 'start_level' => max(1, $start_level - $range)]) }}" style="color: #6cf; text-decoration: none; font-weight: bold; font-size: 11px;">&laquo; {{ __('t_ingame.techtree.previous_levels') }}</a>
                    @else
                        <span style="color: #556; font-weight: bold; font-size: 11px;">&laquo; {{ __('t_ingame.techtree.previous_levels') }}</span>
                    @endif
                    <span style="color: #ffc; font-weight: bold; font-size: 11px; letter-spacing: 0.5px;">{{ __('t_ingame.techtree.levels') }} {{ $start_level }} - {{ $start_level + $range - 1 }} <span style="color: #8bb; font-weight: normal;">({{ __('t_ingame.techtree.current') }}: {{ $current_level }})</span></span>
                    <a class="overlay" data-overlay-same="true" href="{{ route('techtree.ajax', ['tab' => 2, 'object_id' => $object->id, 'start_level' => $start_level + $range]) }}" style="color: #6cf; text-decoration: none; font-weight: bold; font-size: 11px;">{{ __('t_ingame.techtree.next_levels') }} &raquo;</a>
                </div>
            @endif
            {!! $production_table !!}
            {!! $storage_table !!}
            {!! $rapidfire_table !!}
            {!! $properties_table !!}
            {!! $plasma_table !!}
            {!! $astrophysics_table !!}
            {!! $space_dock_table ?? '' !!}
            {!! $missile_silo_table ?? '' !!}
            {!! $ship_architect_table !!}
            {!! $ias_table ?? '' !!}
        </div>
    </div>
    <script>
    </script>
</div>

<script type="text/javascript">
    $(
        function(){
            initOverlayName();
        }
    );
</script>
