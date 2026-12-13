<?php

namespace App\Services;

use App\Models\CoffeeShops;
use App\Models\User;
use App\Support\LocalImageStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;

class CoffeeShopService
{
    /**
     * @return LengthAwarePaginator<int, CoffeeShops>
     */
    public function listForOwner(User $user, int $perPage = 10): LengthAwarePaginator
    {
        return CoffeeShops::where('user_id', $user->id)->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data, ?UploadedFile $image, string $baseUrl): CoffeeShops
    {
        if ($image !== null) {
            $data['image_url'] = LocalImageStorage::store($image, 'coffee-shops', $baseUrl);
        }

        return $user->coffeeShops()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CoffeeShops $coffeeShop, array $data, ?UploadedFile $image, string $baseUrl): CoffeeShops
    {
        if ($image !== null) {
            LocalImageStorage::deleteIfLocal($coffeeShop->image_url);
            $data['image_url'] = LocalImageStorage::store($image, 'coffee-shops', $baseUrl);
        }

        $coffeeShop->update($data);

        return $coffeeShop;
    }

    public function delete(CoffeeShops $coffeeShop): void
    {
        $shopImageUrl = $coffeeShop->image_url;
        $productImageUrls = $coffeeShop->products()->pluck('image_url')->all();

        $coffeeShop->delete();

        LocalImageStorage::deleteIfLocal($shopImageUrl);

        foreach ($productImageUrls as $productImageUrl) {
            LocalImageStorage::deleteIfLocal($productImageUrl);
        }
    }
}
