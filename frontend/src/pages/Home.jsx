import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/client.js'
import HomeBanners from '../components/HomeBanners.jsx'
import HomeScholarships from './HomeScholarships.jsx'
import HomeConsultation from './HomeConsultation.jsx'
import SchoolImage from './public/SchoolImage.jsx'
import { homeContent } from './homeContent.js'
import { homeMedia } from './homeMedia.js'
import NewsCard from './public/NewsCard.jsx'
import './public/news.css'
import './home.css'

function useHomeContent() {
  const [content, setContent] = useState({})
  useEffect(() => {
    const controller = new AbortController()
    const requests = [['schools', '/public/truong?per_page=3'], ...(homeContent.features.news ? [['news', '/public/tin-tuc?per_page=3']] : [])]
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



// Presentation only: retain API spelling while making all-caps school names readable.
function schoolDisplayName(name = '') {
  return name === name.toLocaleUpperCase('vi-VN')
    ? name.toLocaleLowerCase('vi-VN').replace(/(^|\s)(\p{L})/gu, (_, space, letter) => space + letter.toLocaleUpperCase('vi-VN'))
    : name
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
        <div className="hp-why-intro"><p className="hp-kicker">01 / VÌ SAO CHỌN HP?</p><h1 id="hp-why-title">Vì sao chọn <em>HP?</em></h1><p className="hp-intro-tagline">Đi xa hơn. Bắt đầu từ hiểu mình.</p><p className="hp-lead">Một lựa chọn du học tốt bắt đầu từ chính bạn. Cùng HP tìm hướng đi cho hành trình Hàn Quốc.</p></div>
        <div className="hp-why-detail"><ol className="hp-reasons">{homeContent.reasons.map((reason,index) => <li key={reason.id}><div className="hp-reason-marker"><span className="hp-row-number" aria-hidden="true">0{index + 1}</span><WhyIcon name={reason.id} /></div><div><h2>{reason.title}</h2><p>{reason.text}</p></div></li>)}</ol></div>
        <div className="hp-why-bottom"><Link className="hp-text-link" to="/gioi-thieu">Gặp gỡ HP <Arrow /></Link><p className="hp-connection">VIỆT NAM ↔ HÀN QUỐC · KẾT NỐI ĐỂ ĐỒNG HÀNH</p></div>
      </div></section>

      <section className="hp-section hp-programs" aria-labelledby="hp-programs-title"><div className="container">
        <header className="hp-section-heading"><div><p className="hp-kicker">02 / CÁC HỆ DU HỌC HÀN QUỐC</p><h2 id="hp-programs-title">Các hệ du học Hàn Quốc tại HP</h2><p className="hp-section-subtitle">Nhiều hướng đi. Một lựa chọn của bạn.</p></div><p>Ngôn ngữ, chuyên ngành hay sau đại học?<br />{' '}Bắt đầu từ mục tiêu bạn muốn theo đuổi.</p></header>
        <div className="hp-program-grid">{homeContent.programs.map(program => <article className={`hp-program hp-program-${program.id}`} key={program.id}><img className="hp-program-photo" src={homeMedia.programs[program.id].src} alt={homeMedia.programs[program.id].alt} style={{ objectPosition: homeMedia.programs[program.id].position }} loading="lazy" decoding="async" /><div className="hp-program-body"><div className="hp-program-top"><span>{program.label}</span><Arrow /></div><strong className="hp-program-code">{program.code}</strong><div className="hp-program-copy"><h3>{program.title}</h3><p>{program.text}</p></div><p className="hp-program-note">{program.note}</p></div></article>)}</div>
        <p className="hp-small-note">Trao đổi với HP để xác nhận điều kiện tuyển sinh, thời gian và chi phí theo trường, chương trình và kỳ nhập học.</p>
      </div></section>

      <HomeScholarships />

      <section className="hp-section hp-campus" aria-labelledby="hp-schools-title"><div className="container"><header className="hp-section-heading"><div><p className="hp-kicker">04 / KHÁM PHÁ TRƯỜNG HÀN QUỐC</p><h2 id="hp-schools-title">Khám phá trường học</h2><p className="hp-section-subtitle">Một góc nhìn. Nhiều điểm đến.</p></div><Link className="hp-text-link" to="/truong-hoc">Tất cả trường học <Arrow /></Link></header>
        {schools?.items.length ? <div className="hp-school-grid">{schools.items.slice(0, 3).map(school => <article className="hp-school-card" key={school.id}><Link className="hp-school-photo" to={`/truong-hoc/${school.id}`} aria-label={`Khám phá ${school.ten_truong}`}><SchoolImage school={school} /><span className="hp-photo-arrow" aria-hidden="true">↗</span></Link><p className="hp-school-region">{school.khu_vuc?.ten_khu_vuc || 'Hàn Quốc'}</p><h3><Link to={`/truong-hoc/${school.id}`}>{schoolDisplayName(school.ten_truong)}</Link></h3>{school.ten_tieng_han && <p lang="ko" className="hp-school-korean">{school.ten_tieng_han}</p>}</article>)}</div> : <ContentState result={schools} name="danh sách trường" />}
      </div></section>

      <section className="hp-section hp-language" aria-labelledby="hp-language-title"><div className="container hp-language-grid">
        <figure className="hp-language-photo"><img src={homeMedia.classroom.src} alt={homeMedia.classroom.alt} width="867" height="650" loading="lazy" decoding="async" /></figure>
        <div className="hp-language-copy">
          <div className="hp-language-heading"><p className="hp-kicker">05 / ĐÀO TẠO TIẾNG HÀN TẠI HP</p><h2 id="hp-language-title">Đào tạo tiếng Hàn tại HP</h2><p className="hp-section-subtitle">Tiếng Hàn mở lời. Bạn mở tương lai.</p></div>
          <div className="hp-class-formats">{homeContent.korean.formats.map(format => <span key={format}><KoreanIcon name={format} />{format}</span>)}</div>
          <div className="hp-language-courses">{homeContent.korean.courses.map(course => <div key={course.title} className={'hp-language-course' + (course.title === 'TOPIK & phỏng vấn' ? ' hp-language-course-topik' : '')}><KoreanIcon name={course.title} /><div><h3>{course.title}</h3><p>{course.text}</p></div></div>)}</div>
          <div className="hp-skill-line">{homeContent.korean.skills.map(skill => <span key={skill}><KoreanIcon name={skill} />{skill}</span>)}</div>
          <div className="hp-language-action"><Link className="hp-text-link hp-language-cta" to="/lien-he">Tìm lớp học phù hợp <Arrow /></Link><p className="hp-small-note">Liên hệ để cập nhật lịch khai giảng, học phí và điều kiện hỗ trợ.</p></div>
        </div>
      </div></section>

      {homeContent.features.news && <section className="hp-section hp-home-news" aria-labelledby="hp-news-title"><div className="container"><header className="hp-section-heading"><div><p className="hp-kicker">06 / HOẠT ĐỘNG & TIN TỨC HP</p><h2 id="hp-news-title">Tin tức &amp; hoạt động</h2><p className="hp-section-subtitle">Tin tức mới nhất</p></div><Link className="hp-text-link" to="/tin-tuc">Xem tất cả tin tức <Arrow /></Link></header>
        {!!photos.length && <div className="hp-activity-grid">{photos.map(photo => <ActivityPhoto key={`${photo.id}-${photo.src}`} photo={photo} />)}</div>}
        {news?.items.length ? <div className="hp-news-grid">{news.items.slice(0, 3).map(item => <NewsCard key={item.id} post={item} />)}</div> : news && !news.error ? <p className="hp-news-intro">Góc chia sẻ về học tập, tiếng Hàn và những hoạt động của trung tâm. Đón đọc các cập nhật tiếp theo từ HP.</p> : <ContentState result={news} name="bài viết" />}
      </div></section>}

      <HomeConsultation />
    </div>
  </>
}
