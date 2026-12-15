import test from 'node:test'
import assert from 'node:assert/strict'
import { ApiError, createApiClient, resolveApiBase } from '../src/services/api.js'

const location = new URL('http://localhost:5173')
const baseUrl = 'http://localhost:8000/app/controller/'
const envelope = (status = 200, data = null, message = 'OK', errors = {}) =>
  new Response(JSON.stringify({ success: status < 400, code: status, message, data, errors }), { status })

// Isolated protocol fixtures, not PHP/DB integration or business seed data.
function clientWith(t, respond, onUnauthorized) {
  t.mock.method(globalThis, 'fetch', respond)
  return createApiClient({ baseUrl, onUnauthorized })
}

test('local API follows frontend hostname/protocol and rejects cookie-host mismatch', () => {
  assert.equal(resolveApiBase('', location).href, baseUrl)
  assert.equal(resolveApiBase('', new URL('https://127.0.0.1:5173')).href,
    'https://127.0.0.1:8000/app/controller/')
  assert.equal(resolveApiBase('/final-api/app/controller', location).href,
    'http://localhost:5173/final-api/app/controller/')
  for (const value of ['http://127.0.0.1:8000/', 'https://localhost:8000/', 'http://other.test/']) {
    assert.throws(() => resolveApiBase(value, location), /hostname/)
  }
})

test('deployment needs explicit base; rejects credentials, query, fragment and relative paths', () => {
  const deployed = new URL('https://library.example.org')
  assert.throws(() => resolveApiBase('', deployed))
  assert.equal(resolveApiBase('/final-api/app/controller/', deployed).origin, deployed.origin)
  for (const value of ['api/', 'file:///tmp/', 'https://name:password@example.org/', '/api/?q=1', '/api/#x']) {
    assert.throws(() => resolveApiBase(value, deployed))
  }
})

test('preserves starter envelope including pagination and uses credentials include', async t => {
  const data = { items: [], pagination: { page: 1, per_page: 10, total: 0, total_pages: 1 } }
  const client = clientWith(t, async (url, options) => {
    assert.equal(url.href, baseUrl + 'books.php?page=1')
    assert.equal(options.credentials, 'include')
    assert.equal(options.redirect, 'error')
    assert.equal(options.headers['X-CSRF-Token'], undefined)
    return envelope(200, data)
  })
  assert.deepEqual((await client.request('books.php?page=1')).data, data)
})

test('preserves validation message, field errors, status, code and data', async t => {
  const errors = { name: 'Hãy nhập họ và tên.', user_code: 'ID đã tồn tại.' }
  const client = clientWith(t, async () => envelope(422, null, 'Vui lòng kiểm tra dữ liệu.', errors))
  await assert.rejects(client.request('users.php'), error => {
    assert.ok(error instanceof ApiError)
    assert.equal(error.status, 422)
    assert.equal(error.code, 422)
    assert.equal(error.message, 'Vui lòng kiểm tra dữ liệu.')
    assert.deepEqual(error.errors, errors)
    assert.equal(error.data, null)
    return true
  })
})

test('bootstraps CSRF from session on reload, sends JSON and never stores token in URL', async t => {
  let calls = 0
  const client = clientWith(t, async (url, options) => {
    calls++
    if (calls === 1) {
      assert.equal(url.href, baseUrl + 'auth.php?action=session')
      return envelope(200, { csrf_token: 'protocol-token' })
    }
    assert.equal(url.href, baseUrl + 'users.php?action=validate')
    assert.equal(options.headers['X-CSRF-Token'], 'protocol-token')
    assert.equal(options.headers['Content-Type'], 'application/json')
    assert.deepEqual(JSON.parse(options.body), { name: '' })
    return envelope(422, null, 'Invalid', { name: 'Required' })
  })
  await assert.rejects(client.request('users.php?action=validate', { method: 'POST', body: { name: '' } }))
  assert.equal(calls, 2)
})

