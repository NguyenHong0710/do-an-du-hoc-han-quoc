<?php
namespace Tests\Feature;
use App\Models\ThongBao;
use Tests\Support\TiepNhanTestCase;
class NotificationReadAllTest extends TiepNhanTestCase
{
    private function notice($user, $dossier = null): ThongBao
    {
        $notice = new ThongBao;
        $notice->forceFill(['nguoi_nhan_id'=>$user->id,'ho_so_du_hoc_id'=>$dossier,'tieu_de'=>'Thông báo kiểm thử','noi_dung'=>'Đã nhận 5000000 VNĐ','da_doc'=>false])->save();
        return $notice;
    }
    public function test_read_all_is_scoped_idempotent_and_covers_more_than_one_page(): void
    {
        foreach ([$this->admin,$this->staff,$this->student] as $user) {
            $own = collect();
            for ($i=0;$i<23;$i++) $own->push($this->notice($user,$this->file->id));
            $own->push($this->notice($user));
            $other = $this->notice($this->account('STAFF'));
            $this->api('GET','/thong-bao',[],$user)->assertOk()->assertJsonPath('data.chua_doc',24)->assertJsonPath('data.pagination.last_page',2);
            $this->api('PATCH','/thong-bao/da-doc-tat-ca',[],$user)->assertOk()->assertJsonPath('data.updated',24);
            $this->assertSame(24,ThongBao::whereIn('id',$own->pluck('id')->all())->where('da_doc',true)->count());
            $this->assertFalse($other->fresh()->da_doc);
            $this->api('PATCH','/thong-bao/da-doc-tat-ca',[],$user)->assertOk()->assertJsonPath('data.updated',0);
            $this->api('GET','/thong-bao',[],$user)->assertJsonPath('data.chua_doc',0);
        }
    }
    public function test_transferred_dossier_notifications_are_not_marked_by_old_staff(): void
    {
        $hidden=$this->notice($this->staff,$this->file->id);
        $visible=$this->notice($this->staff);
        $this->file->update(['nhan_vien_id'=>null]);
        $this->api('PATCH','/thong-bao/da-doc-tat-ca',[],$this->staff)->assertOk()->assertJsonPath('data.updated',1);
        $this->assertFalse($hidden->fresh()->da_doc);
        $this->assertTrue($visible->fresh()->da_doc);
        $this->app['auth']->forgetGuards();
        $this->patchJson('/api/thong-bao/da-doc-tat-ca')->assertUnauthorized();
    }
}

