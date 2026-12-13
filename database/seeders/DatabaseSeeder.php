<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => 'password']
        );

        $owner = User::firstOrCreate(
            ['email' => 'owner@cofecup.test'],
            ['name' => 'Marco Reyes', 'password' => 'password']
        );

        User::firstOrCreate(
            ['email' => 'customer@cofecup.test'],
            ['name' => 'Clara Santos', 'password' => 'password']
        );

        $shops = [
            [
                'name' => 'Kape Distrito',
                'description' => 'Small-batch Benguet pour-overs, dirty horchata, and warm sourdough pastries in the heart of Intramuros.',
                'phone' => '+63 917 555 0101',
                'email' => 'hello@kapedistrito.test',
                'city' => 'Manila',
                'address' => '42 Real St, Intramuros',
                'products' => [
                    ['name' => 'Spanish Latte', 'description' => 'Double espresso over velvety condensed milk and oat milk.', 'price' => 165.00],
                    ['name' => 'Dirty Horchata', 'description' => 'Spiced rice milk topped with a bold single-origin espresso shot.', 'price' => 175.00],
                    ['name' => 'Benguet Pour Over', 'description' => 'Washed Arabica brewed clean with notes of cacao and citrus.', 'price' => 145.00],
                    ['name' => 'Burnt Basque Cheesecake', 'description' => 'Creamy caramelized crust cheesecake slice.', 'price' => 195.00],
                ],
            ],
            [
                'name' => 'Roast & Ritual',
                'description' => 'Neighborhood espresso bar crafting ceremonial matcha, cold brew tonics, and butter croissants daily.',
                'phone' => '+63 917 555 0202',
                'email' => 'brew@roastandritual.test',
                'city' => 'Cebu',
                'address' => '18 Paseo Saturnino, Banilad',
                'products' => [
                    ['name' => 'Iced Oat Matcha', 'description' => 'Uji ceremonial grade matcha whisked over chilled oat milk.', 'price' => 185.00],
                    ['name' => 'Espresso Tonic', 'description' => 'Bright Ethiopian espresso layered over craft tonic and orange peel.', 'price' => 160.00],
                    ['name' => 'Flat White', 'description' => 'Rich ristretto double shot with silky microfoam.', 'price' => 140.00],
                    ['name' => 'Almond Croissant', 'description' => 'Twice-baked flaky croissant filled with toasted almond frangipane.', 'price' => 155.00],
                ],
            ],
            [
                'name' => 'Solana Espresso Bar',
                'description' => 'Sunlit specialty roastery offering house-made sea salt cream lattes and seasonal single-origin flights.',
                'phone' => '+63 917 555 0303',
                'email' => 'team@solanaespresso.test',
                'city' => 'Makati',
                'address' => '108 Rada St, Legazpi Village',
                'products' => [
                    ['name' => 'Sea Salt Caramel Latte', 'description' => 'Signature espresso balanced with salted house caramel cream.', 'price' => 180.00],
                    ['name' => 'Cold Brew Reserve', 'description' => '18-hour slow-steeped dark roast served over crystal ice.', 'price' => 150.00],
                    ['name' => 'Cortado', 'description' => 'Equal parts double espresso and warm steamed milk.', 'price' => 125.00],
                    ['name' => 'Cinnamon Brioche Bun', 'description' => 'Soft glazed brioche swirled with Ceylon cinnamon butter.', 'price' => 135.00],
                    ['name' => 'Matcha Cream Puff', 'description' => 'Crisp choux pastry piped with roasted matcha custard.', 'price' => 145.00],
                ],
            ],
        ];

        foreach ($shops as $shopData) {
            $products = $shopData['products'];
            unset($shopData['products']);

            $shop = $owner->coffeeShops()->firstOrCreate(
                ['name' => $shopData['name']],
                $shopData
            );

            foreach ($products as $productData) {
                $shop->products()->firstOrCreate(
                    ['name' => $productData['name']],
                    $productData
                );
            }
        }
    }
}
