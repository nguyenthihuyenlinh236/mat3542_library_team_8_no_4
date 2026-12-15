const localHosts = ['localhost', '127.0.0.1', '[::1]']

export function resolveApiBase(configured, location) {
  const value = configured?.trim()
  if (!value && !localHosts.includes(location.hostname)) {
    throw new Error('Cần cấu hình VITE_API_BASE_URL cho môi trường này.')
  }
  const url = new URL(value || location.protocol + '//' + location.hostname + ':8000/app/controller/', location.origin)
  if (!/^https?:$/.test(url.protocol) || url.search || url.hash || url.username || url.password ||
      (value && !value.startsWith('/') && !/^https?:\/\//i.test(value))) {
    throw new Error('VITE_API_BASE_URL phải là URL HTTP(S) hoặc đường dẫn bắt đầu bằng /.')
  }
  if (localHosts.includes(location.hostname) &&
      (url.hostname !== location.hostname || url.protocol !== location.protocol)) {
    throw new Error('API local phải cùng hostname và giao thức với Vue.')
  }
  url.pathname = url.pathname.replace(/\/+$/, '') + '/'
  return url
}

export class ApiError extends Error {
  constructor(message, { status = 0, code = status, errors = {}, data = null, kind = 'http', cause } = {}) {
    super(message, { cause })
    this.name = 'ApiError'
    Object.assign(this, { status, code, errors, data, kind })
  }
}

export function createApiClient({ baseUrl, onUnauthorized = () => {} }) {
  let csrfToken = null
  let unauthorizedHandler = onUnauthorized
  const base = new URL(baseUrl)

  async function request(path, { method = 'GET', body, signal } = {}) {
    const url = new URL(path, base)
    // Never send cookies, body or CSRF token to an arbitrary endpoint.
    if (url.origin !== base.origin || !url.pathname.startsWith(base.pathname)) {
      throw new Error('API endpoint phải nằm trong API base.')
    }
    method = method.toUpperCase()
    const auth = url.pathname === new URL('auth.php', base).pathname
    const action = auth ? url.searchParams.get('action') : null
    const writing = !['GET', 'HEAD', 'OPTIONS'].includes(method)
    if (writing && action !== 'login' && csrfToken === null) {
      await request('auth.php?action=session', { signal })
    }
    const headers = { Accept: 'application/json' }
    if (writing && csrfToken) headers['X-CSRF-Token'] = csrfToken
    if (body !== undefined && !(body instanceof FormData)) {
      headers['Content-Type'] = 'application/json'
      body = JSON.stringify(body)
    }
    let response
    try {
      response = await fetch(url, { method, headers, body, signal, credentials: 'include', redirect: 'error' })
    } catch (cause) {
      throw new ApiError('Không thể kết nối API. Vui lòng thử lại.', { kind: 'network', cause })
    }
    if (response.status === 401) {
      csrfToken = null
      // Invalid login remains on its form with the server's field errors.
      if (action !== 'login') await unauthorizedHandler()
    }
    let result
    try {
      result = await response.json()
    } catch (cause) {
      throw new ApiError('API không trả JSON hợp lệ.', { status: response.status, kind: 'protocol', cause })
    }
    if (!result || typeof result.success !== 'boolean' || !Number.isInteger(result.code) ||
        typeof result.message !== 'string' || !result.errors || typeof result.errors !== 'object' ||
        Array.isArray(result.errors) || !Object.hasOwn(result, 'data')) {
      throw new ApiError('JSON API không đúng định dạng starter.', { status: response.status, kind: 'protocol' })
    }
    if (!response.ok || !result.success) {
      // #40 has no distinct machine CSRF code: both failures use code 403.
      // Only its exact CSRF response is classified; other 403s retain their message.
      const kind = response.status === 403
        ? (result.message === 'Mã CSRF không hợp lệ.' ? 'csrf' : 'forbidden')
        : response.status === 401 ? 'unauthorized' : 'http'
      throw new ApiError(result.message, { ...result, status: response.status, kind })
    }
    if (auth && ['login', 'session'].includes(action)) csrfToken = result.data?.csrf_token ?? null
    if (auth && action === 'logout') csrfToken = null
    return result
  }

  return { request, setUnauthorizedHandler(handler) { unauthorizedHandler = handler } }
}

// Resolve lazily so a configuration error is reported to the caller, not a blank app.
let client
export const api = {
  unauthorizedHandler: () => {},
  setUnauthorizedHandler(handler) {
    this.unauthorizedHandler = handler
    client?.setUnauthorizedHandler(handler)
  },
  async request(path, options) {
    client ??= createApiClient({
      baseUrl: resolveApiBase(import.meta.env.VITE_API_BASE_URL, window.location),
      onUnauthorized: this.unauthorizedHandler,
    })
    return client.request(path, options)
  },
}
