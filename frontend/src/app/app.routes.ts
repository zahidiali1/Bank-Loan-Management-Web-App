import { Routes } from '@angular/router';
import { authGuard } from './core/auth/auth.guard';
import { guestGuard } from './core/auth/guest.guard';
import { roleGuard } from './core/auth/role.guard';
import { UserRole } from './core/models/role';
import { ShellComponent } from './layout/shell/shell.component';

export const routes: Routes = [
  {
    path: 'login',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/pages/login-page/login-page.component').then((m) => m.LoginPageComponent),
    title: 'Sign in',
  },
  {
    path: 'two-factor',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/pages/two-factor-page/two-factor-page.component').then(
        (m) => m.TwoFactorPageComponent,
      ),
    title: 'Two-factor verification',
  },
  {
    path: 'forgot-password',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/pages/forgot-password-page/forgot-password-page.component').then(
        (m) => m.ForgotPasswordPageComponent,
      ),
    title: 'Forgot password',
  },
  {
    path: 'reset-password',
    canActivate: [guestGuard],
    loadComponent: () =>
      import('./features/auth/pages/reset-password-page/reset-password-page.component').then(
        (m) => m.ResetPasswordPageComponent,
      ),
    title: 'Reset password',
  },
  {
    path: '',
    component: ShellComponent,
    canActivate: [authGuard],
    children: [
      {
        path: 'dashboard',
        loadComponent: () =>
          import('./features/dashboard/pages/dashboard-home/dashboard-home.page').then((m) => m.DashboardHomePage),
        title: 'Dashboard',
      },
      {
        path: 'customers',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/customers/pages/customer-list/customer-list.page').then((m) => m.CustomerListPage),
        title: 'Customers',
      },
      {
        path: 'customers/new',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/customers/pages/customer-form/customer-form.page').then((m) => m.CustomerFormPage),
        title: 'New customer',
      },
      {
        path: 'customers/:id/edit',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/customers/pages/customer-form/customer-form.page').then((m) => m.CustomerFormPage),
        title: 'Edit customer',
      },
      {
        path: 'customers/:id',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/customers/pages/customer-detail/customer-detail.page').then((m) => m.CustomerDetailPage),
        title: 'Customer details',
      },
      {
        path: 'loans/offers',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-offer-list/loan-offer-list.page').then((m) => m.LoanOfferListPage),
        title: 'Loan offers',
      },
      {
        path: 'loans/offers/new',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-offer-form/loan-offer-form.page').then((m) => m.LoanOfferFormPage),
        title: 'New loan offer',
      },
      {
        path: 'loans/offers/:id/edit',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-offer-form/loan-offer-form.page').then((m) => m.LoanOfferFormPage),
        title: 'Edit loan offer',
      },
      {
        path: 'loans/simulator',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-simulator/loan-simulator.page').then((m) => m.LoanSimulatorPage),
        title: 'Loan simulator',
      },
      {
        path: 'loans/applications',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-application-list/loan-application-list.page').then((m) => m.LoanApplicationListPage),
        title: 'Loan applications',
      },
      {
        path: 'loans/applications/new',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-application-form/loan-application-form.page').then((m) => m.LoanApplicationFormPage),
        title: 'New loan application',
      },
      {
        path: 'loans/applications/:id/edit',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-application-form/loan-application-form.page').then((m) => m.LoanApplicationFormPage),
        title: 'Edit loan application',
      },
      {
        path: 'loans/applications/:id',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-application-detail/loan-application-detail.page').then((m) => m.LoanApplicationDetailPage),
        title: 'Loan application',
      },
      {
        path: 'loans/loans',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-list/loan-list.page').then((m) => m.LoanListPage),
        title: 'Loans',
      },
      {
        path: 'loans/loans/:id',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/loan-detail/loan-detail.page').then((m) => m.LoanDetailPage),
        title: 'Loan details',
      },
      {
        path: 'loans/repayments',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () => import('./features/loans/pages/repayment-list/repayment-list.page').then((m) => m.RepaymentListPage),
        title: 'Repayments',
      },
      {
        path: 'reports',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () =>
          import('./features/reports/pages/reports-home/reports-home.page').then((m) => m.ReportsHomePage),
        title: 'Reports',
      },
      {
        path: 'audit-log',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () =>
          import('./features/audit-log/pages/audit-log-list/audit-log-list.page').then(
            (m) => m.AuditLogListPage,
          ),
        title: 'Audit log',
      },
      {
        path: 'settings',
        loadComponent: () => import('./features/settings/pages/settings/settings.page').then((m) => m.SettingsPage),
        title: 'Settings',
      },
      {
        path: 'notifications',
        canActivate: [roleGuard],
        data: { roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
        loadComponent: () =>
          import('./features/notifications/pages/notification-center/notification-center.page').then(
            (m) => m.NotificationCenterPage,
          ),
        title: 'Notifications',
      },
      {
        path: 'admin',
        canActivate: [roleGuard],
        data: { roles: [UserRole.Admin] },
        loadComponent: () => import('./features/admin/pages/admin-home/admin-home.page').then((m) => m.AdminHomePage),
        title: 'Administration',
      },
      {
        path: 'admin/users',
        canActivate: [roleGuard],
        data: { roles: [UserRole.Admin] },
        loadComponent: () =>
          import('./features/admin/pages/admin-users/admin-users.page').then((m) => m.AdminUsersPage),
        title: 'User accounts & roles',
      },
      {
        path: 'admin/users/new',
        canActivate: [roleGuard],
        data: { roles: [UserRole.Admin] },
        loadComponent: () =>
          import('./features/admin/pages/admin-user-form/admin-user-form.page').then((m) => m.AdminUserFormPage),
        title: 'New user',
      },
      {
        path: 'admin/users/:id/edit',
        canActivate: [roleGuard],
        data: { roles: [UserRole.Admin] },
        loadComponent: () =>
          import('./features/admin/pages/admin-user-form/admin-user-form.page').then((m) => m.AdminUserFormPage),
        title: 'Edit user',
      },
      {
        path: 'admin/data',
        canActivate: [roleGuard],
        data: { roles: [UserRole.Admin] },
        loadComponent: () =>
          import('./features/admin/pages/database-browser/database-browser.page').then(
            (m) => m.DatabaseBrowserPage,
          ),
        title: 'Loan data management',
      },
      {
        path: 'admin/database',
        redirectTo: 'admin/data',
        pathMatch: 'full',
      },
      { path: '', pathMatch: 'full', redirectTo: 'dashboard' },
    ],
  },
  { path: '**', redirectTo: 'dashboard' },
];
