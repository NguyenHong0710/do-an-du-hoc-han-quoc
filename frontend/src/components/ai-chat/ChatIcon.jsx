export default function ChatIcon({ name = 'bot' }) {
  const paths = {
    bot: 'M12 3v3M10 3h4M6 7h12a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2ZM1 11v5M23 11v5M8 12h.01M16 12h.01M9 16h6',
    close: 'm6 6 12 12M6 18 18 6',
    minus: 'M5 12h14',
    send: 'm3 3 18 9-18 9 4-9-4-9Zm4 9h14',
    arrow: 'M5 12h14m-5-5 5 5-5 5',
    school: 'm2 9 10-5 10 5-10 5L2 9Zm4 2v6c4 3 8 3 12 0v-6M22 9v8',
    person: 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21v-2a8 8 0 0 1 16 0v2',
  }
  return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={paths[name] || paths.bot}/></svg>
}
