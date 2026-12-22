{{-- The children of one tree node, loaded when the node is opened (see show.blade.php). Their own children load the same way. --}}
@php
    $fmtArea = fn ($a) => $a > 0 ? number_format($a, $a == floor($a) ? 0 : 2) . ' ' . __('م²') : '';
@endphp
@foreach(($tree['children'][$node->id] ?? collect())->sortBy(fn ($k) => $k->title, SORT_NATURAL) as $child)
    @include('facility.project-tree._node', ['node' => $child, 'depth' => 2, 'lazyFrom' => 3])
@endforeach
