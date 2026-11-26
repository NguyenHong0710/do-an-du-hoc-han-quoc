import { Link } from 'react-router-dom'
import { newsDate, newsPublishedAt } from './newsDate.js'
import { newsText } from './newsContent.js'

export default function NewsCard({ post, featured = false }) {
  const publishedAt = newsPublishedAt(post)
  const url = '/tin-tuc/' + post.duong_dan
  return <article className={'hp-news-card'+(featured ? ' hp-news-featured' : '')+(post.anh_dai_dien_url ? ' has-image' : '')}>
    {post.anh_dai_dien_url && <Link className="hp-news-card-image" to={url} tabIndex={-1} aria-hidden="true"><img src={post.anh_dai_dien_url} alt="" loading={featured ? 'eager' : 'lazy'}/></Link>}
    <div className="hp-news-card-copy">
      {featured && <p className="hp-news-kicker">TIN NỔI BẬT</p>}
      {publishedAt && <p className="hp-news-meta"><time dateTime={publishedAt}>{newsDate(publishedAt)}</time></p>}
      <h2><Link to={url}>{post.tieu_de}</Link></h2>
      <p className="hp-news-summary">{post.tom_tat || newsText(post.noi_dung).replace(/\s+/g, ' ').trim()}</p>
      <Link className="hp-news-read" to={url}>Đọc bài viết <span aria-hidden="true">↗</span></Link>
    </div>
  </article>
}
