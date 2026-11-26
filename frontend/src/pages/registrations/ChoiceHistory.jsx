import { useAdminStageUI } from '../timeline/StagePresentationContext.js'
import { StageIcon } from '../timeline/StagePresentation.jsx'
import { useEffect, useState } from 'react'
import api from '../../api/client.js'
import SchoolDialog from './SchoolDialog.jsx'
import { schoolName } from './programPresentation.js'
import { thoiDiem } from './dangKyTruong.js'
import { RegistrationPagination } from './DangKyTruongPanel.jsx'

const approval = { NHAP:'Bản nháp', CHO_DUYET:'Chờ duyệt', DA_DUYET:'Đã duyệt', TU_CHOI:'Từ chối', DA_BO:'Đã bỏ lựa chọn' }
const events = { B02_LUU:'Lưu danh sách trường', B02_GUI_DUYET:'Gửi xét duyệt', B02_DUYET:'Phê duyệt lựa chọn', B02_TU_CHOI:'Từ chối lựa chọn', B02_GIOI_HAN:'Đổi giới hạn nộp (trước đây)', B02_DUNG_THEO_DUOI:'Ngừng đăng ký' }

function changes(event, rows, detailed = false) {
  const before = event.truoc?.items || [], after = event.sau?.items || []
  const lines = []
  for (const row of after) {
    const old = before.find(item => item.id === row.id), parts = []
    if (!old) parts.push(`Thêm vào danh sách ở thứ tự ${row.thu_tu_uu_tien ?? '—'}`)
    else if (old.thu_tu_uu_tien !== row.thu_tu_uu_tien) parts.push(row.thu_tu_uu_tien == null ? 'Bỏ khỏi danh sách' : `Thứ tự ${old.thu_tu_uu_tien ?? '—'} → ${row.thu_tu_uu_tien}`)
    if (old?.trang_thai_phe_duyet !== row.trang_thai_phe_duyet) parts.push(old?.trang_thai_phe_duyet ? `${approval[old.trang_thai_phe_duyet]} → ${approval[row.trang_thai_phe_duyet] || 'Chưa xét duyệt'}` : approval[row.trang_thai_phe_duyet] || 'Chưa xét duyệt')
    if (old?.phan_hoi_phe_duyet !== row.phan_hoi_phe_duyet && (row.phan_hoi_phe_duyet || (detailed && old?.phan_hoi_phe_duyet))) parts.push(detailed ? `Phản hồi: ${old?.phan_hoi_phe_duyet || 'Chưa có'} → ${row.phan_hoi_phe_duyet || 'Đã bỏ phản hồi'}` : `Phản hồi: ${row.phan_hoi_phe_duyet}`)
    if (!old?.ket_thuc_theo_duoi_luc && row.ket_thuc_theo_duoi_luc) parts.push('Đã ngừng đăng ký; giữ nguyên hồ sơ đã nộp')
    if (parts.length) lines.push({ id:row.id, name:schoolName(rows.find(item => item.id === row.id)?.chuong_trinh.truong.ten_truong || `Đăng ký #${row.id}`), text:parts.join(' · ') })
  }
  if (detailed) for (const row of before.filter(old => !after.some(next => next.id === old.id))) lines.push({ id: row.id, name: schoolName(rows.find(item => item.id === row.id)?.chuong_trinh.truong.ten_truong || `Đăng ký #${row.id}`), text: `Bỏ khỏi danh sách · Thứ tự trước: ${row.thu_tu_uu_tien ?? '—'} · Trạng thái trước: ${approval[row.trang_thai_phe_duyet] || 'Chưa xét duyệt'}${row.phan_hoi_phe_duyet ? ' · Phản hồi trước: ' + row.phan_hoi_phe_duyet : ''}` })
  return lines
}

export default function ChoiceHistory({ url, revision, rows, count = 0 }) {
  const adminStageUI = useAdminStageUI()
  const [open,setOpen] = useState(false)
  return <div className="b02-history-summary"><span>Lịch sử đăng ký và xét duyệt{!adminStageUI && <> — {count} hoạt động</>}</span><button type="button" className="btn btn-outline-primary btn-sm" aria-label="Xem lịch sử" onClick={()=>setOpen(true)}>{adminStageUI && <StageIcon name="clock"/>}Xem lịch sử{adminStageUI && <span className="hp-history-count" aria-hidden="true">{count}</span>}</button>
    {open && <SchoolDialog title="Lịch sử đăng ký và xét duyệt" onClose={()=>setOpen(false)}><History key={revision} url={url} rows={rows}/></SchoolDialog>}
  </div>
}

function History({ url, rows }) {
  const adminStageUI = useAdminStageUI()
  const [page,setPage] = useState(1), [result,setResult] = useState(null), [error,setError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    api.get(url+'/lich-su',{params:{page},signal:controller.signal}).then(({data})=>{if(!controller.signal.aborted)setResult(data.data)})
      .catch(()=>{if(!controller.signal.aborted)setError('Chưa tải được lịch sử. Đóng và mở lại để thử lại.')})
    return ()=>controller.abort()
  }, [url,page])
  if (error) return <p role="alert">{error}</p>
  if (!result) return <p role="status">Đang tải lịch sử…</p>
  return <>{!result.items.length ? <p>Chưa có lịch sử lựa chọn.</p> : <ol className="choice-history">{result.items.map(event=><li key={event.id} className={adminStageUI ? 'hp-activity hp-activity-' + event.su_kien : undefined}>
    {adminStageUI && <span className="hp-activity-icon"><StageIcon name={event.su_kien === 'B02_DUYET' ? 'check' : event.su_kien === 'B02_TU_CHOI' ? 'close' : event.su_kien === 'B02_GUI_DUYET' ? 'clock' : 'edit'}/></span>}
    <strong>{events[event.su_kien] || 'Cập nhật lựa chọn'}</strong><small className="d-block text-muted">{thoiDiem(event.created_at)} · {event.nguoi_thuc_hien || 'HP'}</small>
    {changes(event,rows,adminStageUI).map(line=><p key={line.id}><strong>{line.name}</strong>: {line.text}</p>)}
    {event.truoc?.gioi_han != null && event.sau?.gioi_han != null && event.truoc.gioi_han !== event.sau.gioi_han && <p>Giới hạn trước đây: {event.truoc.gioi_han} → {event.sau.gioi_han}</p>}
    {event.ly_do && event.ly_do !== 'Cập nhật theo lựa chọn và xét duyệt Bước 02.' && <p>{event.ly_do}</p>}
  </li>)}</ol>}<RegistrationPagination pagination={result.pagination} onPage={next=>{setResult(null);setError('');setPage(next)}}/></>
}
