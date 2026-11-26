import { useState } from 'react'
import AboutVisaGallery from './AboutVisaGallery.jsx'
import './content.css'
import './about.css'

function Paragraphs({ text }) {
  return (text || '').split(/\r?\n(?:[ \t]*\r?\n)+/).filter(part => part.trim()).map((part, index) => <p key={index}>{part}</p>)
}

function AboutImage({ image, hero = false }) {
  const [failed, setFailed] = useState(null)
  if (!image?.url) return null
  return <figure className={`about-photo${hero ? ' about-photo-hero' : ''}`}>
    {failed === image.url ? <div className="about-photo-fallback" role="img" aria-label={image.mo_ta}>Ảnh chưa tải được</div> : <img src={image.url} alt={image.mo_ta || ''} loading={hero ? 'eager' : 'lazy'} style={{ objectFit: image.hien_thi || 'cover' }} onError={() => setFailed(image.url)} />}
    {image.chu_thich && <figcaption>{image.chu_thich}</figcaption>}
  </figure>
}

export default function AboutContent({ data, presentation }) {
  if (presentation === 'hp' && data.cau_truc?.cac_khoi.some(block => (block.id === 'gioi-thieu-trung-tam' || block.id === 'doi-tac-tuyen-sinh'))) return <AboutBrandContent data={data} />
  if (!data.cau_truc) return <article className="container public-content-page"><p className="eyebrow">HP · THÔNG TIN CÔNG KHAI</p><h1>{data.tieu_de}</h1>{data.tom_tat && <p className="public-content-lead">{data.tom_tat}</p>}<div className="public-content-body"><Paragraphs text={data.noi_dung} /></div></article>
  const structure = data.cau_truc
  const blocks = structure.cac_khoi.filter(block => block.hien)
  return <article className="container hp-about">
    <header className={`about-intro${structure.mo_dau.anh?.url ? ' about-intro-with-image' : ''}`}>
      <div className="about-intro-copy"><p className="eyebrow">GIỚI THIỆU HP</p><h1>{data.tieu_de}</h1>{data.tom_tat && <div className="about-lead"><Paragraphs text={data.tom_tat} /></div>}<span className="about-accent-line" aria-hidden="true" /></div>
      <AboutImage image={structure.mo_dau.anh} hero />
    </header>
    {data.noi_dung?.trim() && <div className="about-original about-prose"><Paragraphs text={data.noi_dung} /></div>}
    <div className="about-sections">{blocks.map(block => {
      if (block.id === 'vinh-danh-visa') return <AboutVisaGallery key={block.id} block={block} />
      if (block.loai === 'van_ban') return <section className="about-highlight about-prose" key={block.id}>{block.tieu_de && <h2>{block.tieu_de}</h2>}<Paragraphs text={block.noi_dung} /></section>
      if (block.loai === 'luoi_the') return <section className="about-card-section" key={block.id}>
        {(block.tieu_de || block.noi_dung) && <div className="about-section-heading about-prose">{block.tieu_de && <h2>{block.tieu_de}</h2>}<Paragraphs text={block.noi_dung} /></div>}
        <div className="about-cards">{block.cac_the.map(card => <article className="about-card" key={card.id}><AboutImage image={card.anh} />{(card.tieu_de || card.noi_dung) && <div className="about-card-copy about-prose">{card.tieu_de && <h3>{card.tieu_de}</h3>}<Paragraphs text={card.noi_dung} /></div>}</article>)}</div>
      </section>
      const hasCopy = Boolean(block.tieu_de || block.noi_dung)
      return <section className={`about-split${block.anh?.url && hasCopy ? ' about-split-with-image' : ''}${block.vi_tri_anh === 'trai' ? ' about-image-left' : ''}`} key={block.id}>
        {hasCopy && <div className="about-split-copy about-prose">{block.tieu_de && <h2>{block.tieu_de}</h2>}<Paragraphs text={block.noi_dung} /></div>}
        <AboutImage image={block.anh} />
      </section>
    })}</div>
  </article>
}

