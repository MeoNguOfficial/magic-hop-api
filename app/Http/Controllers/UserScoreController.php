<?php

namespace App\Http\Controllers;

use App\Models\UserScore;
use App\Models\Beatmap;
use App\Models\ScoreFactor;
use App\Models\User;
use App\Http\Resources\UserScoreResource;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UserScoreController extends Controller
{
    /**
     * Lấy danh sách lịch sử điểm số (Có hỗ trợ lọc theo beatmap_id hoặc user_id)
     * Sử dụng cơ chế Cursor Lazy Loading để tối ưu hóa hiệu năng và bộ nhớ client.
     */
    public function index(Request $request)
    {
        $validator = Validator::make($request->query(), ['game_mode' => 'sometimes|in:hopper,shooter,piano']);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Nạp sẵn quan hệ user và beatmap để tránh lỗi N+1 Query
        $query = UserScore::forGameMode($request->query('game_mode', 'hopper'))
            ->newQuery()->with(['user', 'beatmap'])->orderBy('id', 'desc');
        $perPage = min((int) $request->query('limit', 15), 1000); // Số lượng bản ghi mỗi trang

        // Lọc theo beatmap_id nếu có truyền lên
        if ($request->filled('beatmap_id')) {
            $query->where('beatmap_id', $request->query('beatmap_id'));
        }

        // Lọc theo user_id nếu có truyền lên
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->query('user_id'));
        }

        // --- Bắt đầu áp dụng Cursor Lazy Loading ---
        $cursor = $request->query('cursor');

        if ($cursor && is_numeric($cursor)) {
            $query->where('id', '<', $cursor);
        }

        $scores = $query->limit($perPage + 1)->get();

        $hasMore = $scores->count() > $perPage;

        if ($hasMore) {
            $scores->pop();
        }

        $nextCursor = $scores->last()?->id;

        return UserScoreResource::collection($scores)->additional([
            'meta' => [
                'next_cursor' => $hasMore ? $nextCursor : null,
                'has_more'    => $hasMore,
                'per_page'    => $perPage,
                'count'       => $scores->count(),
            ]
        ]);
    }

    /**
     * Lưu hoặc cập nhật điểm số (Chỉ lưu nếu đạt kỷ lục mới - New Personal Best)
     */
    public function store(Request $request)
    {
        $user = $request->user();
        if ($user->isRankingBanned()) {
            return response()->json([
                'message'      => __('api.auth.banned'),
                'is_banned'    => true,
                'banned_until' => $user->banned_until?->toIso8601String(),
                'reason'       => $user->banned_reason,
            ], 403);
        }

        // 1. Validate dữ liệu đầu vào gửi lên từ Game Client
        $validator = Validator::make($request->all(), [
            'beatmap_id'            => 'required|exists:beatmaps,id',
            'score'                 => 'nullable|integer|between:0,2147483647',
            'game_mode'             => 'sometimes|in:hopper,shooter,piano',
            'easy_mode_score'       => 'prohibited',
            'hard_mode_score'       => 'prohibited',
            'asian_mode_score'      => 'prohibited',
            'is_easy_mode_passed'   => 'prohibited',
            'is_normal_mode_passed' => 'nullable|boolean',
            'is_hard_mode_passed'   => 'prohibited',
            'is_asian_mode_passed'  => 'prohibited',
            'beat'                  => 'nullable|array',
            'beats'                 => 'nullable|array',
            'round_endless'         => 'nullable|integer|min:1',
            'endless_round'         => 'nullable|integer|min:1',
            'round'                 => 'nullable|integer|min:1',
            'round_count'           => 'nullable|integer|min:1',
            'endless_count'         => 'nullable|integer|min:1',
            'is_easy_mode'          => 'nullable|boolean',
            'is_hard_mode'          => 'nullable|boolean',
            'is_rage_mode'          => 'nullable|boolean',
            'is_asian_mode'         => 'nullable|boolean',
            'mode'                  => 'nullable|string|in:easy,normal,hard,rage,asian',
            'is_relax_mode'         => 'sometimes|boolean',
            'is_bot_assist'         => 'sometimes|boolean',
            'is_invert_controls'    => 'sometimes|boolean',
            'is_last_chance'        => 'sometimes|boolean',
            'is_no_fail'            => 'sometimes|boolean',
            'is_endless'            => 'sometimes|boolean',
            'custom_speed'          => 'sometimes|numeric|decimal:0,2|between:1,3',
        ], [
            'beatmap_id.required'            => __('api.validation.beatmap_id_required'),
            'beatmap_id.exists'              => __('api.validation.beatmap_id_exists'),
            'score.integer'                  => __('api.validation.score_integer'),
            'beat.array'                     => __('api.validation.beat_array'),
            'beats.array'                    => __('api.validation.beat_array'),
            'round_endless.integer'          => __('api.validation.round_endless_integer'),
            'endless_round.integer'          => __('api.validation.round_endless_integer'),
            'round.integer'                  => __('api.validation.round_endless_integer'),
            'round_count.integer'            => __('api.validation.round_endless_integer'),
            'endless_count.integer'          => __('api.validation.round_endless_integer'),
            'is_normal_mode_passed.boolean'  => __('api.validation.is_normal_mode_passed_boolean'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Bắt buộc phải truyền ít nhất 1 trong các chỉ số điểm hoặc mảng beat
        if ($request->input('score') === null && $request->input('beat') === null && $request->input('beats') === null) {
            return response()->json([
                'errors' => [
                    'score' => [__('api.validation.score_required')]
                ]
            ], 422);
        }

        $userId = $request->user()->id;
        $beatmapId = $request->beatmap_id;
        $gameMode = $request->input('game_mode', 'hopper');
        $scoreModel = UserScore::forGameMode($gameMode);
        $beatmap = Beatmap::findOrFail($beatmapId);
        if ($gameMode !== 'hopper' && $beatmap->beatsForMode($gameMode) === null) {
            throw ValidationException::withMessages(['game_mode' => 'Beatmap không hỗ trợ chế độ này.']);
        }

        $inputScore = $request->input('score') !== null ? (int) $request->score : null;
        $isNormalPassed = $request->boolean('is_normal_mode_passed') && !$request->boolean('is_no_fail');
        if ($gameMode === 'hopper' && $request->boolean('is_no_fail')) {
            throw ValidationException::withMessages(['is_no_fail' => 'No Fail chỉ hỗ trợ Shooter và Piano.']);
        }
        $isEndless = $request->boolean('is_endless')
            || $request->filled('round_endless')
            || $request->filled('endless_round')
            || $request->filled('round')
            || $request->filled('round_count')
            || $request->filled('endless_count');
        if ($isEndless && (float) $request->input('custom_speed', 1) > 1) {
            throw ValidationException::withMessages(['custom_speed' => 'Endless Mode không dùng hệ số tốc độ tùy chỉnh.']);
        }

        $difficulties = [];
        foreach (['is_easy_mode' => 'easy', 'is_hard_mode' => 'hard', 'is_rage_mode' => 'hard', 'is_asian_mode' => 'asian'] as $field => $difficulty) {
            if ($request->boolean($field)) {
                $difficulties[] = $difficulty;
            }
        }
        if ($request->filled('mode')) {
            $difficulties[] = $request->input('mode') === 'rage' ? 'hard' : $request->input('mode');
        }
        $difficulties = array_unique($difficulties);
        if (count($difficulties) > 1) {
            throw ValidationException::withMessages(['mode' => 'Chỉ được chọn một độ khó.']);
        }
        $difficulty = reset($difficulties) ?: 'normal';

        // 3. Cơ chế xác minh điểm số (Score Verification) & Tính toán điểm số mới
        $beatInput = $request->input('beat') ?? $request->input('beats');

        if ($beatInput !== null && is_array($beatInput)) {
            // Đếm số phần tử nhịp đạt chuẩn 1 trong mảng beat (số tiles đã chạm vào)
            $countOnes = count(array_filter($beatInput, function ($val) {
                return $val == 1 || $val === '1' || $val === true;
            }));

            // Tính điểm tối đa lý thuyết theo logic frontend (Perfect Combo: hit 1 = 2đ, hit 2 = 3đ... hit 20 trở đi = 21đ)
            if ($countOnes < 20) {
                $theoreticalMaxScore = (int) (($countOnes * ($countOnes + 3)) / 2);
            } else {
                $theoreticalMaxScore = 209 + ($countOnes - 19) * 21;
            }

            // Giới hạn điểm số tối đa cho phép
            $maxAllowedScore = $theoreticalMaxScore;

            if ($inputScore !== null && $inputScore > $maxAllowedScore) {
                return response()->json([
                    'message' => __('api.score.verification_failed') ?? 'Xác minh điểm số thất bại.',
                    'errors'  => [
                        'score' => [
                            __('api.validation.score_exceeds_max', [
                                'received'  => $inputScore,
                                'max_score' => $maxAllowedScore
                            ]) ?? "Điểm số gửi lên ({$inputScore}) vượt quá giới hạn tối đa cho phép từ mảng beat ({$maxAllowedScore})."
                        ]
                    ]
                ], 422);
            }

            // Nếu client chỉ gửi mảng beat mà không truyền score -> Tự động dùng điểm tính từ mảng beat
            if ($inputScore === null) $inputScore = $theoreticalMaxScore;
        }

        $factorKeys = [
            "game_mode:{$gameMode}",
            "difficulty:{$difficulty}",
        ];
        foreach ([
            'is_relax_mode' => 'relax:relax_mode',
            'is_bot_assist' => 'modifier:bot_assist',
            'is_invert_controls' => 'modifier:invert_controls',
            'is_last_chance' => 'modifier:last_chance',
            'is_no_fail' => 'modifier:no_fail',
        ] as $field => $factorKey) {
            if ($request->boolean($field)) {
                $factorKeys[] = $factorKey;
            }
        }
        $factors = ScoreFactor::all()->keyBy(fn ($factor) => "{$factor->category}:{$factor->key}");
        $multiplier = BigDecimal::of(1);
        $ranked = true;
        foreach ($factorKeys as $key) {
            $factor = $factors->get($key);
            if (!$factor) {
                throw new \LogicException("Missing score factor: {$key}");
            }
            $ranked = $ranked && $factor->save_to_leaderboard;
            $multiplier = $multiplier->multipliedBy($factor->multiplier);
        }
        if (!$ranked) {
            return response()->json(['data' => [
                'game_mode' => $gameMode,
                'ranked' => false,
                'score' => 0,
            ]]);
        }

        $speed = BigDecimal::of((string) $request->input('custom_speed', '1'));
        $speedMultiplier = $speed->minus(1)->dividedBy(2, 3)->plus(1);
        $finalScore = BigDecimal::of($inputScore)->multipliedBy($multiplier)
            ->multipliedBy($speedMultiplier)->plus(500)->toScale(0, RoundingMode::HalfUp);
        if ($finalScore->isGreaterThan('9999999999')) {
            throw ValidationException::withMessages(['score' => 'Điểm sau khi nhân hệ số vượt giới hạn lưu trữ.']);
        }

        return DB::transaction(function () use ($userId, $beatmapId, $scoreModel, $finalScore, $isNormalPassed) {
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $existingScore = $scoreModel->newQuery()->where('user_id', $userId)
                ->where('beatmap_id', $beatmapId)->first();

            if ($existingScore) {
                $updatedData = [];

                if ($finalScore->isGreaterThan($existingScore->score)) {
                    $updatedData['score'] = (string) $finalScore;
                }
                if ($isNormalPassed && !$existingScore->is_normal_mode_passed) {
                    $updatedData['is_normal_mode_passed'] = true;
                }

                if (empty($updatedData)) {
                    $existingScore->load(['user', 'beatmap']);
                    return (new UserScoreResource($existingScore))
                        ->additional(['message' => __('api.score.not_beaten') ?? 'Điểm số này chưa vượt qua kỷ lục hiện tại của bạn.'])
                        ->response()
                        ->setStatusCode(200);
                }

                $existingScore->update($updatedData);
                $scoreRecord = $existingScore;
                $message = __('api.score.new_record') ?? 'Chúc mừng! Bạn đã phá kỷ lục cá nhân mới.';
                $statusCode = 200;
            } else {
                $scoreRecord = $scoreModel->newQuery()->create([
                    'user_id'               => $userId,
                    'beatmap_id'            => $beatmapId,
                    'score'                 => (string) $finalScore,
                    'is_normal_mode_passed' => $isNormalPassed,
                ]);

                $message = __('api.score.saved') ?? 'Đã lưu điểm số thành công.';
                $statusCode = 201;
            }

            $scoreRecord->load(['user', 'beatmap']);

            return (new UserScoreResource($scoreRecord))
                ->additional(['message' => $message])
                ->response()
                ->setStatusCode($statusCode);
        });
    }

    /**
     * Lấy bảng xếp hạng Top 10 kỷ lục điểm cao nhất của một Beatmap
     */
    public function leaderboard(Request $request, $beatmapId)
    {
        $validator = Validator::make($request->query(), [
            'mode' => 'sometimes|in:normal',
            'game_mode' => 'sometimes|in:hopper,shooter,piano',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $query = UserScore::forGameMode($request->query('game_mode', 'hopper'))
            ->newQuery()->where('beatmap_id', $beatmapId)
            ->with(['user', 'beatmap'])->where('score', '>', 0)
            ->whereDoesntHave('user', fn ($user) => $user->where('is_banned', true)
                ->where(fn ($ban) => $ban->whereNull('banned_until')->orWhere('banned_until', '>', now())))
            ->orderByDesc('score');

        $scores = $query->orderBy('updated_at')     // Mốc thời gian kỷ lục mới
            ->limit(10)
            ->get();

        return UserScoreResource::collection($scores);
    }

    /**
     * Xóa điểm kỷ lục (Dành cho Admin khi phát hiện gian lận/khả nghi)
     */
    public function destroy(Request $request, $id)
    {
        if (!$request->user() || !$request->user()->is_admin) {
            return response()->json([
                'message' => __('api.auth.unauthorized') ?? 'Bạn không có quyền thực hiện hành động này.'
            ], 403);
        }

        $validator = Validator::make($request->query(), ['game_mode' => 'sometimes|in:hopper,shooter,piano']);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }
        $score = UserScore::forGameMode($request->query('game_mode', 'hopper'))->newQuery()->find($id);

        if (!$score) {
            return response()->json([
                'message' => __('api.score.not_found') ?? 'Không tìm thấy bản ghi điểm số này.'
            ], 404);
        }

        $score->delete();

        return response()->json([
            'message' => __('api.score.deleted') ?? 'Đã xóa bản ghi điểm số khả nghi thành công.'
        ], 200);
    }
}
