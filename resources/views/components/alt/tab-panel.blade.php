@props(['index', 'tabsId' => 'tabs'])
<div role="tabpanel" id="{{ $tabsId }}-panel-{{ $index }}" aria-labelledby="{{ $tabsId }}-tab-{{ $index }}" tabindex="0"
     x-show="selected === {{ (int) $index }}" @if ((int) $index !== 0) x-cloak @endif {{ $attributes }}>{{ $slot }}</div>
