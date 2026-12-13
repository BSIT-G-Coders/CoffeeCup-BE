<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    public function __construct(private ProductService $productService) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'coffee_shop_id' => ['nullable', 'integer'],
        ]);

        $coffeeShopId = isset($filters['coffee_shop_id']) ? (int) $filters['coffee_shop_id'] : null;
        $products = $this->productService->listForOwner($request->user(), $coffeeShopId);

        return response()->json($products);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ProductRequest $request): JsonResponse
    {
        $product = $this->productService->create(
            $request->safe()->except(['image']),
            $request->file('image'),
            $request->getSchemeAndHttpHost()
        );

        return response()->json($product, 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Product $product): JsonResponse
    {
        $product->load('coffeeShop');

        if ($product->coffeeShop->user_id !== $request->user()->id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        return response()->json($product);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ProductRequest $request, Product $product): JsonResponse
    {
        $updatedProduct = $this->productService->update(
            $product,
            $request->safe()->except(['image']),
            $request->file('image'),
            $request->getSchemeAndHttpHost()
        );

        return response()->json($updatedProduct);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Product $product): Response|JsonResponse
    {
        if (! $request->user()->coffeeShops()->whereKey($product->coffee_shop_id)->exists()) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        $this->productService->delete($product);

        return response()->noContent();
    }
}
