<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaderboardEntryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'user' => [
                'id' => (int) $this['id'],
                'name' => $this['name'],
            ],
            'completed_count' => (int) $this['completed_count'],
            'rank' => (int) $this['rank'],
        ];
    }
}
