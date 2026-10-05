<?php

namespace App\Http\Controllers;

use App\Models\HeDuHoc;
use Illuminate\Http\JsonResponse;

class HeDuHocController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['success' => true, 'message' => 'Danh sách hệ du học.', 'data' => [
            'items' => HeDuHoc::orderBy('ma_he')->get(['id', 'ma_he', 'ten_he', 'trang_thai']),
        ]]);
    }
}
