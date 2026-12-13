<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\CoffeeShops;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderService
{
    /**
     * @param  array{status?: string|null, coffee_shop_id?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function listForCustomer(User $customer, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return Order::with(['coffeeShop', 'items.product'])
            ->where('user_id', $customer->id)
            ->when(
                isset($filters['status']),
                fn ($query) => $query->where('status', $filters['status'])
            )
            ->when(
                isset($filters['coffee_shop_id']),
                fn ($query) => $query->where('coffee_shop_id', $filters['coffee_shop_id'])
            )
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * @param  array{coffee_shop_id: int|string, notes?: string|null, items: array<int, array{product_id: int|string, quantity: int|string}>}  $validated
     */
    public function create(User $customer, array $validated): Order
    {
        return DB::transaction(function () use ($customer, $validated): Order {
            $productIds = array_column($validated['items'], 'product_id');

            $products = Product::where('coffee_shop_id', $validated['coffee_shop_id'])
                ->whereIn('id', $productIds)
                ->get()
                ->keyBy('id');

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages([
                    'items' => ['One or more selected products are no longer available for this coffee shop.'],
                ]);
            }

            $totalCents = 0;
            $orderItemsData = [];

            foreach ($validated['items'] as $item) {
                $product = $products->get($item['product_id']);
                $unitPriceCents = (int) round((float) $product->price * 100);
                $quantity = (int) $item['quantity'];
                $subtotalCents = $unitPriceCents * $quantity;
                $totalCents += $subtotalCents;

                $orderItemsData[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
                    'quantity' => $quantity,
                    'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
                ];
            }

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $customer->id,
                'coffee_shop_id' => (int) $validated['coffee_shop_id'],
                'status' => OrderStatus::Pending,
                'total_amount' => number_format($totalCents / 100, 2, '.', ''),
                'notes' => $validated['notes'] ?? null,
            ]);

            $order->items()->createMany($orderItemsData);

            return $order->load(['coffeeShop', 'items.product']);
        });
    }

    public function cancelByCustomer(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $lockedOrder->status->canBeCancelledByCustomer()) {
                throw ValidationException::withMessages([
                    'status' => ['Only pending orders can be cancelled.'],
                ]);
            }

            $lockedOrder->update(['status' => OrderStatus::Cancelled]);

            return $lockedOrder->load(['coffeeShop', 'items.product']);
        });
    }

    /**
     * @param  array{status?: string|null}  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function listForCoffeeShop(CoffeeShops $coffeeShop, array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        return $coffeeShop->orders()
            ->with(['user:id,name,email', 'items.product'])
            ->when(
                isset($filters['status']),
                fn ($query) => $query->where('status', $filters['status'])
            )
            ->latest('id')
            ->paginate($perPage);
    }

    public function updateStatus(Order $order, OrderStatus $nextStatus): Order
    {
        return DB::transaction(function () use ($order, $nextStatus): Order {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $lockedOrder->status->canTransitionTo($nextStatus)) {
                throw ValidationException::withMessages([
                    'status' => ["Cannot transition order status from {$lockedOrder->status->value} to {$nextStatus->value}."],
                ]);
            }

            $lockedOrder->update(['status' => $nextStatus]);

            return $lockedOrder->load(['user:id,name,email', 'coffeeShop', 'items.product']);
        });
    }
}
