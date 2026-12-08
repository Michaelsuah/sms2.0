{{-- Editable tree of the builder (step 3). $path is the index path ("0.1"); model keys are tree.0.children.1.… --}}
<ul @class(['flex flex-col gap-2', 'ml-3 border-l-2 border-line pl-3 sm:ml-6 sm:pl-4' => $depth > 0]) data-depth="{{ $depth + 1 }}">
    @foreach ($nodes as $i => $node)
        @php
            $p = $path === '' ? (string) $i : $path.'.'.$i;
            $m = 'tree.'.implode('.children.', explode('.', $p));
            $isLast = $depth === count($levels) - 1;
        @endphp
        <li wire:key="node-{{ $p }}" class="rounded-control border border-line bg-surface p-2" data-node="{{ $node['label'] }}">
            <div class="grid gap-2 sm:grid-cols-[1fr_10rem_10rem_auto] sm:items-end">
                <x-alt.field.input :name="$m.'.label'" :label="$levels[$depth].' name'" wire:model.blur="{{ $m }}.label" required />
                <x-alt.field.date :name="$m.'.starts_on'" label="Starts" wire:model.blur="{{ $m }}.starts_on" />
                <x-alt.field.date :name="$m.'.ends_on'" label="Ends" wire:model.blur="{{ $m }}.ends_on" />
                <x-alt.button size="sm" variant="secondary" icon="trash-2" wire:click="removePart('{{ $p }}')" aria-label="Remove {{ $node['label'] }}">Remove</x-alt.button>
            </div>
            @if ($node['final_exam'])
                <div class="mt-2 grid gap-2 rounded-control border border-dashed border-line-strong bg-canvas p-2 sm:grid-cols-[1fr_10rem_10rem_auto] sm:items-end" data-exam>
                    <x-alt.field.input :name="$m.'.final_exam.label'" label="Final examination (not a period)" wire:model.blur="{{ $m }}.final_exam.label" required />
                    <x-alt.field.date :name="$m.'.final_exam.starts_on'" label="Starts" wire:model.blur="{{ $m }}.final_exam.starts_on" />
                    <x-alt.field.date :name="$m.'.final_exam.ends_on'" label="Ends" wire:model.blur="{{ $m }}.final_exam.ends_on" />
                    <x-alt.button size="sm" variant="secondary" icon="x" wire:click="removeExam('{{ $p }}')">Remove exam</x-alt.button>
                </div>
            @elseif (! $isLast)
                <x-alt.button class="mt-2" size="sm" variant="secondary" icon="file-check" wire:click="addExam('{{ $p }}')">Add a final examination</x-alt.button>
            @endif
            @unless ($isLast)
                @include('academic-calendar::partials.tree-edit', ['nodes' => $node['children'], 'path' => $p, 'depth' => $depth + 1])
                <x-alt.button class="mt-2" size="sm" variant="secondary" icon="plus" wire:click="addPart('{{ $p }}')">Add a {{ $levels[$depth + 1] }} to {{ $node['label'] }}</x-alt.button>
            @endunless
        </li>
    @endforeach
</ul>