test('login captures CSRF; multipart lets browser supply boundary; logout clears token', async t => {
  const paths = []
  const form = new FormData()
  form.set('name', 'Protocol fixture')
  const client = clientWith(t, async (url, options) => {
    paths.push(url.search)
    if (url.search === '?action=login') {
      assert.equal(options.headers['X-CSRF-Token'], undefined)
      return envelope(200, { csrf_token: 'login-token' })
    }
    if (url.search === '?action=session') return envelope(200, { role: 'guest' })
    if (url.search === '?action=update') {
      assert.equal(options.body, form)
      assert.equal(options.headers['Content-Type'], undefined)
    }
    assert.equal(options.headers['X-CSRF-Token'], 'login-token')
    return envelope()
  })
  await client.request('auth.php?action=login', { method: 'POST', body: { login: '', password: '' } })
  await client.request('users.php?action=update', { method: 'POST', body: form })
  await client.request('auth.php?action=logout', { method: 'POST' })
  // After logout a write reloads the session, rather than reusing a stale token.
  t.mock.method(globalThis, 'fetch', async (url, options) => {
    paths.push(url.search)
    assert.equal(options.headers['X-CSRF-Token'], undefined)
    return envelope(200, { role: 'guest' })
  })
  await client.request('users.php?action=update', { method: 'POST', body: form })
  assert.deepEqual(paths, ['?action=login', '?action=update', '?action=logout', '?action=session', '?action=update'])
})

test('401 invokes handler, clears token; failed login does not navigate away', async t => {
  let redirects = 0
  let signedIn = false
  const client = clientWith(t, async (url, options) => {
    if (url.search === '?action=login' && !signedIn) {
      signedIn = true
      return envelope(200, { csrf_token: 'expired-token' })
    }
    if (url.search === '?action=session') return envelope(200, { role: 'guest' })
    if (url.search === '?action=validate') assert.equal(options.headers['X-CSRF-Token'], undefined)
    return envelope(401, null, 'Phiên đăng nhập không còn hợp lệ.')
  }, () => { redirects++ })
  await client.request('auth.php?action=login', { method: 'POST', body: {} })
  await assert.rejects(client.request('users.php'), { kind: 'unauthorized', status: 401 })
  assert.equal(redirects, 1)
  await assert.rejects(client.request('auth.php?action=login', { method: 'POST', body: {} }), { status: 401 })
  assert.equal(redirects, 1)
  await assert.rejects(client.request('users.php?action=validate', { method: 'POST', body: {} }))
  assert.equal(redirects, 2)
})

test('distinguishes actual #40 CSRF response from other 403s without redirect/retry', async t => {
  let message = 'Bạn không có quyền thực hiện thao tác này.'
  let calls = 0
  const client = clientWith(t, async () => { calls++; return envelope(403, null, message) },
    () => assert.fail('403 must not trigger 401 handler'))
  await assert.rejects(client.request('users.php'), { kind: 'forbidden', message })
  message = 'Mã CSRF không hợp lệ.'
  await assert.rejects(client.request('users.php'), { kind: 'csrf', message })
  message = 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.'
  await assert.rejects(client.request('users.php'), { kind: 'forbidden', message })
  assert.equal(calls, 3)
})

test('reports network failures separately from malformed JSON and wrong envelope', async t => {
  const client = clientWith(t, async () => { throw new TypeError('Failed to fetch') })
  await assert.rejects(client.request('books.php'), { kind: 'network', status: 0 })
  t.mock.method(globalThis, 'fetch', async () => new Response('<html>Error</html>', { status: 500 }))
  await assert.rejects(client.request('books.php'), { kind: 'protocol', status: 500 })
  t.mock.method(globalThis, 'fetch', async () => new Response('{}'))
  await assert.rejects(client.request('books.php'), { kind: 'protocol' })
})

test('rejects external and traversal endpoints before sending credentials', async t => {
  const client = clientWith(t, () => assert.fail('must not fetch'))
  for (const path of ['https://other.test/api', '//other.test/api', '../common/api.php']) {
    await assert.rejects(client.request(path), /API base/)
  }
})
