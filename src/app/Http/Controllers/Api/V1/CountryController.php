<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CountryDetailResource;
use App\Http\Resources\Api\V1\CountryResource;
use App\Models\Country;
use App\Services\Country\CountryFilters;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Countries
 *
 * Provides endpoints for retrieving the list of available countries and their details.
 */
class CountryController extends Controller
{
    /**
     * List countries
     *
     * Returns a paginated collection of available countries, displaying 21 countries per page.
     * Supports filtering by the following criteria: Region, Subregion, Language,
     * Sovereign status, Population, Area, Density, and Memberships.
     * Sorted by common name.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = CountryFilters::fromRequest($request);

        $countries = Country::query()
            ->with('capitals')
            ->filter($filters)
            ->orderBy('name_common')
            ->paginate(21)
            ->withQueryString();

        return CountryResource::collection($countries);
    }

    /**
     * Get country details
     *
     * Returns detailed information about a specific country,
     * including its region, subregion, languages, population,
     * area, density, memberships and weather for capitals.
     */
    public function show(Country $country): CountryDetailResource
    {
        $country->load([
            'capitals' => fn ($q) => $q->orderBy('name')->with('weather'),
            'languages' => fn ($q) => $q->orderBy('name'),
        ]);

        return new CountryDetailResource($country);
    }
}
