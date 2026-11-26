<?php

namespace App\Support;

use App\Models\DangKyTruong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use App\Models\PhienBanGiayTo;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Per-school facts. All writers serialize on the dossier; dates are always supplied by a human. */
class QuyTrinhTruong
{
    public const CODES = ['NOP_HO_SO_TRUONG','PHONG_VAN_TRUONG','NHAN_INVOICE','DONG_HOC_PHI',
        'NHAN_CODE_THU_MOI','NOP_HO_SO_VISA','CHO_KET_QUA_VISA','NHAN_VISA','CHUAN_BI_XUAT_CANH','XUAT_CANH'];
    public const EVENTS = ['NOP_HO_SO','PHONG_VAN','TUYEN_SINH','INVOICE','CHUNG_TU_HOC_PHI','XAC_NHAN_HOC_PHI',
        'THU_MOI','NOP_VISA','KET_QUA_VISA','NHAN_VISA','LICH_BAY','XUAT_CANH'];

    public static function ready(): bool
    {
        return Schema::hasColumns('dang_ky_truong',['quy_trinh','phien_ban_quy_trinh'])
            && Schema::hasColumns('lich_su_dang_ky_truong',['ma_yeu_cau','phien_ban','dau_vao_sha256','truoc','sau']);
    }

    public static function guardLegacyWrite(HoSoDuHoc $file, DangKyTruong $row): void
    {
        if (self::ready() && ($row->phien_ban_quy_trinh > 0 || self::official($file)?->id === $row->id)) {
            QuyenDangKyTruong::loi('Cập nhật sự kiện tại Bước 04–13; không sửa đè trạng thái hoặc lịch sử trường.');
        }
    }

    public static function rules(): array
    {
        return ['ma_yeu_cau'=>['required','uuid'],'phien_ban'=>['required','integer','min:0'],
            'su_kien'=>['required','in:'.implode(',',self::EVENTS)],
            'phien_ban_lua_chon'=>['nullable','integer','min:0'],
            'ngay'=>['nullable','date_format:Y-m-d\TH:i:sP'],
            'han_thanh_toan'=>['nullable','date_format:Y-m-d'],
            'yeu_cau'=>['nullable','in:CHUA_XAC_DINH,CO,KHONG'],
            'trang_thai'=>['nullable','in:CHO_PHONG_VAN,CHO_KET_QUA,DAU,TRUOT,CAN_BO_SUNG,DA_NOP'],
            'ly_do'=>['nullable','string','max:4000'],
            'chung_tu_id'=>['nullable','uuid']];
    }

    private static function ensure(bool $condition, string $message): void
    {
        if (!$condition) throw ValidationException::withMessages(['quy_trinh'=>$message]);
    }

    private static function date(array $data, ?string $after = null, bool $future = false): string
    {
        self::ensure(!empty($data['ngay']), 'Cần nhập ngày thực tế; hệ thống không tự ghi ngày.');
        $date = CarbonImmutable::parse($data['ngay'])->utc();
        self::ensure($future || !$date->isFuture(), 'Ngày thực tế không được ở tương lai.');
        self::ensure(!$after || $date->gte(CarbonImmutable::parse($after)), 'Ngày không được trước công đoạn liên quan.');
        return $date->toISOString();
    }

    public static function admitted(DangKyTruong $row): bool
    {
        return $row->ngay_nop && !$row->ngay_nop->isFuture() && !$row->ket_thuc_theo_duoi_luc
            && $row->trang_thai === 'DAU' && !self::failed($row) && $row->ngay_ket_qua
            && !$row->ngay_ket_qua->isFuture() && $row->ngay_ket_qua->gte($row->ngay_nop);
    }

    public static function eligible(DangKyTruong $row): bool
    {
        $date = $row->quy_trinh['invoice']['ngay'] ?? null;
        return self::admitted($row) && $date && !CarbonImmutable::parse($date)->isFuture()
            && CarbonImmutable::parse($date)->gte($row->ngay_ket_qua);
    }

    // The latest existing choice history is the tuition selection, not payment confirmation.
    public static function selected(HoSoDuHoc $file): ?DangKyTruong
    {
        $choice = $file->lichSuChonTruong()->latest('id')->first();
        if (!$choice || !$choice->chuong_trinh_sau_id) return null;
        $row = $file->dangKyTruong()->find($choice->dang_ky_truong_id);
        return $row && $row->chuong_trinh_truong_id === $choice->chuong_trinh_sau_id
            && (self::eligible($row) || !empty($row->quy_trinh['hoc_phi']['xac_nhan_luc'])) ? $row : null;
    }

    public static function actor(NguoiDung $user): array
    {
        return ['id'=>$user->id, 'ten'=>$user->nhanVien?->ho_ten ?? $user->hocSinh?->ho_ten ?? ($user->role==='ADMIN'?'Quản trị viên':'Người dùng #'.$user->id), 'vai_tro'=>$user->role];
    }

    private static function failed(DangKyTruong $row): bool
    {
        return $row->trang_thai === 'TRUOT' || ($row->quy_trinh['phong_van']['trang_thai'] ?? null) === 'TRUOT';
    }

