<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

it('requires authentication for customer and coffee shop order endpoints', function () {
    $owner = User::factory()->create();
    $customer = User::factory()->create();
    $shop = createShop($owner);
    $order = createOrder($customer, $shop);

    $this->getJson('/api/orders')->assertUnauthorized();
    $this->getJson('/api/orders/summary')->assertUnauthorized();
    $this->postJson('/api/orders/preview', [])->assertUnauthorized();
    $this->postJson('/api/orders', [])->assertUnauthorized();
    $this->getJson("/api/orders/{$order->id}")->assertUnauthorized();
    $this->patchJson("/api/orders/{$order->id}/cancel")->assertUnauthorized();
    $this->postJson("/api/orders/{$order->id}/reorder")->assertUnauthorized();
    $this->getJson("/api/coffee-shops/{$shop->id}/orders")->assertUnauthorized();
    $this->getJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}")->assertUnauthorized();
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", [])->assertUnauthorized();
});

it('returns 200 with empty data when the customer has no orders', function () {
    actingAsUser();

    $this->getJson('/api/orders')
        ->assertOk()
        ->assertJsonPath('data', []);
});

it('lists only the authenticated customer own orders and supports filtering', function () {
    $customer = actingAsUser();
    $otherCustomer = User::factory()->create();
    $shopOwner = User::factory()->create();

    $shopA = createShop($shopOwner, ['name' => 'Cafe Alpha']);
    $shopB = createShop($shopOwner, ['name' => 'Cafe Beta']);
    $customersOwnShop = createShop($customer, ['name' => 'Customer Owned Cafe']);

    $ownPendingOrder = createOrder($customer, $shopA, [], ['status' => OrderStatus::Pending]);
    $ownReadyOrder = createOrder($customer, $shopB, [], ['status' => OrderStatus::Ready]);

    // Order placed by another customer at a shop owned by $customer must NOT appear in $customer's /api/orders
    createOrder($otherCustomer, $customersOwnShop, [], ['status' => OrderStatus::Pending]);
    createOrder($otherCustomer, $shopA, [], ['status' => OrderStatus::Pending]);

    $this->getJson('/api/orders')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $ownReadyOrder->id)
        ->assertJsonPath('data.1.id', $ownPendingOrder->id);

    $this->getJson('/api/orders?status=ready')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownReadyOrder->id);

    $this->getJson("/api/orders?coffee_shop_id={$shopA->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownPendingOrder->id);

    $this->getJson('/api/orders?status=invalid')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');
});

