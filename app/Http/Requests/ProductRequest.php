<?php

namespace App\Http\Requests;

use App\Models\CoffeeShops;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        $product = $this->route('product');

        if ($product instanceof Product && ! $user->coffeeShops()->whereKey($product->coffee_shop_id)->exists()) {
            return false;
        }

        $targetShopId = $this->input('coffee_shop_id');

        if (is_numeric($targetShopId) && CoffeeShops::whereKey($targetShopId)->exists()) {
            return $user->coffeeShops()->whereKey($targetShopId)->exists();
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'price' => 'required|numeric|min:0|max:999999.99',
            'coffee_shop_id' => ['required', 'integer', Rule::exists('coffee_shops', 'id')->where('user_id', $this->user()?->id)],
            'image_url' => 'nullable|url|max:2048',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ];
    }
}
