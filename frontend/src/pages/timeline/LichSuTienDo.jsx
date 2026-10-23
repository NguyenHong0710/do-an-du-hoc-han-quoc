import { useEffect, useState } from 'react'
import api from '../../api/client.js'
import { date, states, timelineError } from './tienDo.js'

export default function LichSuTienDo({ hoSoId, tienDoId }) {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [query, setQuery] = useState({ page: 1, revision: 0 })
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/ho-so-du-hoc/${hoSoId}/tien-do/${tienDoId}/lich-su`, { params: { page: query.page }, signal: controller.signal }).then(({ data: response }) => {
      if (!controller.signal.aborted) setData(response.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(timelineError(failure)) })
    return () => controller.abort()
  }, [hoSoId, tienDoId, query])
  function load(page) { setData(null); setError(''); setQuery((q) => ({ page, revision: q.revision + 1 })) }
  return <section className="timeline-history" aria-label="Lịch sử cập nhật tiến độ"><h4>Các thay đổi đã ghi nhận</h4>
    {error ? <div className="alert alert-danger" role="alert">{error} <button type="button" className="btn btn-link" onClick={() => load(query.page)}>Thử lại</button></div> : !data ? <p role="status">Đang tải lịch sử…</p> : <>
      {!data.items.length ? <p>Chưa có lịch sử cập nhật. Các mốc cũ không được tự tạo thành lịch sử.</p> : <ol className="timeline-history-list">{data.items.map((event) => <li key={event.id}>
        <p><strong>{states[event.trang_thai_truoc] || 'Chưa ghi nhận'} → {states[event.trang_thai_sau]}</strong><br /><small>{date(event.created_at)}{event.nguoi_cap_nhat && ` · ${event.nguoi_cap_nhat}`}</small></p>
        <dl><dt>Ngày bắt đầu trước → sau</dt><dd>{date(event.ngay_bat_dau_truoc)} → {date(event.ngay_bat_dau_sau)}</dd><dt>Ngày hoàn thành trước → sau</dt><dd>{date(event.ngay_hoan_thanh_truoc)} → {date(event.ngay_hoan_thanh_sau)}</dd></dl>
        {(event.noi_dung_cong_khai_truoc || event.noi_dung_cong_khai_sau) && <div className="timeline-note"><strong>Nội dung học sinh được xem</strong><p>Trước: {event.noi_dung_cong_khai_truoc || 'Chưa có'}</p><p>Sau: {event.noi_dung_cong_khai_sau || 'Chưa có'}</p></div>}
        {'ghi_chu_truoc' in event && <details><summary>Thông tin nội bộ</summary><p className="timeline-note">Ghi chú trước: {event.ghi_chu_truoc || 'Chưa có'}</p><p className="timeline-note">Ghi chú sau: {event.ghi_chu_sau || 'Chưa có'}</p><p className="timeline-note">Lý do không áp dụng trước: {event.ly_do_khong_ap_dung_truoc || 'Chưa có'}</p><p className="timeline-note">Lý do không áp dụng sau: {event.ly_do_khong_ap_dung_sau || 'Chưa có'}</p><p className="timeline-note">Lý do thay đổi: {event.ly_do_thay_doi || 'Không có'}</p></details>}
      </li>)}</ol>}
      {data.pagination.last_page > 1 && <nav className="timeline-actions" aria-label="Phân trang lịch sử tiến độ"><button type="button" className="btn btn-outline-primary btn-sm" disabled={data.pagination.current_page === 1} onClick={() => load(query.page - 1)}>Trước</button><span>Trang {data.pagination.current_page}/{data.pagination.last_page}</span><button type="button" className="btn btn-outline-primary btn-sm" disabled={data.pagination.current_page === data.pagination.last_page} onClick={() => load(query.page + 1)}>Sau</button></nav>}
    </>}
  </section>
}
