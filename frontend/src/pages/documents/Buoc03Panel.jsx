import { useAdminDocumentUI } from './DocumentPresentationContext.js'
import DocumentIcon from './DocumentIcon.jsx'
import { stageNames } from './buoc03View.js'
import { states } from '../timeline/tienDo.js'

export default function Buoc03Panel({ workflow, items=[] }) {
  const admin = useAdminDocumentUI()
  const required=items.filter(doc=>doc.yeu_cau_nop===true)
  const complete = required.filter(doc => doc.workflow?.hoan_thanh === true).length
  const percent = required.length ? Math.round(complete / required.length * 100) : 0
  if (admin) return <section className="hp-doc-overview" aria-label="Tổng quan Bước 03">
    <dl className="hp-doc-metrics">{[
      ['Giấy tờ cần nộp', required.length, items.length, 'document', 'blue'],
      ['Scan hợp lệ', required.filter(doc => doc.tiep_nhan?.scan_da_duyet).length, required.length, 'scan', 'green'],
      ['Đủ bản giấy', required.filter(doc => doc.tiep_nhan?.trang_thai_ban_giay_hieu_luc === 'DA_NHAN_DU').length, required.length, 'paper', 'amber'],
      ['Hoàn thành', complete, required.length, 'check', 'green'],
    ].map(([label, count, total, icon, tone]) => <div key={label} className={'hp-doc-metric is-' + tone}><DocumentIcon name={icon}/><div><dt>{label}</dt><dd><strong>{count}</strong><span>/{total}</span></dd></div></div>)}</dl>
    <div className="hp-doc-progress"><div><strong>Hoàn thiện giấy tờ</strong><span>{percent}%</span></div><progress aria-label="Hoàn thiện giấy tờ" value={percent} max="100"/><p>{required.length ? 'Tính trên giấy tờ cần nộp; hoàn thành theo trạng thái xử lý thực tế.' : 'Chưa có giấy tờ được yêu cầu.'} Mục cần nộp tính trên toàn bộ danh mục.</p></div>
  </section>
  return <section className="b03-panel b03-summary" aria-label="Tổng quan Bước 03"><h3>Bước 03 · Chuẩn bị hồ sơ</h3>
    <dl className="b03-metrics"><div><dt>Cần nộp</dt><dd>{required.length} giấy tờ</dd></div><div><dt>Scan hợp lệ</dt><dd>{required.filter(doc=>doc.tiep_nhan?.scan_da_duyet).length}</dd></div><div><dt>Đủ bản giấy</dt><dd>{required.filter(doc=>doc.tiep_nhan?.trang_thai_ban_giay_hieu_luc==='DA_NHAN_DU').length}</dd></div><div><dt>Bước 03</dt><dd>{workflow.hoan_thanh?'Hoàn thành':'Chưa hoàn tất'}</dd></div></dl>
  </section>
}
export function CompletionStages({ workflow, student, onStage }) {
  const admin = useAdminDocumentUI()
  const summary = workflow.hoan_thien_tu_dong
  const date = value => value && !Number.isNaN(Date.parse(value)) ? new Date(value).toLocaleDateString('vi-VN') : 'Chưa cập nhật'
  return <section className="b03-completion" aria-label={admin ? "Tem vàng & Tem tím" : "Tiến độ tem và hoàn thiện"}><h3>{admin ? "Tem vàng & Tem tím" : "Tem & hoàn thiện"}</h3>
    <div className={"b03-completion-grid" + (admin ? " hp-stamp-pair" : "")}>{['XIN_TEM_VANG','XIN_TEM_TIM'].map((code,index) => {
      const step = workflow.buoc?.[code], node = workflow.stages?.find(item => item.ma_giai_doan === code)
      const ready = !!step && !step.thieu?.length
      const yellowDone = workflow.buoc?.XIN_TEM_VANG?.trang_thai === 'COMPLETED'
      const canUpdate = !student && workflow.can_cap_nhat && node?.can_cap_nhat
      const label = { NOT_STARTED:'Chưa bắt đầu', PROCESSING:'Đang xử lý', COMPLETED:'Đã có kết quả hợp lệ', NEEDS_SUPPLEMENT:'Cần rà soát' }[step?.trang_thai] || states[step?.trang_thai] || 'Chưa xác định'
      const reason = code === 'XIN_TEM_TIM' && !yellowDone ? 'Chờ hoàn thành tem vàng' : !ready ? 'Chờ đủ giấy tờ hợp lệ' : !student && !canUpdate ? 'Chỉ xem theo trạng thái hồ sơ và quyền hiện tại' : ''
      return <article key={code} data-state={step?.trang_thai} className={admin ? (index === 0 ? "hp-stamp-gold" : "hp-stamp-purple") : undefined}>
        <div>{admin && <span className="hp-doc-step"><DocumentIcon name="stamp"/></span>}<h4>{code === 'XIN_TEM_VANG' ? 'Xin tem vàng' : 'Xin tem tím'}</h4><span className="b03-badge">{label}</span></div>
        <dl className="hp-stamp-dates"><div><dt>Ngày nộp</dt><dd>{date(node?.ngay_bat_dau)}</dd></div><div><dt>Ngày có kết quả</dt><dd>{date(step?.trang_thai === 'COMPLETED' ? node?.ngay_hoan_thanh : null)}</dd></div></dl>
        {reason && <p className="hp-stamp-wait">{reason}</p>}
        {!student && <button type="button" className="btn btn-outline-primary btn-sm" disabled={!canUpdate || !ready} onClick={() => onStage(code)}>Cập nhật {index === 0 ? 'tem vàng' : 'tem tím'}</button>}
      </article>
    })}
      {!admin && <article data-state={workflow.buoc?.HOAN_THIEN_HO_SO?.trang_thai} className="hp-auto-completion">
        <div>{admin && <span className="hp-doc-step">3</span>}<h4>{stageNames.HOAN_THIEN_HO_SO}</h4><span className="b03-badge">{workflow.hoan_thanh ? 'Hoàn thành' : 'Chưa hoàn thành'}</span></div>
        <ul className="hp-completion-checks">{[
          ['giay_to_day_du', 'Giấy tờ bắt buộc đầy đủ, hợp lệ'],
          ['tem_vang_hop_le', 'Tem vàng có kết quả hợp lệ'],
          ['tem_tim_hop_le', 'Tem tím có kết quả hợp lệ'],
        ].map(([key,label]) => <li key={key} className={summary?.[key] === true ? 'is-complete' : ''}><span aria-hidden="true">{summary?.[key] === true ? <DocumentIcon name="check"/> : '○'}</span><span>{label}<span className="visually-hidden">: {summary?.[key] === true ? 'Đã hoàn thành' : summary?.[key] === false ? 'Chưa hoàn thành' : 'Chưa xác định'}</span></span></li>)}</ul>
        <p className="hp-stamp-auto-note">Tự động cập nhật theo giấy tờ và kết quả tem.</p>
      </article>}
    </div>
  </section>
}
