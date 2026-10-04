<?php

namespace App\Http\Controllers;

use App\Http\Resources\BannerResource;
use App\Models\Banner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicBannerController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $now = now();
        $banners = Banner::where('trang_thai', 'HIEN')
            ->where('vi_tri', Banner::VI_TRI_TRANG_CHU)
            ->where(fn ($query) => $query->whereNull('hien_thi_tu')->orWhere('hien_thi_tu', '<=', $now))
            ->where(fn ($query) => $query->whereNull('hien_thi_den')->orWhere('hien_thi_den', '>=', $now))
            ->orderBy('thu_tu')->orderBy('id')->get();

        return response()->json([
            'success' => true,
            'message' => 'Banner trang chủ.',
            'data' => ['items' => BannerResource::collection($banners)->resolve($request)],
        ])->header('Cache-Control', 'no-store');
    }
}
