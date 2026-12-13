<?php

use App\Enums\OrderStatus;
use App\Models\CoffeeShops;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function actingAsUser(?User $user = null): User
{
    $user ??= User::factory()->create();
    Sanctum::actingAs($user);

    return $user;
}

function createShop(User $user, array $overrides = []): CoffeeShops
{
    return $user->coffeeShops()->create(array_merge([
        'name' => 'Roast House',
        'description' => 'Specialty pour-over bar.',
        'phone' => '555-0100',
        'email' => 'hello@roasthouse.test',
        'website' => 'https://roasthouse.test',
        'image_url' => 'https://roasthouse.test/logo.png',
        'city' => 'Manila',
        'address' => '123 Bean St',
    ], $overrides));
}

function createProduct(CoffeeShops $shop, array $overrides = []): Product
{
    return $shop->products()->create(array_merge([
        'name' => 'Espresso',
        'description' => 'Double shot espresso.',
        'price' => 120.50,
    ], $overrides));
}

/**
 * @param  array<int, array{product: Product, quantity?: int}>  $items
 * @param  array<string, mixed>  $overrides
 */
function createOrder(User $customer, CoffeeShops $shop, array $items = [], array $overrides = []): Order
{
    if ($items === []) {
        $product = createProduct($shop);
        $items = [
            ['product' => $product, 'quantity' => 1],
        ];
    }

    $totalCents = 0;
    $itemRows = [];

    foreach ($items as $item) {
        $product = $item['product'];
        $quantity = $item['quantity'] ?? 1;
        $unitPriceCents = (int) round((float) $product->price * 100);
        $subtotalCents = $unitPriceCents * $quantity;
        $totalCents += $subtotalCents;

        $itemRows[] = [
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
            'quantity' => $quantity,
            'subtotal' => number_format($subtotalCents / 100, 2, '.', ''),
        ];
    }

    $order = Order::create(array_merge([
        'order_number' => Order::generateOrderNumber(),
        'user_id' => $customer->id,
        'coffee_shop_id' => $shop->id,
        'status' => OrderStatus::Pending,
        'total_amount' => number_format($totalCents / 100, 2, '.', ''),
        'notes' => null,
    ], $overrides));

    $order->items()->createMany($itemRows);

    return $order->load(['coffeeShop', 'items.product']);
}
