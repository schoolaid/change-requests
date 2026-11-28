<?php

namespace Said\ChangeRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Said\ChangeRequests\Enums\ChangeRequestCategory;
use Said\ChangeRequests\Enums\ChangeRequestPriority;

class UpdateChangeRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Al menos uno de los dos: cada uno es obligatorio mientras falte el otro.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['required_without:priority', 'nullable', Rule::enum(ChangeRequestCategory::class)],
            'priority' => ['required_without:category', 'nullable', Rule::enum(ChangeRequestPriority::class)],
        ];
    }

    public function category(): ?ChangeRequestCategory
    {
        $value = $this->input('category');

        return is_string($value) ? ChangeRequestCategory::from($value) : null;
    }

    public function priority(): ?ChangeRequestPriority
    {
        $value = $this->input('priority');

        return is_string($value) ? ChangeRequestPriority::from($value) : null;
    }
}
