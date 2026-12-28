// Board view check: renders the real components to HTML and checks what a visitor gets.
// Run from vue-app after npm install:  node check-views.mjs
// Exits non-zero on any failure.
import { createServer } from 'vite'
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'

const vite = await createServer({ server: { middlewareMode: true, ws: false }, appType: 'custom', logLevel: 'error' })
let failures = 0
const report = (label, ok, detail = '') => {
  if (!ok) failures++
  console.log(`${ok ? 'PASS' : 'FAIL'}  ${label}${ok || !detail ? '' : `  (${detail})`}`)
}
const render = async (name, props, config = {}) => {
  const component = (await vite.ssrLoadModule(`/src/components/${name}.vue`)).default
  const app = createSSRApp({ render: () => h(component, props) })
  app.provide('$roadmapConfig', { settings: { enable_voting: true, enable_comments: true }, i18n: {}, ...config })
  return renderToString(app)
}

const day = (offset) => {
  const d = new Date()
  d.setDate(d.getDate() + offset)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
let id = 0
const item = (title, slug, extra = {}) => ({
  id: ++id, title, content: title, excerpt: title, votes: 0, comment_count: 0, categories: [], author: 'A',
  status: [{ id: 1, slug, name: slug }], date: `${day(0)}T00:00:00`, ...extra
})
const statuses = ['under-review', 'planned', 'in-progress', 'completed'].map((slug, i) => ({ id: i, slug, name: slug }))

// List: groups are open on first load.
const list = await render('RoadmapList', { items: [item('Alpha', 'planned'), item('Beta', 'completed')], statuses })
report('list groups start open', !list.includes('aria-expanded="false"') && !/roadmap-list-items"[^>]*display:\s*none/.test(list))

// Timeline: elapsed days of the period count, and overdue work is never dropped.
const timeline = await render('RoadmapTimeline', {
  statuses,
  items: [
    item('Late now', 'in-progress', { target_date: day(-1) }),
    item('Late long ago', 'planned', { target_date: day(-400) }),
    item('Due today', 'planned', { target_date: day(0) }),
    item('Finished long ago', 'completed', { target_date: day(-400) }),
    item('Paused and late', 'on-hold', { start_date: day(-40), end_date: day(-10) }),
    item('Far away', 'planned', { target_date: day(400) })
  ]
})
for (const [title, shown] of [['Late now', true], ['Late long ago', true], ['Due today', true], ['Paused and late', true], ['Finished long ago', false], ['Far away', false]]) {
  report(`timeline ${shown ? 'shows' : 'leaves out'} "${title}"`, timeline.includes(`>${title}</p>`) === shown)
}
report('timeline marks overdue items only', timeline.split('roadmap-timeline-overdue').length - 1 === 3)
const cards = timeline.match(/<div[^>]*roadmap-timeline-item[ "][^>]*>/g) || []
report('timeline names a single month once', !/>\s*(\w+) - \1 \d{4}/.test(timeline))
report('timeline cards are in the tab order with a name', cards.length === 4 && cards.every((c) => c.includes('tabindex="0"') && c.includes('aria-label=')))

// Ideas: one week and one month read as singular.
const ideas = await render('RoadmapIdeaBox', { statuses, categories: [], items: [
  item('Week old', 'planned', { date: `${day(-8)}T00:00:00` }), item('Month old', 'planned', { date: `${day(-40)}T00:00:00` })
] })
report('idea dates read "1 week ago" and "1 month ago"', ideas.includes('1 week ago') && ideas.includes('1 month ago'))

// Header: Add Item for people who may add, in manage mode only.
const header = (props) => render('RoadmapHeader', { mode: 'manage', canManage: true, canAdd: true, ...props })
report('header offers Add Item in manage mode', (await header({})).includes('Add Item'))
report('header hides Add Item in view mode', !(await header({ mode: 'view' })).includes('Add Item'))
report('header hides Add Item without permission', !(await header({ canAdd: false })).includes('Add Item'))
report('search has a name', /type="search"[^>]*aria-label=/.test(await header({})))

// Dialogs: every visible label belongs to a field.
for (const [name, props, config] of [
  ['SuggestionModal', { categories: [] }, { is_pro: true, settings: { enable_guest_suggestions: true } }],
  ['ItemModal', { statuses, categories: [], isPro: true }, {}],
  ['CommentModal', { item: item('Gamma', 'planned') }, {}]
]) {
  const html = await render(name, props, config)
  const labels = html.match(/<label[^>]*class="roadmap-form-label"[^>]*>/g) || []
  const orphans = labels.filter((l) => {
    const target = (l.match(/for="([^"]+)"/) || [])[1]
    return !target || !html.includes(` id="${target}"`)
  })
  report(`${name}: ${labels.length} labels tied to fields`, labels.length > 0 && !orphans.length, `${orphans.length} loose`)
}

await vite.close()
console.log(`\n${failures ? 'FAILED' : 'OK'}: ${failures} failure(s)`)
process.exit(failures ? 1 : 0)
