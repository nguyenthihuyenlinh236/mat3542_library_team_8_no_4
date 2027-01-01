// Opt-in test with a local, disposable seeded DB. Creates one active reader and avatar.
const { chromium } = require('playwright')
const { randomBytes } = require('node:crypto')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')

const origin = new URL(process.env.WEB013_TEST_ORIGIN)
assert.ok(['localhost', '127.0.0.1'].includes(origin.hostname))
const seed = fs.readFileSync(path.join(__dirname, '../../database/seed.sql'), 'utf8')
const [, admin, secret] = seed.match(/^-- Demo-only WEB-009 login: (admin_demo) \/ (\S+)/m)
const code = randomBytes(5).toString('hex')
const fields = {
  name: 'Bạn đọc <b>thử</b>',
  user_code: code,
  email: code + '@example.test',
  password: '漢'.repeat(24) + 'A1' + randomBytes(3).toString('hex'),
  description: 'Dòng 1\nDòng 2',
}
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2clAAAAAASUVORK5CYII=', 'base64')

async function login(page, account, password, home) {
  await page.goto('/login')
  await page.fill('[name=login]', account)
  await page.fill('[name=password]', password)
  await page.press('[name=password]', 'Enter')
  await page.waitForURL(home)
  await page.locator('header button').first().waitFor()
}

async function run() {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
  try {
    const page = await browser.newPage({ baseURL: origin.origin })
    await page.goto('/admin/users/new')
    await page.waitForURL('/login')
    await login(page, admin, secret, '/admin')
    await page.click('a[href="/admin/users/new"]')
    const click = name => page.getByRole('button', { name, exact: true }).click()
    await click('Xác nhận')
    await page.getByText('Hãy chọn avatar.').waitFor()
    for (const [key, value] of Object.entries(fields)) await page.fill('[name=' + key + ']', value)
    await page.check('input[value="2"]')
    await page.setInputFiles('[name=avatar]', { name: 'reader.png', mimeType: 'image/png', buffer: png })
    await click('Xác nhận')
    await page.getByText('Sửa lại').waitFor()
    assert.ok(!(await page.innerText('body')).includes(fields.password))
    assert.equal(await page.locator('dd b').count(), 0)
    await page.locator('dd img').evaluate(image => image.decode())
    await click('Sửa lại')
    for (const [key, value] of Object.entries(fields)) {
      assert.ok((await page.inputValue('[name=' + key + ']')) === value, key)
    }
    assert.ok(await page.isChecked('input[value="2"]'))
    assert.ok((await page.inputValue('[name=avatar]')).endsWith('reader.png'))
    await click('Xác nhận')
    await click('Đăng ký')
    await page.getByText('Bạn đã đăng ký thành công người dùng.').waitFor()
    await page.click('article a[href="/admin"]')
    await page.waitForURL('/admin')
    // Verify that No8 can immediately find the account created through No9.
    await page.click('a[href="/admin/users"]')
    await page.getByRole('searchbox').fill(fields.email)
    await click('Tìm kiếm')
    await page.locator('main[aria-busy="false"] tbody').getByText(fields.email, { exact: true }).waitFor()
    assert.equal(await page.locator('tbody tr').count(), 1)
    const reader = await browser.newPage({ baseURL: origin.origin })
    await login(reader, fields.email, fields.password, '/user')
    await reader.goto('/admin/users/new')
    await reader.waitForURL('/login')
    console.log('PASS No9 guest, admin, back, masked confirmation, Unicode creation, No8 lookup, reader login and role guard')
  } finally {
    await browser.close()
  }
}

run().catch(error => {
  console.error(error.name, 'No9 browser regression failed')
  process.exitCode = 1
})
