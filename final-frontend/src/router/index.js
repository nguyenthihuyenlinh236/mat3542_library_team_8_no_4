import { createRouter, createWebHistory } from 'vue-router'
import NotFound from '../views/NotFound.vue'
import AdminLoanHistory from '../views/AdminLoanHistory.vue'
import AdminLayout from '../components/AdminLayout.vue'

import LoginView from '../views/LoginView.vue'
import AdminHome from '../views/AdminHome.vue'
import UserHome from '../views/UserHome.vue'

export default createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', redirect: '/login' },
    { path: '/login', name: 'login', component: LoginView },
    { path: '/forgot-password', name: 'forgot-password', component: () => import('../views/ForgotPasswordView.vue') },
    { path: '/register', name: 'register', component: () => import('../views/RegisterView.vue') },
    { path: '/activate', name: 'activate', component: () => import('../views/ActivationView.vue') },
    { path: '/admin', name: 'admin', component: AdminHome },
    { path: '/user/profile', name: 'user-profile', component: () => import('../views/UserProfile.vue') },
    { path: '/user', name: 'user', component: UserHome },
    {
      path: '/admin/users',
      component: AdminLayout,
      children: [
        { path: '', name: 'admin-users', component: () => import('../views/AdminUsers.vue') },
        { path: 'new', name: 'admin-user-create', component: () => import('../views/AdminReaderCreate.vue') },
      ],
    },
    {
      path: '/admin/categories',
      component: AdminLayout,
      children: [
        { path: '', name: 'admin-categories', component: () => import('../views/CategoryListView.vue') },
        { path: 'new', name: 'admin-category-create', component: () => import('../views/CategoryEditorView.vue') },
        { path: ':id/edit', name: 'admin-category-edit', component: () => import('../views/CategoryEditorView.vue'), props: true },
      ],
    },
    {
      path: '/admin/ledger',
      component: AdminLayout,
      children: [
        { path: '', name: 'admin-ledger', component: () => import('../views/AdminLedgerView.vue') },
      ],
    },
    {
      path: '/admin/books',
      component: AdminLayout,
      children: [
        { path: '', name: 'admin-books', component: () => import('../views/BookListView.vue') },
        { path: 'new', name: 'admin-book-create', component: () => import('../views/BookEditorView.vue') },
        { path: ':id/edit', name: 'admin-book-edit', component: () => import('../views/BookEditorView.vue'), props: true },
      ],
    },
    {
      path: '/admin/lend',
      component: AdminLayout,
      children: [
        { path: '', name: 'admin-lend', component: () => import('../views/AdminLendView.vue') },
      ],
    },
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
