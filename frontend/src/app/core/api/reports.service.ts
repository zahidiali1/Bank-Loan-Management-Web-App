import { HttpClient, HttpParams, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  CustomerImportResult,
  ReportExportFilters,
  ReportFormat,
  ReportOverview,
  ReportType,
} from '../models/report.model';

@Injectable({ providedIn: 'root' })
export class ReportsService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/reports`;

  overview(): Observable<ReportOverview> {
    return this.http.get<ReportOverview>(`${this.base}/overview`);
  }

  exportReport(
    type: ReportType,
    format: ReportFormat,
    filters: ReportExportFilters = {},
  ): Observable<HttpResponse<Blob>> {
    let params = new HttpParams().set('format', format);
    if (filters.status) {
      params = params.set('status', filters.status);
    }
    if (filters.from) {
      params = params.set('from', filters.from);
    }
    if (filters.to) {
      params = params.set('to', filters.to);
    }
    return this.http.get(`${this.base}/export/${type}`, {
      params,
      observe: 'response',
      responseType: 'blob',
    });
  }

  downloadTemplate(): Observable<HttpResponse<Blob>> {
    return this.http.get(`${this.base}/import/customers/template`, {
      observe: 'response',
      responseType: 'blob',
    });
  }

  importCustomers(file: File): Observable<CustomerImportResult> {
    const body = new FormData();
    body.append('file', file);
    return this.http.post<CustomerImportResult>(`${this.base}/import/customers`, body);
  }
}
