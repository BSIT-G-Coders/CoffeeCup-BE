<?php

namespace App\Services;

use App\Models\CoffeeShops;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class FeedService
{
    /**
     * @return LengthAwarePaginator<int, CoffeeShops>
     */
    public function listCoffeeShops(?string $search = null, ?string $city = null, int $perPage = 15): LengthAwarePaginator
    {
        $normalizedSearch = trim((string) $search);
        $normalizedCity = trim((string) $city);

        return CoffeeShops::with(['products' => fn ($query) => $query->latest('id')])
            ->withCount('products')
            ->when(
                $normalizedCity !== '',
                fn ($query) => $query->whereRaw('LOWER(city) = ?', [mb_strtolower($normalizedCity)])
            )
            ->when(
                $normalizedSearch !== '',
                function ($query) use ($normalizedSearch): void {
                    $term = '%'.mb_strtolower($normalizedSearch).'%';

                    $query->where(function ($subQuery) use ($term): void {
                        $subQuery->whereRaw('LOWER(name) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(city) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(address) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(description) LIKE ?', [$term])
                            ->orWhereHas(
                                'products',
                                fn ($productQuery) => $productQuery->whereRaw('LOWER(name) LIKE ?', [$term])
                            );
                    });
                }
            )
            ->latest('id')
            ->paginate($perPage);
    }

    public function getCoffeeShop(CoffeeShops $coffeeShop): CoffeeShops
    {
        return $coffeeShop->load(['products' => fn ($query) => $query->latest('id')])
            ->loadCount('products');
    }
}
