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
     * @return array{min: int, max: int}
     */
    public function estimatePrepMinutes(int $itemCount): array
    {
        if ($itemCount <= 0) {
            return ['min' => 0, 'max' => 0];
        }

        $min = min(35, 4 + max(0, $itemCount - 1) * 2);
        $max = min(45, $min + 4);

        return [
            'min' => $min,
            'max' => $max,
        ];
    }

    /**
     * @return array{pickup_window: string|null, barista_notes: string|null}
     */
    public function parseNotes(?string $notes): array
    {
        $trimmed = trim((string) $notes);

        if ($trimmed === '') {
            return [
                'pickup_window' => null,
                'barista_notes' => null,
            ];
        }

        if (preg_match('/^\[(Pickup[^\]]+)\]\s*([\s\S]*)$/i', $trimmed, $matches) === 1) {
            $baristaNotes = trim($matches[2]);

            return [
                'pickup_window' => trim($matches[1]),
                'barista_notes' => $baristaNotes !== '' ? $baristaNotes : null,
            ];
        }

        return [
            'pickup_window' => null,
            'barista_notes' => $trimmed,
        ];
    }

    /**
     * @param  array{coffee_shop_id: int|string, notes?: string|null, items: array<int, array{product_id: int|string, quantity: int|string}>}  $validated
     * @return array{
     *     coffee_shop_id: int,
     *     item_count: int,
     *     subtotal_amount: string,
     *     pickup_fee: string,
     *     total_amount: string,
     *     estimated_prep_minutes: array{min: int, max: int},
     *     pickup_window: string|null,
     *     barista_notes: string|null,
     *     notes: string|null,
     *     items: array<int, array{product_id: int, product_name: string, unit_price: string, quantity: int, subtotal: string}>
     * }
     */
    public function preview(array $validated): array
    {
        $coffeeShopId = (int) $validated['coffee_shop_id'];
        $summary = $this->buildOrderSummary($coffeeShopId, $validated['items']);

        $trimmedNotes = trim((string) ($validated['notes'] ?? ''));
        $normalizedNotes = $trimmedNotes !== '' ? $trimmedNotes : null;
        $parsedNotes = $this->parseNotes($normalizedNotes);
        $formattedTotal = number_format($summary['total_cents'] / 100, 2, '.', '');

        return [
            'coffee_shop_id' => $coffeeShopId,
            'item_count' => $summary['item_count'],
            'subtotal_amount' => $formattedTotal,
            'pickup_fee' => '0.00',
            'total_amount' => $formattedTotal,
            'estimated_prep_minutes' => $this->estimatePrepMinutes($summary['item_count']),
            'pickup_window' => $parsedNotes['pickup_window'],
            'barista_notes' => $parsedNotes['barista_notes'],
            'notes' => $normalizedNotes,
            'items' => $summary['items'],
        ];
    }

    /**
     * @param  array<int, array{product_id: int|string, quantity: int|string}>  $items
     * @return array{
     *     items: array<int, array{product_id: int, product_name: string, unit_price: string, quantity: int, subtotal: string}>,
     *     item_count: int,
     *     total_cents: int
     * }
     */
    private function buildOrderSummary(int $coffeeShopId, array $items): array
    {
        $productIds = array_column($items, 'product_id');

        $products = Product::where('coffee_shop_id', $coffeeShopId)
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages([
                'items' => ['One or more selected products are no longer available for this coffee shop.'],
            ]);
        }

        $totalCents = 0;
        $itemCount = 0;
        $orderItemsData = [];

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);
            $unitPriceCents = (int) round((float) $product->price * 100);
            $quantity = (int) $item['quantity'];
            $subtotalCents = $unitPriceCents * $quantity;
            $totalCents += $subtotalCents;
            $itemCount += $quantity;

            $orderItemsData[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
                'quantity' => $quantity,
                'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
            ];
        }

        return [
            'items' => $orderItemsData,
            'item_count' => $itemCount,
            'total_cents' => $totalCents,
        ];
    }

    /**
     * @param  array{coffee_shop_id: int|string, notes?: string|null, items: array<int, array{product_id: int|string, quantity: int|string}>}  $validated
     */
    public function create(User $customer, array $validated): Order
    {
        return DB::transaction(function () use ($customer, $validated): Order {
            $coffeeShopId = (int) $validated['coffee_shop_id'];
            $summary = $this->buildOrderSummary($coffeeShopId, $validated['items']);

            $trimmedNotes = trim((string) ($validated['notes'] ?? ''));

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $customer->id,
                'coffee_shop_id' => $coffeeShopId,
                'status' => OrderStatus::Pending,
                'total_amount' => number_format($summary['total_cents'] / 100, 2, '.', ''),
                'notes' => $trimmedNotes !== '' ? $trimmedNotes : null,
            ]);

            $order->items()->createMany($summary['items']);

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
