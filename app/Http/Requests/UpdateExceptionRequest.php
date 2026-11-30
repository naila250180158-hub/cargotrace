<?php

namespace App\Http\Requests;

use App\Enums\ExceptionStatus;
use App\Enums\Severity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateExceptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageExceptions', $this->route('exception')->shipment) ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(ExceptionStatus::values())],
            'severity' => ['nullable', Rule::in(Severity::values())],
            'description' => ['nullable', 'string', 'max:2000'],
            'resolution_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
