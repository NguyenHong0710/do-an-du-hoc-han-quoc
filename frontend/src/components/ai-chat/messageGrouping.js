// Visual grouping only. System events, author changes and long pauses start a new group.
export function continuesMessageGroup(previous, message) {
  if (!previous || previous.role === 'system' || message.role === 'system' || previous.role !== message.role) return false
  if (message.role === 'staff' && (!message.sender_name || previous.sender_name !== message.sender_name)) return false
  if (previous.sender_id !== message.sender_id) return false
  const before = new Date(previous.created_at), current = new Date(message.created_at)
  const elapsed = current.getTime() - before.getTime()
  return Number.isFinite(elapsed) && elapsed >= 0 && elapsed <= 5 * 60 * 1000 && before.toDateString() === current.toDateString()
}
