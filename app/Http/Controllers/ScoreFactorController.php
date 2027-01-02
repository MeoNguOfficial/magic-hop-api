<?php

namespace App\Http\Controllers;

use App\Http\Resources\ScoreFactorChangeResource;
use App\Http\Resources\ScoreFactorResource;
use App\Models\ScoreFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScoreFactorController extends Controller
{
    public function index()
    {
        return ScoreFactorResource::collection(ScoreFactor::orderBy('id')->get());
    }

    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'multiplier' => 'required|numeric|decimal:0,2|between:0,99.99',
            'category' => 'prohibited',
            'key' => 'prohibited',
            'display_name' => 'prohibited',
            'save_to_leaderboard' => 'prohibited',
        ]);

        $factor = DB::transaction(function () use ($id, $validated, $request) {
            $factor = ScoreFactor::whereKey($id)->lockForUpdate()->firstOrFail();
            $oldMultiplier = $factor->multiplier;
            $factor->multiplier = $validated['multiplier'];

            if ($factor->multiplier !== $oldMultiplier) {
                $factor->save();
                $factor->changes()->create([
                    'admin_id' => $request->user()->id,
                    'old_multiplier' => $oldMultiplier,
                    'new_multiplier' => $factor->multiplier,
                    'changed_at' => now(),
                ]);
            }

            return $factor;
        });

        return new ScoreFactorResource($factor);
    }

    public function history(string $id)
    {
        $factor = ScoreFactor::findOrFail($id);

        return ScoreFactorChangeResource::collection(
            $factor->changes()->orderByDesc('id')->paginate(50)
        );
    }
}
