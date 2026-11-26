<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{HocSinh, NhanVien, Truong, HoSoDuHoc};
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // Aggregate only: no student records, chat content or contact details leave this API.
        $data = DB::transaction(function () {
            $dossiers = $this->groupCounts('ho_so_du_hoc', 'trang_thai');
            $requests = $this->groupCounts('yeu_cau_tu_van', 'trang_thai');
            $chats = $this->groupCounts('hp_chat_threads', 'mode');

            return [
                'totals' => [
                    'students' => HocSinh::query()->count(),
                    'active_staff' => NhanVien::query()->where('trang_thai', 'DANG_LAM')
                        ->whereHas('nguoiDung', fn ($q) => $q->where('role', 'STAFF')->where('trang_thai', 'HOAT_DONG'))->count(),
                    'dossiers' => array_sum($dossiers),
                    // The school module uses publication status, not an active flag.
                    'active_schools' => Truong::query()->where('trang_thai', 'CONG_KHAI')->count(),
                ],
                'consultation_requests' => [
                    'pending' => $requests['PENDING'] ?? 0,
                    'in_progress' => $requests['IN_PROGRESS'] ?? 0,
                ],
                'chat_threads' => [
                    'waiting' => $chats['WAITING'] ?? 0,
                    'human' => $chats['HUMAN'] ?? 0,
                ],
                // Count each actionable dossier once, even when several documents need revision.
                // Unselected documents and closed/paused dossiers are not current work items.
                'needs_documents' => HoSoDuHoc::query()->where('trang_thai', 'DANG_XU_LY')
                    ->whereHas('giayToHoSo', fn ($q) => $q->where('yeu_cau_nop', true)->where('trang_thai', 'NEEDS_SUPPLEMENT'))->count(),
                'dossier_statuses' => array_replace(
                    ['DANG_XU_LY' => 0, 'TAM_DUNG' => 0, 'DA_DONG' => 0, 'DA_HUY' => 0], $dossiers),
            ];
        });

        return response()->json(['success' => true, 'data' => $data + ['updated_at' => now()->toIso8601String()]])
            ->header('Cache-Control', 'no-store, private');
    }

    private function groupCounts(string $table, string $column): array
    {
        return DB::table($table)->select($column)->selectRaw('COUNT(*) AS total')->groupBy($column)
            ->pluck('total', $column)->map(fn ($count) => (int) $count)->all();
    }
}
