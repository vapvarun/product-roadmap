// One date rule for every view that sorts items by when they are due.
const completedStatuses = ['completed', 'released', 'done', 'shipped']
export const isCompleted = (item) => completedStatuses.includes(item.status?.[0]?.slug)

// The day an item is due, or null. Read as a local day: '2027-02-01' alone is UTC, which is
// 31 January west of London.
export const dueDate = (item) => {
  const date = item.target_date || item.end_date || item.start_date
  return date ? new Date(`${date.slice(0, 10)}T00:00:00`) : null
}
