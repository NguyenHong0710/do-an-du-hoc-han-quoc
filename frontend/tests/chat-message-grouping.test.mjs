import test from 'node:test'
import assert from 'node:assert/strict'
import { continuesMessageGroup } from '../src/components/ai-chat/messageGrouping.js'
const message=(role='user',created_at='2026-12-07T10:00:00',extra={})=>({role,created_at,...extra})
test('consecutive messages group only within five minutes on the same day',()=>{
 assert.equal(continuesMessageGroup(message(),message('user','2026-12-07T10:04:59')),true)
 assert.equal(continuesMessageGroup(message(),message('user','2026-12-07T10:05:01')),false)
 assert.equal(continuesMessageGroup(message('user','2026-12-07T23:59:00'),message('user','2026-12-08T00:00:00')),false)
 assert.equal(continuesMessageGroup(message(),message('user','2026-12-07T09:59:00')),false)
 assert.equal(continuesMessageGroup(message(),message('user','invalid')),false)
})
test('system events, different authors and unknown staff identity break groups',()=>{
 assert.equal(continuesMessageGroup(undefined,message()),false)
 assert.equal(continuesMessageGroup(message('system'),message()),false)
 assert.equal(continuesMessageGroup(message(),message('system')),false)
 assert.equal(continuesMessageGroup(message(),message('staff')),false)
 assert.equal(continuesMessageGroup(message('staff'),message('staff')),false)
 const staff=message('staff',undefined,{sender_name:'Tư vấn viên A'})
 assert.equal(continuesMessageGroup(staff,{...staff}),true)
 assert.equal(continuesMessageGroup(staff,{...staff,sender_name:'Tư vấn viên B'}),false)
 assert.equal(continuesMessageGroup({...staff,sender_id:1},{...staff,sender_id:2}),false)
})
