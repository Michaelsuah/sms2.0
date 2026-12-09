<?php

declare(strict_types=1);

namespace App\Modules\Students\Livewire;

use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentIdSettings;
use App\Modules\Students\CustomFields\CustomFieldDefinition;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\CustomFields\CustomFieldType;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The school's own student and application form fields (§10.2.1; STU-03). config.manage under School Configuration.
 * Fields are added, edited, reordered and retired (never deleted); values are validated on every save.
 */
#[Layout('platform-admin::layout')]
#[Title('Student form fields')]
final class FormFieldsPage extends Component
{
    use SchoolStudentPage;

    public string $scope = 'student';

    public string $label = '';

    public string $type = 'text';

    public bool $required = false;

    public string $options = '';

    public string $help_text = '';

    /** @var array<string, string> */
    public array $validation = ['max_length' => '', 'min' => '', 'max' => ''];

    /** Width of the NNNN part of new Student IDs (§10.2.2 B; ADR 0021 §4). */
    public int $student_id_width = 4;

    public function mount(StudentIdSettings $ids): void
    {
        $this->student_id_width = $ids->width();
    }

    protected function pagePermission(): string
    {
        return StudentAuthority::CONFIGURE;
    }

    public function add(CustomFields $fields): void
    {
        if ($this->attempt(fn () => $fields->define($this->user(), $this->scope, $this->label, $this->type, $this->required, $this->optionList(), $this->validation, $this->help_text),
            'The field "'.trim($this->label).'" is added to the form.')) {
            $this->reset(['label', 'type', 'required', 'options', 'help_text', 'validation']);
        }
    }

    public function widenStudentIds(StudentIdSettings $ids): void
    {
        $this->attempt(fn () => $ids->widen($this->user(), $this->student_id_width),
            'New Student IDs will use '.$this->student_id_width.' digits. IDs already issued do not change.');
        $this->student_id_width = $ids->width();
    }

    public function toggleRequired(string $id, CustomFields $fields): void
    {
        $field = CustomFieldDefinition::query()->findOrFail($id);
        $this->attempt(fn () => $fields->update($this->user(), $field, $field->label, ! $field->required, $field->options ?? [], $field->validation ?? [], $field->help_text),
            $field->required ? 'The field is now optional.' : 'The field is now required.');
    }

    public function retire(string $id, CustomFields $fields): void
    {
        $field = CustomFieldDefinition::query()->findOrFail($id);
        $this->attempt(fn () => $fields->retire($this->user(), $field), 'The field is removed from the form. Saved values are kept.');
    }

    public function restore(string $id, CustomFields $fields): void
    {
        $field = CustomFieldDefinition::query()->findOrFail($id);
        $this->attempt(fn () => $fields->restore($this->user(), $field), 'The field is back on the form.');
    }

    public function move(string $id, int $direction, CustomFields $fields): void
    {
        $ids = $fields->active($this->scope)->pluck('id')->all();
        $at = array_search($id, $ids, true);
        $to = $at === false ? false : $at + ($direction < 0 ? -1 : 1);
        if ($at === false || $to < 0 || $to >= count($ids)) {
            return;
        }
        [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
        $this->attempt(fn () => $fields->reorder($this->user(), $this->scope, $ids));
    }

    public function render(): View
    {
        $scope = array_key_exists($this->scope, CustomFieldDefinition::SCOPES) ? $this->scope : 'student';

        return view('students::fields', [
            'fields' => CustomFieldDefinition::query()->where('scope', $scope)->orderByDesc('active')->orderBy('position')->get(),
            'scopes' => CustomFieldDefinition::SCOPES,
            'types' => collect(CustomFieldType::cases())->mapWithKeys(fn (CustomFieldType $t) => [$t->value => $t->label()])->all(),
            'writable' => $this->featureIsWritable(),
            'widths' => [4 => '4 digits (up to 9,999 learners a year)', 5 => '5 digits (up to 99,999)', 6 => '6 digits (up to 999,999)'],
        ]);
    }

    /** @return list<string> */
    private function optionList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $this->options) ?: [])));
    }
}