    public static function official(HoSoDuHoc $file): ?DangKyTruong
    {
        $choice = $file->lichSuChonTruong()->latest('id')->first();
        if (!$choice || !$file->chuong_trinh_truong_id || $choice->chuong_trinh_sau_id !== $file->chuong_trinh_truong_id) return null;
        $row = $file->dangKyTruong()->find($choice->dang_ky_truong_id);
        return $row && $row->chuong_trinh_truong_id === $file->chuong_trinh_truong_id && !empty($row->quy_trinh['hoc_phi']['xac_nhan_luc']) ? $row : null;
    }

    public static function legacyReview(HoSoDuHoc $file): bool
    {
        // Never guess which school old dossier-wide milestones belonged to.
        return self::ready() && !$file->dangKyTruong()->where('phien_ban_quy_trinh','>',0)->exists()
            && $file->tienDoHoSo()->whereHas('giaiDoanHoSo',fn ($q)=>$q->whereIn('ma_giai_doan',array_slice(self::CODES,1)))
                ->where('trang_thai','COMPLETED')->exists();
    }

    public static function choiceLocked(HoSoDuHoc $file): bool
    {
        return self::ready() && $file->dangKyTruong()->get()->contains(fn ($r) => !empty($r->quy_trinh['hoc_phi']['xac_nhan_luc']));
    }

    public static function read(HoSoDuHoc $file, NguoiDung $user): array
    {
        if (!self::ready()) return ['san_sang'=>false,'items'=>[]];
        $rows = $file->dangKyTruong()->with('chuongTrinhTruong.truong')->orderByRaw('thu_tu_uu_tien IS NULL')
            ->orderBy('thu_tu_uu_tien')->orderBy('id')->get();
        $eligible = $rows->filter(fn ($r) => self::eligible($r));
        $suggestion = $eligible->first();
        $pendingHigher = $suggestion && $rows->contains(fn ($r) => $r->ngay_nop && !$r->ket_thuc_theo_duoi_luc
            && !self::failed($r) && !self::eligible($r) && $r->thu_tu_uu_tien
            && $suggestion->thu_tu_uu_tien && $r->thu_tu_uu_tien < $suggestion->thu_tu_uu_tien);
        $official = self::official($file);
        $selected = self::selected($file);
        $documentsComplete = QuyTrinhBuoc03::review($file)['hoan_thanh'];
        $canSubmit = $documentsComplete && Buoc02::reception($file);
        return ['san_sang'=>true,'can_ra_soat_du_lieu_cu'=>self::legacyReview($file), 'can_cap_nhat'=>!self::legacyReview($file) && in_array($user->role,['ADMIN','STAFF'],true) && $file->trang_thai === 'DANG_XU_LY',
            'can_tai_chung_tu'=>!self::legacyReview($file) && $file->trang_thai === 'DANG_XU_LY',
            'de_xuat_id'=>$suggestion?->id,'con_nguyen_vong_cao_hon_dang_cho'=>(bool)$pendingHigher,
            'chinh_thuc_id'=>$official?->id,'dang_chon_id'=>$selected?->id,'can_chon_truong'=>!self::legacyReview($file) && $file->trang_thai==='DANG_XU_LY' && !self::choiceLocked($file),'khoa_truong'=>self::choiceLocked($file),
            'phien_ban_lua_chon'=>(int)$file->lichSuChonTruong()->max('id'),
            'chuong_trinh_hien_tai_id'=>$file->chuong_trinh_truong_id,
            'buoc_03_hoan_thanh'=>$documentsComplete,
            'dieu_kien_nop'=>$canSubmit,
            'buoc'=>self::stages($file),
            'items'=>$rows->map(fn ($r) => [
                'id'=>$r->id,'thu_tu_uu_tien'=>$r->thu_tu_uu_tien,
                'ten_truong'=>$r->chuongTrinhTruong->truong->ten_truong,
                'trang_thai'=>$r->trang_thai,'ngay_nop'=>$r->ngay_nop?->toISOString(),
                'ngay_ket_qua'=>$r->ngay_ket_qua?->toISOString(),
                'da_duyet'=>$r->trang_thai_phe_duyet === 'DA_DUYET',
                'da_ngung'=>(bool)$r->ket_thuc_theo_duoi_luc,
                'du_dieu_kien_invoice'=>self::admitted($r),'du_dieu_kien_chon'=>self::eligible($r),
                'phien_ban'=>(int)$r->phien_ban_quy_trinh,
                'quy_trinh'=>self::publicState($r->quy_trinh ?? []),
                'buoc'=>self::schoolStages($r,$canSubmit,$official?->id),
            ])->all()];
    }

