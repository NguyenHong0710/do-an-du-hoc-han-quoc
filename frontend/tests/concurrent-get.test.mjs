import test from 'node:test'
import assert from 'node:assert/strict'
import { createConcurrentGet } from '../src/api/concurrentGet.js'
const tick = () => new Promise(resolve => setImmediate(resolve))
function fixture() {
  let token = 'A'; const calls = []
  const client = { get(url, config) { return new Promise((resolve, reject) => calls.push({url, config, resolve, reject})) } }
  const read = createConcurrentGet(client, () => token)
  return {read, calls, account: value => { token = value }}
}
test('overlapping identical GETs share transport; completed results and errors are never cached', async () => {
  const {read, calls} = fixture()
  const a = read('/debts', {params:{page:1, state:'due'}}), b = read('/debts', {params:{state:'due', page:1}})
  await tick(); assert.equal(calls.length,1); calls[0].resolve({value:1}); assert.deepEqual(await a, await b)
  const c = read('/debts', {params:{page:1, state:'due'}}); await tick(); assert.equal(calls.length,2)
  calls[1].resolve({value:2}); assert.deepEqual(await c,{value:2})
  const failure = assert.rejects(read('/failed'), /failure/); await tick(); calls[2].reject(Error('failure')); await failure
  const retry = read('/failed'); await tick(); assert.equal(calls.length,4); calls[3].resolve(3); await retry
})
test('independent cancellation, StrictMode replacement and last-subscriber abort', async () => {
  const {read, calls} = fixture(), ca = new AbortController(), cb = new AbortController()
  const a = assert.rejects(read('/x',{signal:ca.signal}), {name:'AbortError'}), b = read('/x',{signal:cb.signal})
  await tick(); ca.abort(); await a; assert.equal(calls[0].config.signal.aborted,false); calls[0].resolve(1); assert.equal(await b,1)
  const cc = new AbortController(), d = assert.rejects(read('/y',{signal:cc.signal}), {name:'AbortError'})
  cc.abort(); const e = read('/y'); await tick(); assert.equal(calls.length,2); assert.equal(calls[1].config.signal.aborted,false);calls[1].resolve(2);await d;await e
  const cd = new AbortController(), f = assert.rejects(read('/z',{signal:cd.signal}), {name:'AbortError'})
  await tick();cd.abort();await f;await tick();assert.equal(calls[2].config.signal.aborted,true);calls[2].resolve(3)
})
test('account switches reject old results; filters and writes never share stale requests', async () => {
  const {read,calls,account} = fixture()
  const a=assert.rejects(read('/x'),{name:'AbortError'}), b=assert.rejects(read('/x',{params:{page:2}}),{name:'AbortError'})
  await tick();account('B');const c=assert.rejects(read('/x'),{name:'AbortError'})
  await tick();account('A');const d=read('/x');read.invalidate();const e=read('/x')
  await tick();assert.equal(calls.length,5);calls.forEach((call,i)=>call.resolve(i))
  await Promise.all([a,b,c]);assert.deepEqual(await Promise.all([d,e]),[3,4])
})
test('Axios integration checks account at dispatch and delivery and invalidates at both write boundaries', async () => {
  let token='A'; globalThis.window=Object.assign(new EventTarget(),{sessionStorage:{getItem:()=>token}})
  const {default:api,readConcurrent}=await import('../src/api/client.js')
  const calls=[];api.defaults.adapter=config=>new Promise((resolve,reject)=>calls.push({config,resolve:value=>resolve({data:value,status:200,headers:{},config}),reject}))
  const cancelled=assert.rejects(readConcurrent('/private'),{name:'AbortError'});token='B';await cancelled;assert.equal(calls.length,0)
  const old=assert.rejects(readConcurrent('/private'),{name:'AbortError'});await tick();assert.equal(calls[0].config.headers.Authorization,'Bearer B')
  token='C';calls[0].resolve('B data');await old
  const first=readConcurrent('/debts');await tick()
  const write=api.post('/fixture-change',{});await tick()
  const during=readConcurrent('/debts');await tick();calls[2].resolve('saved');await write
  const after=readConcurrent('/debts');await tick()
  assert.equal(calls.filter(c=>c.config.url==='/debts').length,3)
  calls[1].resolve('before');calls[3].resolve('during');calls[4].resolve('fresh')
  assert.equal((await after).data,'fresh');await Promise.all([first,during]);delete globalThis.window
})
