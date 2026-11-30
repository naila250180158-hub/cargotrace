<?php

namespace App\Http\Requests;

use App\Enums\ExceptionType;
use App\Enums\Severity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageExceptions', $this->route('shipment')) ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(ExceptionType::values())],
            'severity' => ['required', Rule::in(Severity::values())],
            'description' => ['required', 'string', 'max:2000'],
            'detected_at' => ['nullable', 'date'],
        ];
    }
}
