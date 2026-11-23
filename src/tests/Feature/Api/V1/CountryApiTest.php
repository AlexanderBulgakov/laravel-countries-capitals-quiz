<?php

use App\Models\Capital;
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
