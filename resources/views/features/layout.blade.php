{{-- Layout of the feature-management screens (Prompt 08), restyled in Prompt 09: the AfroLandTech signed-in layout.
     The section links (catalog, schools, bulk, history, plans; "Our modules" for schools) are entries of the domain
     menu in the sidebar, filtered by permission and feature state. --}}
<x-alt.layout.app :title="$title ?? 'Features'">{{ $slot }}</x-alt.layout.app>
