import { createRouter, createWebHistory } from 'vue-router'
import IntegrationStatus from '../views/IntegrationStatus.vue'
import NotFound from '../views/NotFound.vue'
import AdminLoanHistory from '../views/AdminLoanHistory.vue'

// These views belong to Linh (#9). Discover them when #40 is integrated;
// do not copy or replace them in the foundation branch.
const views = import.meta.glob('../views/{LoginView,AdminHome,UserHome}.vue')
const authRoute = (path, name, file) => ({
  path,
  name,
  component: views['../views/' + file + '.vue'] ?? IntegrationStatus,
})

export default createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', redirect: '/login' },
    authRoute('/login', 'login', 'LoginView'),
    authRoute('/admin', 'admin', 'AdminHome'),
    authRoute('/user', 'user', 'UserHome'),
    { path: '/admin/ledger-history', name: 'admin-loan-history', component: AdminLoanHistory },
    {
      path: '/admin/ledger-history/books/:bookId',
      name: 'admin-loan-history-book-detail',
      component: AdminLoanHistory,
    },
    {
      path: '/admin/ledger-history/users/:userId',
      name: 'admin-loan-history-user-detail',
      component: AdminLoanHistory,
    },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFound },
  ],
  scrollBehavior: () => ({ top: 0 }),
})
