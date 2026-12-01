{{-- Component gallery (Prompt 09 task 9). Local/testing only. Every x-alt component with fictional data, for visual
     review on a real phone and for the Playwright snapshot, axe and keyboard tests (tests/e2e/ui/*.spec.ts). --}}
<x-alt.layout.app title="Component gallery" :shell="$shell">
    <x-alt.page-header title="Component gallery" description="Every AfroLandTech component in one place. Fictional data only."
        :breadcrumbs="[['Home', '#'], ['Developer tools', '#'], ['Component gallery', null]]">
        <x-slot:actions>
            <x-alt.button variant="secondary" icon="printer" href="#print">Print view</x-alt.button>
            <x-alt.button icon="plus">Add school</x-alt.button>
        </x-slot:actions>
    </x-alt.page-header>

    <div class="space-y-10">
        {{-- Buttons --}}
        <section aria-labelledby="g-buttons" data-gallery="buttons">
            <h2 id="g-buttons" class="mb-3 text-xl font-semibold">Buttons</h2>
            <div class="flex flex-wrap gap-3">
                <x-alt.button icon="plus">Primary</x-alt.button>
                <x-alt.button variant="secondary" icon="download">Secondary</x-alt.button>
                <x-alt.button variant="danger" icon="trash-2">Danger</x-alt.button>
                <x-alt.button variant="ghost">Ghost</x-alt.button>
                <x-alt.button size="sm" variant="secondary">Small</x-alt.button>
                <x-alt.button disabled>Disabled</x-alt.button>
            </div>
        </section>

        {{-- Status --}}
        <section aria-labelledby="g-status" data-gallery="status">
            <h2 id="g-status" class="mb-3 text-xl font-semibold">Status badges and alerts</h2>
            <div class="mb-4 flex flex-wrap gap-2">
                <x-alt.badge status="success">Active</x-alt.badge>
                <x-alt.badge status="warning">Read-only</x-alt.badge>
                <x-alt.badge status="danger">Suspended</x-alt.badge>
                <x-alt.badge status="info">Scheduled</x-alt.badge>
                <x-alt.badge status="neutral">Inactive</x-alt.badge>
            </div>
            <div class="grid gap-3 md:grid-cols-2">
                <x-alt.alert type="success" title="Saved">The class list was saved.</x-alt.alert>
                <x-alt.alert type="info" title="Waiting for approval">The Principal has been asked to approve the promotion list.</x-alt.alert>
                <x-alt.alert type="warning" title="Needs attention">3 students have no guardian phone number.</x-alt.alert>
                <x-alt.alert type="danger" title="Problem">The payment could not be recorded. Check the amount and try again.</x-alt.alert>
            </div>
        </section>

        {{-- Cards --}}
        <section aria-labelledby="g-cards" data-gallery="cards">
            <h2 id="g-cards" class="mb-3 text-xl font-semibold">Cards and statistics</h2>
            <div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-alt.stat-card label="Students enrolled" value="1,248" icon="users" hint="This academic year" />
                <x-alt.stat-card label="Present today" value="94%" icon="calendar-check" hint="1,173 of 1,248" />
                <x-alt.stat-card label="Fees collected (LRD)" value="L$ 2,450,000.00" icon="banknote" />
                <x-alt.stat-card label="Fees collected (USD)" value="US$ 18,300.00" icon="wallet" />
            </div>
            <x-alt.card title="Recent activity" description="What happened in your school today">
                <x-slot:actions><x-alt.button size="sm" variant="ghost">See all</x-alt.button></x-slot:actions>
                <x-alt.timeline :items="[
                    ['title' => 'Grade sheet submitted', 'time' => 'Today, 10:42', 'description' => 'Mathematics, Grade 10A', 'icon' => 'clipboard-list'],
                    ['title' => 'Payment recorded', 'time' => 'Today, 09:15', 'description' => 'L$ 12,500.00 tuition', 'icon' => 'banknote'],
                    ['title' => 'Attendance taken', 'time' => 'Today, 08:05', 'icon' => 'calendar-check'],
                ]" />
                <x-slot:footer><p class="text-sm text-ink-muted">Updated a minute ago.</p></x-slot:footer>
            </x-alt.card>
        </section>

        {{-- Forms --}}
        <section aria-labelledby="g-forms" data-gallery="forms">
            <h2 id="g-forms" class="mb-3 text-xl font-semibold">Form fields</h2>
            <x-alt.card>
                <form class="grid gap-5 md:grid-cols-2" novalidate x-data x-on:submit.prevent>
                    <x-alt.field.input name="student_name" label="Student's full name" help="As written on the birth certificate. Example: Musu K. Johnson" required />
                    <x-alt.field.input name="phone" label="Guardian phone number" type="tel" inputmode="tel" help="Example: 0770 123 456" />
                    <x-alt.field.select name="class" label="Class" :options="['g10a' => 'Grade 10A', 'g10b' => 'Grade 10B', 'g11a' => 'Grade 11A']" required />
                    <x-alt.field.select-search name="county" label="County" help="Type to search the list"
                        :options="collect(['Bomi', 'Bong', 'Gbarpolu', 'Grand Bassa', 'Grand Cape Mount', 'Grand Gedeh', 'Grand Kru', 'Lofa', 'Margibi', 'Maryland', 'Montserrado', 'Nimba', 'River Cess', 'River Gee', 'Sinoe'])->mapWithKeys(fn ($c) => [\Illuminate\Support\Str::slug($c) => $c])->all()" />
                    <x-alt.field.date name="date_of_birth" label="Date of birth" help="Day, month and year" />
                    <x-alt.field.money name="amount" label="Amount paid" currency="LRD" required />
                    <x-alt.field.file name="photo" label="Student photo" :accept="['jpg', 'png']" :max-kb="2048" />
                    <x-alt.field.textarea name="notes" label="Notes" help="Anything the class sponsor should know." />
                    <x-alt.field.choice-group name="gender" label="Sex" :options="['f' => 'Female', 'm' => 'Male']" required />
                    <x-alt.field.choice-group name="services" label="Services" type="checkbox" :options="['transport' => 'School bus', 'feeding' => 'School feeding', 'hostel' => 'Hostel']" />
                    <x-alt.field.checkbox name="consent" label="The guardian agrees to receive SMS messages from the school" />
                    <div class="md:col-span-2 flex flex-wrap justify-end gap-3">
                        <x-alt.button variant="secondary">Cancel</x-alt.button>
                        <x-alt.button type="submit">Save student</x-alt.button>
                    </div>
                </form>
            </x-alt.card>
            <div class="mt-4 max-w-md" data-gallery="field-error">
                <x-alt.field.input name="demo_error" label="Field with an error" value="0770 12" />
            </div>
        </section>

        {{-- Navigation and overlays --}}
        <section aria-labelledby="g-overlays" data-gallery="overlays">
            <h2 id="g-overlays" class="mb-3 text-xl font-semibold">Tabs, dropdown, modal, drawer, confirmation and toasts</h2>
            <x-alt.card>
                <x-alt.tabs id="demo-tabs" :tabs="['Profile', 'Attendance', 'Fees']" label="Student record">
                    <x-alt.tab-panel :index="0" tabs-id="demo-tabs"><p>Musu Johnson, Grade 10A. Class Sponsor: Mr. Kollie.</p></x-alt.tab-panel>
                    <x-alt.tab-panel :index="1" tabs-id="demo-tabs"><p>Present 58 of 60 days this period.</p></x-alt.tab-panel>
                    <x-alt.tab-panel :index="2" tabs-id="demo-tabs"><p>Balance: L$ 4,500.00.</p></x-alt.tab-panel>
                </x-alt.tabs>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <x-alt.dropdown label="More actions" align="left" data-gallery="dropdown">
                        <x-alt.dropdown-item icon="pencil">Edit</x-alt.dropdown-item>
                        <x-alt.dropdown-item icon="printer">Print</x-alt.dropdown-item>
                        <x-alt.dropdown-item icon="download">Download PDF</x-alt.dropdown-item>
                    </x-alt.dropdown>
                    <x-alt.button variant="secondary" icon="plus" x-data x-on:click="$dispatch('alt-modal-open', { name: 'demo' })" data-open-modal>Open modal</x-alt.button>
                    <x-alt.button variant="secondary" icon="filter" x-data x-on:click="$dispatch('alt-drawer-open', { name: 'filters' })">Open filters</x-alt.button>
                    <x-alt.confirm title="Delete this class?" text="Grade 10C will be deleted. Its 0 students and 0 grade records are not affected. This cannot be undone."
                        confirm-text="Yes, delete Grade 10C" danger icon="trash-2" data-gallery="confirm">Delete class</x-alt.confirm>
                    <x-alt.button variant="ghost" x-data x-on:click="altToast.success('The class list was saved.')" data-toast-demo="success">Show success toast</x-alt.button>
                    <x-alt.button variant="ghost" x-data x-on:click="altToast.error('The payment could not be recorded.')" data-toast-demo="error">Show error toast</x-alt.button>
                </div>
            </x-alt.card>

            <x-alt.modal name="demo" title="Add a class" description="Classes belong to the current academic year.">
                <div class="space-y-4">
                    <x-alt.field.input name="modal_class" label="Class name" help="Example: Grade 10C" required />
                    <x-alt.field.select name="modal_level" label="Level" :options="['jhs' => 'Junior high', 'shs' => 'Senior high']" />
                </div>
                <x-slot:footer>
                    <x-alt.button variant="secondary" x-on:click="$dispatch('alt-modal-close', { name: 'demo' })">Cancel</x-alt.button>
                    <x-alt.button x-on:click="$dispatch('alt-modal-close', { name: 'demo' })">Add class</x-alt.button>
                </x-slot:footer>
            </x-alt.modal>

            <x-alt.drawer name="filters" title="Filters">
                <x-alt.field.select name="drawer_county" label="County" :options="['montserrado' => 'Montserrado', 'margibi' => 'Margibi']" />
            </x-alt.drawer>
        </section>

        {{-- Data table --}}
        <section aria-labelledby="g-table" data-gallery="table">
            <h2 id="g-table" class="mb-3 text-xl font-semibold">Data table</h2>
            <livewire:ui.gallery.demo-table />
        </section>

        {{-- Progress --}}
        <section aria-labelledby="g-progress" data-gallery="progress">
            <h2 id="g-progress" class="mb-3 text-xl font-semibold">Stepper, guided setup and dashboard widgets</h2>
            <x-alt.card class="mb-4">
                <x-alt.stepper label="Admission progress" :steps="[['label' => 'Student details', 'status' => 'done'], ['label' => 'Guardian', 'status' => 'current'], ['label' => 'Class and fees', 'status' => 'upcoming']]" />
            </x-alt.card>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <x-alt.card title="Getting your school ready" class="md:col-span-2">
                    <x-alt.setup-checklist :steps="$steps" :progress="$progress" :next="$next" />
                </x-alt.card>
                @if ($placeholder)<x-alt.dashboard.widget :widget="$placeholder" />@endif
            </div>
        </section>

        {{-- Empty, loading, pagination --}}
        <section aria-labelledby="g-empty" data-gallery="empty">
            <h2 id="g-empty" class="mb-3 text-xl font-semibold">Empty state, loading and pagination</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <x-alt.empty-state title="No classes yet" description="Add your first class to start taking attendance.">
                    <x-alt.button icon="plus">Add your first class</x-alt.button>
                </x-alt.empty-state>
                <x-alt.card title="Loading"><x-alt.skeleton :lines="4" /></x-alt.card>
            </div>
            <div class="mt-4">{{ $paginator->links() }}</div>
        </section>

        {{-- Icons --}}
        <section aria-labelledby="g-icons" data-gallery="icons">
            <h2 id="g-icons" class="mb-3 text-xl font-semibold">Icons (Lucide)</h2>
            <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                @foreach ($icons as $icon)
                    <li class="flex items-center gap-2 rounded-control border border-line bg-surface p-2 text-sm"><x-alt.icon :name="$icon" /><span>{{ $icon }}</span></li>
                @endforeach
            </ul>
        </section>
    </div>
</x-alt.layout.app>
