<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;

class BusinessSeeder extends Seeder
{
    /**
     * Seed the businesses table.
     */
    public function run(): void
    {
        $user = User::query()->first() ?? User::factory()->create();
        $categories = Business::CATEGORIES;
        $states = ['AL', 'CA', 'FL', 'GA', 'IL', 'MI', 'NC', 'NY', 'OH', 'PA', 'TX', 'VA'];

        foreach (range(1, 10) as $index) {
            $city = fake()->city();
            $state = fake()->randomElement($states);

            $business = new Business([
                'user_id' => $user->id,
                'name' => fake()->unique()->company(),
                'category' => fake()->randomElement($categories),
                'location' => "{$city}, {$state}",
                'city' => $city,
                'state' => $state,
                'address' => fake()->streetAddress(),
                'zip' => fake()->postcode(),
                'phone' => fake()->phoneNumber(),
                'website' => fake()->url(),
                'facebook_url' => fake()->url(),
                'instagram_url' => fake()->url(),
                'x_url' => fake()->url(),
                'tiktok_url' => fake()->url(),
                'description' => fake()->paragraph(),
                'featured' => $index <= 2,
                'is_verified' => fake()->boolean(),
                'tags' => fake()->words(3),
                'free_parking' => fake()->boolean(),
            ]);
            $business->forceFill(['is_seeded' => true])->save();
        }
    }
}
