import { inject } from '@angular/core';
import { ActivatedRouteSnapshot, CanActivateFn, Router } from '@angular/router';
import { catchError, map, of } from 'rxjs';
import { UserRole } from '../models/role';
import { AuthService } from './auth.service';

export const roleGuard: CanActivateFn = (route: ActivatedRouteSnapshot) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  const roles = (route.data['roles'] as UserRole[] | undefined) ?? [];

  if (roles.length === 0) {
    return true;
  }

  const decide = () => (auth.hasAnyRole(roles) ? true : router.createUrlTree(['/dashboard']));

  if (auth.currentUser()) {
    return decide();
  }

  if (!auth.getToken()) {
    return router.createUrlTree(['/login']);
  }

  return auth.loadCurrentUser().pipe(
    map((user) => (user && auth.hasAnyRole(roles) ? true : router.createUrlTree(['/dashboard']))),
    catchError(() => of(router.createUrlTree(['/login']))),
  );
};
