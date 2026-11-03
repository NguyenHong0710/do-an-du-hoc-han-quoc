import test from 'node:test'
import assert from 'node:assert/strict'
import { resolveApiBaseUrl } from '../src/api/apiBaseUrl.js'
test('same-origin default and HTTPS deployment', () => {
  assert.equal(resolveApiBaseUrl(undefined, 'https:'), '/api')
  assert.equal(resolveApiBaseUrl('/api/'), '/api')
  assert.equal(resolveApiBaseUrl('https://hp.example/api/', 'https:'), 'https://hp.example/api')
})
test('refuse mixed content, credentials and unexpected origins', () => {
  for (const value of ['http://127.0.0.1:8000/api', 'http://hp.example/api', '//evil.example/api',
    'https://user:secret@hp.example/api', 'https://hp.example/api?key=secret', 'https://hp.example/api#frag', 'javascript:alert(1)']) {
    assert.throws(() => resolveApiBaseUrl(value, 'https:'))
  }
})
test('explicit local HTTP development override', () => {
  assert.equal(resolveApiBaseUrl('http://127.0.0.1:8000/api'), 'http://127.0.0.1:8000/api')
  assert.throws(() => resolveApiBaseUrl('http://public.example/api', 'http:'))
})
