<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrderRequest;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private OrderService $orderService) {}

    /**
     * Display a listing of the customer's own orders.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', Rule::enum(OrderStatus::class)],
            'coffee_shop_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $orders = $this->orderService->listForCustomer($request->user(), $filters);

        return response()->json($orders);
    }

    /**
     * Return aggregate order statistics for the authenticated customer.
     */
    public function summary(Request $request): JsonResponse
    {
        return response()->json($this->orderService->getCustomerSummary($request->user()));
    }

    /**
     * Preview authoritative totals, prep estimate, and parsed notes before checkout.
     */
    public function preview(OrderRequest $request): JsonResponse
    {
        $quote = $this->orderService->preview($request->validated());

        return response()->json($quote);
    }

    /**
     * Store a newly created multi-product order for a single coffee shop.
     */
    public function store(OrderRequest $request): JsonResponse
    {
        $order = $this->orderService->create($request->user(), $request->validated());

        return response()->json($order, 201);
    }

    /**
     * Display the specified order if the user is the customer or the coffee shop owner.
     */
    public function show(Request $request, Order $order): JsonResponse
    {
        $order->load(['coffeeShop', 'items.product', 'user:id,name,email']);

        $userId = $request->user()->id;

        if ($order->user_id !== $userId && $order->coffeeShop->user_id !== $userId) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json($order);
    }

    /**
     * Cancel a pending order placed by the customer.
     */
    public function cancel(Request $request, Order $order): JsonResponse
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $updatedOrder = $this->orderService->cancelByCustomer($order);

        return response()->json($updatedOrder);
    }

    /**
     * Prepare a reorder payload with current product prices and availability for the customer.
     */
    public function reorder(Request $request, Order $order): JsonResponse
    {
        if ($order->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json($this->orderService->prepareReorder($order));
    }
}
