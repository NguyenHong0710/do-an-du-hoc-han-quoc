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
        return response()->json(['success' => true, 'data' => ['san_sang' => $ready, 'chua_doc' => $unread,
            'items' => $page->getCollection()->map(function ($notice) use ($request, $ready) {
                $doc = $ready && $notice->suKienGiayTo?->su_kien !== 'LUU_DANH_SACH' ? $notice->suKienGiayTo?->giay_to_ho_so_id : null;
                $prefix = match ($request->user()->role) { 'ADMIN' => '/admin/ho-so/', 'STAFF' => '/staff/ho-so/', default => '/hoc-sinh/ho-so/' };
                $url = $notice->ho_so_du_hoc_id ? $prefix.$notice->ho_so_du_hoc_id.($request->user()->role === 'ADMIN' ? '' : '/giay-to').($doc ? '?giayTo='.$doc : '').'#giay-to-ho-so' : null;
                return [...$notice->only(['id', 'tieu_de', 'noi_dung', 'da_doc', 'created_at']), 'url' => $url];
            }), 'pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()]]]);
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
