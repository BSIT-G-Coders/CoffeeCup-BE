<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CoffeeShops;
use App\Services\FeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    public function __construct(private FeedService $feedService) {}

    /**
     * Display a public listing of coffee shops with their products.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
        ]);

        $shops = $this->feedService->listCoffeeShops(
            $filters['search'] ?? null,
            $filters['city'] ?? null
        );

        return response()->json($shops);
    }

    /**
     * Display a single coffee shop and its products publicly.
     */
    public function show(CoffeeShops $coffeeShop): JsonResponse
    {
        return response()->json($this->feedService->getCoffeeShop($coffeeShop));
    }
}
