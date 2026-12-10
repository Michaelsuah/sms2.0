{{-- Section links of the school-record screens (presentation only; each page authorizes itself, and only links the person may open are shown). --}}
@php
    $authority = app(\App\Modules\Classes\Support\SchoolRecordsAuthority::class);
    $me = auth('school')->user();
    $links = array_filter([
        'staff' => ['Staff', 'school.staff.index', 'user-round', 'staff.view'],
        'classes' => ['Classes', 'school.classes.index', 'school', 'classes.manage'],
        'subjects' => ['Subjects', 'school.subjects.index', 'book-open', 'subjects.manage'],
        'class-subjects' => ['Teachers by class', 'school.class_subjects.index', 'users', 'class_subjects.assign'],
        'sponsors' => ['Class Sponsors', 'school.sponsors.index', 'shield-check', 'sponsors.assign'],
        'enrollment' => ['Enrolment', 'school.enrollment.index', 'clipboard-list', 'enrollment.manage'],
        'timetable' => ['Timetable', 'school.timetable.index', 'calendar', 'timetable.view'],
    ], fn ($l) => $authority->allows($me, $l[3]));
@endphp
@if (count($links) > 1)
<nav aria-label="Classes and staff" class="mb-4 flex flex-wrap gap-2 text-sm">
    @foreach ($links as $key => [$label, $route, $icon])
        <a href="{{ route($route) }}" wire:navigate @if ($current === $key) aria-current="page" @endif
           @class(['inline-flex min-h-11 items-center gap-1 rounded-control border px-3', 'border-brand-700 bg-brand-50 font-semibold text-brand-800' => $current === $key, 'border-line bg-surface' => $current !== $key])>
            <x-alt.icon :name="$icon" size="1rem" /> {{ $label }}
        </a>
    @endforeach
</nav>
@endif
