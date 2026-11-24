<?php

namespace App\Http\Resources\Api\V1;

use App\Models\CapitalWeather;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CapitalWeather */
class CapitalWeatherResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'temperature_c' => (float) $this->temperature_c,
            'wind_speed_kmh' => (float) $this->wind_speed_kmh,
            'condition' => [
                'code' => $this->weather_code->value,
                'label' => $this->weather_code->label(),
            ],
            'is_day' => $this->is_day,
            'observed_at' => $this->observed_at->toIso8601String(),
            'is_stale' => $this->isStale(),
        ];
    }
}