    public static function publicState(array $state): array
    {
        // Only approved business fields. Private storage paths and uploader IDs never reach public APIs.
        $out = [];
        foreach (['phong_van','tuyen_sinh','invoice','hoc_phi','thu_moi','nop_visa','ket_qua_visa','nhan_visa','lich_bay','xuat_canh'] as $key) {
            if (!isset($state[$key])) continue;
            $item = $state[$key];
            $out[$key] = \Illuminate\Support\Arr::only($item, ['ngay','ngay_ket_qua','yeu_cau','trang_thai','han_thanh_toan','ly_do','xac_nhan_luc','chung_tu_id','lan','yeu_cau_bo_sung','yeu_cau_luc','nguoi_xac_nhan','nguoi_yeu_cau']);
            if (isset($item['files'])) $out[$key]['files'] = array_map(fn ($f) => \Illuminate\Support\Arr::only($f, ['id','ten_file_goc','mime_type','kich_thuoc','ngay','created_at','nguoi_tai']), $item['files']);
        }
        return $out;
    }

    public static function write(NguoiDung $user, string $hoSo, int $id, array $data, ?UploadedFile $upload = null): DangKyTruong
    {
        self::ensure(in_array($user->role,['ADMIN','STAFF','STUDENT'],true),'Không có quyền thao tác.');
        abort_if($user->role === 'STUDENT' && ($data['su_kien'] !== 'CHUNG_TU_HOC_PHI' || !$upload),403);
        if (!self::ready()) QuyenDangKyTruong::loi('Quy trình trường đang chờ triển khai cấu trúc dữ liệu.',503);
        return DB::transaction(function () use ($user,$hoSo,$id,$data,$upload) {
            $file = QuyenGiayTo::lockFile($user,$hoSo);
            self::ensure(!self::legacyReview($file),'Hồ sơ có mốc xử lý cũ chưa gắn với trường. Cần đối chiếu dữ liệu trước khi chuyển sang quy trình mới.');
            $row = $file->dangKyTruong()->whereKey($id)->lockForUpdate()->firstOrFail();
            $hashData = \Illuminate\Support\Arr::except($data,['file']);
            $hash = hash('sha256',json_encode([$hashData,$upload ? hash_file('sha256',$upload->getRealPath()) : null],JSON_THROW_ON_ERROR));
            $prior = DB::table('lich_su_dang_ky_truong')->where('dang_ky_truong_id',$id)->where('ma_yeu_cau',$data['ma_yeu_cau'])->first();
            if ($prior) {
                if ($prior->nguoi_thuc_hien_id != $user->id || !hash_equals($prior->dau_vao_sha256,$hash)) QuyenDangKyTruong::loi('Mã yêu cầu đã dùng cho dữ liệu khác.');
                return $row;
            }
            if ((int)$data['phien_ban'] !== (int)$row->phien_ban_quy_trinh) QuyenDangKyTruong::loi('Dữ liệu trường đã thay đổi. Hãy tải lại.');
            self::ensure(!$row->ket_thuc_theo_duoi_luc && $row->trang_thai !== 'RUT','Đăng ký đã ngừng theo đuổi.');
            $before = $row->quy_trinh ?? [];
            $beforeStatus = $row->trang_thai;
            $next = self::apply($file,$row,$user,$data,$before,$upload !== null);
            $meta = null;
            try {
                if ($upload) {
                    $kind = ['INVOICE'=>'invoice','CHUNG_TU_HOC_PHI'=>'hoc_phi','THU_MOI'=>'thu_moi'][$data['su_kien']];
                    $meta = self::storeFile($row,$upload,$data,$user);
                    $next[$kind]['files'][] = $meta;
                    if ($kind === 'hoc_phi') $next[$kind]['chung_tu_id'] = $meta['id'];
                }
                self::ensure($before !== $next || $data['su_kien'] === 'NOP_HO_SO','Thông tin không thay đổi.');
                $row->quy_trinh = $next;
                $row->phien_ban_quy_trinh = (int)$row->phien_ban_quy_trinh + 1;
                $row->nguoi_cap_nhat_id = $user->id;
                $row->save();
                DB::table('lich_su_dang_ky_truong')->insert(['dang_ky_truong_id'=>$id,'ma_yeu_cau'=>$data['ma_yeu_cau'],
                    'trang_thai_truoc'=>$beforeStatus,'trang_thai_sau'=>$row->trang_thai,
                    'ngay_nop_thuc_te'=>$data['su_kien']==='NOP_HO_SO' ? $row->ngay_nop : null,
                    'ngay_ket_qua'=>$data['su_kien']==='TUYEN_SINH' ? $row->ngay_ket_qua : null,
                    'noi_dung_ket_qua'=>$data['su_kien']==='TUYEN_SINH' ? $row->noi_dung_ket_qua : null,
                    'su_kien'=>$data['su_kien'],'phien_ban'=>$row->phien_ban_quy_trinh,'dau_vao_sha256'=>$hash,
                    'truoc'=>json_encode($before,JSON_THROW_ON_ERROR),'sau'=>json_encode($next,JSON_THROW_ON_ERROR),
                    'nguoi_thuc_hien_id'=>$user->id,'created_at'=>now()]);
                self::sync($file,$user);
                return $row;
            } catch (\Throwable $e) {
                if ($meta) Storage::disk(FileGiayTo::DISK)->delete($meta['duong_dan_file']);
                throw $e;
            }
        }, 1);
    }

