<?php

namespace App\Service;

use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Provinces, cities and barangays of the Philippines, from resources/places.json: province, city, then its ZIP code and barangays.
 * It is the list of the Philippine Statistics Authority of 30 June 2026, from the package @aivangogh/ph-address (MIT).
 * Cities that belong to no province are with the one people know them by, and Metro Manila is one too.
 */
class PlaceService
{
    /** The fields of an address. */
    public const FIELDS = ['province', 'city', 'barangay', 'street', 'zip_code'];

    /** @var array<string, array<string, array{zip: ?string, barangays: array<string>}>>|null */
    private static ?array $places = null;

    /** @return array<string, array<string, ?string>> The ZIP code of each city, by province. */
    public function cities(): array
    {
        return array_map(fn (array $cities) => array_map(fn (array $city) => $city['zip'], $cities), $this->places());
    }

    /** @return array<string> */
    public function provinces(): array
    {
        return array_keys($this->places());
    }

    /** @return array<string> */
    public function citiesOf(?string $province): array
    {
        return array_keys($this->places()[$province ?? ''] ?? []);
    }

    /** @return array<string> */
    public function barangaysOf(?string $province, ?string $city): array
    {
        return $this->places()[$province ?? ''][$city ?? '']['barangays'] ?? [];
    }

    /**
     * For the fields of an address. The province, city and barangay belong together.
     *
     * @param  array<string>  $required  The rules that say if it has to be filled in.
     * @return array<string, array<mixed>>
     */
    public function rules(array $required, mixed $province, mixed $city): array
    {
        $province = is_string($province) ? $province : null;
        $city = is_string($city) ? $city : null;

        return [
            'province' => [...$required, 'string', Rule::in($this->provinces())],
            'city' => [...$required, 'string', Rule::in($this->citiesOf($province))],
            'barangay' => [...$required, 'string', Rule::in($this->barangaysOf($province, $city))],
            'street' => ['nullable', 'string', 'max:255'],
            'zip_code' => ['nullable', 'digits:4'],
        ];
    }

    /** With every field and always in the same order, or null without an address. */
    public static function address(?array $address): ?array
    {
        return $address ? array_replace(array_fill_keys(self::FIELDS, null), Arr::only($address, self::FIELDS)) : null;
    }

    private function places(): array
    {
        return self::$places ??= json_decode(file_get_contents(resource_path('places.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
