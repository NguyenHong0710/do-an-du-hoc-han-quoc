import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import api from '../../api/client.js'
import NewsArticle from './NewsArticle.jsx'
import NewsCard from './NewsCard.jsx'
import './news.css'
export default function PublicNewsDetail() {
 const {slug}=useParams();const [state,setState]=useState({status:'loading'});const [revision,setRevision]=useState(0)
 const requestKey=JSON.stringify([slug,revision]);const status=state.key===requestKey ? state.status : 'loading'
 useEffect(()=>{const c=new AbortController();api.get('/public/tin-tuc/'+slug,{signal:c.signal}).then(({data})=>{if(!c.signal.aborted)setState({key:requestKey,status:'ready',post:data.data,related:data.related || []})}).catch(e=>{if(!c.signal.aborted)setState({key:requestKey,status:e.response?.status===404 ? 'missing':'error'})});return ()=>c.abort()},[slug,revision,requestKey])
 return <section className="hp-news-page"><div className="hp-news-wrap"><Link className="hp-news-back" to="/tin-tuc">← Danh sách tin tức</Link>
 {status==='loading' ? <p role="status">Đang tải bài viết…</p> : status==='missing' ? <div className="hp-news-empty"><h1>Không tìm thấy bài viết</h1><p>Bài viết chưa được công khai hoặc không tồn tại.</p></div> : status==='error' ? <div role="alert">Không tải được bài viết. <button onClick={()=>setRevision(v=>v+1)}>Thử lại</button></div> : <><NewsArticle post={state.post}/>{state.related.length>0 && <section className="hp-news-related"><h2>Bài viết liên quan</h2><div className="hp-news-grid">{state.related.map(post=><NewsCard key={post.id} post={post}/>)}</div></section>}</>}
 </div></section>
}
