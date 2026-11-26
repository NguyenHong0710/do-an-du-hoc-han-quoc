import test, { before, after } from 'node:test'
import assert from 'node:assert/strict'
import { buoc03UiHarness } from './support/buoc03-ui-harness.mjs'

let harness
before(async () => { harness = await buoc03UiHarness() })
after(async () => { await harness?.close() })

const cases = [
  ['missing', undefined],
  ['null', null],
  ['empty', []],
  ['invalid-list', { loai_ban: 'INTERNAL-LEGACY-COPY' }],
  ['invalid-rows', [null, undefined, 'INTERNAL-LEGACY-COPY', []]],
  ['valid-rows', [
    { loai_ban: 'INTERNAL-LEGACY-COPY', so_da_nhan: 0, so_can_nop: 3 },
    { loai_ban: 'Bản dịch cũ', so_da_nhan: null, so_can_nop: null },
    {},
  ]],
]

for (const role of ['STUDENT', 'ADMIN', 'STAFF']) {
  for (const [name, copies] of cases) {
    test(role + ': legacy paper ' + name + ' stays safe and role-scoped', async () => {
      const h = await harness.fixture(role, 390)
      const { page } = h
      try {
        const workflow = h.workflows[0]
        workflow.can_ra_soat_ban_cu = true
        if (copies === undefined) delete workflow.ban_cu
        else workflow.ban_cu = structuredClone(copies)
        const snapshot = JSON.stringify(workflow.ban_cu)
        await page.reload()
        const opener = page.locator('[data-document-id="11"]').getByRole('button', { name: 'Mở CCCD', exact: true })
        await opener.click()
        const dialog = page.getByRole('dialog')
        await dialog.getByRole('heading', { name: 'File hiện hành', exact: true }).waitFor()
        await dialog.getByRole('tab', { name: 'Bản giấy', exact: true }).click()
        await dialog.getByText(/Số lượng:.*2\/3 bản/).waitFor()
        await dialog.getByText(/Xác nhận hợp lệ:.*Chưa xác nhận/).waitFor()

        const summary = dialog.getByText('Đối chiếu số bản cũ đã nhận', { exact: true })
        if (role === 'STUDENT') {
          assert.equal(await summary.count(), 0)
          assert.equal(await page.getByText(/INTERNAL-LEGACY-COPY/).count(), 0)
          assert.equal(await dialog.getByRole('button', { name: 'Tiếp nhận bản giấy', exact: true }).count(), 0)
          assert.equal(await dialog.getByLabel(/Ghi chú nội bộ/).count(), 0)
        } else {
          await summary.click()
          if (name === 'valid-rows') {
            await dialog.getByText('INTERNAL-LEGACY-COPY: 0/3 bản', { exact: true }).waitFor()
            await dialog.getByText('Bản dịch cũ: Chưa xác nhận/? bản', { exact: true }).waitFor()
            await dialog.getByText('Chưa xác định loại bản: Chưa xác nhận/? bản', { exact: true }).waitFor()
          } else {
            await dialog.getByText('Chưa có chi tiết bản giấy cũ để đối chiếu.', { exact: true }).waitFor()
          }
          assert.equal(await dialog.getByRole('button', { name: 'Tiếp nhận bản giấy', exact: true }).count(), 0)
        }

        // Rendering must not change evidence or issue any write request.
        assert.equal(JSON.stringify(workflow.ban_cu), snapshot)
        assert.equal(h.requests.some(request => request.method !== 'GET'), false)
        await dialog.getByRole('tab', { name: 'File', exact: true }).click()
        await dialog.getByRole('heading', { name: 'File hiện hành', exact: true }).waitFor()
        await dialog.getByRole('button', { name: 'Đóng chi tiết', exact: true }).click()
        await dialog.waitFor({ state: 'hidden' })
        assert.deepEqual(h.errors, [])
        assert.deepEqual(h.unexpected, [])
      } finally {
        await h.close()
      }
    })
  }
}