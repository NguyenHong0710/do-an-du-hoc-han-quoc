import { useId, useRef, useState } from 'react'
import api from '../../api/client.js'
import { giayToApi } from './giayTo.js'
import { loiDangKy } from '../registrations/dangKyTruong.js'
import { filterDocuments, needsStudentAction, mainStatus } from './buoc03View.js'
import { translationStatus } from './translation.js'
import DocumentChecklist from './DocumentChecklist.jsx'

export default function DocumentList({ hoSoId, items, student, editable, canManage, checklistReady, signature, onSaved, onOpen }) {
  const [search, setSearch] = useState(''), [filter, setFilter] = useState('ALL'), [busy, setBusy] = useState(null), [error, setError] = useState(''), [blocked, setBlocked] = useState(false)
  const pending = useRef(false), id = useId()
  const source = student ? items.filter(doc => doc.yeu_cau_nop === true) : items
  const filtered = source.filter(doc => filter === 'REQUIRED' ? doc.yeu_cau_nop === true : filter === 'UNKNOWN' ? doc.yeu_cau_nop !== true : true)
  const visible = filterDocuments(filtered, search, ['REQUIRED','UNKNOWN'].includes(filter) ? 'ALL' : filter, student)
  async function request(doc) {
    if (pending.current || blocked) return
    pending.current = true; setBusy(doc.id); setError('')
    try { const { data } = await api.post(`${giayToApi(hoSoId)}/${doc.id}/yeu-cau-nop`, { phien_ban_cap_nhat: doc.phien_ban_cap_nhat }); onSaved(data.message) }
    catch (failure) { setError(loiDangKy(failure)); setBlocked(failure.response?.status !== 422) }
    finally { pending.current = false; setBusy(null) }
  }
  return <section className="b03-documents" aria-label="Danh sách giấy tờ">
    <h3>{student ? 'Giấy tờ cần chuẩn bị' : 'Danh sách giấy tờ'}</h3>
    {error && <p className="alert alert-danger" role="alert">{error} <button className="btn btn-link" onClick={() => { setBlocked(false); setError(''); onSaved('') }}>Tải lại</button></p>}
    <DocumentChecklist hoSoId={hoSoId} items={items} enabled={canManage && checklistReady && !busy} signature={signature} onSaved={onSaved}>
      {selection => <>
        <div className="b03-filters"><label htmlFor={id + '-search'}>Tìm giấy tờ<input id={id + '-search'} className="form-control" type="search" placeholder="Tên giấy tờ…" value={search} onChange={e => setSearch(e.target.value)} /></label>
          <label htmlFor={id + '-filter'}>Lọc danh sách<select id={id + '-filter'} className="form-select" value={filter} onChange={e => setFilter(e.target.value)}>
            <option value="ALL">Tất cả</option>{!student && <><option value="REQUIRED">Trong danh sách</option><option value="UNKNOWN">Chưa chọn</option></>}
            <option value="NEEDS_SUPPLEMENT">Cần bổ sung</option><option value="NOT_SUBMITTED">Chưa nộp scan</option><option value="WAITING">Chờ duyệt scan</option><option value="COMPLETED">Scan đã duyệt</option>
            {!student && <><option value="PAPER">Bản giấy chưa đủ</option><option value="STAMP">Giấy tờ xin tem</option></>}
          </select></label><button type="button" className="btn btn-outline-secondary" onClick={() => { setSearch(''); setFilter('ALL') }}>Xóa lọc</button></div>
        <p className="b03-result-count" role="status">Hiển thị {visible.length}/{source.length} giấy tờ</p>
        {selection.editing ? <div className="b03-selection-list">{items.map(doc => <label key={doc.id} className="b03-check-option"><input type="checkbox" aria-label={'Chọn ' + doc.loai_giay_to.ten_loai} checked={selection.row(doc.id).yeu_cau_nop} disabled={selection.disabled} onChange={e => selection.patch(doc.id, { yeu_cau_nop: e.target.checked })} />{doc.loai_giay_to.ten_loai}</label>)}</div> : !visible.length ? <p className="b03-empty">{source.length ? 'Không có giấy tờ phù hợp.' : 'HP chưa lưu danh sách giấy tờ cần chuẩn bị.'}</p> : <table className="b03-document-table"><caption className="visually-hidden">Tình trạng file scan, bản giấy và hoàn thành</caption>
          <thead><tr><th>Giấy tờ</th><th>File scan</th><th>Bản giấy</th><th>Hoàn thành</th><th>Thao tác</th></tr></thead><tbody>{visible.map(doc => {
            const intake = doc.tiep_nhan, work = doc.workflow, selected = doc.yeu_cau_nop === true
            const processingLabel = selected ? translationStatus(work) : null
            const action = work?.hanh_dong_chinh ?? intake?.hanh_dong_chinh
            const paperDone = intake?.du_ban && intake?.ban_giay_hop_le === true
            const upload = student && editable && selected && !doc.can_ra_soat_file_cu && needsStudentAction(doc) && (intake?.da_yeu_cau_nop || doc.trang_thai === 'NEEDS_SUPPLEMENT')
            const scanTone = !selected ? 'muted' : intake?.scan_da_duyet ? 'done' : (intake?.da_yeu_cau_nop || doc.phien_ban_hien_tai) ? 'missing' : 'muted'
            const paperTone = !selected ? 'muted' : paperDone ? 'done' : intake?.da_yeu_cau_ban_giay ? 'missing' : 'muted'
            const labels = { YEU_CAU_FILE: 'Yêu cầu nộp file', DUYET: 'Duyệt / Bổ sung', YEU_CAU_BAN_GIAY: 'Yêu cầu nộp bản giấy', NHAN_BAN: 'Xác nhận tiếp nhận', XU_LY: 'Cập nhật xử lý' }
            return <tr key={doc.id} data-document-id={doc.id}>
              <td><strong>{doc.loai_giay_to.ten_loai}</strong>{!selected && <small>Chưa chọn</small>}{doc.noi_dung_yeu_cau_bo_sung && <p className="b03-supplement">{doc.noi_dung_yeu_cau_bo_sung}</p>}</td>
              <td data-label="File scan"><span className={'b03-badge b03-tone-' + scanTone}>{!selected ? 'Chưa yêu cầu' : action === 'CHO_FILE' && doc.trang_thai !== 'NEEDS_SUPPLEMENT' ? 'Chờ học viên tải file' : mainStatus(doc)}</span></td>
              <td data-label="Bản giấy"><span className={'b03-badge b03-tone-' + paperTone}>{paperDone ? 'Đã nhận đủ hợp lệ' : intake?.da_yeu_cau_ban_giay ? 'Chưa nhận đủ hợp lệ' : 'Chưa yêu cầu'}</span>{(intake?.da_yeu_cau_ban_giay || paperDone || (intake?.so_ban_da_nhan ?? 0) > 0) && <><small>{intake.so_ban_da_nhan ?? 0}/{intake.so_ban_can_nop ?? '?'} bản</small>{intake.huong_dan_nop && <details className="b03-row-note"><summary>Hướng dẫn</summary><p className="b03-guidance">{intake.huong_dan_nop}</p></details>}</>}</td>
              <td data-label="Hoàn thành"><div className="b03-document-progress">{processingLabel && <span className="b03-translation-label">{processingLabel}</span>}<span title={selected && !work?.hoan_thanh ? nextStep(doc) : undefined} className={'b03-badge b03-tone-' + (!selected ? 'muted' : work?.hoan_thanh ? 'done' : 'missing')}>{!selected ? 'Không áp dụng' : work?.hoan_thanh ? 'Đã hoàn thành' : 'Chưa hoàn thành'}</span></div></td>
              <td><div className="b03-file-actions">
                {canManage && checklistReady && selected && labels[action] && !work?.hoan_thanh && <button type="button" className="btn btn-primary btn-sm" disabled={!!busy || blocked} onClick={() => action === 'YEU_CAU_FILE' ? request(doc) : onOpen(doc, action === 'YEU_CAU_BAN_GIAY' ? 'paper-request' : ['NHAN_BAN','XU_LY'].includes(action) ? 'paper' : 'file', action === 'NHAN_BAN' ? 'NHAN_BAN' : '')}>{busy === doc.id ? 'Đang gửi…' : labels[action]}</button>}
                <button type="button" className="btn btn-outline-primary btn-sm" disabled={!!busy} aria-label={'Mở ' + doc.loai_giay_to.ten_loai} onClick={() => onOpen(doc, 'file', upload ? 'UPLOAD' : '')}>{upload ? 'Nộp file scan' : 'Chi tiết'}</button>
              </div></td>
            </tr>
          })}</tbody></table>}
      </>}
    </DocumentChecklist>
  </section>
}


function nextStep(doc) {
  const work = doc.workflow, intake = doc.tiep_nhan
  if (!intake?.scan_da_duyet) return 'Cần file scan được duyệt'
  if (!intake?.du_ban || !intake?.ban_giay_hop_le) return 'Cần đủ bản giấy hợp lệ'
  if (work?.can_dich_thuat && work.dich_thuat !== 'COMPLETED') return 'HP dịch thuật công chứng'
  if (work?.can_cong_chung && work.cong_chung !== 'COMPLETED') return 'HP dịch thuật công chứng'
  if (work?.nhom_tem) return 'HP xử lý xin tem'
  return 'HP kiểm tra điều kiện hoàn thành'
}
