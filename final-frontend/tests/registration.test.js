import test from 'node:test'
import assert from 'node:assert/strict'
import { createMemoryHistory, createRouter } from 'vue-router'
import { registrationRedirect } from '../src/router/registration.js'

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/register', component: {} },
      { path: '/user', component: {} },
      { path: '/:pathMatch(.*)*', name: 'not-found', component: {} },
    ],
  })
}

test('guests and admins stay on registration', () => {
  const router = makeRouter()
  for (const role of ['guest', 'admin']) {
    assert.equal(registrationRedirect(router, role), null)
  }
})

test('reader falls back to home when profile resolves to NotFound', async () => {
  const router = makeRouter()
  await router.push('/register')
  assert.equal(router.resolve('/user/profile').name, 'not-found')
  await router.replace(registrationRedirect(router, 'user'))
  assert.equal(router.currentRoute.value.path, '/user')
  assert.equal(router.resolve('/unknown').name, 'not-found')
})

test('reader prefers an implemented profile regardless of route name', () => {
  const router = makeRouter()
  router.addRoute({ path: '/user/profile', component: {} })
  assert.equal(registrationRedirect(router, 'user'), '/user/profile')
})

test('a placeholder redirect back to registration cannot cause a loop', () => {
  const router = makeRouter()
  router.addRoute({ path: '/user/profile', redirect: '/register' })
  assert.equal(registrationRedirect(router, 'user'), '/user')
})