it('allows a customer to place a multi-product order for a coffee shop and calculates totals on the server', function () {
    $owner = User::factory()->create();
    $shop = createShop($owner, ['name' => 'Roast House']);
    $espresso = createProduct($shop, ['name' => 'Espresso', 'price' => 120.50]);
    $croissant = createProduct($shop, ['name' => 'Butter Croissant', 'price' => 95.25]);

    $customer = actingAsUser();
    $otherUser = User::factory()->create();

    $response = $this->postJson('/api/orders', [
        'coffee_shop_id' => $shop->id,
        'notes' => 'Less ice on the side please.',
        'status' => 'completed',
        'total_amount' => 1.00,
        'user_id' => $otherUser->id,
        'order_number' => 'FAKE-ORDER-999',
        'items' => [
            ['product_id' => $espresso->id, 'quantity' => 2],
            ['product_id' => $croissant->id, 'quantity' => 3],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('user_id', $customer->id)
        ->assertJsonPath('coffee_shop_id', $shop->id)
        ->assertJsonPath('status', 'pending')
        ->assertJsonPath('total_amount', '526.75')
        ->assertJsonPath('notes', 'Less ice on the side please.')
        ->assertJsonPath('coffee_shop.id', $shop->id)
        ->assertJsonCount(2, 'items');

    $orderId = $response->json('id');
    $order = Order::findOrFail($orderId);

    expect($order->order_number)->toStartWith('ORD-')
        ->and($order->order_number)->not->toBe('FAKE-ORDER-999')
        ->and($order->user_id)->toBe($customer->id)
        ->and($order->status)->toBe(OrderStatus::Pending)
        ->and($order->total_amount)->toBe('526.75');

    $this->assertDatabaseHas('order_items', [
        'order_id' => $order->id,
        'product_id' => $espresso->id,
        'product_name' => 'Espresso',
        'unit_price' => '120.50',
        'quantity' => 2,
        'subtotal' => '241.00',
    ]);

    $this->assertDatabaseHas('order_items', [
        'order_id' => $order->id,
        'product_id' => $croissant->id,
        'product_name' => 'Butter Croissant',
        'unit_price' => '95.25',
        'quantity' => 3,
        'subtotal' => '285.75',
    ]);
});

it('preserves historical order item snapshots when a product is updated or deleted', function () {
    $owner = User::factory()->create();
    $shop = createShop($owner);
    $product = createProduct($shop, ['name' => 'Seasonal Matcha', 'price' => 180.00]);

    $customer = actingAsUser();

    $response = $this->postJson('/api/orders', [
        'coffee_shop_id' => $shop->id,
        'items' => [
            ['product_id' => $product->id, 'quantity' => 2],
        ],
    ])->assertCreated();

    $orderId = $response->json('id');

    $product->update([
        'name' => 'Matcha v2',
        'price' => 250.00,
    ]);
    $product->delete();

    $this->getJson("/api/orders/{$orderId}")
        ->assertOk()
        ->assertJsonPath('total_amount', '360.00')
        ->assertJsonPath('items.0.product_id', null)
        ->assertJsonPath('items.0.product_name', 'Seasonal Matcha')
        ->assertJsonPath('items.0.unit_price', '180.00')
        ->assertJsonPath('items.0.subtotal', '360.00');
});

it('validates order creation payloads and rejects mixed-shop or duplicate products', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $shopA = createShop($ownerA, ['name' => 'Shop A']);
    $shopB = createShop($ownerB, ['name' => 'Shop B']);
    $productA = createProduct($shopA, ['name' => 'Latte A']);
    $productB = createProduct($shopB, ['name' => 'Latte B']);

    actingAsUser();

    $this->postJson('/api/orders', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['coffee_shop_id', 'items']);

    $this->postJson('/api/orders', [
        'coffee_shop_id' => 'not-an-id',
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 1],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('coffee_shop_id');

    $this->postJson('/api/orders', [
        'coffee_shop_id' => 999999,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 1],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('coffee_shop_id');

    $this->postJson('/api/orders', [
        'coffee_shop_id' => $shopA->id,
        'items' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors('items');

    $this->postJson('/api/orders', [
        'coffee_shop_id' => $shopA->id,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 0],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');

    $this->postJson('/api/orders', [
        'coffee_shop_id' => $shopA->id,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 101],
        ],
    ])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');

    $this->postJson('/api/orders', [
        'coffee_shop_id' => $shopA->id,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 1],
            ['product_id' => $productA->id, 'quantity' => 2],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'items.0.product_id' => 'Duplicate products are not allowed in the same order.',
            'items.1.product_id' => 'Duplicate products are not allowed in the same order.',
        ]);

    $this->postJson('/api/orders', [
        'coffee_shop_id' => $shopA->id,
        'items' => [
            ['product_id' => $productB->id, 'quantity' => 1],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'items.0.product_id' => 'Each selected product must belong to the chosen coffee shop.',
        ]);
});

it('shows an order only to the customer who placed it or the coffee shop owner', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $customer = User::factory()->create();
    $outsider = User::factory()->create();

    $shop = createShop($owner);
    createShop($otherOwner, ['name' => 'Another Shop']);
    $order = createOrder($customer, $shop);

    actingAsUser($customer);
    $this->getJson("/api/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('id', $order->id);

    actingAsUser($owner);
    $this->getJson("/api/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('id', $order->id);

    actingAsUser($otherOwner);
    $this->getJson("/api/orders/{$order->id}")->assertForbidden();

    actingAsUser($outsider);
    $this->getJson("/api/orders/{$order->id}")->assertForbidden();
});

it('allows a customer to cancel only their own pending order', function () {
    $owner = User::factory()->create();
    $customer = User::factory()->create();
    $otherUser = User::factory()->create();
    $shop = createShop($owner);

    $pendingOrder = createOrder($customer, $shop, [], ['status' => OrderStatus::Pending]);
    $preparingOrder = createOrder($customer, $shop, [], ['status' => OrderStatus::Preparing]);
    $readyOrder = createOrder($customer, $shop, [], ['status' => OrderStatus::Ready]);
    $completedOrder = createOrder($customer, $shop, [], ['status' => OrderStatus::Completed]);

    actingAsUser($otherUser);
    $this->patchJson("/api/orders/{$pendingOrder->id}/cancel")->assertForbidden();

    actingAsUser($owner);
    $this->patchJson("/api/orders/{$pendingOrder->id}/cancel")->assertForbidden();

    actingAsUser($customer);
    $this->patchJson("/api/orders/{$pendingOrder->id}/cancel")
        ->assertOk()
        ->assertJsonPath('status', 'cancelled');

    $this->patchJson("/api/orders/{$pendingOrder->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->patchJson("/api/orders/{$preparingOrder->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->patchJson("/api/orders/{$readyOrder->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->patchJson("/api/orders/{$completedOrder->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');
});

it('isolates coffee shop orders strictly to the owning shop', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $customer = User::factory()->create();

    $shopA = createShop($owner, ['name' => 'Owner Shop A']);
    $shopB = createShop($owner, ['name' => 'Owner Shop B']);
    $otherShop = createShop($otherOwner, ['name' => 'Other Owner Shop']);

    $orderA1 = createOrder($customer, $shopA, [], ['status' => OrderStatus::Pending]);
    $orderA2 = createOrder($customer, $shopA, [], ['status' => OrderStatus::Preparing]);
    $orderB = createOrder($customer, $shopB, [], ['status' => OrderStatus::Pending]);
    $orderOther = createOrder($customer, $otherShop, [], ['status' => OrderStatus::Pending]);

    actingAsUser($owner);

    $this->getJson("/api/coffee-shops/{$shopA->id}/orders")
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $orderA2->id)
        ->assertJsonPath('data.1.id', $orderA1->id);

    $this->getJson("/api/coffee-shops/{$shopA->id}/orders?status=preparing")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $orderA2->id);

    $this->getJson("/api/coffee-shops/{$shopA->id}/orders?status=bad-status")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->getJson("/api/coffee-shops/{$shopB->id}/orders")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $orderB->id);

    $this->getJson("/api/coffee-shops/{$shopA->id}/orders/{$orderA1->id}")
        ->assertOk()
        ->assertJsonPath('id', $orderA1->id)
        ->assertJsonPath('user.id', $customer->id);

    // Order belongs to Shop B, so accessing it under Shop A must return 404
    $this->getJson("/api/coffee-shops/{$shopA->id}/orders/{$orderB->id}")->assertNotFound();

    // Owner cannot access another owner's coffee shop orders
    $this->getJson("/api/coffee-shops/{$otherShop->id}/orders")->assertForbidden();
    $this->getJson("/api/coffee-shops/{$otherShop->id}/orders/{$orderOther->id}")->assertForbidden();

    // Customer cannot access shop orders endpoint
    actingAsUser($customer);
    $this->getJson("/api/coffee-shops/{$shopA->id}/orders")->assertForbidden();
    $this->getJson("/api/coffee-shops/{$shopA->id}/orders/{$orderA1->id}")->assertForbidden();
});

it('allows the coffee shop owner to advance or cancel order status and enforces valid transitions', function () {
    $owner = User::factory()->create();
    $otherOwner = User::factory()->create();
    $customer = User::factory()->create();

    $shop = createShop($owner);
    $shopB = createShop($owner, ['name' => 'Second Shop']);
    $order = createOrder($customer, $shop, [], ['status' => OrderStatus::Pending]);
    $shopBOrder = createOrder($customer, $shopB, [], ['status' => OrderStatus::Pending]);

    // Unauthorized users get 403 even with empty payload
    actingAsUser($customer);
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", [])->assertForbidden();

    actingAsUser($otherOwner);
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'preparing'])->assertForbidden();

    actingAsUser($owner);

    // Cross-shop scoped binding returns 404
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$shopBOrder->id}", ['status' => 'preparing'])
        ->assertNotFound();

    // Invalid direct jump pending -> completed
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'completed'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    // Invalid status value
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'unknown'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    // Valid progression: pending -> preparing -> ready -> completed
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'preparing'])
        ->assertOk()
        ->assertJsonPath('status', 'preparing');

    // Backwards transition ready/preparing check
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'ready'])
        ->assertOk()
        ->assertJsonPath('status', 'ready');

    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'preparing'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'completed'])
        ->assertOk()
        ->assertJsonPath('status', 'completed');

    // Terminal state cannot transition
    $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$order->id}", ['status' => 'cancelled'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');

    // Shop owner can cancel from pending, preparing, and ready
    foreach ([OrderStatus::Pending, OrderStatus::Preparing, OrderStatus::Ready] as $status) {
        $cancellableOrder = createOrder($customer, $shop, [], ['status' => $status]);

        $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$cancellableOrder->id}", ['status' => 'cancelled'])
            ->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $this->patchJson("/api/coffee-shops/{$shop->id}/orders/{$cancellableOrder->id}", ['status' => 'preparing'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }
});

