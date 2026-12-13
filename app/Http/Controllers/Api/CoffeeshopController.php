<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CoffeeShopRequest;
use App\Models\CoffeeShops;
use App\Services\CoffeeShopService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CoffeeshopController extends Controller
{
    public function __construct(private CoffeeShopService $coffeeShopService) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $shops = $this->coffeeShopService->listForOwner($request->user());

        return response()->json($shops);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(CoffeeShopRequest $request): JsonResponse
    {
        $shop = $this->coffeeShopService->create(
            $request->user(),
            $request->safe()->except(['image']),
            $request->file('image'),
            $request->getSchemeAndHttpHost()
        );

        return response()->json($shop, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, CoffeeShops $coffeeShop): JsonResponse
    {
        if ($coffeeShop->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json($coffeeShop);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(CoffeeShopRequest $request, CoffeeShops $coffeeShop): JsonResponse
    {
        $updatedShop = $this->coffeeShopService->update(
            $coffeeShop,
            $request->safe()->except(['image']),
            $request->file('image'),
            $request->getSchemeAndHttpHost()
        );

        return response()->json($updatedShop);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, CoffeeShops $coffeeShop): Response|JsonResponse
    {
        if ($coffeeShop->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $this->coffeeShopService->delete($coffeeShop);

        return response()->noContent();
    }
}
