<?php

use App\Models\User;

it('publicly lists all coffee shops with their products without exposing owner info', function () {
    $ownerA = User::factory()->create(['email' => 'ownerA@test.com']);
    $ownerB = User::factory()->create(['email' => 'ownerB@test.com']);

    $shopA = createShop($ownerA, ['name' => 'Kape Distrito', 'city' => 'Manila']);
    $shopB = createShop($ownerB, ['name' => 'Roast & Ritual', 'city' => 'Cebu']);

    $latte = createProduct($shopA, ['name' => 'Spanish Latte', 'price' => 165.00]);
    createProduct($shopB, ['name' => 'Matcha Tonic', 'price' => 180.00]);

    $response = $this->getJson('/api/feed/coffee-shops')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.user');

    $ids = collect($response->json('data'))->pluck('id')->all();
    expect($ids)->toContain($shopA->id, $shopB->id);

    $shopAData = collect($response->json('data'))->firstWhere('id', $shopA->id);
    expect($shopAData['products_count'])->toBe(1)
        ->and($shopAData['products'][0]['id'])->toBe($latte->id);
});

it('filters the public feed by city and search query across shops and products', function () {
    $owner = User::factory()->create();

    $manilaShop = createShop($owner, ['name' => 'Kape Distrito', 'city' => 'Manila']);
    $cebuShop = createShop($owner, ['name' => 'Roast & Ritual', 'city' => 'Cebu']);

    createProduct($manilaShop, ['name' => 'Dirty Horchata']);
    createProduct($cebuShop, ['name' => 'Iced Oat Matcha']);

    $this->getJson('/api/feed/coffee-shops?city=manila')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $manilaShop->id);

    $this->getJson('/api/feed/coffee-shops?search=matcha')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $cebuShop->id);

    $this->getJson('/api/feed/coffee-shops?search=distrito')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $manilaShop->id);
});

it('shows a single public coffee shop with its products and returns 404 for missing shop', function () {
    $owner = User::factory()->create();
    $shop = createShop($owner, ['name' => 'Solana Espresso']);
    $espresso = createProduct($shop, ['name' => 'Cortado']);

    $this->getJson("/api/feed/coffee-shops/{$shop->id}")
        ->assertOk()
        ->assertJsonPath('id', $shop->id)
        ->assertJsonPath('products_count', 1)
        ->assertJsonPath('products.0.id', $espresso->id)
        ->assertJsonMissingPath('user');

    $this->getJson('/api/feed/coffee-shops/999999')->assertNotFound();
});
