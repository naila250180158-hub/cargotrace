<?php

namespace App\Http\Requests;

use App\Models\Carrier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create + update. Only the administrator manages carriers. */
class StoreCarrierRequest extends FormRequest
{
    public function authorize(): bool
    {
        $carrier = $this->route('carrier');

        return $this->user()?->can($carrier ? 'update' : 'create', $carrier ?: Carrier::class) ?? false;
    }

    public function rules(): array
    {
        $id = $this->route('carrier')?->id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash', Rule::unique('carriers', 'code')->ignore($id)],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // HTML checkbox: unchecked sends nothing -> treat as false on update forms.
        if ($this->route('carrier') && ! $this->has('is_active') && ! $this->expectsJson()) {
            $this->merge(['is_active' => false]);
        }
    }
}
