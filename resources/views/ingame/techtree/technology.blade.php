<div id="technologytree" data-title="{{ __('t_ingame.techtree.page_title') }}">
    @include('ingame.techtree.partials.nav', [
        'currentAction' => 'technologies',
        'objectId' => $object->id,
    ])

    <div class="content technologies">
        @foreach ($technology_categories as $category_title => $technologies)
            @php
                $categorySlug = \Illuminate\Support\Str::slug($category_title);
            @endphp
            <h1 data-category="{{ $categorySlug }}"
                class="technology-category"
                role="button"
                tabindex="0"
                aria-expanded="false">
                {{ __($category_title) }}
            </h1>

            <ul data-category="{{ $categorySlug }}">
                @foreach ($technologies as $technology)
                    @php
                        $technology_object = $technology['object'];
                        $isLifeform = in_array($technology_object->type, [
                            \OGame\GameObjects\Models\Enums\GameObjectType::LifeformBuilding,
                            \OGame\GameObjects\Models\Enums\GameObjectType::LifeformTech,
                        ]);
                    @endphp

                    <li class="{{ $technology_object->class_name }}" data-object="{{ $technology_object->machine_name }}">
                        <a
                            href="{{ route('techtree.ajax', [
                                'tab' => 2,
                                'object_id' => $technology_object->id,
                            ]) }}"
                            class="technology {{ $isLifeform ? 'lifeformsprite_before' : 'sprite_before' }} sprite_tiny {{ $technology_object->class_name }} overlay tooltipHTML"
                            data-overlay-same="true"
                            title="{{ $technology_object->title }}|{{ $technology_object->description }}"
                        >
                            {{ $technology_object->title }}
                        </a>

                        @if (!empty($technology['requirements']))
                            <a
                                href="{{ route('techtree.ajax', [
                                    'tab' => 1,
                                    'object_id' => $technology_object->id,
                                ]) }}"
                                class="prerequisites overlay"
                                data-overlay-same="true"
                            >
                                <ul>
                                    @foreach ($technology['requirements'] as $requirement)
                                        <li
                                            class="{{ $requirement['fulfilled'] ? 'fulfilled' : 'unfulfilled' }}"
                                            data-requirement="{{ $requirement['object']->machine_name }}"
                                            data-current-level="{{ $requirement['current_level'] }}"
                                            data-required-level="{{ $requirement['required_level'] }}"
                                            data-requirement-met="{{ $requirement['fulfilled'] ? 'true' : 'false' }}"
                                        >
                                            {{ $requirement['object']->title }}
                                            ({{ __('t_ingame.techtree.level') }}
                                            @if ($requirement['fulfilled'])
                                                {{ $requirement['required_level'] }})
                                            @else
                                                {{ $requirement['current_level'] }}/{{ $requirement['required_level'] }})
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endforeach
    </div>
</div>

<script type="text/javascript">
    $(function () {
        initOverlayName();

        const $technologyContent = $('#technologytree .content.technologies');
        const $categoryHeadings = $technologyContent.children('h1[data-category]');

        $categoryHeadings
            .off('.technologyCategories')
            .on('click.technologyCategories keydown.technologyCategories', function (event) {
                if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') {
                    return;
                }
                event.preventDefault();
                const $heading = $(this);
                const $list = $technologyContent.children('ul[data-category="' + $heading.data('category') + '"]');
                $list.stop(true, true).slideToggle(200, function () {
                    $heading.attr('aria-expanded', $list.is(':visible') ? 'true' : 'false');
                });
            });
    });
</script>
