const paths = {
  document: 'M5 3h10l4 4v14H5z M14 3v5h5 M8 12h8 M8 16h6',
  stamp: 'M8 3h8v5l-2 3v3h5v4H5v-4h5v-3L8 8z M5 21h14',
  check: 'M5 12l4 4L19 6',
  paper: 'M7 3h13v15H7z M4 7v14h12',
  scan: 'M3 8V3h5 M16 3h5v5 M21 16v5h-5 M8 21H3v-5 M7 12h10',
  refresh: 'M20 7v5h-5 M4 17v-5h5 M5 8a8 8 0 0 1 14-2l1 6 M4 12l1 6a8 8 0 0 0 14-2',
  eye: 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
}
export default function DocumentIcon({ name = 'document' }) {
  return <svg className="hp-document-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={paths[name] || paths.document}/></svg>
}
