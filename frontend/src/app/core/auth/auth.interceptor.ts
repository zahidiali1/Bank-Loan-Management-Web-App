import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { AuthService } from './auth.service';

export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  const token = auth.getToken();

  const isApiRequest = req.url.startsWith('/api') || req.url.includes('/api/');
  const isAuthRequest = req.url.includes('/api/auth/login')
    || req.url.includes('/api/auth/2fa/verify')
    || req.url.includes('/api/auth/2fa/resend')
    || req.url.includes('/api/auth/password/');

  const authReq = token && isApiRequest && !isAuthRequest
    ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } })
    : req;

  return next(authReq).pipe(
    catchError((error: unknown) => {
      if (error instanceof HttpErrorResponse && error.status === 401 && !isAuthRequest) {
        auth.clearAll();
        void router.navigate(['/login']);
      }
      return throwError(() => error);
    }),
  );
};
