<?php

namespace App\Http\Controllers;

use App\Models\HopDong;
use App\Models\HoSoDuHoc;
use App\Support\QuyenDangKyTruong;
use App\Support\QuyTrinhHopDong as Flow;
use App\Support\TepHopDong;
use App\Support\ThanhToanHp;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use League\Flysystem\FilesystemException;

class HopDongController extends Controller
{
    public function index(Request $request, string $hoSo)
    {
        return DB::transaction(function () use ($request, $hoSo) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            if (! Flow::ready()) {
                return response()->json(['data' => ['san_sang' => false]]);
            }
            $student = $request->user()->role === 'STUDENT';
            $contracts = HopDong::where('ho_so_du_hoc_id', $hoSo)->when($student, fn ($q) => $q->where('trang_thai', '!=', 'NHAP'))->orderByDesc('luot_ky')->get();
            $rows = $contracts->map(function ($contract) use ($student) {
                $files = DB::table('tep_hop_dong')->where('hop_dong_id', $contract->id)
                    ->when($student && $contract->trang_thai !== 'HOAN_TAT', fn ($q) => $q->where('loai', '!=', 'HAI_BEN_KY'))
                    ->when($student, fn ($q) => $q->where(function ($q) use ($contract) {
                        $q->where('loai', 'HOC_VIEN_KY')->orWhereIn('id', DB::table('tep_hop_dong')->where('hop_dong_id', $contract->id)
                            ->whereIn('loai', ['HP_GUI', 'HAI_BEN_KY'])->selectRaw('MAX(id)')->groupBy('loai'));
                    }))
                    ->orderByDesc('id')->get()->map(fn ($f) => ['id' => $f->id, 'loai' => $f->loai, 'phien_ban' => $f->phien_ban,
                        'nguoi_tai_len_id' => $f->nguoi_tai_len_id, 'created_at' => $f->created_at,
                        'files' => TepHopDong::publicFiles(json_decode($f->files, true, flags: JSON_THROW_ON_ERROR))]);

                return [...$contract->toArray(), 'teps' => $files];
            });

            $current = $contracts->first();
            $creationLock = $request->user()->role !== 'ADMIN' ? 'Chỉ Admin được tạo hợp đồng.' : ($file->trang_thai !== 'DANG_XU_LY' ? 'Hồ sơ không còn đang xử lý.' : null);
            if (! $creationLock && $current && Schema::hasTable('thong_bao_thanh_toan') && DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $current->id)->exists()) {
                $creationLock = 'Đã có thông báo thanh toán. Cần thống nhất xử lý công nợ trước khi đổi hợp đồng.';
            }
            return response()->json(['data' => ['san_sang' => true, 'co_the_ghi' => $file->trang_thai === 'DANG_XU_LY',
                'co_the_tao_luot_ky' => $creationLock === null, 'ly_do_khoa_tao_luot_ky' => $creationLock,
                'hop_dong_hien_tai_id' => HopDong::where('ho_so_du_hoc_id', $hoSo)->max('id'), 'items' => $rows]]);
        });
    }

    public function store(Request $request, string $hoSo)
    {
        abort_unless($request->user()->role === 'ADMIN', 403);
        abort_unless(Flow::ready(), 503, 'Chức năng chưa được triển khai database.');
        $data = $request->validate(['so_hop_dong' => 'required|string|max:100',
            'tong_usd' => ['required', 'string', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'hop_dong_hien_tai_id' => 'present|nullable|integer', 'phien_ban' => 'required|integer|min:0', 'ly_do' => 'nullable|string|max:2000',
            'files' => 'required|array|size:1', 'files.*' => 'required|file|extensions:pdf,doc,docx|max:10240']);
        Flow::ensure(BigDecimal::of($data['tong_usd'])->isPositive(), 'Giá trị hợp đồng phải lớn hơn 0.');
        ThanhToanHp::usd($data['tong_usd']);

        return $this->change(function () use ($request, $hoSo, $data) {
            $file = Flow::dossier($request->user(), $hoSo);
            $previous = HopDong::where('ho_so_du_hoc_id', $hoSo)->orderByDesc('id')->lockForUpdate()->first();
            Flow::ensure(($previous?->id ?? 0) === (int) ($data['hop_dong_hien_tai_id'] ?? 0)
                && ($previous?->phien_ban ?? 0) === (int) $data['phien_ban'], 'Lượt ký đã thay đổi. Vui lòng tải lại.');
            if ($previous) {
                Flow::ensure(trim($data['ly_do'] ?? '') !== '', 'Cần lý do bắt đầu lượt ký mới.');
                // Financial amendments require their own approved reconciliation procedure.
                if (Schema::hasTable('thong_bao_thanh_toan')) {
                    Flow::ensure(! DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $previous->id)->exists(),
                        'Đã có thông báo thanh toán. Cần thống nhất xử lý công nợ trước khi đổi hợp đồng.');
                }
            }
            $contract = HopDong::create(['ho_so_du_hoc_id' => $file->id, 'luot_ky' => ($previous?->luot_ky ?? 0) + 1,
                'so_hop_dong' => trim($data['so_hop_dong']), 'tong_usd' => $data['tong_usd'], 'trang_thai' => 'NHAP', 'nguoi_tao_id' => $request->user()->id]);
            Flow::event($file, $contract, $request->user(), 'TAO_LUOT_KY', 'Tạo lượt ký '.$contract->luot_ky.($previous ? ': '.$data['ly_do'] : ''),
                ['hop_dong_truoc_id' => $previous?->id], $contract->toArray());
            
            $this->appendFiles($request, $file, $contract, 'HP_GUI', true);

            // Kiểm tra file hợp đồng đã lưu.
            $version = DB::table('tep_hop_dong')
                ->where('hop_dong_id', $contract->id)
                ->where('loai', 'HP_GUI')
                ->latest('id')
                ->first();

            Flow::ensure($version !== null, 'Chưa lưu được file hợp đồng.');

            TepHopDong::verify(
                json_decode($version->files, true, flags: JSON_THROW_ON_ERROR),
                'hop-dong/'.$contract->id
            );

            // Tự động gửi hợp đồng cho học viên.
            $before = $contract->toArray();
            $contract->trang_thai = 'CHO_HOC_VIEN';
            $contract->phien_ban++;
            $contract->save();

            Flow::event(
                $file,
                $contract,
                $request->user(),
                'GUI',
                'HP gửi hợp đồng, mời học viên tải về và ký',
                $before,
                [...$contract->toArray(), 'tep_id' => $version->id],
                'STUDENT'
            );

            return response()->json(['data' => $contract], 201);

        });
    }

    public function upload(Request $request, string $hoSo, string $hopDong)
    {
        abort_unless(Flow::ready(), 503);
        $data = $request->validate(['phien_ban' => 'required|integer|min:0', 'loai' => 'required|in:HP_GUI,HOC_VIEN_KY,HAI_BEN_KY',
            'files' => 'required|array|min:1|max:20', 'files.*' => $request->input('loai') === 'HP_GUI'
                ? 'required|file|extensions:pdf,doc,docx,jpg,jpeg,png|max:10240'
                : 'required|file|mimes:pdf,jpg,jpeg,png|max:10240']);

        // Store only after authorization; failed transactions leave no published database reference.
        // Uncertain commit outcomes deliberately retain private orphan files for later reconciliation.
        return $this->change(function () use ($request, $hoSo, $hopDong, $data) {
            $file = Flow::dossier($request->user(), $hoSo);
            $contract = Flow::current($file, $hopDong, $data['phien_ban']);
            $kind = $data['loai'];
            $student = $request->user()->role === 'STUDENT';
            abort_unless($student ? $kind === 'HOC_VIEN_KY' : $kind !== 'HOC_VIEN_KY', 403);
            $allowed = match ($kind) {
                'HP_GUI' => ['NHAP'], 'HOC_VIEN_KY' => ['CHO_HOC_VIEN', 'CAN_NOP_LAI'], 'HAI_BEN_KY' => ['CHO_HP_KY', 'CHO_ADMIN']
            };
            Flow::ensure(in_array($contract->trang_thai, $allowed, true), 'Không thể tải loại bản này ở trạng thái hiện tại.');
            $this->appendFiles($request, $file, $contract, $kind);

            return response()->json(['data' => $contract], 201);
        });
    }

    private function appendFiles(Request $request, HoSoDuHoc $file, HopDong $contract, string $kind, bool $initial = false): void
    {
        $before = $contract->toArray();
        $allowed = $initial ? ['pdf', 'doc', 'docx'] : ($kind === 'HP_GUI' ? ['pdf', 'doc', 'docx', 'jpg', 'png'] : ['pdf', 'jpg', 'png']);
        $files = TepHopDong::store($request->file('files'), 'hop-dong/'.$contract->id, $allowed);
        $version = (int) DB::table('tep_hop_dong')->where('hop_dong_id', $contract->id)->where('loai', $kind)->max('phien_ban') + 1;
        $id = DB::table('tep_hop_dong')->insertGetId(['hop_dong_id' => $contract->id, 'loai' => $kind, 'phien_ban' => $version,
            'files' => json_encode($files, JSON_THROW_ON_ERROR), 'nguoi_tai_len_id' => $request->user()->id, 'created_at' => now('UTC')]);
        $contract->trang_thai = match ($kind) {
            'HP_GUI' => 'NHAP', 'HOC_VIEN_KY' => 'CHO_KIEM_TRA', 'HAI_BEN_KY' => 'CHO_ADMIN'
        };
        $contract->phien_ban++;
        $contract->save();
        $label = match ($kind) {
            'HP_GUI' => 'bản HP gửi', 'HOC_VIEN_KY' => 'bản học viên ký', 'HAI_BEN_KY' => 'bản hai bên ký, chờ Admin kiểm tra'
        };
        Flow::event($file, $contract, $request->user(), 'TAI_'.$kind, 'Đã tải '.$label.' · phiên bản '.$version,
            $before, [...$contract->toArray(), 'tep_id' => $id], $kind === 'HP_GUI' ? null : 'HP');
    }

    public function act(Request $request, string $hoSo, string $hopDong)
    {
        abort_unless(in_array($request->user()->role, ['ADMIN', 'STAFF'], true), 403);
        abort_unless(Flow::ready(), 503);
        $data = $request->validate(['phien_ban' => 'required|integer|min:0',
            'thao_tac' => 'required|in:GUI,DUYET_HOC_VIEN,YEU_CAU_LAI,TRA_HP,XAC_NHAN', 'ly_do' => 'nullable|string|max:2000']);

        return $this->change(function () use ($request, $hoSo, $hopDong, $data) {
            $file = Flow::dossier($request->user(), $hoSo);
            $contract = Flow::current($file, $hopDong, $data['phien_ban']);
            $action = $data['thao_tac'];
            if (in_array($action, ['TRA_HP', 'XAC_NHAN'], true)) {
                abort_unless($request->user()->role === 'ADMIN', 403);
            }
            [$from, $to, $label] = match ($action) {
                'GUI' => ['NHAP', 'CHO_HOC_VIEN', 'HP gửi hợp đồng, mời học viên tải về và ký'],
                'DUYET_HOC_VIEN' => ['CHO_KIEM_TRA', 'CHO_HP_KY', 'Bản học viên ký đã được chấp nhận, chờ HP ký'],
                'YEU_CAU_LAI' => ['CHO_KIEM_TRA', 'CAN_NOP_LAI', 'Yêu cầu học viên nộp lại bản đã ký'],
                'TRA_HP' => ['CHO_ADMIN', 'CHO_HP_KY', 'Yêu cầu HP bổ sung bản hai bên ký'],
                'XAC_NHAN' => ['CHO_ADMIN', 'HOAN_TAT', 'Hợp đồng đã hoàn tất ký hai bên. Học viên tải bản hoàn chỉnh để lưu giữ'],
            };
            Flow::ensure($contract->trang_thai === $from, 'Trạng thái đã thay đổi hoặc chưa đủ điều kiện thao tác.');
            if (in_array($action, ['YEU_CAU_LAI', 'TRA_HP'], true)) {
                Flow::ensure(trim($data['ly_do'] ?? '') !== '', 'Cần ghi rõ lý do yêu cầu nộp lại.');
            }
            $kind = match ($action) {
                'GUI' => 'HP_GUI', 'XAC_NHAN', 'TRA_HP' => 'HAI_BEN_KY', default => 'HOC_VIEN_KY'
            };
            $version = DB::table('tep_hop_dong')->where('hop_dong_id', $contract->id)->where('loai', $kind)->latest('id')->first();
            Flow::ensure($version !== null, 'Thiếu bản hợp đồng cần kiểm tra.');
            TepHopDong::verify(json_decode($version->files, true, flags: JSON_THROW_ON_ERROR), 'hop-dong/'.$contract->id);
            $before = $contract->toArray();
            $contract->trang_thai = $to;
            $contract->phien_ban++;
            if ($action === 'XAC_NHAN') {
                $contract->nguoi_xac_nhan_id = $request->user()->id;
                $contract->hoan_tat_luc = now('UTC');
            }
            $contract->save();
            Flow::event($file, $contract, $request->user(), $action, $label.(! empty($data['ly_do']) ? ': '.$data['ly_do'] : ''),
                $before, [...$contract->toArray(), 'tep_id' => $version->id], $action === 'TRA_HP' ? 'HP' : 'STUDENT');

            return response()->json(['data' => $contract]);
        });
    }

    public function download(Request $request, string $hoSo, string $hopDong, string $tep, string $index)
    {
        QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        abort_unless(Flow::ready(), 503);
        $contract = HopDong::where('ho_so_du_hoc_id', $hoSo)->findOrFail($hopDong);
        $version = DB::table('tep_hop_dong')->where('hop_dong_id', $contract->id)->where('id', $tep)->first();
        abort_unless($version, 404);
        if ($request->user()->role === 'STUDENT') {
            abort_if($contract->trang_thai === 'NHAP' || ($version->loai === 'HAI_BEN_KY' && $contract->trang_thai !== 'HOAN_TAT'), 404);
            if ($version->loai !== 'HOC_VIEN_KY') {
                abort_unless((int) DB::table('tep_hop_dong')->where('hop_dong_id', $contract->id)->where('loai', $version->loai)->max('id') === (int) $version->id, 404);
            }
        }
        $files = json_decode($version->files, true, flags: JSON_THROW_ON_ERROR);
        abort_unless(isset($files[(int) $index]), 404);

        return TepHopDong::download($files[(int) $index], 'hop-dong/'.$contract->id);
    }

    private function change(callable $callback)
    {
        try {
            return DB::transaction($callback);
        } catch (QueryException|FilesystemException $exception) {
            report($exception);

            return response()->json(['message' => 'Không xác nhận được thao tác. Vui lòng tải lại trước khi thử lại.'], 503);
        }
    }
}
