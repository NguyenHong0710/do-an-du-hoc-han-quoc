<?php
use App\Http\Controllers\CongNoThanhToanController;
use App\Http\Controllers\HoTroThanhToanController;
// New scenarios only; prior PASS checkpoints are retained.
if (!isset($results['different_provider_same_bank_reference'])) {
 [$f,$c]=fixture();$n=issue($c);$p=payload($n);$q=payload($n,['referenceCode'=>$p['referenceCode']]);
 verify(race($f->id,[['action'=>'receive','payload'=>$p],['action'=>'receive','payload'=>$q]])===[200,200],'Bank duplicate responses');
 verify(receiptCount($c)===1 && DB::table('giao_dich_sepay')->whereIn('provider_id',[$p['id'],$q['id']])->count()===2,'Bank reference double credit');
 verify(DB::table('giao_dich_sepay')->whereIn('provider_id',[$p['id'],$q['id']])->where('ly_do','DUPLICATE_BANK_REFERENCE')->count()===1,'Bank duplicate not flagged');
 passed('different_provider_same_bank_reference');
}
if (!isset($results['same_provider_conflicting_payload'])) {
 [$f,$c]=fixture();$n=issue($c);$p=payload($n);$q=[...$p,'content'=>$p['content'].' '];
 verify(race($f->id,[['action'=>'receive','payload'=>$p],['action'=>'receive','payload'=>$q]])===[200,200],'Conflict responses');
 $tx=DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->first();
 verify(receiptCount($c)===1 && $tx->trang_thai==='CAN_DOI_SOAT' && $tx->ly_do==='PROVIDER_ID_CONFLICT','Conflict must preserve receipt and require review');
 passed('same_provider_conflicting_payload');
}
if (!isset($results['refund_reference_cross_dossier'])) {
 $jobs=[];$contracts=[];
 for($i=0;$i<2;$i++) {
  [$f,$c]=fixture();$contracts[]=$c;$n=issue($c);$p=payload($n,['transferAmount'=>'100']);execute(['action'=>'receive','payload'=>$p]);
  $tx=DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->value('id');
  $jobs[]=['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'HOAN_TOAN_BO',['vnd_hoan'=>'100','ma_hoan_tien'=>'REFUND-CROSS-DOSSIER'])];
 }
 verify(race($jobs[0]['file'],$jobs)===[200,409],'Same refund reference accepted across dossiers');
 verify(DB::table('lich_su_thanh_toan')->where('su_kien','DOI_SOAT_HOAN_TOAN_BO')->where('chi_tiet->ma_hoan_tien','REFUND-CROSS-DOSSIER')->count()===1 && receiptCount($contracts[0])+receiptCount($contracts[1])===0,'Refund audit or credit invariant');
 passed('refund_reference_cross_dossier');
}
if (!isset($results['confirm_vs_refund_concurrency'])) {
 [$f,$c]=fixture();$n=issue($c);$p=payload($n,['code'=>null,'content'=>'Synthetic unknown transfer']);execute(['action'=>'receive','payload'=>$p]);
 $tx=DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->value('id');
 verify(execute(['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'LIEN_KET')])===200,'Link before confirm/refund');
 $jobs=[['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'XAC_NHAN_DUNG_TIEN')],['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'HOAN_TOAN_BO',['vnd_hoan'=>$p['transferAmount'],'ma_hoan_tien'=>'REFUND-CONFIRM-RACE'])]];
 verify(race($f->id,$jobs)===[200,409],'Confirm/refund must have one winner');
 $refunds=DB::table('lich_su_thanh_toan')->where('giao_dich_sepay_id',$tx)->where('su_kien','DOI_SOAT_HOAN_TOAN_BO')->count();
 verify(receiptCount($c)+$refunds===1,'Refund and credit must be mutually exclusive');
 passed('confirm_vs_refund_concurrency');
}
if (!isset($results['close_vs_reconciliation'])) {
 [$f,$c]=fixture();$n=issue($c);$p=payload($n,['code'=>null,'content'=>'Synthetic unknown close transfer']);execute(['action'=>'receive','payload'=>$p]);
 $tx=DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->value('id');
 verify(execute(['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'LIEN_KET')])===200,'Link before close');
 $statuses=race($f->id,[['action'=>'close','file'=>$f->id],['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'XAC_NHAN_DUNG_TIEN')]]);
 verify(in_array($statuses,[[200,200],[200,409]],true) && receiptCount($c)<=1,'Close/reconciliation ordering');
 verify(execute(['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'XAC_NHAN_DUNG_TIEN')])===409,'Closed dossier must reject reconciliation');
 passed('close_vs_reconciliation');
}
if (!isset($results['notification_failure_atomic_rollback'])) {
 [$f,$c]=fixture();$n=issue($c);$p=payload($n);$before=DB::table('lich_su_thanh_toan')->where('thong_bao_thanh_toan_id',$n)->count();
 DB::unprepared("CREATE TRIGGER prelive_reject_notification BEFORE INSERT ON thong_bao FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic notification failure'");
 $failed=false;
 try {execute(['action'=>'receive','payload'=>$p]);}catch(Illuminate\Database\QueryException $e){$failed=str_contains($e->getMessage(),'Synthetic notification failure');}
 finally {DB::unprepared('DROP TRIGGER prelive_reject_notification');}
 verify($failed && receiptCount($c)===0 && DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->count()===0,'Receipt or transaction survived rollback');
 verify(DB::table('lich_su_thanh_toan')->where('thong_bao_thanh_toan_id',$n)->count()===$before && DB::table('thong_bao_thanh_toan')->find($n)->trang_thai==='CHO_THANH_TOAN','Partial audit or notice state survived rollback');
 passed('notification_failure_atomic_rollback');
}
if (!isset($results['mariadb_filter_result_semantics'])) {
 [$f,$c]=fixture();$n=issue($c);
 verify(execute(['action'=>'support','file'=>$f->id,'data'=>['thong_bao_id'=>$n,'tham_chieu'=>'SYN-FILTER','noi_dung'=>'Synthetic open support filter']])===201,'Seed open support');
 $dashboard=new CongNoThanhToanController;
 $ids=fn(string $state)=>array_column($dashboard->index(req(['state'=>$state]))->getData(true)['data']['data'],'id');
 verify(in_array($c->id,$ids('HO_TRO'),true) && in_array($c->id,$ids('CHO_THANH_TOAN'),true) && !in_array($c->id,$ids('DA_THU_DU'),true),'Open support/debt filter contents');
 $row=(new HoTroThanhToanController)->index(req([],2),(string)$f->id)->getData(true)['data']['data'][0];
 verify(execute(['action'=>'support-update','file'=>$f->id,'support'=>$row['id'],'data'=>['phien_ban'=>$row['phien_ban'],'trang_thai'=>'DA_GIAI_QUYET','noi_dung'=>'Synthetic support resolution']])===200,'Resolve filter fixture');
 verify(!in_array($c->id,$ids('HO_TRO'),true),'MariaDB JSON kept resolved support');
 $p=payload($n,['transferAmount'=>'100']);execute(['action'=>'receive','payload'=>$p]);$tx=DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->value('id');
 $txids=fn(string $state)=>array_column($dashboard->transactions(req(['state'=>$state,'q'=>$p['referenceCode']]))->getData(true)['data']['data'],'id');
 verify(in_array($tx,$txids('CAN_DOI_SOAT'),true) && !in_array($tx,$txids('DA_HOAN'),true),'Pending filter');
 verify(execute(['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'HOAN_TOAN_BO',['vnd_hoan'=>'100','ma_hoan_tien'=>'REFUND-FILTER'])])===200,'Refund fixture');
 verify(in_array($tx,$txids('DA_HOAN'),true) && !in_array($tx,$txids('CAN_DOI_SOAT'),true),'Refund filter');
 passed('mariadb_filter_result_semantics');
}
