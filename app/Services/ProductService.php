<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Support\LocalImageStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;

class ProductService
{
    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function listForOwner(User $user, ?int $coffeeShopId = null, int $perPage = 20): LengthAwarePaginator
    {
        return Product::with('coffeeShop')
            ->whereRelation('coffeeShop', 'user_id', $user->id)
            ->when(
                $coffeeShopId !== null,
                fn ($query) => $query->where('coffee_shop_id', $coffeeShopId)
            )
            ->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $image, string $baseUrl): Product
    {
        if ($image !== null) {
            $data['image_url'] = LocalImageStorage::store($image, 'products', $baseUrl);
        }

        return Product::create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data, ?UploadedFile $image, string $baseUrl): Product
    {
        if ($image !== null) {
            LocalImageStorage::deleteIfLocal($product->image_url);
            $data['image_url'] = LocalImageStorage::store($image, 'products', $baseUrl);
        }

        $product->update($data);

        return $product;
    }

    public function delete(Product $product): void
    {
        $imageUrl = $product->image_url;

        $product->delete();

        LocalImageStorage::deleteIfLocal($imageUrl);
    }
}
