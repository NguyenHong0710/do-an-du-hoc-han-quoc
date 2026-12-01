<?php

namespace App\Http\Controllers;

use App\Models\ThongBao;
use App\Support\QuyenDangKyTruong;
use App\Support\ThongBaoGiayTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ThongBaoController extends Controller
{
    private function scoped(Request $request)
    {
        return ThongBao::where('nguoi_nhan_id', $request->user()->id)->where(function ($query) use ($request) {
            $query->whereNull('ho_so_du_hoc_id')->orWhereIn('ho_so_du_hoc_id', QuyenDangKyTruong::hoSo($request->user())->select('ho_so_du_hoc.id'));
        });
    }

    public function index(Request $request)
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'chua_doc' => ['sometimes', 'boolean']]);
        $query = $this->scoped($request);
        $unread = (clone $query)->where('da_doc', false)->count();
        if ($data['chua_doc'] ?? false) $query->where('da_doc', false);
        $ready = ThongBaoGiayTo::ready();
        if ($ready) $query->with('suKienGiayTo');
        $page = $query->orderByDesc('id')->paginate(20);
        $supplements = \App\Support\GiayToBoSung::ready() ? \App\Models\LichSuYeuCauGiayTo::query()
            ->whereIn('sau->_meta->thong_bao_id',$page->getCollection()->pluck('id'))
            ->whereHas('yeuCauGiayTo.dangKyTruong',fn($q)=>$q->whereIn('ho_so_du_hoc_id',QuyenDangKyTruong::hoSo($request->user())->select('ho_so_du_hoc.id')))
            ->get()->keyBy(fn($event)=>(string)data_get($event->sau,'_meta.thong_bao_id')) : collect();
        return response()->json(['success' => true, 'data' => ['san_sang' => $ready, 'chua_doc' => $unread,
            'items' => $page->getCollection()->map(function ($notice) use ($request, $ready, $supplements) {
                $doc = $ready && $notice->suKienGiayTo?->su_kien !== 'LUU_DANH_SACH' ? $notice->suKienGiayTo?->giay_to_ho_so_id : null;
                $prefix = match ($request->user()->role) { 'ADMIN' => '/admin/ho-so/', 'STAFF' => '/staff/ho-so/', default => '/hoc-sinh/ho-so/' };
                $url = $notice->ho_so_du_hoc_id ? $prefix.$notice->ho_so_du_hoc_id.($request->user()->role === 'ADMIN' ? '' : '/giay-to').($doc ? '?giayTo='.$doc : '').'#giay-to-ho-so' : null;
                if ($event=$supplements->get((string)$notice->id)) $url=$prefix.$notice->ho_so_du_hoc_id.($request->user()->role==='ADMIN'?'':'/giay-to').'?yeuCau='.$event->yeu_cau_giay_to_truong_id.'#giay-to-ho-so';
                if ($notice->getAttribute('lich_su_hop_dong_id')) {
                    $url = $prefix.$notice->ho_so_du_hoc_id.($request->user()->role === 'ADMIN' ? '' : '/tien-do').'#hop-dong-thanh-toan';
                }
                if ($notice->getAttribute('lich_su_thanh_toan_id') && $notice->ho_so_du_hoc_id) {
                    $url = $prefix.$notice->ho_so_du_hoc_id.($request->user()->role === 'ADMIN' ? '' : '/tien-do').'#hop-dong-thanh-toan';
                }
                return [...$notice->only(['id', 'tieu_de', 'noi_dung', 'da_doc', 'created_at']), 'url' => $url];
            }), 'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]]);
    }

    public function readAll(Request $request)
    {
        return DB::transaction(function () use ($request) {
            $notices = $this->scoped($request)->where('da_doc', false)->orderBy('id')->lockForUpdate()->get();
            // Recheck assignment under dossier locks before changing visible notifications only.
            $dossierIds = $notices->pluck('ho_so_du_hoc_id')->filter()->unique()->sort()->values();
            $allowed = QuyenDangKyTruong::hoSo($request->user())->whereIn('ho_so_du_hoc.id', $dossierIds)
                ->orderBy('ho_so_du_hoc.id')->sharedLock()->pluck('ho_so_du_hoc.id');
            $ids = $notices->filter(fn ($notice) => !$notice->ho_so_du_hoc_id || $allowed->contains($notice->ho_so_du_hoc_id))->modelKeys();
            $updated = $ids ? ThongBao::whereIn('id', $ids)->where('nguoi_nhan_id', $request->user()->id)->update(['da_doc' => true]) : 0;
            return response()->json(['success' => true, 'data' => ['updated' => $updated]]);
        }, 3);
    }

    public function read(Request $request, string $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $notice = $this->scoped($request)->whereKey($id)->lockForUpdate()->firstOrFail();
            // Recheck dossier access under the same lock used for assignments/closure.
            if ($notice->ho_so_du_hoc_id) QuyenDangKyTruong::hoSo($request->user())->whereKey($notice->ho_so_du_hoc_id)->sharedLock()->firstOrFail();
            $notice->da_doc = true; $notice->save();
            return response()->json(['success' => true]);
        });
    }
}
