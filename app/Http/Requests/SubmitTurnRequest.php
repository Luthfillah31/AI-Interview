<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitTurnRequest extends FormRequest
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
            'transcript' => ['required', 'string', 'min:1', 'max:5000'],
            'client_turn_id' => ['nullable', 'string', 'max:64'],
            'interrupted_previous' => ['nullable', 'boolean'],
        ];
    }
}
