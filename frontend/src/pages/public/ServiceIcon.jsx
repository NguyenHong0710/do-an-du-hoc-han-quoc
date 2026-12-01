export default function ServiceIcon({ name = 'study' }) {
  const paths = {
    study: <><path d="m2 8 10-5 10 5-10 5L2 8Z" /><path d="M6 10v7c4 3 8 3 12 0v-7M22 8v7" /></>,
    language: <><path d="M12 5v16M12 5C8 2 4 3 2 4v15c4-2 7-1 10 2 3-3 6-4 10-2V4c-2-1-6-2-10 1Z" /></>,
    visa: <><rect x="4" y="2" width="16" height="20" rx="2" /><circle cx="12" cy="9" r="2.5" /><path d="M8 16c0-4 8-4 8 0M8 19h8" /></>,
    support: <><path d="m2 8 5-4 5 2 5-2 5 4-4 9-4 3-4-1-5-4-3-7Z" /><path d="m7 4 5 2-4 5c1 2 3 1 5-1l6 5M10 15l4 4" /></>,
    plane: <path d="m22 2-7 20-4-9-9-4L22 2ZM11 13 22 2" />,
    work: <><rect x="2" y="7" width="20" height="14" rx="2" /><path d="M8 7V3h8v4M2 12c6 3 14 3 20 0M12 12v5" /></>,
    document: <><path d="M14 2H5v20h14V7l-5-5ZM14 2v5h5M8 12h8M8 16h8" /></>,
    phone: <><rect x="6" y="2" width="12" height="20" rx="2" /><path d="M10 5h4M11 18h2" /></>,
  }
  return <svg className="service-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{paths[name] || paths.support}</svg>
}
