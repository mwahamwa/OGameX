@php
    use Illuminate\Support\Facades\Vite;
    use OGame\GameObjects\Models\Abstracts\GameObject;
    use OGame\GameObjects\Models\Techtree\TechtreeRequirement;
    /** @var GameObject $object */
    /** @var array<TechtreeRequirement> $techtree */
    /** @var array<TechtreeRequirement> $techtree_unique */
    /** @var array<int, array<int, TechtreeRequirement>> $techtree_by_depth */
    $techtreeJsUrl = rescue(fn () => Vite::asset('resources/js/techtree.js'), '/resources/js/techtree.js', false);
@endphp

<div id="technologytree" data-title="{{ __('t_ingame.techtree.page_title') }} - {{ $object->title }}">
    @include('ingame.techtree.partials.nav', ['currentAction' => 'technologytree', 'objectId' => $object->id])
    <div class="content technologytree">
        @if ($object->hasRequirements())
        <div class="graph columns_{{ $amount_of_columns }}" data-id="67d6cebc93399">
            @foreach ($techtree_by_depth as $depth => $depth_items)
                <div class="techWrapper depth{{ $depth }} clearfix">
                    @for ($column = 0; $column < $amount_of_columns; $column++)
                        @if (isset($depth_items[$column]))
                            @include('ingame.techtree.partials.techtree_node', ['object' => $depth_items[$column]->gameObject, 'required_level' => $depth_items[$column]->levelRequired, 'current_level' => $depth_items[$column]->levelCurrent])
                        @else
                            <div class="techtreeNode empty">&nbsp;</div>
                        @endif
                    @endfor
                </div>
            @endforeach
        </div>
        @else
            <p class="hint">
                {{ __('t_ingame.techtree.no_requirements') }}
            </p>
        @endif
    </div>
    <script>
        var endpoints = [
            {{-- Create list of all requirements with level required --}}
            @foreach ($techtree_unique as $requirement)
                "t{{ $requirement->gameObject->id }}l{{ $requirement->levelRequired }}",
            @endforeach
        ];
        var connections = [
            @foreach ($techtree as $requirement)
                @php
                    $sourceNodeLevel = $requirement->nodeLevel ?? $requirement->levelRequired;
                    $targetNodeLevel = $requirement->parent !== null ? ($requirement->parent->nodeLevel ?? $requirement->parent->levelRequired) : 0;
                @endphp
                @if ($requirement->parent !== null && $requirement->levelCurrent >= $requirement->levelRequired)
                    {"source":"t{{ $requirement->gameObject->id }}l{{ $sourceNodeLevel }}","target":"t{{ $requirement->parent->gameObject->id }}l{{ $targetNodeLevel }}","label":"{{ $requirement->levelRequired }}","paintStyle":"hasRequirements"},
                @elseif ($requirement->parent !== null)
                    {"source":"t{{ $requirement->gameObject->id }}l{{ $sourceNodeLevel }}","target":"t{{ $requirement->parent->gameObject->id }}l{{ $targetNodeLevel }}","label":"{{ $requirement->levelCurrent }}/{{ $requirement->levelRequired }}","paintStyle":"hasNotRequirements"},
                @endif
            @endforeach
        ];
        (function($){
          var runTechtree = function() {
            initTechtree("67d6cebc93399");
          };
          if (typeof window.jsPlumb !== "undefined") {
            runTechtree();
          } else {
            $.ajax({
              url: @json($techtreeJsUrl),
              dataType: "script",
              cache: true
            }).done(runTechtree);
          }
        })(jQuery);
    </script>
</div>

<script type="text/javascript">
    $(
        function(){
            initOverlayName();
        }
    );
</script>
