<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $coffeeShopId = filter_var($this->input('coffee_shop_id'), FILTER_VALIDATE_INT);

        return [
            'coffee_shop_id' => ['bail', 'required', 'integer', 'exists:coffee_shops,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => [
                'bail',
                'required',
                'integer',
                'distinct',
                $coffeeShopId !== false
                    ? Rule::exists('products', 'id')->where('coffee_shop_id', $coffeeShopId)
                    : 'exists:products,id',
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Get custom validation messages for the request.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.product_id.exists' => 'Each selected product must belong to the chosen coffee shop.',
            'items.*.product_id.distinct' => 'Duplicate products are not allowed in the same order.',
        ];
    }
}
