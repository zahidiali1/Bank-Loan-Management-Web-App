import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { AuditLogFilters, AuditLogListResponse } from '../models/audit-log.model';
import { ApiService } from '../services/api.service';

@Injectable({ providedIn: 'root' })
export class AuditLogService {
  private readonly api = inject(ApiService);

  list(filters: AuditLogFilters = {}): Observable<AuditLogListResponse> {
    const params: Record<string, string | number> = {};
    for (const key of ['page', 'limit', 'q', 'action', 'entityType', 'actorId', 'from', 'to'] as const) {
      const value = filters[key];
      if (value !== undefined && value !== '') {
        params[key] = value;
      }
    }
    return this.api.get<AuditLogListResponse>('audit-logs', { params });
  }
}
