<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Requests;

use App\Modules\Work\Data\JobInput;
use App\Modules\Work\Models\Job;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Creating (POST) or changing (PATCH) a job. On PATCH every field is optional. */
final class JobInputRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'company_id' => [$creating ? 'required' : 'prohibited', 'uuid'],
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'priority' => ['sometimes', Rule::in(Job::PRIORITIES)],
            'status' => [$creating ? 'prohibited' : 'sometimes', 'string', 'max:40'],
            'job_type_id' => [$creating ? 'sometimes' : 'prohibited', 'uuid'],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'due_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
            'custom_fields' => ['sometimes', 'array', 'max:30'],
            'client_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    public function toInput(): JobInput
    {
        $text = fn (string $key): ?string => $this->has($key) && is_string($this->input($key)) ? trim(strip_tags((string) $this->input($key))) : null;
        $description = $this->has('description') ? ($this->input('description') === null ? '' : $text('description')) : null;

        return new JobInput(
            title: $text('title'),
            description: $description,
            priority: $text('priority'),
            status: $text('status'),
            jobTypeId: $text('job_type_id'),
            ownerSet: $this->has('owner_id'),
            ownerId: $text('owner_id'),
            startsSet: $this->has('starts_at'),
            startsAt: $this->filled('starts_at') ? $this->date('starts_at') : null,
            dueSet: $this->has('due_at'),
            dueAt: $this->filled('due_at') ? $this->date('due_at') : null,
            customFields: $this->has('custom_fields') && is_array($this->input('custom_fields')) ? $this->input('custom_fields') : null,
            clientSet: $this->has('client_id'),
            clientId: $text('client_id'),
        );
    }
}
