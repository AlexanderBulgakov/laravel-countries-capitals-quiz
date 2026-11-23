<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CountryResource;
use App\Models\Country;
use App\Services\Country\CountryFilters;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CountryController extends Controller
{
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
}
