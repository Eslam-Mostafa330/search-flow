<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Every field is optional on update; "sometimes" means a field is only
 * validated when the request actually sends it.
 */
class UpdateProductRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name'        => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'category'    => ['nullable', 'string', 'max:255'],
            'price'       => ['sometimes', 'required', 'numeric', 'min:0'],
            'image'       => ['sometimes', 'nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:1024'],
            'sponsored'   => ['sometimes', 'boolean'],
        ];
    }
}