    private static function apply(HoSoDuHoc $file, DangKyTruong $row, NguoiDung $user, array $data, array $s, bool $upload): array
    {
        $event = $data['su_kien'];
        if ($event === 'NOP_HO_SO') {
            self::ensure($row->trang_thai === 'CHUAN_BI' && !$row->ngay_nop,'Trường đã được nộp hoặc không còn chờ nộp.');
            self::ensure(collect($row->only(['ngay_phong_van','ngay_ket_qua','noi_dung_ket_qua','ngay_rut','ly_do_rut','chot_giay_to_luc']))->every(fn ($v)=>$v===null), 'Đăng ký đã có dữ liệu xử lý cần rà soát; không ghi đè.');
            if (Schema::hasTable('lan_nop_truong')) self::ensure(!$row->lanNop()->exists(),'Đăng ký đã có lịch sử nộp.');
            $date = self::date($data);
            app(DieuKienNopSauBuoc03::class)->check($file,$date);
            app(DieuKienNopBuoc02::class)->check($file,$row,$date,null,false,false,false);
            $row->trang_thai = 'DA_NOP'; $row->ngay_nop = $date;
            $s['phong_van'] = ['yeu_cau'=>'CHUA_XAC_DINH'];
            return $s;
        }
        self::ensure($row->ngay_nop !== null,'Chỉ cập nhật trường đã thực sự nộp hồ sơ.');
        $submitted = $row->ngay_nop->toISOString();
        if ($event === 'PHONG_VAN') {
            self::ensure(empty($s['invoice']) && empty($s['hoc_phi']) && self::official($file)?->id !== $row->id,
                'Trường đã có Invoice hoặc đã xác nhận chính thức; không ghi đè kết quả trước đó.');
        }
        if ($event === 'PHONG_VAN') {
            $requirement = $data['yeu_cau'] ?? null;
            self::ensure(in_array($requirement,['CHUA_XAC_DINH','CO','KHONG'],true),'Chọn yêu cầu phỏng vấn.');
            $old = $s['phong_van'] ?? ['yeu_cau'=>'CHUA_XAC_DINH'];
            self::ensure(!in_array($old['trang_thai']??null,['DAU','TRUOT'],true),'Kết quả phỏng vấn đã ghi nhận; không ghi lại.');
            if ($requirement === 'CO') {
                $status = $data['trang_thai'] ?? 'CHO_PHONG_VAN';
                self::ensure(in_array($status,['CHO_PHONG_VAN','CHO_KET_QUA','DAU','TRUOT'],true),'Chọn tình trạng phỏng vấn hợp lệ.');
                self::ensure(!in_array($status,['DAU','TRUOT'],true) || ($old['trang_thai']??null)==='CHO_KET_QUA','Xác nhận đã phỏng vấn trước khi ghi kết quả.');
                self::ensure(($old['trang_thai']??null)!=='CHO_KET_QUA' || $status!=='CHO_PHONG_VAN','Không lùi về chờ phỏng vấn.');
                $result = in_array($status,['DAU','TRUOT'],true);
                // Status-only updates retain the interview date. A result date is a separate fact.
                $date = $old['ngay'] ?? null;
                if (!$result) {
                    if (!empty($data['ngay'])) $date = self::date($data,$submitted,$status==='CHO_PHONG_VAN');
                    elseif ($status === 'CHO_KET_QUA') $date = self::date(['ngay'=>$date],$submitted);
                    if (($old['trang_thai']??null) === 'CHO_KET_QUA') {
                        self::ensure($date === ($old['ngay']??null),'Ngày phỏng vấn thực tế đã ghi nhận; không ghi đè khi cập nhật trạng thái.');
                    }
                }
                $s['phong_van'] = ['yeu_cau'=>'CO','trang_thai'=>$status,'ngay'=>$date,
                    'ly_do'=>trim($data['ly_do']??($old['ly_do']??''))];
                if ($result) $s['phong_van']['ngay_ket_qua'] = self::date($data,$date??$submitted);
                if ($status==='TRUOT') self::ensure($s['phong_van']['ly_do']!=='','Nhập lý do phỏng vấn trượt.');
            } else {
                self::ensure(empty($old['trang_thai']) || $old['trang_thai']==='CHO_PHONG_VAN','Không đổi yêu cầu sau khi đã phỏng vấn.');
                $s['phong_van'] = ['yeu_cau'=>$requirement];
            }
        } elseif ($event === 'TUYEN_SINH') {
            self::ensure(in_array($data['trang_thai']??null,['DAU','TRUOT'],true),'Chọn kết quả tuyển sinh.');
            self::ensure(!in_array($row->trang_thai,['DAU','TRUOT'],true),'Kết quả tuyển sinh đã được ghi nhận.');
            self::ensure(!self::failed($row),'Trường đã trượt phỏng vấn.');
            self::ensure($data['trang_thai'] !== 'TRUOT' || (empty($s['invoice']) && self::official($file)?->id !== $row->id), 'Trường đã có Invoice hoặc đã được chọn; cần rà soát trước khi thay đổi kết quả.');
            $date = self::date($data,$submitted);
            $s['tuyen_sinh'] = ['trang_thai'=>$data['trang_thai'],'ngay'=>$date,'ly_do'=>trim($data['ly_do']??'')];
            if ($data['trang_thai']==='TRUOT') self::ensure($s['tuyen_sinh']['ly_do']!=='','Nhập lý do trượt.');
            $row->trang_thai = $data['trang_thai']; $row->ngay_ket_qua = $date;
            $row->noi_dung_ket_qua = $s['tuyen_sinh']['ly_do'] ?: 'Đã ghi nhận kết quả tuyển sinh.';
        } elseif ($event === 'INVOICE') {
            self::ensure(!self::failed($row),'Không ghi Invoice cho trường đã trượt.');
            self::ensure(self::admitted($row), 'Cần kết quả tuyển sinh đậu ở Bước 05 trước khi nhận Invoice.');
            self::ensure(empty($s['hoc_phi']['files']) && empty($s['hoc_phi']['xac_nhan_luc']),'Đã có chứng từ học phí; không đổi Invoice.');
            $date = self::date($data,$row->ngay_ket_qua->toISOString());
            if (!empty($s['invoice']['ngay'])) self::ensure($date === $s['invoice']['ngay'] && $upload,'Invoice đã ghi nhận. Chỉ bổ sung file cho cùng mốc.');
            self::ensure(empty($data['han_thanh_toan']) || $data['han_thanh_toan'] >= CarbonImmutable::parse($date)->setTimezone('Asia/Ho_Chi_Minh')->toDateString(), 'Hạn thanh toán không được trước ngày nhận Invoice.');
            $s['invoice'] = [...($s['invoice']??[]),'ngay'=>$date,'han_thanh_toan'=>$data['han_thanh_toan']??($s['invoice']['han_thanh_toan']??null)];
        } else {
            if (in_array($event,['CHUNG_TU_HOC_PHI','XAC_NHAN_HOC_PHI'],true)) {
                if (!isset($data['phien_ban_lua_chon']) || (int)$data['phien_ban_lua_chon'] !== (int)$file->lichSuChonTruong()->max('id')) QuyenDangKyTruong::loi('Lựa chọn trường đã thay đổi. Hãy tải lại trước khi xử lý chứng từ.');
                self::ensure(self::selected($file)?->id === $row->id && self::eligible($row),'Chọn trường đã có Invoice hợp lệ tại Bước 07 trước khi xử lý học phí.');
                self::ensure(!self::choiceLocked($file),'Học phí đã xác nhận; trường chính thức đã khóa.');
            } else self::ensure(self::official($file)?->id === $row->id,'Cần xác nhận học phí của trường chính thức tại Bước 07 trước khi tiếp tục.');
            if ($event === 'CHUNG_TU_HOC_PHI') {
                self::ensure($upload && !empty($s['invoice']['ngay']),'Cần Invoice và file chứng từ chuyển tiền.');
                self::ensure(empty($s['hoc_phi']['xac_nhan_luc']),'Học phí đã xác nhận; không thay chứng từ.');
                $s['hoc_phi'] = [...($s['hoc_phi']??[]),'ngay'=>self::date($data,$s['invoice']['ngay']),'trang_thai'=>'CHO_XAC_NHAN'];
                unset($s['hoc_phi']['yeu_cau_bo_sung'],$s['hoc_phi']['yeu_cau_luc'],$s['hoc_phi']['nguoi_yeu_cau']);
            } elseif ($event === 'XAC_NHAN_HOC_PHI') {
                self::ensure(!empty($s['hoc_phi']['files']) && ($s['hoc_phi']['trang_thai']??null)==='CHO_XAC_NHAN','Chưa có chứng từ chờ xác nhận.');
                self::ensure(($data['chung_tu_id']??null) === $s['hoc_phi']['chung_tu_id'],'Chứng từ đã thay đổi. Hãy tải lại.');
                if (($data['trang_thai']??null)==='CAN_BO_SUNG') {
                    self::ensure(trim($data['ly_do']??'')!=='','Nhập nội dung yêu cầu bổ sung chứng từ.');
                    $s['hoc_phi']['trang_thai']='CAN_BO_SUNG';
                    $s['hoc_phi']['yeu_cau_bo_sung']=trim($data['ly_do']);
                    $s['hoc_phi']['yeu_cau_luc']=now()->toISOString();
                    $s['hoc_phi']['nguoi_yeu_cau']=self::actor($user);
                } else {
                    self::ensure(empty($data['trang_thai']) || $data['trang_thai']==='DA_NOP','Chọn kết quả kiểm tra chứng từ.');
                    $s['hoc_phi']['xac_nhan_luc'] = self::date($data,$s['hoc_phi']['ngay']);
                    $s['hoc_phi']['nguoi_xac_nhan']=self::actor($user);
                    $s['hoc_phi']['trang_thai'] = 'DA_NOP';
                    $file->chuong_trinh_truong_id=$row->chuong_trinh_truong_id;
                    $file->save();
                }
            } else {
                self::ensure(!empty($s['hoc_phi']['xac_nhan_luc']),'Xác nhận đã nộp học phí trường trước khi tiếp tục.');
                if ($event === 'THU_MOI') {
                    $date = self::date($data,$s['hoc_phi']['xac_nhan_luc']);
                    if (!empty($s['thu_moi']['ngay'])) self::ensure($date === $s['thu_moi']['ngay'] && $upload,'Thư mời đã ghi nhận; chỉ bổ sung file cùng mốc.');
                    $s['thu_moi'] = [...($s['thu_moi']??[]),'ngay'=>$date];
                } elseif ($event === 'NOP_VISA') {
                    self::ensure(!empty($s['thu_moi']['ngay']),'Chờ nhận Code / Thư mời.');
                    self::ensure(empty($s['nop_visa']) || ($s['ket_qua_visa']['trang_thai']??null)==='TRUOT','Hồ sơ visa đang xử lý hoặc đã đậu.');
                    if (!empty($s['nop_visa'])) self::ensure(trim($data['ly_do']??'')!=='','Nhập phương án/lý do nộp lại visa.');
                    $s['nop_visa'] = ['ngay'=>self::date($data,$s['ket_qua_visa']['ngay']??$s['thu_moi']['ngay']),
                        'lan'=>($s['nop_visa']['lan']??0)+1,'ly_do'=>trim($data['ly_do']??'')];
                    unset($s['ket_qua_visa']);
                } elseif ($event === 'KET_QUA_VISA') {
                    self::ensure(!empty($s['nop_visa']) && empty($s['ket_qua_visa']),'Cần lần nộp visa đang chờ kết quả.');
                    self::ensure(in_array($data['trang_thai']??null,['DAU','TRUOT'],true),'Chọn kết quả visa.');
                    if ($data['trang_thai']==='TRUOT') self::ensure(trim($data['ly_do']??'')!=='','Nhập lý do visa trượt và chờ phương án xử lý.');
                    $s['ket_qua_visa'] = ['trang_thai'=>$data['trang_thai'],'ngay'=>self::date($data,$s['nop_visa']['ngay']),'ly_do'=>trim($data['ly_do']??'')];
                } elseif ($event === 'NHAN_VISA') {
                    self::ensure(($s['ket_qua_visa']['trang_thai']??null)==='DAU' && empty($s['nhan_visa']),'Cần visa đậu và chưa ghi nhận đã nhận.');
                    $s['nhan_visa'] = ['ngay'=>self::date($data,$s['ket_qua_visa']['ngay'])];
                } elseif ($event === 'LICH_BAY') {
                    self::ensure(!empty($s['nhan_visa']) && empty($s['xuat_canh']),'Nhận visa trước khi chuẩn bị xuất cảnh.');
                    $s['lich_bay'] = ['ngay'=>self::date($data,$s['nhan_visa']['ngay'],true),'ly_do'=>trim($data['ly_do']??'')];
                } elseif ($event === 'XUAT_CANH') {
                    self::ensure(!empty($s['nhan_visa']) && empty($s['xuat_canh']),'Chỉ xác nhận xuất cảnh sau khi nhận visa.');
                    self::ensure(!empty($s['lich_bay']['ngay']),'Cần hoàn thành chuẩn bị lịch bay tại Bước 12 trước khi xác nhận xuất cảnh.');
                    $s['xuat_canh'] = ['ngay'=>self::date($data,$s['nhan_visa']['ngay'])];
                }
            }
        }
        return $s;
    }

