<?php

namespace App\Http\Controllers;

use App\Models\Beatmap;
use App\Http\Resources\BeatmapResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BeatmapController extends Controller
{
    /**
     * Helper nội bộ: Trả về dữ liệu các bộ lọc (genres, artists, copyright_statuses)
     * được tái sử dụng bởi cả getFilterOptions() và index().
     */
    private function getFilterData(): array
    {
        return [
            'genres'             => Beatmap::whereNotNull('genre')->distinct()->pluck('genre'),
            'artists'            => Beatmap::whereNotNull('artist')->distinct()->pluck('artist'),
            'copyright_statuses' => Beatmap::whereNotNull('copyright_status')->distinct()->pluck('copyright_status'),
        ];
    }

    /**
     * Khởi tạo Filter Options (Genres, Artists, Copyright Statuses)
     * để Frontend có thể hiển thị các bộ lọc chi tiết.
     * Gọi duy nhất 1 lần khi load trang (GET /api/beatmaps/filters).
     */
    public function getFilterOptions()
    {
        return response()->json($this->getFilterData());
    }

    /**
     * Lấy danh sách Beatmaps (Phân luồng Public / Admin) bằng cơ chế Cursor Lazy Loading (Infinite Scroll).
     * Hỗ trợ tìm kiếm theo tên bài hát (name), tác giả (artist) và các bộ lọc chi tiết.
     */
    public function index(Request $request)
    {
        $limit = 10;
        $query = Beatmap::query()->orderBy('id', 'desc');

        // Tìm kiếm theo từ khóa chung
        if ($request->filled('search')) {
            $keyword = '%' . $request->query('search') . '%';
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', $keyword)
                    ->orWhere('artist', 'like', $keyword);
            });
        }

        // Các bộ lọc chi tiết (Filter)
        // 1. Lọc theo Thể loại (Genre) - Khớp chính xác
        if ($request->filled('genre')) {
            $query->where('genre', $request->query('genre'));
        }

        // 2. Lọc theo Ca sĩ / Nghệ sĩ (Artist) - Khớp tương đối
        if ($request->filled('artist')) {
            $query->where('artist', 'like', '%' . $request->query('artist') . '%');
        }

        // 3. Lọc theo Trạng thái bản quyền (Copyright Status)
        if ($request->filled('copyright_status')) {
            $query->where('copyright_status', $request->query('copyright_status'));
        }

        // Nếu KHÔNG PHẢI admin (Luồng Public dành cho người chơi)
        if ($request->query('mode') !== 'admin') {
            $now = now()->toDateString();

            $query->where('is_available', true) // Chỉ lấy map đang bật
                ->where(function ($q) use ($now) {
                    // Chỉ lấy nếu trống ngày hiển thị HOẶC đã đến ngày hiển thị
                    $q->whereNull('day_show')->orWhere('day_show', '<=', $now);
                })
                ->where(function ($q) use ($now) {
                    // Chỉ lấy nếu trống ngày ẩn HOẶC chưa tới ngày ẩn
                    $q->whereNull('day_hide')->orWhere('day_hide', '>=', $now);
                });
        }

        // Manual Cursor Pagination (tận dụng Primary Key Index với WHERE id < cursor)
        $cursor = $request->query('cursor');
        $hasCursor = $cursor && is_numeric($cursor);

        if ($hasCursor) {
            $query->where('id', '<', (int) $cursor);
        }

        // Lấy dư 1 bản ghi để xác định has_more mà không cần query COUNT(*)
        $beatmaps = $query->limit($limit + 1)->get();

        $hasMore = $beatmaps->count() > $limit;

        if ($hasMore) {
            $beatmaps->pop();
        }

        $nextCursor = $beatmaps->last()?->id;

        // Chỉ query filter_options ở lần tải đầu tiên (không có cursor) để tối ưu DB và payload
        return BeatmapResource::collection($beatmaps)->additional([
            'meta' => [
                'next_cursor' => $hasMore ? $nextCursor : null,
                'has_more'    => $hasMore,
                'per_page'    => $limit,
                'count'       => $beatmaps->count(),
            ],
            'filter_options' => $hasCursor ? null : $this->getFilterData(),
        ]);
    }

    /**
     * Lấy chi tiết một bài nhạc cụ thể
     */
    public function show($id)
    {
        $beatmap = Beatmap::find($id);

        if (!$beatmap) {
            return response()->json([
                'message' => __('api.beatmap.not_found')
            ], 404);
        }

        return new BeatmapResource($beatmap);
    }

    /**
     * Thêm mới một Beatmap (Create)
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'         => 'required|string|max:255',
            'url'          => 'required|url',
            'beats'        => 'required|array',
            'is_beatmap_can_use_with_piano' => 'sometimes|boolean',
            'beats_for_piano' => 'nullable|array',
            'is_beatmap_can_use_with_shooter' => 'sometimes|boolean',
            'beats_for_shooter' => 'nullable|array',
            'artist'       => 'sometimes|string|max:255',
            'speed'        => 'nullable|integer',
            'genre'        => 'nullable|string|max:100',
            'bpm'          => 'nullable|integer',
            'day_show'     => 'nullable|date',
            'day_hide'     => 'nullable|date',
            'is_available' => 'sometimes|boolean',
        ], [
            'name.required'  => __('api.validation.name_required'),
            'url.required'   => __('api.validation.url_required'),
            'url.url'        => __('api.validation.url_invalid'),
            'beats.required' => __('api.validation.beats_required'),
            'beats.array'    => __('api.validation.beats_array'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $request->all();
        if (isset($data['speed']) && (int) $data['speed'] === 0) {
            $data['speed'] = 18; // Tốc độ mặc định của game
        }

        $beatmap = Beatmap::create($data)->refresh();

        return (new BeatmapResource($beatmap))
            ->additional(['message' => __('api.beatmap.created')])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Hỗ trợ chức năng Import cấu trúc JSON bài nhạc trực tiếp
     */
    public function createWithJson(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'             => 'required|string|max:255',
            'artist'           => 'sometimes|string|max:255',
            'speed'            => 'nullable|integer',
            'genre'            => 'nullable|string|max:100',
            'bpm'              => 'nullable|integer',
            'copyright_status' => 'nullable|string|max:100',
            'no_fake_block'    => 'sometimes|boolean',
            'url'              => 'required|url',
            'warning_alert'    => 'nullable|string',
            'day_show'         => 'nullable|date',
            'day_hide'         => 'nullable|date',
            'is_available'     => 'sometimes|boolean',
            'beats'            => 'required|array',
            'is_beatmap_can_use_with_piano' => 'sometimes|boolean',
            'beats_for_piano' => 'nullable|array',
            'is_beatmap_can_use_with_shooter' => 'sometimes|boolean',
            'beats_for_shooter' => 'nullable|array',
        ], [
            'name.required'  => __('api.validation.name_required'),
            'url.required'   => __('api.validation.url_required'),
            'url.url'        => __('api.validation.url_invalid'),
            'beats.required' => __('api.validation.beats_required'),
            'beats.array'    => __('api.validation.beats_array'),
            'day_show.date'  => __('api.validation.json_invalid'),
            'day_hide.date'  => __('api.validation.json_invalid'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $request->only([
            'name',
            'artist',
            'speed',
            'genre',
            'bpm',
            'copyright_status',
            'no_fake_block',
            'url',
            'warning_alert',
            'is_available',
            'beats',
            'is_beatmap_can_use_with_piano',
            'beats_for_piano',
            'is_beatmap_can_use_with_shooter',
            'beats_for_shooter',
        ]);

        $data['day_show'] = $request->filled('day_show') ? date('Y-m-d', strtotime($request->day_show)) : null;
        $data['day_hide'] = $request->filled('day_hide') ? date('Y-m-d', strtotime($request->day_hide)) : null;

        if (isset($data['speed']) && (int) $data['speed'] === 0) {
            $data['speed'] = 15;
        }

        $beatmap = Beatmap::create($data)->refresh();

        return (new BeatmapResource($beatmap))
            ->additional(['message' => __('api.beatmap.import_success')])
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Cập nhật thông tin bài nhạc (Update)
     */
    public function update(Request $request, $id)
    {
        $beatmap = Beatmap::find($id);

        if (!$beatmap) {
            return response()->json([
                'message' => __('api.beatmap.not_found')
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'name'         => 'sometimes|required|string|max:255',
            'url'          => 'sometimes|required|url',
            'beats'        => 'sometimes|required|array',
            'is_beatmap_can_use_with_piano' => 'sometimes|boolean',
            'beats_for_piano' => 'nullable|array',
            'is_beatmap_can_use_with_shooter' => 'sometimes|boolean',
            'beats_for_shooter' => 'nullable|array',
            'artist'       => 'sometimes|string|max:255',
            'speed'        => 'nullable|integer',
            'genre'        => 'nullable|string|max:100',
            'bpm'          => 'nullable|integer',
            'day_show'     => 'nullable|date',
            'day_hide'     => 'nullable|date',
            'is_available' => 'sometimes|boolean',
        ], [
            'name.required'  => __('api.validation.name_required'),
            'url.required'   => __('api.validation.url_required'),
            'url.url'        => __('api.validation.url_invalid'),
            'beats.required' => __('api.validation.beats_required'),
            'beats.array'    => __('api.validation.beats_array'),
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $request->all();
        if (isset($data['speed']) && (int) $data['speed'] === 0) {
            $data['speed'] = 15;
        }

        $beatmap->update($data);

        return (new BeatmapResource($beatmap))
            ->additional(['message' => __('api.beatmap.updated')]);
    }

    /**
     * Xóa bài nhạc khỏi hệ thống (Delete)
     */
    public function destroy($id)
    {
        $beatmap = Beatmap::find($id);

        if (!$beatmap) {
            return response()->json([
                'message' => __('api.beatmap.not_found')
            ], 404);
        }

        $beatmap->delete();

        return response()->json([
            'message' => __('api.beatmap.deleted')
        ]);
    }
}
