<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScoreFactorChangeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'score_factor_id' => $this->score_factor_id,
            'admin_id' => $this->admin_id,
            'old_multiplier' => $this->old_multiplier,
            'new_multiplier' => $this->new_multiplier,
            'changed_at' => $this->changed_at->toIso8601String(),
        ];
    }
}
