<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Tests\Support\DangKyTruongTestCase;
class AssignedStudentReadTest extends DangKyTruongTestCase
{
    public function test_profile_read_is_scoped_to_active_assignment_and_does_not_grant_writes(): void
    {
        $path='/ho-so-du-hoc/'.$this->file->id.'/hoc-sinh';
        $student=$this->file->hocSinh;
        $student->update(['so_dien_thoai'=>'0912345678','he_du_hoc_mong_muon_id'=>1]);
        $before=$student->fresh()->toArray();
        foreach([$this->admin,$this->staff] as $user) {
            $data=$this->api('GET',$path,[],$user)->assertOk()->assertJsonPath('data.id',$student->id)->assertJsonPath('data.so_dien_thoai','0912345678')->json('data');
            $this->assertArrayNotHasKey('password',$data['nguoi_dung']);
        }
        $this->api('GET','/ho-so-du-hoc/'.$this->otherFile->id.'/hoc-sinh',[],$this->staff)->assertNotFound();
        $this->api('GET',$path,[],$this->student)->assertForbidden();
        $this->api('GET',$path)->assertUnauthorized();
        $this->api('GET','/hoc-sinh/'.$student->id,[],$this->staff)->assertForbidden();
        $this->api('PUT','/hoc-sinh/'.$student->id,['ho_ten'=>'Không được sửa'],$this->staff)->assertForbidden();
        $this->api('PATCH','/hoc-sinh/'.$student->id.'/quyen-chinh-sua',['cho_phep_chinh_sua'=>true],$this->staff)->assertForbidden();
        $this->assertSame($before,$student->fresh()->toArray());
        $this->file->update(['nhan_vien_id'=>null]);
        $this->api('GET',$path,[],$this->staff)->assertNotFound();
        $this->api('GET',$path,[],$this->admin)->assertOk();
    }
    public function test_closed_file_or_inactive_employee_cannot_read_profile(): void
    {
        $path='/ho-so-du-hoc/'.$this->file->id.'/hoc-sinh';
        $this->file->update(['trang_thai'=>'DA_HUY']);
        $this->api('GET',$path,[],$this->staff)->assertNotFound();
        $this->file->update(['trang_thai'=>'DANG_XU_LY']);
        DB::table('nhan_vien')->where('id',$this->file->nhan_vien_id)->update(['trang_thai'=>'NGHI_LAM']);
        $this->api('GET',$path,[],$this->staff)->assertNotFound();
    }
}
