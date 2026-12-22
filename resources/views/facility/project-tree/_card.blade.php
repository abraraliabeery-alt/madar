{{-- The project's tree on its page: expandable, with totals and "add <level>" buttons limited to the allowed levels --}}
@php
    $tree = \App\Support\ProjectTree::build($project);
    $root = $project;
    $childLevels = [];
    $byLevel = [];
    foreach ($tree['nodes'] as $n) {
        $lv = \App\Support\NodeLevels::effectiveLevel($n);
        $byLevel[$lv?->id ?? 0] ??= $lv ? $lv->allowedChildren() : collect();
        $childLevels[$n->id] = $byLevel[$lv?->id ?? 0];
    }
    $fmtArea = fn ($a) => $a > 0 ? number_format($a, $a == floor($a) ? 0 : 2) . ' ' . __('م²') : '';
@endphp
<style>
    .pt-tree { list-style: none; margin: 0; padding: 0; }
    .pt-tree .pt-tree { padding-inline-start: 1.5rem; border-inline-start: 2px solid rgba(0,0,0,.06); margin-inline-start: .6rem; }
    .pt-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .4rem .5rem; border-radius: .5rem; }
    .pt-row:hover { background: rgba(0,0,0,.03); }
    .pt-tree summary { list-style: none; cursor: pointer; }
    .pt-tree summary::-webkit-details-marker { display: none; }
    .pt-caret { width: 1rem; display: inline-block; text-align: center; }
    .pt-chip { font-size: .72rem; padding: .1rem .45rem; border-radius: 999px; background: rgba(0,0,0,.05); white-space: nowrap; }
    .pt-actions { margin-inline-start: auto; display: flex; flex-wrap: wrap; gap: .25rem; }
    .pt-card input[type=checkbox][name="parent_ids[]"] { display: none; }
</style>
<div class="bg-white rounded-lg shadow-sm p-6 mb-6 pt-card">
    <div class="flex items-center justify-between mb-3">
        <h2 class="text-sm font-semibold text-gray-700"><i class="fas fa-sitemap ml-1"></i>{{ __('مكونات المشروع') }}</h2>
        @if(\App\Support\FacilityAccess::canOpen('facility.project-tree.show'))
            <a href="{{ route('facility.project-tree.show', $project) }}" class="text-xs tone-text"><i class="fas fa-layer-group ml-1"></i>{{ __('إدارة الشجرة والإضافة الجماعية') }}</a>
        @endif
    </div>
    <ul class="pt-tree">
        @include('facility.project-tree._node', ['node' => $project, 'depth' => 0])
    </ul>
</div>
