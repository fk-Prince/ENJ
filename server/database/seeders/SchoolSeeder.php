<?php

namespace Database\Seeders;

use App\Models\School;
use Illuminate\Database\Seeder;

/** The three branches. The streets, pins and building figures are examples. It fills in what is empty and changes nothing else. */
class SchoolSeeder extends Seeder
{
    private const SCHOOLS = [
        [
            'name' => 'ENJ - Davao City', 'code' => 'ENJ-DC',
            'province' => 'Davao del Sur', 'city' => 'Davao City', 'barangay' => 'Barangay 32-D', 'street' => 'Roxas Avenue', 'zip_code' => '8000',
            'latitude' => 7.072815, 'longitude' => 125.611687,
            'floors_count' => 5, 'floor_area' => 2000, 'rooms_count' => 20, 'capacity' => 400,
        ],
        [
            'name' => 'ENJ - Samal', 'code' => 'ENJ-SM',
            'province' => 'Davao del Norte', 'city' => 'Island Garden City of Samal', 'barangay' => 'Peñaplata', 'street' => 'Obenza Street', 'zip_code' => '8118',
            'latitude' => 7.076060, 'longitude' => 125.706827,
            'floors_count' => 2, 'floor_area' => 800, 'rooms_count' => 10, 'capacity' => 250,
        ],
        [
            'name' => 'ENJ - Tagum City', 'code' => 'ENJ-TC',
            'province' => 'Davao del Norte', 'city' => 'Tagum City', 'barangay' => 'Magugpo Poblacion', 'street' => 'Pioneer Avenue', 'zip_code' => '8100',
            'latitude' => 7.447598, 'longitude' => 125.808122,
            'floors_count' => 3, 'floor_area' => 1200, 'rooms_count' => 15, 'capacity' => 300,
        ],
    ];

    public function run(): void
    {
        foreach (self::SCHOOLS as $data) {
            $school = School::firstOrNew(['code' => $data['code']], ['status' => 'active', 'uses_enj_logo' => true]);
            $data += [
                'levels' => ['senior_high', 'college'],
                // Until a branch has its own number.
                'phone' => School::whereNotNull('phone')->orderBy('id')->value('phone'),
            ];
            foreach ($data as $field => $value) {
                if ($school->getAttribute($field) === null) {
                    $school->setAttribute($field, $value);
                }
            }
            $school->save();
        }
    }
}
