import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { map, of } from 'rxjs';
import { AuthService } from './auth.service';

export const guestGuard: CanActivateFn = () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  if (!auth.getToken()) {
    return true;
  }

  if (auth.currentUser()) {
    return router.createUrlTree(['/dashboard']);
  }

  return auth.loadCurrentUser().pipe(
    map((user) => (user ? router.createUrlTree(['/dashboard']) : true)),
  );
};
