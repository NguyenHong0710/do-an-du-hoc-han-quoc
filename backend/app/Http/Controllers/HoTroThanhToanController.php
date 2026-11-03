<?php

namespace App\Http\Controllers;

use App\Support\QuyenDangKyTruong;
use App\Support\QuyTrinhHopDong;
use App\Support\ThanhToanHp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Support is append-only audit data. It never changes a notice, QR or receipt. */
class HoTroThanhToanController extends Controller
{
    private function history(int $id)
    {
        return DB::table('lich_su_thanh_toan')->where('su_kien', 'CAP_NHAT_HO_TRO')
            ->where('chi_tiet->yeu_cau_id', $id)->orderBy('id')->get();
    }

    public function index(Request $request, string $hoSo)
    {
        QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        abort_unless(ThanhToanHp::ready(), 503);
        $request->validate(['page' => 'sometimes|integer|min:1']);
        $rows = DB::table('lich_su_thanh_toan')->where('ho_so_du_hoc_id', $hoSo)->where('su_kien', 'YEU_CAU_HO_TRO')->latest('id')->paginate(10);
        $rows->getCollection()->transform(function ($row) {
            $detail = json_decode($row->chi_tiet, true);
            $history = $this->history($row->id);
            $last = $history->last();
            return ['id' => $row->id, 'thong_bao_id' => $row->thong_bao_thanh_toan_id, 'noi_dung' => $row->noi_dung,
                'tham_chieu' => $detail['tham_chieu'] ?? null, 'created_at' => $row->created_at,
                'trang_thai' => $last ? json_decode($last->chi_tiet, true)['trang_thai'] : 'MOI',
                'phien_ban' => $last?->id ?? $row->id,
                'lich_su' => $history->map(fn ($h) => ['id' => $h->id, 'noi_dung' => $h->noi_dung, 'created_at' => $h->created_at,
                    'trang_thai' => json_decode($h->chi_tiet, true)['trang_thai']])];
        });
        return response()->json(['data' => $rows]);
    }

    public function store(Request $request, string $hoSo)
    {
        ThanhToanHp::requireEnabled();
        $data = $request->validate(['thong_bao_id' => 'required|integer', 'noi_dung' => 'required|string|min:10|max:2000', 'tham_chieu' => 'required|string|min:3|max:120']);
        return DB::transaction(function () use ($request, $hoSo, $data) {
            $file = QuyTrinhHopDong::dossier($request->user(), $hoSo);
            $notice = DB::table('thong_bao_thanh_toan as n')->join('hop_dong as c', 'c.id', '=', 'n.hop_dong_id')
                ->where('c.ho_so_du_hoc_id', $file->id)->where('n.id', $data['thong_bao_id'])->select('n.*')->firstOrFail();
            foreach (DB::table('lich_su_thanh_toan')->where('thong_bao_thanh_toan_id', $notice->id)->where('su_kien', 'YEU_CAU_HO_TRO')->get() as $existing) {
                $last = $this->history($existing->id)->last();
                QuyTrinhHopDong::ensure($last && json_decode($last->chi_tiet, true)['trang_thai'] === 'DA_GIAI_QUYET', 'Đợt này đã có yêu cầu đang xử lý. Hãy theo dõi lịch sử.');
            }
            ThanhToanHp::event($file->id, $notice->id, null, $request->user(), 'YEU_CAU_HO_TRO', trim($data['noi_dung']),
                ['tham_chieu' => trim($data['tham_chieu'])], true, true);
            return response()->json(['success' => true], 201);
        });
    }

    public function update(Request $request, string $hoSo, string $support)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        ThanhToanHp::requireEnabled();
        $data = $request->validate(['phien_ban' => 'required|integer', 'trang_thai' => 'required|in:DANG_XU_LY,DA_GIAI_QUYET', 'noi_dung' => 'required|string|min:10|max:2000']);
        return DB::transaction(function () use ($request, $hoSo, $support, $data) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($request->user(), $file);
            $row = DB::table('lich_su_thanh_toan')->where('id', $support)->where('ho_so_du_hoc_id', $file->id)->where('su_kien', 'YEU_CAU_HO_TRO')->firstOrFail();
            $last = $this->history($row->id)->last();
            QuyTrinhHopDong::ensure((int) $data['phien_ban'] === (int) ($last?->id ?? $row->id), 'Yêu cầu đã thay đổi. Hãy tải lại.');
            QuyTrinhHopDong::ensure(! $last || json_decode($last->chi_tiet, true)['trang_thai'] !== 'DA_GIAI_QUYET', 'Yêu cầu đã giải quyết; lịch sử được giữ nguyên.');
            ThanhToanHp::event($file->id, $row->thong_bao_thanh_toan_id, null, $request->user(), 'CAP_NHAT_HO_TRO', trim($data['noi_dung']),
                ['yeu_cau_id' => $row->id, 'trang_thai' => $data['trang_thai']], true, true);
            return response()->json(['success' => true]);
        });
    }
}
