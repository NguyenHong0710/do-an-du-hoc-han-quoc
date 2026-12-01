import test from 'node:test'
import assert from 'node:assert/strict'
import { mkdir } from 'node:fs/promises'
import { chromium, expect } from 'playwright/test'
import { journeyHarness } from './support/school-journey-harness.mjs'

// Real routes + existing isolated SQLite fixture. No production data is read or written.
test('Admin, Staff and Student share stage presentation, preserve permissions and lazy requests', {timeout:120000}, async t => {
  const h=await journeyHarness({appRoutes:true});t.after(()=>h.close())
  const browser=await chromium.launch({channel:'msedge',headless:true});t.after(()=>browser.close())
  await mkdir('../audits/dossier-role-ui',{recursive:true})
  let adminStyles
  for(const role of ['ADMIN','STAFF','STUDENT']) {
    const errors=[],page=await h.session(browser,errors)
    await page.route('**/api/thong-bao?*',route=>route.fulfill({json:{data:{items:[],chua_doc:0,pagination:{last_page:1}}}}))
    const path=role==='ADMIN'?'/admin/ho-so/1':`/${role==='STAFF'?'staff':'hoc-sinh'}/ho-so/1/tien-do`
    await page.goto(h.origin+path+'?role='+role)
    const list=page.locator('.dossier-timeline > .timeline-list')
    await expect(list.locator(':scope > .timeline-stage')).toHaveCount(13)
    const styles=await page.evaluate(()=>{
      const selectors=['.dossier-timeline > .timeline-list > .timeline-stage > details > summary','.dossier-timeline .timeline-name','.dossier-timeline .timeline-status','.dossier-timeline .dossier-panel-heading h2']
      return selectors.map(selector=>{
        const css=getComputedStyle(document.querySelector(selector))
        return Object.fromEntries(['fontFamily','fontSize','fontWeight','lineHeight','color','backgroundColor','borderRadius','padding'].map(key=>[key,css[key]]))
      })
    })
    if(role==='ADMIN')adminStyles=styles
    else assert.deepEqual(styles,adminStyles,role+' computed stage styles match Admin')
    const completed=list.locator(':scope > .timeline-stage-COMPLETED > details > summary .timeline-number');
    for(const circle of await completed.all()) {
      await expect(circle.locator('svg')).toHaveCount(1);
      assert.ok(['none','normal','""'].includes(await circle.evaluate(e=>getComputedStyle(e,'::after').content)));
      assert.equal(await circle.textContent(),'');
    }
    await expect(page.getByText('Cách đọc tiến độ',{exact:true})).toHaveCount(0);
    const step4=page.locator('#buoc-04')
    await step4.locator(':scope > details > summary').click()
    await expect(step4.locator('.journey-panel')).toBeVisible()
    await expect(step4.locator('.journey-loading')).toHaveCount(0)
    await page.waitForLoadState('networkidle')
    if(role==='STUDENT') await expect(step4.getByRole('button',{name:'Ghi nhận đã nộp',exact:true})).toHaveCount(0)
    else await expect(step4.getByRole('button',{name:'Ghi nhận đã nộp',exact:true}).first()).toBeVisible()
    const reads=h.requests.filter(r=>r.url.endsWith('/dang-ky-truong/quy-trinh')).length
    await step4.locator(':scope > details > summary').click();await step4.locator(':scope > details > summary').click()
    await page.waitForLoadState('networkidle')
    assert.equal(h.requests.filter(r=>r.url.endsWith('/dang-ky-truong/quy-trinh')).length,reads,'collapse/reopen reuses loaded data')
    for(const width of [1440,768,390]) {
      await page.setViewportSize({width,height:1000})
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),role+' overflow at '+width)
      await page.screenshot({path:`../audits/dossier-role-ui/${role}-progress-${width}.png`,fullPage:true})
    }
    const paper=list.locator(':scope > .timeline-stage').nth(2)
    await paper.locator(':scope > details > summary').click()
    await expect(paper.locator('.b03-stage-line')).toHaveCount(5)
    await expect(paper.locator('.b03-stage-line .hp-stage-icon, .hp-stage-documents .hp-stage-icon')).toHaveCount(6)
    if(role!=='ADMIN'){
      await expect(paper.getByRole('link',{name:role==='STUDENT'?'Xem giấy tờ':'Xử lý giấy tờ',exact:true})).toHaveAttribute('href',`/${role==='STAFF'?'staff':'hoc-sinh'}/ho-so/1/giay-to`)
      for(const suffix of ['contract','history']) {
        const tab=page.locator(`[role=tabpanel][id$="-panel-${suffix}"]`)
        await expect(tab).toHaveAttribute('hidden','')
        await expect(tab.locator('.role-progress,.hp-admin-documents')).toHaveCount(0)
      }
    }
    assert.deepEqual(errors,[])
    await page.context().close()
  }
  assert.equal(h.requests.filter(r=>r.method!=='GET').length,0)
  assert.deepEqual(h.requests.filter(r=>r.status>=500),[])
})
