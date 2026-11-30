const routes = [
  {
    path: '/login',
    component: () => import('@/layouts/AuthLayout.vue'),
    meta: { guest: true },
    children: [{ path: '', name: 'login', component: () => import('@/pages/auth/LoginPage.vue') }],
  },
  {
    path: '/change-password',
    component: () => import('@/layouts/AuthLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'change-password',
        component: () => import('@/pages/auth/ChangePasswordPage.vue'),
      },
    ],
  },
  {
    path: '/',
    component: () => import('@/layouts/MainLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'dashboard',
        component: () => import('@/pages/DashboardPage.vue'),
        meta: { title: 'Dashboard', permission: 'dashboard.view' },
      },
      {
        path: 'employees',
        name: 'employees',
        component: () => import('@/pages/admin/EmployeesPage.vue'),
        meta: { title: 'Employees', permission: 'employee.view' },
      },
      {
        path: 'departments',
        name: 'departments',
        component: () => import('@/pages/admin/DepartmentsPage.vue'),
        meta: { title: 'Departments', permission: 'department.view' },
      },
      {
        path: 'locations',
        name: 'locations',
        component: () => import('@/pages/admin/LocationsPage.vue'),
        meta: { title: 'Locations', permission: 'location.view' },
      },
      {
        path: 'users',
        name: 'users',
        component: () => import('@/pages/admin/UsersPage.vue'),
        meta: { title: 'Users', permission: 'user.view' },
      },
      {
        path: 'roles',
        name: 'roles',
        component: () => import('@/pages/admin/RolesPage.vue'),
        meta: { title: 'Roles & Permissions', permission: 'user.view' },
      },
      {
        path: 'forbidden',
        name: 'forbidden',
        component: () => import('@/pages/ForbiddenPage.vue'),
        meta: { title: 'Access Denied' },
      },
    ],
  },

  // Always leave this as last one
  {
    path: '/:catchAll(.*)*',
    component: () => import('@/pages/ErrorNotFound.vue'),
  },
]

export default routes
