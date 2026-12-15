<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreJobRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'max_questions' => ['required', 'integer', 'min:1', 'max:20'],
            'rubric' => ['required', 'array', 'min:1'],
            'rubric.*.name' => ['required', 'string', 'max:150'],
            'rubric.*.weight' => ['required', 'integer', 'min:1', 'max:100'],
            'rubric.*.anchors' => ['required', 'array'],
            'rubric.*.anchors.1' => ['required', 'string', 'max:500'],
            'rubric.*.anchors.2' => ['required', 'string', 'max:500'],
            'rubric.*.anchors.3' => ['required', 'string', 'max:500'],
            'rubric.*.anchors.4' => ['required', 'string', 'max:500'],
        ];
    }
}
