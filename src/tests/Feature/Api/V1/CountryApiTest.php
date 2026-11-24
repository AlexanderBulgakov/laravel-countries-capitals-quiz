<?php

use App\Models\Capital;
use App\Models\CapitalWeather;
use App\Models\Country;

it('returns countries in the list shape', function () {
    $country = Country::factory()
        ->has(
            Capital::factory(['name' => 'Paris'])
        )
        ->create();

    $response = $this->getJson(route('api.v1.countries.index'));

    $response->assertOk()
        ->assertJsonPath('data.0', [
            'id' => $country->id,
            'cca3' => $country->cca3,
            'name' => $country->name_common,
            'region' => $country->region,
            'subregion' => $country->subregion,
            'flag_url' => $country->flag_url,
            'capitals' => ['Paris'],
        ]);
});

it('filters countries by region', function () {
    $country = Country::factory()
        ->has(
            Capital::factory()
        )
        ->create([
            'region' => 'Europe',
        ]);

    Country::factory()
        ->has(
            Capital::factory()
        )
        ->create([
            'region' => 'Africa',
        ]);

    $response = $this->getJson(route('api.v1.countries.index', ['region' => 'Europe']));

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', $country->name_common);
});

it('keeps filters in the next page link', function () {
    Country::factory()
        ->has(
            Capital::factory()
        )
        ->count(22)
        ->create([
            'region' => 'Europe',
        ]);

    $response = $this->getJson(route('api.v1.countries.index', ['region' => 'Europe']));

    $response->assertOk();
    expect($response->json('links.next'))->toContain('region=Europe');
});

it('returns numbers as JSON numbers, not strings', function () {
    $country = Country::factory()
        ->has(
            Capital::factory()->state([
                'lat' => -16.5,
                'lng' => -68.15,
            ])->has(
                CapitalWeather::factory()->state([
                    'temperature_c' => 16.4,
                    'wind_speed_kmh' => 5.8,
                ]),
                'weather'
            )
        )
        ->create([
            'population' => 1300,
            'area_km2' => 0.44,
        ]);

    $response = $this->getJson(route('api.v1.countries.show', $country));

    $response->assertOk()
        ->assertJsonPath('data.population', 1300)
        ->assertJsonPath('data.area_km2', 0.44)
        ->assertJsonPath('data.capitals.0.lat', -16.5)
        ->assertJsonPath('data.capitals.0.lng', -68.15)
        ->assertJsonPath('data.capitals.0.weather.temperature_c', 16.4)
        ->assertJsonPath('data.capitals.0.weather.wind_speed_kmh', 5.8);

    expect(array_keys($response->json('data')))->toEqual([
        'id',
        'cca3',
        'name',
        'official_name',
        'region',
        'subregion',
        'description',
        'flag_url',
        'population',
        'area_km2',
        'density',
        'sovereign',
        'languages',
        'memberships',
        'capitals',
    ]);
});

it('keeps missing values as null', function () {
    $country = Country::factory()
        ->has(
            Capital::factory()->state([
                'lat' => null,
                'lng' => null,
            ])
        )
        ->create([
            'population' => null,
            'area_km2' => null,
        ]);

    $response = $this->getJson(route('api.v1.countries.show', $country));

    $response->assertOk()
        ->assertJsonPath('data.population', null)
        ->assertJsonPath('data.area_km2', null)
        ->assertJsonPath('data.capitals.0.lat', null)
        ->assertJsonPath('data.capitals.0.lng', null)
        ->assertJsonPath('data.capitals.0.weather', null);
});

it('returns current weather with its condition', function () {
    $country = Country::factory()
        ->has(
            Capital::factory()->state([
                'lat' => -16.5,
                'lng' => -68.15,
            ])->has(
                CapitalWeather::factory()->state([
                    'temperature_c' => 16.4,
                    'wind_speed_kmh' => 5.8,
                    'weather_code' => 3,
                    'is_day' => true,
                ]),
                'weather'
            )
        )
        ->create();

    $response = $this->getJson(route('api.v1.countries.show', $country));

    $response->assertOk()
        ->assertJsonPath('data.capitals.0.weather.temperature_c', 16.4)
        ->assertJsonPath('data.capitals.0.weather.wind_speed_kmh', 5.8)
        ->assertJsonPath('data.capitals.0.weather.condition', ['code' => 3, 'label' => 'Overcast'])
        ->assertJsonPath('data.capitals.0.weather.is_day', true)
        ->assertJsonPath('data.capitals.0.weather.is_stale', false);
});

it('flags stale weather', function () {
    $country = Country::factory()
        ->has(
            Capital::factory()->has(
                CapitalWeather::factory()->stale(), 'weather'
            )
        )
        ->create();

    $response = $this->getJson(route('api.v1.countries.show', $country));

    $response->assertOk()
        ->assertJsonPath('data.capitals.0.weather.is_stale', true);
});

it('returns 404 for an unknown country', function (string|int $arg) {
    $response = $this->getJson(route('api.v1.countries.show', $arg));

    $response->assertNotFound();
})->with([
    'not a number' => ['abc'],
    'missing id' => [0],
]);
