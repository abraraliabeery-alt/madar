@php
    $kids = $tree['children'][$node->id] ?? collect();
    $t = $tree['totals'][$node->id];
    $allowed = $childLevels[$node->id] ?? collect();
    $isRoot = $node->id === $root->id;
    // Deep branches of big trees load when opened (see show.blade.php); the branch of a linked node renders open.
    $lazyFrom ??= 2;
    $focusPath ??= [];
    $onFocus = isset($focusPath[$node->id]);
    $renderKids = $depth < $lazyFrom || $onFocus;
@endphp
<li id="node-{{ $node->id }}">
    <details @if($depth < 2 || ($onFocus && $node->id !== array_key_first($focusPath))) open @endif>
        <summary>
            <div class="pt-row">
                <span class="pt-caret">@if($kids->isNotEmpty())<i class="fas fa-angle-left text-xs"></i>@endif</span>
                <input type="checkbox" name="parent_ids[]" value="{{ $node->id }}" onclick="event.stopPropagation()" title="{{ __('علمه للإضافة الجماعية') }}">
                <i class="{{ $node->level?->icon ?: 'fas fa-cube' }} tone-text"></i>
                <span class="font-semibold">{{ $node->title ?: ('#' . $node->id) }}</span>
                @if($node->level)<span class="pt-chip">{{ $node->level->getTranslatedName() }}</span>@endif
                @if($t['sellable'] && !$node->level?->is_sellable)<span class="pt-chip">{{ __('وحدات') }}: {{ $t['sellable'] }} · {{ __('متاحة') }}: {{ $t['available'] }} · {{ __('مباعة') }}: {{ $t['sold'] }}</span>@endif
                @if($node->level?->is_sellable && $t['sellable'])
                    @if($t['sold'])<span class="pt-chip" style="background:#fee2e2">{{ __('مباعة') }}</span>@elseif($t['reserved'])<span class="pt-chip" style="background:#fef9c3">{{ __('محجوزة') }}</span>@else<span class="pt-chip" style="background:#dcfce7">{{ __('متاحة') }}</span>@endif
                @endif
                @if($t['area'] > 0)<span class="pt-chip">{{ $fmtArea($t['area']) }}</span>@endif
                @if($kids->isNotEmpty())<span class="pt-chip">{{ __('الفروع') }}: {{ $kids->count() }}</span>@endif
                <span class="pt-actions" onclick="event.stopPropagation()">
                    @foreach($allowed as $l)
                        <a href="{{ route('facility.project-tree.create', [$root, 'parent_id' => $node->id, 'level_id' => $l->id]) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-plus me-1"></i>{{ $l->getTranslatedName() }}</a>
                    @endforeach
                    <a href="{{ route('facility.project-tree.edit', [$root, $node->id]) }}" class="btn btn-outline-secondary btn-sm" title="{{ __('تعديل') }}"><i class="fas fa-pen"></i></a>
                    @if(!$isRoot && $kids->isEmpty())
                        <button type="submit" name="_method" value="DELETE" formaction="{{ route('facility.project-tree.destroy', [$root, $node->id]) }}" formnovalidate onclick="return confirm({{ \Illuminate\Support\Js::from(__('حذف :name؟', ['name' => $node->title])) }})" class="btn btn-outline-secondary btn-sm" title="{{ __('حذف') }}"><i class="fas fa-trash"></i></button>
                    @endif
                </span>
            </div>
        </summary>
        @if($kids->isNotEmpty() && $renderKids)
            <ul class="pt-tree">
                @foreach($kids->sortBy(fn ($k) => $k->title, SORT_NATURAL) as $child)
                    @include('facility.project-tree._node', ['node' => $child, 'depth' => $depth + 1])
                @endforeach
            </ul>
        @elseif($kids->isNotEmpty())
            <ul class="pt-tree" data-lazy="{{ route('facility.project-tree.show', [$root, 'fragment' => $node->id]) }}"></ul>
        @endif
    </details>
</li>
