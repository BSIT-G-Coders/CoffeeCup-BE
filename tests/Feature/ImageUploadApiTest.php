<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function extractPublicRelativePath(string $url): string
{
    return ltrim((string) str($url)->after('/storage/'), '/');
}

it('uploads replaces and deletes local images for coffee shops', function () {
    Storage::fake('public');
    actingAsUser();

    $firstImage = UploadedFile::fake()->image('shop-cover.jpg', 800, 450);

    $createResponse = $this->post('/api/coffee-shops', [
        'name' => 'Local Roastery',
        'description' => 'Fresh beans daily.',
        'city' => 'Manila',
        'address' => '10 Mabini St',
        'image' => $firstImage,
    ], ['Accept' => 'application/json'])->assertCreated();

    $shopId = $createResponse->json('id');
    $firstUrl = $createResponse->json('image_url');
    $firstPath = extractPublicRelativePath($firstUrl);

    expect($firstPath)->toStartWith('coffee-shops/');
    Storage::disk('public')->assertExists($firstPath);

    $secondImage = UploadedFile::fake()->image('shop-cover-v2.png', 800, 450);

    $updateResponse = $this->post("/api/coffee-shops/{$shopId}", [
        '_method' => 'PUT',
        'name' => 'Local Roastery',
        'description' => 'Updated beans daily.',
        'city' => 'Manila',
        'address' => '10 Mabini St',
        'image' => $secondImage,
    ], ['Accept' => 'application/json'])->assertOk();

    $secondPath = extractPublicRelativePath($updateResponse->json('image_url'));

    expect($secondPath)->toStartWith('coffee-shops/')
        ->and($secondPath)->not->toBe($firstPath);

    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($secondPath);

    $productImage = UploadedFile::fake()->image('latte.jpg', 400, 400);
    $productResponse = $this->post('/api/products', [
        'name' => 'House Latte',
        'price' => 150,
        'coffee_shop_id' => $shopId,
        'image' => $productImage,
    ], ['Accept' => 'application/json'])->assertCreated();

    $productPath = extractPublicRelativePath($productResponse->json('image_url'));
    Storage::disk('public')->assertExists($productPath);

    $this->deleteJson("/api/coffee-shops/{$shopId}")->assertNoContent();

    Storage::disk('public')->assertMissing($secondPath);
    Storage::disk('public')->assertMissing($productPath);
});

it('uploads replaces and deletes local images for products and rejects invalid files', function () {
    Storage::fake('public');
    $owner = actingAsUser();
    $shop = createShop($owner);

    $badFile = UploadedFile::fake()->create('notes.txt', 10, 'text/plain');
    $this->post('/api/products', [
        'name' => 'Bad Image Product',
        'price' => 120,
        'coffee_shop_id' => $shop->id,
        'image' => $badFile,
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $firstImage = UploadedFile::fake()->image('espresso.png', 400, 400);
    $createResponse = $this->post('/api/products', [
        'name' => 'Espresso',
        'price' => 120,
        'coffee_shop_id' => $shop->id,
        'image' => $firstImage,
    ], ['Accept' => 'application/json'])->assertCreated();

    $productId = $createResponse->json('id');
    $firstPath = extractPublicRelativePath($createResponse->json('image_url'));
    Storage::disk('public')->assertExists($firstPath);

    $secondImage = UploadedFile::fake()->image('espresso-new.webp', 400, 400);
    $updateResponse = $this->post("/api/products/{$productId}", [
        '_method' => 'PUT',
        'name' => 'Espresso Double',
        'price' => 140,
        'coffee_shop_id' => $shop->id,
        'image' => $secondImage,
    ], ['Accept' => 'application/json'])->assertOk();

    $secondPath = extractPublicRelativePath($updateResponse->json('image_url'));
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($secondPath);

    $this->deleteJson("/api/products/{$productId}")->assertNoContent();
    Storage::disk('public')->assertMissing($secondPath);
});
