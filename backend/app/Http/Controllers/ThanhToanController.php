<?php

namespace App\Http\Controllers;

use App\Models\HopDong;
use App\Support\DoiSoatThanhToan;
use App\Support\MaThanhToanHp;
use App\Support\QuyenDangKyTruong;
use App\Support\QuyTrinhHopDong as Contracts;
use App\Support\ThanhToanHp as Payments;
use Brick\Math\BigDecimal;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ThanhToanController extends Controller
{
    public function index(Request $request, string $hoSo)
    {
        return DB::transaction(function () use ($request, $hoSo) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            if (! Payments::ready()) {
                return response()->json(['data' => ['san_sang' => false]]);
            }
            $contract = HopDong::where('ho_so_du_hoc_id', $file->id)
                ->when($request->user()->role === 'STUDENT', fn ($q) => $q->where('trang_thai', '!=', 'NHAP'))
                ->latest('id')->first();
            $notices = $contract ? DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $contract->id)->orderBy('dot')->orderByDesc('lan')->get() : collect();
            $paid = $contract ? Payments::paid($contract->id) : '0';
            $next = $contract ? DB::table('thu_hop_dong')->where('hop_dong_id', $contract->id)->count() + 1 : 1;
            $reason = null;
            if ($contract && $next <= 3) {
                try {
                    Payments::eligibility($file, $contract, $next);
                } catch (HttpResponseException $e) {
                    $reason = $e->getResponse()->getData()->message;
                } catch (ValidationException $e) {
                    $reason = implode(' ', $e->validator->errors()->all());
                }
            } else {
                $reason = $contract ? 'Đã hoàn tất ba đợt.' : 'Chưa có hợp đồng.';
            }

            $available = Payments::available();
            $intake = \App\Support\PaymentIntake::status();
            $stages = Payments::stages($file, $contract, $notices, $request->user()->role === 'ADMIN', $available && $intake['open']);

            return response()->json(['data' => ['san_sang' => true, 'enabled' => $available, 'cap_qr_moi' => $intake['open'], 'cap_qr_den' => $intake['until'], 'mode' => config('payments.mode'),
                'hop_dong_id' => $contract?->id, 'tong_usd' => $contract?->tong_usd, 'da_thanh_toan_usd' => $paid,
                'con_lai_usd' => $contract ? (string) BigDecimal::of($contract->tong_usd)->minus($paid) : null,
                'dot_tiep' => $next <= 3 ? $next : null, 'ly_do_chua_mo' => $reason, 'cac_dot' => $stages,
                'co_the_ghi' => $available && $file->trang_thai === 'DANG_XU_LY',
                'items' => $notices->map(function ($n) use ($reason, $next, $available, $request, $stages, $intake) {
                    $row = $this->notice($n);
                    $row['co_the_dieu_chinh'] = $stages[$n->dot - 1]['co_the_dieu_chinh'] && $n->trang_thai === 'CHO_THANH_TOAN';
                    $row['ly_do_khoa_dieu_chinh'] = $stages[$n->dot - 1]['ly_do_khoa_dieu_chinh'];
                    $row['co_the_thanh_toan'] = $available && $intake['open'] && $reason === null && (int) $n->dot === $next
                        && $n->trang_thai === 'CHO_THANH_TOAN' && ! $row['can_doi_soat']
                        && $n->moi_truong === config('payments.mode') && $n->tai_khoan_nhan === config('payments.account_number')
                        && $n->ngan_hang_nhan === config('payments.gateway');
                    if ($request->user()->role === 'ADMIN') {
                        $row['lich_su_doi_soat'] = DB::table('lich_su_thanh_toan')->where('thong_bao_thanh_toan_id', $n->id)
                            ->whereIn('su_kien', ['CHO_WEBHOOK_GUI_LAI', 'DONG_CHO_WEBHOOK', 'DOI_SOAT_LIEN_KET', 'DOI_SOAT_XAC_NHAN', 'DOI_SOAT_HOAN_TOAN_BO'])
                            ->latest('id')->limit(50)->get(['id', 'nguoi_thuc_hien_id', 'su_kien', 'noi_dung', 'chi_tiet', 'created_at']);
                    }

                    return $row;
                }),
                'khoan_thu' => $contract ? DB::table('thu_hop_dong as r')->join('thong_bao_thanh_toan as n', 'n.id', '=', 'r.thong_bao_thanh_toan_id')
                    ->join('giao_dich_sepay as t', 't.id', '=', 'r.giao_dich_sepay_id')->where('r.hop_dong_id', $contract->id)
                    ->orderBy('r.dot')->get(['r.id', 'r.dot', 'r.usd', 'r.vnd', 'r.thu_luc', 'r.xac_nhan_luc', 'r.phuong_thuc', 'n.ma_thanh_toan', 't.bank_reference', 'n.moi_truong']) : [],
            ]]);
        });
    }

    private function notice(object $notice): array
    {
        $result = (array) $notice;
        foreach (['usd', 'vnd', 'ty_gia'] as $field) {
            $result[$field] = (string) $result[$field];
        }
        unset($result['can_cu'], $result['nguoi_gui_id']);
        $result['can_doi_soat'] = DoiSoatThanhToan::pendingFor($notice) || (bool) DoiSoatThanhToan::missing($notice->id);
        $result['cho_webhook'] = (bool) DoiSoatThanhToan::missing($notice->id);
        $result['phien_ban_doi_soat'] = DoiSoatThanhToan::revision($notice->id);

        return $result;
    }

    private function input(Request $request): array
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        Payments::requireEnabled();

        return $request->validate(['hop_dong_id' => 'required|integer', 'dot' => 'required|integer|between:1,3',
            'ty_gia' => ['required', 'string', 'regex:/^[0-9]{1,10}(\.[0-9]{1,6})?$/D'],
            'nguon_ty_gia' => 'required|string|max:2000', 'chot_luc' => 'required|date_format:Y-m-d\TH:i:sP',
            'thay_the_id' => 'present|nullable|integer', 'ly_do' => 'nullable|string|max:2000',
            'vnd_da_xem' => 'sometimes|string', 'tai_khoan_da_xem' => 'sometimes|string']);
    }

    public function quote(Request $request, string $hoSo)
    {
        $data = $this->input($request);

        return DB::transaction(function () use ($request, $hoSo, $data) {
            $file = Contracts::dossier($request->user(), $hoSo);
            $contract = HopDong::where('ho_so_du_hoc_id', $file->id)->whereKey($data['hop_dong_id'])->lockForUpdate()->firstOrFail();
            $quote = $this->prepare($file, $contract, $data);

            return response()->json(['data' => $quote]);
        });
    }

    private function prepare($file, HopDong $contract, array $data): array
    {
        $basis = Payments::eligibility($file, $contract, $data['dot']);
        Contracts::ensure(! DB::table('thu_hop_dong')->where('hop_dong_id', $contract->id)->where('dot', $data['dot'])->exists(), 'Đợt này đã thanh toán.');
        $latest = DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $contract->id)->where('dot', $data['dot'])->latest('lan')->lockForUpdate()->first();
        Contracts::ensure(($latest?->id ?? 0) === (int) ($data['thay_the_id'] ?? 0), 'Thông báo đã thay đổi. Hãy tải lại.');
        if ($latest) {
            Contracts::ensure(! DoiSoatThanhToan::pendingFor($latest), 'Có giao dịch cần đối soát; không được thay thông báo.');
            Contracts::ensure(! DoiSoatThanhToan::missing($latest->id), 'Đang tìm webhook thất lạc; không được thay thông báo.');
            Contracts::ensure($latest->trang_thai === 'CHO_THANH_TOAN' && ! DB::table('giao_dich_sepay')->where('thong_bao_thanh_toan_id', $latest->id)->exists(), 'Đã có giao dịch hoặc cần đối soát; không được thay thông báo.');
            Contracts::ensure(trim($data['ly_do'] ?? '') !== '', 'Cần lý do điều chỉnh thông báo đã gửi.');
        }
        $usd = $data['dot'] < 3 ? '1000' : (string) BigDecimal::of(Payments::usd($contract->tong_usd))->minus(Payments::paid($contract->id));

        return ['usd' => $usd, 'vnd' => Payments::money($usd, $data['ty_gia']), 'ty_gia' => $data['ty_gia'],
            'tai_khoan_nhan' => config('payments.account_number'), 'ten_nguoi_nhan' => config('payments.account_name'),
            'chot_luc' => Payments::issuedAt($data['chot_luc'])->format('Y-m-d H:i:s'), 'can_cu' => $basis, 'lan' => ($latest?->lan ?? 0) + 1];
    }

    public function send(Request $request, string $hoSo)
    {
        $data = $this->input($request);

        return DB::transaction(function () use ($request, $hoSo, $data) {
            $file = Contracts::dossier($request->user(), $hoSo);
            $contract = HopDong::where('ho_so_du_hoc_id', $file->id)->whereKey($data['hop_dong_id'])->lockForUpdate()->firstOrFail();
            $q = $this->prepare($file, $contract, $data);
            Contracts::ensure(($data['vnd_da_xem'] ?? '') === $q['vnd'] && ($data['tai_khoan_da_xem'] ?? '') === $q['tai_khoan_nhan'], 'Hãy xem lại số tiền và tài khoản nhận trước khi gửi.');
            if ($data['thay_the_id']) {
                DB::table('thong_bao_thanh_toan')->where('id', $data['thay_the_id'])->update(['trang_thai' => 'DA_THAY_THE']);
            }
            [$id, $code] = app(MaThanhToanHp::class)->createNotice(['hop_dong_id' => $contract->id, 'dot' => $data['dot'], 'lan' => $q['lan'],
                'moi_truong' => config('payments.mode'), 'usd' => $q['usd'], 'vnd' => $q['vnd'], 'ty_gia' => $q['ty_gia'],
                'nguon_ty_gia' => $data['nguon_ty_gia'], 'chot_luc' => $q['chot_luc'], 'ngan_hang_nhan' => config('payments.gateway'),
                'tai_khoan_nhan' => $q['tai_khoan_nhan'], 'ten_nguoi_nhan' => $q['ten_nguoi_nhan'], 'trang_thai' => 'CHO_THANH_TOAN',
                'can_cu' => json_encode($q['can_cu'], JSON_THROW_ON_ERROR), 'nguoi_gui_id' => $request->user()->id, 'gui_luc' => now('UTC')]);
            Payments::event($file->id, $id, null, $request->user(), 'GUI_THONG_BAO', 'Thông báo thanh toán đợt '.$data['dot'].': '.$q['vnd'].' VNĐ.',
                ['thay_the_id' => $data['thay_the_id'], 'ly_do' => $data['ly_do'] ?? null, 'ma' => $code], true, true);

            return response()->json(['data' => ['id' => $id]], 201);
        });
    }

    public function checkout(Request $request, string $hoSo, string $notice)
    {
        Payments::requireEnabled();

        return DB::transaction(function () use ($request, $hoSo, $notice) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->lockForUpdate()->firstOrFail();
            $n = DB::table('thong_bao_thanh_toan as n')->join('hop_dong as c', 'c.id', '=', 'n.hop_dong_id')
                ->where('c.ho_so_du_hoc_id', $file->id)->where('n.id', $notice)->select('n.*')->lockForUpdate()->first();
            abort_unless($n, 404);
            Contracts::ensure($n->trang_thai === 'CHO_THANH_TOAN', 'Đợt này không còn chờ thanh toán.');
            Contracts::ensure($n->moi_truong === config('payments.mode') && $n->tai_khoan_nhan === config('payments.account_number')
                && $n->ngan_hang_nhan === config('payments.gateway'), 'Cấu hình tài khoản đã thay đổi. Liên hệ HP kiểm tra.');
            Contracts::ensure(! $this->notice($n)['can_doi_soat'], 'Có giao dịch cần đối soát. Không chuyển thêm tiền.');
            Payments::eligibility($file, HopDong::findOrFail($n->hop_dong_id), $n->dot);
            // No bank-executable QR is emitted from either non-live environment.
            $simulation = $n->moi_truong !== 'live';

            return response()->json(['data' => [...$this->notice($n),
                'qr_text' => $simulation ? 'HP-SEPAY-SIMULATION:'.$n->ma_thanh_toan.':'.$n->vnd : null,
                'qr_url' => $simulation ? null : 'https://vietqr.app/img?'.http_build_query(['bank' => 'MBBank', 'acc' => $n->tai_khoan_nhan, 'amount' => (string) $n->vnd, 'des' => $n->ma_thanh_toan]),
            ]]);
        });
    }

    public function reconcile(Request $request, string $hoSo)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        abort_unless(Payments::ready(), 503);
        $request->validate(['page' => 'sometimes|integer|min:1']);
        $ids = DB::table('thong_bao_thanh_toan as n')->join('hop_dong as c', 'c.id', '=', 'n.hop_dong_id')->where('c.ho_so_du_hoc_id', $hoSo)->select('n.id');
        $query = DB::table('giao_dich_sepay')->where(fn ($q) => $q->whereIn('thong_bao_thanh_toan_id', $ids)->orWhereNull('thong_bao_thanh_toan_id'));
        \App\Support\BoLocGiaoDich::apply($query, $request);
        $page = $query->orderByDesc('id')->paginate(20, ['id', 'thong_bao_thanh_toan_id', 'provider_id', 'bank_reference', 'gateway', 'tai_khoan', 'ma_thanh_toan', 'vnd', 'chieu', 'giao_dich_luc', 'nhan_luc', 'trang_thai', 'ly_do', 'moi_truong']);
        $page->getCollection()->transform(function ($tx) {
            $history = DB::table('lich_su_thanh_toan')->where('giao_dich_sepay_id', $tx->id)->orderBy('id')
                ->get(['id', 'nguoi_thuc_hien_id', 'su_kien', 'noi_dung', 'chi_tiet', 'created_at']);
            $tx->phien_ban = (int) ($history->last()?->id ?? 0);
            $tx->da_hoan_toan_bo = $history->contains('su_kien', 'DOI_SOAT_HOAN_TOAN_BO');
            $tx->lich_su = $history;
            $tx->thong_bao = $tx->thong_bao_thanh_toan_id ? DB::table('thong_bao_thanh_toan')->where('id', $tx->thong_bao_thanh_toan_id)
                ->first(['id', 'dot', 'ma_thanh_toan', 'vnd', 'trang_thai']) : null;

            return $tx;
        });

        return response()->json(['data' => $page]);
    }

    public function reconcileNote(Request $request, string $hoSo, string $transaction)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        Payments::requireEnabled();
        $data = $request->validate(['noi_dung' => 'required|string|max:2000', 'thong_bao_hoc_vien' => 'required|boolean']);

        return DB::transaction(function () use ($request, $hoSo, $transaction, $data) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($request->user(), $file);
            $tx = DB::table('giao_dich_sepay')->where('id', $transaction)->lockForUpdate()->first();
            abort_unless($tx, 404);
            if ($tx->thong_bao_thanh_toan_id) {
                abort_unless(DB::table('thong_bao_thanh_toan as n')->join('hop_dong as c', 'c.id', '=', 'n.hop_dong_id')
                    ->where('n.id', $tx->thong_bao_thanh_toan_id)->where('c.ho_so_du_hoc_id', $file->id)->exists(), 404);
            }
            Contracts::ensure($tx->thong_bao_thanh_toan_id || ! $data['thong_bao_hoc_vien'], 'Cần liên kết đúng hồ sơ trước khi thông báo học viên.');
            Payments::event($file->id, $tx->thong_bao_thanh_toan_id, $tx->id, $request->user(), 'GHI_CHU_DOI_SOAT',
                $data['noi_dung'], ['provider_id' => $tx->provider_id], $data['thong_bao_hoc_vien'], $data['thong_bao_hoc_vien']);

            return response()->json(['success' => true]);
        });
    }

    public function resolve(Request $request, string $hoSo, string $transaction)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        Payments::requireEnabled();
        $data = $request->validate(['thao_tac' => 'required|in:LIEN_KET,XAC_NHAN_DUNG_TIEN,HOAN_TOAN_BO',
            'thong_bao_id' => 'required|integer|min:1', 'phien_ban' => 'required|integer|min:0',
            'noi_dung' => 'required|string|min:10|max:2000', 'bang_chung' => 'required|string|min:10|max:2000',
            'xac_nhan' => 'required|accepted', 'vnd_hoan' => ['required_if:thao_tac,HOAN_TOAN_BO', 'nullable', 'string', 'regex:/^[0-9]{1,20}$/D'],
            'ma_hoan_tien' => 'required_if:thao_tac,HOAN_TOAN_BO|nullable|string|min:3|max:120']);
        DoiSoatThanhToan::resolve($request->user(), (int) $hoSo, (int) $transaction, $data);

        return response()->json(['success' => true]);
    }

    public function missingWebhook(Request $request, string $hoSo, string $notice)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        Payments::requireEnabled();
        $data = $request->validate(['thao_tac' => 'required|in:CHO_GUI_LAI,DONG_YEU_CAU', 'phien_ban' => 'required|integer|min:0',
            'noi_dung' => 'required|string|min:10|max:2000', 'bang_chung' => 'required|string|min:10|max:2000', 'xac_nhan' => 'required|accepted',
            'bank_reference' => 'required_if:thao_tac,CHO_GUI_LAI|nullable|string|min:1|max:120']);
        DoiSoatThanhToan::trackMissing($request->user(), (int) $hoSo, (int) $notice, $data);

        return response()->json(['success' => true]);
    }
}
