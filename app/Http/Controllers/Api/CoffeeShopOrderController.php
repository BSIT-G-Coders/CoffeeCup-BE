<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Models\CoffeeShops;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CoffeeShopOrderController extends Controller
{
    public function __construct(private OrderService $orderService) {}

    /**
     * Display a listing of orders belonging to the specified coffee shop.
     */
    public function index(Request $request, CoffeeShops $coffeeShop): JsonResponse
    {
        if ($coffeeShop->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::enum(OrderStatus::class)],
        ]);

        $orders = $this->orderService->listForCoffeeShop($coffeeShop, $filters);

        return response()->json($orders);
    }

    /**
     * Display the specified order for the coffee shop.
     */
    public function show(Request $request, CoffeeShops $coffeeShop, Order $order): JsonResponse
    {
        if ($coffeeShop->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $order->load(['user:id,name,email', 'coffeeShop', 'items.product']);

        return response()->json($order);
    }

    /**
     * Update the specified order status for the coffee shop.
     */
    public function update(UpdateOrderStatusRequest $request, CoffeeShops $coffeeShop, Order $order): JsonResponse
    {
        $nextStatus = OrderStatus::from($request->validated('status'));
        $updatedOrder = $this->orderService->updateStatus($order, $nextStatus);

        return response()->json($updatedOrder);
    }
}
