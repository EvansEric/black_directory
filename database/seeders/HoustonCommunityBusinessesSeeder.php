<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HoustonCommunityBusinessesSeeder extends Seeder
{
    public function run(): void
    {
        $custodian = User::query()
            ->where('is_admin', true)
            ->where('is_super_admin', true)
            ->where('is_active', true)
            ->sole();

        // Ownership sources: https://houston.com/food-dining/black-owned-restaurants-in-houston
        // and https://www.blackexcellence.com/best-black-owned-restaurants-houston/
        // Coordinates: OpenStreetMap contributors (https://www.openstreetmap.org/copyright)
        // and the US Census Geocoder.
        $businesses = [
            [
                'name' => 'The Breakfast Klub',
                'address' => '3711 Travis St',
                'zip' => '77002',
                'latitude' => 29.7384699,
                'longitude' => -95.3804267,
                'website' => 'https://thebreakfastklub.com',
                'description' => 'A Midtown restaurant serving breakfast and lunch, including wings and waffles and catfish and grits.',
            ],
            [
                'name' => "Lucille's",
                'address' => '5512 La Branch St',
                'zip' => '77004',
                'latitude' => 29.7238353,
                'longitude' => -95.3851514,
                'website' => 'https://lucilleshouston.com',
                'description' => 'A Museum District restaurant serving Southern cuisine.',
            ],
            [
                'name' => 'ChòpnBlọk',
                'address' => '507 Westheimer Rd',
                'zip' => '77006',
                'latitude' => 29.7441801,
                'longitude' => -95.3875327,
                'website' => 'https://chopnblok.co',
                'description' => 'A Montrose restaurant serving West African-inspired food and drinks.',
            ],
            [
                'name' => "Gatlin's BBQ",
                'address' => '3510 Ella Blvd',
                'zip' => '77018',
                'latitude' => 29.8201364,
                'longitude' => -95.4290722,
                'website' => 'https://gatlinsbbq.com',
                'description' => 'A family-run Houston barbecue restaurant serving smoked meats and Southern sides.',
            ],
            [
                'name' => 'Confessions',
                'address' => '3200 Kirby Dr',
                'address_unit' => 'Suite 2A',
                'zip' => '77098',
                'latitude' => 29.7351714,
                'longitude' => -95.4193639,
                'website' => 'https://www.confessionstx.com',
                'description' => 'A Southern-inspired restaurant and lounge in Upper Kirby.',
            ],
            [
                'name' => "Frenchy's Chicken",
                'address' => '3602 Scott St',
                'zip' => '77004',
                'latitude' => 29.7236704,
                'longitude' => -95.3510278,
                'phone' => '713-748-2233',
                'website' => 'https://frenchyschicken.com/locations/location-details/scott-street',
                'description' => 'A Third Ward restaurant serving Creole-seasoned fried chicken and sides.',
            ],
            [
                'name' => 'Reggae Hut Cafe',
                'address' => '4814 Almeda Rd',
                'zip' => '77004',
                'latitude' => 29.7265514,
                'longitude' => -95.3776957,
                'phone' => '713-520-7171',
                'website' => 'https://reggaehutcafe.com',
                'description' => 'A Third Ward restaurant serving Caribbean dishes, including jerk chicken and oxtails.',
            ],
            [
                'name' => "Mikki's Soul Food Cafe",
                'address' => '10500 W Bellfort Ave',
                'address_unit' => 'Suite 100',
                'zip' => '77031',
                'latitude' => 29.6533143,
                'longitude' => -95.5635579,
                'phone' => '281-568-5115',
                'website' => 'https://mikkiscafe.com/west-bellfort-avenue',
                'description' => 'A Southwest Houston soul food restaurant serving entrees and sides.',
            ],
            [
                'name' => "Gatlin's Fins & Feathers",
                'address' => '302 W Crosstimbers St',
                'zip' => '77018',
                'latitude' => 29.8283295,
                'longitude' => -95.4030923,
                'phone' => '346-800-4668',
                'website' => 'https://gatlinsfinsandfeathers.com',
                'description' => 'An Independence Heights restaurant serving fried chicken and Gulf seafood.',
            ],
            [
                'name' => "Esther's Cajun Cafe & Soul Food",
                'address' => '5007 N Shepherd Dr',
                'zip' => '77018',
                'latitude' => 29.8393919,
                'longitude' => -95.4114112,
                'phone' => '713-699-1212',
                'website' => 'https://www.estherscajunsoul.com',
                'description' => 'A Houston cafe serving Cajun and soul food.',
            ],
        ];

        DB::transaction(function () use ($businesses, $custodian): void {
            foreach ($businesses as $business) {
                $listing = Business::query()->firstOrNew(
                    ['name' => $business['name'], 'city' => 'Houston', 'state' => 'TX'],
                    [
                        ...$business,
                        'user_id' => $custodian->id,
                        'category' => 'Dining & Food',
                        'location' => 'Houston, TX',
                        'is_claimed' => false,
                        'is_verified' => false,
                        'featured' => false,
                    ],
                );
                if (! $listing->exists || ($listing->user_id === $custodian->id && ! $listing->is_claimed)) {
                    $listing->forceFill(['is_seeded' => true])->save();
                }
            }
        });
    }
}