const activityIcons = {
  'tu-van-du-hoc': 'study',
  'dao-tao-tieng-han': 'book',
  'thu-tuc-visa': 'document',
  'ho-tro-hoc-vien': 'people',
}

function AboutIcon({ name }) {
  const paths = {
    study: <><path d="m2 9 10-5 10 5-10 5L2 9Z" /><path d="M6 11v6c4 3 8 3 12 0v-6M22 9v7" /></>,
    book: <><path d="M12 5v15M12 5C9 3 5 3 2 4v15c4-1 7-1 10 1 3-2 6-2 10-1V4c-3-1-7-1-10 1Z" /></>,
    document: <><path d="M5 2h10l4 4v16H5V2Z M14 2v5h5M9 11h6M9 15h6M9 18h4" /></>,
    people: <><circle cx="12" cy="7" r="3" /><path d="M6 21v-3a6 6 0 0 1 12 0v3H6ZM4 5a3 3 0 0 0 0 6M20 5a3 3 0 0 1 0 6M4 14a4 4 0 0 0-3 4v2h2M20 14a4 4 0 0 1 3 4v2h-2" /></>,
    calendar: <><rect x="3" y="5" width="18" height="17" rx="2" /><path d="M7 2v6M17 2v6M3 11h18M7 15h3M14 15h3M7 18h3" /></>,
    target: <><circle cx="11" cy="13" r="9" /><circle cx="11" cy="13" r="5" /><path d="m11 13 9-10M17 3h4v4" /></>,
    image: <><rect x="2" y="3" width="20" height="18" rx="2" /><circle cx="8" cy="9" r="2" /><path d="m2 18 6-5 4 3 4-6 6 8" /></>,
  }
  return <svg className="about-b-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{paths[name] || paths.study}</svg>
}

function AboutHeading({ block }) {
  return <div className="about-b-heading">{block.tieu_de && <h2>{block.tieu_de}</h2>}<Paragraphs text={block.noi_dung} /></div>
}

function AboutPartners({ block }) {
  // No replacement photos: these slots stay explicit until original HP images are available.
  const photos = (block?.cac_the || []).map(card => card.anh)
  return <section className="about-b-partners" aria-labelledby="about-partners-title">
    <div className="about-b-partner-copy">
      <h2 id="about-partners-title">{block.tieu_de}</h2>
      <span className="about-b-underline" aria-hidden="true" />
      <Paragraphs text={block?.noi_dung} />
    </div>
    <div className="about-b-partner-gallery">
      {Array.from({ length: 4 }, (_, index) => <div className={index === 0 ? 'about-b-partner-main' : 'about-b-partner-small'} key={index}>
        {photos[index]?.url ? <AboutImage image={{ ...photos[index], hien_thi: 'contain' }} /> : <div className="about-b-missing-photo"><AboutIcon name="image" /><span>{index === 0 ? 'Ảnh ký kết / hợp tác' : `Ảnh hợp tác ${index}`}</span><small>Chưa có ảnh gốc</small></div>}
      </div>)}
    </div>
  </section>
}

