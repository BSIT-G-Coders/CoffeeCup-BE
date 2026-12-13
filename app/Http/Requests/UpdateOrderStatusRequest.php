<?php

namespace App\Http\Requests;

use App\Enums\OrderStatus;
use App\Models\CoffeeShops;
use App\Models\Order;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateOrderStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $coffeeShop = $this->route('coffee_shop');
        $order = $this->route('order');

        if ($user === null || ! ($coffeeShop instanceof CoffeeShops) || ! ($order instanceof Order)) {
            return false;
        }

        return $coffeeShop->user_id === $user->id && $order->coffee_shop_id === $coffeeShop->id;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::enum(OrderStatus::class)],
        ];
    }

    /**
     * Configure the validator instance.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->has('status')) {
                    return;
                }

                $nextStatus = OrderStatus::tryFrom($this->string('status')->toString());
                $order = $this->route('order');

                if ($nextStatus === null || ! ($order instanceof Order)) {
                    return;
                }

                if (! $order->status->canTransitionTo($nextStatus)) {
                    $validator->errors()->add(
                        'status',
                        "Cannot transition order status from {$order->status->value} to {$nextStatus->value}."
                    );
                }
            },
        ];
    }
}
