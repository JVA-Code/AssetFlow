// Sidebar menu. Items are shown only when the user has the permission.
// `soon: true` = module not built yet (shown disabled). Remove it once the route exists.
export default [
  {
    items: [{ label: 'Dashboard', icon: 'dashboard', to: '/', permission: 'dashboard.view' }],
  },
  {
    header: 'Assets',
    items: [
      { label: 'Asset Registry', icon: 'inventory_2', to: '/assets', permission: 'asset.view' },
      { label: 'Categories', icon: 'category', to: '/asset-categories', permission: 'asset.view' },
      { label: 'Inventory', icon: 'warehouse', to: '/inventory', permission: 'asset.view' },
      {
        label: 'Assignments',
        icon: 'assignment_ind',
        to: '/assignments',
        permission: 'assignment.view',
      },
      { label: 'Requests', icon: 'request_quote', to: '/requests', permission: 'request.view' },
      { label: 'Maintenance', icon: 'build', to: '/maintenance', permission: 'maintenance.view' },
    ],
  },
  {
    header: 'Reports',
    items: [
      { label: 'Reports', icon: 'assessment', permission: 'report.view', soon: true },
      { label: 'Audit Trail', icon: 'history', permission: 'audit.view', soon: true },
    ],
  },
  {
    header: 'Administration',
    items: [
      { label: 'Employees', icon: 'badge', to: '/employees', permission: 'employee.view' },
      {
        label: 'Departments',
        icon: 'apartment',
        to: '/departments',
        permission: 'department.view',
      },
      { label: 'Locations', icon: 'place', to: '/locations', permission: 'location.view' },
      { label: 'Users', icon: 'manage_accounts', to: '/users', permission: 'user.view' },
      {
        label: 'Roles & Permissions',
        icon: 'admin_panel_settings',
        to: '/roles',
        permission: 'user.view',
      },
      { label: 'Settings', icon: 'settings', permission: 'settings.manage', soon: true },
    ],
  },
]
