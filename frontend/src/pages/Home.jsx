import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/client.js'
import HomeBanners from '../components/HomeBanners.jsx'
import HomeScholarships from './HomeScholarships.jsx'
import HomeConsultation from './HomeConsultation.jsx'
import SchoolImage from './public/SchoolImage.jsx'
import { homeContent } from './homeContent.js'
import { homeMedia } from './homeMedia.js'
import './home.css'

function useHomeContent() {
  const [content, setContent] = useState({})
  useEffect(() => {
    const controller = new AbortController()
    const requests = [['schools', '/public/truong?per_page=3'], ...(homeContent.features.news ? [['news', '/public/tin-tuc']] : [])]
    for (const [key, path] of requests) {
      api.get(path, { signal: controller.signal }).then(({ data }) => {
        if (!controller.signal.aborted) setContent(previous => ({ ...previous, [key]: { items: data.data.items } }))
      }).catch(() => {
        if (!controller.signal.aborted) setContent(previous => ({ ...previous, [key]: { items: [], error: true } }))
      })
    }
    return () => controller.abort()
  }, [])
  return content
}

function ContentState({ result, name }) {
  return <p className="hp-content-state" role={result?.error ? 'alert' : 'status'}>{!result ? `Đang tải ${name}…` : result.error ? `Chưa tải được ${name}. Bạn có thể mở danh sách để thử lại.` : `${name.charAt(0).toUpperCase() + name.slice(1)} đang được cập nhật.`}</p>
}

function ActivityPhoto({ photo }) {
  const [failed, setFailed] = useState(false)
  if (!photo.src || failed) return null
  return <figure><img src={photo.src} alt={photo.alt} loading="lazy" onError={() => setFailed(true)} /><figcaption>{photo.title}</figcaption></figure>
}

function ArticleImage({ item }) {
  const [failed, setFailed] = useState(false)
  if (!item.hinh_anh_url || failed) return null
  return <img src={item.hinh_anh_url} alt={item.tieu_de} loading="lazy" onError={() => setFailed(true)} />
}

const Arrow = () => <span aria-hidden="true">↗</span>

function WhyIcon({ name }) {
  const paths = {
    direction: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18 M16 8l-2 6-6 2 2-6 6-2z',
    connection: 'M8 7H6a5 5 0 0 0 0 10h2 M16 7h2a5 5 0 0 1 0 10h-2 M7 12h10',
    language: 'M12 5v15 M12 5C9 3 5 3 2 4v14c3-1 7-1 10 2 3-3 7-3 10-2V4c-3-1-7-1-10 1',
  }
  return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={paths[name]} /></svg>
}

function KoreanIcon({ name }) {
  const paths = {
    'Trực tuyến': 'M3 4h18v13H3zM8 21h8m-4-4v4',
    'Tại trung tâm': 'M3 21h18M5 21V7l7-4 7 4v14M9 21v-6h6v6M9 9h.01M15 9h.01',
    'Tiếng Hàn từ cơ bản': 'M12 5c-3-2-6-2-10-1v15c4-1 7-1 10 1 3-2 6-2 10-1V4c-4-1-7-1-10 1Zm0 0v15',
    'TOPIK & phỏng vấn': 'M8 3h8v3H8zM8 4H5v17h14V4h-3M8 11l2 2 5-5M8 17h7',
    'Nghe': 'M8 9a4 4 0 0 1 8 0c0 3-4 3-4 6m-7-5V9a7 7 0 0 1 14 0c0 5-5 5-5 9a4 4 0 0 1-8 0',
    'Nói': 'M9 5a3 3 0 0 1 6 0v7a3 3 0 0 1-6 0V5Zm-3 6v1a6 6 0 0 0 12 0v-1m-6 7v4m-3 0h6',
    'Đọc': 'M12 5c-3-2-6-2-10-1v15c4-1 7-1 10 1 3-2 6-2 10-1V4c-4-1-7-1-10 1Zm0 0v15M5 8h4m6 0h4',
    'Viết': 'm16 3 5 5-12 12-6 1 1-6L16 3Zm-3 3 5 5M3 21l6-1-5-5',
  }
  return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={paths[name]} /></svg>
}

