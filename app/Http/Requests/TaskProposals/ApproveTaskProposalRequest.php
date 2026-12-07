<?php

namespace App\Http\Requests\TaskProposals;

use App\Enums\ProposalStatus;
use App\Models\TaskProposal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ApproveTaskProposalRequest extends FormRequest
{
    /**
     * Authorize before validating so other users get a 404 instead of validation hints.
     */
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('project'));

        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'tasks' => ['required', 'array', 'min:1', 'max:'.(int) config('agent.max_tasks')],
            'tasks.*.index' => ['required', 'integer', 'min:0', 'distinct'],
            'tasks.*.title' => ['required', 'string', 'min:3', 'max:150'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $proposal = $this->route('task_proposal');

            if ($validator->errors()->isNotEmpty() || ! $proposal instanceof TaskProposal) {
                return;
            }

            if ($proposal->status !== ProposalStatus::Pending) {
                $validator->errors()->add('tasks', 'Usulan ini sudah diputuskan.');

                return;
            }

            foreach ((array) $this->input('tasks', []) as $position => $task) {
                if (! is_array($task) || (int) ($task['index'] ?? -1) >= count($proposal->payload)) {
                    $validator->errors()->add("tasks.{$position}.index", 'Tugas yang dipilih tidak ada di usulan.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tasks.required' => 'Pilih minimal satu tugas untuk disimpan.',
            'tasks.min' => 'Pilih minimal satu tugas untuk disimpan.',
            'tasks.*.title.required' => 'Judul tugas wajib diisi.',
            'tasks.*.title.min' => 'Judul tugas minimal :min karakter.',
            'tasks.*.title.max' => 'Judul tugas maksimal :max karakter.',
        ];
    }
}
