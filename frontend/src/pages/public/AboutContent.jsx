import { useState } from 'react'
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

export default function AboutContent({ data }) {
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