    private static function storeFile(DangKyTruong $row, UploadedFile $upload, array $data, NguoiDung $user): array
    {
        $id = (string)Str::uuid();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getRealPath());
        $ext = ['application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg'][$mime];
        $path = 'quy-trinh-truong/'.$row->id.'/'.$id.'.'.$ext;
        $disk = Storage::disk(FileGiayTo::DISK);
        self::ensure((bool)$disk->putFileAs(dirname($path),$upload,basename($path)),'Không lưu được file.');
        return ['id'=>$id,'disk'=>FileGiayTo::DISK,'duong_dan_file'=>$path,
            'ten_file_goc'=>preg_replace('/[\x00-\x1F\x7F]/u','',basename(str_replace('\\','/',$upload->getClientOriginalName()))),
            'mime_type'=>$mime,'kich_thuoc'=>$upload->getSize(),'sha256'=>hash_file('sha256',$upload->getRealPath()),
            'ngay'=>$data['ngay'],'created_at'=>now()->toISOString(),'nguoi_tai'=>self::actor($user)];
    }

    public static function download(NguoiDung $user, string $hoSo, int $id, string $fileId, bool $inline)
    {
        $file = QuyenDangKyTruong::hoSo($user)->findOrFail($hoSo);
        $row = $file->dangKyTruong()->findOrFail($id);
        foreach (['invoice','hoc_phi','thu_moi'] as $kind) {
            foreach ($row->quy_trinh[$kind]['files']??[] as $meta) if ($meta['id']===$fileId) {
                $version = new PhienBanGiayTo([...$meta,'so_phien_ban'=>1]);
                abort_unless(RaSoatNopTruong::validFile($version,'quy-trinh-truong/'.$id),404);
                return FileGiayTo::stream($version,'quy-trinh-truong/'.$id,$inline);
            }
        }
        abort(404);
    }

    /** A missing prerequisite has no state or label. Facts remain visible independently per school. */
    public static function schoolStages(DangKyTruong $row, bool $canSubmit, ?int $officialId): array
    {
        $state = array_fill_keys(self::CODES,['trang_thai'=>null,'ngay'=>null,'nhan'=>null]);
        $set = function ($code,$status,$label,$date=null) use (&$state) { $state[$code]=['trang_thai'=>$status,'nhan'=>$label,'ngay'=>$date]; };
        $s = $row->quy_trinh ?? [];
        $active = !$row->ket_thuc_theo_duoi_luc && $row->trang_thai !== 'RUT';
        $approved = $row->trang_thai_phe_duyet==='DA_DUYET' && $row->xet_duyet_luc && $row->nguoi_xet_duyet_id && $row->thu_tu_uu_tien;
        if ($row->ngay_nop) $set('NOP_HO_SO_TRUONG','COMPLETED','Đã nộp hồ sơ',$row->ngay_nop->toISOString());
        elseif ($canSubmit && $approved && $active && $row->trang_thai==='CHUAN_BI') $set('NOP_HO_SO_TRUONG','NOT_STARTED','Chờ nộp hồ sơ');
        if (!$row->ngay_nop || !$active) return $state;
        $interview=$s['phong_van']??[];
        $passed = self::admitted($row);
        if (self::failed($row)) $set('PHONG_VAN_TRUONG','NEEDS_SUPPLEMENT',$row->trang_thai==='TRUOT'?'Tuyển sinh trượt':'Phỏng vấn trượt');
        elseif ($passed) $set('PHONG_VAN_TRUONG','COMPLETED',$row->trang_thai==='DAU'?'Tuyển sinh đậu':(($interview['yeu_cau']??null)==='KHONG'?'Không yêu cầu phỏng vấn':'Phỏng vấn đậu'));
        else $set('PHONG_VAN_TRUONG','PROCESSING',match($interview['trang_thai']??null) {
            'CHO_KET_QUA'=>'Chờ kết quả phỏng vấn',
            'CHO_PHONG_VAN'=>'Chờ phỏng vấn',
            'DAU'=>'Chờ kết quả tuyển sinh',
            default=>'Chờ kết quả tuyển sinh',
        });
        if (!empty($s['invoice']['ngay'])) $set('NHAN_INVOICE','COMPLETED','Đã nhận Invoice',$s['invoice']['ngay']);
        elseif ($passed && !self::failed($row)) $set('NHAN_INVOICE','PROCESSING','Chờ Invoice');
        $paid=!empty($s['hoc_phi']['xac_nhan_luc']);
        if ($paid) $set('DONG_HOC_PHI','COMPLETED','Đã xác nhận học phí',$s['hoc_phi']['xac_nhan_luc']);
        elseif (self::eligible($row) && ($s['hoc_phi']['trang_thai']??null)==='CAN_BO_SUNG') $set('DONG_HOC_PHI','NEEDS_SUPPLEMENT','Cần bổ sung chứng từ');
        elseif (self::eligible($row) && !empty($s['hoc_phi']['files'])) $set('DONG_HOC_PHI','PROCESSING','Chờ xác nhận học phí');
        elseif (self::eligible($row)) $set('DONG_HOC_PHI','NOT_STARTED','Chờ chọn trường và nộp học phí');
        if ($officialId!==$row->id || !$paid) return $state;
        if (!empty($s['thu_moi']['ngay'])) $set('NHAN_CODE_THU_MOI','COMPLETED','Đã nhận Code / thư mời',$s['thu_moi']['ngay']);
        elseif ($paid) $set('NHAN_CODE_THU_MOI','PROCESSING','Chờ nhận Code / thư mời');
        if (!empty($s['nop_visa']['ngay'])) $set('NOP_HO_SO_VISA','COMPLETED','Đã nộp hồ sơ visa',$s['nop_visa']['ngay']);
        elseif (!empty($s['thu_moi']['ngay'])) $set('NOP_HO_SO_VISA','PROCESSING','Chờ nộp hồ sơ visa');
        $visa=$s['ket_qua_visa']['trang_thai']??null;
        if ($visa) $set('CHO_KET_QUA_VISA',$visa==='DAU'?'COMPLETED':'NEEDS_SUPPLEMENT',$visa==='DAU'?'Visa đậu':'Visa trượt',$visa==='DAU'?$s['ket_qua_visa']['ngay']:null);
        elseif (!empty($s['nop_visa']['ngay'])) $set('CHO_KET_QUA_VISA','PROCESSING','Chờ kết quả visa');
        if (!empty($s['nhan_visa']['ngay'])) $set('NHAN_VISA','COMPLETED','Đã nhận visa',$s['nhan_visa']['ngay']);
        elseif ($visa==='DAU') $set('NHAN_VISA','PROCESSING','Chờ nhận visa');
        if (!empty($s['nhan_visa']['ngay'])) {
            $prepared=!empty($s['lich_bay']['ngay']) || !empty($s['xuat_canh']);
            // A future flight completes preparation, not departure; never persist it as an actual completion date.
            $set('CHUAN_BI_XUAT_CANH',$prepared?'COMPLETED':'PROCESSING',!empty($s['xuat_canh'])?'Đã chuẩn bị xuất cảnh':($prepared?'Đã có lịch bay dự kiến':'Chờ cập nhật lịch bay'),$s['xuat_canh']['ngay']??null);
            if ($prepared) $set('XUAT_CANH',!empty($s['xuat_canh'])?'COMPLETED':'PROCESSING',!empty($s['xuat_canh'])?'Đã xuất cảnh':'Chờ xuất cảnh',$s['xuat_canh']['ngay']??null);
        }
        return $state;
    }

    public static function stages(HoSoDuHoc $file): array
    {
        $state=array_fill_keys(self::CODES,['trang_thai'=>null,'ngay'=>null,'nhan'=>null]);
        if (self::legacyReview($file)) {
            foreach ($file->tienDoHoSo()->with('giaiDoanHoSo')->get() as $row) {
                $code=$row->giaiDoanHoSo->ma_giai_doan;
                if (in_array($code,self::CODES,true) && in_array($row->trang_thai,['PROCESSING','COMPLETED','NEEDS_SUPPLEMENT'],true)) {
                    $state[$code]=['trang_thai'=>$row->trang_thai,'ngay'=>$row->ngay_hoan_thanh?->toISOString(),'nhan'=>'Mốc cũ · Cần đối chiếu trường'];
                }
            }
            return $state;
        }
        $rows=$file->dangKyTruong()->get();$official=self::official($file);
        $canSubmit=QuyTrinhBuoc03::review($file)['hoan_thanh'] && Buoc02::reception($file);
        $schools=$rows->map(fn($r)=>self::schoolStages($r,$canSubmit,$official?->id));
        foreach (array_slice(self::CODES,0,3) as $code) {
            $facts=$schools->map(fn($steps)=>$steps[$code])->filter(fn($s)=>$s['trang_thai']!==null);
            if ($facts->isEmpty()) continue;
            $completed=$facts->where('trang_thai','COMPLETED');
            $state[$code]=$completed->first() ?? $facts->firstWhere('trang_thai','PROCESSING') ?? $facts->firstWhere('trang_thai','NOT_STARTED') ?? $facts->first();
            if ($code==='NOP_HO_SO_TRUONG' && $completed->isNotEmpty()) $state[$code]['nhan']='Đã nộp '.$completed->count().' trường';
            if ($code==='PHONG_VAN_TRUONG' && $completed->isNotEmpty()) $state[$code]['nhan']='Đã có trường đủ điều kiện tiếp tục';
        }
        $selected=self::selected($file);
        if (!$official) {
            $tuition=$selected ? self::schoolStages($selected,$canSubmit,null)['DONG_HOC_PHI'] : $schools->map(fn($steps)=>$steps['DONG_HOC_PHI'])->first(fn($s)=>$s['trang_thai']!==null);
            if ($tuition) $state['DONG_HOC_PHI']=$tuition;
        }
        if ($official) {
            $steps=self::schoolStages($official,$canSubmit,$official->id);
            foreach (array_slice(self::CODES,3) as $code) $state[$code]=$steps[$code];
        }
        return $state;
    }

    public static function sync(HoSoDuHoc $file, NguoiDung $user): void
    {
        // Persist only actual completed milestones needed by existing payment eligibility.
        // Waiting states are projections: never invent a start or completion date.
        foreach (self::stages($file) as $code=>$state) {
            if (!$state['ngay'] || $state['trang_thai']!=='COMPLETED') continue;
            $row = $file->tienDoHoSo()->whereHas('giaiDoanHoSo',fn ($q)=>$q->where('ma_giai_doan',$code))->lockForUpdate()->first();
            if (!$row || $row->trang_thai==='COMPLETED') continue; // Preserve old actual milestones/history.
            $before = $row->only(['trang_thai','ngay_bat_dau','ngay_hoan_thanh','ghi_chu','noi_dung_cong_khai','ly_do_khong_ap_dung']);
            $row->trang_thai='COMPLETED'; $row->ngay_bat_dau=$state['ngay']; $row->ngay_hoan_thanh=$state['ngay'];
            $row->nguoi_cap_nhat_id=$user->id; $row->phien_ban=(int)$row->phien_ban+1; $row->save();
            $history=['ho_so_du_hoc_id'=>$file->id,'phien_ban'=>$row->phien_ban,'nguoi_cap_nhat_id'=>$user->id,
                'ly_do_thay_doi'=>'Tự cập nhật từ sự kiện thực tế của trường.'];
            foreach (['truoc'=>$before,'sau'=>$row->only(array_keys($before))] as $side=>$values) {
                foreach ($values as $key=>$value) $history[$key.'_'.$side]=$value;
            }
            $row->lichSu()->create($history);
        }
        ThanhToanHp::notifyEligible($file);
    }
}


