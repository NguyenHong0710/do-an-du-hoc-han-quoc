const paths = {
  search: 'M21 21l-6-6 M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0',
  mail: 'M3 5h18v14H3z M3 5l9 7 9-7',
  calendar: 'M4 5h16v16H4z M4 10h16 M8 3v4 M16 3v4 M8 14h2 M14 14h2 M8 18h2',
  info: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0 M12 11v6 M12 7h.01',
  phone: 'M8 3H4a1 1 0 0 0-1 1c0 9 8 17 17 17a1 1 0 0 0 1-1v-4l-5-2-2 3a14 14 0 0 1-7-7l3-2-2-5z',
  chat: 'M21 11a8 8 0 0 1-8 8H5l-3 3V11a9 9 0 0 1 19 0z M7 10h10 M7 14h6',
  refresh: 'M20 7a9 9 0 0 0-15-2L2 8 M2 3v5h5 M4 17a9 9 0 0 0 15 2l3-3 M22 21v-5h-5',
  check: 'M20 6L9 17l-5-5',
  chevron: 'M6 9l6 6 6-6',
  overview: 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
  students: 'M3 9l9-5 9 5-9 5-9-5 M7 12v5c3 3 7 3 10 0v-5 M21 9v8',
  staff: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-4-4',
  school: 'M3 21h18 M5 21V9l7-6 7 6v12 M9 21v-6h6v6 M9 10h.01 M15 10h.01',
  folder: 'M3 7V5h6l3 3h9v12H3V7z',
  content: 'M3 4h18v16H3z M3 9h18 M8 9v11 M12 13h5 M12 16h5',
  home: 'M3 11l9-8 9 8 M5 10v11h5v-7h4v7h5V10',
  logout: 'M9 3H3v18h6 M9 12h12 M16 7l5 5-5 5',
  menu: 'M4 6h16 M4 12h16 M4 18h16',
  close: 'M6 6l12 12 M18 6L6 18',
  arrow: 'M5 12h14 M13 6l6 6-6 6',
}

export default function AdminIcon({ name }) {
  return <svg className="admin-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={paths[name]} /></svg>
}
