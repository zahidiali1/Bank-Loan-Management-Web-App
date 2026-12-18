import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { Customer, PagedResponse } from '../models/customer.model';

@Injectable({ providedIn: 'root' })
export class CustomersService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/customers`;

  list(params: { q?: string; status?: string; page?: number; limit?: number } = {}): Observable<PagedResponse<Customer>> {
    let httpParams = new HttpParams();
    Object.entries(params).forEach(([k, v]) => { if (v !== undefined && v !== '') httpParams = httpParams.set(k, String(v)); });
    return this.http.get<PagedResponse<Customer>>(this.base, { params: httpParams });
  }
  get(id: string): Observable<{ customer: Customer }> { return this.http.get<{ customer: Customer }>(`${this.base}/${id}`); }
  create(payload: Partial<Customer>): Observable<{ customer: Customer }> { return this.http.post<{ customer: Customer }>(this.base, payload); }
  update(id: string, payload: Partial<Customer>): Observable<{ customer: Customer }> { return this.http.put<{ customer: Customer }>(`${this.base}/${id}`, payload); }
  archive(id: string): Observable<{ customer: Customer }> { return this.http.post<{ customer: Customer }>(`${this.base}/${id}/archive`, {}); }
}
