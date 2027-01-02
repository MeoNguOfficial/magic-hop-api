<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScoreFactorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'key' => $this->key,
            'display_name' => $this->display_name,
            'multiplier' => $this->multiplier,
            'save_to_leaderboard' => $this->save_to_leaderboard,
        ];
    }
}
