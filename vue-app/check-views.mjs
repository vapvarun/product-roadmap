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

// Timeline: an item sits under the month it is due, whatever its status; one without a date comes last.
const month = (offset, d = 1) => {
  const t = new Date(new Date().getFullYear(), new Date().getMonth() + offset, d)
  return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-01`
}
const boxes = async (span) => {
  const html = await render('RoadmapTimeline', { statuses, proFeatures: { timeline_default_view: span }, items: [
    item('No date', 'in-progress'),
    item('Third month', 'planned', { target_date: month(2) }),
    item('Second month', 'under-review', { target_date: month(1), start_date: day(-3), end_date: day(3) }),
    item('Late one', 'under-review', { target_date: day(-3) }),
    item('Shipped', 'completed', { target_date: month(1) })
  ] })
  return html.split(/roadmap-timeline-section[" ]/).slice(1).map((s) => (s.match(/<h4[^>]*>\s*([^<]*?)\s*</g) || []).map((t) => t.replace(/<h4[^>]*>\s*|\s*<$/g, '')).join('|'))
}
for (const span of ['current', 'all']) {
  const got = await boxes(span)
  report(`timeline (${span}) fills the boxes by due month`, JSON.stringify(got) === '["Late one","Second month","Third month|No date","Shipped"]', JSON.stringify(got))
}

// Minimal, the default view: the headings are quarters, so an item sits under the quarter it is due.
const quarter = (offset) => {
  const t = new Date(new Date().getFullYear(), Math.floor(new Date().getMonth() / 3) * 3 + offset * 3, 1)
  return `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}-01`
}
const minimal = await render('RoadmapMinimal', { statuses, items: [
  item('Shipped', 'completed', { target_date: day(-3) }),
  item('Next quarter', 'in-progress', { target_date: quarter(1) }),
  item('No date', 'planned'),
  item('No date, started', 'in-progress'),
  item('This quarter', 'planned', { target_date: quarter(0) }),
  item('Far', 'planned', { target_date: quarter(2) }),
  item('Late', 'under-review', { target_date: day(-400) })
] })
const quarters = minimal.split(/roadmap-minimal-group[" ]/).slice(1).map((s) => (s.match(/<h3[^>]*>\s*([^<]*?)\s*</g) || []).map((t) => t.replace(/<h3[^>]*>\s*|\s*<$/g, '')).join('|'))
report('minimal fills the groups by due quarter, finished ones last', JSON.stringify(quarters) === '["No date, started|This quarter|Late","Next quarter","No date|Far","Shipped"]', JSON.stringify(quarters))
const buttons = (minimal.match(/<button[^>]*roadmap-minimal-filter[^>]*>[^<]*/g) || [])
report('minimal filters are buttons in workflow order that say which is on', buttons.map((b) => b.replace(/^.*>\s*/, '').trim()).join() === 'All,under-review,planned,in-progress,completed' && buttons.map((b) => (b.match(/aria-pressed="(\w+)"/) || [])[1]).join() === 'true,false,false,false,false', buttons.join())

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

// Cards: one comment and one vote read as singular, and dates are the ones PHP sent.
for (const name of ['RoadmapItem', 'ItemDetailModal']) {
  const html = await render(name, { item: item('One', 'planned', { votes: 1, comment_count: 1, target_date: '2031-02-01', target_date_label: '1. Februar 2031' }) }, { i18n: { vote: 'vote', votes: 'votes', comment: 'comment', comments: 'comments' } })
  const text = html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ')
  report(`${name}: "1 vote", "1 comment"`, text.includes('1 vote ') && text.includes('1 comment ') && !/1 (votes|comments)/.test(text), text)
  report(`${name}: date as sent`, text.includes('1. Februar 2031'))
}

// Add Item: Save is the form's own button, so the required marks work, and it waits while saving.
const adding = await render('ItemModal', { statuses, categories: [], saving: true })
const save = (adding.match(/<button[^>]*type="submit"[^>]*>/) || [''])[0]
report('ItemModal: Save submits the form', !!save && adding.includes(`<form id="${(save.match(/form="([^"]+)"/) || [])[1]}"`))
report('ItemModal: Save waits while saving', save.includes('disabled'))

// Add Item: starts at the owner's Default Status, or the first status when that one is gone.
const chosen = async (props, default_status) =>
  ((await render('ItemModal', { statuses, categories: [], ...props }, { settings: { default_status } })).match(/<option value="([^"]+)"[^>]* selected/) || [])[1]
report('ItemModal: a new item starts at Default Status', (await chosen({}, 'in-progress')) === 'in-progress')
report('ItemModal: a deleted Default Status falls back to the first one', (await chosen({}, 'gone')) === 'under-review')
report('ItemModal: an item keeps its own status', (await chosen({ item: item('Delta', 'completed') }, 'in-progress')) === 'completed')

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
