import { createRouter, createWebHistory } from 'vue-router'
import NotFound from '../views/NotFound.vue'
import AdminLayout from '../components/AdminLayout.vue'

import LoginView from '../views/LoginView.vue'
import AdminHome from '../views/AdminHome.vue'
import UserHome from '../views/UserHome.vue'

export default createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    { path: '/', redirect: '/login' },
    { path: '/login', name: 'login', component: LoginView },
    { path: '/admin', name: 'admin', component: AdminHome },
    { path: '/user', name: 'user', component: UserHome },
    {
      path: '/admin/categories',
      component: AdminLayout,
      children: [
        { path: '', name: 'admin-categories', component: () => import('../views/CategoryListView.vue') },
        { path: 'new', name: 'admin-category-create', component: () => import('../views/CategoryCreateView.vue') },
      ],
    },
    { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFound },
  ],
  scrollBehavior: () => ({ top: 0 }),
})
