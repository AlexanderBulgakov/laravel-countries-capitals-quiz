<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Country */
class CountryDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cca3' => $this->cca3,
            'name' => $this->name_common,
            'official_name' => $this->name_official,
            'region' => $this->region,
            'subregion' => $this->subregion,
            'description' => $this->descriptions_short,
            'flag_url' => $this->flag_url,
            'population' => $this->population,
            'area_km2' => $this->area_km2 === null ? null : (float) $this->area_km2,
            'density' => $this->density === null ? null : (float) $this->density,
            'sovereign' => $this->sovereign,
            'languages' => $this->languages->pluck('name'),
            'memberships' => $this->knownMemberships(),
            'capitals' => CapitalResource::collection($this->capitals),
        ];
    }
}
