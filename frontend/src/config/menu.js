// Sidebar menu. Items are shown only when the user has the permission.
// `soon: true` = module not built yet (shown disabled). Remove it once the route exists.
export default [
  {
    items: [{ label: 'Dashboard', icon: 'dashboard', to: '/', permission: 'dashboard.view' }],
  },
  {
    header: 'Assets',
    items: [
      { label: 'Asset Registry', icon: 'inventory_2', permission: 'asset.view', soon: true },
      { label: 'Inventory', icon: 'warehouse', permission: 'asset.view', soon: true },
      { label: 'Assignments', icon: 'assignment_ind', permission: 'assignment.view', soon: true },
      { label: 'Requests', icon: 'request_quote', permission: 'request.view', soon: true },
      { label: 'Maintenance', icon: 'build', permission: 'maintenance.view', soon: true },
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
      { label: 'Users & Roles', icon: 'manage_accounts', permission: 'user.view', soon: true },
      { label: 'Settings', icon: 'settings', permission: 'settings.manage', soon: true },
    ],
  },
]
