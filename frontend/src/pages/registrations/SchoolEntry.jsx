import { useEffect, useState } from 'react'
import { Navigate, useParams } from 'react-router-dom'
import { useAuth } from '../../components/AuthContext.js'
import api from '../../api/client.js'
import HoSoDangKy from './HoSoDangKy.jsx'

// Retain the old screen until its dossier's B02 schema is available.
export default function SchoolEntry() {
  const { id } = useParams(), { user } = useAuth()
  const base = user.role === 'STAFF' ? '/staff' : '/hoc-sinh'
  if (!id) return <Navigate replace to={`${base}/tien-do#buoc-02`}/>
  return <DossierEntry key={id} id={id} base={base}/>
}

function DossierEntry({id,base}) {
  const [ready,setReady] = useState(null), [error,setError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/ho-so-du-hoc/${id}/buoc-02`,{signal:controller.signal}).then(({data})=>{if(!controller.signal.aborted)setReady(data.data.san_sang)})
      .catch(()=>{if(!controller.signal.aborted)setError('Không tải được hồ sơ trong phạm vi được xem.')})
    return ()=>controller.abort()
  },[id])
  if (error) return <p role="alert">{error}</p>
  if (ready===null) return <p role="status">Đang mở lựa chọn trường…</p>
  return ready ? <Navigate replace to={`${base}/ho-so/${id}/tien-do#buoc-02`}/> : <HoSoDangKy/>
}
