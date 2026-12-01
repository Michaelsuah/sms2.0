{{-- Signed-in identity pages (sessions). Prompt 09: the AfroLandTech signed-in layout with the domain menu. --}}
@props(['title' => 'AfroLandTech SMS'])
<x-alt.layout.app :title="$title">{{ $slot }}</x-alt.layout.app>
