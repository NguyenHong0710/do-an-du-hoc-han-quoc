<?php

namespace App\Http\Controllers;

use App\Http\Requests\TaiTaiLieuTruongRequest;
use App\Support\QuyTrinhTruong;
use App\Support\QuyenDangKyTruong;
use App\Support\QuyenGiayTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuyTrinhTruongController extends Controller
{
    private function save(callable $operation)
    {
        try { return $operation(); }
        catch (\Illuminate\Database\QueryException|\League\Flysystem\FilesystemException $e) {
            report($e);
            QuyenDangKyTruong::loi('Chưa xác nhận được kết quả lưu. Hãy tải lại; yêu cầu gửi lại cùng mã sẽ không tạo bản ghi trùng.',503);
        }
    }

    public function show(Request $request, string $hoSo)
    {
        return DB::transaction(function () use ($request,$hoSo) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            return response()->json(['data'=>QuyTrinhTruong::read($file,$request->user())]);
        });
    }

    public function update(Request $request, string $hoSo, string $dangKy)
    {
        $rules = QuyTrinhTruong::rules();
        foreach (array_diff(array_keys($request->all()),array_keys($rules)) as $key) $rules[$key]=['missing'];
        $row = $this->save(fn () => QuyTrinhTruong::write($request->user(),$hoSo,(int)$dangKy,$request->validate($rules)));
        return response()->json(['message'=>'Đã lưu sự kiện và cập nhật công đoạn liên quan.','data'=>['phien_ban'=>$row->phien_ban_quy_trinh]]);
    }

    public function submitBatch(Request $request, string $hoSo)
    {
        $data = $request->validate(['ma_yeu_cau'=>['required','uuid'],'items'=>['required','array','min:1','max:100'],
            'items.*'=>['array:id,phien_ban,ngay'],'items.*.id'=>['required','integer','distinct'],
            'items.*.phien_ban'=>['required','integer','min:0'],'items.*.ngay'=>['required','date_format:Y-m-d\TH:i:sP']]);
        $this->save(fn () => DB::transaction(function () use ($request,$hoSo,$data) {
            QuyenGiayTo::lockFile($request->user(),$hoSo);
            $items = collect($data['items'])->sortBy('id');
            foreach ($items as $item) QuyTrinhTruong::write($request->user(),$hoSo,(int)$item['id'],
                ['ma_yeu_cau'=>$data['ma_yeu_cau'],'su_kien'=>'NOP_HO_SO','phien_ban'=>$item['phien_ban'],'ngay'=>$item['ngay']]);
        },1));
        return response()->json(['message'=>'Đã ghi nhận nộp các trường được chọn.']);
    }

    public function upload(TaiTaiLieuTruongRequest $request, string $hoSo, string $dangKy)
    {
        $row = $this->save(fn () => QuyTrinhTruong::write($request->user(),$hoSo,(int)$dangKy,$request->safe()->except('file'),$request->file('file')));
        return response()->json(['message'=>'Đã lưu file. Chứng từ học phí cần HP xác nhận.','data'=>['phien_ban'=>$row->phien_ban_quy_trinh]],201);
    }

    public function download(Request $request, string $hoSo, string $dangKy, string $tep)
    {
        $request->validate(['xem'=>'sometimes|boolean']);
        return QuyTrinhTruong::download($request->user(),$hoSo,(int)$dangKy,$tep,$request->boolean('xem'));
    }

    public function history(Request $request, string $hoSo, string $dangKy)
    {
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $file->dangKyTruong()->findOrFail($dangKy);
        abort_unless(QuyTrinhTruong::ready(),503);
        $data = $request->validate(['page'=>'sometimes|integer|min:1']);
        $page = DB::table('lich_su_dang_ky_truong')->where('dang_ky_truong_id',$dangKy)->whereNotNull('ma_yeu_cau')->latest('id')->paginate(20);
        $actors=\App\Models\NguoiDung::with(['nhanVien','hocSinh'])->whereIn('id',$page->getCollection()->pluck('nguoi_thuc_hien_id'))->get()->keyBy('id');
        return response()->json(['data'=>['items'=>$page->getCollection()->map(fn ($r)=>[
            'nguoi_thuc_hien'=>isset($actors[$r->nguoi_thuc_hien_id])?QuyTrinhTruong::actor($actors[$r->nguoi_thuc_hien_id]):null,
            'id'=>$r->id,'su_kien'=>$r->su_kien,'phien_ban'=>$r->phien_ban,'created_at'=>$r->created_at?\Carbon\CarbonImmutable::parse($r->created_at,'UTC')->toISOString():null,
            'truoc'=>QuyTrinhTruong::publicState(json_decode($r->truoc??'[]',true)),
            'sau'=>QuyTrinhTruong::publicState(json_decode($r->sau,true)),
        ]),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage()]]]);
    }
}