it('previews an order checkout with authoritative totals, prep estimate, and parsed pickup notes without creating a record', function () {
    $owner = User::factory()->create();
    $shop = createShop($owner, ['name' => 'Roast House']);
    $espresso = createProduct($shop, ['name' => 'Espresso', 'price' => 120.50]);
    $croissant = createProduct($shop, ['name' => 'Butter Croissant', 'price' => 95.25]);

    actingAsUser();

    $this->postJson('/api/orders/preview', [
        'coffee_shop_id' => $shop->id,
        'notes' => '[Pickup in 15 mins] Less ice, Oat milk',
        'items' => [
            ['product_id' => $espresso->id, 'quantity' => 2],
            ['product_id' => $croissant->id, 'quantity' => 3],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('coffee_shop_id', $shop->id)
        ->assertJsonPath('item_count', 5)
        ->assertJsonPath('subtotal_amount', '526.75')
        ->assertJsonPath('pickup_fee', '0.00')
        ->assertJsonPath('total_amount', '526.75')
        ->assertJsonPath('estimated_prep_minutes.min', 12)
        ->assertJsonPath('estimated_prep_minutes.max', 16)
        ->assertJsonPath('pickup_window', 'Pickup in 15 mins')
        ->assertJsonPath('barista_notes', 'Less ice, Oat milk')
        ->assertJsonPath('notes', '[Pickup in 15 mins] Less ice, Oat milk')
        ->assertJsonCount(2, 'items')
        ->assertJsonPath('items.0.subtotal', '241.00')
        ->assertJsonPath('items.1.subtotal', '285.75');

    expect(Order::count())->toBe(0);

    $this->postJson('/api/orders/preview', [
        'coffee_shop_id' => $shop->id,
        'notes' => 'Oat milk',
        'items' => [
            ['product_id' => $espresso->id, 'quantity' => 1],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('estimated_prep_minutes.min', 4)
        ->assertJsonPath('estimated_prep_minutes.max', 8)
        ->assertJsonPath('pickup_window', null)
        ->assertJsonPath('barista_notes', 'Oat milk');

    $this->postJson('/api/orders/preview', [
        'coffee_shop_id' => $shop->id,
        'notes' => '   ',
        'items' => [
            ['product_id' => $espresso->id, 'quantity' => 1],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('pickup_window', null)
        ->assertJsonPath('barista_notes', null)
        ->assertJsonPath('notes', null);
});

it('validates checkout preview payloads and rejects notes over 1000 characters', function () {
    $ownerA = User::factory()->create();
    $ownerB = User::factory()->create();
    $shopA = createShop($ownerA, ['name' => 'Shop A']);
    $shopB = createShop($ownerB, ['name' => 'Shop B']);
    $productA = createProduct($shopA, ['name' => 'Latte A']);
    $productB = createProduct($shopB, ['name' => 'Latte B']);

    actingAsUser();

    $this->postJson('/api/orders/preview', [
        'coffee_shop_id' => $shopA->id,
        'items' => [
            ['product_id' => $productB->id, 'quantity' => 1],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'items.0.product_id' => 'Each selected product must belong to the chosen coffee shop.',
        ]);

    $this->postJson('/api/orders/preview', [
        'coffee_shop_id' => $shopA->id,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 1],
            ['product_id' => $productA->id, 'quantity' => 2],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'items.0.product_id' => 'Duplicate products are not allowed in the same order.',
            'items.1.product_id' => 'Duplicate products are not allowed in the same order.',
        ]);

    $tooLongNotes = str_repeat('a', 1001);

    $this->postJson('/api/orders/preview', [
        'coffee_shop_id' => $shopA->id,
        'notes' => $tooLongNotes,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 1],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('notes');

    $this->postJson('/api/orders', [
        'coffee_shop_id' => $shopA->id,
        'notes' => $tooLongNotes,
        'items' => [
            ['product_id' => $productA->id, 'quantity' => 1],
        ],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('notes');
});

it('searches customer orders by order number, shop name, or drink name', function () {
    $customer = actingAsUser();
    $otherCustomer = User::factory()->create();
    $owner = User::factory()->create();

    $shopAlpha = createShop($owner, ['name' => 'Kape Distrito']);
    $shopBeta = createShop($owner, ['name' => 'Yardstick Coffee']);

    $latte = createProduct($shopAlpha, ['name' => 'Spanish Latte', 'price' => 150.00]);
    $matcha = createProduct($shopBeta, ['name' => 'Matcha Cloud', 'price' => 170.00]);

    $orderOne = createOrder($customer, $shopAlpha, [['product' => $latte, 'quantity' => 1]]);
    $orderTwo = createOrder($customer, $shopBeta, [['product' => $matcha, 'quantity' => 1]]);
    createOrder($otherCustomer, $shopAlpha, [['product' => $latte, 'quantity' => 1]]);

    $this->getJson("/api/orders?search={$orderOne->order_number}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $orderOne->id);

    $this->getJson('/api/orders?search=distrito')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $orderOne->id);

    $this->getJson('/api/orders?search=matcha')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $orderTwo->id);
});

it('returns accurate customer order summary stats excluding cancelled orders and other users', function () {
    $customer = actingAsUser();
    $otherCustomer = User::factory()->create();
    $owner = User::factory()->create();
    $shop = createShop($owner);

    $drinkA = createProduct($shop, ['name' => 'Espresso', 'price' => 120.00]);
    $drinkB = createProduct($shop, ['name' => 'Flat White', 'price' => 150.50]);

    createOrder($customer, $shop, [['product' => $drinkA, 'quantity' => 1]], ['status' => OrderStatus::Pending]);
    createOrder($customer, $shop, [['product' => $drinkB, 'quantity' => 1]], ['status' => OrderStatus::Ready]);
    createOrder($customer, $shop, [['product' => $drinkA, 'quantity' => 2]], ['status' => OrderStatus::Completed]);
    createOrder($customer, $shop, [['product' => $drinkB, 'quantity' => 3]], ['status' => OrderStatus::Cancelled]);

    // Other user's orders must not affect $customer's summary.
    createOrder($otherCustomer, $shop, [['product' => $drinkB, 'quantity' => 5]], ['status' => OrderStatus::Completed]);

    $this->getJson('/api/orders/summary')
        ->assertOk()
        ->assertJsonPath('total_count', 4)
        ->assertJsonPath('active_count', 2)
        ->assertJsonPath('completed_count', 1)
        ->assertJsonPath('cancelled_count', 1)
        ->assertJsonPath('total_spent', '510.50');
});

it('prepares reorder payload with live prices, flags unavailable items, and enforces customer ownership', function () {
    $owner = User::factory()->create();
    $customer = User::factory()->create();
    $otherUser = User::factory()->create();
    $shop = createShop($owner, ['name' => 'Kape Distrito']);

    $americano = createProduct($shop, ['name' => 'Americano', 'price' => 120.00]);
    $pastry = createProduct($shop, ['name' => 'Seasonal Pastry', 'price' => 95.00]);

    $order = createOrder($customer, $shop, [
        ['product' => $americano, 'quantity' => 2],
        ['product' => $pastry, 'quantity' => 1],
    ]);

    $americano->update(['price' => 135.00]);
    $pastry->delete();

    actingAsUser($otherUser);
    $this->postJson("/api/orders/{$order->id}/reorder")->assertForbidden();

    actingAsUser($owner);
    $this->postJson("/api/orders/{$order->id}/reorder")->assertForbidden();

    actingAsUser($customer);
    $this->postJson("/api/orders/{$order->id}/reorder")
        ->assertOk()
        ->assertJsonPath('coffee_shop_id', $shop->id)
        ->assertJsonPath('coffee_shop_name', 'Kape Distrito')
        ->assertJsonPath('item_count', 2)
        ->assertJsonPath('total_amount', '270.00')
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.product_id', $americano->id)
        ->assertJsonPath('items.0.unit_price', '135.00')
        ->assertJsonPath('items.0.quantity', 2)
        ->assertJsonPath('items.0.subtotal', '270.00')
        ->assertJsonCount(1, 'unavailable_items')
        ->assertJsonPath('unavailable_items.0.product_name', 'Seasonal Pastry')
        ->assertJsonPath('unavailable_items.0.quantity', 1);
});
