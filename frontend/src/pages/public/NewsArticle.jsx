import NewsContent from './NewsContent.jsx'
import { imageReferences, readNews } from './newsContent.js'
import { newsDate, newsPublishedAt } from './newsDate.js'
export default function NewsArticle({ post }) {
  const publishedAt = newsPublishedAt(post)
  const coverInBody=imageReferences(readNews(post.noi_dung).content).some(path=>post.anh_noi_dung_urls?.[path]===post.anh_dai_dien_url)
  return <article className="hp-news-article">
    <header>{publishedAt && <p className="hp-news-meta"><time dateTime={publishedAt}>{newsDate(publishedAt)}</time></p>}
    <h1>{post.tieu_de || 'Tiêu đề bài viết'}</h1>{post.tom_tat && <p className="hp-news-lead">{post.tom_tat}</p>}</header>
    {post.anh_dai_dien_url && !coverInBody && <img className="hp-news-cover" src={post.anh_dai_dien_url} alt={post.tieu_de || ''}/>}
    <NewsContent body={post.noi_dung} urls={post.anh_noi_dung_urls}/>
  </article>
}
