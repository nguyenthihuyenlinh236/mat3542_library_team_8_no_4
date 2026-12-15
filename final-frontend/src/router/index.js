import { createRouter, createWebHistory } from 'vue-router'
import IntegrationStatus from '../views/IntegrationStatus.vue'
import NotFound from '../views/NotFound.vue'
import AdminLayout from '../components/AdminLayout.vue'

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
