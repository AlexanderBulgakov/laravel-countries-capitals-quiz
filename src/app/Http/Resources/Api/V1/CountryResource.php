<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Country;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Country */
class CountryResource extends JsonResource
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
            'region' => $this->region,
            'subregion' => $this->subregion,
            'flag_url' => $this->flag_url,
            'capitals' => $this->capitals->pluck('name'),
        ];
    }
}
