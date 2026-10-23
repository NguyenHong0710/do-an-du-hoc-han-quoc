import { stageNames } from './buoc03View.js'
import { states } from '../timeline/tienDo.js'

export default function Buoc03Panel({ workflow, items = [], student, onStage }) {
  const required = items.filter(doc => doc.yeu_cau_nop === true)
  const unexpected = items.filter(doc => doc.workflow?.canh_bao_tem_cu)

  return <section className="b03-panel b03-compact" aria-label="Tổng quan Bước 03">
    <div className="b03-section-heading"><h3>Bước 03 · Chuẩn bị hồ sơ</h3><span className="b03-badge">{workflow.hoan_thanh ? 'Đã hoàn thành' : 'Chưa hoàn tất'}</span></div>
    <p>{required.length} giấy tờ trong danh sách · {required.filter(doc => doc.workflow?.hoan_thanh).length} đã hoàn thành toàn bộ yêu cầu.</p>
    
    {!student && unexpected.length > 0 && <p className="alert alert-warning" role="alert">Thông tin xin tem cần rà soát: {unexpected.map(doc => doc.loai_giay_to.ten_loai).join(', ')}. Dữ liệu được giữ nguyên để xử lý riêng.</p>}
    {!student && <details className="b03-reasons"><summary>Xin tem & hoàn thiện hồ sơ</summary>
      <p>HP xử lý dịch thuật và công chứng bản dịch. Bước 04 chỉ mở khi Bước 03 hoàn thành hợp lệ.</p>
      <StampSetPanel workflow={workflow} onStage={onStage} />

    </details>}
    {!student && <StageLine code="HOAN_THIEN_HO_SO" workflow={workflow} onStage={onStage} />}
  </section>
}
function StageLine({ code, workflow, onStage }) {
  const step = workflow.buoc[code], node = workflow.stages.find(item => item.ma_giai_doan === code)
  if (step?.trang_thai === 'NOT_APPLICABLE') return null
  return <div className="b03-stage-line"><div><strong>{stageNames[code]}</strong><span>{states[step?.trang_thai] || 'Chưa xác định'}</span></div>
    {workflow.can_cap_nhat && node?.can_cap_nhat && !(code === 'HOAN_THIEN_HO_SO' && (step?.thieu?.length || workflow.hoan_thanh)) && <button type="button" className="btn btn-outline-primary btn-sm" disabled={!!step?.thieu?.length} onClick={() => onStage(code)}>Cập nhật {code === 'XIN_TEM_VANG' ? 'tem vàng' : code === 'XIN_TEM_TIM' ? 'tem tím' : 'hoàn thiện hồ sơ'}</button>}
  </div>
}
function StampSetPanel({ workflow, onStage }) {
  return <section aria-label="Xin tem" className="b03-stamp-summary">
    {['XIN_TEM_VANG','XIN_TEM_TIM'].map(code => <StageLine key={code} code={code} workflow={workflow} onStage={onStage} />)}
  </section>
}
