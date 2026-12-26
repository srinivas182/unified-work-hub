<?php

declare(strict_types=1);

namespace App\Modules\Work\Http\Requests;

use App\Modules\Work\Models\Job;
use App\Modules\Work\Models\JobType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters shared by the list, board and timeline (and stored in saved views). */
final class JobFilters extends FormRequest
{
    /**
     * Query strings carry text: `open=true` from the phone app must mean the
     * same as `open=1` from the web (Sprint 53G found the phone's own jobs
     * list failing on it).
     */
    protected function prepareForValidation(): void
    {
        foreach (['watching', 'open', 'archived'] as $key) {
            $value = $this->query($key);
            if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
                $this->merge([$key => strtolower($value) === 'true']);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'company_id' => ['sometimes', 'uuid'],
            'type' => ['sometimes', 'uuid'],
            'status' => ['sometimes', 'string', 'max:40'],
            'category' => ['sometimes', 'array'],
            'category.*' => [Rule::in(JobType::CATEGORIES)],
            'priority' => ['sometimes', 'array'],
            'priority.*' => [Rule::in(Job::PRIORITIES)],
            'owner' => ['sometimes', 'string', 'max:36'],
            'due' => ['sometimes', Rule::in(['overdue', 'today', 'week'])],
            'watching' => ['sometimes', 'boolean'],
            'open' => ['sometimes', 'boolean'],
            'archived' => ['sometimes', 'boolean'],
            'q' => ['sometimes', 'string', 'max:120'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', 'after:from'],
            'sort' => ['sometimes', Rule::in(['activity', 'due', 'priority', 'created'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'string', 'max:500'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        $f = $this->safe()->except(['sort', 'per_page', 'cursor', 'from', 'to']);
        $f['watching'] = $this->boolean('watching');
        $f['archived'] = $this->boolean('archived');
        $f['open'] = $this->boolean('open');
        if ($this->filled('from') && $this->filled('to')) {
            $f['from'] = $this->date('from');
            $f['to'] = $this->date('to');
        }

        return $f;
    }
}
