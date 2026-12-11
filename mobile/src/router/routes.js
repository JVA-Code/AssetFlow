const routes = [
  {
    path: '/login',
    component: () => import('@/layouts/AuthLayout/AuthLayout.vue'),
    children: [
      {
        path: '',
        name: 'login',
        component: () => import('@/pages/Login/LoginPage.vue'),
        meta: { guest: true, title: 'Sign in' },
      },
    ],
  },
  {
    path: '/',
    component: () => import('@/layouts/MobileLayout/MobileLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'scan',
        component: () => import('@/pages/Scan/ScanPage.vue'),
        meta: { title: 'Scan' },
      },
      {
        path: 'assets',
        name: 'assets',
        component: () => import('@/pages/Assets/AssetsPage.vue'),
        meta: { title: 'Assets' },
      },
      {
        path: 'asset/:code',
        name: 'asset',
        component: () => import('@/pages/AssetDetail/AssetDetailPage.vue'),
        meta: { title: 'Asset', back: true },
      },
      {
        path: 'account',
        name: 'account',
        component: () => import('@/pages/Account/AccountPage.vue'),
        meta: { title: 'Account' },
      },
    ],
  },
  { path: '/:catchAll(.*)*', redirect: '/' },
]

export default routes
