import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import api from '../../api/client.js'
import NewsCard from './NewsCard.jsx'
import './news.css'
export default function PublicNewsList() {
  const [params,setParams] = useSearchParams()
  const requestedPage=Number(params.get('page')); const page=Number.isSafeInteger(requestedPage) && requestedPage>0 ? requestedPage : 1
  const [state,setState]=useState({status:'loading',items:[],pagination:null})
  const [revision,setRevision]=useState(0)
  const requestKey=JSON.stringify([page,revision]); const status=state.key===requestKey ? state.status : 'loading'
  useEffect(()=>{ const c=new AbortController()
    api.get('/public/tin-tuc',{params:{page,per_page:9},signal:c.signal}).then(({data})=>{if(!c.signal.aborted)setState({status:'ready',...data.data,key:requestKey})}).catch(()=>{if(!c.signal.aborted)setState({status:'error',items:[],key:requestKey})})
    return ()=>c.abort()
  },[page,revision,requestKey])
  function change(next=1){setParams(next>1 ? {page:String(next)}:{})}
  const featured=page===1 ? state.items[0] : null
  const cards=featured ? state.items.slice(1) : state.items
  return <section className="hp-news-page"><div className="hp-news-wrap">
    <header className="hp-news-heading"><p className="hp-news-kicker">HP · ĐỒNG HÀNH CÙNG BẠN</p><h1>Tin tức &amp; Sự kiện</h1><p>Thông tin du học Hàn Quốc và những hoạt động mới nhất của HP.</p></header>
    {status==='loading' ? <p role="status">Đang tải tin tức…</p> : status==='error' ? <div role="alert">Chưa tải được tin tức. <button onClick={()=>setRevision(v=>v+1)}>Thử lại</button></div> : !state.items.length ? <div className="hp-news-empty"><h2>Chưa có bài viết công khai.</h2><p>Các thông tin mới sẽ được cập nhật tại đây.</p>{page>1 && <button onClick={()=>change()}>Về trang đầu</button>}</div> : <>
    {featured && <NewsCard post={featured} featured/>}<div className="hp-news-grid">{cards.map(post=><NewsCard key={post.id} post={post}/>)}</div>
    {state.pagination?.last_page>1 && <nav className="hp-news-pagination" aria-label="Phân trang tin tức"><button disabled={page<=1} onClick={()=>change(page-1)}>← Trước</button><span>Trang {page} / {state.pagination.last_page}</span><button disabled={page>=state.pagination.last_page} onClick={()=>change(page+1)}>Sau →</button></nav>}</>}
  </div></section>
}
