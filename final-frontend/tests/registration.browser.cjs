// Run against local Vue + PHP with a disposable database and the official seed.
// Playwright is a test-only tool installed outside the application (docs/WEB-014.md).
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { chromium } = require('playwright')

const origin = new URL(process.env.WEB014_VUE_ORIGIN || 'http://127.0.0.1:5173')
assert.ok(['127.0.0.1', 'localhost'].includes(origin.hostname))
const seed = fs.readFileSync(path.join(__dirname, '../../database/seed.sql'), 'utf8')
const accounts = [...seed.matchAll(/^-- Demo-only WEB-009 login: (\S+) \/ (\S+)/gm)]
const [admin, reader] = accounts

async function login(page, account, home) {
  await page.goto('/login')
  await page.fill('[name=login]', account[1])
  await page.fill('[name=password]', account[2])
  await page.getByRole('button', { name: 'Đăng nhập', exact: true }).click()
  await page.waitForURL(home)
  await page.locator('header button').first().waitFor()
}

async function clickRegister(page, role) {
  const session = page.waitForResponse(response =>
    response.request().method() === 'GET' && response.url().endsWith('/auth.php?action=session'))
  await page.getByRole('link', { name: 'Đăng ký', exact: true }).click()
  assert.equal((await (await session).json()).data.role, role)
  if (role === 'user') {
    await page.waitForURL('/user')
    await page.getByRole('navigation', { name: 'Trang chủ bạn đọc' }).waitFor()
  } else {
    await page.getByRole('button', { name: 'Xác nhận' }).waitFor()
    assert.equal(new URL(page.url()).pathname, '/register')
  }
  assert.equal(await page.getByText('Không tìm thấy trang').count(), 0)
}

async function run() {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
  try {
    const context = await browser.newContext({ baseURL: origin.origin })
    context.setDefaultTimeout(10000)
    const page = await context.newPage()
    await page.goto('/login')
    await clickRegister(page, 'guest')
    console.log('PASS clean guest opens registration')

    await page.goto('/login')
    await page.locator('a[href="/register"]').waitFor()
    const other = await context.newPage()
    await login(other, reader, '/user')
    await clickRegister(page, 'user')
    console.log('PASS registration rechecks a session established in another tab')

    await page.goto('/login')
    await page.getByText('Bạn đang đăng nhập bằng tài khoản bạn đọc.', { exact: false }).waitFor()
    await clickRegister(page, 'user')
    await page.reload()
    await page.getByRole('navigation', { name: 'Trang chủ bạn đọc' }).waitFor()
    assert.equal(new URL(page.url()).pathname, '/user')
    console.log('PASS existing reader keeps session after click and reload')

    const adminPage = await browser.newPage({ baseURL: origin.origin })
    await login(adminPage, admin, '/admin')
    await adminPage.goto('/login')
    await clickRegister(adminPage, 'admin')
    await adminPage.goto('/admin')
    await adminPage.locator('header button').first().waitFor()
    console.log('PASS admin retains access to registration and admin home')
  } finally {
    await browser.close()
  }
}

run().catch(error => {
  console.error(error.message)
  process.exitCode = 1
})
