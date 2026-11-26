<?php

namespace App\Http\Controllers;

use App\Models\HopDong;
use App\Models\HoSoDuHoc;
use App\Support\BoLocGiaoDich;
use App\Support\DoiSoatThanhToan;
use App\Support\ThanhToanHp;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CongNoThanhToanController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        abort_unless(ThanhToanHp::ready(), 503);
        $data = $request->validate(['page' => 'sometimes|integer|min:1', 'q' => 'nullable|string|max:120',
            'state' => 'nullable|in:CON_NO,DA_THU_DU,CHO_THANH_TOAN,CAN_KIEM_TRA,CHO_WEBHOOK,CHO_LAP_THONG_BAO,HO_TRO']);
        $query = HopDong::query()->whereIn('hop_dong.id', DB::table('hop_dong')->selectRaw('MAX(id)')->groupBy('ho_so_du_hoc_id'));
        if ($data['q'] ?? null) $query->where(function ($q) use ($data) {
            $q->where('so_hop_dong', 'like', '%'.$data['q'].'%')->orWhereIn('ho_so_du_hoc_id', DB::table('ho_so_du_hoc as f')->join('hoc_sinh as s', 's.id', '=', 'f.hoc_sinh_id')
                ->where(fn ($x) => $x->where('f.ma_ho_so', 'like', '%'.$data['q'].'%')->orWhere('s.ho_ten', 'like', '%'.$data['q'].'%'))->select('f.id'));
        });
        $state = $data['state'] ?? null;
        $count = '(select count(*) from thu_hop_dong r where r.hop_dong_id = hop_dong.id)';
        if ($state === 'CON_NO') $query->whereRaw("$count < 3");
        if ($state === 'DA_THU_DU') $query->whereRaw("$count = 3");
        if (in_array($state, ['CHO_THANH_TOAN', 'CAN_KIEM_TRA', 'CHO_WEBHOOK'], true)) {
            $notices = DB::table('thong_bao_thanh_toan as n')->select('n.hop_dong_id');
            if ($state === 'CHO_THANH_TOAN') $notices->where('n.trang_thai', 'CHO_THANH_TOAN');
            if ($state === 'CAN_KIEM_TRA') $notices->whereIn('n.id', DoiSoatThanhToan::unresolved()->select('thong_bao_thanh_toan_id'));
            if ($state === 'CHO_WEBHOOK') $notices->whereExists(fn ($e) => $e->selectRaw('1')->from('lich_su_thanh_toan as e')->whereColumn('e.thong_bao_thanh_toan_id', 'n.id')
                ->where('e.su_kien', 'CHO_WEBHOOK_GUI_LAI')->whereRaw("e.id = (select max(z.id) from lich_su_thanh_toan z where z.thong_bao_thanh_toan_id = n.id and z.su_kien in ('CHO_WEBHOOK_GUI_LAI','DONG_CHO_WEBHOOK','THU_THANH_CONG'))"));
            $query->whereIn('hop_dong.id', $notices);
        }
        if ($state === 'CHO_LAP_THONG_BAO') {
            $query->where('trang_thai', 'HOAN_TAT')->whereNotNull('hoan_tat_luc')->whereRaw("$count < 3")
                ->whereIn('ho_so_du_hoc_id', HoSoDuHoc::where('trang_thai', 'DANG_XU_LY')->select('id'))
                ->whereNotExists(fn ($n) => $n->selectRaw('1')->from('thong_bao_thanh_toan as n')->whereColumn('n.hop_dong_id', 'hop_dong.id')->whereRaw("n.dot = $count + 1"))
                ->where(function ($q) use ($count) {
                    $q->whereRaw("$count = 0");
                    foreach ([1 => 'NHAN_INVOICE', 2 => 'NHAN_VISA'] as $receipts => $milestone) {
                        $q->orWhere(function ($x) use ($count,$receipts,$milestone) {
                            $x->whereRaw("$count = ?",[$receipts])->where(function ($eligible) use ($receipts,$milestone) {
                                $eligible->whereIn('ho_so_du_hoc_id', DB::table('tien_do_ho_so as t')->join('giai_doan_ho_so as g','g.id','=','t.giai_doan_ho_so_id')
                                    ->where('g.ma_giai_doan',$milestone)->where('t.trang_thai','COMPLETED')->whereNotNull('t.nguoi_cap_nhat_id')->where('t.ngay_hoan_thanh','<=',now())->select('t.ho_so_du_hoc_id'));
                                if ($receipts === 2 && \App\Support\QuyTrinhTruong::ready()) {
                                    // The explicit visa-pass event also releases the existing installment 3.
                                    $eligible->orWhereIn('ho_so_du_hoc_id', DB::table('dang_ky_truong as d')
                                        ->join('ho_so_du_hoc as f','f.id','=','d.ho_so_du_hoc_id')
                                        ->join('lich_su_chon_truong as c','c.dang_ky_truong_id','=','d.id')
                                        ->whereColumn('f.chuong_trinh_truong_id','d.chuong_trinh_truong_id')
                                        ->whereColumn('c.chuong_trinh_sau_id','f.chuong_trinh_truong_id')
                                        ->whereRaw('c.id = (select max(c2.id) from lich_su_chon_truong c2 where c2.ho_so_du_hoc_id = f.id)')
                                        ->where('d.quy_trinh->ket_qua_visa->trang_thai','DAU')
                                        ->whereNotNull('d.ngay_nop')->whereNull('d.ket_thuc_theo_duoi_luc')->whereNotIn('d.trang_thai',['TRUOT','RUT'])
                                        ->select('d.ho_so_du_hoc_id'));
                                }
                            });
                        });
                    }
                });
        }
        if ($state === 'HO_TRO') $query->whereIn('ho_so_du_hoc_id', DB::table('lich_su_thanh_toan as e')->where('e.su_kien', 'YEU_CAU_HO_TRO')
            ->whereNotExists(fn ($h) => $h->selectRaw('1')->from('lich_su_thanh_toan as h')->where('h.su_kien', 'CAP_NHAT_HO_TRO')->whereColumn('h.chi_tiet->yeu_cau_id', 'e.id')->where('h.chi_tiet->trang_thai', 'DA_GIAI_QUYET'))->select('e.ho_so_du_hoc_id'));
        $page = $query->latest('id')->paginate(20);
        $available = ThanhToanHp::available();
        $page->getCollection()->transform(function ($contract) use ($available) {
            $file = HoSoDuHoc::with(['hocSinh', 'nhanVien'])->findOrFail($contract->ho_so_du_hoc_id);
            $paid = ThanhToanHp::paid($contract->id);
            $notices = DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $contract->id)->orderByDesc('lan')->get();
            return ['id' => $contract->id, 'ho_so_id' => $file->id, 'ma_ho_so' => $file->ma_ho_so, 'hoc_vien' => $file->hocSinh?->ho_ten,
                'nguoi_phu_trach' => $file->nhanVien?->ho_ten, 'so_hop_dong' => $contract->so_hop_dong, 'tong_usd' => $contract->tong_usd,
                'da_thu_usd' => $paid, 'con_lai_usd' => (string) BigDecimal::of($contract->tong_usd)->minus($paid),
                'cac_dot' => ThanhToanHp::stages($file, $contract, $notices, true, $available)];
        });
        return response()->json(['data' => $page]);
    }

    public function transactions(Request $request)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        abort_unless(ThanhToanHp::ready(), 503);
        $query = DB::table('giao_dich_sepay')->leftJoin('thong_bao_thanh_toan as n', 'n.id', '=', 'giao_dich_sepay.thong_bao_thanh_toan_id')->leftJoin('hop_dong as c', 'c.id', '=', 'n.hop_dong_id');
        BoLocGiaoDich::apply($query, $request);
        $page = $query->orderByDesc('giao_dich_sepay.id')->paginate(20, ['giao_dich_sepay.id', 'provider_id', 'bank_reference', 'giao_dich_sepay.ma_thanh_toan', 'giao_dich_sepay.vnd', 'giao_dich_sepay.trang_thai', 'ly_do', 'giao_dich_luc', 'giao_dich_sepay.moi_truong', 'c.ho_so_du_hoc_id']);
        $page->getCollection()->transform(function ($tx) {
            $tx->da_hoan_toan_bo = $tx->ly_do !== 'PROVIDER_ID_CONFLICT' && DB::table('lich_su_thanh_toan')->where('giao_dich_sepay_id', $tx->id)->where('su_kien', 'DOI_SOAT_HOAN_TOAN_BO')->exists();
            return $tx;
        });
        return response()->json(['data' => $page]);
    }
}
