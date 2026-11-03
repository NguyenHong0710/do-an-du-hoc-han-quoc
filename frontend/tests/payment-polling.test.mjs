import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createPaymentPoller, paymentPollDelay } from '../src/pages/contracts/paymentPolling.js'

const pending = () => ({ san_sang: true, enabled: true, dot_tiep: 1, items: [
  { id: 1, dot: 1, trang_thai: 'CHO_THANH_TOAN', co_the_thanh_toan: true },
] })
const flush = async () => { for (let i = 0; i < 12; i++) await Promise.resolve() }
function fixture({ hidden = false, load } = {}) {
  const doc = new EventTarget(), win = new EventTarget(), timers = new Map(), calls = [], results = [], errors = []
  doc.visibilityState = hidden ? 'hidden' : 'visible'
  let time = 0, id = 0, value = pending(), checkout = null
  const poller = createPaymentPoller({ doc, win, now: () => time,
    load: signal => { calls.push({ time, signal }); return load ? load(signal) : Promise.resolve(value) },
    onData: data => results.push(data), onError: error => errors.push(error), getCheckoutId: () => checkout,
    setTimer: (fn, delay) => { timers.set(++id, { fn, at: time + delay }); return id }, clearTimer: key => timers.delete(key),
  })
  return { poller, calls, results, errors, timers,
    set data(next) { value = next },
    set checkout(next) { checkout = next; poller.reschedule() },
    visibility(state) { doc.visibilityState = state; doc.dispatchEvent(new Event('visibilitychange')) },
    focus() { win.dispatchEvent(new Event('focus')) },
    async advance(ms) {
      await flush()
      const end = time + ms
      for (;;) {
        const next = [...timers].sort((a, b) => a[1].at - b[1].at)[0]
        if (!next || next[1].at > end) break
        timers.delete(next[0]); time = next[1].at; next[1].fn(); await flush()
      }
      time = end; await flush()
    },
  }
}

test('only pending payments, reconciliation and lost webhooks need polling', () => {
  const data = pending()
  assert.equal(paymentPollDelay(data), 30000)
  assert.equal(paymentPollDelay(data, 1), 10000)
  for (const patch of [{ enabled: false }, { san_sang: false }, { items: [] }, { ly_do_chua_mo: 'Chưa có Invoice' }]) {
    assert.equal(paymentPollDelay({ ...data, ...patch }, 1), null)
  }
  for (const state of ['DA_THANH_TOAN', 'DA_THAY_THE']) {
    assert.equal(paymentPollDelay({ ...data, items: [{ ...data.items[0], trang_thai: state }] }, 1), null)
  }
  assert.equal(paymentPollDelay({ ...data, items: [{ ...data.items[0], co_the_thanh_toan: false }] }, 1), null)
  for (const patch of [{ trang_thai: 'CAN_KIEM_TRA' }, { cho_webhook: true }, { can_doi_soat: true }]) {
    assert.equal(paymentPollDelay({ ...data, items: [{ ...data.items[0], ...patch }] }, 1), 30000)
  }
  assert.equal(paymentPollDelay({ ...data, items: [{ id: 2, dot: 1, trang_thai: 'DA_THANH_TOAN' }, ...data.items] }, 1), null)
})

test('new API checks awaiting installments every minute and stops for a closed file or all paid', () => {
  const data = { san_sang: true, enabled: true, co_the_ghi: true, cac_dot: [{ dot: 1, trang_thai: 'CHO_LAP_THONG_BAO' }], items: [] }
  assert.equal(paymentPollDelay(data), 60000)
  assert.equal(paymentPollDelay({ ...data, co_the_ghi: false }), null)
  assert.equal(paymentPollDelay({ ...data, cac_dot: [{ dot: 1, trang_thai: 'DA_THANH_TOAN' }] }), null)
})

