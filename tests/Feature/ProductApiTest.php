<?php

use App\Models\User;

it('requires authentication', function () {
    $this->getJson('/api/products')->assertUnauthorized();
});

it('returns 200 with empty data when there are no products', function () {
    actingAsUser();

    $this->getJson('/api/products')
        ->assertOk()
        ->assertJsonPath('data', []);
});

it('lists only the user products with coffee shop', function () {
    $owner = actingAsUser();
    $other = User::factory()->create();

    $ownShop = createShop($owner, ['name' => 'Owner Cafe']);
    $otherShop = createShop($other, ['name' => 'Other Cafe']);

    $ownProduct = createProduct($ownShop, ['name' => 'Espresso']);
    createProduct($otherShop, ['name' => 'Secret Latte']);

    $this->getJson('/api/products')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownProduct->id)
        ->assertJsonPath('data.0.coffee_shop.id', $ownShop->id);
});

it('filters user products by coffee_shop_id', function () {
    $owner = actingAsUser();
    $shopA = createShop($owner, ['name' => 'Cafe A']);
    $shopB = createShop($owner, ['name' => 'Cafe B']);

    $productA = createProduct($shopA, ['name' => 'Latte A']);
    createProduct($shopB, ['name' => 'Latte B']);

    $this->getJson("/api/products?coffee_shop_id={$shopA->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $productA->id);
});

it('creates a product including long image urls', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);

    $this->postJson('/api/products', [
        'name' => 'Flat White',
        'price' => 150.00,
        'coffee_shop_id' => $shop->id,
        'image_url' => 'https://cdn.example.com/images/'.str_repeat('a', 300).'.png',
    ])
        ->assertCreated()
        ->assertJsonPath('name', 'Flat White');
});

it('validates product price and coffee shop id', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);

    $this->postJson('/api/products', [
        'name' => 'Expensive Coffee',
        'price' => 1000000.00,
        'coffee_shop_id' => $shop->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('price');

    $this->postJson('/api/products', [
        'name' => 'Bad Shop Id',
        'price' => 99.00,
        'coffee_shop_id' => 'not-an-id',
    ])->assertUnprocessable()->assertJsonValidationErrors('coffee_shop_id');
});

it('shows a product', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);
    $product = createProduct($shop);

    $this->getJson("/api/products/{$product->id}")
        ->assertOk()
        ->assertJsonPath('coffee_shop.id', $shop->id);
});

it('updates a product', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);
    $product = createProduct($shop);

    $this->putJson("/api/products/{$product->id}", [
        'name' => 'Nitro Cold Brew',
        'price' => 165.00,
        'coffee_shop_id' => $shop->id,
    ])
        ->assertOk()
        ->assertJsonPath('name', 'Nitro Cold Brew');
});

it('deletes a product', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);
    $product = createProduct($shop);

    $this->deleteJson("/api/products/{$product->id}")->assertNoContent();

    $this->assertDatabaseMissing('products', ['id' => $product->id]);
});

it('blocks another user from viewing creating updating hijacking or deleting a product', function () {
    $owner = User::factory()->create();
    $ownerShop = createShop($owner, ['name' => 'Owner Cafe']);
    $product = createProduct($ownerShop, ['name' => 'Original Cortado']);

    $attacker = actingAsUser();
    $attackerShop = createShop($attacker, ['name' => 'Attacker Cafe']);

    $this->getJson("/api/products/{$product->id}")->assertForbidden();

    $this->postJson('/api/products', [
        'name' => 'Hijack Create',
        'price' => 99.00,
        'coffee_shop_id' => $ownerShop->id,
    ])->assertForbidden();

    $this->putJson("/api/products/{$product->id}", [
        'name' => 'Stolen Cortado',
        'price' => 1.00,
        'coffee_shop_id' => $attackerShop->id,
    ])->assertForbidden();

    $this->putJson("/api/products/{$product->id}", [])->assertForbidden();
    $this->deleteJson("/api/products/{$product->id}")->assertForbidden();

    $product->refresh();
    expect($product->name)->toBe('Original Cortado')
        ->and($product->coffee_shop_id)->toBe($ownerShop->id);
});
