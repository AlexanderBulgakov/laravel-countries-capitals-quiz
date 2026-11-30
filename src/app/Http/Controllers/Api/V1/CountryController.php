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
     * Sorted by common name. Invalid filter values are ignored rather than
     * rejected. Countries with no data for a filtered field (e.g. unknown
     * population) are excluded when that filter is used.
     *
     * @queryParam region string Filter by region (exact match): `Africa`, `Americas`, `Antarctic`, `Asia`, `Europe`, `Oceania`. Example: Europe
     * @queryParam subregion string Filter by subregion (exact match). No-example
     * @queryParam population_min integer Minimum population. No-example
     * @queryParam population_max integer Maximum population. No-example
     * @queryParam area_min number Minimum area in km². No-example
     * @queryParam area_max number Maximum area in km². No-example
     * @queryParam density_min number Minimum population density, people per km². No-example
     * @queryParam density_max number Maximum population density, people per km². No-example
     * @queryParam sovereign integer Filter by sovereign (1 — sovereign countries only, 0 — non-sovereign territories only, omitted — all countries). No-example
     * @queryParam language string Filter by language (ISO 639-3 language code). Example: eng
     * @queryParam memberships string[] Filter by memberships; a country must be a member of all of them. One of: `african_union`, `arab_league`, `asean`, `brics`, `commonwealth`, `eu`, `eurozone`, `g20`, `g7`, `nato`, `oecd`, `opec`, `schengen`, `un`. No-example
     * @queryParam page integer Page number. No-example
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