function AboutBrandContent({ data }) {
  const structure = data.cau_truc
  const blocks = structure.cac_khoi.filter(block => block.hien && block.id !== 'thong-tin-lien-he')
  const partner = blocks.find(block => block.id === 'doi-tac-tuyen-sinh')
  const standardOrder = ['gioi-thieu-trung-tam', 'hanh-trinh-phat-trien', 'linh-vuc-hoat-dong', 'doi-tac-tuyen-sinh', 'vinh-danh-visa', 'dinh-huong']
  const ordered = standardOrder.flatMap(id => blocks.filter(block => block.id === id))
  const extra = blocks.filter(block => !standardOrder.includes(block.id))
  const titleParts = data.tieu_de.split('Hàn Quốc HP')
  return <article className="hp-about-b">
    <header className={`about-b-banner${structure.mo_dau.anh?.url ? ' about-b-banner-with-photo' : ''}`}>
      <div className="container about-b-banner-inner">
        <div className="about-b-banner-copy">
          <p className="about-b-eyebrow">GIỚI THIỆU HP</p>
          <h1>{titleParts.map((part, index) => <span key={index}>{index > 0 && <em>Hàn Quốc HP</em>}{part}</span>)}</h1>
          <div className="about-b-lead"><Paragraphs text={data.tom_tat} /></div>
          <span className="about-b-underline" aria-hidden="true" />
        </div>
        {structure.mo_dau.anh?.url && <AboutImage image={structure.mo_dau.anh} hero />}
        {!structure.mo_dau.anh?.url && <div className="about-b-banner-motif" aria-hidden="true"><span>HP</span><i /><i /><i /></div>}
      </div>
      <svg className="about-b-wave" viewBox="0 0 1440 70" preserveAspectRatio="none" aria-hidden="true"><path fill="#33b9fa" opacity=".6" d="M0 5C310 110 700 45 1050 22S1300 0 1440 15V70H0Z" /><path fill="#f5fbff" d="M0 35C350 110 710 12 1070 36S1320 8 1440 32V70H0Z" /></svg>
    </header>
    <div className="container about-b-body">
      {data.noi_dung?.trim() && <div className="about-b-original"><Paragraphs text={data.noi_dung} /></div>}
      {[...ordered, ...extra].map(block => {
        if (block.id === 'vinh-danh-visa') return <AboutVisaGallery key={block.id} block={block} />
        if (block.id === 'doi-tac-tuyen-sinh') return <AboutPartners key={block.id} block={partner} />
        if (block.id === 'gioi-thieu-trung-tam') return <section className="about-b-overview" key={block.id}>
          <AboutImage image={block.anh} />
          <div className="about-b-overview-copy"><AboutHeading block={block} />
            <ul className="about-b-highlights">
              <li><AboutIcon name="study" /><strong>Tư vấn du học</strong></li>
              <li><AboutIcon name="book" /><strong>Đào tạo tiếng Hàn</strong></li>
              <li><AboutIcon name="target" /><strong>Lộ trình phù hợp</strong></li>
            </ul>
          </div>
        </section>
        if (block.loai === 'luoi_the') {
          const activities = block.id === 'linh-vuc-hoat-dong'
          return <section className={activities ? 'about-b-activities' : 'about-b-journey'} key={block.id}>
            <AboutHeading block={block} />
            <div className="about-b-cards">{block.cac_the.map(card => <article className={`about-b-card${card.id === 'moc-daegu-2023' ? ' about-b-map-card' : ''}`} key={card.id}>
              <AboutImage image={card.anh ? { ...card.anh, hien_thi: 'contain' } : null} />
              <div className="about-b-card-copy">
                {activities && <AboutIcon name={activityIcons[card.id]} />}
                {card.tieu_de && <h3>{!activities && <AboutIcon name="calendar" />}{card.tieu_de}</h3>}
                <Paragraphs text={card.noi_dung} />
              </div>
            </article>)}</div>
          </section>
        }
        if (block.id === 'dinh-huong') return <section className="about-b-direction" key={block.id}>
          <div className="about-b-direction-copy"><div className="about-b-direction-heading"><AboutIcon name="target" />{block.tieu_de && <h2>{block.tieu_de}</h2>}</div><Paragraphs text={block.noi_dung} /></div>
          {block.anh?.url ? <AboutImage image={block.anh} /> : <div className="about-b-direction-motif" aria-hidden="true"><AboutIcon name="target" /></div>}
        </section>
        return <section className="about-b-extra" key={block.id}><AboutHeading block={block} /><AboutImage image={block.anh} /></section>
      })}
    </div>
  </article>
}