export default function Home() {
  const { schools, news } = useHomeContent()
  const photos = homeMedia.moments.filter(photo => photo.src)
  return <>
    <HomeBanners />
    <div className="hp-home hp-editorial">
      <div className="container"><div className="hp-edition"><span>HP · KOREAN STUDY ABROAD</span><span>VIỆT NAM <span aria-hidden="true">↔</span> HÀN QUỐC</span></div></div>
      <section className="hp-section hp-why" aria-labelledby="hp-why-title"><div className="container hp-why-grid">
        <div className="hp-why-intro"><p className="hp-kicker">01 / VÌ SAO CHỌN HP?</p><h1 id="hp-why-title">Đi xa hơn.<br />{' '}Bắt đầu từ<br />{' '}<em>hiểu mình.</em></h1><p className="hp-lead">Một lựa chọn du học tốt bắt đầu từ chính bạn. Cùng HP tìm hướng đi cho hành trình Hàn Quốc.</p><Link className="hp-text-link" to="/gioi-thieu">Gặp gỡ HP <Arrow /></Link></div>
        <div className="hp-why-detail"><div className="hp-connection" role="img" aria-label="Hành trình kết nối Việt Nam – Hàn Quốc">
          <svg className="hp-flight-route" viewBox="0 0 460 145" fill="none" aria-hidden="true">
            <path className="hp-flight-guide" d="M35 120H425 M35 20V120 M425 20V120" />
            <path className="hp-flight-echo" d="M65 105C175-25 295-5 395 55" />
            <path className="hp-flight-line" d="M65 105C175 10 295 0 395 55" />
            <circle className="hp-flight-halo" cx="65" cy="105" r="15" /><circle className="hp-flight-dot" cx="65" cy="105" r="5" />
            <circle className="hp-flight-halo" cx="395" cy="55" r="15" /><circle className="hp-flight-dot" cx="395" cy="55" r="5" />
            <g className="hp-flight-plane" transform="translate(249 27) rotate(7)"><path d="m-13 2 10-4 1-9 4-1 2 9 11 3v4L4 3 2 10h-3l-2-7-10 2z" /></g>
          </svg>
          <div className="hp-route-origin"><strong>VN</strong><span>VIỆT NAM</span></div><div className="hp-route-destination"><strong>KR</strong><span>HÀN QUỐC</span></div>
          <small>KẾT NỐI ĐỂ ĐỒNG HÀNH</small>
        </div><ol className="hp-reasons">{homeContent.reasons.map((reason,index) => <li key={reason.id}><div className="hp-reason-marker"><span className="hp-row-number" aria-hidden="true">0{index + 1}</span><WhyIcon name={reason.id} /></div><div><h2>{reason.title}</h2><p>{reason.text}</p></div></li>)}</ol></div>
      </div></section>

      <section className="hp-section hp-programs" aria-labelledby="hp-programs-title"><div className="container">
        <header className="hp-section-heading"><div><p className="hp-kicker">02 / CÁC HỆ DU HỌC HÀN QUỐC</p><h2 id="hp-programs-title">Nhiều hướng đi.<br />{' '}<em>Một lựa chọn của bạn.</em></h2></div><p>Ngôn ngữ, chuyên ngành hay sau đại học?<br />{' '}Bắt đầu từ mục tiêu bạn muốn theo đuổi.</p></header>
        <div className="hp-program-grid">{homeContent.programs.map(program => <article className={`hp-program hp-program-${program.id}`} key={program.id}><div className="hp-program-top"><span>{program.label}</span><Arrow /></div><strong className="hp-program-code">{program.code}</strong><span className="hp-program-motif" aria-hidden="true">{program.motif}</span><div className="hp-program-copy"><h3>{program.title}</h3><p>{program.text}</p></div><p className="hp-program-note">{program.note}</p></article>)}</div>
        <p className="hp-small-note">Trao đổi với HP để xác nhận điều kiện tuyển sinh, thời gian và chi phí theo trường, chương trình và kỳ nhập học.</p>
      </div></section>

      <HomeScholarships />

      <section className="hp-section hp-campus" aria-labelledby="hp-schools-title"><div className="container"><header className="hp-section-heading"><div><p className="hp-kicker">04 / KHÁM PHÁ TRƯỜNG HÀN QUỐC</p><h2 id="hp-schools-title">Một góc nhìn.<br />{' '}<em>Nhiều điểm đến.</em></h2></div><Link className="hp-text-link" to="/truong-hoc">Tất cả trường học <Arrow /></Link></header>
        {schools?.items.length ? <div className="hp-school-grid">{schools.items.slice(0, 3).map(school => <article className="hp-school-card" key={school.id}><Link className="hp-school-photo" to={`/truong-hoc/${school.id}`} aria-label={`Khám phá ${school.ten_truong}`}><SchoolImage school={school} /><span className="hp-photo-arrow" aria-hidden="true">↗</span></Link><p className="hp-school-region">{school.khu_vuc?.ten_khu_vuc || 'Hàn Quốc'}</p><h3><Link to={`/truong-hoc/${school.id}`}>{school.ten_truong}</Link></h3>{school.ten_tieng_han && <p lang="ko" className="hp-school-korean">{school.ten_tieng_han}</p>}</article>)}</div> : <ContentState result={schools} name="danh sách trường" />}
      </div></section>

      <section className="hp-section hp-language" aria-labelledby="hp-language-title"><div className="container hp-language-grid">
        <div className="hp-language-art" aria-hidden="true">
          <svg className="hp-language-pattern" viewBox="0 0 480 540" fill="none" focusable="false">
            <path d="M30 50h70v60M35 80h30v60M365 45v90h65M345 90h90M30 390h75v70H30zM365 400h60m-30-30v90" />
            <circle cx="405" cy="280" r="32" /><circle cx="58" cy="270" r="22" />
            <path className="hp-language-gridlines" d="M0 180h480M0 360h480M160 0v540M320 0v540" />
          </svg>
          <span className="hp-language-top">KOREAN, WITH HP.</span>
          <span className="hp-hangul" lang="ko">안녕<span>하세요</span></span>
          <span className="hp-language-sticker">TỪ LỜI CHÀO ĐẦU TIÊN<br />{' '}ĐẾN MỘT HÀNH TRÌNH MỚI. ↗</span>
        </div>
        <div className="hp-language-copy">
          <div className="hp-language-heading"><p className="hp-kicker">05 / ĐÀO TẠO TIẾNG HÀN TẠI HP</p><h2 id="hp-language-title">Tiếng Hàn mở lời.<br />{' '}<em>Bạn mở tương lai.</em></h2></div>
          <div className="hp-class-formats">{homeContent.korean.formats.map(format => <span key={format}><KoreanIcon name={format} />{format}</span>)}</div>
          <div className="hp-language-courses">{homeContent.korean.courses.map(course => <div key={course.title} className={'hp-language-course' + (course.title === 'TOPIK & phỏng vấn' ? ' hp-language-course-topik' : '')}><KoreanIcon name={course.title} /><div><h3>{course.title}</h3><p>{course.text}</p></div></div>)}</div>
          <div className="hp-skill-line">{homeContent.korean.skills.map(skill => <span key={skill}><KoreanIcon name={skill} />{skill}</span>)}</div>
          <div className="hp-language-action"><Link className="hp-text-link hp-language-cta" to="/lien-he">Tìm lớp học phù hợp <Arrow /></Link><p className="hp-small-note">Liên hệ để cập nhật lịch khai giảng, học phí và điều kiện hỗ trợ.</p></div>
        </div>
      </div></section>

      {homeContent.features.news && <section className="hp-section hp-home-news" aria-labelledby="hp-news-title"><div className="container"><header className="hp-section-heading"><div><p className="hp-kicker">06 / HOẠT ĐỘNG & TIN TỨC HP</p><h2 id="hp-news-title">Chuyện ở HP.</h2></div><Link className="hp-text-link" to="/tin-tuc">Khám phá tin tức <Arrow /></Link></header>
        {!!photos.length && <div className="hp-activity-grid">{photos.map(photo => <ActivityPhoto key={`${photo.id}-${photo.src}`} photo={photo} />)}</div>}
        {news?.items.length ? <div className="hp-news-grid">{news.items.slice(0, 3).map(item => <article key={item.id}><ArticleImage key={item.hinh_anh_url} item={item} /><p className="hp-kicker">{item.danh_muc_tin?.ten_danh_muc || 'Tin tức'}</p><h3><Link to={`/tin-tuc/${item.duong_dan}`}>{item.tieu_de}</Link></h3><p>{item.tom_tat || item.noi_dung?.slice(0, 180)}</p><Link className="hp-text-link" to={`/tin-tuc/${item.duong_dan}`}>Đọc bài viết <Arrow /></Link></article>)}</div> : news && !news.error ? <p className="hp-news-intro">Góc chia sẻ về học tập, tiếng Hàn và những hoạt động của trung tâm. Đón đọc các cập nhật tiếp theo từ HP.</p> : <ContentState result={news} name="bài viết" />}
      </div></section>}

      <HomeConsultation />
    </div>
  </>
}