test('one initial GET, slower waiting, faster QR, automatically stops after confirmed payment', async () => {
  const f = fixture()
  await f.advance(29999); assert.equal(f.calls.length, 1)
  await f.advance(1); assert.equal(f.calls.length, 2)
  f.checkout = 1
  await f.advance(9999); assert.equal(f.calls.length, 2)
  f.data = { ...pending(), items: [{ id: 1, dot: 1, trang_thai: 'DA_THANH_TOAN' }] }
  await f.advance(1); assert.equal(f.calls.length, 3)
  assert.equal(f.results.at(-1).items[0].trang_thai, 'DA_THANH_TOAN')
  await f.advance(300000); assert.equal(f.calls.length, 3)
  f.poller.stop()
})

test('disabled payments do not poll; explicit source change still fetches and resumes pending tracking', async () => {
  const f = fixture()
  f.data = { ...pending(), enabled: false }
  f.poller.reload()
  await f.advance(100); const count = f.calls.length
  await f.advance(300000); assert.equal(f.calls.length, count)
  f.data = pending(); f.poller.reload(); f.poller.reload()
  await f.advance(100); assert.equal(f.calls.length, count + 1)
  await f.advance(30000); assert.equal(f.calls.length, count + 2)
  f.poller.stop()
})

test('hidden tabs make no requests; visibility plus focus coalesce into one fresh read', async () => {
  const f = fixture({ hidden: true })
  await f.advance(300000); assert.equal(f.calls.length, 0)
  f.visibility('visible'); f.focus(); f.focus()
  await f.advance(100); assert.equal(f.calls.length, 1)
  f.visibility('hidden'); f.poller.reload()
  await f.advance(300000); assert.equal(f.calls.length, 1)
  f.visibility('visible'); f.focus()
  await f.advance(100); assert.equal(f.calls.length, 2)
  f.focus(); f.focus(); await f.advance(1000); assert.equal(f.calls.length, 2)
  f.poller.stop(); f.visibility('visible'); f.focus(); f.poller.reload()
  await f.advance(300000); assert.equal(f.calls.length, 2)
})

test('slow GET never overlaps; writes during it cause exactly one follow-up read', async () => {
  let resolve
  const f = fixture({ load: () => new Promise(done => { resolve = done }) })
  f.poller.reload(); f.poller.reload()
  await f.advance(120000); assert.equal(f.calls.length, 1)
  resolve(pending()); await f.advance(100)
  assert.equal(f.calls.length, 2)
  resolve(pending()); await f.advance(29999); assert.equal(f.calls.length, 2)
  f.poller.stop()
})

test('hiding aborts in-flight GET and ignores late replies even if transport fails to cancel', async () => {
  const resolves = []
  const f = fixture({ load: () => new Promise(done => resolves.push(done)) })
  f.visibility('hidden'); assert.equal(f.calls[0].signal.aborted, true)
  f.visibility('visible'); await f.advance(100); assert.equal(f.calls.length, 2)
  resolves[0]({ ...pending(), enabled: false }); await flush(); assert.equal(f.results.length, 0)
  resolves[1](pending()); await f.advance(30000); assert.equal(f.calls.length, 3)
  f.poller.stop(); assert.equal(f.calls[2].signal.aborted, true)
  resolves[2](pending()); await f.advance(60000); assert.equal(f.results.length, 1)
})

test('network/server failures back off to 15/30/60 seconds and recover automatically', async () => {
  let fail = true
  const f = fixture({ load: () => fail ? Promise.reject({ response: { status: 503 } }) : Promise.resolve(pending()) })
  await f.advance(14999); assert.equal(f.calls.length, 1)
  await f.advance(1); assert.equal(f.calls.length, 2)
  await f.advance(30000); assert.equal(f.calls.length, 3)
  await f.advance(60000); assert.equal(f.calls.length, 4)
  fail = false
  await f.advance(60000); assert.equal(f.results.length, 1)
  await f.advance(30000); assert.equal(f.calls.length, 6)
  f.poller.stop()
})

test('authorization and missing-resource errors stop automatic retries', async () => {
  for (const status of [401, 403, 404]) {
    const f = fixture({ load: () => Promise.reject({ response: { status } }) })
    await f.advance(300000); assert.equal(f.calls.length, 1)
    f.poller.reload(); await f.advance(100); assert.equal(f.calls.length, 2)
    f.poller.stop()
  }
})
