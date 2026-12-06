const routes = [
  {
    path: '/login',
    component: () => import('@/layouts/AuthLayout/AuthLayout.vue'),
    meta: { guest: true },
    children: [
      { path: '', name: 'login', component: () => import('@/pages/auth/Login/LoginPage.vue') },
    ],
  },
  {
    path: '/change-password',
    component: () => import('@/layouts/AuthLayout/AuthLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'change-password',
        component: () => import('@/pages/auth/ChangePassword/ChangePasswordPage.vue'),
      },
    ],
  },
  {
    path: '/',
    component: () => import('@/layouts/MainLayout/MainLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: '',
        name: 'dashboard',
        component: () => import('@/pages/Dashboard/DashboardPage.vue'),
        meta: { title: 'Dashboard', permission: 'dashboard.view' },
      },
      {
        path: 'assets',
        name: 'assets',
        component: () => import('@/pages/assets/AssetRegistry/AssetRegistryPage.vue'),
        meta: { title: 'Asset Registry', permission: 'asset.view' },
      },
      {
        path: 'asset-categories',
        name: 'asset-categories',
        component: () => import('@/pages/assets/Categories/CategoriesPage.vue'),
        meta: { title: 'Asset Categories', permission: 'asset.view' },
      },
      {
        path: 'inventory',
        name: 'inventory',
        component: () => import('@/pages/assets/Inventory/InventoryPage.vue'),
        meta: { title: 'Inventory', permission: 'asset.view' },
      },
      {
        path: 'assignments',
        name: 'assignments',
        component: () => import('@/pages/assets/Assignments/AssignmentsPage.vue'),
        meta: { title: 'Assignments', permission: 'assignment.view' },
      },
      {
        path: 'maintenance',
        name: 'maintenance',
        component: () => import('@/pages/assets/Maintenance/MaintenancePage.vue'),
        meta: { title: 'Maintenance', permission: 'maintenance.view' },
      },
      {
        path: 'requests',
        name: 'requests',
        component: () => import('@/pages/assets/Requests/RequestsPage.vue'),
        meta: { title: 'Requests', permission: 'request.view' },
      },
      {
        path: 'employees',
        name: 'employees',
        component: () => import('@/pages/admin/Employees/EmployeesPage.vue'),
        meta: { title: 'Employees', permission: 'employee.view' },
      },
      {
        path: 'departments',
        name: 'departments',
        component: () => import('@/pages/admin/Departments/DepartmentsPage.vue'),
        meta: { title: 'Departments', permission: 'department.view' },
      },
      {
        path: 'locations',
        name: 'locations',
        component: () => import('@/pages/admin/Locations/LocationsPage.vue'),
        meta: { title: 'Locations', permission: 'location.view' },
      },
      {
        path: 'users',
        name: 'users',
        component: () => import('@/pages/admin/Users/UsersPage.vue'),
        meta: { title: 'Users', permission: 'user.view' },
      },
      {
        path: 'roles',
        name: 'roles',
        component: () => import('@/pages/admin/Roles/RolesPage.vue'),
        meta: { title: 'Roles & Permissions', permission: 'user.view' },
      },
      {
        path: 'forbidden',
        name: 'forbidden',
        component: () => import('@/pages/errors/Forbidden/ForbiddenPage.vue'),
        meta: { title: 'Access Denied' },
      },
    ],
  },

  // Always leave this as last one
  {
    path: '/:catchAll(.*)*',
    component: () => import('@/pages/errors/NotFound/ErrorNotFound.vue'),
  },
]

export default routes
