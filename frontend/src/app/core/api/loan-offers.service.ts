import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { LoanOffer } from '../models/loan-offer.model';
import { PagedResponse } from '../models/customer.model';

@Injectable({ providedIn: 'root' })
export class LoanOffersService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/loan-offers`;

  list(params: { q?: string; type?: string; active?: string; page?: number; limit?: number } = {}): Observable<PagedResponse<LoanOffer>> {
    let httpParams = new HttpParams();
    Object.entries(params).forEach(([k, v]) => { if (v !== undefined && v !== '') httpParams = httpParams.set(k, String(v)); });
    return this.http.get<PagedResponse<LoanOffer>>(this.base, { params: httpParams });
  }
  get(id: string): Observable<{ loanOffer: LoanOffer }> { return this.http.get<{ loanOffer: LoanOffer }>(`${this.base}/${id}`); }
  create(payload: Partial<LoanOffer>): Observable<{ loanOffer: LoanOffer }> { return this.http.post<{ loanOffer: LoanOffer }>(this.base, payload); }
  update(id: string, payload: Partial<LoanOffer>): Observable<{ loanOffer: LoanOffer }> { return this.http.put<{ loanOffer: LoanOffer }>(`${this.base}/${id}`, payload); }
  deactivate(id: string): Observable<{ loanOffer: LoanOffer }> { return this.http.post<{ loanOffer: LoanOffer }>(`${this.base}/${id}/deactivate`, {}); }
  activate(id: string): Observable<{ loanOffer: LoanOffer }> { return this.http.post<{ loanOffer: LoanOffer }>(`${this.base}/${id}/activate`, {}); }
}
