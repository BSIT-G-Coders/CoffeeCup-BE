<?php

use App\Models\User;

it('requires authentication', function () {
    $this->getJson('/api/coffee-shops')->assertUnauthorized();
});

it('lists only the user coffee shops', function () {
    $owner = actingAsUser();
    $other = User::factory()->create();

    $ownShop = createShop($owner, ['name' => 'Owner Shop']);
    createShop($other, ['name' => 'Other Shop']);

    $this->getJson('/api/coffee-shops')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownShop->id)
        ->assertJsonMissingPath('data.0.user');
});

it('creates a coffee shop including long descriptions', function () {
    actingAsUser();

    $longDescription = trim(str_repeat('Freshly roasted single origin beans. ', 15));

    $this->postJson('/api/coffee-shops', [
        'name' => 'Roast House',
        'description' => $longDescription,
        'city' => 'Manila',
        'address' => '123 Bean St',
    ])
        ->assertCreated()
        ->assertJsonPath('description', $longDescription);
});

it('shows a coffee shop', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);

    $this->getJson("/api/coffee-shops/{$shop->id}")
        ->assertOk()
        ->assertJsonPath('id', $shop->id);
});

it('updates a coffee shop', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);

    $this->putJson("/api/coffee-shops/{$shop->id}", [
        'name' => 'Updated Roast House',
        'description' => 'Updated bar.',
        'city' => 'Manila',
        'address' => '123 Bean St',
    ])
        ->assertOk()
        ->assertJsonPath('name', 'Updated Roast House');
});

it('deletes a coffee shop', function () {
    $owner = actingAsUser();
    $shop = createShop($owner);

    $this->deleteJson("/api/coffee-shops/{$shop->id}")->assertNoContent();

    $this->assertDatabaseMissing('coffee_shops', ['id' => $shop->id]);
});

it('blocks another user from viewing updating or deleting a coffee shop', function () {
    $owner = User::factory()->create();
    $shop = createShop($owner);

    actingAsUser();

    $this->getJson("/api/coffee-shops/{$shop->id}")->assertForbidden();
    $this->putJson("/api/coffee-shops/{$shop->id}", [])->assertForbidden();
    $this->deleteJson("/api/coffee-shops/{$shop->id}")->assertForbidden();
});
