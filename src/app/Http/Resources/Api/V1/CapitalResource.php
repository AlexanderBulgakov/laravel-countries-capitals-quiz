<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Capital;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Capital */
class CapitalResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'lat' => $this->lat === null ? null : (float) $this->lat,
            'lng' => $this->lng === null ? null : (float) $this->lng,
            'weather' => $this->weather ? new CapitalWeatherResource($this->weather) : null,
        ];
    }
}
