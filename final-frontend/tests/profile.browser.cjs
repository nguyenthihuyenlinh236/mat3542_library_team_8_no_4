// Opt-in only. Mutates reader6's name, avatar and password in a disposable seeded DB.
const { chromium } = require('playwright')
const { randomBytes } = require('node:crypto')
const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const origin = new URL(process.env.WEB015_TEST_ORIGIN)
assert.ok(['localhost', '127.0.0.1'].includes(origin.hostname))
const seed = fs.readFileSync(path.join(__dirname, '../../database/seed.sql'), 'utf8')
const [admin, reader] = [...seed.matchAll(/^-- Demo-only WEB-009 login: (\S+) \/ (\S+)/gm)]
const image = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2clAAAAAASUVORK5CYII=', 'base64')

async function login(page, account, home, password = account[2]) {
  await page.goto('/login')
  await page.fill('[name=login]', account[1])
  await page.fill('[name=password]', password)
  await page.press('[name=password]', 'Enter')
  await page.waitForURL(home)
  await page.locator('header button').first().waitFor()
}

async function change(page, current, next) {
  await page.fill('[name=current_password]', current)
  await page.fill('[name=new_password]', next)
  await page.fill('[name=password_confirmation]', next)
  await page.getByRole('button', { name: 'Đổi mật khẩu', exact: true }).click()
  await page.getByText('Đã đổi mật khẩu.', { exact: true }).waitFor()
  assert.ok(!(await page.inputValue('[name=current_password]')))
}

async function run() {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH })
  try {
    const page = await browser.newPage({ baseURL: origin.origin })
    await page.goto('/user/profile')
    await page.waitForURL('/login')
    await login(page, admin, '/admin')
    await page.goto('/user/profile')
    await page.waitForURL('/login')
    assert.equal(await page.locator('[name=name]').count(), 0)
    const p = await browser.newPage({ baseURL: origin.origin })
    await login(p, reader, '/user')
    const toggle = p.locator('header button').first()
    const menu = p.locator('header section')
    const icon = await toggle.locator('svg').boundingBox()
    assert.ok(icon.width === 32 && icon.height === 32)
    await toggle.click()
    const time = await menu.locator('small').innerText()
    assert.match(time, /\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/)
    await p.locator('h2').first().click()
    await menu.waitFor({ state: 'hidden' })
    await toggle.click()
    await p.getByRole('link', { name: 'My Profile' }).click()
    await p.waitForURL('/user/profile')
    await p.getByText(reader[1], { exact: true }).waitFor()
    assert.equal(await p.locator('dd').count(), 3)
    assert.equal(await p.locator('input[name=email],input[name=user_code],input[name=type]').count(), 0)
    const name = 'Bạn đọc ' + randomBytes(4).toString('hex')
    await p.fill('[name=name]', name)
    await p.setInputFiles('[name=avatar]', { name: 'test.png', mimeType: 'image/png', buffer: image })
    await p.getByRole('button', { name: 'Cập nhật' }).click()
    await p.getByText('Đã cập nhật hồ sơ.').waitFor()
    for (const reload of [false, true]) {
      if (reload) await p.reload()
      await toggle.filter({ hasText: name }).waitFor()
      await toggle.locator('img').evaluate(img => img.decode())
      await toggle.click()
      assert.equal(await menu.locator('small').innerText(), time)
      await toggle.click()
    }
    const next = '漢'.repeat(24) + 'A1' + randomBytes(3).toString('hex')
    const sid = async () => (await p.context().cookies()).find(c => c.name === 'PHPSESSID').value
    const old = await sid()
    await change(p, reader[2], next)
    assert.ok(old !== await sid(), 'Expected session rotation')
    await p.goto('/register')
    await p.waitForURL('/user/profile')
    await p.locator('input[name=name]').waitFor()
    await toggle.click()
    assert.equal(await menu.locator('small').innerText(), time)
    await menu.getByRole('button', { name: 'Logout' }).click()
    await p.waitForURL('/login')
    await login(p, reader, '/user', next)
    await p.goto('/user/profile')
    await change(p, next, reader[2])
    console.log('PASS No16 guards, menu, avatar, profile, reload, session rotation, register redirect, logout and login')
  } finally {
    await browser.close()
  }
}
run().catch(error => {
  console.error(error.name, 'No16 browser test failed')
  process.exitCode = 1
})
